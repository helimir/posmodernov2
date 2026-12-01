<?php

namespace App\Console\Commands;

use App\Domain\Accounting\OpeningBalanceApplication;
use App\Domain\Accounting\OpeningBalanceApplier;
use App\Domain\Accounting\OpeningBalanceRequirements;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Database\Connection;
use RuntimeException;

/**
 * La APLICACION de los saldos CERTIFICADOS: el comando que lleva el acta al
 * estado operativo.
 *
 * REGLA que fija: *la firma es el ACTA, y el ACTA no es la CARGA*. Los saldos
 * certificados viven en `opening_balances`, pero el v2 se deriva de HECHOS: el
 * stock es la suma de los lotes, el credito del cliente es la suma de sus
 * movimientos y el libro contable tiene sus asientos. Este comando es el
 * camino que convierte el acta en esos hechos.
 *
 * `--confirm` es OBLIGATORIO para escribir: sin el, el comando dice QUE va a
 * aplicar y no escribe nada. La aplicacion es IDEMPOTENTE (aplicar dos veces
 * no carga el stock dos veces), pero una aplicacion no se da por accidente.
 *
 * Y EL CODIGO DE SALIDA es el veredicto de la aplicacion: cero cuando los
 * saldos certificados de la tienda estan en el estado operativo.
 */
class ApplyOpeningBalancesCommand extends Command
{
    protected $signature = 'ops:apply-opening-balances
                            {--store= : La tienda (obligatorio)}
                            {--by= : El id del usuario del v2 que aplica (opcional)}
                            {--confirm : Escribe la aplicacion. Sin esta opcion, el comando dice QUE va a aplicar y no escribe nada}';

    protected $description = 'Aplica los saldos de apertura certificados de una tienda al estado operativo.';

    public function __construct(
        private readonly Connection $connection,
        private readonly OpeningBalanceApplier $applier,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $storeId = $this->tienda();

        if ($storeId === null) {
            return self::FAILURE;
        }

        $actorId = $this->actor();

        if ($actorId === false) {
            return self::FAILURE;
        }

        $tienda = $this->connection->table('stores')->where('id', $storeId)->first(['id', 'name']);

        if ($tienda === null) {
            $this->error("La tienda {$storeId} no existe.");

            return self::FAILURE;
        }

        $this->line("Aplicacion de los saldos certificados de la tienda #{$storeId}: {$tienda->name}");
        $this->line('');

        if (! $this->option('confirm')) {
            try {
                $this->muestra($this->applier->preview($storeId));
            } catch (RuntimeException $fallo) {
                $this->line('');
                $this->error('Los saldos NO se pueden aplicar:');
                $this->line('  '.$fallo->getMessage());

                return self::FAILURE;
            }

            $this->line('');
            $this->line('SIN --confirm no se ha escrito NADA. Vuelve con --confirm para aplicarlos.');

            return self::SUCCESS;
        }

        try {
            $resultado = $this->applier->apply($storeId, $actorId);
        } catch (RuntimeException $fallo) {
            $this->line('');
            $this->error('Los saldos NO se han aplicado:');
            $this->line('  '.$fallo->getMessage());

            return self::FAILURE;
        }

        $this->muestra($resultado);

        $this->line('');
        $this->line(sprintf(
            'Aplicados: %d | Ya aplicados: %d | Sin certificar: %d | Sin camino: %d',
            count($resultado->aplicados),
            count($resultado->yaAplicados),
            count($resultado->sinCertificar),
            count($resultado->sinCamino),
        ));

        if ($resultado->asientos !== []) {
            $this->line('');
            $this->line('Asientos de apertura:');

            foreach ($resultado->asientos as $asiento) {
                $this->line(sprintf(
                    '  [%s] Asiento #%s | Importe: %s | %s',
                    $asiento['familia'],
                    $asiento['entry_id'] === null ? '-' : (string) $asiento['entry_id'],
                    $asiento['amount'],
                    $asiento['estado'] === 'ya_escrito' ? 'ya estaba escrito' : 'escrito',
                ));
            }
        }

        $this->line('');

        if ($resultado->aplicados === [] && $resultado->yaAplicados !== []) {
            $this->info('La tienda ya esta aplicada: los saldos certificados ya estan en el estado operativo.');

            return self::SUCCESS;
        }

        if ($resultado->aplicados === []) {
            $this->info('No hay saldos CERTIFICADOS que aplicar: la tienda se queda como esta.');

            return self::SUCCESS;
        }

        $this->info('Los saldos certificados ya estan en el estado operativo de la tienda.');

        return self::SUCCESS;
    }

    /**
     * Muestra el resultado de la aplicacion (o de la previsualizacion).
     *
     * @param  OpeningBalanceApplication  $resultado
     */
    private function muestra($resultado): void
    {
        if ($resultado->aplicados !== []) {
            $this->line('Saldos CERTIFICADOS que se van a aplicar ('.count($resultado->aplicados).'):');

            foreach ($resultado->aplicados as $saldo) {
                $this->line('  '.$this->lineaDelSaldo($saldo));
            }

            $this->line('');
        }

        if ($resultado->yaAplicados !== []) {
            $this->line('Saldos CERTIFICADOS que YA estan en el estado operativo ('.count($resultado->yaAplicados).'):');

            foreach ($resultado->yaAplicados as $saldo) {
                $this->line('  '.$this->lineaDelSaldo($saldo));
            }

            $this->line('');
        }

        if ($resultado->sinCertificar !== []) {
            $this->line('Saldos SIN CERTIFICAR ('.count($resultado->sinCertificar).'): no se aplican, la firma es de una persona:');

            foreach ($resultado->sinCertificar as $saldo) {
                $this->line('  '.$this->lineaDelSaldo($saldo));
            }

            $this->line('');
        }

        if ($resultado->sinCamino !== []) {
            $this->line('Saldos CERTIFICADOS SIN CAMINO al estado operativo ('.count($resultado->sinCamino).'):');

            foreach ($resultado->sinCamino as $saldo) {
                $this->line('  '.$this->lineaDelSaldo($saldo));
            }

            $this->line('  El saldo del proveedor y el de la cuenta bancaria se quedan en el acta: no hay camino al estado operativo.');
            $this->line('');
        }
    }

    /**
     * La linea de un saldo: su familia, su entidad, sus cifras y su fecha.
     *
     * @param  array<string, mixed>  $saldo
     */
    private function lineaDelSaldo(array $saldo): string
    {
        $familias = OpeningBalanceRequirements::familias();
        $entidad = $familias[$saldo['kind']]['entidad'] ?? 'Entidad';

        // El STOCK lleva DOS cifras: la cantidad (del contador) y el valor
        // (que certify el cliente). Las otras familias llevan un importe.
        $cifras = $saldo['quantity'] === null
            ? sprintf('Importe: %s', $saldo['amount'])
            : sprintf('Cantidad: %s | Valor: %s', $saldo['quantity'], $saldo['amount']);

        return sprintf(
            '[%s] %s: %s | %s | Fecha del saldo: %s',
            $saldo['kind'],
            $entidad,
            $saldo['entity_name'],
            $cifras,
            $saldo['as_of'],
        );
    }

    /**
     * La TIENDA del comando: sin ella no hay a quien aplicar.
     */
    private function tienda(): ?int
    {
        $valor = $this->option('store');

        if ($valor === null || $valor === '' || ! is_numeric($valor)) {
            $this->error('El comando necesita la TIENDA (--store=<id>).');

            return null;
        }

        return (int) $valor;
    }

    /**
     * QUIEN APLICA: opcional, pero si se dice tiene que existir.
     *
     * @return int|null|false El id, `null` si no se dice, o `false` si el id
     *                        no existe.
     */
    private function actor(): int|null|false
    {
        $valor = $this->option('by');

        if ($valor === null || $valor === '') {
            return null;
        }

        if (! is_numeric($valor)) {
            $this->error("El usuario '{$valor}' no es un id.");

            return false;
        }

        $id = (int) $valor;

        if (! User::query()->whereKey($id)->exists()) {
            $this->error("El usuario {$id} no existe.");

            return false;
        }

        return $id;
    }
}
