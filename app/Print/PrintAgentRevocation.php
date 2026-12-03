<?php

namespace App\Print;

use App\Domain\Exceptions\DomainErrorCode;
use App\Domain\Exceptions\DomainException;
use App\Support\Audit\AuditWriter;
use Illuminate\Database\Connection;
use RuntimeException;

/**
 * La REVOCACION del agente LAN: la SENTENCE y su levantada.
 *
 * REGLA que fija esta clase: *la revocacion es DEFINITIVA, la levanta un
 * operador, y no resucita el token*.
 *
 * `is_active` es un INTERRUPTOR: se puede apagar y volver a encender. La
 * revocacion es otra cosa: es una SENTENCE. Un agente revocado no habla
 * aunque su token sea correcto, y no se puede volver a registrar con su
 * `instance_id` hasta que un operador levante la revocacion. Asi el token de
 * un agente comprometido no vuelve a la vida por accidente.
 *
 * Y AL LEVANTARLA EL TOKEN NO RESUCITA: el hash que habia se replaces por un
 * hash de un secreto que NADIE conoce, para que el token invalidated no pueda
 * volver a servir para autenticarse. El agente se vuelve a registrar (con su
 * `instance_id`, que ya conoce) y recibe un token nuevo.
 *
 * Y TODO CAMBIO SE AUDITA: la revocacion y su levantada quedan escritas, con
 * quien lo hizo y desde donde.
 *
 * Y ESTA CLASE ES EL UNICO SITIO DONDE SE REVOCA: la pantalla y la CONSOLA
 * (`ops:print-agent-revocation`) llaman a los mismos dos metodos, asi que las
 * dos puertas hacen EXACTAMENTE lo mismo. La revocacion no es un callejon sin
 * salida: si la pantalla no llega (la aplicacion caida, la sesion perdida, el
 * contexto de tienda equivocado), la consola levanta lo que la pantalla
 * revoco.
 */
final readonly class PrintAgentRevocation
{
    /**
     * La ACCION de la auditoria: se ha revocado un agente.
     */
    public const ACCION_REVOCADO = 'print_agent.revoked';

    /**
     * La ACCION de la auditoria: se ha levantado la revocacion.
     */
    public const ACCION_RESTAURADO = 'print_agent.restored';

    /**
     * La ENTIDAD de la auditoria: el agente.
     */
    public const ENTIDAD_AGENTE = 'print_agent';

    public function __construct(
        private Connection $connection,
        private AuditWriter $audit,
        private PrintAgentToken $tokens,
    ) {}

    /**
     * REVOCA el agente de una tienda.
     *
     * @param  int  $storeId  La tienda a la que pertenece el agente.
     * @param  int  $agentId  El agente.
     * @param  int|null  $userId  Quien lo hizo (`null` es la consola).
     * @param  string|null  $ipAddress  Desde donde (`null` es la consola).
     *
     * @throws RuntimeException Si el agente no existe o ya esta revocado.
     */
    public function revocar(int $storeId, int $agentId, ?int $userId = null, ?string $ipAddress = null): void
    {
        $agente = $this->agente($storeId, $agentId);

        if ($agente === null) {
            throw new DomainException(DomainErrorCode::PRINT_AGENTE_INEXISTENTE, ['agent' => (int) $agentId, 'store' => (int) $storeId]);
        }

        if ($agente->revoked_at !== null) {
            throw new DomainException(DomainErrorCode::PRINT_AGENTE_YA_REVOCADO, ['agent' => (int) $agentId]);
        }

        $this->connection->table('print_agents')
            ->where('id', $agentId)
            ->update([
                'revoked_at' => now(),
                'is_active' => false,
                'updated_at' => now(),
            ]);

        $this->audit->record(
            self::ACCION_REVOCADO,
            self::ENTIDAD_AGENTE,
            $agentId,
            $this->contexto($agente),
            $userId,
            $storeId,
            $ipAddress,
        );
    }

    /**
     * LEVANTA la revocacion de un agente.
     *
     * Y NO RESUCITA EL TOKEN: al levantar la revocacion, el token que hubiera
     * queda invalidado. Si el agente se revoco porque su token pudo filtrarse,
     * levantarla no puede devolver a la vida ese token. El agente se vuelve a
     * registrar y recibe un token nuevo.
     *
     * @param  int  $storeId  La tienda a la que pertenece el agente.
     * @param  int  $agentId  El agente.
     * @param  int|null  $userId  Quien lo hizo (`null` es la consola).
     * @param  string|null  $ipAddress  Desde donde (`null` es la consola).
     *
     * @throws RuntimeException Si el agente no existe o no esta revocado.
     */
    public function levantar(int $storeId, int $agentId, ?int $userId = null, ?string $ipAddress = null): void
    {
        $agente = $this->agente($storeId, $agentId);

        if ($agente === null) {
            throw new DomainException(DomainErrorCode::PRINT_AGENTE_INEXISTENTE, ['agent' => (int) $agentId, 'store' => (int) $storeId]);
        }

        if ($agente->revoked_at === null) {
            throw new DomainException(DomainErrorCode::PRINT_AGENTE_NO_REVOCADO, ['agent' => (int) $agentId]);
        }

        // Un hash de un secreto que NADIE conoce: invalida el token sin
        // dejar un valor con el que alguien pueda autenticarse.
        $tokenMuerto = $this->tokens->hash(bin2hex(random_bytes(32)));

        $this->connection->table('print_agents')
            ->where('id', $agentId)
            ->update([
                'revoked_at' => null,
                'is_active' => true,
                'token_hash' => $tokenMuerto,
                'token_hash_previo' => null,
                'token_previo_valido_hasta' => null,
                'updated_at' => now(),
            ]);

        $this->audit->record(
            self::ACCION_RESTAURADO,
            self::ENTIDAD_AGENTE,
            $agentId,
            $this->contexto($agente),
            $userId,
            $storeId,
            $ipAddress,
        );
    }

    /**
     * El AGENTE de la tienda, o ninguno.
     */
    private function agente(int $storeId, int $agentId): ?object
    {
        return $this->connection->table('print_agents')
            ->where('id', $agentId)
            ->where('store_id', $storeId)
            ->first();
    }

    /**
     * El CONTEXTO de la auditoria: que agente se toco.
     *
     * @return array<string, mixed>
     */
    private function contexto(object $agente): array
    {
        return [
            'name' => (string) $agente->name,
            'instance_id' => $agente->instance_id === null ? null : (string) $agente->instance_id,
            'store_id' => (int) $agente->store_id,
        ];
    }
}
