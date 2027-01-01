<?php

namespace App\Domain\Checkout;

use App\Domain\Accounting\LedgerWriter;
use App\Domain\Credit\CustomerBalanceService;
use App\Domain\Exceptions\DomainErrorCode;
use App\Domain\Exceptions\DomainException;
use App\Domain\Fiscal\ControlNumberGenerator;
use App\Domain\Fiscal\FinalConsumerRule;
use App\Domain\Fiscal\FiscalDocumentOutbox;
use App\Domain\Fiscal\NumberSeries;
use App\Domain\Fiscal\TaxRateResolver;
use App\Domain\GiftCard\GiftCardPaymentInput;
use App\Domain\GiftCard\GiftCardService;
use App\Domain\Inventory\LotConsumer;
use App\Domain\Sales\SalePaymentStatus;
use App\Domain\Tax\TaxCalculator;
use App\Domain\Tax\TaxDocumentInput;
use App\Domain\Tax\TaxDocumentResult;
use App\Domain\Tax\TaxLineInput;
use App\Models\FiscalProfile;
use App\Models\PaymentMethod;
use App\Support\Store\StoreThresholds;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Connection;
use RuntimeException;

/**
 * El checkout: T1 del dominio.
 *
 * Una venta es UNA unidad atomica. TODO el cuerpo del metodo vive dentro de
 * UNA transaccion: la reserva del numero de documento, la del numero de
 * control, el consumo FIFO del stock, la cabecera, las lineas, los totales,
 * el asiento contable y los pagos. Si algo falla a mitad, no queda nada
 * escrito y NINGUN numero se quema (design §B.1, `esquema-dominio`
 * §"Atomicidad de toda escritura").
 *
 * La reserva del numero de CONTROL va DENTRO de la misma transaccion que la
 * del numero de documento. Si el rango de control esta agotado, la excepcion
 * revierte T1 entera y el numero del documento TAMBIEN vuelve: el documento
 * y su control son un solo hecho, no dos.
 *
 * Y EL CONTROL ES UNO POR VENTA: la reserva del control se ENLAZA a la
 * venta, y el documento fiscal (T2) la REUTILIZA. El comprobante impreso y
 * el comprobante fiscal llevan el MISMO numero de control, y la serie de
 * control avanza UNA vez por venta: dos reservas serian dos numeros para una
 * venta, y el rango autorizado se gastaria el doble de rapido.
 *
 * Y EL CONTROL SOLO SE RESERVA SI EL CANAL ES DE ROL DUAL: el numero de
 * control lo reserva el emisor cuando el emisor es tambien la imprenta, y
 * lo asigna la AUTORIDAD cuando hay una detras (un `pac` o un `portal`). La
 * pregunta la hace el dominio (`ProviderKind::issuerReservesControl()`) y el
 * canal llega RESUELTO en la entrada: el checkout no resuelve el proveedor
 * por su cuenta.
 *
 * Y LA LINEA DE VENTA GUARDA EL PROVEEDOR DEL PRODUCTO: una INSTANTANEA (el
 * proveedor del producto EN EL MOMENTO de la venta). El proveedor de un
 * producto puede cambiar MAÑANA, y una venta que se reescribiera al leer el
 * producto daria una respuesta distinta cada dia.
 *
 * Y EL MENSAJE DEL OUTBOX (F3-09): la emision fiscal (T2) ocurre FUERA de
 * esta transaccion, asi que esta venta deja escrito, DENTRO de ella, el
 * BORRADOR de su comprobante fiscal (el mensaje del outbox). Si el proceso
 * muere entre el commit de la venta y la emision, el mensaje sigue ahi y
 * alguien lo reproduce: una venta cobrada no puede quedarse sin comprobante y
 * sin trabajo pendiente. El mensaje lleva el identificador de la RESERVA que
 * esta misma venta hizo, y el reproductor la REUTILIZA: el reintento no quema
 * numeros. Y con el interruptor de emision APAGADO no hay mensaje: una
 * emision que no ocurre no deja trabajo pendiente.
 *
 * El motor de impuestos se construye DENTRO, con el contexto que sale del
 * perfil de la serie del documento: su contexto depende de la tienda, asi
 * que no puede ser una dependencia fija del servicio.
 *
 * Las cuentas contables son DATO de la entrada (`CheckoutInput::$accounts`):
 * el dominio no inventa un plan de cuentas.
 *
 * EL REPARTO DE LOS PAGOS lo calcula ESTE servicio, una sola vez, y antes del
 * asiento: el `applied` de un pago es el minimo entre lo recibido y lo que
 * queda del total, y el `change` es lo que sobra. El resultado lo CONSUME el
 * controlador, que ya no recalcula nada: una segunda aritmetica de la misma
 * verdad es una segunda verdad.
 *
 * Y EL ASIENTO REPARTE ENTRE EFECTIVO Y CLIENTES: sin cliente, el total
 * entero debita la caja; con cliente, debita la caja lo COBRADO (lo aplicado
 * por los pagos que no son de credito) y debita la cuenta por cobrar lo que
 * QUEDA. Un pago de tipo `credit` no es dinero de la caja.
 *
 * Y LA TARJETA DE REGALO es el TERCER caso, y no es un cobro en efectivo: el
 * saldo de una tarjeta es un PASIVO de la tienda (el dinero esta en la gaveta
 * desde que la tarjeta se vendio), asi que pagar con ella NO mueve el
 * efectivo: el DEBE del asiento es del pasivo de las tarjetas, y el pasivo se
 * convierte en ingreso de la venta. Y lo que la tarjeta cubre se escribe en
 * el LIBRO de la tarjeta, DENTRO de la MISMA transaccion de la venta: una
 * tarjeta cobrada dos veces es un pasivo que se extingue dos veces.
 *
 * LAS REGLAS DEL COBRO, Y DONDE VIVEN:
 *
 *  - EL ESTADO DE PAGO lo decide `SalePaymentStatus`: `paid` si lo COBRADO
 *    (lo aplicado por los pagos que no son de credito) cubre el total, y
 *    `confirmed` si queda algo por cobrar. El estado se calcula sobre el
 *    REPARTO, no sobre los importes brutos: el sobrepago es el caso normal y
 *    una venta cobrada esta pagada;
 *  - SIN CLIENTE, la venta se cobra COMPLETA: lo que no cubre lo recibido no
 *    es deuda, porque no hay a quien imputarsela, y una venta a medias no es
 *    una venta. CON CLIENTE, esa parte es DEUDA, y el reparto del asiento la
 *    deja en la cuenta por cobrar;
 *  - EL LIMITE DE CREDITO BLOQUEA la venta que dejaria al cliente por encima
 *    de su limite. La regla la cumple `CustomerBalanceService`, que es quien
 *    sabe cuanto debe el cliente;
 *  - EL CONSUMIDOR FINAL: una venta SIN CLIENTE que supera el UMBRAL DE LA
 *    TIENDA no se cobra sin el documento de quien compra. El tipo del
 *    documento lo DECLARA quien cobra: el sistema no lo deduce del formato.
 *    La regla la cumple `FinalConsumerRule`, y se comprueba con el TOTAL ya
 *    calculado.
 */
final readonly class CheckoutService
{
    public function __construct(
        private Connection $connection,
        private NumberSeries $numberSeries,
        private ControlNumberGenerator $controlNumberGenerator,
        private TaxRateResolver $taxRateResolver,
        private LotConsumer $lotConsumer,
        private LedgerWriter $ledgerWriter,
        private SalePaymentStatus $paymentStatus,
        private CustomerBalanceService $balances,
        private FiscalDocumentOutbox $outbox,
        private GiftCardService $giftCards,
    ) {}

    /**
     * Cobra la venta y devuelve lo que la caja necesita para imprimir.
     *
     * @throws RuntimeException Cuando falta una configuracion (serie,
     *                          perfil, moneda, categoria o tasa vigente) o
     *                          cuando la operacion no puede completarse.
     */
    public function checkout(CheckoutInput $input): CheckoutResult
    {
        return $this->connection->transaction(function () use ($input): CheckoutResult {
            // 1. EL PERFIL FISCAL Y EL CONTEXTO. El perfil sale de la serie
            //    del documento, y el contexto del motor sale del perfil.
            $series = $this->connection->table('fiscal_series')
                ->where('id', $input->documentSeriesId)
                ->first();

            if ($series === null) {
                throw new DomainException(DomainErrorCode::CHECKOUT_SERIE_INEXISTENTE, ['series' => (int) $input->documentSeriesId]);
            }

            $profile = $this->profile((int) $series->fiscal_profile_id);
            $currency = $profile->defaultCurrency;

            if ($currency === null) {
                throw new DomainException(DomainErrorCode::CHECKOUT_PERFIL_SIN_MONEDA, ['profile' => (int) $profile->id]);
            }

            $context = $profile->taxContext($currency);

            // 2. EL NUMERO DEL DOCUMENTO. La reserva es atomica y su traza
            //    queda en `fiscal_document_reservations`.
            $documentNumber = $this->numberSeries->reserve($input->documentSeriesId, $input->actorId);
            // El prefijo lo DECLARA la serie, no este codigo.
            $invoiceNo = $this->documentNumber($series->prefix, $documentNumber);

            // 3. LA CATEGORIA FISCAL Y LA TASA VIGENTE de cada linea. Una
            //    linea sin tratamiento fiscal NO se cobra en silencio: es un
            //    hueco de configuracion y falla.
            $taxLines = [];

            foreach ($input->lines as $line) {
                $categoryId = $this->taxCategory($line, $input->storeId);
                $rate = $this->taxRateResolver->resolve($categoryId, $input->issuedAt);

                if ($rate === null) {
                    throw new DomainException(DomainErrorCode::CHECKOUT_CATEGORIA_SIN_TASA, ['category' => (int) $categoryId, 'date' => $input->issuedAt->format('Y-m-d')]);
                }

                $taxLines[] = new TaxLineInput(
                    taxCategoryId: $categoryId,
                    taxRateId: $rate['id'],
                    // El porcentaje CONGELADO: un cambio posterior de la tasa
                    // vigente no altera este documento.
                    taxRateSnapshot: $rate['percentage'],
                    evidenceStatus: $rate['evidence_status'],
                    // El metodo del impuesto lo decide el perfil, no la linea.
                    method: $context->taxMethod(),
                    // El precio COBRADO, no el de catalogo.
                    unitPrice: $line->unitPrice,
                    quantity: $line->quantity,
                    discount: $line->discount,
                );
            }

            // 4. EL CALCULO. El motor es PURO: aqui no se escribe nada.
            $calculator = new TaxCalculator($context);
            $result = $calculator->calculate(new TaxDocumentInput(
                $taxLines,
                $input->documentDiscount,
                $input->issuedAt,
            ));

            // 5. EL REPARTO DE LOS PAGOS: lo aplicado a la venta y el
            //    cambio de cada pago.
            //
            //    Lo calcula el DOMINIO, UNA VEZ, y ANTES del asiento: el
            //    asiento necesita saber cuanto entro al cajon de verdad
            //    (lo aplicado de los pagos que no son de credito) para
            //    repartir el total entre la caja y las cuentas por cobrar.
            //
            //    La SEMANTICA es la de siempre: el aplicado de un pago es
            //    el minimo entre lo recibido y lo que queda del total, en
            //    el orden de los pagos, y el cambio es lo que sobra. Solo
            //    cambia quien la calcula y quien la consume.
            $reparto = $this->reparto($input->payments, $result->grandTotal);

            // 5 bis. LAS REGLAS DEL COBRO. Se comprueban ANTES de escribir
            //        nada, y con el REPARTO en la mano: lo que se compara es
            //        lo que el pago APLICO, no lo que se recibio.
            $total = BigDecimal::of($result->grandTotal)->toScale(4, RoundingMode::HALF_UP);
            $cobrado = $this->cobrado($reparto);

            // EL ESTADO DE PAGO: lo decide `SalePaymentStatus`, con la misma
            // regla que usa el reintento de la emision. Se calcula sobre el
            // REPARTO: `paid` si lo cobrado (lo aplicado por los pagos que no
            // son de credito) cubre el total, y `confirmed` si queda algo por
            // cobrar. El sobrepago no deja la venta sin cobrar.
            $status = $this->paymentStatus->status($reparto, $result->grandTotal);

            // SIN CLIENTE, LA VENTA SE COBRA COMPLETA: lo que no cubre lo
            // recibido no es deuda, porque no hay a quien imputarsela, y una
            // venta a medias no es una venta. CON CLIENTE, esa parte ES
            // deuda, y el reparto del asiento la deja en la cuenta por cobrar.
            if ($input->customerId === null) {
                $faltan = $total->minus($cobrado);

                if ($faltan->isPositive()) {
                    throw new DomainException(DomainErrorCode::CHECKOUT_PAGO_INSUFICIENTE, ['amount' => (string) $faltan->toScale(4, RoundingMode::HALF_UP)]);
                }
            } else {
                // EL LIMITE DE CREDITO BLOQUEA la venta que dejaria al cliente
                // por encima de su limite. Solo bloquea lo que AUMENTA la
                // deuda: una venta cobrada entera, y el pago en efectivo de
                // un cliente que ya debe de mas, nunca se bloquean.
                $this->balances->assertCreditLimit(
                    customerId: $input->customerId,
                    storeId: $input->storeId,
                    deuda: (string) $total->minus($cobrado)->toScale(4, RoundingMode::HALF_UP),
                );
            }

            // 5 ter. EL CONSUMIDOR FINAL. Una venta SIN CLIENTE que supera el
            //        umbral de la tienda NO se cobra sin el documento de
            //        quien compra: el comprobante fiscal necesita un
            //        identificativo del receptor, y sin cliente el receptor es
            //        el consumidor final.
            //
            //        La regla vive en el DOMINIO y se comprueba aqui, con el
            //        TOTAL ya calculado: el total es un dato del motor, y una
            //        segunda aritmetica seria una segunda verdad.
            $documentoConsumidor = (new FinalConsumerRule(
                $this->connection,
                new StoreThresholds($this->connection),
            ))->documento(
                $input->storeId,
                (string) $total,
                $input->customerId,
                $input->finalConsumerDocument,
            );

            // 6. LA CABECERA. `fiscal_document_id` queda en `null`: lo cierra
            //    T2, la emision fiscal.
            $saleId = (int) $this->connection->table('sales')->insertGetId([
                'store_id' => $input->storeId,
                'customer_id' => $input->customerId,
                'invoice_no' => $invoiceNo,
                'sale_date' => $input->businessDate->format('Y-m-d'),
                'status' => $status,
                // El DOCUMENTO DEL CONSUMIDOR FINAL viaja con la cabecera: la
                // emision fiscal (T2) lo necesita para escribir el receptor,
                // y el reintento de la emision lo tiene que seguir
                // encontrando.
                'final_consumer_document' => $documentoConsumidor?->document,
                'final_consumer_document_kind' => $documentoConsumidor?->kind,
                'created_by' => $input->actorId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            // 6 bis. EL NUMERO DE CONTROL, con la VENTA a la que pertenece.
            //
            // REGLA que fija este paso: *una venta tiene UN numero de
            // control*. La reserva se hace AQUI, con la cabecera ya escrita,
            // para poder ENLAZARLA a la venta: esa misma reserva es la que
            // reutiliza el documento fiscal (T2), y asi el comprobante
            // impreso y el documento fiscal llevan el MISMO numero. Antes,
            // el control se reservaba sin enlace y el documento reservaba
            // OTRO: la serie avanzaba dos veces por venta.
            //
            // La reserva sigue DENTRO de la misma transaccion que la del
            // documento: si su rango esta agotado, la excepcion revierte T1
            // entera y los dos numeros vuelven.
            //
            // Y SOLO se reserva si el PERFIL lo exige: un control que nadie
            // pidio no se asigna, ni al comprobante ni al documento, y el
            // rango autorizado no se gasta en numeros que nadie lleva.
            //
            // Y EL CANAL DECIDE QUIEN ASIGNA EL CONTROL: el numero de control
            // lo reserva el emisor SOLO cuando el emisor es tambien la
            // imprenta (el rol dual). Con una autoridad detras (un `pac` o
            // un `portal`), el control lo asigna ELLA, y el emisor no quema
            // ningun numero del rango autorizado: el numero llega con el
            // acuse. La pregunta la hace el DOMINIO
            // (`ProviderKind::issuerReservesControl()`), y el canal llega
            // resuelto en la entrada: el checkout no resuelve el proveedor
            // por su cuenta.
            $controlNumber = null;

            if ($input->controlSeriesId !== null
                && $profile->requires_control_number
                && $input->providerKind->issuerReservesControl()) {
                $controlNumber = $this->controlNumberGenerator
                    ->assignForSale($input->controlSeriesId, $saleId, $input->issuedAt)
                    ->controlNumber;
            }

            // 6 ter. EL ENLACE de la reserva del DOCUMENTO con la venta,
            //        DENTRO de la misma transaccion: si el enlace falla,
            //        revierte T1 entera.
            //
            //    Es lo que permite que el reintento de la emision (T2)
            //    ENCUENTRE la reserva que ya tiene, en vez de reservar un
            //    numero nuevo y quemarlo.
            //
            //    Y DEVUELVE el identificador de la reserva: lo lleva el
            //    mensaje del outbox (F3-09).
            $reservationId = $this->numberSeries->link($input->documentSeriesId, $documentNumber, 'sale', $saleId);

            // 7. LOS ITEMS. El total y la base de la linea salen del motor,
            //    linea a linea y en el MISMO orden.
            $items = [];

            foreach ($input->lines as $index => $line) {
                $engine = $result->lines[$index];

                $itemId = (int) $this->connection->table('sale_items')->insertGetId([
                    'sale_id' => $saleId,
                    'product_id' => $line->productId,
                    // LA INSTANTANEA del proveedor: el del producto en el
                    // momento de la venta. Un hecho, no una referencia que se
                    // reescribe cuando el producto cambia de proveedor.
                    'supplier_id' => $this->proveedorDelProducto($line->productId),
                    'store_id' => $input->storeId,
                    'quantity' => $line->quantity,
                    'unit_price' => $line->unitPrice,
                    'discount' => $line->discount,
                    'tax_category_id' => $engine['tax_category_id'],
                    'tax_rate_id' => $engine['tax_rate_id'],
                    'tax_rate_snapshot' => $engine['tax_rate_snapshot'],
                    'tax_amount' => $engine['tax_amount'],
                    'base_amount' => $engine['base_amount'],
                    'line_total' => $engine['line_total'],
                    'evidence_status' => $engine['evidence_status'],
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                $items[] = [$line, $itemId];
            }

            // 8. EL CONSUMO FIFO. El item ya existe, asi que la traza de
            //    lotes puede apuntar a el. Si no hay stock, la excepcion
            //    revierte T1 entera.
            foreach ($items as [$line, $itemId]) {
                $this->lotConsumer->consume($line->productId, $input->storeId, $itemId, $line->quantity);
            }

            // 9. LOS TOTALES.
            $this->connection->table('sale_totals')->insert([
                'sale_id' => $saleId,
                'sub_total' => $result->subtotal,
                'discount' => $result->discountTotal,
                'tax_total' => $result->taxTotal,
                'rounding_adjustment' => $result->roundingAdjustment,
                'grand_total' => $result->grandTotal,
                'evidence_status' => $this->headerEvidence($result->lines),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            // 9 bis. LAS TARJETAS DE REGALO: el pasivo que se extingue con la
            //        venta.
            //
            //        Y VA DENTRO de la misma transaccion: si la tarjeta no
            //        cubre, no se cobra. Y el movimiento se escribe en el
            //        LIBRO de la tarjeta (no en el del cliente): el saldo de
            //        una tarjeta no es el credito de su titular.
            foreach ($input->payments as $indice => $payment) {
                if ($payment->paymentMethodType !== PaymentMethod::TYPE_GIFT_CARD) {
                    continue;
                }

                $this->giftCards->apply(new GiftCardPaymentInput(
                    storeId: $input->storeId,
                    cardNo: (string) ($payment->giftCardNo ?? ''),
                    amount: $reparto[$indice]->applied,
                    businessDate: $input->businessDate,
                    saleId: $saleId,
                    referenceNo: $invoiceNo,
                    actorId: $input->actorId,
                ));
            }

            // 10. EL ASIENTO CONTABLE. El tipo sale del catalogo
            //     (`ledger_entry_types`), no de un literal.
            $this->ledgerWriter->write(
                entryType: 'sale',
                storeId: $input->storeId,
                occurredAt: $input->issuedAt,
                businessDate: $input->businessDate,
                lines: $this->ledgerLines($input, $result, $reparto),
                referenceType: 'sale',
                referenceId: $saleId,
                actorId: $input->actorId,
                description: 'Venta #'.$invoiceNo,
            );

            // 11. LOS PAGOS. Cada uno guarda las DOS cifras: lo RECIBIDO (el
            //     bruto, lo que entrego el cliente) y lo APLICADO (lo que
            //     cubre de la venta). Son el mismo numero cuando el cliente
            //     paga justo, y DIFIEREN cuando hay cambio.
            foreach ($input->payments as $indice => $payment) {
                $this->connection->table('sale_payments')->insert([
                    'sale_id' => $saleId,
                    'payment_method_id' => $payment->paymentMethodId,
                    'amount' => $payment->amount,
                    'applied' => $reparto[$indice]->applied,
                    'details' => $payment->details,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            // 12. EL MENSAJE DEL OUTBOX: el BORRADOR del comprobante fiscal.
            //
            //     REGLA que fija este paso: *una venta cobrada no puede
            //     quedarse sin comprobante y sin trabajo pendiente*. La
            //     emision fiscal (T2) ocurre FUERA de esta transaccion (es
            //     I/O externo), asi que si el proceso muere entre el commit
            //     de la venta y la emision, la venta queda cobrada y sin
            //     nada que recuerde que hay que emitirla.
            //
            //     El mensaje se escribe AQUI, DENTRO de la misma
            //     transaccion: si la venta se revierte, el mensaje se va con
            //     ella. Y se escribe CON la reserva ya hecha: el mensaje
            //     lleva su identificador, y el numero del documento es el
            //     que se reservo, no uno nuevo. El reproductor REUTILIZA esa
            //     reserva, asi que el reintento no quema numeros.
            //
            //     Y SOLO con el interruptor ENCENDIDO: con el interruptor
            //     apagado no se emite nada, y una emision que no ocurre no
            //     deja trabajo pendiente.
            if ($input->emissionEnabled) {
                $this->outbox->open($saleId, $reservationId);
            }

            // 13. EL RETORNO.
            return new CheckoutResult(
                saleId: $saleId,
                documentNumber: $invoiceNo,
                controlNumber: $controlNumber,
                grandTotal: $result->grandTotal,
                status: $status,
                payments: $reparto,
            );
        });
    }

    /**
     * El perfil fiscal de la serie, con su moneda y sus claves.
     *
     * El perfil se lee por la MISMA conexion del checkout: si se leyera por
     * otra, su contexto no veria la transaccion de T1.
     */
    private function profile(int $profileId): FiscalProfile
    {
        $model = (new FiscalProfile)->setConnection($this->connection->getName());

        $profile = $model->newQuery()
            ->with(['defaultCurrency', 'fields'])
            ->find($profileId);

        if ($profile === null) {
            throw new DomainException(DomainErrorCode::CHECKOUT_PERFIL_INEXISTENTE, ['profile' => (int) $profileId]);
        }

        return $profile;
    }

    /**
     * La categoria fiscal de la linea.
     *
     * La precedencia es: el override explicito de la linea, el override del
     * puente de la tienda y, si no hay, la categoria del producto. Sin
     * categoria no hay tratamento fiscal: la linea no se cobra en silencio.
     */
    private function taxCategory(CheckoutLineInput $line, int $storeId): int
    {
        if ($line->taxCategoryId !== null) {
            return $line->taxCategoryId;
        }

        $deLaTienda = $this->connection->table('product_stores')
            ->where('product_id', $line->productId)
            ->where('store_id', $storeId)
            ->value('tax_category_id');

        if ($deLaTienda !== null) {
            return (int) $deLaTienda;
        }

        $delProducto = $this->connection->table('products')
            ->where('id', $line->productId)
            ->value('tax_category_id');

        if ($delProducto !== null) {
            return (int) $delProducto;
        }

        throw new DomainException(DomainErrorCode::CHECKOUT_PRODUCTO_SIN_CATEGORIA, ['product' => (int) $line->productId, 'store' => (int) $storeId]);
    }

    /**
     * El PROVEEDOR del producto: el que lo trae por defecto.
     *
     * Y ES UNA INSTANTANEA: la linea de venta guarda el proveedor del
     * producto EN EL MOMENTO de la venta. Si el producto cambia de
     * proveedor mañana, la venta de ayer sigue siendo de ayer.
     */
    private function proveedorDelProducto(int $productId): ?int
    {
        $proveedor = $this->connection->table('products')
            ->where('id', $productId)
            ->value('supplier_id');

        return $proveedor === null ? null : (int) $proveedor;
    }

    /**
     * La evidencia congelada de la cabecera.
     *
     * La cabecera solo puede afirmar UNA evidencia si todas sus lineas la
     * comparten: un documento cuyas lineas discrepan no declara una
     * evidencia unica, y su cabecera queda en `null` en vez de afirmar una.
     *
     * @param  list<array<string, mixed>>  $engineLines
     */
    private function headerEvidence(array $engineLines): ?string
    {
        $estados = [];

        foreach ($engineLines as $line) {
            $estado = $line['evidence_status'];

            if ($estado !== null && ! in_array($estado, $estados, true)) {
                $estados[] = $estado;
            }
        }

        return count($estados) === 1 ? $estados[0] : null;
    }

    /**
     * El numero del documento: el prefijo lo declara la serie.
     */
    private function documentNumber(?string $prefix, int $number): string
    {
        $prefix = $prefix === null ? '' : trim($prefix);

        return $prefix === '' ? (string) $number : $prefix.$number;
    }

    /**
     * La cuenta contable de un rol.
     *
     * El mapa es DATO de la entrada: el dominio no inventa un plan de
     * cuentas. Si falta la cuenta que la operacion necesita, la operacion
     * falla con un error claro.
     */
    private function account(CheckoutInput $input, string $role): string
    {
        $code = $input->accounts[$role] ?? null;

        if ($code === null || trim($code) === '') {
            throw new DomainException(DomainErrorCode::CHECKOUT_SIN_CUENTA_ROL, ['role' => (string) $role]);
        }

        return trim($code);
    }

    /**
     * El REPARTO de los pagos: lo aplicado a la venta y el cambio.
     *
     * REGLA que fija este metodo: *el reparto de los pagos entre lo aplicado a
     * la venta y el cambio lo calcula el DOMINIO, una sola vez*.
     *
     * La regla es la de siempre, sin cambios: el `applied` de un pago es el
     * MINIMO entre lo recibido y lo que QUEDA del total, y los pagos se
     * recorren en su ORDEN; el `change` es lo que sobra, y se devuelve al
     * cliente.
     *
     * Y LA TARJETA DE REGALO ES LA EXCEPCION, y la tiene porque no puede ser
     * de otra manera: una tarjeta NO DA CAMBIO. Lo que cubre es lo que cubre,
     * y si el importe es mayor que lo que queda del total, el cobro FALLA con
     * su motivo (y la venta no se escribe): el cambio de una tarjeta seria
     * efectivo de la caja, y un pago con tarjeta no es un pago en efectivo.
     *
     * @param  list<CheckoutPaymentInput>  $pagos  Los pagos de la entrada.
     * @param  string  $total  El total de la venta, como texto decimal.
     * @return list<CheckoutPaymentAllocation>
     */
    private function reparto(array $pagos, string $total): array
    {
        $restante = BigDecimal::of($total)->toScale(4, RoundingMode::HALF_UP);
        $reparto = [];

        foreach ($pagos as $indice => $pago) {
            $recibido = BigDecimal::of($pago->amount)->toScale(4, RoundingMode::HALF_UP);

            // UNA TARJETA NO DA CAMBIO: lo aplicado es lo que la tarjeta
            // cubre, y no puede ser mas de lo que queda del total.
            if ($pago->paymentMethodType === PaymentMethod::TYPE_GIFT_CARD) {
                if ($recibido->isGreaterThan($restante)) {
                    throw new DomainException(DomainErrorCode::CHECKOUT_TARJETA_EXCEDE_TOTAL, [
                        'amount' => (string) $recibido,
                        'remaining' => (string) $restante,
                    ]);
                }

                $reparto[] = new CheckoutPaymentAllocation(
                    index: $indice,
                    received: (string) $recibido,
                    applied: (string) $recibido,
                    change: '0.0000',
                    type: $pago->paymentMethodType,
                );

                $restante = $restante->minus($recibido);

                continue;
            }

            // Lo APLICADO es lo recibido, hasta donde alcanza el total: lo
            // que sobra es el CAMBIO.
            $aplicado = $recibido->isGreaterThan($restante) ? $restante : $recibido;
            $cambio = $recibido->minus($aplicado);

            $restante = $restante->minus($aplicado);

            $reparto[] = new CheckoutPaymentAllocation(
                index: $indice,
                received: (string) $recibido,
                applied: (string) $aplicado,
                change: (string) $cambio,
                type: $pago->paymentMethodType,
            );
        }

        return $reparto;
    }

    /**
     * LO COBRADO: la suma de lo APLICADO por los pagos que NO son de credito.
     *
     * REGLA que fija este metodo: *un pago de tipo `credit` NO es dinero de la
     * caja*. Es DEUDA, no cobro: no entra al cajon, y lo que no cubre queda en
     * la cuenta por cobrar del cliente.
     *
     * Y LO QUE SE COBRA NO ES LO MISMO QUE LO QUE ENTRA EN LA CAJA: una venta
     * pagada con una TARJETA DE REGALO esta cobrada (el pasivo se extingue y
     * el ingreso aparece), pero NO entra ni un peso en el cajon. Por eso hay
     * DOS cifras: `cobrado()` (lo que salda la venta) y `enCaja()` (lo que
     * entra en el cajon).
     *
     * @param  list<CheckoutPaymentAllocation>  $reparto
     */
    private function cobrado(array $reparto): BigDecimal
    {
        $cobrado = BigDecimal::zero()->toScale(4, RoundingMode::HALF_UP);

        foreach ($reparto as $pago) {
            if ($pago->type === PaymentMethod::TYPE_CREDIT) {
                continue;
            }

            $cobrado = $cobrado->plus(BigDecimal::of($pago->applied));
        }

        return $cobrado->toScale(4, RoundingMode::HALF_UP);
    }

    /**
     * LO QUE ENTRA EN LA CAJA: lo aplicado por los pagos que son EFECTIVO.
     *
     * REGLA que fija este metodo: *una tarjeta de regalo NO mete dinero en la
     * caja*. El saldo de una tarjeta es un PASIVO de la tienda, y el dinero
     * esta en la gaveta desde que la tarjeta se vendio: pagar con ella mueve
     * el pasivo, no el efectivo. Por eso el DEBE del asiento de una venta
     * pagada con tarjeta es del pasivo de las tarjetas, y el cajon no se
     * mueve.
     *
     * @param  list<CheckoutPaymentAllocation>  $reparto
     */
    private function enCaja(array $reparto): BigDecimal
    {
        $enCaja = BigDecimal::zero()->toScale(4, RoundingMode::HALF_UP);

        foreach ($reparto as $pago) {
            if ($pago->type === PaymentMethod::TYPE_CREDIT || $pago->type === PaymentMethod::TYPE_GIFT_CARD) {
                continue;
            }

            $enCaja = $enCaja->plus(BigDecimal::of($pago->applied));
        }

        return $enCaja->toScale(4, RoundingMode::HALF_UP);
    }

    /**
     * LO QUE PAGAN LAS TARJETAS DE REGALO: la suma de lo aplicado por los
     * pagos de tipo `gift_card`.
     *
     * Y ESTA CIFRA ES LA QUE EXTINGUE EL PASIVO: el DEBE del asiento de la
     * venta va a la cuenta del pasivo de las tarjetas, y no a la caja.
     *
     * @param  list<CheckoutPaymentAllocation>  $reparto
     */
    private function pagadoConTarjetas(array $reparto): BigDecimal
    {
        $tarjetas = BigDecimal::zero()->toScale(4, RoundingMode::HALF_UP);

        foreach ($reparto as $pago) {
            if ($pago->type !== PaymentMethod::TYPE_GIFT_CARD) {
                continue;
            }

            $tarjetas = $tarjetas->plus(BigDecimal::of($pago->applied));
        }

        return $tarjetas->toScale(4, RoundingMode::HALF_UP);
    }

    /**
     * Las lineas del asiento de la venta.
     *
     * REGLA que fija este metodo: *una venta con cliente reparte el total
     * entre la cuenta de efectivo (lo cobrado) y la cuenta de clientes (lo que
     * queda a credito)*.
     *
     *  - SIN CLIENTE: el total entero debita la caja, como antes. No hay
     *    cliente a quien debitarle.
     *  - CON CLIENTE: debita la caja lo COBRADO (la suma de lo aplicado por
     *    los pagos que no son de credito) y debita la cuenta por cobrar lo que
     *    QUEDA. Un pago de tipo `credit` no es dinero de la caja: no aporta al
     *    efectivo, y lo que no cubre se queda como deuda del cliente.
     *  - CON UNA TARJETA DE REGALO: lo que la tarjeta cubre debita el PASIVO
     *    de las tarjetas, y no la caja. El saldo de una tarjeta es un pasivo
     *    de la tienda (el dinero esta en la gaveta desde que la tarjeta se
     *    vendio), y aqui ese pasivo se convierte en ingreso de la venta. La
     *    caja no se mueve: el DEBE es de otra cuenta, y el arqueo de la gaveta
     *    sigue cuadrando.
     *
     * El asiento CUADRA: el debe es el total y el haber es el ingreso mas el
     * impuesto. Cuando el total redondeado no es exactamente la base mas el
     * impuesto, esa diferencia es DEL INGRESO: es parte de lo cobrado, no un
     * descuadre.
     *
     * Una linea sin importe NO es una linea contable, y el libro no admite
     * una linea a cero en los dos sentidos: las lineas vacias no se escriben.
     *
     * @param  list<CheckoutPaymentAllocation>  $reparto  El reparto de los pagos.
     * @return array<int, array{account: string, debit: string, credit: string}>
     */
    private function ledgerLines(CheckoutInput $input, TaxDocumentResult $result, array $reparto): array
    {
        $total = BigDecimal::of($result->grandTotal)->toScale(4, RoundingMode::HALF_UP);
        $ingreso = BigDecimal::of($result->subtotal)->toScale(4, RoundingMode::HALF_UP);
        $impuesto = BigDecimal::of($result->taxTotal)->toScale(4, RoundingMode::HALF_UP);

        $diferencia = $total->minus($ingreso)->minus($impuesto)->toScale(4, RoundingMode::HALF_UP);

        $lines = [];

        // LO QUE ENTRA EN LA CAJA y LO QUE PAGAN LAS TARJETAS: las dos
        // cifras del reparto, y las dos van a su cuenta.
        $enCaja = $this->enCaja($reparto);
        $tarjetas = $this->pagadoConTarjetas($reparto);

        if ($input->customerId === null) {
            // SIN CLIENTE: lo que entra en la caja va a la caja.
            if (! $enCaja->isZero()) {
                $lines[] = [
                    'account' => $this->account($input, 'cash'),
                    'debit' => (string) $enCaja,
                    'credit' => '0',
                ];
            }
        } else {
            // CON CLIENTE: lo que entra en la caja va a la caja y lo que
            // queda, a la cuenta por cobrar del cliente.
            if (! $enCaja->isZero()) {
                $lines[] = [
                    'account' => $this->account($input, 'cash'),
                    'debit' => (string) $enCaja,
                    'credit' => '0',
                ];
            }

            $aCobrar = $total->minus($enCaja)->minus($tarjetas)->toScale(4, RoundingMode::HALF_UP);

            if (! $aCobrar->isZero()) {
                $lines[] = [
                    'account' => $this->account($input, 'receivable'),
                    'debit' => (string) $aCobrar,
                    'credit' => '0',
                ];
            }
        }

        // LA TARJETA DE REGALO: el DEBE es del PASIVO de las tarjetas, y no
        // de la caja. El dinero de la tarjeta esta en la gaveta desde que la
        // tarjeta se vendio, y aqui el pasivo se convierte en ingreso de la
        // venta.
        if (! $tarjetas->isZero()) {
            $lines[] = [
                'account' => $this->account($input, 'gift_card_liability'),
                'debit' => (string) $tarjetas,
                'credit' => '0',
            ];
        }

        $lines[] = [
            'account' => $this->account($input, 'revenue'),
            'debit' => '0',
            'credit' => (string) $ingreso,
        ];

        $lines[] = [
            'account' => $this->account($input, 'tax_payable'),
            'debit' => '0',
            'credit' => (string) $impuesto,
        ];

        if (! $diferencia->isZero()) {
            $lines[] = $diferencia->isNegative()
                ? [
                    'account' => $this->account($input, 'revenue'),
                    'debit' => (string) $diferencia->abs()->toScale(4, RoundingMode::HALF_UP),
                    'credit' => '0',
                ]
                : [
                    'account' => $this->account($input, 'revenue'),
                    'debit' => '0',
                    'credit' => (string) $diferencia,
                ];
        }

        return array_values(array_filter($lines, static function (array $line): bool {
            return ! BigDecimal::of($line['debit'])->isZero() || ! BigDecimal::of($line['credit'])->isZero();
        }));
    }
}
