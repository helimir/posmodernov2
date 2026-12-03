<?php

namespace App\Console\Commands;

use App\Support\Deployment\DeploymentCheck;
use App\Support\Deployment\DeploymentReadiness;
use Illuminate\Console\Command;

/**
 * El comando que DICE si el despliegue esta listo.
 *
 * REGLA que fija: *el despliegue se comprueba con un comando, y el comando
 * NOMBRA lo que falta*.
 *
 * Y NO ES UN LISTADO DE PENDIENTES: el codigo de salida es el veredicto, como
 * en `ops:check-opening-balances`. Un comando que dice "algo va mal" sin decir
 * QUE es un comando que obliga a otra ronda de busqueda, y esta es la
 * comprobacion que se hace UNA vez, antes de encender el servicio.
 *
 * Y ES DE SOLO LECTURA: no escribe NADA. Comprobar un despliegue no puede
 * cambiar el despliegue.
 *
 * Y NO FINGE: comprueba lo que se puede comprobar desde el propio servidor
 * (los ficheros, la configuracion, la base, Redis) y de lo que solo se puede
 * saber desde fuera (el trabajador de la cola y el planificador CORRIENDO)
 * solo dice que estan CONFIGUREDADOS, y dice como se arrancan. Un comando que
 * dice "todo bien" de algo que no ha mirado es un comando que no sirve para
 * nada.
 */
class CheckDeploymentCommand extends Command
{
    protected $signature = 'ops:check-deployment';

    protected $description = 'Comprueba que el despliegue esta listo y nombra lo que falta.';

    /**
     * Comprueba el despliegue y sale con el codigo que dice el veredicto.
     */
    public function handle(DeploymentReadiness $readiness): int
    {
        $checks = $readiness->checks();

        $failed = array_values(array_filter(
            $checks,
            static fn (DeploymentCheck $check): bool => $check->failed()
        ));

        $warnings = array_values(array_filter(
            $checks,
            static fn (DeploymentCheck $check): bool => $check->warns()
        ));

        if ($failed === []) {
            $this->info(sprintf(
                'El despliegue esta listo: %d comprobaciones, 0 fallan, %d avisan.',
                count($checks),
                count($warnings)
            ));
        } else {
            $this->error(sprintf(
                'El despliegue NO esta listo: %d de %d comprobaciones fallan.',
                count($failed),
                count($checks)
            ));
        }

        $this->line('');

        foreach ($checks as $check) {
            $this->line($this->linea($check));
        }

        $this->line('');
        $this->line(sprintf(
            'Comprobaciones: %d | Fallan: %d | Avisos: %d',
            count($checks),
            count($failed),
            count($warnings)
        ));

        return $failed === [] ? self::SUCCESS : self::FAILURE;
    }

    /**
     * La LINEA de una comprobacion.
     *
     * Y EL MARCADOR: `FALLA` es lo que no esta, `AVISA` es lo que alguien
     * tiene que revisar, y `OK` es lo que esta. La columna es fija, para que
     * la lista se lea de un vistazo.
     */
    private function linea(DeploymentCheck $check): string
    {
        $marker = match ($check->status) {
            DeploymentCheck::FAILED => 'FALLA',
            DeploymentCheck::WARNING => 'AVISA',
            default => 'OK   ',
        };

        return sprintf('  %s | %s: %s', $marker, $check->label, $check->detail);
    }
}
