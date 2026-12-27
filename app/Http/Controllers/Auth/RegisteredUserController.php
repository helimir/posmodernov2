<?php

namespace App\Http\Controllers\Auth;

use App\Domain\Enrollment\EnrollmentNotice;
use App\Domain\Enrollment\EnrollmentRequests;
use App\Domain\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Support\Audit\AuditWriter;
use App\Support\I18n\TranslationCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * EL REGISTRO PUBLICO: una SOLICITUD, no una persona.
 *
 * REGLA que fija esta clase: *quien se registra NO entra*. Antes esta puerta
 * creaba un usuario sin rol, sin tienda y sin auditoria, y ademas lo
 * autenticaba en el acto: una persona sin rol no puede hacer nada, pero una
 * persona dentro de la aplicacion puede MIRAR. Ahora la puerta deja una
 * SOLICITUD (su nombre y su correo) y la persona espera a que un administrador
 * le asigne rol, ambito y credenciales.
 *
 * Y LA PUERTA NO DECIDE: el dominio dice si la solicitud se puede registrar
 * (el nombre, el correo, y si ese correo ya esta en uso) y esta puerta solo
 * traduce su fallo al texto del catalogo.
 *
 * Y LA CONTRA SENA NO SE PIDE AQUI: la pone el administrador al aprobar. Una
 * contrasena que el publico escribe no tiene quien la defienda.
 */
class RegisteredUserController extends Controller
{
    /**
     * La ACCION de la auditoria: alguien ha pedido el alta.
     */
    private const ACCION = 'enrollment.requested';

    /**
     * La ENTIDAD de la auditoria.
     */
    private const ENTIDAD = 'enrollment_request';

    public function __construct(
        private readonly EnrollmentRequests $solicitudes,
        private readonly EnrollmentNotice $avisos,
        private readonly AuditWriter $audit,
    ) {}

    /**
     * El FORMULARIO de la solicitud.
     */
    public function create(): Response
    {
        return Inertia::render('auth/register');
    }

    /**
     * La SOLICITUD: nombre y correo. Y NADA MAS.
     *
     * Y EL MOTIVO DE UN DATO MAL PUESTO sale del CATALOGO: un texto escrito
     * aqui es un mensaje que nadie traduce y nadie revisa.
     */
    public function store(Request $request): RedirectResponse|JsonResponse
    {
        $mensaje = app(TranslationCatalog::class)->trans('auth.register.datos_invalidos');

        $datos = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|string|lowercase|email|max:255',
        ], [
            'name.required' => $mensaje,
            'email.required' => $mensaje,
            'email.email' => $mensaje,
        ]);

        try {
            $id = $this->solicitudes->create((string) $datos['name'], (string) $datos['email']);
        } catch (DomainException $fallo) {
            // EL DOMINIO DECIDE Y LA PUERTA TRADUCE: el motivo sale del
            // catalogo, con el codigo y sus parametros.
            return $this->falloDelDominio($fallo);
        }

        $this->audit->recordFor($request, self::ACCION, self::ENTIDAD, $id, [
            'name' => (string) $datos['name'],
            'email' => (string) $datos['email'],
        ]);

        // EL AVISO: la persona que pidio el alta se entera de que su
        // solicitud esta registrada y espera. Y ES UN TRABAJO EN COLA: una
        // peticion publica no puede depender de un servidor de correo. Si el
        // correo falla, la solicitud NO se deshace (ya esta registrada) y el
        // fallo queda en el acuse.
        $this->avisos->schedule($id);

        return to_route('register.pending');
    }

    /**
     * La PANTALLA de "tu solicitud espera".
     */
    public function pending(): Response
    {
        return Inertia::render('auth/register', ['pending' => true]);
    }
}
