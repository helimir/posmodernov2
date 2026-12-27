<?php

namespace App\Http\Controllers;

use App\Domain\Auth\PersonEnrollment;
use App\Domain\Enrollment\EnrollmentRequests;
use App\Domain\Exceptions\DomainException;
use App\Support\Audit\AuditWriter;
use Illuminate\Database\Connection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * LA COLA de las solicitudes de alta: la mesa de trabajo de quien instala
 * personas.
 *
 * REGLA que fija esta clase: *aprobar una solicitud ES dar de alta a una
 * persona*, y por eso la puerta lleva el MISMO permiso que el alta
 * (`user.create`, y no `user.update`: asignar un rol a quien ya esta es
 * SUPERVISAR, e inscribir a una persona es INSTALAR).
 *
 * Y LA APROBACION ES DE TODO O DE NADA: la persona y la decision se escriben
 * en la MISMA transaccion. Una persona instalada sin decidir su solicitud (o
 * al reves) es un hecho a medias que nadie puede defender.
 *
 * Y LA CONTRASENA LA PONE EL ADMINISTRADOR: la solicitud solo guarda un
 * nombre y un correo, y la tabla no tiene columna de contrasena. El nombre y
 * el correo los pusieron quienes pidieron el alta: el administrador pone el
 * USUARIO, la CLAVE, el ROL y el AMBITO.
 *
 * Y LAS REGLAS DEL ALTA no se repiten aqui: las lee el DOMINIO
 * (`PersonEnrollment`), que es donde las lee tambien la puerta del
 * administrador. Una regla del alta en dos sitios es una regla que se queda
 * atras.
 *
 * Y LA SOLICITUD SE DECIDE UNA VEZ: el dominio lo dice (una aprobacion o un
 * rechazo son hechos, y un hecho no se repite), y esta puerta solo traduce
 * su fallo al texto del catalogo.
 *
 * Y LA AUDITORIA la escribe la PUERTA, no el dominio: con el escritor de
 * auditoria, y con QUIEN decide.
 */
class EnrollmentAdministrationController extends Controller
{
    /**
     * La ACCION de la auditoria: una solicitud se ha aprobado.
     */
    private const ACCION_APROBACION = 'enrollment.approved';

    /**
     * La ACCION de la auditoria: una solicitud se ha rechazado.
     */
    private const ACCION_RECHAZO = 'enrollment.rejected';

    /**
     * La ENTIDAD de la auditoria: la solicitud de alta.
     */
    private const ENTIDAD = 'enrollment_request';

    public function __construct(
        private readonly Connection $connection,
        private readonly EnrollmentRequests $solicitudes,
        private readonly PersonEnrollment $personas,
        private readonly AuditWriter $audit,
    ) {}

    /**
     * LA COLA de las solicitudes PENDIENTES: las que esperan una decision.
     *
     * Y SOLO LAS PENDIENTES: una solicitud vencida ya no se puede aprobar, y
     * una decided ya no espera a nadie.
     *
     * @return array<string, mixed>
     */
    public function index(): JsonResponse
    {
        return response()->json([
            'requests' => $this->solicitudes->pending(),
        ]);
    }

    /**
     * APROBA una solicitud: instala a la persona y decide la solicitud.
     *
     * Responde 201 con `{ id, status, user_id, name, email }`: el `status` es
     * `approved`, y el `user_id` es la persona que se instalo.
     *
     * Y LA INSTALACION es la del ADMINISTRADOR (F3-71): con su rol, con su
     * ambito y con sus credenciales. Y LA DECISION va en la MISMA
     * transaccion: o las dos cosas, o ninguna.
     */
    public function approve(Request $request, int $solicitud): JsonResponse
    {
        try {
            $peticion = $this->solicitudes->find($solicitud);
        } catch (DomainException $fallo) {
            // LA SOLICITUD que no existe no se decide: y su motivo sale del
            // catalogo, como el de cualquier otro fallo del dominio.
            return $this->falloDelDominio($fallo);
        }

        // EL NOMBRE y el CORREO los pusieron quienes pidieron el alta: el
        // administrador pone el USUARIO, la CLAVE, el ROL y el AMBITO. El
        // cuerpo se completa con ellos para que las reglas del alta sean las
        // MISMAS que las de la puerta del administrador.
        $request->merge([
            'name' => $peticion['name'],
            'email' => $peticion['email'],
        ]);

        try {
            $datos = $request->validate(UserAdministrationController::reglasDeAlta());
        } catch (ValidationException $fallo) {
            return response()->json([
                'errorMsg' => UserAdministrationController::mensajeDeValidacion($fallo),
            ], 422);
        }

        $actorId = $request->user()?->id;

        try {
            $personaId = $this->connection->transaction(function () use ($datos, $solicitud, $actorId): int {
                // LA PERSONA: con su rol, con su ambito y con sus credenciales.
                $personaId = $this->personas->enroll(
                    username: (string) $datos['username'],
                    name: (string) $datos['name'],
                    email: (string) $datos['email'],
                    mobile: null,
                    password: (string) $datos['password'],
                    roleId: (int) $datos['role_id'],
                    storeIds: $datos['stores'],
                );

                // Y LA SOLICITUD, decidida en la MISMA transaccion.
                $this->solicitudes->approve(
                    $solicitud,
                    $personaId,
                    (int) $datos['role_id'],
                    $datos['stores'],
                    $actorId === null ? null : (int) $actorId,
                );

                return $personaId;
            });
        } catch (DomainException $fallo) {
            return $this->falloDelDominio($fallo);
        }

        // LAS AUDITORIAS: la persona que se instalo (un hecho con su propio
        // rastro) y la solicitud que se decidio (con QUIEN la decidio).
        $ids = array_values(array_unique(array_map('intval', $datos['stores'])));

        $this->audit->recordFor($request, 'user.created', 'user', $personaId, [
            'role_id' => (int) $datos['role_id'],
            'stores' => $ids,
            'enrollment_request_id' => $solicitud,
        ]);

        $this->audit->recordFor($request, self::ACCION_APROBACION, self::ENTIDAD, $solicitud, [
            'user_id' => $personaId,
            'role_id' => (int) $datos['role_id'],
            'stores' => $ids,
        ]);

        return response()->json([
            'id' => $solicitud,
            'status' => 'approved',
            'user_id' => $personaId,
            'name' => (string) $peticion['name'],
            'email' => (string) $peticion['email'],
        ], 201);
    }

    /**
     * RECHAZA una solicitud, con su motivo.
     *
     * Responde 200 con `{ id, status, reason }`: el `status` es `rejected`, y
     * el motivo es el que se le dio.
     *
     * Y EL RECHAZO NO INSTALA A NADIE: un "no" no es una persona. Y EXIGE UN
     * MOTIVO: el dominio lo dice (un "no" sin explicacion no le dice nada a
     * quien pidio el alta), y esta puerta solo traduce su fallo.
     */
    public function reject(Request $request, int $solicitud): JsonResponse
    {
        $motivo = trim((string) $request->input('reason', ''));

        $actorId = $request->user()?->id;

        try {
            $this->solicitudes->reject(
                $solicitud,
                $motivo,
                $actorId === null ? null : (int) $actorId,
            );
        } catch (DomainException $fallo) {
            return $this->falloDelDominio($fallo);
        }

        $this->audit->recordFor($request, self::ACCION_RECHAZO, self::ENTIDAD, $solicitud, [
            'reason' => $motivo,
        ]);

        return response()->json([
            'id' => $solicitud,
            'status' => 'rejected',
            'reason' => $motivo,
        ]);
    }
}
