<?php

namespace App\Domain\Inventory;

use App\Domain\Exceptions\DomainErrorCode;
use App\Domain\Exceptions\DomainException;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use DateTimeImmutable;
use Illuminate\Database\Connection;

/**
 * El LOTE DE APERTURA: el stock con el que arranca una tienda.
 *
 * REGLA que fija esta clase: *el stock del v2 es la SUMA de los lotes*, y un
 * lote lo abre un hecho. Los hechos que abrir lotes eran la compra y la
 * transferencia, asi que un saldo de apertura CERTIFICADO no tenia camino: la
 * cifra certificada se quedaba en `opening_balances` (el ACTA) y el estado
 * operativo del stock seguia en cero. Esta clase es ese camino.
 *
 * Y EL LOTE DE APERTURA LLEVA SU ORIGEN (`opening`): un lote sin origen no se
 * puede auditar, y el origen es un dato INMUTABLE de nacimiento, no un
 * `status` mutable (ADR-0004).
 *
 * EL COSTE UNITARIO sale del VALOR certificado: `valor / cantidad`, con
 * `BigDecimal` a escala 4 y redondeo half-up. El legacy NO tiene el valor del
 * inventario (solo el CONTADOR), asi que el valor lo certifica la direccion
 * financiera del cliente, y el coste unitario es la division de esa cifra.
 *
 * Y LA FECHA del lote es la de la cifra certificada (`as_of`): el lote es tan
 * viejo como el saldo que lo creo, y por eso el FIFO lo gasta antes que
 * cualquier compra posterior.
 *
 * Y SUS FRASES SON DIAGNOSTICOS DE OPERADOR: el lote de apertura se abre
 * desde la consola, con el saldo de apertura, y su fallo no lo ve ninguna
 * pantalla.
 *
 * El CRITERIO es el de QUIEN LEE EL TEXTO: una frase que una persona puede
 * leer en una pantalla es copy; una frase que solo ve el operador en la
 * consola o en el log es un diagnostico (y vive en el `detail` del codigo).
 *
 * @frases diagnostico
 */
final readonly class OpeningLotService
{
    /** La escala de las columnas: `numeric(25,4)`. */
    private const SCALE = 4;

    /** El ORIGEN del lote de apertura. */
    public const ORIGEN = 'opening';

    public function __construct(
        private Connection $connection,
        private StockInvariant $invariant,
    ) {}

    /**
     * Abre el LOTE DE APERTURA de un producto con la cantidad y el valor
     * certificados.
     *
     * REGLAS que fija este metodo:
     *
     *  1. La CANTIDAD es la certificada: el contador del legacy, que es lo
     *     unico que el legacy tiene del stock.
     *  2. El COSTE UNITARIO es el VALOR certificado dividido entre la
     *     cantidad, a escala 4 y half-up. Un `float` no es dinero: el
     *     redondeo del motor de impuestos es half-up, no un truncamiento.
     *  3. El VALOR no puede ser NEGATIVO: un inventario no vale lo que no
     *     vale, y un coste unitario negativo envenena el FIFO.
     *  4. La FECHA del lote es la de la cifra certificada.
     *  5. El cache del stock se refresca DESPUES de escribir el lote, en la
     *     MISMA transaccion: el cache se deriva de los lotes, nunca al reves.
     *
     * @param  string  $quantity  La cantidad certificada, como texto decimal.
     * @param  string  $value  El valor certificado, como texto decimal.
     * @param  DateTimeImmutable  $asOf  La fecha de la cifra certificada.
     * @param  int  $openingBalanceId  La CERTIFICACION que origina el lote: el
     *                                 lote dice de que certificacion viene, y
     *                                 sin esa referencia el aplicador no sabe
     *                                 que ha aplicado.
     *
     * @throws DomainException Cuando la cantidad no es positiva o el valor
     *                         es negativo.
     */
    public function open(
        int $storeId,
        int $productId,
        string $quantity,
        string $value,
        DateTimeImmutable $asOf,
        int $openingBalanceId,
    ): int {
        $cantidad = BigDecimal::of($quantity)->toScale(self::SCALE, RoundingMode::HALF_UP);
        $importe = BigDecimal::of($value)->toScale(self::SCALE, RoundingMode::HALF_UP);

        if ($cantidad->isLessThanOrEqualTo(BigDecimal::zero())) {
            throw new DomainException(DomainErrorCode::INVENTORY_DIAGNOSTICO_LOTE_APERTURA_CANTIDAD_NO_POSITIVA, [
                'detail' => "El lote de apertura del producto {$productId} necesita una cantidad MAYOR que cero: "
                .'un lote de nada no es un lote.',
            ]);
        }

        if ($importe->isNegative()) {
            throw new DomainException(DomainErrorCode::INVENTORY_DIAGNOSTICO_LOTE_APERTURA_VALOR_NEGATIVO, [
                'detail' => "El valor certificado del producto {$productId} es NEGATIVO: "
                .'el inventario no vale lo que no vale.',
            ]);
        }

        // EL COSTE UNITARIO: el valor certificado entre la cantidad
        // certificada. Con `BigDecimal`, a escala 4 y half-up.
        $coste = $importe
            ->dividedBy($cantidad, self::SCALE, RoundingMode::HALF_UP)
            ->toScale(self::SCALE, RoundingMode::HALF_UP);

        $loteId = (int) $this->connection->table('inventory_lots')->insertGetId([
            'product_id' => $productId,
            'store_id' => $storeId,
            // El lote de apertura NO viene de una compra ni de una
            // transferencia: su hecho es el saldo certificado.
            'purchase_item_id' => null,
            'source_lot_id' => null,
            'quantity_received' => (string) $cantidad,
            'quantity_consumed' => '0.0000',
            'quantity_returned' => '0.0000',
            'unit_cost' => (string) $coste,
            'received_at' => $asOf->format('Y-m-d H:i:sP'),
            'origin' => self::ORIGEN,
            // LA CERTIFICACION que lo origino: el hecho dice de donde vino.
            'opening_balance_id' => $openingBalanceId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // EL CACHE del stock, en la MISMA transaccion del lote.
        $this->invariant->refresh($productId, $storeId);

        return $loteId;
    }
}
