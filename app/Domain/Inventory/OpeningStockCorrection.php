<?php

namespace App\Domain\Inventory;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Connection;

/**
 * LA CORRECCION del stock de apertura: un CONSUMO, no un reBAJO.
 *
 * EL HUECO QUE ESTA CLASE CIERRA: un lote de apertura NO se puede reBAJAR. Su
 * `origin` es un dato INMUTABLE de nacimiento (ADR-0004) y `available >= 0`
 * prohibe lo negativo, asi que rebajar el lote de apertura es imposible: lo
 * que entro en el almacen sigue siendo lo que entro. Y una certificacion
 * corregida a la baja (el acta vuelve a firmarse con menos unidades) tiene que
 * dejar el almacen con lo que dice el acta: eso es un CONSUMO, y el consumo es
 * del FIFO (el lote mas antiguo, el disponible).
 *
 * Y EL CONSUMO TIENE SUS REGLAS, y no son las de esta clase: son las del FIFO
 * (`LotFifoAllocator`), que es la UNICA implementacion del consumo. Aqui solo
 * se escribe la TRAZA del consumo de correccion
 * (`opening_balance_lot_consumptions`), que es lo que permite distinguirlo de
 * una VENTA (que tambien consume el lote) y, por eso, medir lo que la
 * certificacion puso en el almacen.
 *
 * Y EL CONSUMO Y LA TRAZA van en la MISMA transaccion que el asiento de
 * correccion: o entra el estado operativo y el libro, o no entra ninguno.
 *
 * Y EL CACHE del stock se refresca DESPUES de consumir, en la MISMA
 * transaccion: el cache se deriva de los lotes, nunca al reves.
 */
final readonly class OpeningStockCorrection
{
    /** La escala de las columnas: `numeric(25,4)`. */
    private const SCALE = 4;

    public function __construct(private Connection $connection) {}

    /**
     * CONSUME del almacen la diferencia entre el ACTA y el estado operativo.
     *
     * REGLA que fija este metodo: *lo que BAJA se CONSUME, y lo que sube no se
     * toca*. Un delta de CERO no es un consumo (la correccion es idempotente),
     * y un delta POSITIVO (el acta dice mas unidades de las que hay) no es un
     * consumo: anadir stock es otro hecho (un lote nuevo), y ese no se inventa
     * aqui.
     *
     * @param  string  $quantity  Cuantas unidades se llevan del almacen, como
     *                            texto decimal.
     * @param  int  $openingBalanceId  La CERTIFICACION que origino el consumo.
     * @return list<array{id: int, lot_id: int, quantity: string, unit_cost: string}>
     *                                                                                La traza por lote.
     */
    public function consume(int $storeId, int $productId, string $quantity, int $openingBalanceId): array
    {
        $wanted = BigDecimal::of($quantity)->toScale(self::SCALE, RoundingMode::HALF_UP);

        if ($wanted->isZero() || $wanted->isNegative()) {
            return [];
        }

        // EL CONSUMO es el del FIFO: el lote mas antiguo, el disponible, y el
        // bloqueo que hace que dos cajas no se lleven las mismas unidades.
        $taken = (new LotFifoAllocator($this->connection))
            ->allocate($productId, $storeId, (string) $wanted);

        // Y LA TRAZA: que certificacion, que lote, cuanto y a que coste. Sin
        // ella, este consumo seria indistinguible de una venta.
        $traza = [];

        foreach ($taken as $lote) {
            $traza[] = [
                'id' => (int) $this->connection->table('opening_balance_lot_consumptions')->insertGetId([
                    'opening_balance_id' => $openingBalanceId,
                    'lot_id' => $lote['lot_id'],
                    'product_id' => $productId,
                    'store_id' => $storeId,
                    'quantity' => $lote['quantity'],
                    'unit_cost' => $lote['unit_cost'],
                    'created_at' => now(),
                    'updated_at' => now(),
                ]),
                'lot_id' => $lote['lot_id'],
                'quantity' => $lote['quantity'],
                'unit_cost' => $lote['unit_cost'],
            ];
        }

        // EL CACHE del stock, en la MISMA transaccion del consumo.
        (new StockInvariant($this->connection))->refresh($productId, $storeId);

        return $traza;
    }
}
