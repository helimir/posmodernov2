<?php

namespace App\Http\Controllers;

use App\Domain\Exceptions\DomainException;
use App\Domain\Order\OrderInput;
use App\Domain\Order\OrderLineInput;
use App\Domain\Order\OrderService;
use App\Domain\Order\OrderStatus;
use App\Models\Order;
use App\Support\I18n\TranslationCatalog;
use App\Support\Pos\PosAmount;
use App\Support\Pos\PosCartValidator;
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
     *    placed_at, customer, items }`.
     *  - `filters`: `{ status, customer_id }`, tal y como se aplican.
     *  - `pagination`: `{ page, per_page, total, last_page }`.
     */
    public function index(Request $request): Response
    {
        $filtroEstado = $this->filtroDeEstado($request);
        $filtroCliente = $this->filtroDeCliente($request);
        $pagina = $this->pagina($request);

        $consulta = Order::query()->with(['customer:id,name']);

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
                lines: $this->lineas($datos),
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
    private function lineas(array $datos): array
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
