<?php

namespace App\Http\Controllers;

use App\Domain\Exceptions\DomainException;
use App\Domain\GiftCard\GiftCardCampaignSellInput;
use App\Domain\GiftCard\GiftCardCampaignService;
use App\Domain\GiftCard\GiftCardCancelInput;
use App\Domain\GiftCard\GiftCardSellInput;
use App\Domain\GiftCard\GiftCardService;
use App\Domain\GiftCard\GiftCardTopUpInput;
use App\Support\Format\Code39;
use App\Support\Pos\PosAmount;
use App\Support\Pos\PosContext;
use Illuminate\Database\Connection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use RuntimeException;

/**
 * Las TARJETAS DE REGALO de la tienda: verlas, venderlas, recargarlas y
 * cancelarlas.
 *
 * Esta clase NO decide nada de negocio: EMITE, RECARGA, CANCELA y LISTA, y
 * delega las reglas en `GiftCardService`, que es quien sabe que el saldo de
 * una tarjeta es un PASIVO derivado de su libro, que venderla es una venta (el
 * dinero entra en la caja) y que cancelar una tarjeta no la borra.
 *
 * LO QUE HACE ESTA CLASE, Y POR QUE:
 *
 *  - RESUELVE EL CONTEXTO (la tienda activa y su fecha de negocio) a traves
 *    de `PosContext`, el mismo que usa el cobro: vender una tarjeta y cobrar
 *    con ella hablan de la MISMA tienda y del MISMO dia.
 *  - PASA EL PLAN DE CUENTAS de la tienda al dominio (`PosContext::accounts()`):
 *    las cuentas son DATO del negocio, y el dominio no inventa un plan.
 *  - VALIDA la entrada antes de tocar el dominio, y responde 422 con
 *    `{ errorMsg }` cuando algo no vale.
 *  - DECLARA los importes (texto decimal) antes de que el dominio los
 *    guarde: un importe es un texto decimal, nunca un `float`.
 *
 * Y LO QUE NO HACE: no cobra, no escribe ventas y no emite comprobantes. La
 * VENTA de una tarjeta es un movimiento contable propio (el tipo `gift_card`),
 * no una venta de mercaderia: no consume stock y no tiene numero fiscal. Y
 * pagar con una tarjeta es el camino del COBRO (`caja/cobrar`), que exige
 * `sales.create` y el permiso de usar las tarjetas.
 */
class GiftCardController extends Controller
{
    public function __construct(
        private readonly Connection $connection,
        private readonly GiftCardService $giftCards,
        private readonly GiftCardCampaignService $campaigns,
    ) {}

    /**
     * LAS TARJETAS de la tienda, con su saldo DERIVADO.
     *
     * REGLA que fija este metodo: *la tarjeta es de una tienda, y aqui solo se
     * ven las de la TIENDA ACTIVA*. El cajero de otra tienda no las ve: una
     * tarjeta es una cosa del mostrador donde se vendio.
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $contexto = $this->contexto($request);

            $tarjetas = $this->giftCards->cardsOf((int) $contexto->store()->id);
        } catch (DomainException $fallo) {
            return $this->falloDelDominio($fallo);
        } catch (RuntimeException $fallo) {
            return response()->json(['errorMsg' => $fallo->getMessage()], 422);
        }

        return response()->json(['gift_cards' => $tarjetas]);
    }

    /**
     * EL BACKOFFICE DE LAS TARJETAS SUELTAS: la lista de las tarjetas de la
     * tienda, con su saldo y su titular.
     *
     * REGLA que fija este metodo: *la pantalla es de SOLO LECTURA*. El
     * backoffice mira las tarjetas (que son el pasivo de la tienda), y la
     * venta, la recarga y la cancelacion son del mostrador.
     *
     * Y ES UNA PANTALLA (Inertia), y no el recurso JSON que consume la caja:
     * el menu tiene que abrir una pantalla, y un recurso JSON no lo es.
     */
    public function listado(Request $request): InertiaResponse
    {
        try {
            $contexto = $this->contexto($request);

            $tarjetas = $this->giftCards->cardsWithOwnerOf((int) $contexto->store()->id);
        } catch (DomainException $fallo) {
            return $this->falloDelDominio($fallo);
        } catch (RuntimeException $fallo) {
            return response()->json(['errorMsg' => $fallo->getMessage()], 422);
        }

        return Inertia::render('giftcards/cards', [
            'gift_cards' => $tarjetas,
            'currency' => $contexto->currency(),
        ]);
    }

    /**
     * VENDE una tarjeta: la emision, con su numero y su valor concedido.
     *
     * REGLA que fija este metodo: *vender una tarjeta es una VENTA*. El dinero
     * entra en la caja y la tienda queda debiendo el valor concedido. Y lo
     * que la tarjeta concede puede ser MAS de lo que se cobra: esa diferencia
     * es la PROMOCION, y es un gasto de marketing de la tienda.
     */
    public function store(Request $request): JsonResponse
    {
        $datos = $request->all();

        $error = $this->valida($datos, 'sell');

        if ($error !== null) {
            return response()->json(['errorMsg' => $error], 422);
        }

        try {
            $contexto = $this->contexto($request);
            $store = $contexto->store();

            $tarjeta = $this->giftCards->sell(new GiftCardSellInput(
                storeId: (int) $store->id,
                customerId: isset($datos['customer_id']) && (int) $datos['customer_id'] > 0
                    ? (int) $datos['customer_id']
                    : null,
                paidAmount: PosAmount::declare($datos['paid_amount'], 'importe pagado'),
                grantedAmount: PosAmount::declare($datos['granted_amount'], 'valor concedido'),
                expiresAt: isset($datos['expires_at']) && trim((string) $datos['expires_at']) !== ''
                    ? (string) $datos['expires_at']
                    : null,
                businessDate: $contexto->businessDate(),
                issuedAt: $contexto->issuedAt(),
                accounts: $contexto->accounts(),
                actorId: $request->user()?->id,
            ));
        } catch (DomainException $fallo) {
            return $this->falloDelDominio($fallo);
        } catch (RuntimeException $fallo) {
            return response()->json(['errorMsg' => $fallo->getMessage()], 422);
        }

        return response()->json($tarjeta, 201);
    }

    /**
     * RECARGA una tarjeta: mas valor para la misma tarjeta.
     *
     * REGLA que fija este metodo: *recargar es otra VENTA*. El dinero entra en
     * la caja, el pasivo de la tienda sube y la tarjeta es la misma.
     */
    public function topUp(Request $request, string $card): JsonResponse
    {
        $datos = $request->all();

        $error = $this->valida($datos, 'topup');

        if ($error !== null) {
            return response()->json(['errorMsg' => $error], 422);
        }

        try {
            $contexto = $this->contexto($request);
            $store = $contexto->store();

            $tarjeta = $this->giftCards->topUp(new GiftCardTopUpInput(
                storeId: (int) $store->id,
                cardNo: $card,
                paidAmount: PosAmount::declare($datos['paid_amount'], 'importe pagado'),
                grantedAmount: PosAmount::declare(
                    $datos['granted_amount'] ?? $datos['paid_amount'],
                    'valor concedido'
                ),
                businessDate: $contexto->businessDate(),
                issuedAt: $contexto->issuedAt(),
                accounts: $contexto->accounts(),
                actorId: $request->user()?->id,
            ));
        } catch (DomainException $fallo) {
            return $this->falloDelDominio($fallo);
        } catch (RuntimeException $fallo) {
            return response()->json(['errorMsg' => $fallo->getMessage()], 422);
        }

        return response()->json($tarjeta);
    }

    /**
     * VENDE una tarjeta que YA ESTA EMITIDA: la de una campana.
     *
     * REGLA que fija este metodo: *vender una tarjeta de campana es la venta
     * de la tarjeta*. El dinero entra en la caja, la promocion es un gasto y
     * el pasivo nace. Y LO QUE CONCEDE lo dice la campana, y la categoria donde
     * se carga la promocion tambien: el que cobra solo dice lo que paga el
     * cliente.
     *
     * Y EL PERMISO es el de vender (`gift_card.sell`): esto es un acto del
     * mostrador, no de la campana.
     */
    public function vender(Request $request, string $card): JsonResponse
    {
        $datos = $request->all();

        $error = $this->valida($datos, 'vender');

        if ($error !== null) {
            return response()->json(['errorMsg' => $error], 422);
        }

        try {
            $contexto = $this->contexto($request);
            $store = $contexto->store();

            $tarjeta = $this->campaigns->sell(new GiftCardCampaignSellInput(
                storeId: (int) $store->id,
                cardNo: $card,
                paidAmount: PosAmount::declare($datos['paid_amount'], 'importe pagado'),
                businessDate: $contexto->businessDate(),
                issuedAt: $contexto->issuedAt(),
                accounts: $contexto->accounts(),
                actorId: $request->user()?->id,
            ));
        } catch (DomainException $fallo) {
            return $this->falloDelDominio($fallo);
        } catch (RuntimeException $fallo) {
            return response()->json(['errorMsg' => $fallo->getMessage()], 422);
        }

        return response()->json($tarjeta);
    }

    /**
     * CANCELA una tarjeta: no se borra, y el destino de su saldo queda
     * escrito.
     *
     * REGLA que fija este metodo: *cancelar una tarjeta escribe el destino de
     * su saldo*. El saldo no se devuelve al cliente (el dinero estaba en la
     * gaveta desde que se vendio la tarjeta) y no se pierde en silencio: se
     * extingue el pasivo y se reconoce el ingreso de la rotura.
     */
    public function cancel(Request $request, string $card): JsonResponse
    {
        $datos = $request->all();

        $error = $this->valida($datos, 'cancel');

        if ($error !== null) {
            return response()->json(['errorMsg' => $error], 422);
        }

        try {
            $contexto = $this->contexto($request);
            $store = $contexto->store();

            $tarjeta = $this->giftCards->cancel(new GiftCardCancelInput(
                storeId: (int) $store->id,
                cardNo: $card,
                reason: (string) ($datos['reason'] ?? ''),
                businessDate: $contexto->businessDate(),
                issuedAt: $contexto->issuedAt(),
                accounts: $contexto->accounts(),
                actorId: $request->user()?->id,
            ));
        } catch (DomainException $fallo) {
            return $this->falloDelDominio($fallo);
        } catch (RuntimeException $fallo) {
            return response()->json(['errorMsg' => $fallo->getMessage()], 422);
        }

        return response()->json($tarjeta);
    }

    /**
     * EL PAPEL DEL SALDO: el documento que el cliente se lleva.
     *
     * REGLA que fija este metodo: *el papel es una FOTOGRAFIA del saldo*.
     * Dice el saldo a la fecha del dia de la TIENDA (no el del servidor), con
     * lo concedido, lo pagado, la promocion, la caducidad y el libro de la
     * tarjeta; y NO MUЕVE el saldo: solo lo mueve el codigo de la tarjeta.
     *
     * Y NO ES UN COMPROBANTE FISCAL: la venta de una tarjeta no emite
     * comprobante (es una decision del mantenedor), y el papel no lleva
     * serie, ni numero de control, ni QR fiscal, ni entra en la bandeja de
     * impresion.
     *
     * Y LA TARJETA ES DE SU TIENDA: la de otra tienda es un 404, no se le
     * dice que existe.
     */
    public function papel(Request $request, string $card): Response|JsonResponse
    {
        try {
            $contexto = $this->contexto($request);

            $storeId = (int) $contexto->store()->id;

            $tarjeta = $this->giftCards->find($storeId, $card);

            $moneda = $contexto->currency();
        } catch (DomainException $fallo) {
            return $this->falloDelDominio($fallo);
        } catch (RuntimeException $fallo) {
            return response()->json(['errorMsg' => $fallo->getMessage()], 422);
        }

        // Y LOS 404, FUERA del `catch`: el `abort()` es una excepcion de
        // runtime, y dentro del `catch` se convertiria en un 422 (que
        // DIRIA que la tarjeta no existe, cuando lo que no existe es el
        // papel).
        abort_if($tarjeta === null, 404);

        $statement = $this->giftCards->statement((int) $tarjeta->id, $contexto->businessDate());

        abort_if($statement === null, 404);

        return response()->view('gift-cards.statement', [
            'statement' => $statement,
            // EL CODIGO DE BARRAS: el que el escaner del mostrador lee, y lo
            // que va como teclado al campo del numero.
            'barcode' => Code39::svg($statement->cardNo),
            'currency' => $moneda,
        ]);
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
     * VALIDA la entrada de la tarjeta.
     *
     * REGLA que fija este metodo: *una tarjeta sin precio, o sin valor
     * concedido, no es una tarjeta*. Se responde 422 y el dominio no se toca.
     *
     * Y CADA OPERACION PIDE LO SUYO: la cancelacion no pide un precio (no
     * vende nada: extingue una deuda), la emision y la recarga si, y la VENTA
     * DE UNA TARJETA DE CAMPANA pide solo lo que paga el cliente (lo que la
     * tarjeta concede lo dice la campana).
     *
     * @param  array<string, mixed>  $datos
     * @param  string  $operacion  `sell`, `topup`, `cancel` o `vender`.
     * @return string|null El mensaje del error, o `null` si todo esta bien.
     */
    private function valida(array $datos, string $operacion): ?string
    {
        $reglas = [
            'customer_id' => ['nullable', 'integer', 'min:1'],
            'expires_at' => ['nullable', 'date_format:Y-m-d'],
            'reason' => ['nullable', 'string', 'max:500'],
        ];

        if ($operacion === 'sell' || $operacion === 'topup') {
            $reglas['paid_amount'] = ['required'];
            $reglas['granted_amount'] = ['nullable'];
        }

        if ($operacion === 'vender') {
            $reglas['paid_amount'] = ['required'];
        }

        $validador = Validator::make($datos, $reglas);

        if ($validador->fails()) {
            return (string) $validador->errors()->first();
        }

        return null;
    }
}
