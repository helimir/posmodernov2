<?php

namespace App\Http\Controllers;

use App\Domain\Credit\CustomerBalanceService;
use App\Domain\Exceptions\DomainErrorCode;
use App\Domain\Exceptions\DomainException;
use App\Domain\Quotation\QuotationInput;
use App\Domain\Quotation\QuotationLineInput;
use App\Domain\Quotation\QuotationService;
use App\Support\Pos\PosAmount;
use App\Support\Pos\PosBudget;
use App\Support\Pos\PosCartValidator;
use App\Support\Pos\PosContext;
use App\Support\Pos\PosQuotationLines;
use Illuminate\Database\Connection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use RuntimeException;

/**
 * La COTIZACION de la caja: el borde.
 *
 * Esta clase NO decide nada de negocio: EMITE, LISTA y MUESTRA, y delega las
 * reglas en `QuotationService`, que es quien sabe que cotizar no es vender,
 * que el precio se congela al cotizar y que una cotizacion es de una tienda.
 *
 * LO QUE ESTA CLASE HACE, Y POR QUE:
 *
 *  - RESUELVE EL CONTEXTO (la tienda activa y su fecha de negocio) a traves
 *    de `PosContext`, el mismo que usa el cobro: cotizar y cobrar hablan de la
 *    MISMA tienda y del MISMO dia.
 *  - RESUELVE LA SERIE DE LAS COTIZACIONES (el papel `quotation`), y NO la
 *    del documento: una cotizacion que nadie acepta no puede quemar un
 *    correlativo fiscal.
 *  - VALIDA la entrada antes de tocar el dominio, y responde 422 con
 *    `{ errorMsg }` cuando algo no vale.
 *  - DECLARA los importes (texto decimal) antes de que el dominio los
 *    guarde: un importe es un texto decimal, nunca un `float`.
 *  - CALCULA el TOTAL con el MOTOR (el mismo `PosBudget` que calcula el del
 *    carrito), porque un total guardado aparte del motor es una segunda
 *    verdad.
 *
 * Y LO QUE NO HACE: no cobra, no reserva numero fiscal, no consume stock y
 * no escribe asiento. Convertir una cotizacion es COBRAR, y lo hace la caja
 * (`PosController::checkout`), por el camino de cobro de verdad.
 */
class PosQuotationController extends Controller
{
    public function __construct(
        private readonly Connection $connection,
        private readonly QuotationService $quotations,
        private readonly PosBudget $budget,
        private readonly CustomerBalanceService $balances,
    ) {}

    /**
     * LAS COTIZACIONES de la tienda, las que todavia no son ventas.
     *
     * REGLA que fija este metodo: *la cotizacion es de una tienda, y aqui
     * solo se ven las de la TIENDA ACTIVA*. El cajero de otra tienda no las
     * ve: una oferta es una cosa del mostrador donde se hizo.
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $contexto = $this->contexto($request);

            $cotizaciones = $this->quotations->live(
                (int) $contexto->store()->id,
                $contexto->businessDate(),
            );
        } catch (DomainException $fallo) {
            return $this->falloDelDominio($fallo);
        }

        return response()->json(['quotations' => $cotizaciones]);
    }

    /**
     * EMITE la cotizacion: la oferta, con su numero y su fecha de validez.
     *
     * REGLA que fija este metodo: *cotizar NO es vender*. Lo que se escribe
     * es la cotizacion y sus lineas: no hay venta, ni documento fiscal, ni
     * asiento, ni cambio de stock.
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
            $store = $contexto->store();

            // LA SERIE DE LAS COTIZACIONES, y no la del documento: el numero
            // de una oferta no quema un correlativo fiscal.
            $seriesId = $contexto->quotationSeriesId();

            if ($seriesId === null) {
                throw new DomainException(DomainErrorCode::QUOTATION_SIN_SERIE, ['store' => (int) $store->id]);
            }

            $cotizacion = $this->quotations->issue(new QuotationInput(
                storeId: (int) $store->id,
                customerId: isset($datos['customer_id']) ? (int) $datos['customer_id'] : null,
                seriesId: $seriesId,
                lines: $this->lineas($datos),
                validUntil: (string) $datos['valid_until'],
                issuedAt: $contexto->issuedAt(),
                businessDate: $contexto->businessDate(),
                actorId: $request->user()?->id,
                notes: $this->nota($datos),
            ));
        } catch (DomainException $fallo) {
            return $this->falloDelDominio($fallo);
        }

        return response()->json($cotizacion, 201);
    }

    /**
     * MUESTRA la cotizacion: sus lineas con su precio comprometido y su
     * total.
     *
     * Y EL TOTAL LO CALCULA EL MOTOR (el mismo que calcula el del carrito),
     * sobre las lineas COTIZADAS: la cotizacion no guarda totales, porque un
     * total guardado aparte del motor es una segunda verdad.
     *
     * Y LA CADUCIDAD SE DICE: la respuesta dice si la oferta ya vencio, para
     * que la pantalla lo enseñe. Una caducada se puede convertir igual.
     */
    public function show(Request $request, int $quotation): JsonResponse
    {
        try {
            $contexto = $this->contexto($request);
            $store = $contexto->store();

            $cotizacion = $this->quotations->read(
                $quotation,
                (int) $store->id,
                $contexto->businessDate(),
            );

            $total = $this->budget->quote(
                (int) $store->id,
                (int) $cotizacion['series_id'],
                $contexto->issuedAt(),
                PosQuotationLines::deCobro($cotizacion['lines']),
            );
        } catch (DomainException $fallo) {
            return $this->falloDelDominio($fallo);
        } catch (RuntimeException $fallo) {
            // Sin perfil, sin moneda, sin categoria o sin tasa vigente no hay
            // total: es un fallo de la OPERACION, no del servidor.
            return response()->json(['errorMsg' => $fallo->getMessage()], 422);
        }

        return response()->json(array_merge($cotizacion, [
            'total' => $total['grand_total'],
            'breakdown' => $total,
            'customer' => $this->cliente($cotizacion, (int) $store->id),
        ]));
    }

    /**
     * El CLIENTE de la cotizacion, con su saldo DERIVADO.
     *
     * Y POR QUE SE CALCULA AQUI: el saldo del cliente es DERIVADO de sus
     * movimientos (nunca un contador guardado), y lo calcula el mismo
     * servicio que usa el cobro. La pantalla lo ensea junto al nombre, y un
     * saldo en cero que no es el real hace que el cajero cobre en crudo.
     *
     * @param  array<string, mixed>  $cotizacion
     * @return array{id: int, name: string|null, tax_id: string|null, balance: string, due: string}|null
     */
    private function cliente(array $cotizacion, int $storeId): ?array
    {
        $customerId = $cotizacion['customer_id'] === null ? null : (int) $cotizacion['customer_id'];

        if ($customerId === null) {
            return null;
        }

        $saldos = $this->balances->balances($storeId, [$customerId]);
        $saldo = $saldos[$customerId] ?? ['balance' => '0.0000', 'due' => '0.0000'];

        return [
            'id' => $customerId,
            'name' => $cotizacion['customer_name'],
            'tax_id' => $cotizacion['customer_tax_id'],
            'balance' => $saldo['balance'],
            'due' => $saldo['due'],
        ];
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
     * VALIDA la entrada de la cotizacion.
     *
     * REGLA que fija este metodo: *una cotizacion sin lineas, sin cliente o
     * sin fecha de validez no es una cotizacion*. Se responde 422 y el
     * dominio no se toca.
     *
     * @param  array<string, mixed>  $datos
     * @return string|null El mensaje del error, o `null` si todo esta bien.
     */
    private function valida(array $datos): ?string
    {
        $reglas = [
            'customer_id' => ['required', 'integer', 'min:1'],
            // LA FECHA DE VALIDEZ: se DECLARA, no se deduce.
            'valid_until' => ['required', 'date_format:Y-m-d'],
            'lines' => ['required', 'array', 'min:1'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];

        $validador = Validator::make($datos, $reglas);

        if ($validador->fails()) {
            return (string) $validador->errors()->first();
        }

        // Las LINEAS: las reglas del CARRITO, las mismas que las del cobro y
        // las del pedido en espera. Un carrito con dos reglas es un carrito
        // con dos verdades.
        return PosCartValidator::lines($datos);
    }

    /**
     * Las LINEAS de la cotizacion, con el precio que se cotiza.
     *
     * @param  array<string, mixed>  $datos
     * @return list<QuotationLineInput>
     */
    private function lineas(array $datos): array
    {
        $lineas = [];

        foreach ($datos['lines'] as $linea) {
            $lineas[] = new QuotationLineInput(
                productId: (int) $linea['product_id'],
                quantity: PosAmount::declare($linea['quantity'], 'cantidad'),
                unitPrice: PosAmount::declare($linea['unit_price'], 'precio'),
                discount: PosAmount::declare($linea['discount'] ?? '0', 'descuento'),
            );
        }

        return $lineas;
    }

    /**
     * La NOTA que escribe el cajero.
     *
     * Y UNA NOTA VACIA NO ES UNA NOTA: se guarda como `null`, y no como una
     * cadena de espacios que el cajero tendria que borrar.
     *
     * @param  array<string, mixed>  $datos
     */
    private function nota(array $datos): ?string
    {
        $nota = isset($datos['notes']) ? trim((string) $datos['notes']) : '';

        if ($nota === '') {
            return null;
        }

        return mb_substr($nota, 0, 2000);
    }
}
