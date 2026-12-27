<?php

namespace App\Http\Controllers;

use App\Domain\Exceptions\DomainException;
use App\Domain\Quotation\QuotationDelivery;
use App\Domain\Quotation\QuotationDocument;
use App\Domain\Quotation\QuotationRenderer;
use App\Domain\Quotation\QuotationTemplate;
use App\Models\PrintJob;
use App\Models\PrintTarget;
use App\Models\Quotation;
use App\Print\PrintJobDispatcher;
use App\Print\QuotationPrintPayload;
use App\Support\Audit\AuditWriter;
use App\Support\I18n\TranslationCatalog;
use Illuminate\Database\Connection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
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
        private readonly QuotationDocument $document,
        private readonly QuotationDelivery $delivery,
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
            // EL DOMINIO encola el correo y deja el acuse: la puerta no sabe
            // de filas de acuse, solo de un correo que sale. Y EL CORREO SE
            // COMPOSE AL ENVIAR: el trabajo lleva solo el acuse, y el modelo
            // (y el enlace firmado) se leen cuando el correo sale. Asi el
            // reproductor puede volver a mandarlo sin llevar el modelo en su
            // carga util.
            $acuse = $this->delivery->send($quotation, $correo);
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
                'reference_no' => (string) $modelo->reference_no,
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
     *
     * Y LO COMPOSE EL DOMINIO: el papel, el correo y el REPRODUCTOR toman
     * todos el mismo modelo, y un correo rehecho con otro modelo seria un
     * correo que no es el papel.
     *
     * Y EL ALCANCE ES EL DE LA TIENDA, Y LO DICE LA PUERTA: una cotizacion
     * de otra tienda no existe para quien pregunta. Un 404, no un 403: no se
     * le dice que existe. Y el 404 lo dice la puerta, no el dominio: el
     * dominio habla codigos.
     */
    private function plantilla(int $quotation): QuotationTemplate
    {
        abort_if(Quotation::query()->find($quotation) === null, 404);

        return $this->document->model($quotation);
    }
}
