<?php

namespace App\Domain\Order;

use App\Domain\Exceptions\DomainErrorCode;
use App\Domain\Exceptions\DomainException;
use App\Domain\Fiscal\NumberSeries;
use Illuminate\Database\Connection;

/**
 * El DOMINIO del pedido: el compromiso comercial del cliente.
 *
 * REGLA que fija esta clase: *un pedido NO es una venta*. Un pedido es el
 * compromiso del cliente, con su numero y su precio, y NO toca la venta, ni el
 * documento fiscal, ni el stock, ni la caja, ni el asiento. Lo que cobra es la
 * venta que sale de el (F3-67-c).
 *
 * Y POR QUE ESTA CLASE ESTA EN EL DOMINIO, Y NO EN EL BORDE: las reglas de un
 * pedido son REGLAS DE NEGOCIO, y las reglas de negocio viven aqui:
 *
 *  - EL NUMERO ES DE SU PROPIA SERIE. El papel de esa serie es `order`, y NO
 *    `document`: un pedido que nadie convierte no puede quemar un correlativo
 *    FISCAL. Y el dominio COMPRUEBA el papel antes de reservar, porque el que
 *    quemaria el correlativo fiscal seria un documento que no es una venta.
 *  - LOS PRECIOS QUEDAN CONGELADOS. El precio unitario de cada linea es el
 *    del momento de pedir, y se cobra TAL CUAL: un pedido es un COMPROMISO de
 *    precio, no una cortesia.
 *  - LA MAQUINA DE ESTADOS ES DEL PEDIDO (ADR-0007): `placed`, `confirmed`,
 *    `converted` y `cancelled`. No es una cotizacion con una bandera, y el
 *    estado DICE lo que se puede hacer.
 *  - LA TIENDA ES PARTE DE LA IDENTIDAD: un pedido es de una tienda, y el
 *    cajero de otra no lo ve ni lo puede cobrar.
 *
 * Y LO QUE NO HACE, Y POR QUE:
 *
 *  - NO COBRA: la venta la escribe `CheckoutService`, que es el unico que
 *    escribe ventas, asientos, stock y caja.
 *  - NO RESERVA STOCK: el stock lo consume la VENTA, con su FIFO y su traza
 *    de lotes. Pedir no aparta mercaderia.
 *  - NO ESCRIBE ASENTOS NI MUEVE LA CAJA: un compromiso no es un hecho
 *    contable.
 *  - NO BORRA: un pedido se cancela, con su motivo (ADR-0007).
 *
 * @frases copy
 */
final readonly class OrderService
{
    /**
     * Los digitos de la REFERENCIA: el numero del pedido, con ceros delante
     * ("PED-000001").
     */
    private const DIGITOS_DE_LA_REFERENCIA = 6;

    public function __construct(
        private Connection $connection,
        private NumberSeries $numberSeries,
    ) {}

    /**
     * RECIBE el pedido: el compromiso del cliente, con su numero y sus lineas.
     *
     * REGLA que fija este metodo: *recibir un pedido NO es vender*. Lo que se
     * escribe son las dos tablas del pedido y su traza de numero: no hay
     * venta, ni documento fiscal, ni asiento, ni cambio de stock.
     *
     * @return array<string, mixed> El resumen del pedido recibido.
     *
     * @throws DomainException Cuando el pedido no tiene lineas, ni cliente, o
     *                         el cliente o un producto no son de esta tienda,
     *                         o la serie no es de pedidos.
     */
    public function place(OrderInput $input): array
    {
        if ($input->lines === []) {
            throw new DomainException(DomainErrorCode::ORDER_SIN_LINEAS, []);
        }

        if ($input->customerId === null) {
            throw new DomainException(DomainErrorCode::ORDER_SIN_CLIENTE, []);
        }

        // LA SERIE: la de los PEDIDOS, y solo ella. El papel se comprueba
        // ANTES de reservar, porque reservar en la serie del documento
        // quemaria un correlativo fiscal con un pedido que no es una venta.
        $prefijo = $this->prefijoDeLaSerieDePedidos($input->seriesId);

        $this->exigeElClienteDeLaTienda($input->storeId, $input->customerId);

        foreach ($input->lines as $linea) {
            $this->exigeElProductoDeLaTienda($input->storeId, $linea->productId);
        }

        return $this->connection->transaction(function () use ($input, $prefijo): array {
            // 1. EL NUMERO: de SU serie, con el motor atomico (`NumberSeries`),
            //    que deja la traza de la reserva en la MISMA sentencia que
            //    avanza el contador.
            $numero = $this->numberSeries->reserve($input->seriesId, $input->actorId);

            $referencia = $prefijo.str_pad((string) $numero, self::DIGITOS_DE_LA_REFERENCIA, '0', STR_PAD_LEFT);

            // 2. LA CABECERA.
            $orderId = (int) $this->connection->table('orders')->insertGetId([
                'store_id' => $input->storeId,
                'customer_id' => $input->customerId,
                'series_id' => $input->seriesId,
                'number' => $numero,
                'reference_no' => $referencia,
                'status' => OrderStatus::Placed->value,
                'business_date' => $input->businessDate,
                'placed_at' => $input->placedAt,
                'notes' => $input->notes,
                'created_by' => $input->actorId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            // 3. LA TRAZA del numero, enlazada al pedido. Sin este enlace,
            //    "este numero" y "este pedido" serian dos hechos que nadie
            //    puede juntar.
            $this->numberSeries->link($input->seriesId, $numero, 'order', $orderId);

            // 4. LAS LINEAS, con el PRECIO CONGELADO de este momento.
            foreach ($input->lines as $linea) {
                $this->connection->table('order_items')->insert([
                    'order_id' => $orderId,
                    'product_id' => $linea->productId,
                    'quantity' => $linea->quantity,
                    'unit_price' => $linea->unitPrice,
                    'discount' => $linea->discount,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            return array_merge(
                $this->resumen($this->pedido($orderId, $input->storeId)),
                ['lines' => $this->lineas($orderId)],
            );
        });
    }

    /**
     * LEE el pedido, con sus lineas y con su precio comprometido.
     *
     * REGLA que fija este metodo: *el pedido se lee con SU PRECIO*. Las lineas
     * que devuelve son las que se van a cobrar: su precio unitario es el
     * pedido, no el de catalogo.
     *
     * @return array<string, mixed>
     *
     * @throws DomainException Cuando el pedido no existe (o es de otra
     *                         tienda).
     */
    public function read(int $orderId, int $storeId): array
    {
        $pedido = $this->pedido($orderId, $storeId);

        if ($pedido === null) {
            throw new DomainException(DomainErrorCode::ORDER_INEXISTENTE, ['order' => $orderId]);
        }

        return array_merge(
            $this->resumen($pedido),
            ['lines' => $this->lineas($orderId)],
        );
    }

    /**
     * EL PEDIDO, con su tienda: el que se busca es el de la tienda ACTIVA.
     *
     * Y POR QUE LA TIENDA ENTRA EN LA BUSQUEDA: un pedido es de una tienda, y
     * el cajero de otra no lo ve. Para el que pregunta, un pedido de otra
     * tienda NO EXISTE.
     */
    private function pedido(int $orderId, int $storeId): ?object
    {
        return $this->connection->table('orders')
            ->leftJoin('customers', 'customers.id', '=', 'orders.customer_id')
            ->where('orders.id', $orderId)
            ->where('orders.store_id', $storeId)
            ->first([
                'orders.id as id',
                'orders.reference_no as reference_no',
                'orders.number as number',
                'orders.status as status',
                'orders.customer_id as customer_id',
                'customers.name as customer_name',
                'orders.series_id as series_id',
                'orders.business_date as business_date',
                'orders.placed_at as placed_at',
                'orders.confirmed_at as confirmed_at',
                'orders.cancelled_at as cancelled_at',
                'orders.cancel_reason as cancel_reason',
                'orders.converted_at as converted_at',
                'orders.sale_id as sale_id',
                'orders.notes as notes',
                'orders.created_at as created_at',
            ]);
    }

    /**
     * LAS LINEAS del pedido, con el producto que las nombra.
     *
     * @return list<array<string, mixed>>
     */
    private function lineas(int $orderId): array
    {
        $filas = $this->connection->table('order_items')
            ->join('products', 'products.id', '=', 'order_items.product_id')
            ->where('order_items.order_id', $orderId)
            ->orderBy('order_items.id')
            ->get([
                'order_items.id as id',
                'order_items.product_id as product_id',
                'products.code as code',
                'products.name as name',
                'products.type as type',
                'order_items.quantity as quantity',
                'order_items.unit_price as unit_price',
                'order_items.discount as discount',
            ]);

        $lineas = [];

        foreach ($filas as $fila) {
            $lineas[] = [
                'product_id' => (int) $fila->product_id,
                'code' => (string) $fila->code,
                'name' => (string) $fila->name,
                'type' => (string) $fila->type,
                'quantity' => (string) $fila->quantity,
                // El PRECIO PEDIDO: el comprometido, no el de catalogo.
                'unit_price' => (string) $fila->unit_price,
                'discount' => (string) $fila->discount,
            ];
        }

        return $lineas;
    }

    /**
     * El RESUMEN del pedido: lo que la pantalla necesita.
     *
     * @return array<string, mixed>
     */
    private function resumen(object $fila): array
    {
        return [
            'id' => (int) $fila->id,
            'reference_no' => (string) $fila->reference_no,
            'number' => (int) $fila->number,
            'status' => (string) $fila->status,
            'customer_id' => $fila->customer_id === null ? null : (int) $fila->customer_id,
            'customer_name' => isset($fila->customer_name) && $fila->customer_name !== null
                ? (string) $fila->customer_name
                : null,
            'series_id' => (int) $fila->series_id,
            'business_date' => (string) $fila->business_date,
            'placed_at' => (string) $fila->placed_at,
            'confirmed_at' => isset($fila->confirmed_at) && $fila->confirmed_at !== null
                ? (string) $fila->confirmed_at
                : null,
            'cancelled_at' => isset($fila->cancelled_at) && $fila->cancelled_at !== null
                ? (string) $fila->cancelled_at
                : null,
            'cancel_reason' => isset($fila->cancel_reason) && $fila->cancel_reason !== null
                ? (string) $fila->cancel_reason
                : null,
            'converted_at' => isset($fila->converted_at) && $fila->converted_at !== null
                ? (string) $fila->converted_at
                : null,
            // La VENTA que salio de el: sin ese enlace, "este pedido" y "esta
            // venta" serian dos hechos que nadie puede juntar.
            'sale_id' => isset($fila->sale_id) && $fila->sale_id !== null ? (int) $fila->sale_id : null,
            'notes' => isset($fila->notes) && $fila->notes !== null ? (string) $fila->notes : null,
            'created_at' => (string) $fila->created_at,
            'items' => isset($fila->items) ? (int) $fila->items : $this->cuentaDeLineas((int) $fila->id),
        ];
    }

    /**
     * Cuantas lineas tiene el pedido.
     */
    private function cuentaDeLineas(int $orderId): int
    {
        return (int) $this->connection->table('order_items')
            ->where('order_id', $orderId)
            ->count();
    }

    /**
     * El PREFIJO de la serie de los pedidos.
     *
     * Y POR QUE SE COMPRUEBA EL PAPEL AQUI, Y NO EN EL BORDE: el numero de un
     * pedido NO puede salir de la serie del documento. Si saliera, un pedido
     * que nadie convierte habria quemado un correlativo FISCAL, y un numero
     * fiscal quemado no vuelve (ADR-0001).
     *
     * @throws DomainException Cuando la serie no existe o no es de pedidos.
     */
    private function prefijoDeLaSerieDePedidos(int $seriesId): string
    {
        $serie = $this->connection->table('fiscal_series')
            ->where('id', $seriesId)
            ->first();

        if ($serie === null || (string) $serie->series_role !== 'order') {
            throw new DomainException(DomainErrorCode::ORDER_SIN_SERIE, ['series' => $seriesId]);
        }

        $prefijo = $serie->prefix === null ? '' : trim((string) $serie->prefix);

        return $prefijo;
    }

    /**
     * El CLIENTE del pedido tiene que ser cliente de ESTA TIENDA.
     *
     * Y POR QUE: el credito del cliente es por tienda, y una venta con un
     * cliente que no tiene ficha en la tienda no se puede cobrar. Un pedido
     * que no se puede cobrar no sirve de nada.
     *
     * @throws DomainException Cuando el cliente no existe o no es de la
     *                         tienda.
     */
    private function exigeElClienteDeLaTienda(int $storeId, int $customerId): void
    {
        $existe = $this->connection->table('customers')
            ->join('customer_stores', 'customer_stores.customer_id', '=', 'customers.id')
            ->where('customers.id', $customerId)
            ->where('customers.is_active', true)
            ->where('customer_stores.store_id', $storeId)
            ->where('customer_stores.status', 'active')
            ->exists();

        if (! $existe) {
            throw new DomainException(DomainErrorCode::ORDER_CLIENTE_INEXISTENTE, ['customer' => $customerId]);
        }
    }

    /**
     * El PRODUCTO de la linea tiene que ser producto de ESTA TIENDA.
     *
     * Y POR QUE: el precio pedido es el de la TIENDA, y un producto que no se
     * vende aqui no tiene precio aqui.
     *
     * @throws DomainException Cuando el producto no existe o no es de la
     *                         tienda.
     */
    private function exigeElProductoDeLaTienda(int $storeId, int $productId): void
    {
        $existe = $this->connection->table('product_stores')
            ->where('product_id', $productId)
            ->where('store_id', $storeId)
            ->exists();

        if (! $existe) {
            throw new DomainException(DomainErrorCode::ORDER_PRODUCTO_INEXISTENTE, ['product' => $productId]);
        }
    }
}
