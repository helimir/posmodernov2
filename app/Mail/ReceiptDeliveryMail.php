<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * El CORREO que lleva el comprobante al cliente.
 *
 * REGLA que fija este mailable: *el correo dice QUE es el comprobante y donde
 * se consulta*. Sin la denominacion, el numero, el control y el total, el
 * cliente no sabe que tiene delante; y sin el enlace, el correo no sirve de
 * nada: el comprobante no viaja adjunto, se CONSULTA.
 *
 * Y SIN ADJUNTO, DELIBERADAMENTE: este sistema no tiene motor de PDF (el
 * "PDF" es imprimir desde el navegador, como el Z y el comprobante, F3-08), y
 * un adjunto seria un fichero que nadie puede generar. El QR del papel y el
 * enlace del correo son el mismo mecanismo: la consulta publica.
 *
 * Y EL CORREO NO ES EL COMPROBANTE: el correo es el aviso. El comprobante es
 * el que se consulta, y el enlace es a el.
 */
final class ReceiptDeliveryMail extends Mailable
{
    use Queueable;
    use SerializesModels;

    public function __construct(
        public readonly string $recipientName,
        public readonly string $denomination,
        public readonly string $documentNumber,
        public readonly ?string $controlNumber,
        public readonly string $total,
        public readonly ?string $currencyCode,
        public readonly string $consultationUrl,
    ) {}

    /**
     * El ASUNTO: la denominacion y el numero del comprobante.
     *
     * Y EL NUMERO COMPLETO (prefijo de la serie mas el secuencial): un
     * secuencial suelto no identifica un documento fiscal.
     */
    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->denomination.' '.$this->documentNumber,
        );
    }

    /**
     * El CUERPO: los datos del comprobante y el enlace de consulta.
     */
    public function content(): Content
    {
        return new Content(
            view: 'mail.receipt-delivery',
            with: [
                'recipientName' => $this->recipientName,
                'denomination' => $this->denomination,
                'documentNumber' => $this->documentNumber,
                'controlNumber' => $this->controlNumber,
                'total' => $this->total,
                'currencyCode' => $this->currencyCode,
                'consultationUrl' => $this->consultationUrl,
            ],
        );
    }
}
