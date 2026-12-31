<?php

namespace App\Http\Controllers;

use App\Domain\Exceptions\DomainErrorCode;
use App\Domain\Exceptions\DomainException;
use App\Domain\Sms\SmsProviderResolver;
use App\Domain\Sms\SmsTransports;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Inertia\Inertia;
use Inertia\Response;

/**
 * LA PUERTA del SMS: el catalogo de TRANSPORTES y lo que se puede hacer con
 * ellos.
 *
 * Y EL PERMISO va EN LA RUTA, no aqui: la ley es el
 * `middleware('permission:...')`, y el boton de la interfaz es una cortesia
 * (el permiso lo comprueba el servidor).
 *
 * Y LA PANTALLA NO MUESTRA NINGUN SECRETO: dice que variables necesita cada
 * transporte y si estan puestas, nunca lo que valen. Un secreto en una pantalla
 * es un secreto en un log.
 *
 * Y ESTA PUERTA NO ES LA DE LA CAJA: un SMS no es una venta (no hay
 * factura, ni documento fiscal, ni stock), y por eso tiene su propio permiso.
 */
class SmsController extends Controller
{
    public function __construct(private SmsProviderResolver $resolver) {}

    /**
     * LOS TRANSPORTES: el catalogo y el estado de cada uno.
     *
     * Y CADA UNO DICE lo que hay que saber para mandarlo: si esta ENCENDIDO,
     * si tiene IMPLEMENTACION (un transporte declarado y no implementado no
     * envia), y que VARIABLES de entorno necesita y si estan puestas.
     */
    public function transportes(Request $request): Response
    {
        return Inertia::render('sms/transports', [
            'transports' => $this->filasDeTransportes(),
        ]);
    }

    /**
     * ENCIENDE O APAGA un transporte: el interruptor del canal.
     *
     * Y ENCENDER UN TRANSPORTE NO ES CONFIGURARLO: las credenciales viven en
     * el entorno (ADR-0009), y aqui solo se mueve el interruptor. Un canal sin
     * credenciales enciende y no manda nada, y el motivo se vera en el
     * informe del primer envio.
     *
     * Y NO SE INVENTA UN TRANSPORTE: el catalogo es el de los transportes que
     * hay, y el que no esta, no esta.
     *
     * @throws DomainException Cuando el transporte no existe.
     */
    public function actualizar(Request $request, int $transport): JsonResponse
    {
        $datos = $request->all();

        $error = $this->validar($datos);

        if ($error !== null) {
            return response()->json(['errorMsg' => $error], 422);
        }

        $fila = DB::table('sms_providers')->where('id', $transport)->first();

        if ($fila === null) {
            throw new DomainException(DomainErrorCode::SMS_PROVEEDOR_INEXISTENTE, [
                'provider' => (string) $transport,
            ]);
        }

        DB::table('sms_providers')
            ->where('id', $transport)
            ->update([
                'status' => (bool) $datos['status'],
                'updated_at' => now(),
            ]);

        return response()->json(['ok' => true]);
    }

    /**
     * LAS FILAS del catalogo de transportes.
     *
     * @return list<array<string, mixed>>
     */
    private function filasDeTransportes(): array
    {
        $filas = [];

        $transportes = DB::table('sms_providers')->orderBy('sort_order')->orderBy('id')->get();

        foreach ($transportes as $fila) {
            $codigo = (string) $fila->code;

            $filas[] = [
                'id' => (int) $fila->id,
                'code' => $codigo,
                'name' => (string) $fila->name,
                'credential_env_prefix' => $fila->credential_env_prefix === null
                    ? null
                    : (string) $fila->credential_env_prefix,
                'status' => (bool) $fila->status,
                'supports_scheduling' => (bool) $fila->supports_scheduling,
                'has_implementation' => SmsTransports::tieneImplementacion($codigo),
                'credentials' => $this->resolver->credenciales((int) $fila->id),
            ];
        }

        return $filas;
    }

    /**
     * La VALIDACION de la peticion, o `null` si esta bien.
     *
     * Y EL INTERRUPTOR ES UN BOOLEANO: "encendido" y "apagado" son las dos
     * palabras del interruptor, y cualquier otra cosa no es un interruptor.
     */
    private function validar(array $datos): ?string
    {
        $validador = Validator::make($datos, [
            'status' => ['required', 'boolean'],
        ]);

        if ($validador->fails()) {
            return (string) $validador->errors()->first();
        }

        return null;
    }
}
