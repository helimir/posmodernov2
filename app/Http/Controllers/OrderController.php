<?php

namespace App\Http\Controllers;

use App\Domain\Auth\Enums\Permission;
use App\Domain\Exceptions\DomainException;
use App\Domain\Order\OrderInput;
use App\Domain\Order\OrderLineInput;
use App\Domain\Order\OrderService;
use App\Domain\Order\OrderStatus;
use App\Models\Order;
use App\Models\Sale;
use App\Support\I18n\TranslationCatalog;
use App\Support\Pos\PosAmount;
use App\Support\Pos\PosBudget;
use App\Support\Pos\PosCartValidator;
use App\Support\Pos\PosContext;
use App\Support\Pos\PosDocumentLines;
use DateTimeImmutable;
use Illuminate\Database\Connection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

/**
 * La PUERTA del pedido: se RECIBE, se CONFIRMA y se CANCELA.
 *
 * REGLA que fija esta clase: *esta clase NO decide nada de negocio*. Recibe,
 * confirma y cancela, y delega las reglas en `OrderService`, que es quien
 * sabe que un pedido no es una venta, que su numero es de su propia serie, que
 * su precio queda congelado y que un hecho no se borra.
 *
 * Y LOS PERMISOS van con la RUTA, y cada uno es un ACTO distinto:
 *
 *  - `order.create`: RECIBIR el pedido (quien esta en el mostrador).
 *  - `order.confirm`: CONFIRMARLO (quien compra el compromiso del negocio).
 *  - `order.cancel`: CANCELARLO (quien cierra el compromiso, con su motivo).
 *
 * Y FACTURAR un pedido NO es un permiso del pedido: es COBRAR, y por eso exige
 * `sales.create` (la caja). Un pedido convertido ES una venta, y el mismo
 * criterio con el que la cotizacion se convierte desde la caja.
 *
 * Y CADA ESCRITURA QUEDA ANOTADA: en la fila (quien lo hizo) y en la
 * auditoria de negocio (que paso, cuando y desde donde). Un pedido sin rastro
 * es un pedido que nadie puede defender despues.
 */
class OrderController extends StoreContextController
{
    /**
     * Cuantos pedidos trae cada pagina.
     */
    private const POR_PAGINA = 25;

    public function __construct(
        Connection $connection,
        private readonly OrderService $orders,
        private readonly PosBudget $budget,
    ) {
        parent::__construct($connection);
    }

    /**
     * LA LISTA de los pedidos: el compromiso comercial del cliente y lo que
     * fue de el.
     *
     * Y LA LISTA TRAE TODOS, tambien los cancelados: un pedido cancelado es
     * un hecho, y un hecho que no se puede consultar no se puede defender. Lo
     * que acota es el filtro por estado.
     *
     * El CONTRATO de los props es el de `resources/js/pages/orders/index.tsx`:
     *
     *  - `orders`: lista de `{ id, reference_no, status, business_date,
     *    placed_at, customer, store, items }`.
     *  - `filters`: `{ status, customer_id }`, tal y como se aplican.
     *  - `pagination`: `{ page, per_page, total, last_page }`.
     */
    public function index(Request $request): Response
    {
        $filtroEstado = $this->filtroDeEstado($request);
        $filtroCliente = $this->filtroDeCliente($request);
        $pagina = $this->pagina($request);

        $consulta = Order::query()
            ->with(['customer:id,name'])
            ->with('store:id,name');

        if ($filtroEstado !== '') {
            $consulta->where('status', $filtroEstado);
        }

        if ($filtroCliente !== null) {
            $consulta->where('customer_id', $filtroCliente);
        }

        $total = (clone $consulta)->count();

        $pedidos = $consulta
            ->orderByDesc('business_date')
            ->orderByDesc('id')
            ->forPage($pagina, self::POR_PAGINA)
            ->get();

        $filas = [];

        foreach ($pedidos as $pedido) {
            $filas[] = [
                'id' => (int) $pedido->id,
                'reference_no' => (string) $pedido->reference_no,
                'status' => (string) $pedido->status,
                'business_date' => $pedido->business_date?->format('Y-m-d'),
                'placed_at' => $pedido->placed_at?->format('Y-m-d H:i:s'),
                'customer' => [
                    'id' => (int) $pedido->customer_id,
                    'name' => (string) ($pedido->customer?->name ?? ''),
                ],
                'store' => [
                    'id' => (int) $pedido->store_id,
                    'name' => (string) ($pedido->store?->name ?? ''),
                ],
                'items' => $pedido->items()->count(),
            ];
        }

        return Inertia::render('orders/index', [
            'orders' => $filas,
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
        ]);
    }

    /**
     * La FICHA de un pedido: sus lineas, su total, su estado y su venta.
     *
     * Un pedido que no existe (o que es de otra tienda) es un 404: no se le
     * dice a quien pregunta que existe.
     *
     * El CONTRATO de los props es el de `resources/js/pages/orders/show.tsx`:
     *
     *  - `order`: `{ id, reference_no, number, status, business_date,
     *    placed_at, confirmed_at, cancelled_at, cancel_reason, converted_at,
     *    notes, customer, store, lines, totals, sale_id, sale_reference_no,
     *    can_confirm, can_cancel }`.
     */
    public function show(Request $request, int $order): Response
    {
        $modelo = Order::query()
            ->with(['customer:id,name,tax_id'])
            ->with('store:id,name')
            ->with('items.product:id,code,name')
            ->find($order);

        abort_if($modelo === null, 404);

        $storeId = (int) $modelo->store_id;
        $estado = OrderStatus::tryFrom((string) $modelo->status);

        $totales = $this->budget->quote(
            $storeId,
            (int) $modelo->series_id,
            $this->instanteDeEmision($modelo),
            PosDocumentLines::deCobro($this->lineasDeCobro($modelo)),
        );

        $venta = $modelo->sale_id === null ? null : Sale::query()->find((int) $modelo->sale_id);

        return Inertia::render('orders/show', [
            'order' => [
                'id' => (int) $modelo->id,
                'reference_no' => (string) $modelo->reference_no,
                'number' => (int) $modelo->number,
                'status' => (string) $modelo->status,
                'business_date' => $modelo->business_date?->format('Y-m-d'),
                'placed_at' => $modelo->placed_at?->format('Y-m-d H:i:s'),
                'confirmed_at' => $modelo->confirmed_at?->format('Y-m-d H:i:s'),
                'cancelled_at' => $modelo->cancelled_at?->format('Y-m-d H:i:s'),
                'cancel_reason' => $modelo->cancel_reason,
                'converted_at' => $modelo->converted_at?->format('Y-m-d H:i:s'),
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
                ],
                // LA VENTA que salio de el: sin ese enlace, "este pedido" y
                // "esta venta" serian dos hechos que nadie puede juntar.
                'sale_id' => $modelo->sale_id === null ? null : (int) $modelo->sale_id,
                'sale_reference_no' => $venta?->invoice_no,
                // LOS BOTONES: solo donde TIENEN SENTIDO, y solo si el
                // permiso lo permite. El permiso es la ley: el boton es una
                // cortesia.
                'can_confirm' => $estado !== null
                    && $estado->esConfirmable()
                    && ($request->user()?->can(Permission::OrderConfirm->value) ?? false),
                'can_cancel' => $estado !== null
                    && $estado->esCancelable()
                    && ($request->user()?->can(Permission::OrderCancel->value) ?? false),
            ],
            'currency' => $this->contexto($request)->currency(),
            'business_date' => $this->contexto($request)->businessDate()->format('Y-m-d'),
        ]);
    }

    /**
     * RECIBE el pedido: el compromiso del cliente, con su numero y sus lineas.
     *
     * Y NO ES UNA VENTA: lo que se escribe es el pedido y sus lineas. No hay
     * venta, ni documento fiscal, ni asiento, ni cambio de stock.
     *
     * Responde 201 con el pedido: `{ id, reference_no, status, customer_id,
     * business_date, items }`.
     */
    public function store(Request $request): JsonResponse
    {
        $datos = $request->all();

        $error = $this->validar($datos);

        if ($error !== null) {
            return response()->json(['errorMsg' => $error], 422);
        }

        try {
            $contexto = $this->contexto($request);
            $tienda = $contexto->store();

            // LA SERIE DE LOS PEDIDOS, y no la del documento: un pedido no es
            // un documento fiscal, y un pedido que nadie convierte no puede
            // quemar un correlativo fiscal. Y SI LA TIENDA NO TIENE SERIE, lo
            // dice el DOMINIO (con su codigo), no esta puerta.
            $seriesId = $contexto->orderSeriesId() ?? 0;

            $pedido = $this->orders->place(new OrderInput(
                storeId: (int) $tienda->id,
                customerId: (int) $datos['customer_id'],
                seriesId: $seriesId,
                lines: $this->lineasDeLaEntrada($datos),
                businessDate: $contexto->businessDate()->format('Y-m-d'),
                placedAt: $contexto->issuedAt(),
                actorId: $request->user()?->id,
                notes: $this->nota($datos),
            ));
        } catch (DomainException $fallo) {
            return $this->falloDelDominio($fallo);
        } catch (RuntimeException $fallo) {
            return $this->fallo($fallo);
        }

        $this->auditar(
            $request,
            'order.created',
            'order',
            (int) $pedido['id'],
            [
                'reference_no' => (string) $pedido['reference_no'],
                'customer_id' => (int) $pedido['customer_id'],
            ],
            (int) $tienda->id
        );

        return response()->json([
            'id' => (int) $pedido['id'],
            'reference_no' => (string) $pedido['reference_no'],
            'status' => (string) $pedido['status'],
            'customer_id' => (int) $pedido['customer_id'],
            'business_date' => (string) $pedido['business_date'],
            'items' => count($pedido['lines']),
        ], 201);
    }

    /**
     * CONFIRMA el pedido: el negocio se compra el compromiso.
     *
     * Y ES UN ACTO APARTE: quien recibe el pedido en el mostrador no es quien
     * decide si el negocio se lo compra.
     */
    public function confirmar(Request $request, int $order): JsonResponse
    {
        try {
            $tienda = $this->tienda($request);
            $this->orders->confirm($order, (int) $tienda->id, $request->user()?->id);
        } catch (DomainException $fallo) {
            return $this->falloDelDominio($fallo);
        } catch (RuntimeException $fallo) {
            return $this->fallo($fallo);
        }

        $this->auditar(
            $request,
            'order.confirmed',
            'order',
            $order,
            [],
            (int) $tienda->id
        );

        return response()->json([
            'id' => $order,
            'status' => OrderStatus::Confirmed->value,
        ]);
    }

    /**
     * CANCELA el pedido: el compromiso se cierra, con su motivo.
     *
     * Y EL MOTIVO ES OBLIGATORIO: un compromiso cerrado sin motivo es un
     * compromiso que nadie sabe por que se cerro.
     */
    public function cancelar(Request $request, int $order): JsonResponse
    {
        $motivo = trim((string) ($request->all()['reason'] ?? ''));

        if ($motivo === '') {
            return response()->json([
                'errorMsg' => app(TranslationCatalog::class)
                    ->trans('expense.anulacion_motivo_requerido'),
            ], 422);
        }

        try {
            $tienda = $this->tienda($request);
            $this->orders->cancel($order, (int) $tienda->id, $motivo, $request->user()?->id);
        } catch (DomainException $fallo) {
            return $this->falloDelDominio($fallo);
        } catch (RuntimeException $fallo) {
            return $this->fallo($fallo);
        }

        $this->auditar(
            $request,
            'order.cancelled',
            'order',
            $order,
            ['reason' => $motivo],
            (int) $tienda->id
        );

        return response()->json([
            'id' => $order,
            'status' => OrderStatus::Cancelled->value,
            'cancel_reason' => $motivo,
        ]);
    }

    /**
     * VALIDA la entrada del pedido.
     *
     * REGLA que fija este metodo: *un pedido sin lineas, sin cliente o sin
     * fecha de negocio no es un pedido*. Se responde 422 y el dominio no se
     * toca.
     */
    private function validar(array $datos): ?string
    {
        $reglas = [
            'customer_id' => ['required', 'integer', 'min:1'],
            'lines' => ['required', 'array', 'min:1'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];

        $validador = Validator::make($datos, $reglas);

        if ($validador->fails()) {
            return (string) $validador->errors()->first();
        }

        // Y LAS LINEAS: las reglas del CARRITO, las mismas que las del cobro.
        // Un carrito con dos reglas es un carrito con dos verdades.
        return PosCartValidator::lines($datos);
    }

    /**
     * LAS LINEAS del pedido, con el precio que se pide.
     *
     * @return list<OrderLineInput>
     */
    private function lineasDeLaEntrada(array $datos): array
    {
        $lineas = [];

        foreach ($datos['lines'] as $linea) {
            $lineas[] = new OrderLineInput(
                productId: (int) $linea['product_id'],
                quantity: PosAmount::declare($linea['quantity'], 'cantidad'),
                unitPrice: PosAmount::declare($linea['unit_price'], 'precio'),
                discount: PosAmount::declare($linea['discount'] ?? '0', 'descuento'),
            );
        }

        return $lineas;
    }

    /**
     * La NOTA que escribe quien recibe el pedido.
     */
    private function nota(array $datos): ?string
    {
        $nota = isset($datos['notes']) ? trim((string) $datos['notes']) : '';

        if ($nota === '') {
            return null;
        }

        return mb_substr($nota, 0, 2000);
    }

    /**
     * LAS LINEAS del pedido, tal como las entiende el motor de impuestos.
     *
     * @return list<array{product_id: int, quantity: string, unit_price: string, discount: string}>
     */
    private function lineasDeCobro(Order $pedido): array
    {
        $lineas = [];

        foreach ($pedido->items as $item) {
            $lineas[] = [
                'product_id' => (int) $item->product_id,
                'quantity' => (string) $item->quantity,
                // El PRECIO PEDIDO: el comprometido, no el de catalogo.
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
    private function lineas(Order $pedido, array $totales): array
    {
        $desglose = $totales['lines'] ?? [];

        $lineas = [];

        foreach ($pedido->items->values() as $indice => $item) {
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
     * El INSTANTE de emision del pedido, en la ZONA de su tienda.
     *
     * Y POR QUE LA ZONA: la tasa vigente se resuelve por la FECHA, y la fecha
     * del documento es la de la TIENDA que lo recibio, no la del servidor. La
     * misma regla que el reloj de la caja.
     */
    private function instanteDeEmision(Order $pedido): DateTimeImmutable
    {
        $zona = (new PosContext($this->connection))->timezoneOf((int) $pedido->store_id);

        $recibido = $pedido->placed_at;

        if ($recibido === null) {
            return new DateTimeImmutable('now', $zona);
        }

        return $recibido->copy()->setTimezone($zona)->toDateTimeImmutable();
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

        return in_array($estado, OrderStatus::filtros(), true) ? $estado : '';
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
