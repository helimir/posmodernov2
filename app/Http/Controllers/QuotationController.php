<?php

namespace App\Http\Controllers;

use App\Domain\Auth\Enums\Permission;
use App\Domain\Exceptions\DomainException;
use App\Domain\Quotation\QuotationDelivery;
use App\Domain\Quotation\QuotationExpiry;
use App\Domain\Quotation\QuotationService;
use App\Domain\Quotation\QuotationStatus;
use App\Models\PrintTarget;
use App\Models\Quotation;
use App\Models\Sale;
use App\Support\Audit\AuditWriter;
use App\Support\Pos\PosBudget;
use App\Support\Pos\PosContext;
use App\Support\Pos\PosCurrency;
use App\Support\Pos\PosQuotationLines;
use DateTimeImmutable;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * El BACKOFFICE de las cotizaciones: la LISTA y la FICHA.
 *
 * REGLA que fija esta clase: *una cotizacion que no se ve, no existe*. La
 * oferta se emitia en la caja, se le daba al cliente A MANO y se perdia: un
 * documento que el negocio no puede consultar es un documento que no se puede
 * defender.
 *
 * Y LOS TRES PILARES de la pantalla:
 *
 *  - LA LISTA: el estado, la fecha, el cliente y el importe de cada
 *    cotizacion, con sus filtros (por estado y por cliente).
 *  - LA FICHA: sus lineas, sus totales, sus impuestos, su caducidad y si se
 *    vendio.
 *  - LA CANCELACION: la UNICA escritura de la pantalla. Una cotizacion
 *    emitida NO SE CAMBIA (sus numeros ya son la promesa del negocio): si hay
 *    que corregirla, se cancela y se emite otra.
 *
 * Y EL ALCANCE ES EL DEL ROL: el `StoreScope` del modelo acota la lectura, y
 * por eso una cotizacion de otra tienda es un 404 (no se le dice que existe).
 * Es el mismo criterio que el de las ventas.
 *
 * Y LOS IMPORTES SON DEL MOTOR: el total de la lista y el de la ficha los
 * calcula el motor de impuestos (`PosBudget`), con las lineas COTIZADAS. La
 * cotizacion no guarda totales, y un total guardado aparte del motor es una
 * segunda verdad.
 */
class QuotationController extends Controller
{
    /**
     * Cuantas cotizaciones trae cada pagina.
     */
    private const POR_PAGINA = 25;

    public function __construct(
        private readonly Connection $connection,
        private readonly QuotationService $quotations,
        private readonly QuotationExpiry $expiry,
        private readonly QuotationDelivery $delivery,
        private readonly PosBudget $budget,
        private readonly PosCurrency $currency,
    ) {}

    /**
     * La LISTA de cotizaciones, con sus filtros.
     *
     * El CONTRATO de los props es el de
     * `resources/js/pages/quotations/index.tsx`:
     *
     *  - `quotations`: lista de `{ id, reference_no, status, expired,
     *    business_date, issued_at, valid_until, total, items_count, customer,
     *    store }`. Los importes son TEXTO decimal.
     *  - `filters`: `{ status, customer_id }`, tal y como se aplican.
     *  - `pagination`: `{ page, per_page, total, last_page }`.
     */
    public function index(Request $request): Response
    {
        $filtroEstado = $this->filtroDeEstado($request);
        $filtroCliente = $this->filtroDeCliente($request);
        $pagina = $this->pagina($request);

        // LAS TIENDAS del alcance, y SUS DIAS DE NEGOCIO.
        //
        // Y EL RELOJ SE LEE UNA VEZ POR PETICION, Y NO SE MEMORIZA EN NINGUN
        // OBJETO VIVO: el enrutador de Laravel guarda la instancia del
        // controlador entre peticiones (una pantalla abierta, un mostrador con
        // dos pestanas), y un dia guardado en un servicio sobrevive a la
        // peticion que lo pidio. Un reloj congelado en ayer hace que la
        // lista siga diciendo que una oferta esta vigente cuando ya caduco.
        $tiendas = $this->tiendasDelAlcance();
        $dias = $this->expiry->businessDatesOf($tiendas);

        $consulta = Quotation::query()
            ->with(['customer:id,name'])
            ->with('store:id,name')
            ->with('items');

        if ($filtroEstado === QuotationStatus::FILTRO_CADUCADA) {
            $this->filtraLasCaducadas($consulta, $dias);
        } elseif ($filtroEstado !== '') {
            $consulta->where('status', $filtroEstado);
        }

        if ($filtroCliente !== null) {
            $consulta->where('customer_id', $filtroCliente);
        }

        $total = (clone $consulta)->count();

        $cotizaciones = $consulta
            ->orderByDesc('business_date')
            ->orderByDesc('id')
            ->forPage($pagina, self::POR_PAGINA)
            ->get();

        $filas = [];

        foreach ($cotizaciones as $cotizacion) {
            $filas[] = $this->fila($cotizacion, $dias);
        }

        return Inertia::render('quotations/index', [
            'quotations' => $filas,
            'filters' => [
                'status' => $filtroEstado,
                'customer_id' => $filtroCliente,
            ],
            'pagination' => [
                'page' => $pagina,
                'per_page' => self::POR_PAGINA,
                'total' => $total,
                'last_page' => max(1, (int) ceil($total / self::POR_PAGINA)),
            ],
            // Los CLIENTES que tienen cotizacion: el filtro es por cliente, y
            // el selector ofrece los que se pueden filtrar.
            'customers' => $this->clientesConCotizaciones($tiendas),
        ]);
    }

    /**
     * La FICHA de una cotizacion: sus lineas, sus totales, sus impuestos, su
     * caducidad y si se vendio.
     *
     * Una cotizacion que no existe (o que es de otra tienda) es un 404: no se
     * le dice a quien pregunta que existe.
     *
     * El CONTRATO de los props es el de
     * `resources/js/pages/quotations/show.tsx`:
     *
     *  - `quotation`: `{ id, reference_no, number, status, expired,
     *    business_date, issued_at, valid_until, notes, customer, store, lines,
     *    totals, sold, sale_id, sale_reference_no, can_cancel, cancelled_at,
     *    cancel_reason }`.
     *  - `print_targets`: los destinos FISICOS de la tienda.
     *  - `currency`: la moneda del perfil de la serie de la cotizacion.
     */
    public function show(Request $request, int $quotation): Response
    {
        $modelo = Quotation::query()
            ->with(['customer:id,name,tax_id'])
            ->with('store:id,name')
            ->with('items.product:id,code,name')
            ->find($quotation);

        abort_if($modelo === null, 404);

        $storeId = (int) $modelo->store_id;
        $totales = $this->totales($modelo);
        // EL RELOJ DE LA TIENDA, LEIDO AHORA: la caducidad se mide con el
        // dia de la tienda de esta peticion, no con el de la anterior.
        $caducada = $this->expiry->isExpired(
            $modelo->valid_until?->format('Y-m-d') ?? '',
            $this->expiry->businessDateOf($storeId),
        );
        $estado = QuotationStatus::tryFrom((string) $modelo->status);

        $venta = $modelo->sale_id === null
            ? null
            : Sale::query()->find((int) $modelo->sale_id);

        $moneda = $this->currency->forSeries((int) $modelo->series_id);

        return Inertia::render('quotations/show', [
            'quotation' => [
                'id' => (int) $modelo->id,
                'reference_no' => (string) $modelo->reference_no,
                'number' => (int) $modelo->number,
                'status' => (string) $modelo->status,
                'expired' => $caducada,
                'business_date' => $modelo->business_date?->format('Y-m-d'),
                'issued_at' => $modelo->issued_at?->format('Y-m-d H:i:s'),
                'valid_until' => $modelo->valid_until?->format('Y-m-d'),
                'notes' => $modelo->notes,
                'customer' => [
                    'id' => (int) $modelo->customer_id,
                    'name' => (string) ($modelo->customer?->name ?? ''),
                    'tax_id' => $modelo->customer?->tax_id,
                ],
                'store' => [
                    'id' => $storeId,
                    'name' => (string) ($modelo->store?->name ?? ''),
                ],
                'lines' => $this->lineas($modelo, $totales),
                'totals' => [
                    'subtotal' => (string) $totales['subtotal'],
                    'discount' => (string) $totales['discount'],
                    'tax_total' => (string) $totales['tax_total'],
                    'rounding_adjustment' => (string) $totales['rounding_adjustment'],
                    'grand_total' => (string) $totales['grand_total'],
                    'lines' => $totales['lines'],
                ],
                // SI SE VENDIO: el vinculo con la venta. Sin ese enlace,
                // "esta cotizacion" y "esta venta" serian dos hechos que
                // nadie puede juntar.
                'sold' => $modelo->sale_id !== null,
                'sale_id' => $modelo->sale_id === null ? null : (int) $modelo->sale_id,
                'sale_reference_no' => $venta?->invoice_no,
                // LA CANCELACION: cuando se cerro y por que.
                'cancelled_at' => $modelo->cancelled_at?->format('Y-m-d H:i:s'),
                'cancel_reason' => $modelo->cancel_reason,
                // EL BOTON DE CANCELAR: solo donde TIENE SENTIDO, y solo si
                // el permiso lo permite. El permiso es la ley: el boton es
                // una cortesia.
                'can_cancel' => $estado !== null
                    && $estado->esCancelable()
                    && ($request->user()?->can(Permission::QuotationCancel->value) ?? false),
            ],
            'print_targets' => $this->destinosDeImpresion($storeId),
            'currency' => $moneda,
            // EL CORREO: lo que el TRANSPORTE dijo del ultimo envio. Sin
            // esto, el mostrador no sabe si la oferta llego al cliente: el
            // acuse existe (F3-77) y nadie lo mira.
            'delivery' => $this->entregaDelCorreo($quotation),
        ]);
    }

    /**
     * CANCELA la cotizacion: la oferta se CIERRA, con su motivo.
     *
     * REGLA que fija esta clase: *una cotizacion emitida NO SE CAMBIA*. La
     * unica escritura del backoffice es esta, y lo que escribe es una
     * CANCELACION: un hecho nuevo, con su motivo, que no borra la oferta ni
     * devuelve su numero.
     *
     * Y LA RESPUESTA es el estado de la cotizacion DESPUES: `{ id, status,
     * cancelled_at, reason }`.
     */
    public function cancelar(Request $request, int $quotation): JsonResponse
    {
        // LA COTIZACION, con su ALCANCE: la del rol de quien pregunta. Una
        // cotizacion de otra tienda no existe para el: un 404, no un 403.
        $modelo = Quotation::query()->find($quotation);

        abort_if($modelo === null, 404);

        $motivo = trim((string) ($request->input('reason') ?? ''));

        try {
            $this->quotations->cancel($quotation, (int) $modelo->store_id, $motivo);
        } catch (DomainException $fallo) {
            return response()->json(['errorMsg' => $this->mensajeDelDominio($fallo)], 422);
        }

        $cancelada = $this->connection->table('quotations')->where('id', $quotation)->first();

        // LA CONSTANCIA: quien cerro la oferta y por que. Una oferta cerrada
        // sin rastro es una oferta que nadie puede defender despues.
        (new AuditWriter($this->connection))->recordFor(
            $request,
            'quotation.cancelled',
            'quotation',
            $quotation,
            [
                'reference_no' => (string) $modelo->reference_no,
                'reason' => $motivo,
            ],
            (int) $modelo->store_id
        );

        return response()->json([
            'id' => $quotation,
            'status' => QuotationStatus::Cancelled->value,
            'cancelled_at' => $cancelada === null || $cancelada->cancelled_at === null
                ? null
                : (string) $cancelada->cancelled_at,
            'reason' => $motivo,
        ]);
    }

    /**
     * LA FILA de la lista: lo que la pantalla enseña de cada cotizacion.
     *
     * @param  array<int, string>  $dias  El dia de negocio de cada tienda, el
     *                                    de ESTA peticion.
     * @return array<string, mixed>
     */
    private function fila(Quotation $cotizacion, array $dias): array
    {
        $storeId = (int) $cotizacion->store_id;

        // El dia de la tienda: el de ESTA peticion. Y si la tienda no esta en
        // el mapa (una tienda que se abrio despues), se lee su reloj: un
        // dia que no se puede resolver no puede ser el de ayer.
        $dia = $dias[$storeId] ?? $this->expiry->businessDateOf($storeId);

        return [
            'id' => (int) $cotizacion->id,
            'reference_no' => (string) $cotizacion->reference_no,
            'status' => (string) $cotizacion->status,
            'expired' => $this->expiry->isExpired($cotizacion->valid_until?->format('Y-m-d') ?? '', $dia),
            'business_date' => $cotizacion->business_date?->format('Y-m-d'),
            'issued_at' => $cotizacion->issued_at?->format('Y-m-d H:i:s'),
            'valid_until' => $cotizacion->valid_until?->format('Y-m-d'),
            // EL IMPORTE: el del motor de impuestos.
            'total' => $this->totalDe($cotizacion),
            'items_count' => $cotizacion->items->count(),
            'customer' => [
                'id' => (int) $cotizacion->customer_id,
                'name' => (string) ($cotizacion->customer?->name ?? ''),
            ],
            // LA TIENDA: el ambito del rol puede abarcar mas de una tienda, y
            // sin la columna la lista no se puede leer.
            'store' => [
                'id' => $storeId,
                'name' => (string) ($cotizacion->store?->name ?? ''),
            ],
        ];
    }

    /**
     * El TOTAL de una cotizacion: el del motor, con sus lineas cotizadas.
     *
     * @return array<string, mixed>
     */
    private function totales(Quotation $cotizacion): array
    {
        return $this->budget->quoteDetallada(
            (int) $cotizacion->store_id,
            (int) $cotizacion->series_id,
            $this->instanteDeEmision($cotizacion),
            PosQuotationLines::deCobro($this->lineasDeCobro($cotizacion)),
        );
    }

    /**
     * El TOTAL de una cotizacion, sin desglose.
     */
    private function totalDe(Quotation $cotizacion): string
    {
        $totales = $this->budget->quote(
            (int) $cotizacion->store_id,
            (int) $cotizacion->series_id,
            $this->instanteDeEmision($cotizacion),
            PosQuotationLines::deCobro($this->lineasDeCobro($cotizacion)),
        );

        return (string) $totales['grand_total'];
    }

    /**
     * El INSTANTE de emision de la cotizacion, en la ZONA de su tienda.
     *
     * Y POR QUE LA ZONA: la tasa vigente se resuelve por la FECHA, y la
     * fecha del documento es la de la TIENDA que lo emitio, no la del
     * servidor. La misma regla que el reloj de la caja.
     */
    private function instanteDeEmision(Quotation $cotizacion): DateTimeImmutable
    {
        $zona = (new PosContext($this->connection))->timezoneOf((int) $cotizacion->store_id);

        $emitido = $cotizacion->issued_at;

        if ($emitido === null) {
            return new DateTimeImmutable('now', $zona);
        }

        return $emitido->copy()->setTimezone($zona)->toDateTimeImmutable();
    }

    /**
     * LAS LINEAS de la cotizacion, tal como las entiende el motor.
     *
     * @return list<array{product_id: int, quantity: string, unit_price: string, discount: string}>
     */
    private function lineasDeCobro(Quotation $cotizacion): array
    {
        $lineas = [];

        foreach ($cotizacion->items as $item) {
            $lineas[] = [
                'product_id' => (int) $item->product_id,
                'quantity' => (string) $item->quantity,
                // El PRECIO COTIZADO: el comprometido, no el de catalogo.
                'unit_price' => (string) $item->unit_price,
                'discount' => (string) $item->discount,
            ];
        }

        return $lineas;
    }

    /**
     * LAS LINEAS de la ficha, con el desglose del impuesto del motor.
     *
     * @param  array<string, mixed>  $totales
     * @return list<array<string, mixed>>
     */
    private function lineas(Quotation $cotizacion, array $totales): array
    {
        $desglose = $totales['lines'] ?? [];

        $lineas = [];

        foreach ($cotizacion->items->values() as $indice => $item) {
            $producto = $item->product;
            $impuesto = $desglose[$indice] ?? [];

            $lineas[] = [
                'product_id' => (int) $item->product_id,
                'code' => (string) ($producto?->code ?? ''),
                'name' => (string) ($producto?->name ?? ''),
                'quantity' => (string) $item->quantity,
                'unit_price' => (string) $item->unit_price,
                'discount' => (string) $item->discount,
                'base_amount' => (string) ($impuesto['base_amount'] ?? '0.0000'),
                'tax_amount' => (string) ($impuesto['tax_amount'] ?? '0.0000'),
                'line_total' => (string) ($impuesto['line_total'] ?? '0.0000'),
            ];
        }

        return $lineas;
    }

    /**
     * Los CLIENTES que tienen cotizacion en el alcance: los del filtro.
     *
     * @param  list<int>  $tiendas  Las tiendas del alcance.
     * @return list<array{id: int, name: string}>
     */
    private function clientesConCotizaciones(array $tiendas): array
    {
        $filas = $this->connection->table('quotations')
            ->join('customers', 'customers.id', '=', 'quotations.customer_id')
            ->whereIn('quotations.store_id', $tiendas)
            ->distinct()
            ->orderBy('customers.name')
            ->get(['customers.id', 'customers.name']);

        $clientes = [];

        foreach ($filas as $fila) {
            $clientes[] = [
                'id' => (int) $fila->id,
                'name' => (string) $fila->name,
            ];
        }

        return $clientes;
    }

    /**
     * FILTRA por las CADUCADAS: las emitidas cuya fecha de validez ya paso.
     *
     * Y LA COMPARACION es con el dia de CADA TIENDA: el reloj del negocio es
     * el de la tienda, y una lista que abarca dos tiendas compara con dos
     * dias. Y los dias son los de ESTA peticion: el filtro y las filas que
     * salen debajo tienen que medir la caducidad con el MISMO reloj, o el
     * filtro y la lista dirian cosas distintas.
     *
     * @param  array<int, string>  $dias  El dia de negocio de cada tienda.
     */
    private function filtraLasCaducadas(Builder $consulta, array $dias): void
    {
        $consulta->where(function (Builder $grupo) use ($dias): void {
            foreach ($dias as $storeId => $dia) {
                $grupo->orWhere(function (Builder $una) use ($storeId, $dia): void {
                    $una->where('store_id', $storeId)
                        ->where('status', QuotationStatus::Issued->value)
                        ->where('valid_until', '<', $dia);
                });
            }
        });
    }

    /**
     * Las TIENDAS del alcance: las del rol, o todas si el rol no tiene
     * ambito.
     *
     * @return list<int>
     */
    private function tiendasDelAlcance(): array
    {
        $ambito = (new PosContext($this->connection))->scopeIds();

        if ($ambito !== null) {
            return $ambito;
        }

        return array_values(array_map('intval', $this->connection->table('stores')
            ->where('status', true)
            ->orderBy('id')
            ->pluck('id')
            ->all()));
    }

    /**
     * Los DESTINOS de impresion FISICOS de la tienda.
     *
     * @return list<array{id: int, name: string, transport: string}>
     */
    private function destinosDeImpresion(int $storeId): array
    {
        $filas = $this->connection->table('print_targets')
            ->where('store_id', $storeId)
            ->where('is_active', true)
            ->whereIn('transport', PrintTarget::TRANSPORTES_FISICOS)
            ->orderBy('name')
            ->get(['id', 'name', 'transport']);

        $destinos = [];

        foreach ($filas as $fila) {
            $destinos[] = [
                'id' => (int) $fila->id,
                'name' => (string) $fila->name,
                'transport' => (string) $fila->transport,
            ];
        }

        return $destinos;
    }

    /**
     * LA ENTREGA DEL CORREO: lo que el acuse dice del ULTIMO envio.
     *
     * Y SON DATOS, NO COPY: el estado es un codigo (`sent`, `failed`...) y el
     * motivo lo escribio el transporte. La pantalla los traduce con el
     * catalogo.
     *
     * @return array{status: string, attempts: int, address: string, sent_at: string|null, failure_reason: string|null}|null
     */
    private function entregaDelCorreo(int $quotation): ?array
    {
        $acuse = $this->delivery->acuseDelCorreo($quotation);

        if ($acuse === null) {
            return null;
        }

        return [
            'status' => (string) $acuse->status,
            'attempts' => (int) $acuse->attempts,
            'address' => (string) $acuse->address,
            'sent_at' => $acuse->sent_at === null ? null : (string) $acuse->sent_at,
            'failure_reason' => $acuse->failure_reason === null ? null : (string) $acuse->failure_reason,
        ];
    }

    /**
     * El FILTRO de estado: uno que existe, o ninguno.
     */
    private function filtroDeEstado(Request $request): string
    {
        $estado = $request->query('status');

        if (! is_string($estado)) {
            return '';
        }

        return in_array($estado, QuotationStatus::filtros(), true) ? $estado : '';
    }

    /**
     * El FILTRO de cliente.
     */
    private function filtroDeCliente(Request $request): ?int
    {
        $cliente = $request->query('customer_id');

        if (! is_numeric($cliente)) {
            return null;
        }

        return max(1, (int) $cliente);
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
