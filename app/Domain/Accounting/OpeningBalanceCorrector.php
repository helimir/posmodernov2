<?php

namespace App\Domain\Accounting;

use App\Domain\Accounting\Enums\AccountRole;
use App\Domain\Exceptions\DomainErrorCode;
use App\Domain\Exceptions\DomainException;
use App\Support\Audit\AuditWriter;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Connection;

/**
 * La CORRECCION del desfase de los saldos certificados: el HECHO DEL ESTADO
 * OPERATIVO Y EL ASIENTO, en la misma transaccion.
 *
 * EL HUECO QUE ESTA CLASE CIERRA: hay DOS desplazamientos distintos y solo se
 * cerraba uno. La F3-20 cerro el del LIBRO CONTABLE (un asiento de correccion
 * con el delta). Este cierra el del ESTADO OPERATIVO (el lote de apertura y el
 * movimiento del mini-libro): un saldo certificado TARDIO se quedaba sin su
 * hecho, y el stock quedaba corto y el cliente no podia vender lo que tenia.
 *
 * Y LA DECISION DEL MANTENEDOR: *un hecho es un hecho y no se reescribe; la
 * correccion es un HECHO NUEVO*. El lote que ya existe no se toca (el FIFO lo
 * consume, y el valor de un lote consumido no se reescribe): el saldo tardio
 * produce SU propio lote, con su propia cantidad y su propio valor. Y el
 * asiento de correccion es un ASIENTO NUEVO, con el DELTA y con su MOTIVO.
 *
 * Y EL AJUSTE DE LA CARGA (F3-41): una certificacion que se vuelve a firmar
 * con OTRAS cifras (la carga se corrige) no es una certificacion nueva: es la
 * MISMA certificacion con otra cifra. El libro se corrige con un asiento
 * nuevo, y el ESTADO OPERATIVO se corrige con un HECHO NUEVO: el DELTA, con
 * su signo. Sin ese ajuste, el libro diria 150 y el mini-libro del cliente
 * diria 100: DOS VERDADES, y el que mide tiene que mirar los movimientos del
 * cliente, no solo los asientos.
 *
 * REGLAS que fija esta clase:
 *
 *  1. LA CORRECCION ES ATOMICA ENTRE EL ESTADO OPERATIVO Y EL LIBRO: el lote
 *     o el movimiento Y el asiento de correccion se escriben en la MISMA
 *     transaccion. O entra el estado operativo y el libro, o no entra ninguno:
 *     un estado operativo corregido con un libro sin corregir (o al reves) es
 *     LA MITAD DE LA VERDAD, que es justo lo que esta unidad existe para matar.
 *  2. LA CORRECCION DEL ESTADO OPERATIVO es un HECHO NUEVO: la certificacion
 *     que aun no tiene su hecho lo recibe, y el que ya existe NO se toca.
 *  3. LAS LINEAS SON LAS MISMAS CUENTAS del asiento que corrige, con el
 *     DELTA: el delta POSITIVO es un DEBE de la cuenta de la familia, y el
 *     delta NEGATIVO INVIERTE el debe y el haber. Y una linea de importe CERO
 *     no se escribe: el libro no admite lineas a cero.
 *  4. EL DELTA es la linea neta de AHORA menos la linea neta que el libro
 *     tiene de esa familia (la SUMA de su asiento de apertura y sus
 *     correcciones). Si el delta es CERO, no hay nada que corregir.
 *  5. LA CORRECCION REFERENCIA al asiento que corrige (`reference_type` y
 *     `reference_id`), y por eso se puede saber de quien es: la familia se
 *     mide por la SUMA de sus asientos.
 *  6. SOLO SE CORRIGE LO CERTIFICADO: la linea neta sale de los saldos
 *     certificados, y una certificacion es un ACTO humano: sin firma no hay
 *     hecho, y un hecho sin firma no se corrige.
 *  7. LA CORRECCION ES IDEMPOTENTE: correrla dos veces no duplica nada,
 *     porque la segunda vez el delta ya es cero y las certificaciones ya
 *     tienen su hecho.
 *  8. Y EL MOTIVO NO ES OPCIONAL: sin el, el cambio de hecho no tiene
 *     explicacion. Queda escrito en la descripcion del asiento y en la
 *     auditoria de negocio.
 *  9. Y UNA FAMILIA SIN ASIENTO DE APERTURA no se corrige aqui: la tienda no
 *     esta aplicada para esa familia, y eso lo hace el aplicador (que escribe
 *     el hecho y el asiento en su propia transaccion).
 * 10. Y EL AJUSTE SOLO EXISTE DONDE EL ESTADO OPERATIVO ADMITE UN DELTA: el
 *     mini-libro del cliente y el del proveedor admiten un delta como un
 *     movimiento mas (con su signo), y el del stock es un LOTE: lo que BAJA
 *     se CONSUME (del FIFO, con su traza), porque un lote no se puede reBAJAR
 *     (su `origin` es un dato inmutable de nacimiento, y `available >= 0`
 *     prohibe lo negativo). Lo que el stock SUBE, o lo que cambia de VALOR sin
 *     cambiar de unidades, NO tiene camino todavia, y eso se DICE.
 *
 * Y SUS FRASES SON DIAGNOSTICOS DE OPERADOR: la correccion del saldo de
 * apertura se hace desde la consola, y su fallo no lo ve ninguna pantalla.
 *
 * El CRITERIO es el de QUIEN LEE EL TEXTO: una frase que una persona puede
 * leer en una pantalla es copy; una frase que solo ve el operador en la
 * consola o en el log es un diagnostico (y vive en el `detail` del codigo).
 *
 * @frases diagnostico
 */
final readonly class OpeningBalanceCorrector
{
    /** La escala de las columnas: `numeric(25,4)`. */
    private const SCALE = 4;

    /** El TIPO del asiento de correccion en el catalogo del libro. */
    public const TIPO = 'opening_balance_correction';

    /** La accion de la auditoria de negocio. */
    public const ACCION = 'opening_balance.corrected';

    /** La accion de la auditoria de negocio del HECHO del estado operativo. */
    public const ACCION_APLICADO = 'opening_balance.applied';

    /** La accion de la auditoria de negocio del AJUSTE del estado operativo. */
    public const ACCION_AJUSTADO = 'opening_balance.adjusted';

    public function __construct(
        private Connection $connection,
        private OpeningBalanceFamilies $families,
        private OpeningBalanceEntries $entries,
        private OpeningBalanceFacts $facts,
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
        $plan = $this->plan($storeId);

        return new OpeningBalanceCorrection(
            correcciones: $plan['correcciones'],
            motivo: trim($motivo),
            hechos: $plan['hechos'],
            ajustes: $plan['ajustes'],
            desfasadas: $plan['desfasadas'],
            familiasSinAplicar: $plan['familiasSinAplicar'],
        );
    }

    /**
     * CORRIGE los desfases de una tienda: los HECHOS del estado operativo y
     * los ASIENTOS del libro.
     *
     * @param  int  $storeId  La tienda.
     * @param  string  $motivo  Por que se corrige. NO es opcional: una
     *                          correccion sin motivo es un cambio de hecho
     *                          sin explicacion.
     * @param  int|null  $actorId  Quien corrige (quien corre el comando).
     *
     * @throws DomainException Cuando la correccion no se puede escribir.
     */
    public function correct(int $storeId, string $motivo, ?int $actorId = null): OpeningBalanceCorrection
    {
        $razon = trim($motivo);

        if ($razon === '') {
            throw new DomainException(DomainErrorCode::ACCOUNTING_DIAGNOSTICO_CORRECCION_SIN_MOTIVO, [
                'detail' => 'La correccion de un asiento necesita un MOTIVO: un cambio de hecho sin explicacion '
                .'no se puede defender despues.',
            ]);
        }

        $plan = $this->plan($storeId);

        if ($plan['hechos'] === [] && $plan['ajustes'] === [] && $plan['correcciones'] === []) {
            return new OpeningBalanceCorrection([], $razon, [], [], $plan['desfasadas'], $plan['familiasSinAplicar']);
        }

        // LOS HECHOS, LOS AJUSTES Y LOS ASIENTOS se escriben en UNA SOLA
        // TRANSACCION: o se corrigen todos, o no se corrige ninguno. Un
        // desplazamiento a medias es un desplazamiento a medias.
        $escritas = $this->connection->transaction(function () use ($storeId, $plan, $razon, $actorId): array {
            $escritas = [];

            // 1. EL ESTADO OPERATIVO: el lote o el movimiento de las
            //    certificaciones que aun no tienen su hecho. El que ya existe
            //    NO se toca: un hecho es un hecho.
            foreach ($plan['hechos'] as $hecho) {
                $this->facts->escribeElHecho($storeId, $hecho);
            }

            // 2. EL AJUSTE: el HECHO NUEVO que deja al estado operativo
            //    diciendo lo que dice el acta (el DELTA, con su signo).
            foreach ($plan['ajustes'] as $ajuste) {
                $this->facts->escribeElAjuste($storeId, $ajuste, (string) $ajuste['delta']);
            }

            // 3. EL LIBRO: los asientos de correccion, con el delta.
            foreach ($plan['correcciones'] as $correccion) {
                $escritas[] = $this->escribe($storeId, $correccion, $razon, $actorId);
            }

            return $escritas;
        });

        // Y LA AUDITORIA va DESPUES de la transaccion: si la anotacion falla,
        // el cambio NO se deshace (el cambio ya esta hecho, y el hueco en la
        // auditoria se ve).
        $auditor = new AuditWriter($this->connection);

        foreach ($plan['hechos'] as $hecho) {
            $auditor->record(
                self::ACCION_APLICADO,
                'opening_balance',
                (int) $hecho['id'],
                [
                    'family' => (string) $hecho['kind'],
                    'entity_id' => (int) $hecho['entity_id'],
                    'amount' => (string) $hecho['amount'],
                    'quantity' => $hecho['quantity'],
                    'reason' => $razon,
                ],
                $actorId,
                $storeId,
            );
        }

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

        // Y EL AJUSTE del estado operativo queda auditado como lo que es: un
        // HECHO NUEVO que deja al estado operativo diciendo lo que dice el
        // acta.
        foreach ($plan['ajustes'] as $ajuste) {
            $auditor->record(
                self::ACCION_AJUSTADO,
                'opening_balance',
                (int) $ajuste['id'],
                [
                    'family' => (string) $ajuste['kind'],
                    'entity_id' => (int) $ajuste['entity_id'],
                    'delta' => (string) $ajuste['delta'],
                    // Y LA UNIDAD del delta: el del stock son UNIDADES (lo que
                    // se consumio del almacen), y el de las otras familias es
                    // un importe.
                    'unidad' => (string) ($ajuste['unidad'] ?? 'importe'),
                    'reason' => $razon,
                ],
                $actorId,
                $storeId,
            );
        }

        return new OpeningBalanceCorrection($escritas, $razon, $plan['hechos'], $plan['ajustes'], $plan['desfasadas'], $plan['familiasSinAplicar']);
    }

    /**
     * EL PLAN de la correccion: los HECHOS que hay que escribir, los AJUSTES
     * del estado operativo y las CORRECCIONES del libro.
     *
     * REGLA que fija este metodo: *el delta es la linea neta de ahora menos
     * la linea neta del libro*. Y la linea neta del libro es la SUMA de los
     * asientos de la familia (el de apertura y sus correcciones): el ultimo
     * asiento, no.
     *
     * Y EL AJUSTE del estado operativo es el DELTA de la certificacion: lo
     * que le falta a sus hechos para decir lo que dice el acta. Un delta de
     * CERO no es un ajuste (ya estan cuadrados), y una familia cuyo estado
     * operativo no admite un delta (el stock que SUBE, o el que cambia de
     * valor sin cambiar de unidades) no tiene ajuste: su correccion es la del
     * libro, y eso se DICE.
     *
     * Y EL PLAN SE CALCULA ANTES de escribir: es la mitad de SOLO LECTURA del
     * comando, y lo que no se puede corregir (una familia sin asiento de
     * apertura) se DICE en vez de escribirse a medias.
     *
     * @return array{hechos: list<array<string, mixed>>, ajustes: list<array<string, mixed>>, correcciones: list<array{familia: string, entry_id: int, total: string, neto: string, delta: string, ancla: string, contraparte: string}>, desfasadas: list<array<string, mixed>>, familiasSinAplicar: list<string>}
     */
    private function plan(int $storeId): array
    {
        $certificados = $this->families->saldos($storeId, true);
        $descriptores = $this->families->forStore($storeId);

        // LAS FAMILIAS YA APLICADAS: las que tienen asiento de apertura. Una
        // familia sin asiento no esta aplicada, y sus certificaciones las
        // lleva el aplicador (que escribe el hecho y el asiento en su propia
        // transaccion).
        $aplicadas = [];

        foreach ($descriptores as $descriptor) {
            if ($this->entries->original(
                $storeId,
                (string) $descriptor['reference_type'],
                (int) $descriptor['reference_id'],
            ) === null) {
                continue;
            }

            $aplicadas[(string) $descriptor['familia']] = true;
        }

        $estado = $this->facts->estado($storeId, $certificados, array_keys($aplicadas));

        // LOS HECHOS que hay que escribir, los AJUSTES del estado operativo y
        // las familias que todavia no se pueden corregir.
        $hechos = [];
        $ajustes = [];
        $familiasSinAplicar = [];

        foreach ($estado->certificaciones as $certificacion) {
            $aplicada = in_array((string) $certificacion['kind'], array_keys($aplicadas), true);

            if (! $aplicada) {
                $familiasSinAplicar[(string) $certificacion['kind']] = true;

                continue;
            }

            if ($certificacion['estado'] === 'sin_aplicar') {
                $hechos[] = $certificacion;

                continue;
            }

            // LA CERTIFICACION DESFASADA: la carga se corrigio y el estado
            // operativo quedo con la cifra vieja. El ajuste es el DELTA, con
            // su signo, y es un hecho NUEVO.
            if ($certificacion['estado'] !== 'desfasado') {
                continue;
            }

            $ajuste = $this->facts->ajusteDe($storeId, $certificacion);

            if ($ajuste !== null) {
                $ajustes[] = $ajuste + $certificacion;
            }
        }

        $correcciones = [];

        foreach ($descriptores as $descriptor) {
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

            $correcciones[] = [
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

        return [
            'hechos' => $hechos,
            'ajustes' => $ajustes,
            'correcciones' => $correcciones,
            'desfasadas' => $estado->desfasadas(),
            'familiasSinAplicar' => array_keys($familiasSinAplicar),
        ];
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
