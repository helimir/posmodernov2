<?php

namespace App\Http\Controllers;

use App\Domain\Exceptions\DomainException;
use App\Domain\Quotation\QuotationDelivery;
use App\Domain\Quotation\QuotationExpiry;
use App\Domain\Quotation\QuotationRenderer;
use App\Domain\Quotation\QuotationTemplate;
use App\Models\PrintJob;
use App\Models\PrintTarget;
use App\Models\Quotation;
use App\Print\PrintJobDispatcher;
use App\Print\QuotationPrintPayload;
use App\Support\Audit\AuditWriter;
use App\Support\I18n\TranslationCatalog;
use App\Support\Pos\PosBudget;
use App\Support\Pos\PosContext;
use App\Support\Pos\PosCurrency;
use App\Support\Pos\PosQuotationLines;
use DateTimeImmutable;
use Illuminate\Database\Connection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\URL;
use RuntimeException;

/**
 * LA COTIZACION QUE SALE DE LA TIENDA: el papel y la impresora.
 *
 * REGLA que fija esta clase: *una cotizacion es un DOCUMENTO PARA EL
 * CLIENTE, y un documento que no sale de la tienda no es un documento*. Se
 * emitia, se le daba a mano y se perdia.
 *
 * Y LOS DOS CAMINOS SON LOS DEL SISTEMA, Y NO OTROS:
 *
 *  - EL PAPEL: el HTML con el CSS de la impresora termica, que el navegador
 *    imprime (o guarda como PDF). Es el MISMO transporte `browser` que el
 *    comprobante fiscal.
 *  - LA IMPRESORA: el trabajo encolado en la MISMA cola que el comprobante y
 *    el Z, con los bytes congelados por el servidor.
 *
 * Y NO HAY UN SEGUNDO SISTEMA DE IMPRESION para las cotizaciones: no hay
 * tabla nueva de entregas, ni motor de PDF, ni cola aparte. El mismo pipeline
 * que imprime el comprobante imprime la cotizacion.
 *
 * Y LA COTIZACION ES DE SU TIENDA: la de otra tienda es un 404, no se le
 * dice que existe.
 */
final class QuotationDocumentController extends Controller
{
    public function __construct(
        private readonly Connection $connection,
        private readonly QuotationRenderer $renderer,
        private readonly QuotationExpiry $expiry,
        private readonly QuotationDelivery $delivery,
        private readonly PosBudget $budget,
        private readonly PosCurrency $currency,
        private readonly PrintJobDispatcher $dispatcher,
    ) {}

    /**
     * EL PAPEL de la cotizacion: el HTML que se ve y se imprime.
     */
    public function documento(Request $request, int $quotation): Response
    {
        return response()->view('quotations.show', $this->datosDelDocumento($this->plantilla($quotation), true));
    }

    /**
     * El PAPEL por su ENLACE FIRMADO: la puerta del CLIENTE.
     *
     * REGLA que fija este metodo: *el cliente no tiene sesion ni permiso, y la
     * FIRMA es su credencial*. El enlace se acuna temporal (caduca), y sin la
     * firma no se abre nada. Y el contenido es EL MISMO que el de la puerta de
     * la tienda: un papel con dos puertas no puede tener dos contenidos.
     */
    public function publico(Request $request, int $quotation): Response
    {
        return response()->view('quotations.show', $this->datosDelDocumento($this->plantilla($quotation), false));
    }

    /**
     * La COTIZACION POR CORREO: el aviso con el enlace a su papel.
     *
     * REGLA que fija este metodo: *el correo no lleva la cotizacion adjunta,
     * lleva el enlace a su papel* (no hay motor de PDF), y el enlace es una URL
     * FIRMADA Y TEMPORAL. Y las cifras del correo son las del PAPEL: las lee
     * el mismo motor (`QuotationTemplate`), no una aritmetica aparte.
     *
     * Y SIN CORREO DEL CLIENTE NO SE ENVIA: una cotizacion que no llega a
     * nadie no es una entrega. Y UNA CANCELADA TAMPOCO: la oferta se cerro, y
     * una oferta cerrada no se entrega.
     *
     * Y EL CORREO SE ENCOLA (F3-53): no se envia en la peticion. Un fallo del
     * correo no pierde la entrega (el fallo queda escrito en el acuse), y la
     * respuesta dice lo que paso: ENCOLADO, no enviado. EL REINTENTO de un
     * fallo del transporte es del REPRODUCTOR, y el de la cotizacion todavia
     * no existe: el acuse queda `failed`, con su motivo, a la vista.
     *
     * Y EL ACUSE LO DEJA EL DOMINIO (F3-77): el correo de la cotizacion
     * adopta el acuse GENERAL (`document_deliveries`), el mismo que el del
     * comprobante y el del aviso del alta. Una fila por (documento, canal,
     * mensaje) que dice si el TRANSPORTE lo acepto. Y EL CORREO NO ES LA
     * PUERTA: si el transporte lo rechaza, la cotizacion sigue existiendo (el
     * correo es un efecto, no el documento) y el fallo queda en el acuse, no
     * en un 500.
     */
    public function enviarPorCorreo(Request $request, int $quotation): JsonResponse
    {
        $modelo = Quotation::query()
            ->with('customer:id,name,email')
            ->find($quotation);

        abort_if($modelo === null, 404);

        if ((string) $modelo->status === 'cancelled') {
            return response()->json([
                'errorMsg' => app(TranslationCatalog::class)->trans('quotations.mail.cancelada'),
            ], 422);
        }

        $correo = trim((string) ($modelo->customer?->email ?? ''));

        if ($correo === '') {
            return response()->json([
                'errorMsg' => app(TranslationCatalog::class)->trans('quotations.mail.sin_correo'),
            ], 422);
        }

        try {
            $plantilla = $this->plantilla($quotation);

            $url = URL::temporarySignedRoute(
                'cotizaciones.publico',
                now()->addDays(30),
                ['quotation' => $quotation],
            );

            // EL DOMINIO encola el correo y deja el acuse: la puerta no sabe
            // de filas de acuse, solo de un correo que sale.
            $acuse = $this->delivery->send($quotation, $correo, $plantilla, $url);
        } catch (DomainException $fallo) {
            return response()->json(['errorMsg' => $this->mensajeDelDominio($fallo)], 422);
        } catch (RuntimeException $fallo) {
            return response()->json(['errorMsg' => $this->mensajeDelFallo($fallo)], 422);
        }

        if ($acuse === null) {
            // LA COLA ESTA CAIDA: el correo no salio. La cotizacion sigue
            // existiendo (el correo es un efecto, no el documento), y el
            // fallo queda en el acuse.
            return response()->json([
                'errorMsg' => app(TranslationCatalog::class)->trans('quotations.mail.error'),
            ], 422);
        }

        // LA CONSTANCIA: la cotizacion salio de la tienda, y a quien.
        (new AuditWriter($this->connection))->recordFor(
            $request,
            'quotation.email_queued',
            'quotation',
            $quotation,
            [
                'reference_no' => $plantilla->referenceNo,
                'recipient' => $correo,
            ],
            (int) $modelo->store_id
        );

        return response()->json([
            'quotation_id' => $quotation,
            'recipient' => $correo,
            // ENCOLADO, no enviado: el correo sale por la cola, y la respuesta
            // dice lo que paso de verdad.
            'queued' => true,
            // Y EL ACUSE: la fila que dira si el transporte lo acepto.
            'delivery_id' => $acuse,
        ], 202);
    }

    /**
     * Los DATOS del papel: los mismos para la puerta de la tienda y para la
     * del cliente.
     *
     * @return array<string, mixed>
     */
    private function datosDelDocumento(QuotationTemplate $plantilla, bool $volverALista): array
    {
        return [
            'html' => $this->renderer->render($plantilla),
            'denomination' => QuotationPrintPayload::DENOMINACION,
            'documentNumber' => $plantilla->referenceNo,
            'businessDate' => $plantilla->businessDate,
            'validUntil' => $plantilla->validUntil,
            'customerName' => $plantilla->customerName,
            'total' => $plantilla->grandTotal,
            'currency' => $plantilla->currencyCode,
            'storeName' => $plantilla->storeName,
            'backToQuotations' => $volverALista,
        ];
    }

    /**
     * ENCOLAR la cotizacion a un destino de impresion de la tienda.
     *
     * El destino tiene que ser FISICO: el transporte `browser` no tiene
     * endpoint, porque el navegador es el destino (y el papel de arriba ya
     * se imprime desde ahi).
     *
     * Y EL FALLO DEL RENDERER NO SE RODEA: si la cotizacion no se puede
     * componer en el ancho que declara el destino, el error se devuelve con
     * su mensaje intacto. Una cotizacion recortada es una cotizacion falsa.
     */
    public function imprimir(Request $request, int $quotation): JsonResponse
    {
        $modelo = Quotation::query()->find($quotation);

        abort_if($modelo === null, 404);

        $destino = PrintTarget::find((int) $request->input('print_target_id'));

        if ($destino === null || (int) $destino->store_id !== (int) $modelo->store_id) {
            return response()->json([
                'errorMsg' => app(TranslationCatalog::class)->trans('quotations.print.destino_de_otra_tienda'),
            ], 422);
        }

        if (! in_array((string) $destino->transport, PrintTarget::TRANSPORTES_FISICOS, true)) {
            return response()->json([
                'errorMsg' => app(TranslationCatalog::class)->trans('quotations.print.destino_no_es_impresora'),
            ], 422);
        }

        try {
            $plantilla = $this->plantilla($quotation);

            $jobId = $this->dispatcher->dispatch(
                (int) $modelo->store_id,
                (int) $destino->id,
                QuotationPrintPayload::fromTemplate($plantilla),
                $request->user()?->id,
                null,
                null,
                PrintJob::KIND_QUOTATION,
                null,
                $quotation,
            );
        } catch (DomainException $fallo) {
            return response()->json(['errorMsg' => $this->mensajeDelDominio($fallo)], 422);
        } catch (RuntimeException $fallo) {
            return response()->json(['errorMsg' => $this->mensajeDelFallo($fallo)], 422);
        }

        // LA CONSTANCIA: la cotizacion salio de la tienda, y con ella su
        // numero. Una oferta que el negocio no sabe que entrego es una oferta
        // que nadie puede defender.
        (new AuditWriter($this->connection))->recordFor(
            $request,
            'quotation.printed',
            'quotation',
            $quotation,
            [
                'reference_no' => (string) $modelo->reference_no,
                'print_target_id' => (int) $destino->id,
                'print_job_id' => $jobId,
            ],
            (int) $modelo->store_id
        );

        return response()->json([
            'job_id' => $jobId,
            'quotation_id' => $quotation,
        ], 201);
    }

    /**
     * EL MODELO del documento: la cotizacion con el desglose del motor.
     */
    private function plantilla(int $quotation): QuotationTemplate
    {
        $modelo = Quotation::query()
            ->with(['customer:id,name,tax_id'])
            ->with('store:id,name')
            ->with('items.product:id,code,name')
            ->find($quotation);

        abort_if($modelo === null, 404);

        $storeId = (int) $modelo->store_id;

        $zona = (new PosContext($this->connection))->timezoneOf($storeId);

        $emitido = $modelo->issued_at;

        $instante = $emitido === null
            ? new DateTimeImmutable('now', $zona)
            : $emitido->copy()->setTimezone($zona)->toDateTimeImmutable();

        $lineas = [];

        foreach ($modelo->items as $item) {
            $lineas[] = [
                'product_id' => (int) $item->product_id,
                'quantity' => (string) $item->quantity,
                'unit_price' => (string) $item->unit_price,
                'discount' => (string) $item->discount,
            ];
        }

        $totales = $this->budget->quoteDetallada(
            $storeId,
            (int) $modelo->series_id,
            $instante,
            PosQuotationLines::deCobro($lineas),
        );

        $moneda = $this->currency->forSeries((int) $modelo->series_id);

        $caducada = $this->expiry->isExpired(
            $modelo->valid_until === null ? '' : $modelo->valid_until->format('Y-m-d'),
            // EL RELOJ DE LA TIENDA, LEIDO AHORA: el papel dice si la oferta
            // caducó con el dia de la tienda de ESTA peticion.
            $this->expiry->businessDateOf($storeId),
        );

        return QuotationTemplate::fromQuotation(
            $this->connection,
            (int) $modelo->id,
            $totales,
            (string) ($modelo->store?->name ?? ''),
            (string) $moneda['code'],
            $caducada,
        );
    }
}
