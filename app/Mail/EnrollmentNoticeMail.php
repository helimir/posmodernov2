<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * El CORREO que avisa a quien pidio el alta de que su solicitud esta
 * registrada y espera.
 *
 * REGLA que fija este mailable: *el aviso dice que la solicitud ESPERA a que
 * un administrador la apruebe*. Nunca dice que la persona ya puede entrar: el
 * que aprueba es el administrador, y su credencial se la da el administrador.
 *
 * Y NO LLEVA CONTRASENA: la credencial la pone el administrador al aprobar.
 * Un correo con la contrasena de alguien es un correo robado.
 *
 * Y NO REVELA NADA: el aviso no dice si ese correo ya existia en el sistema.
 * Solo dice lo que le pasa a la solicitud.
 *
 * Y EL COPY VIENE DEL CATALOGO: el mailable recibe los textos ya resueltos
 * (los pide el trabajo, en el servidor), y la vista no escribe ni una frase.
 */
final class EnrollmentNoticeMail extends Mailable
{
    use Queueable;
    use SerializesModels;

    public function __construct(
        public readonly string $greeting,
        public readonly string $body,
        public readonly string $signature,
        string $subject,
        string $locale,
    ) {
        // El ASUNTO y el IDIOMA los pone el marco: asi el transporte respeta
        // el idioma del mensaje. El idioma es el de la instalacion (quien
        // pide el alta no tiene sesion).
        $this->subject = $subject;
        $this->locale = $locale;
    }

    /**
     * El ASUNTO: lo que le pasa a la solicitud.
     */
    public function envelope(): Envelope
    {
        return new Envelope(
            subject: (string) $this->subject,
        );
    }

    /**
     * El CUERPO: el saludo, el aviso y la firma. Los tres textos del
     * catalogo.
     */
    public function content(): Content
    {
        return new Content(
            view: 'mail.enrollment-notice',
            with: [
                'subject' => (string) $this->subject,
                'greeting' => $this->greeting,
                'body' => $this->body,
                'signature' => $this->signature,
                'locale' => (string) $this->locale,
            ],
        );
    }
}
