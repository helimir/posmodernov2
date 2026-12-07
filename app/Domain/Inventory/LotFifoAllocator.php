<?php

namespace App\Domain\Inventory;

use App\Domain\Exceptions\DomainErrorCode;
use App\Domain\Exceptions\DomainException;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Connection;

/**
 * La regla FIFO del stock por lotes, SIN traza.
 *
 * Este collaborator es la UNICA implementacion del consumo FIFO: la usa la
 * venta (`LotConsumer`). La regla es una sola y no puede vivir en dos sitios:
 * si el FIFO de la venta y el de otro camino se desincronizasen, el mismo
 * lote se consumiria dos veces.
 *
 * Y LA TRANSFERENCIA NO USA ESTA REGLA (F3-39): la transferencia declara el
 * LOTE DE SALIDA de cada linea (la mercaderia que se traslada es la que se
 * nombra, no "la mas antigua que haya"), asi que su consumo lo hace la
 * linea, sobre su lote.
 *
 * El orden es por ANTIGUEDAD y, a igualdad, por id: `ORDER BY received_at
 * ASC, id ASC`. El desempate por id es lo que hace el consumo determinista:
 * sin el, dos operaciones concurrentes podrian tomar lotes distintos de la
 * misma fecha y el resultado dependeria del plan de ejecucion.
 *
 * El bloqueo es `FOR UPDATE SKIP LOCKED`: si otro proceso tiene el lote
 * tomado, este lo salta y sigue con el siguiente. Con 5 unidades disponibles
 * y dos salidas concurrentes de 4, la que encuentra lotes toma lo que hay y
 * la que no encuentra dice "stock insuficiente" en vez de esperar. Sin salida
 * por encima del stock, nunca por sobrevente.
 *
 * Aqui NO se escribe la traza: este collaborator solo dice DE QUE LOTE sale
 * CUANTO y CUANTO CUESTA. La traza la escribe el llamador, en la tabla que
 * le corresponde: una venta escribe en `sale_item_lot_consumptions`.
 *
 * El legacy no hacia esto: su `UPDATE` de consumo no filtraba por el id del
 * lote y tocaba TODOS los lotes activos del producto (defecto H1, ADR-0004).
 *
 * Y SUS FRASES SON COPY DE PANTALLA: lo ve el CAJERO en el mostrador: la
 * venta que no tiene stock suficiente en los lotes.
 *
 * El CRITERIO es el de QUIEN LEE EL TEXTO: una frase que una persona puede
 * leer en una pantalla es copy; una frase que solo ve el operador en la
 * consola o en el log es un diagnostico (y vive en el `detail` del codigo).
 *
 * @frases copy
 */
final readonly class LotFifoAllocator
{
    /**
     * La escala de las cantidades: la de la columna `numeric(25,4)`.
     */
    private const SCALE = 4;

    public function __construct(private Connection $connection) {}

    /**
     * Consume la cantidad indicada del producto en la tienda.
     *
     * El consumo y el descuento del lote ocurren en la MISMA transaccion: si
     * se hicieran en transacciones distintas, otro proceso podria consumir
     * entre medias lo que este ya ha tomado.
     *
     * @param  string  $quantity  Cantidad a consumir, como decimal.
     * @return list<array{lot_id: int, quantity: string, unit_cost: string}> El plan por lote.
     *
     * @throws DomainException Cuando no hay stock suficiente.
     */
    public function allocate(int $productId, int $storeId, string $quantity): array
    {
        $wanted = BigDecimal::of($quantity)->toScale(self::SCALE, RoundingMode::HALF_UP);

        if ($wanted->isZero() || $wanted->isNegative()) {
            return [];
        }

        $taken = [];

        $this->connection->transaction(function () use ($productId, $storeId, $wanted, &$taken): void {
            $lots = $this->connection->select(
                'SELECT id, available, unit_cost FROM inventory_lots'
                .' WHERE product_id = ? AND store_id = ? AND available > 0'
                .' ORDER BY received_at ASC, id ASC'
                .' FOR UPDATE SKIP LOCKED',
                [$productId, $storeId]
            );

            $remaining = $wanted;

            foreach ($lots as $lot) {
                if ($remaining->isZero()) {
                    break;
                }

                $available = BigDecimal::of((string) $lot->available)->toScale(self::SCALE, RoundingMode::HALF_UP);

                if ($available->isZero() || $available->isNegative()) {
                    continue;
                }

                // Multi-lote: el lote se agota y se sigue con el siguiente.
                $here = $available->isLessThanOrEqualTo($remaining) ? $available : $remaining;

                $this->connection->table('inventory_lots')
                    ->where('id', $lot->id)
                    ->update([
                        'quantity_consumed' => $this->connection->raw(
                            'quantity_consumed + '.(string) $here
                        ),
                        'updated_at' => now(),
                    ]);

                $taken[] = [
                    'lot_id' => (int) $lot->id,
                    'quantity' => (string) $here,
                    'unit_cost' => $this->decimal($lot->unit_cost),
                ];

                $remaining = $remaining->minus($here);
            }

            if ($remaining->isPositive()) {
                // Se deshace todo: la transaccion se revierte sola.
                throw new DomainException(DomainErrorCode::INVENTORY_STOCK_INSUFICIENTE, []);
            }
        });

        return $taken;
    }

    /**
     * Un decimal con la escala de la columna, sin notacion cientifica.
     */
    private function decimal(mixed $value): string
    {
        return (string) BigDecimal::of((string) $value)->toScale(self::SCALE, RoundingMode::HALF_UP);
    }
}
