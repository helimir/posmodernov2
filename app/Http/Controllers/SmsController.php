<?php

namespace App\Http\Controllers;

use App\Domain\Exceptions\DomainErrorCode;
use App\Domain\Exceptions\DomainException;
use App\Domain\Sms\SmsOutbox;
use App\Domain\Sms\SmsPlantilla;
use App\Domain\Sms\SmsProviderResolver;
use App\Domain\Sms\SmsStatus;
use App\Domain\Sms\SmsTransports;
use App\Jobs\DispatchSms;
use DateTimeImmutable;
use Illuminate\Database\Connection;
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
class SmsController extends StoreContextController
{
    public function __construct(
        Connection $connection,
        private SmsProviderResolver $resolver,
        private SmsOutbox $outbox,
        private SmsPlantilla $plantillas,
    ) {
        parent::__construct($connection);
    }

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
     * MANDA un SMS a un cliente: compone el texto y lo encola.
     *
     * Y EL TEXTO SE COMPONE AQUI, con los datos de QUIEN lo recibe: el nombre
     * y el numero son de la persona ✓, y lo demas (el texto libre de una
     * campana ✓) lo dice la peticion ✓. Y si a la plantilla le falta un dato,
     * el dominio lo dice (el mensaje sale entero o no sale).
     *
     * Y ENCOLAR NO ES ENVIAR: la fila queda en espera y la manda el trabajo de
     * la cola. La pantalla no espera a Twilio ✗ (un mostrador que espera a un
     * tercero es un mostrador que se cuelga cuando el tercero se cae).
     *
     * Y EL DINERO NO SE MUEVE: un SMS no es una venta (no hay factura, ni
     * documento fiscal, ni stock, ni se toca la caja).
     *
     * @throws DomainException Cuando el cliente no tiene numero, la plantilla
     *                         no existe o le falta un dato.
     */
    public function enviar(Request $request): JsonResponse
    {
        $datos = $request->all();

        $error = $this->validarEnvio($datos);

        if ($error !== null) {
            return response()->json(['errorMsg' => $error], 422);
        }

        try {
            $tienda = $this->contexto($request)->store();

            $cliente = $this->connection->table('customers')
                ->join('customer_stores', 'customer_stores.customer_id', '=', 'customers.id')
                ->where('customers.id', (int) $datos['customer_id'])
                ->where('customers.is_active', true)
                ->where('customer_stores.store_id', (int) $tienda->id)
                ->where('customer_stores.status', 'active')
                ->first();

            if ($cliente === null) {
                throw new DomainException(DomainErrorCode::SMS_CLIENTE_INEXISTENTE, [
                    'customer' => (int) $datos['customer_id'],
                ]);
            }

            $numero = trim((string) ($cliente->mobile ?? ''));

            if ($numero === '') {
                throw new DomainException(DomainErrorCode::SMS_SIN_NUMERO);
            }

            $plantilla = $this->plantillas->plantilla((string) $datos['template']);

            $texto = $this->plantillas->componer((string) $plantilla->body, array_merge(
                $this->plantillas->datosDe((string) $cliente->name, $numero),
                $this->datosExtra($datos)
            ));

            $id = $this->outbox->encolar(
                numero: $numero,
                cuerpo: $texto,
                nombre: (string) $cliente->name,
                transporte: isset($datos['transport']) ? (string) $datos['transport'] : null,
                plantillaId: (int) $plantilla->id,
                tiendaId: (int) $tienda->id,
                programadoPara: $this->programadoPara($datos)
            );

            return response()->json(['id' => $id], 201);
        } catch (DomainException $fallo) {
            // El fallo del dominio se enseña con SU mensaje: el del catalogo,
            // con los parametros.
            return $this->falloDelDominio($fallo);
        }
    }

    /**
     * LA VALIDACION de la peticion, o `null` si esta bien.
     *
     * Y EL TEXTO EXTRA es un mapa: los marcadores de la plantilla que no son
     * de la persona (el texto libre de una campana ✓).
     */
    private function validarEnvio(array $datos): ?string
    {
        $validador = Validator::make($datos, [
            'customer_id' => ['required', 'integer', 'min:1'],
            'template' => ['required', 'string', 'max:128'],
            'transport' => ['nullable', 'string', 'max:50'],
            'data' => ['nullable', 'array'],
            'scheduled_at' => ['nullable', 'date'],
        ]);

        if ($validador->fails()) {
            return (string) $validador->errors()->first();
        }

        return null;
    }

    /**
     * Los DATOS EXTRA de la plantilla: los marcadores que no son de la persona.
     *
     * @return array<string, string>
     */
    private function datosExtra(array $datos): array
    {
        $extra = [];

        foreach (($datos['data'] ?? []) as $nombre => $valor) {
            if (is_string($nombre) && is_scalar($valor)) {
                $extra[$nombre] = (string) $valor;
            }
        }

        return $extra;
    }

    /**
     * LA HORA a la que se puede enviar, o `null` si es para ahora.
     */
    private function programadoPara(array $datos): ?DateTimeImmutable
    {
        $hora = $datos['scheduled_at'] ?? null;

        if (! is_string($hora) || trim($hora) === '') {
            return null;
        }

        return new DateTimeImmutable($hora);
    }

    /**
     * EL INFORME DE LAS ENTREGAS: los mensajes, con su estado y su motivo.
     *
     * Y LA LISTA trae TODOS los mensajes de la tienda ✗ (los enviados ✗, los
     * fallidos ✗, los muertos ✗ y los que aun no han salido ✗) ✗: un envio
     * que salio es un HECHO ✗, y un envio que fallo sin verse ✗ es un envio
     * que se pierde en silencio ✗ ✗.
     *
     * Y LO QUE FILTRA es el estado ✗ (los cinco ✗) ✗.
     */
    public function mensajes(Request $request): Response
    {
        $tienda = $this->contexto($request)->store();

        $filtro = $this->filtroDeEstado($request);

        return Inertia::render('sms/messages', [
            'messages' => $this->filasDeMensajes((int) $tienda->id, $filtro),
            'statuses' => SmsStatus::filtros(),
            'filter' => $filtro,
        ]);
    }

    /**
     * REENVIA un mensaje: lo devuelve a la cola.
     *
     * Y ES UN ACTO HUMANO ✗: solo se reenvia lo que fallo o se agoto ✗, y el
     * que lo pide sabe por que ✗ ✗.
     */
    public function reenviar(Request $request, int $mensaje): JsonResponse
    {
        try {
            $this->outbox->reenviar($mensaje);
        } catch (DomainException $fallo) {
            return $this->falloDelDominio($fallo);
        }

        DispatchSms::dispatch($mensaje);

        return response()->json(['ok' => true]);
    }

    /**
     * LAS FILAS del informe: los mensajes de la tienda, con su estado.
     *
     * @return list<array<string, mixed>>
     */
    private function filasDeMensajes(int $tiendaId, string $filtro): array
    {
        $consulta = $this->connection->table('sms_messages')
            ->where('store_id', $tiendaId)
            ->orderByDesc('id');

        if ($filtro !== '') {
            $consulta->where('status', $filtro);
        }

        return $consulta->limit(200)->get()->map(fn (object $fila): array => [
            'id' => (int) $fila->id,
            'recipient_name' => $fila->recipient_name === null ? null : (string) $fila->recipient_name,
            'mobile_number' => (string) $fila->mobile_number,
            'body' => (string) $fila->body,
            'status' => (string) $fila->status,
            'sent_at' => $fila->sent_at === null ? null : (string) $fila->sent_at,
            'scheduled_at' => $fila->scheduled_at === null ? null : (string) $fila->scheduled_at,
            'attempts' => (int) $fila->attempts,
            'response' => $fila->response === null ? null : (string) $fila->response,
        ])->all();
    }

    /**
     * El FILTRO del informe: uno de los cinco estados, o ninguno.
     *
     * Y UN FILTRO QUE NO EXISTE NO ES UN FILTRO: se ignora ✗ (la lista sale
     * entera ✗) ✗.
     */
    private function filtroDeEstado(Request $request): string
    {
        $estado = (string) $request->query('status', '');

        return in_array($estado, SmsStatus::filtros(), true) ? $estado : '';
    }

    /**
     * LA PANTALLA DE ENVIO: a quien, con que plantilla y cuando.
     *
     * Y LOS DATOS QUE NECESITA son tres: los clientes de la tienda ✗ (con su
     * numero ✗), las plantillas ✗ (con su texto ✗, para ver lo que se va a
     * mandar ✗) y los transportes ✗ ✗.
     *
     * Y LA PANTALLA NO MANDA NADA: escribe la fila ✗ y sigue ✗. El envio es
     * del trabajo de la cola ✗.
     */
    public function formulario(Request $request): Response
    {
        $tienda = $this->contexto($request)->store();

        return Inertia::render('sms/send', [
            'customers' => $this->clientesDe((int) $tienda->id),
            'templates' => $this->plantillas(),
            'transports' => $this->filasDeTransportes(),
        ]);
    }

    /**
     * LOS CLIENTES de la tienda, con su numero.
     *
     * Y SOLO LOS QUE TIENEN MOVIL: un cliente sin numero no puede recibir un
     * SMS ✗, y ofrecerlo en la lista es ofrecer una opcion que falla ✗ ✗.
     *
     * @return list<array{id: int, name: string, mobile: string}>
     */
    private function clientesDe(int $tiendaId): array
    {
        return $this->connection->table('customers')
            ->join('customer_stores', 'customer_stores.customer_id', '=', 'customers.id')
            ->where('customers.is_active', true)
            ->whereNotNull('customers.mobile')
            ->where('customer_stores.store_id', $tiendaId)
            ->where('customer_stores.status', 'active')
            ->orderBy('customers.name')
            ->limit(200)
            ->get(['customers.id', 'customers.name', 'customers.mobile'])
            ->map(fn (object $fila): array => [
                'id' => (int) $fila->id,
                'name' => (string) $fila->name,
                'mobile' => (string) $fila->mobile,
            ])
            ->all();
    }

    /**
     * LAS PLANTILLAS, con su texto (para ver lo que se va a mandar).
     *
     * @return list<array{tag_name: string, type: string|null, body: string}>
     */
    private function plantillas(): array
    {
        return $this->connection->table('message_templates')
            ->orderBy('type')
            ->orderBy('tag_name')
            ->get(['tag_name', 'type', 'body'])
            ->map(fn (object $fila): array => [
                'tag_name' => (string) $fila->tag_name,
                'type' => $fila->type === null ? null : (string) $fila->type,
                'body' => (string) ($fila->body ?? ''),
            ])
            ->all();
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
