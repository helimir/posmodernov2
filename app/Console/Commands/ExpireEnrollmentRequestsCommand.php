<?php

namespace App\Console\Commands;

use App\Domain\Enrollment\EnrollmentRequests;
use App\Domain\Exceptions\DomainErrorCode;
use App\Domain\Exceptions\DomainException;
use App\Support\Audit\AuditWriter;
use Illuminate\Console\Command;
use Illuminate\Database\Connection;
use Illuminate\Support\Carbon;

/**
 * El comando que CIERRA las solicitudes de alta VENCIDAS.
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
    protected $description = 'Cierra las solicitudes de alta vencidas: las pendientes cuyo plazo se vencio, y las cierra el tiempo, sin autor.';

    /**
     * Cierra las solicitudes vencidas y dice que paso con cada una.
     */
    public function handle(EnrollmentRequests $solicitudes, AuditWriter $audit, Connection $connection): int
    {
        // EL CRITERIO LO DECLARA EL DOMINIO: las PENDIENTES cuyo plazo se
        // vencio. Una solicitud que aun espera, espera; y una solicitud ya
        // decidida, se respeta.
        $vencidas = $solicitudes->expired();

        if ($vencidas === []) {
            $this->info('No hay solicitudes de alta vencidas.');

            return self::SUCCESS;
        }

        // EL PLAZO de cada una: es lo que dice cuando dejo de esperar, y es
        // lo que queda escrito con el cierre.
        $plazos = $connection->table('enrollment_requests')
            ->whereIn('id', $vencidas)
            ->pluck('expires_at', 'id');

        $cerradas = 0;
        $fallos = 0;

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

        // Y EL OPERADOR LO VE: un trabajo que cierra en silencio es un trabajo
        // que nadie puede comprobar.
        $this->info(sprintf('Se cerraron %d solicitud(es) de alta vencida(s).', $cerradas));

        return $fallos === 0 ? self::SUCCESS : self::FAILURE;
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
