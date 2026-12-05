<?php

namespace App\Domain\Pos;

use App\Domain\Exceptions\DomainErrorCode;
use App\Domain\Exceptions\DomainException;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use DateTimeImmutable;
use Illuminate\Database\Connection;

/**
 * El PEDIDO EN ESPERA de la caja: el carrito que el cliente deja a medias.
 *
 * REGLA que fija esta clase: *apartar un pedido en espera NO es vender*. Un
 * pedido en espera es una compra a medias, GUARDADA: no reserva numero de
 * documento, no consume stock, no escribe asiento y no mueve la caja. Lo
 * unico que hace es guardar el carrito con su cliente.
 *
 * Y POR QUE ESTA CLASE ESTA EN EL DOMINIO, Y NO EN EL BORDE: las reglas de
 * un pedido en espera son REGLAS DE NEGOCIO, y las reglas de negocio viven
 * aqui:
 *
 *  - EL PRECIO QUEDA CONGELADO AL APARTAR. El precio unitario de cada linea
 *    es el del momento de apartar, y no se recalcula nunca solo. Y al
 *    recuperar se AVISA si el precio actual es otro: cobrar a un precio viejo
 *    sin avisar es un problema del CAJERO, y el sistema tiene que enseñarselo
 *    antes de que cobre.
 *  - LA TIENDA ES PARTE DE LA IDENTIDAD. Un pedido en espera es de una
 *    tienda, y el cajero de otra no lo ve ni lo puede recuperar.
 *  - RECUPERAR ES VOLVER A APARTAR. Recuperar carga el carrito en la caja y
 *    DEJA el pedido en espera: no lo borra. Volver a apartar ACTUALIZA ese
 *    mismo pedido (y vuelve a congelar los precios de ese momento), y no crea
 *    un segundo.
 *  - LA CADUCIDAD. Un pedido apartado hace dias es basura: el pedido vive el
 *    dia de negocio en que se aparta y el siguiente, y a partir de ahi ya no
 *    se recupera.
 *
 * Y POR QUE NO SE BORRA AL RECUPERAR: si el navegador se cae entre recuperar
 * y cobrar, un pedido borrado es un pedido PERDIDO, y un pedido perdido no se
 * puede defender ni explicar. Un pedido PENDIENTE es mejor que un pedido
 * perdido: es el mismo criterio del "ticket duplicado", al reves. Y el
 * pedido se cierra de verdad cuando se COBRA (que es cuando se convierte en
 * una venta) o cuando se DESCARTA (que es cuando el cliente se lo lleva sin
 * comprar).
 *
 * Y LO QUE NO HACE, Y POR QUE:
 *
 *  - NO RESERVA NUMEROS: un numero de documento reservado por un pedido que
 *    no se cobra es un numero quemado (ADR-0001).
 *  - NO CONSUME STOCK: el stock lo consume la VENTA, con su FIFO y su traza
 *    de lotes. Apartar no aparta mercaderia.
 *  - NO CALCULA TOTALES: el total con impuesto lo calcula el motor de
 *    impuestos en el cobro. Un total guardado aparte del motor es una
 *    segunda verdad, y las dos divergen.
 */
final readonly class HoldingService
{
    public function __construct(private Connection $connection) {}

    /**
     * APARTA el carrito: guarda el pedido en espera con su cliente.
     *
     * REGLA que fija este metodo: *apartar no es vender*. Lo que se escribe
     * son las dos tablas del pedido en espera, y nada mas: no hay venta, ni
     * documento, ni asiento, ni cambio de stock.
     *
     * @throws DomainException Cuando el pedido no tiene lineas, o el cliente o
     *                         un producto no son de esta tienda.
     */
    public function hold(HoldingInput $input): array
    {
        if ($input->lines === []) {
            throw new DomainException(DomainErrorCode::POS_HOLDING_SIN_LINEAS, []);
        }

        $this->exigeElClienteDeLaTienda($input->storeId, $input->customerId);

        foreach ($input->lines as $linea) {
            $this->exigeElProductoDeLaTienda($input->storeId, $linea->productId);
        }

        return $this->connection->transaction(function () use ($input): array {
            // 1. EL PEDIDO. Si se esta VOLVIENDO A APARTAR, el pedido que se
            //    recupero se actualiza: una compra a medias tiene UN pedido.
            if ($input->holdingId !== null) {
                $this->exigeElPedidoVivo($input->storeId, $input->holdingId, $input->businessDate);

                $this->connection->table('pos_holdings')->where('id', $input->holdingId)->update([
                    'customer_id' => $input->customerId,
                    'title' => $input->title,
                    'status' => 'held',
                    'expires_on' => $this->caducidad($input->businessDate, $input->expiryDays),
                    'updated_at' => now(),
                ]);

                $holdingId = $input->holdingId;

                $this->connection->table('pos_holding_items')->where('holding_id', $holdingId)->delete();
            } else {
                $holdingId = (int) $this->connection->table('pos_holdings')->insertGetId([
                    'store_id' => $input->storeId,
                    'customer_id' => $input->customerId,
                    'title' => $input->title,
                    'status' => 'held',
                    'business_date' => $input->businessDate->format('Y-m-d'),
                    'expires_on' => $this->caducidad($input->businessDate, $input->expiryDays),
                    'created_by' => $input->actorId,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                // LA REFERENCIA: la clave que ve el cajero. Se escribe con el
                // id de la fila, asi que es UNICA sin pedir un secuencia
                // aparte. Y se escribe DENTRO de la misma transaccion: nadie
                // ve un pedido sin referencia.
                $this->connection->table('pos_holdings')->where('id', $holdingId)->update([
                    'reference_no' => $this->referencia($holdingId),
                    'updated_at' => now(),
                ]);
            }

            // 2. LAS LINEAS, con el PRECIO CONGELADO de este momento.
            foreach ($input->lines as $linea) {
                $this->connection->table('pos_holding_items')->insert([
                    'holding_id' => $holdingId,
                    'product_id' => $linea->productId,
                    'quantity' => $linea->quantity,
                    'unit_price' => $linea->unitPrice,
                    'discount' => $linea->discount,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            return $this->resumen($this->pedido($holdingId, $input->storeId));
        });
    }

    /**
     * RECUPERA el pedido en espera: carga el carrito en la caja y lo deja
     * recuperable.
     *
     * REGLA que fija este metodo: *recuperar deja el pedido en espera*. El
     * pedido pasa a `resumed` (que se ve en la lista) y sigue siendo
     * recuperable: no se borra hasta que se cobra o se descarta.
     *
     * Y AVISA DEL PRECIO: la respuesta dice, linea a linea, el precio
     * CONGELADO y el precio ACTUAL, y si son distintos. El cajero tiene que
     * verlo ANTES de cobrar.
     *
     * @throws DomainException Cuando el pedido no existe (o es de otra
     *                         tienda), ya se cobro, ya se descarto o caduco.
     */
    public function resume(int $holdingId, int $storeId, DateTimeImmutable $businessDate): array
    {
        $pedido = $this->exigeElPedidoVivo($storeId, $holdingId, $businessDate);

        $this->connection->table('pos_holdings')->where('id', $holdingId)->update([
            'status' => 'resumed',
            'updated_at' => now(),
        ]);

        $pedido->status = 'resumed';

        $lineas = $this->lineas($holdingId);

        $precioCambiado = false;

        foreach ($lineas as &$linea) {
            $actual = $this->precioActualDeLaTienda($storeId, (int) $linea['product_id']);

            $linea['current_unit_price'] = $actual;
            $linea['price_changed'] = ! $this->mismoPrecio((string) $linea['unit_price'], $actual);

            if ($linea['price_changed']) {
                $precioCambiado = true;
            }
        }

        unset($linea);

        return array_merge(
            $this->resumen($pedido),
            [
                'lines' => $lineas,
                'price_changed' => $precioCambiado,
            ],
        );
    }

    /**
     * DESCARTA el pedido en espera: el cliente se lo lleva sin comprar.
     *
     * REGLA que fija este metodo: *descartar CIERRA el pedido, no lo borra*.
     * Un pedido descartado se ve en su historia (que se puede leer), pero no
     * sale en la lista de los que se pueden recuperar.
     *
     * @throws DomainException Cuando el pedido no existe, ya se cobro o ya se
     *                         descarto.
     */
    public function discard(int $holdingId, int $storeId): array
    {
        $pedido = $this->pedido($holdingId, $storeId);

        if ($pedido === null) {
            throw new DomainException(DomainErrorCode::POS_HOLDING_INEXISTENTE, ['holding' => $holdingId]);
        }

        if ((string) $pedido->status === 'completed') {
            throw new DomainException(DomainErrorCode::POS_HOLDING_YA_COBRADO, ['holding' => $holdingId]);
        }

        if ((string) $pedido->status === 'discarded') {
            throw new DomainException(DomainErrorCode::POS_HOLDING_YA_DESCARTADO, ['holding' => $holdingId]);
        }

        $this->connection->table('pos_holdings')->where('id', $holdingId)->update([
            'status' => 'discarded',
            'updated_at' => now(),
        ]);

        $pedido->status = 'discarded';

        return $this->resumen($pedido);
    }

    /**
     * Los pedidos en espera VIVOS de la tienda: los que se pueden recuperar.
     *
     * REGLA que fija este metodo: *un pedido caducado no sale*. La caducidad
     * no es un trabajo que alguien tenga que hacer: es una FECHA, y un pedido
     * cuya fecha ya paso es basura que no se enseña.
     *
     * @return list<array<string, mixed>>
     */
    public function live(int $storeId, DateTimeImmutable $businessDate): array
    {
        // La cuenta de lineas va en la MISMA consulta (una subconsulta): la
        // caja no puede pagar N+1 consultas para enseñar una lista.
        $cuenta = $this->connection->table('pos_holding_items')
            ->selectRaw('COUNT(*)')
            ->whereColumn('pos_holding_items.holding_id', 'pos_holdings.id');

        $filas = $this->connection->table('pos_holdings')
            ->leftJoin('customers', 'customers.id', '=', 'pos_holdings.customer_id')
            ->where('pos_holdings.store_id', $storeId)
            ->whereIn('pos_holdings.status', ['held', 'resumed'])
            ->where('pos_holdings.expires_on', '>=', $businessDate->format('Y-m-d'))
            ->orderByDesc('pos_holdings.id')
            ->select([
                'pos_holdings.id as id',
                'pos_holdings.reference_no as reference_no',
                'pos_holdings.title as title',
                'pos_holdings.status as status',
                'pos_holdings.customer_id as customer_id',
                'customers.name as customer_name',
                'pos_holdings.business_date as business_date',
                'pos_holdings.expires_on as expires_on',
                'pos_holdings.created_at as created_at',
            ])
            ->selectSub($cuenta, 'items')
            ->get();

        $pedidos = [];

        foreach ($filas as $fila) {
            $pedidos[] = [
                'id' => (int) $fila->id,
                'reference_no' => $fila->reference_no === null ? null : (string) $fila->reference_no,
                'title' => $fila->title === null ? null : (string) $fila->title,
                'status' => (string) $fila->status,
                'customer_id' => $fila->customer_id === null ? null : (int) $fila->customer_id,
                'customer_name' => $fila->customer_name === null ? null : (string) $fila->customer_name,
                'business_date' => (string) $fila->business_date,
                'expires_on' => (string) $fila->expires_on,
                'created_at' => (string) $fila->created_at,
                'items' => (int) $fila->items,
            ];
        }

        return $pedidos;
    }

    /**
     * COMPLETA el pedido en espera: la venta lo ha CONSUMIDO.
     *
     * REGLA que fija este metodo: *el pedido en espera se cierra cuando se
     * cobra*. La venta es lo que consume el pedido, y el pedido guarda con que
     * venta se cobro: sin ese enlace, "este pedido en espera" y "esta venta"
     * serian dos hechos que nadie puede juntar.
     *
     * @throws DomainException Cuando el pedido no existe, es de otra tienda o
     *                         ya se cobro.
     */
    public function complete(int $holdingId, int $storeId, int $saleId): void
    {
        $pedido = $this->pedido($holdingId, $storeId);

        if ($pedido === null) {
            throw new DomainException(DomainErrorCode::POS_HOLDING_INEXISTENTE, ['holding' => $holdingId]);
        }

        if ((string) $pedido->status === 'completed') {
            throw new DomainException(DomainErrorCode::POS_HOLDING_YA_COBRADO, ['holding' => $holdingId]);
        }

        if ((string) $pedido->status === 'discarded') {
            throw new DomainException(DomainErrorCode::POS_HOLDING_YA_DESCARTADO, ['holding' => $holdingId]);
        }

        $this->connection->table('pos_holdings')->where('id', $holdingId)->update([
            'status' => 'completed',
            'sale_id' => $saleId,
            'updated_at' => now(),
        ]);
    }

    /**
     * EL PEDIDO, con su tienda: el que se busca es el de la tienda ACTIVA.
     *
     * Y POR QUE LA TIENDA ENTRA EN LA BUSQUEDA: un pedido en espera es de una
     * tienda, y el cajero de otra no lo ve. Para el que pregunta, un pedido
     * de otra tienda NO EXISTE.
     */
    private function pedido(int $holdingId, int $storeId): ?object
    {
        return $this->connection->table('pos_holdings')
            ->where('id', $holdingId)
            ->where('store_id', $storeId)
            ->first();
    }

    /**
     * EL PEDIDO VIVO: el que existe, es de esta tienda, no esta cerrado y no
     * ha caducado.
     *
     * @throws DomainException Cuando el pedido no existe, ya se cobro, ya se
     *                         descarto o caduco.
     */
    private function exigeElPedidoVivo(int $storeId, int $holdingId, DateTimeImmutable $businessDate): object
    {
        $pedido = $this->pedido($holdingId, $storeId);

        if ($pedido === null) {
            throw new DomainException(DomainErrorCode::POS_HOLDING_INEXISTENTE, ['holding' => $holdingId]);
        }

        if ((string) $pedido->status === 'completed') {
            throw new DomainException(DomainErrorCode::POS_HOLDING_YA_COBRADO, ['holding' => $holdingId]);
        }

        if ((string) $pedido->status === 'discarded') {
            throw new DomainException(DomainErrorCode::POS_HOLDING_YA_DESCARTADO, ['holding' => $holdingId]);
        }

        if ((string) $pedido->expires_on < $businessDate->format('Y-m-d')) {
            throw new DomainException(DomainErrorCode::POS_HOLDING_CADUCADO, [
                'holding' => $holdingId,
                'expires_on' => (string) $pedido->expires_on,
            ]);
        }

        return $pedido;
    }

    /**
     * El CLIENTE del pedido tiene que ser cliente de ESTA TIENDA.
     *
     * Y POR QUE: el credito del cliente es por tienda, y una venta con un
     * cliente que no tiene ficha en la tienda no se puede cobrar. Un pedido en
     * espera que no se puede cobrar no sirve de nada.
     *
     * @throws DomainException Cuando el cliente no existe o no es de la tienda.
     */
    private function exigeElClienteDeLaTienda(int $storeId, ?int $customerId): void
    {
        if ($customerId === null) {
            return;
        }

        $existe = $this->connection->table('customers')
            ->join('customer_stores', 'customer_stores.customer_id', '=', 'customers.id')
            ->where('customers.id', $customerId)
            ->where('customers.is_active', true)
            ->where('customer_stores.store_id', $storeId)
            ->where('customer_stores.status', 'active')
            ->exists();

        if (! $existe) {
            throw new DomainException(DomainErrorCode::POS_HOLDING_CLIENTE_INEXISTENTE, ['customer' => $customerId]);
        }
    }

    /**
     * El PRODUCTO de la linea tiene que ser producto de ESTA TIENDA.
     *
     * Y POR QUE: el precio del pedido en espera es el de la TIENDA, y un
     * producto que no se vende aqui no tiene precio aqui.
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
            throw new DomainException(DomainErrorCode::POS_HOLDING_PRODUCTO_INEXISTENTE, ['product' => $productId]);
        }
    }

    /**
     * El PRECIO ACTUAL del producto en la tienda, o `null` si ya no se vende
     * aqui.
     */
    private function precioActualDeLaTienda(int $storeId, int $productId): ?string
    {
        $precio = $this->connection->table('product_stores')
            ->where('product_id', $productId)
            ->where('store_id', $storeId)
            ->value('sell_price');

        return $precio === null ? null : (string) $precio;
    }

    /**
     * ¿El precio congelado y el actual son el MISMO?
     *
     * Y LA COMPARACION es de DECIMAL, no de texto: `25.0000` y `25` son el
     * mismo precio, y compararlos como texto seria comparar dos Pledge.
     */
    private function mismoPrecio(string $congelado, ?string $actual): bool
    {
        if ($actual === null) {
            return false;
        }

        return BigDecimal::of($congelado)->toScale(4, RoundingMode::HALF_UP)
            ->isEqualTo(BigDecimal::of($actual)->toScale(4, RoundingMode::HALF_UP));
    }

    /**
     * LAS LINEAS del pedido, con el producto que las nombra.
     *
     * @return list<array<string, mixed>>
     */
    private function lineas(int $holdingId): array
    {
        $filas = $this->connection->table('pos_holding_items')
            ->join('products', 'products.id', '=', 'pos_holding_items.product_id')
            ->where('pos_holding_items.holding_id', $holdingId)
            ->orderBy('pos_holding_items.id')
            ->get([
                'pos_holding_items.id as id',
                'pos_holding_items.product_id as product_id',
                'products.code as code',
                'products.name as name',
                'products.type as type',
                'pos_holding_items.quantity as quantity',
                'pos_holding_items.unit_price as unit_price',
                'pos_holding_items.discount as discount',
            ]);

        $lineas = [];

        foreach ($filas as $fila) {
            $lineas[] = [
                'product_id' => (int) $fila->product_id,
                'code' => (string) $fila->code,
                'name' => (string) $fila->name,
                'type' => (string) $fila->type,
                'quantity' => (string) $fila->quantity,
                'unit_price' => (string) $fila->unit_price,
                'discount' => (string) $fila->discount,
            ];
        }

        return $lineas;
    }

    /**
     * Cuantas lineas tiene el pedido.
     */
    private function cuentaDeLineas(int $holdingId): int
    {
        return (int) $this->connection->table('pos_holding_items')
            ->where('holding_id', $holdingId)
            ->count();
    }

    /**
     * La CADUCIDAD: el dia de negocio del pedido mas los dias que dice la
     * configuracion.
     */
    private function caducidad(DateTimeImmutable $businessDate, int $expiryDays): string
    {
        $dias = max(0, $expiryDays);

        return $businessDate->modify('+'.$dias.' day')->format('Y-m-d');
    }

    /**
     * La REFERENCIA: la clave que ve el cajero.
     */
    private function referencia(int $holdingId): string
    {
        return 'ESP-'.str_pad((string) $holdingId, 6, '0', STR_PAD_LEFT);
    }

    /**
     * El RESUMEN del pedido: lo que la pantalla necesita.
     *
     * @return array<string, mixed>
     */
    private function resumen(object $pedido): array
    {
        return [
            'id' => (int) $pedido->id,
            'reference_no' => $pedido->reference_no === null ? null : (string) $pedido->reference_no,
            'status' => (string) $pedido->status,
            'customer_id' => $pedido->customer_id === null ? null : (int) $pedido->customer_id,
            'title' => $pedido->title === null ? null : (string) $pedido->title,
            'business_date' => (string) $pedido->business_date,
            'expires_on' => (string) $pedido->expires_on,
            'items' => $this->cuentaDeLineas((int) $pedido->id),
        ];
    }
}
