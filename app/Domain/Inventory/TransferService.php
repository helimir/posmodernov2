<?php

namespace App\Domain\Inventory;

use App\Domain\Accounting\ChartOfAccounts;
use App\Domain\Accounting\LedgerWriter;
use App\Domain\Exceptions\DomainErrorCode;
use App\Domain\Exceptions\DomainException;
use App\Support\Pos\PosAmount;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use DateTimeImmutable;
use Illuminate\Database\Connection;
use Illuminate\Support\Collection;

/**
 * La TRANSFERENCIA entre almacenes: el stock se mueve de un almacen a otro.
 *
 * UNA TRANSFERENCIA MUEVE STOCK, NO DINERO. Es el MISMO inventario en otro
 * sitio: no es un ingreso, no es un gasto y no es una compra. El legacy
 * multiplicaba una CABECERA DE COMPRA por cada articulo de la transferencia,
 * de modo que el listado de compras se multiplicaba (P0 #17 del mapa
 * funcional). Aqui hay **una sola cabecera** y N lineas, y no hay compra
 * ninguna: lo que se ve en el listado de compras sigue siendo lo que se
 * compro.
 *
 * Y EL STOCK SALE DE UN LOTE CONCRETO, no de "el mas antiguo disponible"
 * como hacia el legacy: la linea nombra su LOTE DE SALIDA
 * (`transfer_items.source_lot_id`), y el COSTE de la linea es el de ESE lote
 * (nunca el precio de venta). La recepcion crea el LOTE DE DESTINO con el
 * MISMO coste, y el lote de destino sabe de que lote salio
 * (`inventory_lots.source_lot_id`): sin esa trazabilidad, el destino solo
 * sabria "que hay stock", pero no "de donde salio".
 *
 * Y EL STOCK SE MUEVE EN DOS TIEMPOS, con estados:
 *
 *  - `draft`: la transferencia esta DECLARADA y el stock no se ha movido. Se
 *    puede cancelar (no hay nada que devolver).
 *  - `in_transit`: el stock ha SALIDO del origen. Ya no esta en el origen y
 *    todavia no esta en el destino: esta en el camino. Ese es el estado que
 *    hace verdad de una transferencia, y el que impede que el mismo stock se
 *    counted dos veces.
 *  - `received`: el stock ha LLEGADO al destino, con su lote de destino.
 *  - `cancelled`: la transferencia se ha cerrado sin mover stock.
 *
 * Y LAS OPERACIONES SON ATOMICAS: todo el cuerpo vive dentro de UNA
 * transaccion. Si no hay stock suficiente, no queda cabecera, ni linea, ni
 * consumo, ni cambio de cache (el legacy escribia la cabecera y luego
 * fallaba al descontar, P0 #10).
 *
 * Y SUS FRASES SON COPY DE PANTALLA: las ve la persona en la pantalla de las
 * transferencias (la que no existe, la que no esta en transito, el lote sin
 * stock). Su frase sale del CATALOGO, con sus parametros.
 *
 * Y LA CONTABILIDAD: *el traslado se asienta en DOS partes, UNA POR TIENDA*.
 * Al CONFIRMAR (el stock sale del origen) se escribe un asiento en el ORIGEN:
 * el DEBE es la cuenta de la MERCADERIA EN TRANSITO y el HABER es la cuenta
 * del INVENTARIO del origen. Al RECIBIR (el stock llega al destino) se
 * escribe un asiento en el DESTINO: el DEBE es la cuenta del INVENTARIO del
 * destino y el HABER es la cuenta de la MERCADERIA EN TRANSITO del destino.
 *
 * Y SON DOS PORQUE EL LIBRO TIENE UNA TIENDA POR ASIENTO (`ledger_entries.
 * store_id`), y los reportes lo acotan por esa misma columna: un movimiento
 * entre dos cuentas de dos tiendas NO CABE en un asiento de una sola tienda.
 * Cada asiento CUADRA POR DENTRO, y el DEBE y el HABER son del mismo importe:
 * el del LOTE DE SALIDA (su coste por la cantidad), que es el mismo valor que
 * dice el stock en camino. Y con el DEBE del destino, la cuenta de la
 * mercaderia en transito SE VACIA en el libro de la cadena: lo que viajaba ya
 * no vale nada.
 *
 * Y LO QUE NO ES: una transferencia mueve stock, no dinero. No hay ingreso,
 * ni gasto, ni compra, ni deuda: el mismo valor viaja con el lote y el total
 * de la cadena no cambia. Su asiento es de un tipo PROPIO del catalogo
 * (`inventory_transfer`).
 *
 * Y LO QUE SE AVISA: cuando a una tienda le falta la cuenta del inventario o
 * la de la mercaderia en transito, su parte del traslado NO se asienta, y eso
 * se dice (el aviso). El HECHO no se bloquea: el stock se mueve igual (el
 * criterio de la F3-07: el hecho no se bloquea, la contabilidad se avisa).
 *
 * Los importes viajan como TEXTO decimal (`'120.0000'`), nunca como float.
 *
 * @frases copy
 */
final readonly class TransferService
{
    /**
     * La escala de las cantidades y de los costes: la de `numeric(25,4)`.
     */
    private const SCALE = 4;

    public function __construct(
        private Connection $connection,
        private StockInvariant $invariant,
        private TransferNumber $numbers,
        private ChartOfAccounts $accounts,
    ) {}

    /**
     * DECLARA una transferencia: la cabecera en borrador y sus lineas.
     *
     * REGLA que fija este metodo: *en el borrador NO se mueve nada*. El
     * stock se mueve al CONFIRMAR. Declarar una transferencia es preparar el
     * traslado, no ejecutarlo.
     *
     * Y CADA LINEA NOMBRA SU LOTE DE SALIDA, y el lote tiene que:
     *
     *  - existir,
     *  - ser del producto de la linea,
     *  - estar en el almacen ORIGEN,
     *  - y tener stock suficiente.
     *
     * Y EL PRODUCTO TIENE QUE TENER FICHA en el origen: el stock que sale
     * necesita donde vivir, y el cache del stock vive en esa ficha.
     *
     * @param  list<array{product_id: int, source_lot_id: int, quantity: string}>  $lines  Las lineas, con su lote de salida.
     *
     * @throws DomainException Cuando la transferencia no se puede declarar.
     */
    public function create(
        int $sourceStoreId,
        int $destinationStoreId,
        array $lines,
        DateTimeImmutable $transferDate,
        ?string $notes = null,
    ): TransferOutcome {
        if ($sourceStoreId === $destinationStoreId) {
            throw new DomainException(DomainErrorCode::INVENTORY_TRANSFERENCIA_MISMA_TIENDA, [
                'store' => $sourceStoreId,
            ]);
        }

        if ($lines === []) {
            throw new DomainException(DomainErrorCode::INVENTORY_TRANSFERENCIA_SIN_LINEAS, []);
        }

        $preparadas = $this->preparaLasLineas($lines, $sourceStoreId);

        return $this->connection->transaction(function () use (
            $sourceStoreId,
            $destinationStoreId,
            $preparadas,
            $transferDate,
            $notes
        ): TransferOutcome {
            $numero = $this->numbers->generate();

            // UNA SOLA CABECERA para toda la transferencia.
            $transferId = (int) $this->connection->table('transfers')->insertGetId([
                'store_id' => $sourceStoreId,
                'destination_store_id' => $destinationStoreId,
                'number' => $numero,
                'reference_no' => null,
                'transfer_date' => $transferDate->format('Y-m-d'),
                'status' => 'draft',
                'notes' => $notes,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $valor = BigDecimal::zero()->toScale(self::SCALE, RoundingMode::HALF_UP);

            foreach ($preparadas as $linea) {
                $this->connection->table('transfer_items')->insert([
                    'transfer_id' => $transferId,
                    'product_id' => $linea['product_id'],
                    // El LOTE DE SALIDA: el stock sale de un lote concreto.
                    'source_lot_id' => $linea['source_lot_id'],
                    'quantity' => $linea['quantity'],
                    // EL COSTE DEL LOTE: el que costo la mercaderia, nunca el
                    // precio de venta.
                    'unit_cost' => $linea['unit_cost'],
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                $valor = $valor
                    ->plus(BigDecimal::of($linea['unit_cost'])->multipliedBy(BigDecimal::of($linea['quantity'])))
                    ->toScale(self::SCALE, RoundingMode::HALF_UP);
            }

            return new TransferOutcome(
                transferId: $transferId,
                number: $numero,
                status: 'draft',
                value: (string) $valor,
                accountingNotice: $this->avisoContable($sourceStoreId, $destinationStoreId),
            );
        });
    }

    /**
     * CONFIRMA una transferencia: el stock SALE del almacen origen.
     *
     * REGLA que fija este metodo: *solo se confirma una vez*. La segunda
     * confirmacion no encuentra la cabecera en borrador y falla: el stock no
     * sale dos veces.
     *
     * Y EL STOCK QUE SE VA ES EL DE LOS LOTES NOMBRADOS: el consumo se hace
     * del lote de salida de cada linea, con su traza en
     * `transfer_item_lot_consumptions` (una transferencia NO es una venta: no
     * puede usar la traza de las ventas).
     *
     * Y SI NO HAY STOCK SUFICIENTE, NO SE ESCRIBE NADA: la transaccion se
     * revierte entera y la cabecera sigue en borrador.
     *
     * Y EL ASIENTO DEL ORIGEN se escribe en la MISMA transaccion del consumo:
     * el DEBE es la cuenta de la mercaderia en transito y el HABER es la del
     * inventario del origen. Sin las cuentas, el stock se mueve igual y lo
     * que se avisa es la contabilidad (el criterio de la F3-07).
     *
     * @param  int|null  $actorId  Quien despacha (quien lo registra).
     *
     * @throws DomainException Cuando la transferencia no existe, no esta en
     *                         borrador o no hay stock suficiente.
     */
    public function confirm(int $transferId, ?int $actorId = null): TransferOutcome
    {
        return $this->connection->transaction(function () use ($transferId, $actorId): TransferOutcome {
            $transfer = $this->transferencia($transferId);

            $this->exigeEstado($transfer, 'draft');

            $sourceStoreId = (int) $transfer->store_id;
            $items = $this->lineas($transferId);

            foreach ($items as $item) {
                $cantidad = $this->decimal((string) $item->quantity);
                $lotId = (int) $item->source_lot_id;

                // El LOTE, con su fila tomada: dos confirmaciones
                // simultaneas no pueden consumir el mismo stock.
                $lote = $this->connection->table('inventory_lots')
                    ->where('id', $lotId)
                    ->lockForUpdate()
                    ->first();

                if ($lote === null) {
                    throw new DomainException(DomainErrorCode::INVENTORY_TRANSFERENCIA_LOTE_INEXISTENTE, [
                        'lot' => $lotId,
                    ]);
                }

                $disponible = $this->decimal((string) $lote->available);

                if ($disponible->isLessThan($cantidad)) {
                    throw new DomainException(DomainErrorCode::INVENTORY_STOCK_INSUFICIENTE, [
                        'lot' => $lotId,
                        'available' => (string) $disponible,
                        'quantity' => (string) $cantidad,
                    ]);
                }

                // El UNICO contador de salida del lote es `quantity_consumed`:
                // el disponible es ARITMETICO (`received - consumed +
                // returned`).
                $this->connection->table('inventory_lots')
                    ->where('id', $lotId)
                    ->update([
                        'quantity_consumed' => $this->connection->raw(
                            'quantity_consumed + '.(string) $cantidad
                        ),
                        'updated_at' => now(),
                    ]);

                // LA TRAZA del consumo: de que lote salio, de que producto, de
                // que tienda y a que coste.
                $this->connection->table('transfer_item_lot_consumptions')->insert([
                    'transfer_item_id' => (int) $item->id,
                    'lot_id' => $lotId,
                    'product_id' => (int) $item->product_id,
                    'store_id' => $sourceStoreId,
                    'quantity' => (string) $cantidad,
                    'unit_cost' => (string) $this->decimal((string) $item->unit_cost),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                // El cache del origen, en la MISMA transaccion del consumo.
                $this->invariant->refresh((int) $item->product_id, $sourceStoreId);
            }

            $this->connection->table('transfers')
                ->where('id', $transferId)
                ->update([
                    'status' => 'in_transit',
                    'updated_at' => now(),
                ]);

            $valor = $this->valorDeLaTransferencia($transferId);

            // EL ASIENTO DEL ORIGEN: la mercaderia que viaja deja de estar en
            // el inventario del origen y pasa a la cuenta de la mercaderia en
            // transito. En la MISMA transaccion del consumo: o se mueven las
            // dos cosas, o no se mueve ninguna.
            $this->accounting()->asientaLaSalida(
                storeId: $sourceStoreId,
                transferId: $transferId,
                value: $valor,
                businessDate: $this->fechaDeNegocio($transfer),
                description: 'Transferencia '.(string) $transfer->number.': la mercaderia sale del almacen origen',
                actorId: $actorId,
            );

            return new TransferOutcome(
                transferId: $transferId,
                number: (string) $transfer->number,
                status: 'in_transit',
                value: $valor,
                accountingNotice: $this->avisoContable($sourceStoreId),
            );
        });
    }

    /**
     * RECIBE una transferencia: el stock LLEGA al almacen destino.
     *
     * REGLA que fija este metodo: *solo se recibe lo que esta en transito*. Un
     * borrador no se puede recibir (el stock ni siquiera ha salido) y una
     * transferencia ya recibida no se puede recibir otra vez (el lote de
     * destino no se duplica).
     *
     * Y EL LOTE DE DESTINO lo crea la RECEPCION (M29), no el despacho: mien-
     * tras la transferencia esta en transito, el stock esta en el camino.
     * Nace con el MISMO coste que el lote de salida (la riqueza de la tienda
     * no cambia con el traslado) y SIN linea de compra que lo origine.
     *
     * Y EL ASIENTO DEL DESTINO se escribe en la MISMA transaccion de la
     * recepcion: el DEBE es la cuenta del inventario del destino y el HABER es
     * la de la mercaderia en transito del destino. Con el, la cuenta de la
     * mercaderia en transito se vacia en el libro de la cadena.
     *
     * @param  int|null  $actorId  Quien recibe (quien lo registra).
     *
     * @throws DomainException Cuando la transferencia no existe o no esta en
     *                         transito.
     */
    public function receive(int $transferId, ?int $actorId = null): TransferOutcome
    {
        return $this->connection->transaction(function () use ($transferId, $actorId): TransferOutcome {
            $transfer = $this->transferencia($transferId);

            $this->exigeEstado($transfer, 'in_transit');

            $sourceStoreId = (int) $transfer->store_id;
            $destinationStoreId = (int) $transfer->destination_store_id;

            foreach ($this->lineas($transferId) as $item) {
                $productId = (int) $item->product_id;

                // La ficha del producto en la tienda DESTINO. Si no existe,
                // nace copiando la del origen: el stock que llega a un almacen
                // donde el producto no estaba dado de alta tiene que existir en
                // su ficha, o el cache de stock no tendria donde apoyarse.
                $this->aseguraLaFichaDelProducto($productId, $sourceStoreId, $destinationStoreId);

                // EL LOTE DE DESTINO: sabe de que lote de SALIDA vino y a que
                // coste salio. No viene de ninguna compra, asi que no tiene
                // linea de compra que lo origine.
                $this->connection->table('inventory_lots')->insert([
                    'product_id' => $productId,
                    'store_id' => $destinationStoreId,
                    'purchase_item_id' => null,
                    'source_lot_id' => (int) $item->source_lot_id,
                    'quantity_received' => (string) $this->decimal((string) $item->quantity),
                    'quantity_consumed' => '0.0000',
                    'quantity_returned' => '0.0000',
                    'unit_cost' => (string) $this->decimal((string) $item->unit_cost),
                    'received_at' => now(),
                    // El ORIGEN: este lote lo abre la recepcion de una
                    // transferencia. Es un dato INMUTABLE de nacimiento, no un
                    // `status` mutable (ADR-0004).
                    'origin' => 'transfer',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                // El cache del destino, en la MISMA transaccion de la
                // recepcion.
                $this->invariant->refresh($productId, $destinationStoreId);
            }

            $this->connection->table('transfers')
                ->where('id', $transferId)
                ->update([
                    'status' => 'received',
                    'updated_at' => now(),
                ]);

            $valor = $this->valorDeLaTransferencia($transferId);

            // EL ASIENTO DEL DESTINO: la mercaderia que llega entra en el
            // inventario del destino y sale de la cuenta de la mercaderia en
            // transito. En la MISMA transaccion de la recepcion.
            $this->accounting()->asientaLaEntrada(
                storeId: $destinationStoreId,
                transferId: $transferId,
                value: $valor,
                businessDate: $this->fechaDeNegocio($transfer),
                description: 'Transferencia '.(string) $transfer->number.': la mercaderia llega al almacen destino',
                actorId: $actorId,
            );

            return new TransferOutcome(
                transferId: $transferId,
                number: (string) $transfer->number,
                status: 'received',
                value: $valor,
                accountingNotice: $this->avisoContable($destinationStoreId),
            );
        });
    }

    /**
     * CANCELA una transferencia: se MARCA, no se borra.
     *
     * REGLA que fija este metodo: *solo se cancela un borrador*. Con el stock
     * en camino, cancelar seria devolver la mercaderia al origen, y eso es
     * OTRA operacion (y otra unidad): aqui el stock en camino se recibe.
     *
     * Y EL MOTIVO es OBLIGATORIO: una transferencia anulada sin motivo es una
     * transferencia que nadie sabe por que se toco.
     *
     * @throws DomainException Cuando la transferencia no existe, no esta en
     *                         borrador o el motivo esta vacio.
     */
    public function cancel(int $transferId, string $reason): TransferOutcome
    {
        $motivo = trim($reason);

        if ($motivo === '') {
            throw new DomainException(DomainErrorCode::INVENTORY_TRANSFERENCIA_CANCELACION_SIN_MOTIVO, []);
        }

        return $this->connection->transaction(function () use ($transferId, $motivo): TransferOutcome {
            $transfer = $this->transferencia($transferId);

            $this->exigeEstado($transfer, 'draft');

            // El motivo vive en `notes`: el esquema de la transferencia (M29)
            // no tiene columna de motivo ni de responsable (la de las compras
            // se anadio despues). La anulacion de una transferencia no tiene
            // su propia ficha de motivo, y queda dicho.
            $this->connection->table('transfers')
                ->where('id', $transferId)
                ->update([
                    'status' => 'cancelled',
                    'notes' => $motivo,
                    'updated_at' => now(),
                ]);

            return new TransferOutcome(
                transferId: $transferId,
                number: (string) $transfer->number,
                status: 'cancelled',
                value: $this->valorDeLaTransferencia($transferId),
            );
        });
    }

    /**
     * DEVUELVE AL ORIGEN la mercaderia que esta EN CAMINO: el traslado salio y
     * volvio.
     *
     * REGLA que fija este metodo: *devolver NO es anular*. Anular un borrador
     * es "esto nunca salio"; devolver es "esto salio y regreso", y por eso el
     * estado es `returned` y no `cancelled`: un estado que confunde las dos
     * cosas hace que la ficha no sepa donde esta el stock.
     *
     * Y EL STOCK VUELVE AL LOTE EXACTO del que salio: se lee la TRAZA
     * (`transfer_item_lot_consumptions`), que es la que dice de que lote salio
     * cada linea y cuanto. Reponerlo "en el mas antiguo disponible" o en un
     * lote nuevo seria inventar una trazabilidad que no existe. Y una linea SIN
     * traza no se puede devolver: no hay a que lote reponerla.
     *
     * Y LA CONTABILIDAD NO SE REESCRIBE: el asiento de la salida se queda
     * escrito, y la vuelta escribe OTRO asiento en el ORIGEN (el DEBE es el
     * inventario y el HABER la mercaderia en transito). El destino no recibio,
     * asi que no hay asiento suyo que revertir.
     *
     * Y ES UNA SOLA TRANSACCION: stock, libro, estado y motivo, o nada.
     *
     * Y EL MOTIVO ES OBLIGATORIO, como en la anulacion.
     *
     * @param  int|null  $actorId  Quien devuelve (quien lo registra).
     *
     * @throws DomainException Cuando la transferencia no existe, no esta en
     *                         transito, el motivo esta vacio o una linea no
     *                         tiene traza.
     */
    public function returnToOrigin(int $transferId, string $reason, ?int $actorId = null): TransferOutcome
    {
        $motivo = trim($reason);

        if ($motivo === '') {
            throw new DomainException(DomainErrorCode::INVENTORY_TRANSFERENCIA_DEVOLUCION_SIN_MOTIVO, []);
        }

        return $this->connection->transaction(function () use ($transferId, $motivo, $actorId): TransferOutcome {
            $transfer = $this->transferencia($transferId);

            $this->exigeEstado($transfer, 'in_transit');

            $sourceStoreId = (int) $transfer->store_id;

            foreach ($this->lineas($transferId) as $item) {
                // LA TRAZA de la linea: de que lote salio y cuanto. Sin traza no
                // hay a que lote reponer, y la devolucion entera se revierte.
                $trazas = $this->connection->table('transfer_item_lot_consumptions')
                    ->where('transfer_item_id', (int) $item->id)
                    ->orderBy('id')
                    ->get();

                if ($trazas->isEmpty()) {
                    throw new DomainException(DomainErrorCode::INVENTORY_TRANSFERENCIA_LINEA_SIN_TRAZA, [
                        'transfer' => $transferId,
                        'line' => (int) $item->id,
                    ]);
                }

                foreach ($trazas as $traza) {
                    $cantidad = $this->decimal((string) $traza->quantity);
                    $lotId = (int) $traza->lot_id;

                    // El LOTE, con su fila tomada: dos devoluciones simultaneas
                    // no pueden reponer el mismo stock dos veces.
                    $lote = $this->connection->table('inventory_lots')
                        ->where('id', $lotId)
                        ->lockForUpdate()
                        ->first();

                    if ($lote === null) {
                        throw new DomainException(DomainErrorCode::INVENTORY_TRANSFERENCIA_LOTE_INEXISTENTE, [
                            'lot' => $lotId,
                        ]);
                    }

                    // El stock VUELVE: el disponible es ARITMETICO
                    // (`received - consumed + returned`), y el consumo se queda
                    // escrito (el hecho de que salio no se borra).
                    $this->connection->table('inventory_lots')
                        ->where('id', $lotId)
                        ->update([
                            'quantity_returned' => $this->connection->raw(
                                'quantity_returned + '.(string) $cantidad
                            ),
                            'updated_at' => now(),
                        ]);
                }

                // El cache del origen, en la MISMA transaccion de la vuelta.
                $this->invariant->refresh((int) $item->product_id, $sourceStoreId);
            }

            $this->connection->table('transfers')
                ->where('id', $transferId)
                ->update([
                    'status' => 'returned',
                    'notes' => $motivo,
                    'updated_at' => now(),
                ]);

            $valor = $this->valorDeLaTransferencia($transferId);

            // EL ASIENTO DE LA VUELTA: en el ORIGEN, y en la MISMA transaccion
            // del stock. El de la salida no se toca.
            $this->accounting()->asientaLaVuelta(
                storeId: $sourceStoreId,
                transferId: $transferId,
                value: $valor,
                businessDate: $this->fechaDeNegocio($transfer),
                description: 'Transferencia '.(string) $transfer->number.': la mercaderia vuelve al almacen origen',
                actorId: $actorId,
            );

            return new TransferOutcome(
                transferId: $transferId,
                number: (string) $transfer->number,
                status: 'returned',
                value: $valor,
                accountingNotice: $this->avisoContable($sourceStoreId),
            );
        });
    }

    /**
     * EL STOCK EN CAMINO: lo que esta de camino, y lo que vale.
     *
     * REGLA que fija este metodo: *el stock en camino se LEE, no se deduce*.
     * El dominio dice si hay mercaderia en el camino y cuanto vale, porque el
     * valor de las existencias que van de camino es una verdad de las
     * EXISTENCIAS (el coste de los lotes de salida), y la pantalla no puede
     * inventarlo: si lo hiciera, la ficha y el inventario valorado
     * dirian dos cifras distintas.
     *
     * Y CUANDO NO HAY NADA EN CAMINO, el valor es CERO: un borrador no ha
     * movido nada, un traslado recibido ya llego y un traslado anulado nunca
     * salio.
     *
     * @throws DomainException Cuando la transferencia no existe.
     */
    public function transit(int $transferId): TransferTransit
    {
        $transfer = $this->transferencia($transferId);

        if ((string) $transfer->status !== 'in_transit') {
            return new TransferTransit(
                inTransit: false,
                value: (string) BigDecimal::zero()->toScale(self::SCALE, RoundingMode::HALF_UP),
            );
        }

        return new TransferTransit(
            inTransit: true,
            value: $this->valorDeLaTransferencia($transferId),
        );
    }

    /**
     * EL STOCK EN CAMINO DE UN AMBITO DE TIENDAS: lo que ha SALIDO de esas
     * tiendas y todavia no ha llegado.
     *
     * REGLA que fija este metodo: *el valor en camino de un informe sale de
     * `transit()`*. El informe no lo recalcula ni lo deduce: SUMA lo que el
     * dominio dice de cada traslado en transito, y por eso la ficha del
     * traslado y el informe dicen SIEMPRE la misma cifra.
     *
     * Y LO QUE CUENTA es la mercaderia que ha SALIDO del ambito: la que salio
     * de una tienda suya y todavia no ha llegado a ninguna parte. La que llega
     * de fuera no falta de su inventario: llegara.
     *
     * @param  list<int>|null  $storeIds  Las tiendas del ambito, o `null`
     *                                    cuando el alcance son todas.
     */
    public function transitOf(?array $storeIds = null): TransferTransit
    {
        $consulta = $this->connection->table('transfers')
            ->where('status', 'in_transit')
            ->orderBy('id');

        if ($storeIds !== null) {
            $consulta->whereIn('store_id', $storeIds);
        }

        $valor = BigDecimal::zero()->toScale(self::SCALE, RoundingMode::HALF_UP);
        $enCamino = false;

        foreach ($consulta->pluck('id') as $id) {
            $transito = $this->transit((int) $id);

            $enCamino = $enCamino || $transito->inTransit;

            $valor = $valor
                ->plus(BigDecimal::of($transito->value))
                ->toScale(self::SCALE, RoundingMode::HALF_UP);
        }

        return new TransferTransit(inTransit: $enCamino, value: (string) $valor);
    }

    /**
     * La TRANSFERENCIA, o un fallo si no existe.
     *
     * @throws DomainException Cuando la transferencia no existe.
     */
    private function transferencia(int $transferId): object
    {
        $transfer = $this->connection->table('transfers')->where('id', $transferId)->first();

        if ($transfer === null) {
            throw new DomainException(DomainErrorCode::INVENTORY_TRANSFERENCIA_INEXISTENTE, [
                'transfer' => $transferId,
            ]);
        }

        return $transfer;
    }

    /**
     * EXIGE un ESTADO: la operacion solo se aplica a la cabecera que esta en
     * ese estado.
     *
     * @throws DomainException Cuando la cabecera esta en otro estado.
     */
    private function exigeEstado(object $transfer, string $estado): void
    {
        if ((string) $transfer->status === $estado) {
            return;
        }

        throw new DomainException(DomainErrorCode::INVENTORY_TRANSFERENCIA_ESTADO_NO_VALIDO, [
            'transfer' => (int) $transfer->id,
            'status' => (string) $transfer->status,
        ]);
    }

    /**
     * Las LINEAS de la transferencia, en orden.
     *
     * @return Collection<int, object>
     */
    private function lineas(int $transferId): Collection
    {
        return $this->connection->table('transfer_items')
            ->where('transfer_id', $transferId)
            ->orderBy('id')
            ->get();
    }

    /**
     * Las LINEAS, preparadas y validadas.
     *
     * Y LA CANTIDAD es POSITIVA: una linea de cero no mueve nada, y una linea
     * de menos no existe.
     *
     * @param  list<array<string, mixed>>  $lines
     * @return list<array{product_id: int, source_lot_id: int, quantity: string, unit_cost: string}>
     *
     * @throws DomainException Cuando una linea no es valida.
     */
    private function preparaLasLineas(array $lines, int $sourceStoreId): array
    {
        $preparadas = [];

        foreach ($lines as $linea) {
            $productId = (int) ($linea['product_id'] ?? 0);

            if ($productId <= 0) {
                throw new DomainException(DomainErrorCode::INVENTORY_TRANSFERENCIA_LINEA_SIN_PRODUCTO, []);
            }

            $lotId = (int) ($linea['source_lot_id'] ?? 0);

            if ($lotId <= 0) {
                throw new DomainException(DomainErrorCode::INVENTORY_TRANSFERENCIA_LINEA_SIN_LOTE, []);
            }

            $cantidad = BigDecimal::of(PosAmount::declare($linea['quantity'] ?? '0', 'cantidad de la transferencia'))
                ->toScale(self::SCALE, RoundingMode::HALF_UP);

            if ($cantidad->isLessThanOrEqualTo(BigDecimal::zero())) {
                throw new DomainException(DomainErrorCode::INVENTORY_TRANSFERENCIA_LINEA_CANTIDAD_NO_POSITIVA, [
                    'product' => $productId,
                ]);
            }

            // EL PRODUCTO TIENE FICHA en el almacen origen: el stock que sale
            // necesita donde vivir.
            $this->exigeFichaDelProducto($productId, $sourceStoreId);

            // EL LOTE DE SALIDA: tiene que existir, ser del producto de la
            // linea y estar en el almacen ORIGEN.
            $lote = $this->connection->table('inventory_lots')->where('id', $lotId)->first();

            if ($lote === null) {
                throw new DomainException(DomainErrorCode::INVENTORY_TRANSFERENCIA_LOTE_INEXISTENTE, [
                    'lot' => $lotId,
                ]);
            }

            if ((int) $lote->product_id !== $productId) {
                throw new DomainException(DomainErrorCode::INVENTORY_TRANSFERENCIA_LOTE_DE_OTRO_PRODUCTO, [
                    'lot' => $lotId,
                    'product' => $productId,
                ]);
            }

            if ((int) $lote->store_id !== $sourceStoreId) {
                throw new DomainException(DomainErrorCode::INVENTORY_TRANSFERENCIA_LOTE_DE_OTRA_TIENDA, [
                    'lot' => $lotId,
                    'store' => $sourceStoreId,
                ]);
            }

            $disponible = $this->decimal((string) $lote->available);

            if ($disponible->isLessThan($cantidad)) {
                throw new DomainException(DomainErrorCode::INVENTORY_TRANSFERENCIA_LOTE_SIN_STOCK, [
                    'lot' => $lotId,
                    'available' => (string) $disponible,
                ]);
            }

            $preparadas[] = [
                'product_id' => $productId,
                'source_lot_id' => $lotId,
                'quantity' => (string) $cantidad,
                // EL COSTE DEL LOTE DE SALIDA: el que costo la mercaderia.
                'unit_cost' => (string) $this->decimal((string) $lote->unit_cost),
            ];
        }

        return $preparadas;
    }

    /**
     * El PRODUCTO TIENE FICHA en la tienda: el stock necesita donde vivir.
     *
     * @throws DomainException Cuando el producto no tiene ficha.
     */
    private function exigeFichaDelProducto(int $productId, int $storeId): void
    {
        $existe = $this->connection->table('product_stores')
            ->where('product_id', $productId)
            ->where('store_id', $storeId)
            ->exists();

        if ($existe) {
            return;
        }

        throw new DomainException(DomainErrorCode::INVENTORY_TRANSFERENCIA_PRODUCTO_FUERA_DE_ORIGEN, [
            'product' => $productId,
            'store' => $storeId,
        ]);
    }

    /**
     * La ficha del producto (`product_stores`) en la tienda destino.
     *
     * El legacy (`_inc/transfer.php:59-121`) creaba la ficha del destino si no
     * existia, copiando los datos comerciales del origen. Se conserva esa
     * regla: el cache del stock vive en esa ficha, asi que sin ella el stock
     * que llega seria invisible en el destino.
     *
     * @throws DomainException Cuando el producto no tiene ficha en el origen.
     */
    private function aseguraLaFichaDelProducto(int $productId, int $sourceStoreId, int $destinationStoreId): void
    {
        $existe = $this->connection->table('product_stores')
            ->where('product_id', $productId)
            ->where('store_id', $destinationStoreId)
            ->exists();

        if ($existe) {
            return;
        }

        $origen = $this->connection->table('product_stores')
            ->where('product_id', $productId)
            ->where('store_id', $sourceStoreId)
            ->first();

        if ($origen === null) {
            throw new DomainException(DomainErrorCode::INVENTORY_TRANSFERENCIA_PRODUCTO_FUERA_DE_ORIGEN, [
                'product' => $productId,
                'store' => $sourceStoreId,
            ]);
        }

        $this->connection->table('product_stores')->insert([
            'product_id' => $productId,
            'store_id' => $destinationStoreId,
            'tax_category_id' => $origen->tax_category_id,
            'purchase_price' => $origen->purchase_price,
            'sell_price' => $origen->sell_price,
            'quantity_in_stock' => '0.0000',
            'status' => $origen->status,
            'sort_order' => $origen->sort_order,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * EL AVISO DE CONTABILIDAD: a la tienda le falta la cuenta con la que
     * asentar su parte del traslado.
     *
     * Y CUANDO LE FALTA, EL AVISO es el de las CUENTAS QUE FALTAN: lo que no
     * se puede asentar se dice, no se inventa.
     *
     * Y EL HECHO NO SE BLOQUEA: el stock se mueve igual, y lo que se avisa es
     * la contabilidad (el criterio de la F3-07).
     */
    private function avisoContable(int ...$storeIds): ?string
    {
        foreach ($storeIds as $storeId) {
            if ($this->accounting()->cuentas($storeId) === null) {
                return TransferNotice::CUENTAS_FALTANTES;
            }
        }

        return null;
    }

    /**
     * La CONTABILIDAD del traslado, con los mismos colaboradores y la misma
     * conexion que el servicio: el asiento se escribe dentro de la
     * transaccion del movimiento del stock.
     */
    private function accounting(): TransferAccounting
    {
        return new TransferAccounting($this->accounts, new LedgerWriter($this->connection));
    }

    /**
     * La FECHA DE NEGOCIO del traslado: la de su cabecera.
     *
     * Y ES UN DATO DEL TRASLADO, no un calculo: los dos asientos del traslado
     * (el del origen y el del destino) son dos mitades de UN hecho, y un
     * hecho tiene una fecha.
     */
    private function fechaDeNegocio(object $transfer): DateTimeImmutable
    {
        return new DateTimeImmutable((string) $transfer->transfer_date);
    }

    /**
     * El VALOR de la mercaderia de la transferencia: el coste de las
     * existencias que cambian de sitio (NO es un importe que se mueve).
     */
    private function valorDeLaTransferencia(int $transferId): string
    {
        $valor = BigDecimal::zero()->toScale(self::SCALE, RoundingMode::HALF_UP);

        foreach ($this->lineas($transferId) as $linea) {
            $valor = $valor
                ->plus(
                    BigDecimal::of((string) $linea->unit_cost)
                        ->multipliedBy(BigDecimal::of((string) $linea->quantity))
                )
                ->toScale(self::SCALE, RoundingMode::HALF_UP);
        }

        return (string) $valor;
    }

    /**
     * Una cantidad como decimal con la escala de la columna.
     */
    private function decimal(string $value): BigDecimal
    {
        return BigDecimal::of($value)->toScale(self::SCALE, RoundingMode::HALF_UP);
    }
}
