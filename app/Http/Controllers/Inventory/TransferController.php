<?php

namespace App\Http\Controllers\Inventory;

use App\Domain\Exceptions\DomainException;
use App\Domain\Inventory\TransferNotice;
use App\Domain\Inventory\TransferService;
use App\Domain\Inventory\TransferTransit;
use App\Http\Controllers\StoreContextController;
use App\Support\I18n\TranslationCatalog;
use App\Support\Pos\PosAmount;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Connection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

/**
 * Las TRANSFERENCIAS entre almacenes: la lista, la ficha y el traslado.
 *
 * REGLA que fija esta clase: *la pagina es Inertia y las escrituras son
 * JSON*, como en el resto del repositorio. Y el stock NUNCA se escribe a
 * mano: sale de un LOTE (el que nombra la linea) y llega a otro, y el cache
 * se refresca desde los lotes.
 *
 * Y UNA TRANSFERENCIA NO ES UNA COMPRA: no genera deuda, no compra mercaderia
 * y no escribe en el libro. Es el mismo inventario en otro sitio, y por eso
 * tiene sus propios permisos (`transfer.read` y `transfer.create`).
 *
 * Y EL ALCANCE lo pone el AMBITO DEL ROL (`PosContext::scopeIds()`), el mismo
 * criterio que el resto de pantallas: una transferencia que no es de las
 * tiendas de quien pregunta no se ve (404 en la ficha, y no esta en la
 * lista), y no se puede crear hacia una tienda a la que no se tiene acceso.
 */
class TransferController extends StoreContextController
{
    /**
     * Cuantas transferencias trae cada pagina.
     *
     * Y NO ES UN TOPE DE LA LISTA: es el tope de una PAGINA. Los cincuenta
     * traslados mas recientes son una pantalla, no la lista: un almacen que
     * mueve stock todos los dias tiene mas de cincuenta traslados, y los que
     * no se ven no se pueden revisar.
     */
    private const POR_PAGINA = 50;

    /**
     * Cuantos productos y lotes traen los selectores del alta.
     *
     * Es el catalogo de la tienda y las capas vivas de sus lotes: el tope
     * evita que la pantalla cargue el catalogo entero de un negocio grande.
     */
    private const LIMITE_CATALOGO = 200;

    public function __construct(
        Connection $connection,
        private readonly TransferService $transfers,
    ) {
        parent::__construct($connection);
    }

    /**
     * La PAGINA de las transferencias.
     *
     * El CONTRATO de los props es el de
     * `resources/js/pages/inventory/transfers.tsx`:
     *
     *  - `transfers`: lista de `{ id, number, transfer_date, status, value,
     *    source: { id, name }, destination: { id, name }, lines_count }`. Los
     *    importes son TEXTO decimal.
     *  - `stores`: las tiendas del ambito, para elegir el origen y el
     *    destino del traslado.
     *  - `products`: los productos con ficha en las tiendas del ambito.
     *  - `lots`: las capas vivas de esas tiendas: el stock sale de un lote
     *    CONCRETO, y por eso la pantalla los ofrece (con su COSTE, que es el
     *    de la linea: un traslado sin su coste no se puede revisar).
     *  - `pagination`: `{ page, per_page, total, last_page }`. Los cincuenta
     *    traslados mas recientes son una pantalla, no la lista.
     *  - `business_date`: la fecha de NEGOCIO de la tienda.
     *  - `store`: `{ id, name, code_name }`, la tienda activa.
     */
    public function index(Request $request): Response
    {
        try {
            $tienda = $this->tienda($request);
        } catch (DomainException $fallo) {
            abort(409, $this->mensajeDelDominio($fallo));
        } catch (RuntimeException $fallo) {
            abort(409, $fallo->getMessage());
        }

        $contexto = $this->contexto($request);
        $ambito = $this->ambito($request);
        $listado = $this->transferencias($ambito, $this->pagina($request));

        return Inertia::render('inventory/transfers', [
            'transfers' => $listado['transfers'],
            'pagination' => $listado['pagination'],
            'stores' => $this->tiendas($ambito),
            'products' => $this->productos($ambito),
            'lots' => $this->lotes($ambito),
            'currency' => $contexto->currency(),
            'business_date' => $contexto->businessDate()->format('Y-m-d'),
            'store' => $this->propsDeTienda($tienda),
        ]);
    }

    /**
     * La FICHA de una transferencia: sus lineas, su producto, su cantidad, su
     * lote de salida y su coste.
     *
     * Y LA FICHA DICE SI LLEGO: el traslado EN TRANSITO es un stock que no
     * esta en ningun sitio (ni en el origen ni en el destino), y su valor
     * falta del inventario valorado. La ficha lo dice, porque un traslado en
     * transito sin explicar parece un stock perdido.
     *
     * Y UNA TRANSFERENCIA QUE NO ES DE LAS TIENDAS DE QUIEN PREGUNTA es un
     * 404: no se le dice que existe.
     */
    public function show(Request $request, int $transfer): Response
    {
        $fila = $this->transferenciaDeLaTienda($this->ambito($request), $transfer);

        if ($fila === null) {
            abort(404, app(TranslationCatalog::class)->trans('transfers.transferencia_no_existe'));
        }

        return Inertia::render('inventory/transfer', [
            'transfer' => $this->propsDeLaTransferencia($fila, $this->transfers->transit((int) $fila->id)),
            'lines' => $this->lineas($fila),
            'currency' => $this->contexto($request)->currency(),
            'store' => $this->propsDeTienda($this->tienda($request)),
        ]);
    }

    /**
     * El ALTA: la transferencia DECLARADA (con su numero y sus lineas).
     *
     * Y NO MUEVE STOCK: el stock sale al CONFIRMAR. Declarar un traslado es
     * prepararlo.
     *
     * Responde 201 con `{ id, number, status, value, warning }`.
     */
    public function store(Request $request): JsonResponse
    {
        $datos = $request->all();

        $error = $this->valida($datos);

        if ($error !== null) {
            return response()->json(['errorMsg' => $error], 422);
        }

        $ambito = $this->ambito($request);

        // LAS DOS TIENDAS tienen que estar en el ambito de quien pregunta: no
        // se saca mercaderia de un almacen al que no se tiene acceso, ni se
        // lleva a uno.
        foreach (['source_store_id', 'destination_store_id'] as $campo) {
            $error = $this->exigeTiendaEnAmbito($ambito, (int) $datos[$campo]);

            if ($error !== null) {
                return response()->json(['errorMsg' => $error], 422);
            }
        }

        try {
            $contexto = $this->contexto($request);

            $resultado = $this->transfers->create(
                sourceStoreId: (int) $datos['source_store_id'],
                destinationStoreId: (int) $datos['destination_store_id'],
                lines: $this->lineasDeLaEntrada($datos['lines'] ?? []),
                transferDate: $contexto->businessDate(),
                notes: $this->texto($datos['notes'] ?? null),
            );
        } catch (DomainException $fallo) {
            return $this->falloDelDominio($fallo);
        } catch (RuntimeException $fallo) {
            return $this->fallo($fallo);
        }

        $this->avisaElAsiento($request, $resultado->accountingNotice, (int) $datos['source_store_id'], $resultado->transferId);

        $this->auditar(
            $request,
            'transfer.created',
            'transfer',
            $resultado->transferId,
            [
                'number' => $resultado->number,
                'source_store_id' => (int) $datos['source_store_id'],
                'destination_store_id' => (int) $datos['destination_store_id'],
                'value' => $resultado->value,
                'lines' => count($datos['lines'] ?? []),
            ],
            (int) $datos['source_store_id']
        );

        return response()->json([
            'id' => $resultado->transferId,
            'number' => $resultado->number,
            'status' => $resultado->status,
            'value' => $resultado->value,
            'warning' => $this->textoDelAviso($resultado->accountingNotice),
        ], 201);
    }

    /**
     * La CONFIRMACION: el stock SALE del almacen origen y queda en transito.
     */
    public function confirm(Request $request, int $transfer): JsonResponse
    {
        $fila = $this->transferenciaDeLaTienda($this->ambito($request), $transfer);

        if ($fila === null) {
            return $this->noExiste();
        }

        try {
            $resultado = $this->transfers->confirm((int) $fila->id, $request->user()?->id);
        } catch (DomainException $fallo) {
            return $this->falloDelDominio($fallo);
        } catch (RuntimeException $fallo) {
            return $this->fallo($fallo);
        }

        $this->avisaElAsiento($request, $resultado->accountingNotice, (int) $fila->store_id, (int) $fila->id);

        $this->auditar(
            $request,
            'transfer.dispatched',
            'transfer',
            (int) $fila->id,
            [
                'number' => $resultado->number,
                'status' => $resultado->status,
                'value' => $resultado->value,
            ],
            (int) $fila->store_id
        );

        return response()->json([
            'id' => $resultado->transferId,
            'number' => $resultado->number,
            'status' => $resultado->status,
            'value' => $resultado->value,
            'warning' => $this->textoDelAviso($resultado->accountingNotice),
        ]);
    }

    /**
     * La RECEPCION: el stock LLEGA al almacen destino.
     */
    public function receive(Request $request, int $transfer): JsonResponse
    {
        $fila = $this->transferenciaDeLaTienda($this->ambito($request), $transfer);

        if ($fila === null) {
            return $this->noExiste();
        }

        try {
            $resultado = $this->transfers->receive((int) $fila->id, $request->user()?->id);
        } catch (DomainException $fallo) {
            return $this->falloDelDominio($fallo);
        } catch (RuntimeException $fallo) {
            return $this->fallo($fallo);
        }

        $this->avisaElAsiento($request, $resultado->accountingNotice, (int) $fila->store_id, (int) $fila->id);

        $this->auditar(
            $request,
            'transfer.received',
            'transfer',
            (int) $fila->id,
            [
                'number' => $resultado->number,
                'status' => $resultado->status,
                'value' => $resultado->value,
            ],
            (int) $fila->store_id
        );

        return response()->json([
            'id' => $resultado->transferId,
            'number' => $resultado->number,
            'status' => $resultado->status,
            'value' => $resultado->value,
            'warning' => $this->textoDelAviso($resultado->accountingNotice),
        ]);
    }

    /**
     * La CANCELACION: la transferencia se MARCA, no se borra, y necesita su
     * motivo.
     */
    public function cancel(Request $request, int $transfer): JsonResponse
    {
        $motivo = trim((string) ($request->all()['reason'] ?? ''));

        if ($motivo === '') {
            return response()->json([
                'errorMsg' => app(TranslationCatalog::class)->trans('transfers.cancelacion_motivo_requerido'),
            ], 422);
        }

        $fila = $this->transferenciaDeLaTienda($this->ambito($request), $transfer);

        if ($fila === null) {
            return $this->noExiste();
        }

        try {
            $resultado = $this->transfers->cancel((int) $fila->id, $motivo);
        } catch (DomainException $fallo) {
            return $this->falloDelDominio($fallo);
        } catch (RuntimeException $fallo) {
            return $this->fallo($fallo);
        }

        $this->auditar(
            $request,
            'transfer.cancelled',
            'transfer',
            (int) $fila->id,
            [
                'number' => $resultado->number,
                'reason' => $motivo,
            ],
            (int) $fila->store_id
        );

        return response()->json([
            'id' => $resultado->transferId,
            'number' => $resultado->number,
            'status' => $resultado->status,
            'value' => $resultado->value,
        ]);
    }

    /**
     * La DEVOLUCION AL ORIGEN: la mercaderia que viaja VUELVE al almacen del
     * que salio, con su motivo. No es una anulacion: el traslado salio y volvio.
     */
    public function returnToOrigin(Request $request, int $transfer): JsonResponse
    {
        $motivo = trim((string) ($request->all()['reason'] ?? ''));

        if ($motivo === '') {
            return response()->json([
                'errorMsg' => app(TranslationCatalog::class)->trans('transfers.devolucion_motivo_requerido'),
            ], 422);
        }

        $fila = $this->transferenciaDeLaTienda($this->ambito($request), $transfer);

        if ($fila === null) {
            return $this->noExiste();
        }

        try {
            $resultado = $this->transfers->returnToOrigin((int) $fila->id, $motivo, $request->user()?->id);
        } catch (DomainException $fallo) {
            return $this->falloDelDominio($fallo);
        } catch (RuntimeException $fallo) {
            return $this->fallo($fallo);
        }

        $this->avisaElAsiento($request, $resultado->accountingNotice, (int) $fila->store_id, (int) $fila->id);

        $this->auditar(
            $request,
            'transfer.returned',
            'transfer',
            (int) $fila->id,
            [
                'number' => $resultado->number,
                'status' => $resultado->status,
                'value' => $resultado->value,
                'reason' => $motivo,
            ],
            (int) $fila->store_id
        );

        return response()->json([
            'id' => $resultado->transferId,
            'number' => $resultado->number,
            'status' => $resultado->status,
            'value' => $resultado->value,
            'warning' => $this->textoDelAviso($resultado->accountingNotice),
        ]);
    }

    /**
     * La PAGINA de la peticion.
     *
     * REGLA que fija este metodo: *la pagina la pide el navegador y la
     * cuenta el servidor*. Una pagina que no existe es la primera (no un
     * error), y una pagina que no es un numero es la primera.
     */
    private function pagina(Request $request): int
    {
        $pagina = $request->query('page');

        return is_numeric($pagina) ? max(1, (int) $pagina) : 1;
    }

    /**
     * EL AMBITO de tiendas de quien pregunta: las tiendas que puede leer y
     * en las que puede mover stock.
     *
     * `null` significa "todas las tiendas" (el ambito del rol es global).
     *
     * @return list<int>|null
     */
    private function ambito(Request $request): ?array
    {
        return $this->contexto($request)->scopeIds();
    }

    /**
     * La TRANSFERENCIA, si es de las tiendas del ambito.
     *
     * @param  list<int>|null  $ambito
     * @return object|null La transferencia, o `null` si no existe o no es del
     *                     ambito (en los dos casos es un 404).
     */
    private function transferenciaDeLaTienda(?array $ambito, int $transferId): ?object
    {
        $consulta = $this->connection->table('transfers')->where('id', $transferId);

        if ($ambito !== null) {
            $consulta->where(function ($sub) use ($ambito): void {
                $sub->whereIn('store_id', $ambito)->orWhereIn('destination_store_id', $ambito);
            });
        }

        return $consulta->first();
    }

    /**
     * La RESPUESTA de una transferencia que no existe (o que no es del
     * ambito): un 404 con el contrato de siempre.
     */
    private function noExiste(): JsonResponse
    {
        return response()->json([
            'errorMsg' => app(TranslationCatalog::class)->trans('transfers.transferencia_no_existe'),
        ], 404);
    }

    /**
     * Una TIENDA que no es del ambito: el traslado no se puede hacer.
     *
     * @param  list<int>|null  $ambito
     */
    private function exigeTiendaEnAmbito(?array $ambito, int $storeId): ?string
    {
        if ($ambito === null || in_array($storeId, $ambito, true)) {
            return null;
        }

        return app(TranslationCatalog::class)->trans('transfers.tienda_fuera_de_ambito', [
            'store' => $storeId,
        ]);
    }

    /**
     * Las TRANSFERENCIAS del ambito, las mas recientes primero, PAGINADAS.
     *
     * Y UNA TRANSFERENCIA ES DE LAS TIENDAS DEL AMBITO si su ORIGEN o su
     * DESTINO lo son: un traslado que llega a mi tienda tambien es mio.
     *
     * Y LA PAGINA es del SERVIDOR: los cincuenta traslados mas recientes son
     * una pantalla, no la lista.
     *
     * @param  list<int>|null  $ambito
     * @return array{transfers: list<array<string, mixed>>, pagination: array{page: int, per_page: int, total: int, last_page: int}}
     */
    private function transferencias(?array $ambito, int $pagina): array
    {
        $consulta = $this->connection->table('transfers')
            ->leftJoin('stores as origen', 'origen.id', '=', 'transfers.store_id')
            ->leftJoin('stores as destino', 'destino.id', '=', 'transfers.destination_store_id');

        if ($ambito !== null) {
            $consulta->where(function ($sub) use ($ambito): void {
                $sub->whereIn('transfers.store_id', $ambito)
                    ->orWhereIn('transfers.destination_store_id', $ambito);
            });
        }

        $total = (clone $consulta)->count('transfers.id');

        $filas = $consulta
            ->orderByDesc('transfers.transfer_date')
            ->orderByDesc('transfers.id')
            ->forPage($pagina, self::POR_PAGINA)
            ->get([
                'transfers.id as id',
                'transfers.number as number',
                'transfers.transfer_date as transfer_date',
                'transfers.status as status',
                'transfers.store_id as store_id',
                'transfers.destination_store_id as destination_store_id',
                'origen.name as origen_name',
                'destino.name as destino_name',
            ]);

        $resumen = $this->resumenDeLasLineas($filas->map(static fn (object $fila): int => (int) $fila->id)->all());

        $transferencias = [];

        foreach ($filas as $fila) {
            $transferencias[] = [
                'id' => (int) $fila->id,
                'number' => (string) ($fila->number ?? ''),
                'transfer_date' => (string) $fila->transfer_date,
                'status' => (string) $fila->status,
                // El VALOR de la mercaderia trasladada: el coste de las
                // existencias que cambian de sitio (no es un importe que se
                // mueva).
                'value' => $resumen[(int) $fila->id]['value'] ?? '0.0000',
                'lines_count' => $resumen[(int) $fila->id]['lines'] ?? 0,
                'source' => [
                    'id' => (int) $fila->store_id,
                    'name' => (string) ($fila->origen_name ?? ''),
                ],
                'destination' => [
                    'id' => (int) $fila->destination_store_id,
                    'name' => (string) ($fila->destino_name ?? ''),
                ],
            ];
        }

        return [
            'transfers' => $transferencias,
            'pagination' => [
                'page' => $pagina,
                'per_page' => self::POR_PAGINA,
                'total' => $total,
                'last_page' => max(1, (int) ceil($total / self::POR_PAGINA)),
            ],
        ];
    }

    /**
     * El RESUMEN de las LINEAS de las transferencias listadas: cuantas tiene
     * cada una y cuanto vale su mercaderia.
     *
     * Y ES UNA SOLA CONSULTA, NO UNA POR TRANSFERENCIA: la lista es de hasta
     * cincuenta traslados, y pedir las lineas de uno en uno son cincuenta
     * viajes por la base para pintar una tabla.
     *
     * Y EL VALOR se suma con `BigDecimal` y HALF_UP, como el dominio: el
     * coste y la cantidad son de cuatro decimales, su producto tiene ocho, y
     * un truncamiento y un redondeo no dan lo mismo.
     *
     * @param  list<int>  $transferIds
     * @return array<int, array{lines: int, value: string}>
     */
    private function resumenDeLasLineas(array $transferIds): array
    {
        if ($transferIds === []) {
            return [];
        }

        $filas = $this->connection->table('transfer_items')
            ->whereIn('transfer_id', $transferIds)
            ->orderBy('id')
            ->get(['transfer_id', 'quantity', 'unit_cost']);

        $resumen = [];

        foreach ($filas as $fila) {
            $id = (int) $fila->transfer_id;

            $valor = BigDecimal::of($resumen[$id]['value'] ?? '0')
                ->plus(
                    BigDecimal::of(PosAmount::text($fila->quantity))
                        ->multipliedBy(BigDecimal::of(PosAmount::text($fila->unit_cost)))
                )
                ->toScale(PosAmount::SCALE, RoundingMode::HALF_UP);

            $resumen[$id] = [
                'lines' => ($resumen[$id]['lines'] ?? 0) + 1,
                'value' => (string) $valor,
            ];
        }

        return $resumen;
    }

    /**
     * La TRANSFERENCIA, con sus dos almacenes y con el stock EN CAMINO.
     *
     * Y EL STOCK EN CAMINO es un dato del DOMINIO (`TransferTransit`), no una
     * deduccion de la pantalla: la ficha no lo deduce, lo lee.
     *
     * @return array<string, mixed>
     */
    private function propsDeLaTransferencia(object $fila, TransferTransit $transito): array
    {
        $origen = $this->connection->table('stores')->where('id', (int) $fila->store_id)->first();
        $destino = $this->connection->table('stores')->where('id', (int) $fila->destination_store_id)->first();

        return [
            'id' => (int) $fila->id,
            'number' => (string) ($fila->number ?? ''),
            'transfer_date' => (string) $fila->transfer_date,
            'status' => (string) $fila->status,
            'notes' => $fila->notes === null ? null : (string) $fila->notes,
            'value' => $this->valorDeLaTransferencia((int) $fila->id),
            // EL STOCK EN CAMINO: si esta de camino y cuanto vale. Un traslado
            // en transito es un stock que no esta en ningun sitio, y su valor
            // falta del inventario valorado: la ficha lo dice.
            'in_transit' => $transito->inTransit,
            'in_transit_value' => $transito->value,
            'source' => [
                'id' => (int) $fila->store_id,
                'name' => (string) ($origen->name ?? ''),
            ],
            'destination' => [
                'id' => (int) $fila->destination_store_id,
                'name' => (string) ($destino->name ?? ''),
            ],
        ];
    }

    /**
     * Las LINEAS de la transferencia: el producto, la cantidad, el lote de
     * salida y el coste.
     *
     * @return list<array<string, mixed>>
     */
    private function lineas(object $fila): array
    {
        $filas = $this->connection->table('transfer_items')
            ->join('products', 'products.id', '=', 'transfer_items.product_id')
            ->where('transfer_id', (int) $fila->id)
            ->orderBy('transfer_items.id')
            ->get([
                'transfer_items.id as id',
                'transfer_items.product_id as product_id',
                'transfer_items.source_lot_id as source_lot_id',
                'transfer_items.quantity as quantity',
                'transfer_items.unit_cost as unit_cost',
                'products.code as product_code',
                'products.name as product_name',
            ]);

        $lineas = [];

        foreach ($filas as $linea) {
            $lote = $this->connection->table('inventory_lots')
                ->where('id', (int) $linea->source_lot_id)
                ->first();

            $cantidad = PosAmount::text($linea->quantity);
            $coste = PosAmount::text($linea->unit_cost);

            $lineas[] = [
                'id' => (int) $linea->id,
                'product' => [
                    'id' => (int) $linea->product_id,
                    'code' => (string) $linea->product_code,
                    'name' => (string) $linea->product_name,
                ],
                'quantity' => $cantidad,
                'unit_cost' => $coste,
                // El VALOR de la linea: el coste de las existencias que
                // cambian de sitio. Se redondea HALF_UP, como el dominio: el
                // producto de dos decimales de cuatro tiene ocho, y un
                // truncamiento y un redondeo no dan lo mismo.
                'value' => (string) BigDecimal::of($cantidad)
                    ->multipliedBy(BigDecimal::of($coste))
                    ->toScale(PosAmount::SCALE, RoundingMode::HALF_UP),
                'source_lot' => $lote === null ? null : [
                    'id' => (int) $lote->id,
                    'received_at' => (string) $lote->received_at,
                    'available' => PosAmount::text($lote->available),
                    'unit_cost' => PosAmount::text($lote->unit_cost),
                ],
            ];
        }

        return $lineas;
    }

    /**
     * Las TIENDAS del ambito: el origen y el destino del traslado.
     *
     * @param  list<int>|null  $ambito
     * @return list<array{id: int, name: string}>
     */
    private function tiendas(?array $ambito): array
    {
        $consulta = $this->connection->table('stores')->where('status', true);

        if ($ambito !== null) {
            $consulta->whereIn('id', $ambito);
        }

        $filas = $consulta->orderBy('name')->get(['id', 'name']);

        $tiendas = [];

        foreach ($filas as $fila) {
            $tiendas[] = [
                'id' => (int) $fila->id,
                'name' => (string) $fila->name,
            ];
        }

        return $tiendas;
    }

    /**
     * Los PRODUCTOS con ficha en las tiendas del ambito.
     *
     * @param  list<int>|null  $ambito
     * @return list<array{id: int, code: string, name: string}>
     */
    private function productos(?array $ambito): array
    {
        $consulta = $this->connection->table('product_stores')
            ->join('products', 'products.id', '=', 'product_stores.product_id')
            ->where('product_stores.status', 'active');

        if ($ambito !== null) {
            $consulta->whereIn('product_stores.store_id', $ambito);
        }

        $filas = $consulta
            ->orderBy('products.name')
            ->limit(self::LIMITE_CATALOGO)
            ->get([
                'products.id as id',
                'products.code as code',
                'products.name as name',
            ]);

        $productos = [];

        foreach ($filas as $fila) {
            $productos[] = [
                'id' => (int) $fila->id,
                'code' => (string) $fila->code,
                'name' => (string) $fila->name,
            ];
        }

        return $productos;
    }

    /**
     * Las CAPAS VIVAS de las tiendas del ambito: el stock sale de un lote
     * CONCRETO, y por eso la pantalla los ofrece.
     *
     * @param  list<int>|null  $ambito
     * @return list<array{id: int, product_id: int, store_id: int, available: string, unit_cost: string, received_at: string}>
     */
    private function lotes(?array $ambito): array
    {
        $consulta = $this->connection->table('inventory_lots')
            ->where('available', '>', 0);

        if ($ambito !== null) {
            $consulta->whereIn('store_id', $ambito);
        }

        $filas = $consulta
            ->orderBy('product_id')
            ->orderBy('received_at')
            ->orderBy('id')
            ->limit(self::LIMITE_CATALOGO)
            ->get([
                'id',
                'product_id',
                'store_id',
                'available',
                'unit_cost',
                'received_at',
            ]);

        $lotes = [];

        foreach ($filas as $fila) {
            $lotes[] = [
                'id' => (int) $fila->id,
                'product_id' => (int) $fila->product_id,
                'store_id' => (int) $fila->store_id,
                'available' => PosAmount::text($fila->available),
                'unit_cost' => PosAmount::text($fila->unit_cost),
                'received_at' => (string) $fila->received_at,
            ];
        }

        return $lotes;
    }

    /**
     * El VALOR de la mercaderia de una transferencia: el coste de las
     * existencias que cambian de sitio (NO es un importe que se mueva).
     *
     * Y SE REDONDEA HALF_UP, como el dominio: el truncamiento de `bcmul` y el
     * redondeo del dominio no dan el mismo numero, y la pantalla no puede
     * ensenar un valor que el dominio no ha escrito.
     */
    private function valorDeLaTransferencia(int $transferId): string
    {
        $total = BigDecimal::zero()->toScale(PosAmount::SCALE, RoundingMode::HALF_UP);

        foreach ($this->connection->table('transfer_items')->where('transfer_id', $transferId)->get(['quantity', 'unit_cost']) as $linea) {
            $total = $total
                ->plus(
                    BigDecimal::of(PosAmount::text($linea->quantity))
                        ->multipliedBy(BigDecimal::of(PosAmount::text($linea->unit_cost)))
                )
                ->toScale(PosAmount::SCALE, RoundingMode::HALF_UP);
        }

        return (string) $total;
    }

    /**
     * Las LINEAS de la entrada, como las espera el dominio.
     *
     * @return list<array{product_id: int, source_lot_id: int, quantity: string}>
     */
    private function lineasDeLaEntrada(mixed $lineas): array
    {
        if (! is_array($lineas)) {
            return [];
        }

        $preparadas = [];

        foreach ($lineas as $linea) {
            if (! is_array($linea)) {
                continue;
            }

            $preparadas[] = [
                'product_id' => (int) ($linea['product_id'] ?? 0),
                'source_lot_id' => (int) ($linea['source_lot_id'] ?? 0),
                'quantity' => (string) ($linea['quantity'] ?? '0'),
            ];
        }

        return $preparadas;
    }

    /**
     * El TEXTO del AVISO de contabilidad: el del catalogo, si lo hay.
     */
    private function textoDelAviso(?string $notice): ?string
    {
        if ($notice === null) {
            return null;
        }

        if ($notice === TransferNotice::CUENTAS_FALTANTES) {
            return app(TranslationCatalog::class)->trans('transfers.contabilidad_cuentas_faltantes');
        }

        return null;
    }

    /**
     * El AVISO de un traslado que no se puede asentar: queda en el log, para
     * que el hueco no sea silencioso.
     */
    private function avisaElAsiento(Request $request, ?string $notice, int $storeId, int $transferId): void
    {
        if ($notice === null) {
            return;
        }

        Log::warning('transferencia sin asiento contable: a la tienda le faltan las cuentas del plan', [
            'store_id' => $storeId,
            'transfer_id' => $transferId,
            'user_id' => $request->user()?->id,
            'notice' => $notice,
        ]);
    }

    /**
     * Un TEXTO de la peticion, o `null` si no hay.
     */
    private function texto(mixed $valor): ?string
    {
        if ($valor === null) {
            return null;
        }

        $texto = trim((string) $valor);

        return $texto === '' ? null : $texto;
    }

    /**
     * VALIDA la FORMA de la entrada del alta.
     *
     * REGLA que fija este metodo: *la FORMA la comprueba la costura y el
     * CONTENIDO el dominio*. Las dos tiendas tienen que estar, y las lineas
     * tienen que traer producto, lote de salida y cantidad.
     *
     * @param  array<string, mixed>  $datos
     */
    private function valida(array $datos): ?string
    {
        $validador = Validator::make($datos, [
            'source_store_id' => ['required', 'integer', 'min:1'],
            'destination_store_id' => ['required', 'integer', 'min:1'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.product_id' => ['required', 'integer', 'min:1'],
            'lines.*.source_lot_id' => ['required', 'integer', 'min:1'],
            'lines.*.quantity' => ['required', 'string', 'decimal:0,4'],
        ]);

        if ($validador->fails()) {
            return (string) $validador->errors()->first();
        }

        return null;
    }
}
