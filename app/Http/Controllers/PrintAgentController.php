<?php

namespace App\Http\Controllers;

use App\Domain\Exceptions\DomainException;
use App\Models\PrintAgent;
use App\Models\PrintJob;
use App\Print\PrintAgentInventory;
use App\Print\PrintAgentRegistrationSecret;
use App\Print\PrintAgentToken;
use App\Print\PrintJobStateMachine;
use App\Support\Audit\AuditWriter;
use App\Support\I18n\TranslationCatalog;
use Illuminate\Database\Connection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * El CONTRATO del agente LAN (design §C.3).
 *
 * Son cinco endpoints y el agente SIEMPRE inicia la conexion: registro,
 * latido, long-poll de trabajos, resultado y rotacion del token. El
 * servidor nunca alcanza al terminal, porque el terminal esta en una LAN
 * privada, detras de un NAT (design D12).
 *
 * El agente NO interpreta el ticket: recibe los bytes ya generados y solo
 * los escribe (design D11). Por eso el trabajo viaja con su hash, y por eso
 * el resultado se puede repetir sin efecto: un resultado repetido es un
 * no-op (idempotencia).
 *
 * La TIENDA se resuelve DESDE el `agent_id` autenticado, nunca desde el
 * cuerpo: un token de la tienda A no imprime en la tienda B.
 */
final class PrintAgentController extends Controller
{
    /**
     * El plazo del lease: el tiempo que el agente tiene para imprimir antes
     * de que su trabajo vuelva a la cola.
     */
    private const LEASE_SECONDS = 60;

    /**
     * El tope del long-poll: 30 segundos (design §C.3). El agente espera
     * como mucho eso antes de volver a preguntar.
     */
    public const ESPERA_MAXIMA_SEGUNDOS = 30;

    /**
     * Como se duerme el long-poll entre Consulta y consulta.
     */
    private const INTERVALO_ESPERA_MICROSEGUNDOS = 250000;

    /**
     * Cuantos trabajos se devuelven como maximo en una lectura.
     */
    private const LIMITE_POR_LECTURA = 10;

    /**
     * Cada cuanto debe latir el agente. Es un TERCIO del umbral de
     * desconexion (`config/print.php`): 60 s de umbral, tres intervalos de
     * 20 s.
     */
    private const POLL_AFTER_MS = 20000;

    /**
     * La ACCION de la auditoria: un agente se ha registrado.
     */
    private const ACCION_REGISTRADO = 'print_agent.registered';

    /**
     * La ENTIDAD de la auditoria: el agente.
     */
    private const ENTIDAD_AGENTE = 'print_agent';

    public function __construct(
        private Connection $connection,
        private PrintJobStateMachine $stateMachine,
        private PrintAgentRegistrationSecret $secrets,
        private PrintAgentToken $tokens,
        private PrintAgentInventory $inventory,
        private AuditWriter $audit,
    ) {}

    /**
     * El REGISTRO del agente.
     *
     * El agente declara su nombre, su tienda y su `instance_id`, y el
     * servidor le devuelve su identificador y su token EN CLARO, una sola vez:
     * en la tabla solo queda el hash.
     *
     * REGLA que fija este metodo: *el `instance_id` es la UNICA clave que
     * puede reemplazar una fila; el nombre es una etiqueta y NUNCA una
     * clave*.
     *
     * El `instance_id` es el identificador ESTABLE de la INSTALACION, y es lo
     * que hace que "una instalacion es una fila": si el agente se registra con
     * un `instance_id` que ya existe en la tienda, la fila anterior se
     * REEMPLAZA (token nuevo) y el token viejo deja de valer. Asi un terminal
     * REINSTALADO no deja vivo el token anterior.
     *
     * Y LO QUE NO HAY: buscar por NOMBRE. Dos agentes con el mismo nombre en
     * la misma tienda son DOS agentes (el nombre es una etiqueta, y el
     * esquema no lo hace unico: `print_agents` no tiene indice unico sobre
     * `name`). El que se registra al lado del otro se queda AL LADO, con su
     * token, y no invalida el token de nadie.
     *
     * Y EL CONFLICTO (research §7.1): el agente que ya tiene un `agent_id` y
     * se vuelve a registrar declarando una instalacion que no es la suya dice
     * las dos cosas a la vez. El servidor NO decide cual de las dos dice la
     * verdad: lo dice (409 en el research, 422 aqui, con el `errorMsg` de
     * siempre), y no escribe nada. El `agent_id` es OPCIONAL: solo lo
     * declara el agente que ya esta registrado.
     *
     * El REGISTRO es el unico endpoint PUBLICO de la API (no hay token
     * todavia: el token es lo que el registro entrega), asi que exige el
     * SECRETO DE REGISTRO de la tienda en la cabecera `X-Registration-Secret`.
     * El interruptor `PRINT_LAN_AGENT_ENABLED` es la puerta maestra y el
     * secreto es la segunda capa: con el interruptor encendido pero sin
     * secreto, el registro sigue siendo imposible.
     */
    public function register(Request $request): JsonResponse
    {
        if ($deshabilitado = $this->deshabilitado()) {
            return $deshabilitado;
        }

        $name = trim((string) $request->input('name', ''));
        $storeId = $request->input('store_id');
        $instanceId = trim((string) $request->input('instance_id', ''));

        if ($name === '') {
            return $this->error(app(TranslationCatalog::class)->trans('print.agent.registro.sin_nombre'));
        }

        if (! is_numeric($storeId) || (int) $storeId <= 0) {
            return $this->error(app(TranslationCatalog::class)->trans('print.agent.registro.sin_tienda'));
        }

        $storeId = (int) $storeId;

        $tienda = $this->connection->table('stores')->where('id', $storeId)->first();

        if ($tienda === null) {
            return $this->error(app(TranslationCatalog::class)->trans('print.agent.registro.tienda_no_existe', [
                'store' => $storeId,
            ]));
        }

        // La SEGUNDA CAPA: el registro exige el secreto de SU tienda. Sin
        // secreto configurado la tienda NO PUEDE registrar agentes, y el
        // mensaje dice como configurarlo.
        if ($tienda->print_agent_registration_secret === null) {
            return $this->prohibido(
                app(TranslationCatalog::class)->trans('print.agent.registro.sin_secreto', [
                    'store' => $storeId,
                ])
            );
        }

        $secreto = trim((string) $request->header('X-Registration-Secret', ''));

        if (! $this->secrets->coincide($secreto, (string) $tienda->print_agent_registration_secret)) {
            return $this->prohibido(app(TranslationCatalog::class)->trans('print.agent.registro.secreto_no_coincide'));
        }

        // El `instance_id` se exige DESPUES del secreto: primero se sabe quien
        // pregunta, y despues se le dice que tiene que declarar quien es.
        if ($instanceId === '') {
            return $this->error(
                app(TranslationCatalog::class)->trans('print.agent.registro.sin_instance_id')
            );
        }

        // La fila: SOLO por `instance_id` (la instalacion). El nombre NO es una
        // clave: dos agentes con el mismo nombre en la misma tienda son dos
        // agentes, y el que llega NO pisa al otro.
        $agente = $this->connection->table('print_agents')
            ->where('store_id', $storeId)
            ->where('instance_id', $instanceId)
            ->first();

        // El CONFLICTO: el agente declara el `agent_id` que ya tenia. Si dice
        // que es el agente {id} y trae una instalacion que no es la suya, las
        // dos cosas no pueden ser verdad a la vez: el servidor no elige, lo
        // dice, y no escribe nada (research §7.1).
        if ($declarado = $this->agentIdDeclarado($request)) {
            $previo = $this->connection->table('print_agents')
                ->where('store_id', $storeId)
                ->where('id', $declarado)
                ->first();

            if ($previo === null) {
                return $this->conflicto(
                    app(TranslationCatalog::class)->trans('print.agent.registro.no_existe_en_tienda')
                );
            }

            if ((string) $previo->instance_id !== $instanceId) {
                return $this->conflicto(
                    app(TranslationCatalog::class)->trans('print.agent.registro.otra_instalacion', [
                        'agent' => $declarado,
                    ])
                );
            }
        }

        // La REVOCACION es definitiva: un agente revocado no se puede volver
        // a registrar con su `instance_id` hasta que un operador la levante.
        if ($agente !== null && $agente->revoked_at !== null) {
            return $this->prohibido(
                app(TranslationCatalog::class)->trans('print.agent.revocado', [
                    'agent' => (int) $agente->id,
                ])
            );
        }

        $token = $this->nuevoToken();
        $hash = $this->tokens->hash($token);

        if ($agente !== null) {
            // La MISMA instalacion se REEMPLAZA a si misma: el token anterior
            // muere aqui mismo. Es el reinstalado, y es lo que mata el token
            // de un terminal que se reinstalo.
            $this->connection->table('print_agents')
                ->where('id', $agente->id)
                ->update([
                    'name' => $name,
                    'instance_id' => $instanceId,
                    'token_hash' => $hash,
                    // El token anterior NO sobrevive a un reemplazo: no hay
                    // ventana de gracia para un reinstalado.
                    'token_hash_previo' => null,
                    'token_previo_valido_hasta' => null,
                    'is_active' => true,
                    'updated_at' => now(),
                ]);

            $agentId = (int) $agente->id;
            $reemplazado = true;
        } else {
            // Una instalacion NUEVA: la fila se crea AL LADO de las que ya
            // hay. El nombre puede repetirse (no es una clave) y el token de
            // los demas agentes no se toca.
            $agentId = (int) $this->connection->table('print_agents')->insertGetId([
                'store_id' => $storeId,
                'name' => $name,
                'instance_id' => $instanceId,
                'token_hash' => $hash,
                'token_hash_previo' => null,
                'token_previo_valido_hasta' => null,
                'last_heartbeat_at' => null,
                'revoked_at' => null,
                'printers' => null,
                'capabilities' => null,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $reemplazado = false;
        }

        // EL REGISTRO QUEDA AUDITADO: es el hecho que hace que un token
        // muera (cuando la instalacion se reemplaza a si misma) y es la
        // puerta por la que entra un terminal en la tienda. El actor es el
        // agente (no hay usuario de sesion en el canal del agente), pero la
        // IP si es la de verdad: de donde vino el terminal.
        $this->audit->recordFor(
            $request,
            self::ACCION_REGISTRADO,
            self::ENTIDAD_AGENTE,
            $agentId,
            [
                'name' => $name,
                'instance_id' => $instanceId,
                'store_id' => $storeId,
                // Si se REEMPLAZO, el token anterior murio aqui: el que hay
                // que poder revisar despues.
                'replaced' => $reemplazado,
            ],
            $storeId,
        );

        return response()->json([
            'status' => 'registered',
            'agent_id' => $agentId,
            'instance_id' => $instanceId,
            // Si la fila se REEMPLAZO, el servidor lo dice: el agente sabe
            // que su token anterior deja de valer.
            'replaced' => $reemplazado,
            // El token EN CLARO, una sola vez: la tabla solo guarda el hash.
            'token' => $token,
            'server_time' => now()->toIso8601String(),
            'poll_after_ms' => self::POLL_AFTER_MS,
        ], 201);
    }

    /**
     * El LATIDO del agente: dice que esta vivo, y DECLARA lo que tiene.
     *
     * El latido se guarda en un solo campo (`last_heartbeat_at`), que
     * tambien refresca el long-poll: un campo, dos puntos de refresco.
     *
     * Y el cuerpo del latido vale: el agente declara su INVENTARIO de
     * impresoras y sus CAPACIDADES, y el servidor los guarda y se los enseña.
     * Asi el desajuste entre la impresora declarada y la impresora real es
     * VISIBLE y no silencioso.
     */
    public function heartbeat(Request $request): JsonResponse
    {
        if ($deshabilitado = $this->deshabilitado()) {
            return $deshabilitado;
        }

        $agentId = $this->agentId($request);
        $storeId = $this->storeId($request);

        $agente = PrintAgent::query()->find($agentId);

        if ($agente === null) {
            return $this->error(app(TranslationCatalog::class)->trans('print.agent.no_existe'));
        }

        // El INVENTARIO y las CAPACIDADES solo se guardan si el agente los
        // DECLARA: un agente que no los declara no borra lo que habia dicho.
        if ($request->has('printers')) {
            $agente->printers = $this->inventario($request->input('printers'));
        }

        if ($request->has('capabilities')) {
            $agente->capabilities = $this->capacidades($request->input('capabilities'));
        }

        $agente->last_heartbeat_at = now();
        $agente->save();

        $inventario = $agente->printers ?? [];
        $capacidades = $agente->capabilities ?? [];

        // EL NUMERO HONESTO: los trabajos en cola que ESTE agente puede
        // tomar, ni mas ni menos. El contador y el reclamo tienen que
        // contar LO MISMO: si divergen, el agente espera trabajo que no va a
        // llegar, o toma trabajo que no le dijeron.
        $pendientes = $this->trabajosReclamables($storeId);

        return response()->json([
            'status' => 'ok',
            'pending_jobs' => count($pendientes),
            'poll_after_ms' => self::POLL_AFTER_MS,
            'server_time' => now()->toIso8601String(),
            // Lo que el servidor tiene guardado del agente: el agente ve su
            // propio inventario y sus propias capacidades.
            'printers' => $inventario,
            'capabilities' => $capacidades,
            // Los AVISOS: los destinos de la tienda que este inventario NO
            // cubre. NO son un rechazo: una impresora puede estar apagada en
            // ese momento, y rechazarlo seria perder un ticket que si se
            // puede imprimir.
            'warnings' => $this->destinosNoCubiertos($storeId, $inventario),
        ]);
    }

    /**
     * El LONG-POLL de trabajos.
     *
     * Devuelve los trabajos disponibles de la TIENDA DEL AGENTE y los
     * reclama: el que se lleva el trabajo es el agente, no el servidor. Con
     * `wait=0` devuelve al instante; el tope del long-poll son 30 segundos.
     */
    public function jobs(Request $request): JsonResponse
    {
        if ($deshabilitado = $this->deshabilitado()) {
            return $deshabilitado;
        }

        $agentId = $this->agentId($request);
        $storeId = $this->storeId($request);

        $wait = min(
            self::ESPERA_MAXIMA_SEGUNDOS,
            max(0, (int) $request->query('wait', 0))
        );

        $limite = min(50, max(1, (int) $request->query('limit', self::LIMITE_POR_LECTURA)));

        $limiteDeEspera = now()->addSeconds($wait);
        $trabajos = [];

        do {
            $trabajos = $this->reclamarTrabajos($storeId, $agentId, $limite);

            if ($trabajos !== [] || $wait === 0) {
                break;
            }

            // El long-poll espera y vuelve a preguntar: la espera se acorta
            // si queda menos tiempo que el tope.
            $restante = now()->diffInSeconds($limiteDeEspera);

            if ($restante <= 0) {
                break;
            }

            usleep(min(self::INTERVALO_ESPERA_MICROSEGUNDOS, (int) ($restante * 1000000)));
        } while (now()->lt($limiteDeEspera));

        // El long-poll tambien refresca el latido.
        $this->connection->table('print_agents')
            ->where('id', $agentId)
            ->update([
                'last_heartbeat_at' => now(),
                'updated_at' => now(),
            ]);

        return response()->json([
            'jobs' => $trabajos,
            'server_time' => now()->toIso8601String(),
        ]);
    }

    /**
     * El RESULTADO que informa el agente: el ticket salio, o fallo.
     *
     * REGLA que fija este metodo: *el resultado se juzga por DE QUIEN es el
     * trabajo, y la custodia se demuestra con los bytes*.
     *
     * Un resultado REPETIDO es un no-op: no falla y no cambia el estado. El
     * agente puede perder la respuesta y reenviar el resultado sin miedo
     * (idempotencia, design §C.3). Y un resultado REENVIADO tras un lease
     * VENCIDO tampoco es un error: el lease devuelve el trabajo a la cola y le
     * quita el dueño, asi que el criterio no puede ser el estado del trabajo
     * sino la PROPIEDAD de este.
     *
     * Y LOS BYTES SON LA PRUEBA DE CUSTODIA: el agente declara el hash de lo
     * que escribio y tiene que ser el hash del trabajo. Solo el agente que
     * recibio el trabajo conoce ese hash, asi que el hash es lo que demuestra
     * que el trabajo era suyo. Por eso `payload_sha256` es OBLIGATORIO en el
     * cuerpo del resultado (research §7.1).
     */
    public function result(Request $request, int $id): JsonResponse
    {
        if ($deshabilitado = $this->deshabilitado()) {
            return $deshabilitado;
        }

        $agentId = $this->agentId($request);
        $storeId = $this->storeId($request);

        $estado = trim((string) $request->input('status', ''));

        $destino = match ($estado) {
            // El contrato dice `done`/`error`; el estado del trabajo es
            // `printed`/`failed`. Se admiten los dos nombres.
            'printed', 'done' => 'printed',
            'failed', 'error' => 'failed',
            default => null,
        };

        if ($destino === null) {
            return $this->error(app(TranslationCatalog::class)->trans('print.agent.estado_invalido', [
                'state' => $estado,
            ]));
        }

        $trabajo = PrintJob::find($id);

        if ($trabajo === null || (int) $trabajo->store_id !== $storeId) {
            return $this->error(app(TranslationCatalog::class)->trans('print.agent.trabajo_no_existe_en_tienda', [
                'job' => $id,
            ]));
        }

        // LOS BYTES: el agente declara el hash de lo que escribio. Sin el, el
        // servidor no puede distinguir "el agente que imprimio" de "un agente
        // cualquiera de la tienda".
        $sha = $request->input('payload_sha256');

        if (! is_string($sha) || trim($sha) === '') {
            return $this->error(
                app(TranslationCatalog::class)->trans('print.agent.sin_hash')
            );
        }

        if ($sha !== $trabajo->payload_sha256) {
            return $this->error(app(TranslationCatalog::class)->trans('print.agent.bytes_distintos', [
                'job' => $id,
            ]));
        }

        return $this->resolver($id, $agentId, $destino, (string) $request->input('error', ''));
    }

    /**
     * La RESOLUCION del resultado: de quien es el trabajo y que se hace con el.
     *
     * El bucle tiene DOS rondas porque hay dos carreras legitimas: la
     * entrega duplicada (dos resultados del mismo agente a la vez) y el
     * barrido de leases (que suelta el trabajo mientras se informa). En las
     * dos, la segunda ronda vuelve a leer el trabajo y decide con el estado
     * NUEVO.
     *
     * @param  int  $id  El trabajo.
     * @param  int  $agentId  El agente autenticado.
     * @param  string  $destino  `printed` o `failed`.
     * @param  string  $error  El motivo que informa el agente, si falla.
     */
    private function resolver(int $id, int $agentId, string $destino, string $error): JsonResponse
    {
        for ($ronda = 0; $ronda < 2; $ronda++) {
            $trabajo = PrintJob::find($id);

            if ($trabajo === null) {
                return $this->error(app(TranslationCatalog::class)->trans('print.agent.trabajo_no_existe', [
                    'job' => $id,
                ]));
            }

            // IDEMPOTENCIA: un trabajo TERMINADO no se toca. El agente que ya
            // informo recibe el estado actual y nada mas.
            if (in_array($trabajo->status, ['printed', 'failed'], true)) {
                return response()->json([
                    'status' => 'ok',
                    'job_status' => $trabajo->status,
                ]);
            }

            // DE QUIEN ES EL TRABAJO: la propiedad decide, no el estado.
            $dueno = $trabajo->agent_id === null ? null : (int) $trabajo->agent_id;

            if ($dueno !== null && $dueno !== $agentId) {
                return $this->error(app(TranslationCatalog::class)->trans('print.agent.trabajo_de_otro_agente', [
                    'job' => $id,
                ]));
            }

            try {
                // El trabajo NO lo tiene nadie: su lease se vencio y el barrido
                // lo devolvio a la cola. El agente que SI imprimio lo reclama
                // otra vez (la maquina de estados es la unica via) y lo cierra:
                // dejarlo en la cola seria imprimirlo otra vez.
                if ($dueno === null && $trabajo->status === 'queued') {
                    $this->stateMachine->claim($id, $agentId, self::LEASE_SECONDS);

                    $trabajo = PrintJob::find($id);
                }

                if ($trabajo !== null && $trabajo->status === 'claimed') {
                    $this->stateMachine->markPrinting($id);
                }

                if ($destino === 'printed') {
                    $this->stateMachine->markPrinted($id);
                } else {
                    $this->stateMachine->markFailed($id, $error);
                }
            } catch (DomainException $fallo) {
                $actual = PrintJob::find($id);

                if ($actual === null) {
                    return $this->error(app(TranslationCatalog::class)->trans('print.agent.trabajo_no_existe', [
                        'job' => $id,
                    ]));
                }

                if (in_array($actual->status, ['printed', 'failed'], true)) {
                    return response()->json([
                        'status' => 'ok',
                        'job_status' => $actual->status,
                    ]);
                }

                if ($actual->agent_id !== null && (int) $actual->agent_id !== $agentId) {
                    return $this->error(app(TranslationCatalog::class)->trans('print.agent.trabajo_de_otro_agente', [
                        'job' => $id,
                    ]));
                }

                if ($ronda === 0 && $actual->status === 'queued' && $actual->agent_id === null) {
                    continue;
                }

                return $this->error($this->mensajeDelDominio($fallo));
            } catch (RuntimeException $fallo) {
                // La maquina de estados decidio que el trabajo ya no esta
                // donde estaba. Se vuelve a leer y se decide con el estado
                // NUEVO.
                $actual = PrintJob::find($id);

                if ($actual === null) {
                    return $this->error(app(TranslationCatalog::class)->trans('print.agent.trabajo_no_existe', [
                        'job' => $id,
                    ]));
                }

                // El resultado YA se aplico (una entrega duplicada): un
                // resultado repetido es un no-op, no un error.
                if (in_array($actual->status, ['printed', 'failed'], true)) {
                    return response()->json([
                        'status' => 'ok',
                        'job_status' => $actual->status,
                    ]);
                }

                // Ahora lo tiene OTRO agente: no se acepta.
                if ($actual->agent_id !== null && (int) $actual->agent_id !== $agentId) {
                    return $this->error(app(TranslationCatalog::class)->trans('print.agent.trabajo_de_otro_agente', [
                        'job' => $id,
                    ]));
                }

                // El lease se solto mientras se informaba: el trabajo volvio a
                // la cola y sigue siendo NUESTRO. Se reintenta una vez.
                if ($ronda === 0 && $actual->status === 'queued' && $actual->agent_id === null) {
                    continue;
                }

                return $this->error($fallo->getMessage());
            }

            return response()->json([
                'status' => 'ok',
                'job_status' => $destino,
            ]);
        }

        return $this->error(app(TranslationCatalog::class)->trans('print.agent.trabajo_cambio', [
            'job' => $id,
        ]));
    }

    /**
     * La ROTACION del token.
     *
     * Genera un token nuevo y lo devuelve en claro. El token ANTERIOR no muere
     * en el acto: sigue valiendo hasta que se agote su VENTANA DE GRACIA
     * (`config/print.php`), para que el token nuevo le llegue al agente sin
     * dejar la caja muda mientras tanto.
     */
    public function rotate(Request $request): JsonResponse
    {
        if ($deshabilitado = $this->deshabilitado()) {
            return $deshabilitado;
        }

        $agentId = $this->agentId($request);

        // Si el cuerpo declara el token actual, tiene que ser el de la
        // cabecera.
        $actual = $request->input('current_token');

        if (is_string($actual) && $actual !== '') {
            $bearer = (string) $request->bearerToken();

            if (! hash_equals($actual, $bearer)) {
                return $this->prohibido(app(TranslationCatalog::class)->trans('print.agent.token_no_coincide'));
            }
        }

        $agente = PrintAgent::query()->find($agentId);

        if ($agente === null) {
            return $this->error(app(TranslationCatalog::class)->trans('print.agent.no_existe'));
        }

        $token = $this->nuevoToken();
        $grace = max(0, (int) config('print.token_grace_period_seconds'));
        $vence = now()->addSeconds($grace);

        $this->connection->table('print_agents')
            ->where('id', $agentId)
            ->update([
                // El hash vigente pasa a "previo" CON su fecha.
                'token_hash_previo' => $agente->token_hash,
                'token_previo_valido_hasta' => $vence,
                'token_hash' => $this->tokens->hash($token),
                'updated_at' => now(),
            ]);

        return response()->json([
            'status' => 'ok',
            'agent_id' => $agentId,
            // El token EN CLARO, una sola vez.
            'token' => $token,
            // Cuando deja de valer el token anterior.
            'token_valid_until' => $vence->toIso8601String(),
            'server_time' => now()->toIso8601String(),
        ]);
    }

    /**
     * Los TRABAJOS de la tienda que este agente puede tomar: los encolados
     * y con destino de tipo `lan_agent`.
     *
     * REGLA que fija este metodo: *el numero que se le dice al agente es el
     * numero de trabajos que ese agente puede tomar*.
     *
     * El unico trabajo que el agente toma es el de un destino `lan_agent`: el
     * `browser` no se escribe en bytes, y el `server_socket` los escribe el
     * servidor. Contarlos tambien era decirle al agente que tenia trabajo
     * que no iba a poder tomar nunca.
     *
     * Y EL INVENTARIO NO FILTRA: una impresora apagada no es un destino
     * descartado. El desajuste se AVISA (los `warnings` del latido), pero el
     * trabajo se toma igual: rechazarlo seria perder un ticket que si se
     * puede imprimir.
     *
     * @param  int|null  $limite  Cuantos se Devuelven; `null` es todos.
     * @return list<int> Los identificadores de los trabajos reclamables.
     */
    private function trabajosReclamables(int $storeId, ?int $limite = null): array
    {
        $consulta = $this->connection->table('print_jobs')
            ->join('print_targets', 'print_targets.id', '=', 'print_jobs.print_target_id')
            ->where('print_jobs.store_id', $storeId)
            ->where('print_jobs.status', 'queued')
            ->where('print_targets.transport', 'lan_agent')
            ->orderBy('print_jobs.created_at')
            ->orderBy('print_jobs.id');

        if ($limite !== null) {
            $consulta->limit($limite);
        }

        return $consulta->pluck('print_jobs.id')->all();
    }

    /**
     * El trabajo se RECLAMA con la maquina de estados, que es la unica via:
     * si otro agente lo toma primero, la maquina lo rechaza y aqui se
     * salta.
     *
     * @return list<array<string, mixed>>
     */
    private function reclamarTrabajos(int $storeId, int $agentId, int $limite): array
    {
        $ids = $this->trabajosReclamables($storeId, $limite);

        $trabajos = [];

        foreach ($ids as $id) {
            try {
                $this->stateMachine->claim((int) $id, $agentId, self::LEASE_SECONDS);
            } catch (RuntimeException) {
                // Otro agente lo toma primero: la maquina de estados decide.
                continue;
            }

            $trabajo = PrintJob::find((int) $id);

            if ($trabajo === null) {
                continue;
            }

            $trabajos[] = $this->presentar($trabajo);
        }

        return $trabajos;
    }

    /**
     * El trabajo, como lo ve el agente: los BYTES en base64 y su hash.
     *
     * @return array<string, mixed>
     */
    private function presentar(PrintJob $trabajo): array
    {
        $destino = $this->connection->table('print_targets')
            ->where('id', $trabajo->print_target_id)
            ->first();

        $impresora = $this->connection->table('printers')
            ->where('id', $destino->printer_id)
            ->first();

        return [
            'job_id' => (int) $trabajo->id,
            'target_id' => (int) $destino->id,
            'printer_key' => (string) $impresora->code,
            'payload_b64' => base64_encode((string) $trabajo->payload_bytes),
            'payload_sha256' => $trabajo->payload_sha256,
            // No hay columna de copias: un trabajo es un ticket.
            'copies' => 1,
            'charset' => (string) $destino->charset,
            'char_per_line' => (int) $destino->char_per_line,
        ];
    }

    /**
     * El INVENTARIO que declara el agente, normalizado.
     *
     * @return list<array<string, mixed>>
     */
    private function inventario(mixed $declarado): array
    {
        return $this->inventory->normalizar($declarado);
    }

    /**
     * Las CAPACIDADES que declara el agente.
     *
     * @return list<string>
     */
    private function capacidades(mixed $declarado): array
    {
        if (! is_array($declarado)) {
            return [];
        }

        $capacidades = [];

        foreach ($declarado as $capacidad) {
            if (! is_string($capacidad)) {
                continue;
            }

            $capacidad = trim($capacidad);

            if ($capacidad === '') {
                continue;
            }

            $capacidades[$capacidad] = true;
        }

        return array_keys($capacidades);
    }

    /**
     * Los DESTINOS de la tienda que el inventario del agente NO cubre.
     *
     * @param  list<array<string, mixed>>  $inventario
     * @return list<array<string, mixed>>
     */
    private function destinosNoCubiertos(int $storeId, array $inventario): array
    {
        return $this->inventory->destinosNoCubiertos($storeId, $inventario);
    }

    /**
     * El identificador del agente autenticado.
     */
    private function agentId(Request $request): int
    {
        return (int) $request->attributes->get('print_agent_id');
    }

    /**
     * El `agent_id` que DECLARA el cuerpo del registro, si declara alguno.
     *
     * Es OPCIONAL: solo lo declara el agente que ya esta registrado, y es lo
     * que permite detectar el CONFLICTO (soy el agente {id} y mi instalacion
     * es otra). Un `agent_id` que no es un numero no es un agente: se
     * ignora, y el registro sigue como un registro de instalacion nueva.
     *
     * @return int|null El identificador declarado, o `null` si no declara.
     */
    private function agentIdDeclarado(Request $request): ?int
    {
        $declarado = $request->input('agent_id');

        if ($declarado === null || $declarado === '') {
            return null;
        }

        if (! is_numeric($declarado) || (int) $declarado <= 0) {
            return null;
        }

        return (int) $declarado;
    }

    /**
     * La TIENDA del agente autenticado. Nunca la del cuerpo.
     */
    private function storeId(Request $request): int
    {
        return (int) $request->attributes->get('print_store_id');
    }

    /**
     * El token nuevo del agente: 256 bits de entropia, en hexadecimal.
     */
    private function nuevoToken(): string
    {
        return bin2hex(random_bytes(32));
    }

    /**
     * El interruptor del canal LAN: apagado hasta que el canal este
     * validado (`config/print.php`).
     */
    private function deshabilitado(): ?JsonResponse
    {
        if (filter_var(config('print.lan_agent_enabled'), FILTER_VALIDATE_BOOL)) {
            return null;
        }

        return $this->prohibido(app(TranslationCatalog::class)->trans('print.agent.canal_deshabilitado'));
    }

    private function error(string $mensaje): JsonResponse
    {
        return response()->json(['errorMsg' => $mensaje], 422);
    }

    /**
     * El CONFLICTO: el agente dice dos cosas que no pueden ser verdad a la
     * vez.
     *
     * El research (§7.1) lo responde con `409 { status: 'conflict' }`; aqui
     * viaja con el `errorMsg` de siempre (422) y con el `status: 'conflict'`
     * del research, para que el cliente .NET distinga este caso de los demas
     * errores.
     */
    private function conflicto(string $mensaje): JsonResponse
    {
        return response()->json([
            'errorMsg' => $mensaje,
            'status' => 'conflict',
        ], 422);
    }

    private function prohibido(string $mensaje): JsonResponse
    {
        return response()->json(['errorMsg' => $mensaje], 403);
    }
}
