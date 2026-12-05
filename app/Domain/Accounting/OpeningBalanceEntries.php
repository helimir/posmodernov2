<?php

namespace App\Domain\Accounting;

use App\Domain\Accounting\Enums\AccountRole;
use App\Domain\Exceptions\DomainErrorCode;
use App\Domain\Exceptions\DomainException;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Connection;
use Illuminate\Support\Collection;

/**
 * LAS ENTRADAS de una familia de saldos de apertura en el LIBRO: el asiento
 * de apertura y SUS correcciones.
 *
 * REGLA que fija esta clase: *la familia se mide por la SUMA de sus
 * asientos*. El asiento de apertura es UNO por familia (un indice unico
 * parcial de la base lo prohibe), pero un asiento de CORRECCION puede haber
 * varios: la correccion es un hecho mas, y los hechos se suman.
 *
 * Y POR QUE LA SUMA Y NO EL ULTIMO: el desfase se mide comparando lo que el
 * libro dice de la familia con la linea neta de AHORA. El libro dice la suma
 * de sus asientos, y esa suma es la unica cifra que se puede comparar con la
 * linea neta: el ultimo asiento, no.
 *
 * Y LA CONTRAPARTIDA se lee de lo que se ESCRIBIO: las lineas del asiento de
 * apertura son las cuentas de la familia, y la correccion se asienta en las
 * MISMAS cuentas. No se recalcula nada: el espejo es exacto aunque despues
 * el plan de cuentas cambie.
 *
 * Y SUS FRASES SON DIAGNOSTICOS DE OPERADOR: el asiento de apertura se
 * revisa desde la consola (la aplicacion y la correccion), y su fallo no lo
 * ve ninguna pantalla.
 *
 * El CRITERIO es el de QUIEN LEE EL TEXTO: una frase que una persona puede
 * leer en una pantalla es copy; una frase que solo ve el operador en la
 * consola o en el log es un diagnostico (y vive en el `detail` del codigo).
 *
 * @frases diagnostico
 */
final readonly class OpeningBalanceEntries
{
    /** La escala de las columnas: `numeric(25,4)`. */
    private const SCALE = 4;

    /**
     * El `reference_type` de un ASIENTO DE CORRECCION: el hecho que lo
     * origina es el ASIENTO que corrige.
     */
    public const REFERENCIA_CORRECCION = 'ledger_entry';

    public function __construct(
        private Connection $connection,
        private OpeningBalanceFamilies $families,
    ) {}

    /**
     * EL ASIENTO DE APERTURA de una familia de una tienda, si ya esta
     * escrito.
     */
    public function original(int $storeId, string $referenceType, int $referenceId): ?object
    {
        return $this->connection->table('ledger_entries')
            ->where('store_id', $storeId)
            ->where('reference_type', $referenceType)
            ->where('reference_id', $referenceId)
            ->orderBy('id')
            ->first();
    }

    /**
     * LAS ENTRADAS de una familia: el asiento de apertura y SUS correcciones.
     *
     * REGLA que fija este metodo: *la correccion se ancla al asiento de
     * apertura*. Una correccion referencia al asiento que corrige, y las
     * correcciones de una familia son las que referencian a ESE asiento: la
     * correccion de una correccion no existe, porque la correccion ya deja
     * la familia cuadrada.
     *
     * @return list<object>
     */
    public function deLaFamilia(int $storeId, string $referenceType, int $referenceId): array
    {
        $original = $this->original($storeId, $referenceType, $referenceId);

        if ($original === null) {
            return [];
        }

        $entradas = [$original];

        foreach ($this->correcciones($storeId, (int) $original->id) as $correccion) {
            $entradas[] = $correccion;
        }

        return $entradas;
    }

    /**
     * LAS CORRECCIONES de un asiento de apertura.
     *
     * @return Collection<int, object>
     */
    public function correcciones(int $storeId, int $entryId): Collection
    {
        return $this->connection->table('ledger_entries')
            ->where('store_id', $storeId)
            ->where('reference_type', self::REFERENCIA_CORRECCION)
            ->where('reference_id', $entryId)
            ->orderBy('id')
            ->get();
    }

    /**
     * EL NETO de una familia en el libro, CON SU SIGNO.
     *
     * REGLA que fija este metodo: *el neto de la familia vive en su ANCLA*.
     * El ancla es la cuenta que lleva el signo de la linea neta (las
     * existencias, la cartera, el pasivo, la cuenta donde vive el dinero), y
     * el neto es lo que el libro tiene DEBE menos HABER en ella.
     *
     * @param  array<string, mixed>  $descriptor  El descriptor de la familia.
     *
     * @throws DomainException Cuando la tienda no tiene la cuenta del ancla.
     */
    public function netoEnElLibro(int $storeId, array $descriptor): string
    {
        $ancla = $this->ancla($storeId, $descriptor);

        $neto = BigDecimal::zero()->toScale(self::SCALE, RoundingMode::HALF_UP);

        foreach ($this->deLaFamilia(
            $storeId,
            (string) $descriptor['reference_type'],
            (int) $descriptor['reference_id'],
        ) as $entrada) {
            foreach ($this->lineas((int) $entrada->id) as $linea) {
                if ((string) $linea->account_code !== $ancla) {
                    continue;
                }

                $neto = $neto
                    ->plus(BigDecimal::of((string) $linea->debit))
                    ->minus(BigDecimal::of((string) $linea->credit))
                    ->toScale(self::SCALE, RoundingMode::HALF_UP);
            }
        }

        return (string) $neto;
    }

    /**
     * LA CONTRAPARTIDA de la familia: la OTRA linea del asiento de apertura.
     *
     * REGLA que fija este metodo: *la correccion se asienta en las MISMAS
     * cuentas del asiento que corrige*. La contrapartida se LEE de las lineas
     * de ese asiento, y no se deduce del plan: el libro dice lo que se
     * escribio, y el espejo es exacto aunque el plan cambie despues.
     *
     * @param  array<string, mixed>  $descriptor  El descriptor de la familia.
     *
     * @throws DomainException Cuando el asiento no tiene la linea del ancla,
     *                         o cuando no tiene una unica contrapartida.
     */
    public function contraparte(int $storeId, array $descriptor, int $entryId): string
    {
        $ancla = $this->ancla($storeId, $descriptor);

        $contrapartida = null;

        foreach ($this->lineas($entryId) as $linea) {
            $cuenta = (string) $linea->account_code;

            if ($cuenta === $ancla) {
                continue;
            }

            if ($contrapartida !== null) {
                throw new DomainException(DomainErrorCode::ACCOUNTING_DIAGNOSTICO_ASIENTO_ABIERTA_CONTRAPARTIDAS, [
                    'detail' => "El asiento #{$entryId} tiene mas de una contrapartida: un asiento de apertura tiene "
                    .'la cuenta de la familia y su contrapartida, y nada mas.',
                ]);
            }

            $contrapartida = $cuenta;
        }

        if ($contrapartida === null) {
            throw new DomainException(DomainErrorCode::ACCOUNTING_DIAGNOSTICO_ASIENTO_ABIERTA_SIN_FAMILIA, [
                'detail' => "El asiento #{$entryId} no tiene la linea de la cuenta de la familia ({$ancla}): "
                .'un asiento de apertura sin su cuenta no se puede corregir.',
            ]);
        }

        return $contrapartida;
    }

    /**
     * Las LINEAS de un asiento, en el orden en que se escribieron.
     *
     * @return Collection<int, object>
     */
    public function lineas(int $entryId): Collection
    {
        return $this->connection->table('ledger_lines')
            ->where('ledger_entry_id', $entryId)
            ->orderBy('id')
            ->get();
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
