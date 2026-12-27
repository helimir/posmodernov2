<?php

namespace App\Console\Commands;

use App\Domain\Delivery\DocumentDelivery;
use App\Domain\Enrollment\EnrollmentNotice;
use Illuminate\Console\Command;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;

/**
 * El comando que REPRODUCE el aviso del alta.
 *
 * REGLA que fija este comando: *el aviso se dispara cuando la solicitud se
 * registra, y el hueco del proceso muerto se cierra con UN SOLO
 * reproductor*.
 *
 * Y POR QUE UN SOLO: dos reproductores del mismo trabajo son el mismo trabajo
 * hecho dos veces (F3-09). Este comando es el del aviso, y su criterio es UNO:
 * las solicitudes PENDIENTES cuyo aviso no ha llegado.
 *
 * Y LOS TRES CASOS QUE SON TRABAJO PENDIENTE:
 *
 *  - NO HAY ACUSE: el proceso murio entre registrar la solicitud y encolar el
 *    aviso. La persona pidio el alta y no le llega nada, y no habia nada que
 *    lo recordara: el aviso se perdio en silencio;
 *  - el acuse esta PENDIENTE: el aviso se decidio y el trabajo no llego a
 *    enviarse (la cola estaba parada);
 *  - el acuse esta FALLIDO: el transporte no lo acepto.
 *
 * Y LO QUE NO ES TRABAJO PENDIENTE: un acuse `sent` (el aviso ya salio, y la
 * segunda pasada NO vuelve a enviar) ni un acuse `dead` (se agotaron los
 * intentos: no se reintenta solo, y no se pierde en silencio).
 */
class DeliverEnrollmentNoticesCommand extends Command
{
    /**
     * La firma del comando.
     */
    protected $signature = 'ops:deliver-enrollment-notices';

    /**
     * La descripcion del comando.
     */
    protected $description = 'Envia el aviso del alta a las solicitudes pendientes cuyo aviso no ha llegado: los que no tienen acuse y los que quedaron sin enviar.';

    /**
     * Reproduce el aviso pendiente y dice que paso con cada solicitud.
     */
    public function handle(EnrollmentNotice $avisos, Connection $connection): int
    {
        $solicitudes = $this->pendientes($connection);

        // Y LOS ACUSES MUERTOS SE DICEN: se agotaron los intentos, no se
        // reintentan, y el aviso no llego. Callarse seria perderlos en
        // silencio.
        $this->diceLosMuertos($connection);

        if ($solicitudes === []) {
            $this->info('No hay avisos del alta pendientes.');

            return self::SUCCESS;
        }

        $fallos = 0;

        foreach ($solicitudes as $id) {
            $acuse = $avisos->schedule($id);

            if ($acuse === null) {
                $fallos++;

                $this->warn(sprintf('Solicitud #%d: el aviso no se pudo encolar.', $id));

                continue;
            }

            // DICE LO QUE PASO: ENCOLADO, no entregado. El transporte todavia
            // no ha dicho nada, y un "entregado" aqui seria mentira.
            $this->info(sprintf('Solicitud #%d: aviso encolado.', $id));
        }

        return $fallos === 0 ? self::SUCCESS : self::FAILURE;
    }

    /**
     * Las solicitudes cuyo aviso NO ha llegado.
     *
     * @return list<int>
     */
    private function pendientes(Connection $connection): array
    {
        $ids = $this->consultaPendientes($connection)
            ->orderBy('enrollment_requests.id')
            ->pluck('enrollment_requests.id');

        return array_map(static fn ($id): int => (int) $id, $ids->all());
    }

    /**
     * La CONSULTA de lo pendiente: UN solo criterio, para que el comando no
     * pueda divergir de si mismo.
     *
     * Y EL MENSAJE ENTRA EN EL CRITERIO: este comando reproduce el aviso del
     * ALTA, y el aviso de la caducidad es otro mensaje con su propio acuse.
     */
    private function consultaPendientes(Connection $connection): Builder
    {
        return $connection->table('enrollment_requests')
            ->leftJoin('document_deliveries', function ($consulta): void {
                $consulta->on('document_deliveries.document_id', '=', 'enrollment_requests.id')
                    ->where('document_deliveries.document_type', '=', EnrollmentNotice::TIPO_DOCUMENTO)
                    ->where('document_deliveries.channel', '=', DocumentDelivery::CANAL_CORREO)
                    ->where('document_deliveries.message_type', '=', EnrollmentNotice::TIPO_MENSAJE);
            })
            ->where('enrollment_requests.status', 'pending')
            ->where(function (Builder $consulta): void {
                $consulta->whereNull('document_deliveries.id')
                    ->orWhereIn('document_deliveries.status', [
                        DocumentDelivery::ESTADO_PENDIENTE,
                        DocumentDelivery::ESTADO_FAILED,
                    ])
                    ->orWhere(function (Builder $consulta): void {
                        // El acuse EN CURSO cuyo LEASE CADUCO: el proceso
                        // murio en pleno envio.
                        $consulta->where('document_deliveries.status', DocumentDelivery::ESTADO_SENDING)
                            ->whereNotNull('document_deliveries.lease_expires_at')
                            ->where('document_deliveries.lease_expires_at', '<', now());
                    });
            });
    }

    /**
     * DICE los acuses MUERTOS: los que agotaron sus intentos.
     *
     * Y NO SE REINTENTAN: el tope de intentos es el tope, y pasarse de el
     * seria un bucle infinito contra un transporte caido. Pero NO SE PIERDEN
     * EN SILENCIO: el operador los ve, con su motivo.
     */
    private function diceLosMuertos(Connection $connection): void
    {
        $muertos = $connection->table('document_deliveries')
            ->where('document_type', EnrollmentNotice::TIPO_DOCUMENTO)
            ->where('channel', DocumentDelivery::CANAL_CORREO)
            ->where('message_type', EnrollmentNotice::TIPO_MENSAJE)
            ->where('status', DocumentDelivery::ESTADO_MUERTO)
            ->orderBy('id')
            ->get(['document_id', 'address', 'attempts', 'failure_reason']);

        if ($muertos->isEmpty()) {
            return;
        }

        $this->warn('LOS AVISOS MUERTOS (se agotaron los intentos y NO se reintentan):');

        foreach ($muertos as $muerto) {
            $this->warn(sprintf(
                '  Solicitud #%d a %s: %s',
                (int) $muerto->document_id,
                (string) $muerto->address,
                (string) $muerto->failure_reason
            ));
        }
    }
}
