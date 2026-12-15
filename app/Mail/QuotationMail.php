<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * El CORREO que lleva la cotizacion al cliente.
 *
 * REGLA que fija este mailable: *el correo dice QUE es la cotizacion y donde
 * se ve*. Sin su numero, su total y su fecha de validez, el cliente no sabe
 * que tiene delante; y sin el enlace, el correo no sirve de nada: la
 * cotizacion no viaja adjunta, se CONSULTA.
 *
 * Y SIN ADJUNTO, DELIBERADAMENTE: este sistema no tiene motor de PDF (el
 * "PDF" es imprimir desde el navegador, como el comprobante y el Z), y un
 * adjunto seria un fichero que nadie puede generar. Es el mismo criterio que
 * el correo del comprobante (F3-12).
 *
 * Y EL ENLACE ES UNA URL FIRMADA Y TEMPORAL: la firma es la credencial del
 * cliente, que no tiene sesion ni permiso, y caduca.
 */
final class QuotationMail extends Mailable
{
    use Queueable;
    use SerializesModels;

    public function __construct(
        public readonly string $recipientName,
        public readonly string $referenceNo,
        public readonly string $total,
        public readonly ?string $currencyCode,
        public readonly string $validUntil,
        public readonly string $storeName,
        public readonly string $documentUrl,
    ) {}

    /**
     * El ASUNTO: el numero de la cotizacion, que es lo que la identifica.
     */
    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Quotation '.$this->referenceNo,
        );
    }

    /**
     * El CUERPO: los datos de la cotizacion y el enlace a su papel.
     */
    public function content(): Content
    {
        return new Content(
            view: 'mail.quotation-delivery',
            with: [
                'recipientName' => $this->recipientName,
                'referenceNo' => $this->referenceNo,
                'total' => $this->total,
                'currencyCode' => $this->currencyCode,
                'validUntil' => $this->validUntil,
                'storeName' => $this->storeName,
                'documentUrl' => $this->documentUrl,
            ],
        );
    }
}
