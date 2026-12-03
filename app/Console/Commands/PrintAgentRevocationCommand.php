<?php

namespace App\Console\Commands;

use App\Domain\Exceptions\DomainException;
use App\Print\PrintAgentRevocation;
use App\Support\Domain\DomainErrorResolver;
use Illuminate\Console\Command;
use RuntimeException;

/**
 * El comando que REVOCA (o LEVANTA) la revocacion de un agente LAN.
 *
 * REGLA que fija este comando: *la revocacion tiene una SEGUNDA puerta*.
 *
 * La pantalla de agentes es la puerta de la revocacion, pero no la unica: este
 * comando hace lo mismo, con la misma semantica (el token NO resucita) y la
 * misma auditoria (con el sistema como actor, porque aqui no hay sesion).
 *
 * POR QUE: el que revoca puede revocar el agente de SU PROPIO terminal, y
 * entonces se queda sin agente. Si la pantalla no llega (la aplicacion esta
 * caida, la sesion se perdio, el contexto de tienda es otro), la revocacion se
 * queda puesta y el agente no vuelve. Con esta puerta, la revocacion siempre
 * tiene salida.
 *
 * Y EL AGENTE VUELVE SOLO: en cuanto la revocacion se levanta, el agente se
 * registra otra vez con su `instance_id` y recibe un token NUEVO.
 */
class PrintAgentRevocationCommand extends Command
{
    protected $signature = 'ops:print-agent-revocation
        {store : El identificador de la tienda}
        {agent : El identificador del agente}
        {--lift : Levanta la revocacion en vez de revocar}';

    protected $description = 'Revoca (o levanta la revocacion de) un agente LAN de una tienda.';

    public function __construct(private readonly PrintAgentRevocation $revocation)
    {
        parent::__construct();
    }

    /**
     * Revoca o levanta la revocacion del agente.
     *
     * REGLAS que fija este metodo:
     *
     *  1. La tienda y el agente tienen que existir: no se inventa ninguno de
     *     los dos, y un error sale con codigo distinto de cero.
     *  2. La LEVANTADA no resucita el token: el agente se registra otra vez y
     *     recibe uno nuevo.
     *  3. Los dos cambios quedan AUDITADOS, con el sistema como actor.
     */
    public function handle(): int
    {
        $storeId = filter_var($this->argument('store'), FILTER_VALIDATE_INT);
        $agentId = filter_var($this->argument('agent'), FILTER_VALIDATE_INT);

        if ($storeId === false || $storeId <= 0) {
            $this->error('El identificador de la tienda no es valido.');

            return self::FAILURE;
        }

        if ($agentId === false || $agentId <= 0) {
            $this->error('El identificador del agente no es valido.');

            return self::FAILURE;
        }

        try {
            if ($this->option('lift')) {
                $this->revocation->levantar($storeId, $agentId);

                $this->info("Se ha levantado la revocacion del agente {$agentId} de la tienda {$storeId}.");
                $this->line('El token anterior NO vuelve a la vida: el agente se registra otra vez y recibe uno nuevo.');
            } else {
                $this->revocation->revocar($storeId, $agentId);

                $this->info("Se ha revocado el agente {$agentId} de la tienda {$storeId}.");
                $this->line('El agente deja de hablar, ni con su token ni con el anterior de la ventana de gracia.');
            }
        } catch (DomainException $fallo) {
            $this->error(app(DomainErrorResolver::class)->resolve($fallo));

            return self::FAILURE;
        } catch (RuntimeException $fallo) {
            $this->error($fallo->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
