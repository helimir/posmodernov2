<?php

namespace App\Console\Commands;

use App\Domain\Accounting\OpeningBalanceCorrector;
use App\Domain\Exceptions\DomainException;
use App\Models\User;
use App\Support\Domain\DomainErrorResolver;
use Brick\Math\BigDecimal;
use Illuminate\Console\Command;
use Illuminate\Database\Connection;
use RuntimeException;

/**
 * La CORRECCION del desfase de los asientos de apertura: un ASIENTO NUEVO.
 *
 * REGLA que fija este comando: *un asiento es un HECHO y no se reescribe*. Si
 * despues de aplicar los saldos certificados se certifica uno mas, la linea
 * neta de la familia deja de cuadrar con los asientos de la familia, y esa
 * diferencia se corrige con OTRO asiento: el asiento de correccion, con su
 * tipo en el catalogo, con su fecha de HOY y con su MOTIVO.
 *
 * Y EL MOTIVO NO ES OPCIONAL: una correccion sin motivo es un cambio de hecho
 * sin explicacion, y el motivo queda escrito en el asiento y en la auditoria
 * de negocio.
 *
 * Y `--confirm` es OBLIGATORIO para escribir: sin el, el comando dice QUE va
 * a corregir y no escribe nada. La correccion es IDEMPOTENTE (si los
 * asientos ya cuadran con la linea neta, dice que no hay nada que corregir), y
 * aun asi no se da por accidente.
 *
 * Y ESTE COMANDO NO APLICA NADA: el aplicar es otro comando
 * (`ops:apply-opening-balances`), y lo aplicado, aplicado. Este solo corrige
 * el libro.
 */
class CorrectOpeningBalancesCommand extends Command
{
    protected $signature = 'ops:correct-opening-balances
                            {--store= : La tienda (obligatorio)}
                            {--reason= : El motivo de la correccion (obligatorio)}
                            {--by= : El id del usuario del v2 que corrige (opcional)}
                            {--confirm : Escribe la correccion. Sin esta opcion, el comando dice QUE va a corregir y no escribe nada}';

    protected $description = 'Corrige el desfase de los asientos de apertura con un ASIENTO NUEVO.';

    public function __construct(
        private readonly Connection $connection,
        private readonly OpeningBalanceCorrector $corrector,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $storeId = $this->tienda();

        if ($storeId === null) {
            return self::FAILURE;
        }

        $motivo = $this->motivo();

        if ($motivo === null) {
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

        $this->line("Correccion de los asientos de apertura de la tienda #{$storeId}: {$tienda->name}");
        $this->line('');

        $previo = $this->corrector->preview($storeId, $motivo);

        // NADA QUE CORREGIR: los asientos de cada familia cuadran con su linea
        // neta. La correccion es idempotente, y esto es su idempotencia.
        if ($previo->correcciones === []) {
            $this->info('No hay nada que corregir: los asientos de cada familia cuadran con su linea neta.');

            return self::SUCCESS;
        }

        $this->muestraElPlan($previo->correcciones);

        if (! $this->option('confirm')) {
            $this->line('');
            $this->line('SIN --confirm no se ha escrito NADA. Vuelve con --confirm para corregirlo.');

            return self::SUCCESS;
        }

        try {
            $resultado = $this->corrector->correct($storeId, $motivo, $actorId);
        } catch (DomainException $fallo) {
            $this->line('');
            $this->error('La correccion NO se ha hecho:');
            $this->line('  '.app(DomainErrorResolver::class)->resolve($fallo));

            return self::FAILURE;
        } catch (RuntimeException $fallo) {
            $this->line('');
            $this->error('La correccion NO se ha hecho:');
            $this->line('  '.$fallo->getMessage());

            return self::FAILURE;
        }

        $this->line('');
        $this->line('Correcciones escritas:');

        foreach ($resultado->correcciones as $correccion) {
            $this->line(sprintf(
                '  [%s] Asiento de correccion #%s | Delta: %s | Motivo: %s',
                $correccion['familia'],
                (string) $correccion['correction_id'],
                $this->conSigno($correccion['delta']),
                $resultado->motivo,
            ));
        }

        // Y SE COMPRUEBA, no se supone: despues de corregir, los asientos de
        // cada familia tienen que cuadrar con su linea neta.
        $restante = $this->corrector->preview($storeId);

        $this->line('');

        if ($restante->correcciones === []) {
            $this->info('Los asientos de cada familia cuadran con su linea neta: el desfase es CERO.');

            return self::SUCCESS;
        }

        $this->error('El desfase NO es cero: sigue habiendo familias que no cuadran con su linea neta.');

        return self::FAILURE;
    }

    /**
     * El PLAN de la correccion: que asiento se corrige, con que delta y de
     * que cifra a que cifra.
     *
     * @param  list<array{familia: string, entry_id: int, total: string, neto: string, delta: string}>  $correcciones
     */
    private function muestraElPlan(array $correcciones): void
    {
        $this->line('Correcciones a escribir:');

        foreach ($correcciones as $correccion) {
            $this->line(sprintf(
                '  [%s] Corrige el asiento #%s | Delta: %s | El total de la familia pasa de %s a %s',
                $correccion['familia'],
                (string) $correccion['entry_id'],
                $this->conSigno($correccion['delta']),
                $correccion['total'],
                $correccion['neto'],
            ));
        }
    }

    /**
     * El DELTA con su signo: el signo es parte de la cifra, porque el delta
     * dice en que sentido se corrige.
     */
    private function conSigno(string $delta): string
    {
        if (BigDecimal::of($delta)->isNegative()) {
            return $delta;
        }

        return '+'.$delta;
    }

    /**
     * La TIENDA del comando: sin ella no hay a quien corregir.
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
     * El MOTIVO de la correccion: obligatorio, y con texto.
     *
     * REGLA que fija este metodo: *una correccion sin motivo es un cambio de
     * hecho sin explicacion*. El motivo va al asiento y a la auditoria, y es
     * lo que separa una correccion de un error.
     */
    private function motivo(): ?string
    {
        $valor = $this->option('reason');

        if ($valor === null || trim((string) $valor) === '') {
            $this->error('La correccion necesita el MOTIVO (--reason="..."): un cambio de hecho sin explicacion no se puede defender despues.');

            return null;
        }

        return trim((string) $valor);
    }

    /**
     * QUIEN CORRIGE: opcional, pero si se dice tiene que existir.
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
