<?php

namespace App\Console\Commands;

use App\Domain\Sms\SmsOutbox;
use App\Jobs\DispatchSms;
use Illuminate\Console\Command;

/**
 * El comando que REPRODUCE el envio de los SMS.
 *
 * REGLA que fija este comando: *el envio se dispara cuando el mensaje se
 * ENCOLA, y el hueco del proceso muerto se cierra con UN SOLO reproductor*.
 *
 * Y POR QUE UN SOLO: dos reproductores del mismo trabajo son el mismo trabajo
 * hecho dos veces (F3-09). Este comando es el del envio del SMS, y su criterio
 * es UNO: los mensajes que NO han salido.
 *
 * LOS TRES CASOS QUE SON TRABAJO PENDIENTE:
 *
 *  - el mensaje esta PENDIENTE: se encolo y el trabajo no llego a enviarlo (la
 *    cola estaba parada, o el proceso murio antes de encolarlo);
 *  - el mensaje esta FALLIDO: el transporte no lo acepto. Se reintenta,
 *    mientras no se agoten los intentos;
 *  - el mensaje esta EN CURSO con el LEASE CADUCO: el proceso murio en pleno
 *    envio, y el lease es lo que evita que ese mensaje sea un callejon sin
 *    salida.
 *
 * Y LO QUE NO ES TRABAJO PENDIENTE: un mensaje `sent` (ya se envio, y la
 * segunda pasada NO vuelve a enviar) ni un mensaje `dead` (se agotaron los
 * intentos: no se reintenta solo, y no se pierde en silencio).
 *
 * Y EL INTERRUPTOR PRIMERO: con el interruptor apagado no se envia nada, ni lo
 * que quedo pendiente de antes. El interruptor del modulo (`SMS_ENABLED`) esta
 * apagado hasta que el canal del SMS este validado, igual que la emision
 * fiscal.
 */
class DeliverSmsCommand extends Command
{
    /**
     * La firma del comando.
     *
     * La opcion es OPCIONAL: sin ella, el comando reproduce todo lo
     * pendiente; con ella, solo ese mensaje.
     */
    protected $signature = 'ops:deliver-sms
                            {--message= : El identificador de un mensaje concreto (sin el, todos los pendientes)}';

    /**
     * La descripcion del comando.
     */
    protected $description = 'Envia los SMS que no han salido: los pendientes y los que el transporte rechazo.';

    /**
     * Reproduce el envio pendiente y dice que paso con cada mensaje.
     */
    public function handle(SmsOutbox $outbox): int
    {
        // EL INTERRUPTOR PRIMERO: con el interruptor apagado no se envia nada.
        if (! config('sms.enabled', false)) {
            $this->info('El interruptor del SMS esta apagado: no se envia nada.');

            return self::SUCCESS;
        }

        $mensajeId = $this->option('message');

        $mensajes = $mensajeId === null
            ? $outbox->pendientes()
            : $this->unMensaje($outbox, (int) $mensajeId);

        // Y LOS MUERTOS SE DICEN: se agotaron los intentos, no se reintentan,
        // y el mensaje no llego. Callarse seria perderlos en silencio.
        foreach ($outbox->muertos() as $muerto) {
            $this->warn(sprintf(
                'SMS #%d: se agotaron los intentos y no se reintenta (su motivo esta en el informe).',
                $muerto
            ));
        }

        if ($mensajes === []) {
            $this->info('No hay SMS pendientes de envio.');

            return self::SUCCESS;
        }

        foreach ($mensajes as $id) {
            DispatchSms::dispatch($id);

            // DICE LO QUE PASO: ENCOLADO, no enviado. El transporte todavia no
            // ha dicho nada, y un "enviado" aqui seria mentira.
            $this->info(sprintf('SMS #%d: encolado para envio.', $id));
        }

        return self::SUCCESS;
    }

    /**
     * UN mensaje concreto, si esta pendiente.
     *
     * @return list<int>
     */
    private function unMensaje(SmsOutbox $outbox, int $mensajeId): array
    {
        if (! in_array($mensajeId, $outbox->pendientes(), true)) {
            $this->warn("El SMS {$mensajeId} no existe o no esta pendiente de envio: no se reintenta.");

            return [];
        }

        return [$mensajeId];
    }
}
