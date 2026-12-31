<?php

namespace App\Jobs;

use App\Domain\Sms\SmsEnvio;
use App\Domain\Sms\SmsOutbox;
use App\Domain\Sms\SmsProviderResolver;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

/**
 * El TRABAJO que envia el SMS.
 *
 * REGLA que fija este trabajo: *el trabajo RECLAMA el mensaje y solo el que lo
 * reclama envia*. El reclamo es atomico, asi que dos trabajos del mismo
 * mensaje no pueden mandar el mismo SMS dos veces.
 *
 * Y EL INTERRUPTOR PRIMERO: con el interruptor apagado no se envia nada, ni lo
 * que quedo pendiente de antes. El mensaje se queda EN ESPERA (no se reclama),
 * y el reproductor lo dice.
 *
 * Y LO QUE DICE EL TRANSPORTE ES LO QUE SE ESCRIBE: si lo acepto, su
 * identificador; si no, su motivo. El trabajo no inventa un resultado: un
 * "enviado" que el transporte no dijo es una mentira, y un fallo sin motivo no
 * se puede corregir.
 *
 * Y UN FALLO NO SE PROPAGA: el motivo queda escrito en el mensaje, y el
 * reproductor (`ops:deliver-sms`) lo recoge como trabajo pendiente. Un fallo
 * que se relanza cinco veces no arregla un transporte caido, y ademas deja el
 * mensaje en `sending`, que ya no es un estado que el reproductor sepa leer.
 *
 * Y EL TRABAJO VA A LA COLA POR DEFECTO, como los trabajos de impresion: el
 * trabajador documentado (`php artisan queue:listen`) escucha la cola por
 * defecto, y una cola con nombre propio que nadie escucha es una cola donde
 * los SMS NO SE ENVIAN NUNCA.
 */
final class DispatchSms implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public function __construct(
        public readonly int $smsMessageId,
    ) {}

    /**
     * Envia el SMS y deja el resultado escrito.
     */
    public function handle(SmsOutbox $outbox, SmsProviderResolver $resolver): void
    {
        // EL INTERRUPTOR PRIMERO: con el modulo apagado el mensaje ni se
        // reclama (quedarse en `sending` sin enviar nada es un callejon sin
        // salida).
        if (! config('sms.enabled', false)) {
            return;
        }

        $mensaje = $outbox->reclamar($this->smsMessageId);

        if ($mensaje === null) {
            // El mensaje ya se envio, o ya lo tiene otro trabajo: no se manda
            // dos veces.
            return;
        }

        try {
            $transporte = $resolver->resolver((int) $mensaje->sms_provider_id);

            $respuesta = $transporte->enviar(new SmsEnvio(
                numero: (string) $mensaje->mobile_number,
                cuerpo: (string) $mensaje->body,
            ));

            if ($respuesta->aceptado) {
                // Y LO QUE SE ESCRIBE va DENTRO del `try`: si el
                // `marcarEnviado` fallara, el `catch` lo dejaria en `failed`
                // (y el reproductor lo volveria a intentar) en vez de dejarlo
                // en `sending` para siempre.
                $outbox->marcarEnviado($this->smsMessageId, $respuesta->detalle);

                return;
            }

            $outbox->marcarFallido($this->smsMessageId, $respuesta->detalle);
        } catch (Throwable $fallo) {
            $outbox->marcarFallido($this->smsMessageId, $fallo->getMessage());
        }
    }
}
