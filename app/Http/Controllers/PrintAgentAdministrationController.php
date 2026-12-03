<?php

namespace App\Http\Controllers;

use App\Domain\Exceptions\DomainException;
use App\Models\Store;
use App\Print\PrintAgentDirectory;
use App\Print\PrintAgentRevocation;
use App\Support\I18n\TranslationCatalog;
use App\Support\Pos\PosContext;
use Illuminate\Database\Connection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

/**
 * La ADMINISTRACION del agente LAN: la PANTALLA, la REVOCACION y su
 * levantada.
 *
 * REGLA que fija esta clase: *la revocacion de un agente es DEFINITIVA, y
 * solo un operador la levanta*.
 *
 * `is_active` es un INTERRUPTOR: se puede apagar y volver a encender. La
 * revocacion es otra cosa: es una SENTENCE. Un agente revocado no habla
 * aunque su token sea correcto, y no se puede volver a registrar con su
 * `instance_id` hasta que alguien levante la revocacion a mano. Asi el token
 * de un agente comprometido no vuelve a la vida por accidente.
 *
 * Y TODO CAMBIO SE AUDITA: la revocacion y su levantada quedan escritas,
 * con quien lo hizo y desde donde. Un token que se revoca y luego se levanta
 * es un hecho que hay que poder revisar despues.
 *
 * Y EL AGENTE ES POR TIENDA: solo se revoca el agente de la tienda activa,
 * que es la misma que usa la caja.
 *
 * Y LA PANTALLA NO ES LA UNICA PUERTA: la revocacion y su levantada estan
 * en `PrintAgentRevocation`, que es el unico sitio donde se revocan, y la
 * CONSOLA (`ops:print-agent-revocation`) hace lo mismo. El que revoca el
 * agente de su propio terminal se queda sin agente, y con la consola siempre
 * tiene una salida (ver `PrintAgentRevocation`).
 */
final class PrintAgentAdministrationController extends Controller
{
    public function __construct(
        private readonly Connection $connection,
        private readonly PrintAgentRevocation $revocation,
        private readonly PrintAgentDirectory $directory,
    ) {}

    /**
     * La PANTALLA de los agentes de la tienda.
     *
     * EL CONTRATO de los props es el de
     * `resources/js/pages/printing/agents.tsx`:
     *
     *  - `agents`: lista de `{ id, name, instance_id, is_active, revoked,
     *    revoked_at, last_heartbeat_at, printers, capabilities,
     *    uncovered_targets }`.
     *  - `store`: la tienda activa, la misma que usa la caja.
     *
     * Y AQUI ESTA LA PUERTA DE LA REVOCACION: la revocacion y su levantada
     * ya existian por API, pero NINGUNA pantalla las llamaba, asi que una
     * revocacion no se podia levantar desde la aplicacion. Esta pantalla es
     * la que las llama, con el MISMO permiso que el resto de la administracion
     * de la impresion.
     */
    public function agents(Request $request): Response
    {
        $tienda = $this->tienda($request);

        return Inertia::render('printing/agents', [
            'agents' => $this->directory->agentes((int) $tienda->id),
            'store' => [
                'id' => (int) $tienda->id,
                'name' => (string) $tienda->name,
                'code_name' => $tienda->code_name,
            ],
        ]);
    }

    /**
     * La REVOCACION de un agente.
     *
     * A partir de aqui el agente no habla: ni con su token, ni con el token
     * anterior dentro de la ventana de gracia. La revocacion es definitiva
     * hasta que un operador la levante.
     *
     * Y NO SE REVOCA A UN AGENTE QUE NO ES DE LA TIENDA ACTIVA: el agente es
     * por tienda, y la que se revoca es la del contexto, la misma que usa la
     * caja.
     */
    public function revoke(Request $request, int $agent): JsonResponse
    {
        $agente = $this->agenteDeLaTienda($request, $agent);

        if ($agente === null) {
            return response()->json([
                'errorMsg' => app(TranslationCatalog::class)->trans('print.agent.no_existe_en_tienda'),
            ], 422);
        }

        try {
            $this->revocation->revocar(
                (int) $agente->store_id,
                (int) $agente->id,
                $request->user()?->id,
                $request->ip(),
            );
        } catch (DomainException $fallo) {
            return response()->json([
                'errorMsg' => $this->mensajeDelDominio($fallo),
            ], 422);
        } catch (RuntimeException $fallo) {
            return response()->json([
                'errorMsg' => $fallo->getMessage(),
            ], 422);
        }

        return response()->json([
            'status' => 'revoked',
            'agent_id' => (int) $agente->id,
            'revoked_at' => now()->toIso8601String(),
        ]);
    }

    /**
     * La LEVANTADA de la revocacion.
     *
     * Y NO RESUCITA EL TOKEN: al levantar la revocacion, el token que
     * hubiera queda invalidado. Si el agente se revoco porque su token pudo
     * filtrarse, levantarla no puede devolver a la vida ese token. El agente
     * se vuelve a registrar (con su `instance_id`, que ya conoce) y recibe un
     * token nuevo.
     */
    public function restore(Request $request, int $agent): JsonResponse
    {
        $agente = $this->agenteDeLaTienda($request, $agent);

        if ($agente === null) {
            return response()->json([
                'errorMsg' => app(TranslationCatalog::class)->trans('print.agent.no_existe_en_tienda'),
            ], 422);
        }

        try {
            $this->revocation->levantar(
                (int) $agente->store_id,
                (int) $agente->id,
                $request->user()?->id,
                $request->ip(),
            );
        } catch (DomainException $fallo) {
            return response()->json([
                'errorMsg' => $this->mensajeDelDominio($fallo),
            ], 422);
        } catch (RuntimeException $fallo) {
            return response()->json([
                'errorMsg' => $fallo->getMessage(),
            ], 422);
        }

        return response()->json([
            'status' => 'restored',
            'agent_id' => (int) $agente->id,
            'revoked_at' => null,
        ]);
    }

    /**
     * El AGENTE de la tienda activa, o ninguno.
     */
    private function agenteDeLaTienda(Request $request, int $agent): ?object
    {
        $tienda = $this->tienda($request);

        return $this->directory->agenteDeLaTienda((int) $tienda->id, $agent);
    }

    /**
     * La TIENDA del contexto: la misma que usa la caja.
     */
    private function tienda(Request $request): Store
    {
        $context = new PosContext($this->connection, $request->user()?->id);

        try {
            return $context->store();
        } catch (DomainException $fallo) {
            abort(409, $this->mensajeDelDominio($fallo));
        } catch (RuntimeException $fallo) {
            abort(409, $fallo->getMessage());
        }
    }
}
