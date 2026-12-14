<?php

namespace App\Domain\Inventory;

use App\Domain\Accounting\ChartOfAccounts;
use App\Domain\Accounting\Enums\AccountRole;
use App\Domain\Accounting\LedgerWriter;
use Brick\Math\BigDecimal;
use DateTimeImmutable;

/**
 * La CONTABILIDAD DE UN TRASLADO: DOS asientos, UNO POR TIENDA.
 *
 * EL HUECO que esta clase cierra: un traslado EN TRANSITO es un stock que no
 * esta en NINGUNA capa (ni en el almacen origen, de donde ya salio, ni en el
 * almacen destino, donde todavia no llego) y su VALOR falta del inventario
 * valorado (que se deriva de los lotes). Y el LIBRO tampoco lo decia: la
 * mercaderia que viajaba no estaba en ninguna cuenta. Un traslado sin asiento
 * es un stock que la contabilidad no puede ver.
 *
 * Y EL TRASLADO SE ASIENTA EN DOS PARTES, UNA POR TIENDA:
 *
 *  - AL CONFIRMAR (el stock sale del origen): un asiento en el ORIGEN, con el
 *    DEBE en la cuenta de la MERCADERIA EN TRANSITO y el HABER en la cuenta
 *    del INVENTARIO del origen;
 *
 *  - AL RECIBIR (el stock llega al destino): un asiento en el DESTINO, con el
 *    DEBE en la cuenta del INVENTARIO del destino y el HABER en la cuenta de
 *    la MERCADERIA EN TRANSITO del destino.
 *
 * Y SON DOS ASIENTOS PORQUE EL LIBRO GUARDA UNA TIENDA POR ASIENTO
 * (`ledger_entries.store_id`), y los reportes lo acotan por esa misma columna:
 * un movimiento entre dos cuentas de dos tiendas NO CABE en un asiento de una
 * sola tienda. Cada asiento CUADRA POR DENTRO, y el DEBE y el HABER son del
 * mismo importe.
 *
 * Y EL IMPORTE ES EL DEL LOTE DE SALIDA (su coste por la cantidad), que es el
 * mismo valor que dice el stock en camino (`TransferTransit`): el dominio no
 * dice dos cifras. Y con el DEBE del destino, la cuenta de la mercaderia en
 * transito SE VACIA en el libro de la cadena: lo que viajaba ya no vale nada.
 *
 * Y EL TRASLADO NO ES UNA COMPRA, NI UN INGRESO, NI UN GASTO: su asiento es de
 * un tipo PROPIO del catalogo (`inventory_transfer`), y el libro no recibe ni
 * compras, ni ingresos, ni gastos.
 *
 * Y SI LA TIENDA NO TIENE LAS CUENTAS, EL ASIENTO NO SE ESCRIBE: el hecho ya
 * esta escrito (el stock se movio), y lo que se avisa es la contabilidad. Es el
 * criterio de la F3-07, el mismo de una compra sin cuentas en el plan.
 *
 * Los importes viajan como TEXTO decimal (`'120.0000'`), nunca como float.
 */
final readonly class TransferAccounting
{
    /**
     * El TIPO del asiento del traslado, en el catalogo `ledger_entry_types`.
     */
    public const TIPO_DE_ASIENTO = 'inventory_transfer';

    /**
     * El HECHO que origina el movimiento: la cabecera de la transferencia.
     */
    public const REFERENCIA = 'transfer';

    public function __construct(
        private ChartOfAccounts $accounts,
        private LedgerWriter $ledger,
    ) {}

    /**
     * EL ASIENTO DE LA SALIDA: el que se escribe en el almacen ORIGEN.
     *
     * REGLA que fija este metodo: *el DEBE es la mercaderia en transito y el
     * HABER es el inventario del origen*. El stock sale de la tienda, pero no
     * deja de ser suyo: cambia de sitio, no de valor.
     *
     * Y SI LA TIENDA NO TIENE LAS CUENTAS, NO HAY ASIENTO: el hecho esta
     * escrito, y lo que se avisa es la contabilidad (el criterio de la F3-07).
     *
     * @param  string  $value  El valor de la mercaderia que viaja (texto decimal).
     * @return int|null El id del asiento, o `null` si no se ha escrito.
     */
    public function asientaLaSalida(
        int $storeId,
        int $transferId,
        string $value,
        DateTimeImmutable $businessDate,
        string $description,
        ?int $actorId = null,
    ): ?int {
        $cuentas = $this->cuentas($storeId);

        if ($cuentas === null) {
            return null;
        }

        return $this->escribe(
            storeId: $storeId,
            transferId: $transferId,
            value: $value,
            businessDate: $businessDate,
            description: $description,
            actorId: $actorId,
            lineas: [
                ['account' => $cuentas['transito'], 'debit' => $value, 'credit' => '0'],
                ['account' => $cuentas['inventario'], 'debit' => '0', 'credit' => $value],
            ],
        );
    }

    /**
     * EL ASIENTO DE LA ENTRADA: el que se escribe en el almacen DESTINO.
     *
     * REGLA que fija este metodo: *el DEBE es el inventario del destino y el
     * HABER es la mercaderia en transito del destino*. El stock ya no esta en
     * la calle: ha llegado, y la calle se queda sin mercaderia.
     *
     * Y SI LA TIENDA NO TIENE LAS CUENTAS, NO HAY ASIENTO: el hecho esta
     * escrito, y lo que se avisa es la contabilidad (el criterio de la F3-07).
     *
     * @param  string  $value  El valor de la mercaderia que llega (texto decimal).
     * @return int|null El id del asiento, o `null` si no se ha escrito.
     */
    public function asientaLaEntrada(
        int $storeId,
        int $transferId,
        string $value,
        DateTimeImmutable $businessDate,
        string $description,
        ?int $actorId = null,
    ): ?int {
        $cuentas = $this->cuentas($storeId);

        if ($cuentas === null) {
            return null;
        }

        return $this->escribe(
            storeId: $storeId,
            transferId: $transferId,
            value: $value,
            businessDate: $businessDate,
            description: $description,
            actorId: $actorId,
            lineas: [
                ['account' => $cuentas['inventario'], 'debit' => $value, 'credit' => '0'],
                ['account' => $cuentas['transito'], 'debit' => '0', 'credit' => $value],
            ],
        );
    }

    /**
     * LAS CUENTAS con las que la tienda asienta su parte del traslado.
     *
     * REGLA que fija este metodo: *las dos cuentas son del PLAN de la tienda*,
     * y el plan es un DATO: si a la tienda le falta una, NO HAY ASIENTO (y se
     * avisa), pero no se inventa ninguna cuenta.
     *
     * @return array{inventario: string, transito: string}|null
     */
    public function cuentas(int $storeId): ?array
    {
        $roles = $this->accounts->roles($storeId);

        $inventario = trim((string) ($roles[AccountRole::Inventory->value] ?? ''));
        $transito = trim((string) ($roles[AccountRole::InventoryInTransit->value] ?? ''));

        if ($inventario === '' || $transito === '') {
            return null;
        }

        return ['inventario' => $inventario, 'transito' => $transito];
    }

    /**
     * EL ASIENTO DE LA VUELTA: el que REVIERTE la salida, en el almacen ORIGEN.
     *
     * REGLA que fija este metodo: *un hecho no se reescribe, se revierte con
     * OTRO hecho*. El asiento de la salida (el de la F3-47) se queda escrito
     * tal cual, y la devolucion escribe el suyo: el DEBE es el INVENTARIO del
     * origen y el HABER la MERCADERIA EN TRANSITO. Con los dos, la cuenta del
     * transito del origen vuelve a CERO y el stock esta otra vez en su almacen.
     *
     * Y EL DESTINO NO TIENE ASIENTO QUE REVERTIR: no recibio, asi que su libro
     * no se toco nunca.
     *
     * Y SI LA TIENDA NO TIENE LAS CUENTAS, NO HAY ASIENTO: el hecho esta
     * escrito, y lo que se avisa es la contabilidad (el criterio de la F3-07).
     *
     * @param  string  $value  El valor de la mercaderia que vuelve (texto decimal).
     * @return int|null El id del asiento, o `null` si no se ha escrito.
     */
    public function asientaLaVuelta(
        int $storeId,
        int $transferId,
        string $value,
        DateTimeImmutable $businessDate,
        string $description,
        ?int $actorId = null,
    ): ?int {
        $cuentas = $this->cuentas($storeId);

        if ($cuentas === null) {
            return null;
        }

        return $this->escribe(
            storeId: $storeId,
            transferId: $transferId,
            value: $value,
            businessDate: $businessDate,
            description: $description,
            actorId: $actorId,
            lineas: [
                ['account' => $cuentas['inventario'], 'debit' => $value, 'credit' => '0'],
                ['account' => $cuentas['transito'], 'debit' => '0', 'credit' => $value],
            ],
        );
    }

    /**
     * ESCRIBE el asiento del traslado.
     *
     * Y UN VALOR DE CERO NO SE ASIENTA: el libro no admite lineas a cero, y
     * sin movimiento no hay nada que asentar.
     */
    private function escribe(
        int $storeId,
        int $transferId,
        string $value,
        DateTimeImmutable $businessDate,
        string $description,
        ?int $actorId,
        array $lineas,
    ): ?int {
        if (BigDecimal::of($value)->isZero()) {
            return null;
        }

        return $this->ledger->write(
            entryType: self::TIPO_DE_ASIENTO,
            storeId: $storeId,
            occurredAt: new DateTimeImmutable('now'),
            businessDate: $businessDate,
            lines: $lineas,
            referenceType: self::REFERENCIA,
            referenceId: $transferId,
            actorId: $actorId,
            description: $description,
        );
    }
}
