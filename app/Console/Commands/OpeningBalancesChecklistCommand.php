<?php

namespace App\Console\Commands;

use App\Domain\Accounting\OpeningBalanceChecklist;
use App\Domain\Stores\BusinessStores;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * El CHECKLIST de los cuatro saldos que hay que CERTIFICAR antes del corte
 * con el legacy.
 *
 * REGLA que fija: *el dia del corte tiene que ser MECANICO*. Este comando es
 * la hoja que se firma: dice, por tienda y por familia, cuantos saldos hay,
 * como se llama cada entidad, con que importe y con que fecha, y QUIEN lo
 * certifico y CUANDO.
 *
 * Y EL CODIGO DE SALIDA ES EL VEREDICTO: sale con codigo distinto de cero
 * mientras un saldo no este certificado, igual que el comando que bloquea el
 * arranque operativo. Los comprobantes son el codigo de salida.
 *
 * LA SALIDA `--json` ES LA EVIDENCIA: se adjunta al acta del corte y dice lo
 * mismo que la salida de texto, con las mismas cifras. En ese modo la salida
 * es UN JSON y nada mas: una evidencia con texto mezclado no se puede
 * archivar ni comparar.
 *
 * Y NO CERTIFICA NADA: la certificacion es un ACTO HUMANO, de la direccion
 * financiera del cliente. Este comando comprueba, nombra y cuenta.
 */
class OpeningBalancesChecklistCommand extends Command
{
    protected $signature = 'ops:opening-balances-checklist
                            {--json : Devuelve la evidencia del corte en JSON, y nada mas}';

    protected $description = 'Imprime el checklist de los cuatro saldos de apertura que hay que certificar antes del corte con el legacy.';

    public function __construct(private readonly OpeningBalanceChecklist $checklist)
    {
        parent::__construct();
    }

    /**
     * Imprime el checklist y dice si el corte puede hacerse.
     */
    public function handle(): int
    {
        $evidencia = $this->checklist->checklist();

        if ($this->option('json')) {
            $this->line(json_encode(
                array_merge(['generated_at' => now()->toIso8601String()], $evidencia),
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR
            ));

            return $evidencia['certified'] ? self::SUCCESS : self::FAILURE;
        }

        $this->line('Checklist de los saldos de apertura: los cuatro saldos que hay que certificar antes del corte con el legacy.');
        $this->line('');

        // Y NO SE ESCONDE: las tiendas de demostracion que no cuentan, y por
        // que. La MISMA linea que dice la puerta del arranque.
        $this->line(BusinessStores::lineaDeExclusion($evidencia['summary']['demo_excluded']));

        foreach ($evidencia['stores'] as $tienda) {
            $this->line('');
            $this->line("Tienda #{$tienda['id']}: {$tienda['name']}");

            foreach ($tienda['families'] as $familia) {
                $this->line(sprintf(
                    '  %s: %d %s (certificados: %d, pendientes: %d, sin cargar: %d)',
                    Str::upper((string) $familia['label']),
                    $familia['count'],
                    $familia['count'] === 1 ? 'saldo' : 'saldos',
                    $familia['certified'],
                    $familia['pending'],
                    $familia['missing'],
                ));

                foreach ($familia['balances'] as $saldo) {
                    $this->line('    '.$this->lineaDelSaldo($familia, $saldo));
                }
            }
        }

        $this->line('');
        $this->line(sprintf(
            'Saldos: %d | Certificados: %d | Pendientes: %d | Sin cargar: %d',
            $evidencia['summary']['balances'],
            $evidencia['summary']['certified'],
            $evidencia['summary']['pending'],
            $evidencia['summary']['missing'],
        ));

        if ($evidencia['certified']) {
            $this->info('Todos los saldos estan certificados: el corte con el legacy puede hacerse.');

            return self::SUCCESS;
        }

        $this->error('Hay saldos sin certificar: el corte con el legacy NO puede hacerse.');

        return self::FAILURE;
    }

    /**
     * La linea de un saldo: la entidad, sus cifras, la fecha del saldo y el
     * estado de la certificacion.
     *
     * EL STOCK LLEVA SUS DOS CIFRAS: la cantidad (del CONTADOR del legacy) y
     * el valor (que certify la direccion financiera del cliente, porque el
     * legacy no lo tiene). Las otras familias llevan un importe.
     *
     * @param  array<string, mixed>  $familia
     * @param  array<string, mixed>  $saldo
     */
    private function lineaDelSaldo(array $familia, array $saldo): string
    {
        $entidad = "{$familia['entity_label']}: {$saldo['entity_name']}";

        // El saldo que AUN NO ESTA CARGADO: se nombra, y no se disfraza de un
        // saldo de importe cero.
        if ($saldo['status'] === 'missing') {
            return $entidad.' | SIN SALDO CARGADO';
        }

        if ($saldo['status'] === 'certified') {
            $estado = 'Certificado por: '.$saldo['certified_by'].' el '
                .Carbon::parse((string) $saldo['certified_at'])->format('Y-m-d H:i');
        } else {
            $estado = 'PENDIENTE DE CERTIFICAR';
        }

        $cifras = ($saldo['quantity'] ?? null) === null
            ? sprintf('Importe: %s', $saldo['amount'])
            : sprintf('Cantidad: %s | Valor: %s', $saldo['quantity'], $saldo['amount']);

        return sprintf(
            '%s | %s | Fecha del saldo: %s | %s',
            $entidad,
            $cifras,
            $saldo['as_of'],
            $estado,
        );
    }
}
