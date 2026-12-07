<?php

namespace App\Domain\Quotation;

use App\Domain\Exceptions\DomainErrorCode;
use App\Domain\Exceptions\DomainException;
use App\Domain\Fiscal\NumberSeries;
use DateTimeImmutable;
use Illuminate\Database\Connection;

/**
 * La COTIZACION de la caja: el documento que se le OFRECE al cliente.
 *
 * REGLA que fija esta clase: *una cotizacion NO es una venta*. Una
 * cotizacion es una oferta: tiene su numero y su cliente, y NO toca la
 * venta, ni el documento fiscal, ni el stock, ni la caja, ni el asiento. Lo
 * unico que hace es guardar lo que se ofrecio, con el precio que se ofrecio.
 *
 * Y POR QUE ESTA CLASE ESTA EN EL DOMINIO, Y NO EN EL BORDE: las reglas de
 * una cotizacion son REGLAS DE NEGOCIO, y las reglas de negocio viven aqui:
 *
 *  - EL NUMERO ES DE SU PROPIA SERIE. El papel de esa serie es
 *    `quotation`, y NO `document`: una cotizacion que nadie acepta no puede
 *    quemar un correlativo FISCAL. Y el dominio COMPRUEBA el papel antes de
 *    reservar, porque el que quemaria el correlativo fiscal seria un
 *    documento que no es una venta.
 *  - LOS PRECIOS QUEDAN CONGELADOS. El precio unitario de cada linea es el
 *    del momento de cotizar, y se cobra TAL CUAL: una cotizacion es un
 *    COMPROMISO de precio, no una cortesia. (El pedido en espera congela por
 *    cortesia y AVISA si el precio cambio; aqui no hay aviso, porque aqui el
 *    precio es el comprometido.)
 *  - EL PRECIO COMPROMETIDO NO ES EL DE CATALOGO: el total con impuesto lo
 *    calcula el MOTOR, sobre las lineas cotizadas. Una cotizacion NO guarda
 *    totales: un total guardado aparte del motor es una segunda verdad.
 *  - LA CADUCIDAD ES UNA FECHA, NO UN ESTADO: la cotizacion declara su fecha
 *    de validez, y una caducada SE PUEDE CONVERTIR IGUAL (el precio
 *    comprometido sigue siendo el comprometido). Lo que dice la pantalla es
 *    que caducó.
 *  - LA TIENDA ES PARTE DE LA IDENTIDAD: una cotizacion es de una tienda, y
 *    el cajero de otra no la ve ni la puede cobrar.
 *
 * Y LO QUE NO HACE, Y POR QUE:
 *
 *  - NO COBRA: la venta la escribe `CheckoutService`, que es el unico que
 *    escribe ventas, asientos, stock y caja. Aqui solo se guardan las lineas
 *    con su precio, y la conversion toma esas lineas.
 *  - NO RESERVA STOCK: el stock lo consume la VENTA, con su FIFO y su traza
 *    de lotes. Cotizar no aparta mercaderia.
 *  - NO ESCRIBE ASENTOS NI MUEVE LA CAJA: una oferta no es un hecho
 *    contable.
 *
 * @frases copy
 */
final readonly class QuotationService
{
    /**
     * Los digitos de la REFERENCIA: el numero de la cotizacion, con ceros
     * delante ("COT-000001").
     */
    private const DIGITOS_DE_LA_REFERENCIA = 6;

    public function __construct(
        private Connection $connection,
        private NumberSeries $numberSeries,
    ) {}

    /**
     * EMITE la cotizacion: la oferta, con su numero y su fecha de validez.
     *
     * REGLA que fija este metodo: *emitir una cotizacion NO es vender*. Lo
     * que se escribe son las dos tablas de la cotizacion y su traza de
     * numero: no hay venta, ni documento fiscal, ni asiento, ni cambio de
     * stock.
     *
     * @return array<string, mixed> El resumen de la cotizacion emitida.
     *
     * @throws DomainException Cuando la cotizacion no tiene lineas, ni
     *                         cliente, o el cliente o un producto no son de
     *                         esta tienda, o la serie no es de cotizaciones.
     */
    public function issue(QuotationInput $input): array
    {
        if ($input->lines === []) {
            throw new DomainException(DomainErrorCode::QUOTATION_SIN_LINEAS, []);
        }

        if ($input->customerId === null) {
            throw new DomainException(DomainErrorCode::QUOTATION_SIN_CLIENTE, []);
        }

        // LA SERIE: la de las COTIZACIONES, y solo ella. El papel se
        // comprueba ANTES de reservar, porque reservar en la serie del
        // documento quemaria un correlativo fiscal con una oferta que no es
        // una venta.
        $prefijo = $this->prefijoDeLaSerieDeCotizaciones($input->seriesId);

        $this->exigeElClienteDeLaTienda($input->storeId, $input->customerId);

        foreach ($input->lines as $linea) {
            $this->exigeElProductoDeLaTienda($input->storeId, $linea->productId);
        }

        $this->exigeLaValidez($input->validUntil, $input->businessDate);

        return $this->connection->transaction(function () use ($input, $prefijo): array {
            // 1. EL NUMERO: de SU serie, con el motor atomico
            //    (`NumberSeries`), que deja la traza de la reserva en la MISMA
            //    sentencia que avanza el contador.
            $numero = $this->numberSeries->reserve($input->seriesId, $input->actorId);

            $referencia = $prefijo.str_pad((string) $numero, self::DIGITOS_DE_LA_REFERENCIA, '0', STR_PAD_LEFT);

            // 2. LA CABECERA.
            $quotationId = (int) $this->connection->table('quotations')->insertGetId([
                'store_id' => $input->storeId,
                'customer_id' => $input->customerId,
                'series_id' => $input->seriesId,
                'number' => $numero,
                'reference_no' => $referencia,
                'status' => 'issued',
                'business_date' => $input->businessDate->format('Y-m-d'),
                'issued_at' => $input->issuedAt,
                'valid_until' => $input->validUntil,
                'notes' => $input->notes,
                'created_by' => $input->actorId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            // 3. LA TRAZA del numero, enlazada a la cotizacion. Sin este
            //    enlace, "este numero" y "esta cotizacion" serian dos hechos
            //    que nadie puede juntar.
            $this->numberSeries->link($input->seriesId, $numero, 'quotation', $quotationId);

            // 4. LAS LINEAS, con el PRECIO CONGELADO de este momento.
            foreach ($input->lines as $linea) {
                $this->connection->table('quotation_items')->insert([
                    'quotation_id' => $quotationId,
                    'product_id' => $linea->productId,
                    'quantity' => $linea->quantity,
                    'unit_price' => $linea->unitPrice,
                    'discount' => $linea->discount,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            return $this->resumen(
                $this->quotation($quotationId, $input->storeId),
                $input->businessDate,
            );
        });
    }

    /**
     * LEE la cotizacion, con sus lineas y con su precio comprometido.
     *
     * REGLA que fija este metodo: *la cotizacion se lee con SU PRECIO*. Las
     * lineas que devuelve son las que se cobraran: su precio unitario es el
     * cotizado, no el de catalogo.
     *
     * @return array<string, mixed>
     *
     * @throws DomainException Cuando la cotizacion no existe (o es de otra
     *                         tienda).
     */
    public function read(int $quotationId, int $storeId, DateTimeImmutable $businessDate): array
    {
        $quotation = $this->quotation($quotationId, $storeId);

        if ($quotation === null) {
            throw new DomainException(DomainErrorCode::QUOTATION_INEXISTENTE, ['quotation' => $quotationId]);
        }

        return array_merge(
            $this->resumen($quotation, $businessDate),
            ['lines' => $this->lineas($quotationId)],
        );
    }

    /**
     * Las cotizaciones VIVAS de la tienda: las que todavia no son ventas.
     *
     * REGLA que fija este metodo: *una cotizacion ya aceptada no sale*. Es
     * una venta, y las ventas se ven en su propia pantalla.
     *
     * @return list<array<string, mixed>>
     */
    public function live(int $storeId, DateTimeImmutable $businessDate): array
    {
        // La cuenta de lineas va en la MISMA consulta (una subconsulta): la
        // caja no puede pagar N+1 consultas para enseñar una lista.
        $cuenta = $this->connection->table('quotation_items')
            ->selectRaw('COUNT(*)')
            ->whereColumn('quotation_items.quotation_id', 'quotations.id');

        $filas = $this->connection->table('quotations')
            ->leftJoin('customers', 'customers.id', '=', 'quotations.customer_id')
            ->where('quotations.store_id', $storeId)
            ->where('quotations.status', 'issued')
            ->orderByDesc('quotations.id')
            ->select([
                'quotations.id as id',
                'quotations.reference_no as reference_no',
                'quotations.number as number',
                'quotations.status as status',
                'quotations.customer_id as customer_id',
                'customers.name as customer_name',
                'quotations.series_id as series_id',
                'quotations.business_date as business_date',
                'quotations.valid_until as valid_until',
                'quotations.issued_at as issued_at',
                'quotations.notes as notes',
                'quotations.created_at as created_at',
            ])
            ->selectSub($cuenta, 'items')
            ->get();

        $cotizaciones = [];

        foreach ($filas as $fila) {
            $cotizaciones[] = $this->resumenDeFila($fila, $businessDate);
        }

        return $cotizaciones;
    }

    /**
     * LEE la cotizacion para COBRARLA: la que todavia se puede convertir.
     *
     * REGLA que fija este metodo: *una oferta cerrada no se cobra*. Y una
     * caducidad NO cierra la oferta: la caducidad es una fecha, y el precio
     * comprometido sigue siendo el comprometido (F3-31). Lo que cierra la
     * oferta es la CANCELACION, y lo que ya la cobro es la CONVERSION.
     *
     * @return array<string, mixed>
     *
     * @throws DomainException Cuando la cotizacion no existe, ya se vendio o
     *                         esta cancelada.
     */
    public function convertible(int $quotationId, int $storeId, DateTimeImmutable $businessDate): array
    {
        $quotation = $this->quotation($quotationId, $storeId);

        if ($quotation === null) {
            throw new DomainException(DomainErrorCode::QUOTATION_INEXISTENTE, ['quotation' => $quotationId]);
        }

        $estado = QuotationStatus::tryFrom((string) $quotation->status);

        if ($estado === QuotationStatus::Cancelled) {
            throw new DomainException(DomainErrorCode::QUOTATION_CANCELADA, ['quotation' => $quotationId]);
        }

        if ($estado === null || ! $estado->esConvertible()) {
            throw new DomainException(DomainErrorCode::QUOTATION_YA_ACEPTADA, ['quotation' => $quotationId]);
        }

        return array_merge(
            $this->resumen($quotation, $businessDate),
            ['lines' => $this->lineas($quotationId)],
        );
    }

    /**
     * CANCELA la cotizacion: la oferta se CIERRA.
     *
     * REGLA que fija este metodo: *una cotizacion cancelada se MARCA, no se
     * borra*. Y su numero NO vuelve: el numero emitido no vuelve (ADR-0001), y
     * el de una cotizacion es el numero que el cliente vio.
     *
     * Y EL MOTIVO ES OBLIGATORIO: una oferta cerrada sin motivo es una oferta
     * que nadie sabe por que se cerro.
     *
     * Y LA ESCRITURA ES CONDICIONAL: la UPDATE solo afecta a una cotizacion
     * que sigue `issued`. Dos personas que cancelan la misma cotizacion a la
     * vez NO pueden escribir dos cancelaciones: la segunda espera al bloqueo
     * de la primera, ve que ya esta cancelada y falla.
     *
     * @throws DomainException Cuando la cotizacion no existe, no tiene
     *                         motivo o ya no se puede cancelar.
     */
    public function cancel(int $quotationId, int $storeId, string $reason): void
    {
        $motivo = trim($reason);

        if ($motivo === '') {
            throw new DomainException(DomainErrorCode::QUOTATION_CANCELACION_SIN_MOTIVO, ['quotation' => $quotationId]);
        }

        $quotation = $this->quotation($quotationId, $storeId);

        if ($quotation === null) {
            throw new DomainException(DomainErrorCode::QUOTATION_INEXISTENTE, ['quotation' => $quotationId]);
        }

        $afectadas = $this->connection->table('quotations')
            ->where('id', $quotationId)
            ->where('store_id', $storeId)
            ->where('status', QuotationStatus::Issued->value)
            ->update([
                'status' => QuotationStatus::Cancelled->value,
                'cancelled_at' => now(),
                'cancel_reason' => mb_substr($motivo, 0, 2000),
                'updated_at' => now(),
            ]);

        if ($afectadas === 0) {
            throw new DomainException(DomainErrorCode::QUOTATION_NO_CANCELABLE, [
                'quotation' => $quotationId,
                'status' => (string) $quotation->status,
            ]);
        }
    }

    /**
     * ACEPTA la cotizacion: la venta la ha CONSUMIDO.
     *
     * REGLA que fija este metodo: *una cotizacion se cierra cuando se
     * cobra*. La venta es lo que consume la cotizacion, y la cotizacion
     * guarda con que venta se cobro: sin ese enlace, "esta cotizacion" y
     * "esta venta" serian dos hechos que nadie puede juntar.
     *
     * Y LA ESCRITURA ES CONDICIONAL: la UPDATE solo affects a una
     * cotizacion que sigue `issued`. Dos cajas que conviertan la misma
     * cotizacion a la vez NO pueden escribir dos ventas: la segunda espera al
     * bloqueo de la primera, ve que ya esta aceptada y falla.
     *
     * @throws DomainException Cuando la cotizacion no existe, es de otra
     *                         tienda o ya se acepto.
     */
    public function complete(int $quotationId, int $storeId, int $saleId): void
    {
        $quotation = $this->quotation($quotationId, $storeId);

        if ($quotation === null) {
            throw new DomainException(DomainErrorCode::QUOTATION_INEXISTENTE, ['quotation' => $quotationId]);
        }

        $afectadas = $this->connection->table('quotations')
            ->where('id', $quotationId)
            ->where('store_id', $storeId)
            ->where('status', 'issued')
            ->update([
                'status' => 'accepted',
                'sale_id' => $saleId,
                'updated_at' => now(),
            ]);

        if ($afectadas === 0) {
            throw new DomainException(DomainErrorCode::QUOTATION_YA_ACEPTADA, ['quotation' => $quotationId]);
        }
    }

    /**
     * LA COTIZACION, con su tienda: la que se busca es la de la tienda
     * ACTIVA.
     *
     * Y POR QUE LA TIENDA ENTRA EN LA BUSQUEDA: una cotizacion es de una
     * tienda, y el cajero de otra no la ve. Para el que pregunta, una
     * cotizacion de otra tienda NO EXISTE.
     */
    private function quotation(int $quotationId, int $storeId): ?object
    {
        return $this->connection->table('quotations')
            ->leftJoin('customers', 'customers.id', '=', 'quotations.customer_id')
            ->where('quotations.id', $quotationId)
            ->where('quotations.store_id', $storeId)
            ->first([
                'quotations.id as id',
                'quotations.reference_no as reference_no',
                'quotations.number as number',
                'quotations.status as status',
                'quotations.customer_id as customer_id',
                'customers.name as customer_name',
                'customers.tax_id as customer_tax_id',
                'quotations.series_id as series_id',
                'quotations.business_date as business_date',
                'quotations.issued_at as issued_at',
                'quotations.valid_until as valid_until',
                'quotations.notes as notes',
                'quotations.sale_id as sale_id',
                'quotations.cancelled_at as cancelled_at',
                'quotations.cancel_reason as cancel_reason',
                'quotations.created_at as created_at',
            ]);
    }

    /**
     * LAS LINEAS de la cotizacion, con el producto que las nombra.
     *
     * @return list<array<string, mixed>>
     */
    private function lineas(int $quotationId): array
    {
        $filas = $this->connection->table('quotation_items')
            ->join('products', 'products.id', '=', 'quotation_items.product_id')
            ->where('quotation_items.quotation_id', $quotationId)
            ->orderBy('quotation_items.id')
            ->get([
                'quotation_items.id as id',
                'quotation_items.product_id as product_id',
                'products.code as code',
                'products.name as name',
                'products.type as type',
                'quotation_items.quantity as quantity',
                'quotation_items.unit_price as unit_price',
                'quotation_items.discount as discount',
            ]);

        $lineas = [];

        foreach ($filas as $fila) {
            $lineas[] = [
                'product_id' => (int) $fila->product_id,
                'code' => (string) $fila->code,
                'name' => (string) $fila->name,
                'type' => (string) $fila->type,
                'quantity' => (string) $fila->quantity,
                // El PRECIO COTIZADO: el comprometido, no el de catalogo.
                'unit_price' => (string) $fila->unit_price,
                'discount' => (string) $fila->discount,
            ];
        }

        return $lineas;
    }

    /**
     * El PREFIJO de la serie de las cotizaciones.
     *
     * Y POR QUE SE COMPRUEBA EL PAPEL AQUI, Y NO EN EL BORDE: el numero de
     * una cotizacion NO puede salir de la serie del documento. Si saliera,
     * una oferta que nadie acepta habria quemado un correlativo FISCAL, y un
     * numero fiscal quemado no vuelve (ADR-0001). El dominio no confía en el
     * llamante: comprueba el papel de la serie antes de reservar.
     *
     * @throws DomainException Cuando la serie no existe o no es de
     *                         cotizaciones.
     */
    private function prefijoDeLaSerieDeCotizaciones(int $seriesId): string
    {
        $serie = $this->connection->table('fiscal_series')
            ->where('id', $seriesId)
            ->first();

        if ($serie === null || (string) $serie->series_role !== 'quotation') {
            throw new DomainException(DomainErrorCode::QUOTATION_SIN_SERIE, ['series' => $seriesId]);
        }

        $prefijo = $serie->prefix === null ? '' : trim((string) $serie->prefix);

        return $prefijo;
    }

    /**
     * El CLIENTE de la cotizacion tiene que ser cliente de ESTA TIENDA.
     *
     * Y POR QUE: el credito del cliente es por tienda, y una venta con un
     * cliente que no tiene ficha en la tienda no se puede cobrar. Una
     * cotizacion que no se puede cobrar no sirve de nada.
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
            throw new DomainException(DomainErrorCode::QUOTATION_CLIENTE_INEXISTENTE, ['customer' => $customerId]);
        }
    }

    /**
     * El PRODUCTO de la linea tiene que ser producto de ESTA TIENDA.
     *
     * Y POR QUE: el precio cotizado es el de la TIENDA, y un producto que no
     * se vende aqui no tiene precio aqui.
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
            throw new DomainException(DomainErrorCode::QUOTATION_PRODUCTO_INEXISTENTE, ['product' => $productId]);
        }
    }

    /**
     * LA FECHA DE VALIDEZ: una fecha, y no antes del dia de negocio.
     *
     * Y POR QUE NO PUEDE SER ANTERIOR AL DIA DE NEGOCIO: una oferta que ya
     * vencio el dia que se emite es una oferta que no se puede leer. Y la
     * fecha se DECLARA, no se deduce: quien la declara es quien la responde.
     *
     * @throws DomainException Cuando la fecha no es una fecha, o ya paso.
     */
    private function exigeLaValidez(string $validUntil, DateTimeImmutable $businessDate): void
    {
        $validez = DateTimeImmutable::createFromFormat('!Y-m-d', $validUntil);

        if ($validez === false || $validez->format('Y-m-d') !== $validUntil) {
            throw new DomainException(DomainErrorCode::QUOTATION_VALIDEZ_INVALIDA, ['valid_until' => $validUntil]);
        }

        if ($validUntil < $businessDate->format('Y-m-d')) {
            throw new DomainException(DomainErrorCode::QUOTATION_VALIDEZ_INVALIDA, ['valid_until' => $validUntil]);
        }
    }

    /**
     * El RESUMEN de la cotizacion: lo que la pantalla necesita.
     *
     * @return array<string, mixed>
     */
    private function resumen(object $quotation, DateTimeImmutable $businessDate): array
    {
        return $this->resumenDeFila($quotation, $businessDate);
    }

    /**
     * El RESUMEN de una fila de cotizacion, con su caducidad.
     *
     * Y LA CADUCIDAD ES DERIVADA, NO UN ESTADO: la cotizacion caduca cuando
     * su fecha de validez ya paso, y mientras tanto se puede convertir igual.
     *
     * @return array<string, mixed>
     */
    private function resumenDeFila(object $fila, DateTimeImmutable $businessDate): array
    {
        $validUntil = (string) $fila->valid_until;

        return [
            'id' => (int) $fila->id,
            'reference_no' => (string) $fila->reference_no,
            'number' => (int) $fila->number,
            'status' => (string) $fila->status,
            'customer_id' => $fila->customer_id === null ? null : (int) $fila->customer_id,
            'customer_name' => isset($fila->customer_name) && $fila->customer_name !== null
                ? (string) $fila->customer_name
                : null,
            'customer_tax_id' => isset($fila->customer_tax_id) && $fila->customer_tax_id !== null
                ? (string) $fila->customer_tax_id
                : null,            'series_id' => (int) $fila->series_id,
            'business_date' => (string) $fila->business_date,
            'issued_at' => (string) $fila->issued_at,
            'valid_until' => $validUntil,
            'notes' => isset($fila->notes) && $fila->notes !== null ? (string) $fila->notes : null,
            // La VENTA que salio de ella: sin ese enlace, "esta cotizacion" y
            // "esta venta" serian dos hechos que nadie puede juntar.
            'sale_id' => isset($fila->sale_id) && $fila->sale_id !== null ? (int) $fila->sale_id : null,
            // La CANCELACION: cuando se cerro y por que.
            'cancelled_at' => isset($fila->cancelled_at) && $fila->cancelled_at !== null
                ? (string) $fila->cancelled_at
                : null,
            'cancel_reason' => isset($fila->cancel_reason) && $fila->cancel_reason !== null
                ? (string) $fila->cancel_reason
                : null,
            'created_at' => (string) $fila->created_at,
            'items' => isset($fila->items) ? (int) $fila->items : $this->cuentaDeLineas((int) $fila->id),
            // LA CADUCIDAD: la fecha de validez ya paso.
            'expired' => $validUntil < $businessDate->format('Y-m-d'),
        ];
    }

    /**
     * Cuantas lineas tiene la cotizacion.
     */
    private function cuentaDeLineas(int $quotationId): int
    {
        return (int) $this->connection->table('quotation_items')
            ->where('quotation_id', $quotationId)
            ->count();
    }
}
