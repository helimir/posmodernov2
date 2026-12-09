<?php

namespace App\Http\Controllers;

use App\Domain\Exceptions\DomainException;
use App\Domain\GiftCard\GiftCardCampaignInput;
use App\Domain\GiftCard\GiftCardCampaignService;
use App\Models\ExpenseCategory;
use App\Support\Format\Code39;
use App\Support\Pos\PosAmount;
use App\Support\Pos\PosContext;
use Illuminate\Database\Connection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Validator;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

/**
 * Las CAMPANAS de tarjetas: la LISTA, la FICHA y la HOJA DE CODIGOS.
 *
 * REGLA que fija esta clase: *una campana que no se ve, no se sigue*. Un lote
 * de tarjetas declarado y no seguido es un lote sin saber cuanto se vendio,
 * cuanto dinero entro y cuanta promocion costo: y una promocion que nadie
 * mide es una promocion que se repite.
 *
 * Y LOS TRES PILARES de la pantalla:
 *
 *  - LA LISTA: las campanas de la tienda, con su seguimiento (cuantas se
 *    vendieron, cuanto dinero entro, cuanta promocion costo y cuantas
 *    quedan).
 *  - LA FICHA: la campana y SUS TARJETAS, con su saldo derivado.
 *  - LA HOJA DE CODIGOS: el papel que se imprime y se corta. Una campana sin
 *    los codigos que imprimir no es una campana.
 *
 * Y LA DECLARACION es la UNICA escritura de la pantalla: la campana nace con
 * su lote, y las tarjetas se venden en el MOSTRADOR (que es la venta de la
 * tarjeta, con su permiso de siempre).
 *
 * Y EL ALCANCE lo pone el propio modelo (`StoreScope`): una campana de otra
 * tienda es un 404, no se le dice que existe.
 */
class GiftCardCampaignController extends Controller
{
    /**
     * Cuantas tarjetas trae cada pagina de la ficha de una campana.
     */
    private const POR_PAGINA = 50;

    public function __construct(
        private readonly Connection $connection,
        private readonly GiftCardCampaignService $campaigns,
    ) {}

    /**
     * La LISTA de campanas, con su seguimiento.
     *
     * El CONTRATO de los props es el de
     * `resources/js/pages/giftcards/index.tsx`:
     *
     *  - `campaigns`: lista de `{ id, name, card_count, granted_amount,
     *    expires_at, promotion_category, cards, sold, pending, money_in,
     *    promotion, created_at }`. Los importes son TEXTO decimal.
     *  - `promotion_categories`: las categorias de gasto que pueden cargar una
     *    promocion (las que dicen en que cuenta se carga).
     *  - `currency`: la moneda de la tienda activa.
     */
    public function index(Request $request): Response
    {
        return Inertia::render('giftcards/index', [
            'campaigns' => $this->campaigns->campaigns(),
            'promotion_categories' => $this->categoriasDePromocion(),
            'currency' => $this->moneda($request),
        ]);
    }

    /**
     * La FICHA de una campana: su seguimiento y sus tarjetas.
     *
     * Una campana que no existe (o que es de otra tienda) es un 404: no se le
     * dice a quien pregunta que existe.
     *
     * El CONTRATO de los props es el de
     * `resources/js/pages/giftcards/show.tsx`:
     *
     *  - `campaign`: la campana, con su seguimiento.
     *  - `cards`: sus tarjetas, con su saldo DERIVADO.
     *  - `pagination`: `{ page, per_page, total, last_page }`.
     *  - `currency`: la moneda de la tienda activa.
     */
    public function show(Request $request, int $campaign): Response
    {
        $modelo = $this->campaigns->campaign($campaign);

        abort_if($modelo === null, 404);

        $pagina = $this->pagina($request);

        $total = $this->campaigns->cardCount($campaign);

        return Inertia::render('giftcards/show', [
            'campaign' => $modelo,
            'cards' => $this->campaigns->cardsOf($campaign, $pagina),
            'pagination' => [
                'page' => $pagina,
                'per_page' => self::POR_PAGINA,
                'total' => $total,
                'last_page' => max(1, (int) ceil($total / self::POR_PAGINA)),
            ],
            'currency' => $this->moneda($request),
        ]);
    }

    /**
     * DECLARA una campana: la tienda declara el lote y la campana emite sus
     * tarjetas.
     *
     * REGLA que fija este metodo: *declarar una campana es emitir su lote*. Las
     * dos cosas en la misma transaccion: una campana sin tarjetas no es una
     * campana.
     */
    public function store(Request $request): JsonResponse
    {
        $datos = $request->all();

        $error = $this->valida($datos);

        if ($error !== null) {
            return response()->json(['errorMsg' => $error], 422);
        }

        try {
            $contexto = $this->contexto($request);

            $campana = $this->campaigns->declare(new GiftCardCampaignInput(
                storeId: (int) $contexto->store()->id,
                name: (string) $datos['name'],
                cardCount: (int) $datos['card_count'],
                grantedAmount: PosAmount::declare($datos['granted_amount'], 'valor concedido'),
                expiresAt: isset($datos['expires_at']) && trim((string) $datos['expires_at']) !== ''
                    ? (string) $datos['expires_at']
                    : null,
                promotionCategoryId: (int) $datos['promotion_category_id'],
                businessDate: $contexto->businessDate(),
                issuedAt: $contexto->issuedAt(),
                actorId: $request->user()?->id,
            ));
        } catch (DomainException $fallo) {
            return $this->falloDelDominio($fallo);
        } catch (RuntimeException $fallo) {
            return response()->json(['errorMsg' => $fallo->getMessage()], 422);
        }

        return response()->json($campana, 201);
    }

    /**
     * LA HOJA DE CODIGOS: el papel que se imprime y se corta.
     *
     * Y EL PAPEL es del MISMO sistema que el de la cotizacion (el navegador
     * lo imprime, o lo guarda como PDF): no hay un segundo sistema de
     * impresion para las campanas.
     *
     * Y CADA TARJETA LLEVA SU CODIGO DE BARRAS: lo que se corta de la hoja
     * es la tarjeta, y una tarjeta que el cajero no puede escanear es una
     * tarjeta que hay que teclear.
     */
    public function codigos(Request $request, int $campaign): HttpResponse
    {
        $modelo = $this->campaigns->campaign($campaign);

        abort_if($modelo === null, 404);

        $codigos = $this->campaigns->codesOf($campaign);

        $barcodes = [];

        foreach ($codigos as $codigo) {
            $barcodes[$codigo] = Code39::svg($codigo);
        }

        return response()->view('gift-cards/campaign-codes', [
            'campaign' => $modelo,
            'codes' => $codigos,
            'barcodes' => $barcodes,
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
     * Las CATEGORIAS DE GASTO que pueden cargar una promocion: las que dicen
     * en que cuenta se carga.
     *
     * Y SOLO LAS QUE DICEN: una categoria sin cuenta no puede cargar nada, y
     * ofrecerla en el formulario es ofrecer una opcion que va a fallar.
     *
     * @return list<array{id: int, code: string, name: string, account_code: string}>
     */
    private function categoriasDePromocion(): array
    {
        $filas = ExpenseCategory::query()
            ->where('is_active', true)
            ->whereNotNull('account_code')
            ->where('account_code', '!=', '')
            ->orderBy('name')
            ->get(['id', 'code', 'name', 'account_code']);

        $categorias = [];

        foreach ($filas as $fila) {
            $categorias[] = [
                'id' => (int) $fila->id,
                'code' => (string) $fila->code,
                'name' => (string) $fila->name,
                'account_code' => (string) $fila->account_code,
            ];
        }

        return $categorias;
    }

    /**
     * La MONEDA de la tienda activa: sin ella no hay importe que enseÃ±ar.
     *
     * @return array<string, mixed>
     */
    private function moneda(Request $request): array
    {
        return $this->contexto($request)->currency();
    }

    /**
     * VALIDA la declaracion de la campana.
     *
     * REGLA que fija este metodo: *una campana sin nombre, sin tarjetas, sin
     * saldo o sin categoria no es una campana*. Se responde 422 y el dominio
     * no se toca.
     *
     * @param  array<string, mixed>  $datos
     * @return string|null El mensaje del error, o `null` si todo esta bien.
     */
    private function valida(array $datos): ?string
    {
        $reglas = [
            'name' => ['required', 'string', 'max:150'],
            'card_count' => ['required', 'integer', 'min:1', 'max:5000'],
            'granted_amount' => ['required'],
            'expires_at' => ['nullable', 'date_format:Y-m-d'],
            'promotion_category_id' => ['required', 'integer', 'min:1'],
        ];

        $validador = Validator::make($datos, $reglas);

        if ($validador->fails()) {
            return (string) $validador->errors()->first();
        }

        return null;
    }

    /**
     * La PAGINA de la peticion.
     */
    private function pagina(Request $request): int
    {
        $pagina = $request->query('page');

        return is_numeric($pagina) ? max(1, (int) $pagina) : 1;
    }
}
