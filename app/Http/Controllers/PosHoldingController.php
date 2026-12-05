<?php

namespace App\Http\Controllers;

use App\Domain\Exceptions\DomainException;
use App\Domain\Pos\HoldingInput;
use App\Domain\Pos\HoldingLineInput;
use App\Domain\Pos\HoldingService;
use App\Support\I18n\TranslationCatalog;
use App\Support\Pos\PosAmount;
use App\Support\Pos\PosCartValidator;
use App\Support\Pos\PosContext;
use Illuminate\Database\Connection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * El PEDIDO EN ESPERA de la caja: el borde.
 *
 * Esta clase NO decide nada de negocio: APARTA, RECUPERA y DESCARTA, y delega
 * las reglas en `HoldingService`, que es quien sabe que apartar no es vender,
 * que el precio se congela al apartar y que un pedido en espera es de una
 * tienda.
 *
 * LO QUE ESTA CLASE HACE, Y POR QUE:
 *
 *  - RESUELVE EL CONTEXTO (la tienda activa y su fecha de negocio) a traves
 *    de `PosContext`, el mismo que usa el cobro: apartar un pedido y cobrar
 *    una venta hablan de la MISMA tienda y del MISMO dia.
 *  - VALIDA la entrada antes de tocar el dominio, y responde 422 con
 *    `{ errorMsg }` cuando algo no vale.
 *  - DECLARA los importes (texto decimal) antes de que el dominio los
 *    guarde: un importe es un texto decimal, nunca un `float`.
 *
 * Y LO QUE NO HACE: no cobra, no reserva numero, no consume stock y no
 * escribe asiento. Un pedido en espera es una compra a medias, guardada.
 */
class PosHoldingController extends Controller
{
    public function __construct(
        private readonly Connection $connection,
        private readonly HoldingService $holdings,
    ) {}

    /**
     * LOS PEDIDOS EN ESPERA de la tienda, los que se pueden recuperar.
     *
     * REGLA que fija este metodo: *el pedido en espera es de una tienda, y
     * aqui solo se ven los de la TIENDA ACTIVA*. El cajero de otra tienda no
     * los ve: un pedido en espera es una cosa del mostrador donde se aparto.
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $contexto = $this->contexto($request);

            $pedidos = $this->holdings->live(
                (int) $contexto->store()->id,
                $contexto->businessDate(),
            );
        } catch (DomainException $fallo) {
            return $this->falloDelDominio($fallo);
        }

        return response()->json(['holdings' => $pedidos]);
    }

    /**
     * APARTA el carrito: guarda el pedido en espera con su cliente.
     *
     * REGLA que fija este metodo: *apartar no es vender*. Lo que se escribe es
     * el pedido en espera y sus lineas, y nada mas: no hay venta, ni
     * documento, ni asiento, ni cambio de stock.
     *
     * Y EL `holding_id` es el pedido que se vuelve a apartar: recuperar no crea
     * uno nuevo, y volver a apartar el mismo carrito ACTUALIZA ese pedido (con
     * los precios de ahora).
     */
    public function store(Request $request): JsonResponse
    {
        $datos = $request->all();

        $error = PosCartValidator::lines($datos, false)
            ?? $this->validaLaCabecera($datos);

        if ($error !== null) {
            return response()->json(['errorMsg' => $error], 422);
        }

        try {
            $contexto = $this->contexto($request);
            $store = $contexto->store();

            $pedido = $this->holdings->hold(new HoldingInput(
                storeId: (int) $store->id,
                customerId: isset($datos['customer_id']) ? (int) $datos['customer_id'] : null,
                title: $this->titulo($datos),
                lines: $this->lineas($datos),
                actorId: $request->user()?->id,
                businessDate: $contexto->businessDate(),
                expiryDays: (int) config('pos.holding_expiry_days', 1),
                holdingId: isset($datos['holding_id']) ? (int) $datos['holding_id'] : null,
            ));
        } catch (DomainException $fallo) {
            return $this->falloDelDominio($fallo);
        }

        return response()->json($pedido, 201);
    }

    /**
     * RECUPERA el pedido en espera: carga el carrito en la caja.
     *
     * REGLA que fija este metodo: *recuperar deja el pedido en espera*. El
     * pedido se marca como recuperado y sigue siendo recuperable: no se
     * borra hasta que se cobra o se descarta.
     *
     * Y AVISA DEL PRECIO: la respuesta lleva el precio CONGELADO de cada
     * linea y el precio ACTUAL, y si son distintos. El cajero tiene que verlo
     * antes de cobrar.
     */
    public function resume(Request $request, int $holding): JsonResponse
    {
        try {
            $contexto = $this->contexto($request);

            $pedido = $this->holdings->resume(
                $holding,
                (int) $contexto->store()->id,
                $contexto->businessDate(),
            );
        } catch (DomainException $fallo) {
            return $this->falloDelDominio($fallo);
        }

        return response()->json($pedido);
    }

    /**
     * DESCARTA el pedido en espera: el cliente se lo lleva sin comprar.
     *
     * REGLA que fija este metodo: *descartar cierra el pedido, no lo borra*.
     * Un pedido descartado se ve en su historia, pero no sale en la lista de
     * los que se pueden recuperar.
     */
    public function discard(Request $request, int $holding): JsonResponse
    {
        try {
            $contexto = $this->contexto($request);

            $pedido = $this->holdings->discard($holding, (int) $contexto->store()->id);
        } catch (DomainException $fallo) {
            return $this->falloDelDominio($fallo);
        }

        return response()->json($pedido);
    }

    /**
     * El CONTEXTO de la peticion: la tienda activa y su fecha de negocio.
     *
     * Y SE CREA AQUI, DENTRO de la accion, y no en el constructor: el
     * controlador es un objeto que puede sobrevivir a una peticion, y un
     * contexto guardado en la instancia seria el contexto de la peticion
     * ANTERIOR.
     */
    private function contexto(Request $request): PosContext
    {
        return new PosContext($this->connection, $request->user()?->id);
    }

    /**
     * La CABECERA del pedido: el cliente, la etiqueta y el pedido que se
     * vuelve a apartar.
     *
     * @param  array<string, mixed>  $datos
     * @return string|null El mensaje del error, o `null` si todo esta bien.
     */
    private function validaLaCabecera(array $datos): ?string
    {
        if (isset($datos['customer_id']) && (! is_numeric($datos['customer_id']) || (int) $datos['customer_id'] < 1)) {
            return app(TranslationCatalog::class)->trans('pos.holding.cliente_invalido');
        }

        if (isset($datos['holding_id']) && (! is_numeric($datos['holding_id']) || (int) $datos['holding_id'] < 1)) {
            return app(TranslationCatalog::class)->trans('pos.holding.pedido_invalido');
        }

        if (isset($datos['title']) && ! is_string($datos['title'])) {
            return app(TranslationCatalog::class)->trans('pos.holding.titulo_invalido');
        }

        return null;
    }

    /**
     * La ETIQUETA del pedido: la que escribe el cajero.
     *
     * Y UNA ETIQUETA VACIA NO ES UNA ETIQUETA: se guarda como `null`, y no
     * como una cadena de espacios que el cajero tendria que borrar.
     *
     * @param  array<string, mixed>  $datos
     */
    private function titulo(array $datos): ?string
    {
        $titulo = isset($datos['title']) ? trim((string) $datos['title']) : '';

        if ($titulo === '') {
            return null;
        }

        return mb_substr($titulo, 0, 255);
    }

    /**
     * Las LINEAS del pedido, con el precio CONGELADO de este momento.
     *
     * @param  array<string, mixed>  $datos
     * @return list<HoldingLineInput>
     */
    private function lineas(array $datos): array
    {
        $lineas = [];

        foreach ($datos['lines'] as $linea) {
            $lineas[] = new HoldingLineInput(
                productId: (int) $linea['product_id'],
                quantity: PosAmount::declare($linea['quantity'], 'cantidad'),
                unitPrice: PosAmount::declare($linea['unit_price'], 'precio'),
                discount: PosAmount::declare($linea['discount'] ?? '0', 'descuento'),
            );
        }

        return $lineas;
    }
}
