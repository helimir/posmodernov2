<?php

namespace App\Console\Commands;

use App\Domain\Delivery\DocumentDelivery;
use App\Domain\Enrollment\EnrollmentExpiryNotice;
use App\Domain\Enrollment\EnrollmentRequests;
use App\Domain\Exceptions\DomainErrorCode;
use App\Domain\Exceptions\DomainException;
use App\Support\Audit\AuditWriter;
use Illuminate\Console\Command;
use Illuminate\Database\Connection;
use Illuminate\Support\Carbon;

/**
 * El comando que CIERRA las solicitudes de alta VENCIDAS, y AVISA de la
 * caducidad.
 *
 * REGLA que fija este comando: *una solicitud vencida se CIERRA sola, y la
 * cierra el TIEMPO*.
 *
 * Y POR QUE UN COMANDO: el dominio dice que una solicitud espera treinta
 * dias (`DIAS_PARA_APROBAR`) y que pasado ese plazo ya no espera a nadie,
 * pero sin un trabajo programado que la cierre la solicitud se queda en la
 * base de datos PARA SIEMPRE: la cola del administrador la ESCONDE (una
 * vencida no se puede aprobar) y nadie la cierra. Una peticion que se pierde
 * es una peticion que nadie puede defender despues.
 *
 * Y LA CIERRA SIN AUTOR: su `decided_by` queda en `null` y su motivo en
 * `null`, porque no fue una persona quien la rechazo: la cerro el tiempo. Un
 * motivo inventado es una mentira con fecha. Y POR ESO EL ACTOR DE LA
 * AUDITORIA va en `null` tambien: no lo decidio nadie.
 *
 * Y ES IDEMPOTENTE: el plan corre cada cinco minutos y dos ejecuciones
 * pueden solaparse. Cerrar una solicitud YA CERRADA no es un fallo: es una
 * solicitud que ya esta cerrada, y su hecho ya esta escrito.
 *
 * Y EL AVISO DE LA CADUCIDAD va aqui, en el MISMO trabajo: el aviso del alta
 * (F3-73-b) le dijo a la persona que su solicitud esperaba, y sin este aviso
 * se queda en silencio cuando deja de esperar. Y SOLO SE ENCOLA: el comando
 * corre cada cinco minutos y no puede quedarse esperando un servidor de
 * correo; el correo lo manda el trabajador de la cola.
 *
 * Y EL AVISO SE MANDA UNA SOLA VEZ: el acuse (`sent`) lo dice, y una
 * solicitud cerrada no se reavisa. Y SI EL CORREO FALLA, EL CIERRE NO SE
 * DESHACE: el cierre es un hecho, y el fallo del aviso queda en el acuse.
 */
class ExpireEnrollmentRequestsCommand extends Command
{
    /**
     * La ACCION de la auditoria: una solicitud se ha cerrado por caducidad.
     */
    private const ACCION = 'enrollment.expired';

    /**
     * La ENTIDAD de la auditoria: la solicitud de alta.
     */
    private const ENTIDAD = 'enrollment_request';

    /**
     * La firma del comando.
     */
    protected $signature = 'ops:expire-enrollment-requests';

    /**
     * La descripcion del comando.
     */
    protected $description = 'Cierra las solicitudes de alta vencidas: las pendientes cuyo plazo se vencio, y las cierra el tiempo, sin autor. Y avisa a quien las pidio de que caducaron.';

    /**
     * Cierra las solicitudes vencidas y dice que paso con cada una.
     */
    public function handle(
        EnrollmentRequests $solicitudes,
        EnrollmentExpiryNotice $avisos,
        AuditWriter $audit,
        Connection $connection,
    ): int {
        // EL CRITERIO LO DECLARA EL DOMINIO: las PENDIENTES cuyo plazo se
        // vencio. Una solicitud que aun espera, espera; y una solicitud ya
        // decidida, se respeta.
        $vencidas = $solicitudes->expired();

        $cerradas = 0;
        $fallos = 0;

        if ($vencidas !== []) {
            // EL PLAZO de cada una: es lo que dice cuando dejo de esperar, y
            // es lo que queda escrito con el cierre.
            $plazos = $connection->table('enrollment_requests')
                ->whereIn('id', $vencidas)
                ->pluck('expires_at', 'id');

            foreach ($vencidas as $id) {
                try {
                    $solicitudes->expire($id);
                } catch (DomainException $fallo) {
                    // YA ESTA CERRADA: otra ejecucion del plan se solapo con esta
                    // (o un administrador la decidio), y una solicitud cerrada no
                    // es un fallo: es un hecho que ya paso.
                    if ($fallo->errorCode() === DomainErrorCode::ENROLLMENT_ALREADY_DECIDED) {
                        $this->line(sprintf('Solicitud #%d: ya estaba cerrada.', $id));

                        continue;
                    }

                    $fallos++;

                    $this->warn(sprintf(
                        'Solicitud #%d: no se pudo cerrar por caducidad — %s',
                        $id,
                        $fallo->errorCode()
                    ));

                    continue;
                }

                $cerradas++;

                // EL CIERRE ES UN HECHO Y VA ESCRITO: con SU ACCION y SIN
                // ACTOR, porque no lo decidio nadie: la cerro el tiempo.
                $audit->record(
                    self::ACCION,
                    self::ENTIDAD,
                    $id,
                    ['expires_at' => $this->plazoDe($plazos[$id] ?? null)],
                    null,
                    null,
                    null,
                );

                $this->info(sprintf('Solicitud #%d: caducada (la cerro el tiempo, sin autor).', $id));
            }

            // Y EL OPERADOR LO VE: un trabajo que cierra en silencio es un
            // trabajo que nadie puede comprobar.
            $this->info(sprintf('Se cerraron %d solicitud(es) de alta vencida(s).', $cerradas));
        } else {
            $this->info('No hay solicitudes de alta vencidas.');
        }

        // Y EL AVISO: a quien la cerro el tiempo hay que decirle que caduco.
        // Va aqui (y no en un comando aparte) porque es el MISMO trabajo: el
        // cierre y el aviso que lo cuenta.
        $fallos = $fallos + $this->avisaLasCaducadas($solicitudes, $avisos, $connection);

        return $fallos === 0 ? self::SUCCESS : self::FAILURE;
    }

    /**
     * AVISA de la caducidad a quien pidio el alta, y dice que paso.
     *
     * Y LAS CANDIDATAS SON LAS QUE CERRO EL TIEMPO: el criterio lo declara
     * el dominio. Y DE ESAS, LAS QUE SU AVISO NO HA LLEGADO: el acuse lo
     * dice, y un acuse `sent` (ya llego) o `dead` (se agotaron los intentos)
     * NO se repiten.
     *
     * Y ESTO TAMBIEN ES EL REPRODUCTOR: el aviso que se decidio y no llego
     * a la cola, o el que fallo el transporte, se vuelve a encolar aqui. El
     * hueco del proceso muerto (una solicitud cerrada y sin aviso) se cierra
     * en la siguiente pasada.
     *
     * @return int Los fallos del aviso (los que no se pudieron encolar).
     */
    private function avisaLasCaducadas(
        EnrollmentRequests $solicitudes,
        EnrollmentExpiryNotice $avisos,
        Connection $connection,
    ): int {
        // Y LOS ACUSES MUERTOS SE DICEN: se agotaron los intentos, no se
        // reintentan, y el aviso no llego. Callarse seria perderlos en
        // silencio.
        $this->diceLosMuertos($connection);

        $ids = $solicitudes->cerradasPorCaducidad();

        if ($ids === []) {
            return 0;
        }

        // LAS QUE YA LLEGARON (o que se quedaron sin reintento): no se
        // repiten. Una solicitud cerrada no se reavisa.
        //
        // Y LA CONSULTA NO LLEVA LA LISTA DENTRO: las cerradas por el tiempo
        // se acumulan (nada las purga), y una lista de ids dentro del `IN`
        // creceria sin limite. La consulta va por los acuses, que tienen
        // indice, y la resta se hace en memoria.
        $yaAvisadas = $connection->table('document_deliveries')
            ->where('document_type', EnrollmentExpiryNotice::TIPO_DOCUMENTO)
            ->where('channel', DocumentDelivery::CANAL_CORREO)
            ->where('message_type', EnrollmentExpiryNotice::TIPO_MENSAJE)
            ->whereIn('status', [DocumentDelivery::ESTADO_SENT, DocumentDelivery::ESTADO_MUERTO])
            ->pluck('document_id')
            ->all();

        $pendientes = array_diff($ids, array_map('intval', $yaAvisadas));

        $fallos = 0;

        foreach ($pendientes as $id) {
            $acuse = $avisos->schedule($id);

            if ($acuse === null) {
                $fallos++;

                $this->warn(sprintf('Solicitud #%d: el aviso de la caducidad no se pudo encolar.', $id));

                continue;
            }

            // DICE LO QUE PASO: ENCOLADO, no entregado. El transporte todavia
            // no ha dicho nada, y un "entregado" aqui seria mentira.
            $this->info(sprintf('Solicitud #%d: aviso de la caducidad encolado.', $id));
        }

        return $fallos;
    }

    /**
     * DICE los acuses MUERTOS del aviso de la caducidad: los que agotaron sus
     * intentos.
     *
     * Y NO SE REINTENTAN: el tope de intentos es el tope, y pasarse de el
     * seria un bucle infinito contra un transporte caido. Pero NO SE PIERDEN
     * EN SILENCIO: el operador los ve, con su motivo.
     */
    private function diceLosMuertos(Connection $connection): void
    {
        $muertos = $connection->table('document_deliveries')
            ->where('document_type', EnrollmentExpiryNotice::TIPO_DOCUMENTO)
            ->where('channel', DocumentDelivery::CANAL_CORREO)
            ->where('message_type', EnrollmentExpiryNotice::TIPO_MENSAJE)
            ->where('status', DocumentDelivery::ESTADO_MUERTO)
            ->orderBy('id')
            ->get(['document_id', 'address', 'attempts', 'failure_reason']);

        if ($muertos->isEmpty()) {
            return;
        }

        $this->warn('LOS AVISOS DE LA CADUCIDAD MUERTOS (se agotaron los intentos y NO se reintentan):');

        foreach ($muertos as $muerto) {
            $this->warn(sprintf(
                '  Solicitud #%d a %s: %s',
                (int) $muerto->document_id,
                (string) $muerto->address,
                (string) $muerto->failure_reason
            ));
        }
    }

    /**
     * El PLAZO de una solicitud, en ISO 8601: cuando dejo de esperar.
     */
    private function plazoDe(mixed $plazo): ?string
    {
        if ($plazo === null) {
            return null;
        }

        return Carbon::parse((string) $plazo)->toIso8601String();
    }
}
