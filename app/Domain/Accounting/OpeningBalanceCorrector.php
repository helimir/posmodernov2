<?php

namespace App\Domain\Accounting;

use App\Domain\Accounting\Enums\AccountRole;
use App\Support\Audit\AuditWriter;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Connection;
use RuntimeException;

/**
 * La CORRECCION del desfase de los asientos de apertura: un ASIENTO NUEVO.
 *
 * EL HUECO QUE ESTA CLASE CIERRA: un asiento es un HECHO y no se reescribe.
 * Aplicados los saldos certificados, si DESPUES se certifica uno mas, el
 * asiento se queda con la cifra vieja mientras que el estado operativo (los
 * lotes y los mini-libros) ya tiene la nueva: son DOS VERDADES, y hasta ahora
 * el unico camino era que el mantenedor lo arreglara a mano.
 *
 * LA DECISION DEL MANTENEDOR: *la correccion es un ASIENTO NUEVO, con el
 * DELTA*. No se reescribe el asiento viejo: se escribe OTRO que lleva la
 * diferencia, y los dos se suman.
 *
 * REGLAS que fija esta clase:
 *
 *  1. LA CORRECCION ES UN HECHO NUEVO: tiene su propio tipo en el catalogo
 *     (`opening_balance_correction`), su propia fecha de negocio (la de HOY,
 *     no la de la apertura que corrige) y su propio motivo.
 *  2. LAS LINEAS SON LAS MISMAS CUENTAS del asiento que corrige, con el
 *     DELTA: el delta POSITIVO es un DEBE de la cuenta de la familia, y el
 *     delta NEGATIVO INVIERTE el debe y el haber. Y una linea de importe CERO
 *     no se escribe: el libro no admite lineas a cero.
 *  3. EL DELTA es la linea neta de AHORA menos la linea neta que el libro
 *     tiene de esa familia (la SUMA de su asiento de apertura y sus
 *     correcciones). Si el delta es CERO, no hay nada que corregir.
 *  4. LA CORRECCION REFERENCIA al asiento que corrige (`reference_type` y
 *     `reference_id`), y por eso se puede saber de quien es: la familia se
 *     mide por la SUMA de sus asientos.
 *  5. SOLO SE CORRIGE LO CERTIFICADO: la linea neta sale de los saldos
 *     certificados, y una certificacion es un ACTO humano: sin firma no hay
 *     hecho, y un hecho sin firma no se corrige.
 *  6. LA CORRECCION ES IDEMPOTENTE: correrla dos veces no duplica nada,
 *     porque la segunda vez el delta ya es cero.
 *  7. Y EL MOTIVO NO ES OPCIONAL: sin el, el cambio de hecho no tiene
 *     explicacion. Queda escrito en la descripcion del asiento y en la
 *     auditoria de negocio.
 */
final readonly class OpeningBalanceCorrector
{
    /** La escala de las columnas: `numeric(25,4)`. */
    private const SCALE = 4;

    /** El TIPO del asiento de correccion en el catalogo del libro. */
    public const TIPO = 'opening_balance_correction';

    /** La accion de la auditoria de negocio. */
    public const ACCION = 'opening_balance.corrected';

    public function __construct(
        private Connection $connection,
        private OpeningBalanceFamilies $families,
        private OpeningBalanceEntries $entries,
    ) {}

    /**
     * LO QUE SE CORRIGIRIA, sin escribir NADA.
     *
     * Es la mitad de SOLO LECTURA del comando: dice QUE va a pasar, sin que
     * pase.
     *
     * @param  string  $motivo  El motivo con el que se corregiria.
     */
    public function preview(int $storeId, string $motivo = ''): OpeningBalanceCorrection
    {
        return new OpeningBalanceCorrection($this->plan($storeId), trim($motivo));
    }

    /**
     * CORRIGE los asientos desfasados de una tienda.
     *
     * @param  int  $storeId  La tienda.
     * @param  string  $motivo  Por que se corrige. NO es opcional: una
     *                          correccion sin motivo es un cambio de hecho
     *                          sin explicacion.
     * @param  int|null  $actorId  Quien corrige (quien corre el comando).
     *
     * @throws RuntimeException Cuando la correccion no se puede escribir.
     */
    public function correct(int $storeId, string $motivo, ?int $actorId = null): OpeningBalanceCorrection
    {
        $razon = trim($motivo);

        if ($razon === '') {
            throw new RuntimeException(
                'La correccion de un asiento necesita un MOTIVO: un cambio de hecho sin explicacion '
                .'no se puede defender despues.'
            );
        }

        $plan = $this->plan($storeId);

        if ($plan === []) {
            return new OpeningBalanceCorrection([], $razon);
        }

        // LOS ASIENTOS DE CORRECCION se escriben en UNA SOLA TRANSACCION: o
        // se corrigen todas las familias, o no se corrige ninguna. Un
        // desplazamiento a medias es un desplazamiento a medias.
        $escritas = $this->connection->transaction(function () use ($storeId, $plan, $razon, $actorId): array {
            $escritas = [];

            foreach ($plan as $correccion) {
                $escritas[] = $this->escribe($storeId, $correccion, $razon, $actorId);
            }

            return $escritas;
        });

        // Y LA AUDITORIA va DESPUES de la transaccion: si la anotacion falla,
        // el cambio NO se deshace (el cambio ya esta hecho, y el hueco en la
        // auditoria se ve).
        $auditor = new AuditWriter($this->connection);

        foreach ($escritas as $correccion) {
            $auditor->record(
                self::ACCION,
                'ledger_entry',
                $correccion['correction_id'],
                [
                    'family' => $correccion['familia'],
                    'delta' => $correccion['delta'],
                    'neto' => $correccion['neto'],
                    'total' => $correccion['total'],
                    'reason' => $razon,
                ],
                $actorId,
                $storeId,
            );
        }

        return new OpeningBalanceCorrection($escritas, $razon);
    }

    /**
     * EL PLAN de la correccion: las correcciones que hay que escribir.
     *
     * REGLA que fija este metodo: *el delta es la linea neta de ahora menos
     * la linea neta del libro*. Y la linea neta del libro es la SUMA de los
     * asientos de la familia (el de apertura y sus correcciones): el ultimo
     * asiento, no.
     *
     * @return list<array{familia: string, entry_id: int, total: string, neto: string, delta: string, ancla: string, contraparte: string}>
     */
    private function plan(int $storeId): array
    {
        $plan = [];

        foreach ($this->families->forStore($storeId) as $descriptor) {
            $original = $this->entries->original(
                $storeId,
                (string) $descriptor['reference_type'],
                (int) $descriptor['reference_id'],
            );

            // UNA FAMILIA SIN ASIENTO DE APERTURA no tiene nada que corregir:
            // todavia no se ha aplicado, y eso lo hace el aplicador.
            if ($original === null) {
                continue;
            }

            $total = $this->entries->netoEnElLibro($storeId, $descriptor);
            $neto = (string) $descriptor['neto'];

            $delta = BigDecimal::of($neto)
                ->minus(BigDecimal::of($total))
                ->toScale(self::SCALE, RoundingMode::HALF_UP);

            // UN DELTA DE CERO NO SE CORRIGE: los asientos de la familia ya
            // cuadran con la linea neta.
            if ($delta->isZero()) {
                continue;
            }

            $plan[] = [
                'familia' => (string) $descriptor['familia'],
                'entry_id' => (int) $original->id,
                'total' => $total,
                'neto' => $neto,
                'delta' => (string) $delta,
                'ancla' => $this->ancla($storeId, $descriptor),
                'contraparte' => $this->entries->contraparte($storeId, $descriptor, (int) $original->id),
                'correction_id' => null,
            ];
        }

        return $plan;
    }

    /**
     * ESCRIBE el asiento de correccion de una familia.
     *
     * REGLA que fija este metodo: *las lineas son las MISMAS cuentas del
     * asiento que corrige, con el delta*. El delta positivo es un DEBE de la
     * cuenta de la familia (y un HABER de su contrapartida), y el delta
     * negativo INVIERTE el debe y el haber: es el espejo del asiento.
     *
     * @param  array{familia: string, entry_id: int, total: string, neto: string, delta: string, ancla: string, contraparte: string}  $correccion
     * @return array{familia: string, entry_id: int, total: string, neto: string, delta: string, correction_id: int}
     */
    private function escribe(int $storeId, array $correccion, string $motivo, ?int $actorId): array
    {
        $delta = BigDecimal::of($correccion['delta']);
        $importe = (string) $delta->abs()->toScale(self::SCALE, RoundingMode::HALF_UP);

        if ($delta->isPositive()) {
            $lineas = [
                ['account' => $correccion['ancla'], 'debit' => $importe, 'credit' => '0'],
                ['account' => $correccion['contraparte'], 'debit' => '0', 'credit' => $importe],
            ];
        } else {
            $lineas = [
                ['account' => $correccion['ancla'], 'debit' => '0', 'credit' => $importe],
                ['account' => $correccion['contraparte'], 'debit' => $importe, 'credit' => '0'],
            ];
        }

        // La correccion es un HECHO DE HOY: su fecha de negocio es la de
        // hoy, no la de la apertura que corrige.
        $ahora = now()->toDateTimeImmutable();

        $entryId = (new LedgerWriter($this->connection))->write(
            entryType: self::TIPO,
            storeId: $storeId,
            occurredAt: $ahora,
            businessDate: $ahora,
            lines: $lineas,
            // El enlace es al ASIENTO que corrige: el hecho que origina este
            // movimiento es el asiento de apertura.
            referenceType: OpeningBalanceEntries::REFERENCIA_CORRECCION,
            referenceId: $correccion['entry_id'],
            actorId: $actorId,
            description: $this->descripcion($correccion, $motivo),
        );

        return [
            'familia' => $correccion['familia'],
            'entry_id' => $correccion['entry_id'],
            'total' => $correccion['total'],
            'neto' => $correccion['neto'],
            'delta' => $correccion['delta'],
            'correction_id' => $entryId,
        ];
    }

    /**
     * LA DESCRIPCION del asiento de correccion: la familia, el delta y el
     * MOTIVO.
     *
     * Y EL MOTIVO NO SE TRUNCA EN SILENCIO: si no cabe entero, se dice que
     * no cabe, porque un motivo a medias es un motivo que no explica nada.
     *
     * @param  array{familia: string, delta: string}  $correccion
     */
    private function descripcion(array $correccion, string $motivo): string
    {
        $prefijo = 'Correccion del saldo de apertura de la familia '.$correccion['familia']
            .' (delta '.$correccion['delta'].'). Motivo: ';

        // La columna de la descripcion admite 255 caracteres.
        if (mb_strlen($prefijo.$motivo) <= 255) {
            return $prefijo.$motivo;
        }

        $cabRoom = 255 - mb_strlen($prefijo) - mb_strlen(' [...]');

        if ($cabRoom <= 0) {
            return mb_substr($prefijo, 0, 255);
        }

        return mb_substr($prefijo.$motivo, 0, $cabRoom).' [...]';
    }

    /**
     * LA CUENTA ANCLA de la familia: la que lleva el signo de la linea neta.
     *
     * @param  array<string, mixed>  $descriptor
     */
    private function ancla(int $storeId, array $descriptor): string
    {
        $rol = $descriptor['ancla_rol'] ?? null;

        $paraQue = $rol instanceof AccountRole
            ? $this->families->paraQue($rol)
            : 'la cuenta donde vive ese dinero';

        return $this->families->resuelveLaCuenta(
            $storeId,
            $rol instanceof AccountRole ? $rol : null,
            isset($descriptor['ancla_cuenta']) ? (string) $descriptor['ancla_cuenta'] : null,
            $paraQue,
        );
    }
}
