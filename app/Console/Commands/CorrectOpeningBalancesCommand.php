<?php

namespace App\Console\Commands;

use App\Domain\Accounting\OpeningBalanceCorrection;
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
 * Y EL COMANDO CORRIGE LOS DOS DESPLAZAMIENTOS: el del LIBRO (un asiento
 * nuevo con el delta) y el del ESTADO OPERATIVO (un hecho nuevo con el delta:
 * el movimiento del mini-libro del cliente). Los dos entran en la MISMA
 * transaccion: o entra el estado operativo y el libro, o no entra ninguno.
 *
 * Y `--confirm` es OBLIGATORIO para escribir: sin el, el comando dice QUE va
 * a corregir y no escribe nada. La correccion es IDEMPOTENTE (si los
 * asientos ya cuadran con la linea neta, dice que no hay nada que corregir), y
 * aun asi no se da por accidente.
 *
 * Y ESTE COMANDO NO APLICA NADA: el aplicar es otro comando
 * (`ops:apply-opening-balances`), y lo aplicado, aplicado. Este solo corrige
 * lo que ya esta aplicado.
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
        // neta, y todas las certificaciones tienen su hecho. La correccion es
        // idempotente, y esto es su idempotencia.
        if ($previo->correcciones === [] && $previo->hechos === [] && $previo->ajustes === []) {
            if ($previo->desfasadas !== []) {
                $this->line('');
                $this->error('El LIBRO cuadra, pero el ESTADO OPERATIVO no:');
                $this->diceLasDesfasadas($previo->desfasadas);

                $this->diceLasFamiliasSinAplicar($previo->familiasSinAplicar);

                return self::FAILURE;
            }

            $this->info('No hay nada que corregir: los asientos de cada familia cuadran con su linea neta, y cada certificacion tiene su hecho.');

            $this->diceLasFamiliasSinAplicar($previo->familiasSinAplicar);

            return self::SUCCESS;
        }

        $this->muestraElPlan($previo);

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

        if ($resultado->hechos !== []) {
            $this->line('');
            $this->line('Hechos del estado operativo escritos:');

            foreach ($resultado->hechos as $hecho) {
                $this->line(sprintf(
                    '  [%s] Certificacion #%s | %s | %s',
                    $hecho['kind'],
                    (string) $hecho['id'],
                    $hecho['entity_name'],
                    $hecho['quantity'] === null
                        ? 'Importe: '.$hecho['amount']
                        : 'Cantidad: '.$hecho['quantity'].' | Valor: '.$hecho['amount'],
                ));
            }
        }

        if ($resultado->ajustes !== []) {
            $this->line('');
            $this->line('Ajustes del estado operativo escritos:');

            foreach ($resultado->ajustes as $ajuste) {
                $this->line(sprintf(
                    '  [%s] Certificacion #%s | %s | Delta: %s %s',
                    $ajuste['kind'],
                    (string) $ajuste['id'],
                    $ajuste['entity_name'],
                    $this->conSigno((string) $ajuste['delta']),
                    $this->unidadDelAjuste($ajuste),
                ));
            }
        }

        // Y SE COMPRUEBA, no se supone: despues de corregir, los asientos de
        // cada familia tienen que cuadrar con su linea neta, y cada
        // certificacion tiene que tener su hecho.
        $restante = $this->corrector->preview($storeId);

        $this->line('');

        if ($restante->correcciones === [] && $restante->hechos === [] && $restante->ajustes === []) {
            if ($restante->desfasadas !== []) {
                $this->error('El LIBRO cuadra, pero el ESTADO OPERATIVO no:');
                $this->diceLasDesfasadas($restante->desfasadas);

                $this->diceLasFamiliasSinAplicar($restante->familiasSinAplicar);

                return self::FAILURE;
            }

            $this->info('Los asientos de cada familia cuadran con su linea neta y cada certificacion tiene su hecho: el desfase es CERO.');

            return self::SUCCESS;
        }

        $this->error('El desfase NO es cero: sigue habiendo algo que no cuadra con la certificacion.');

        $this->diceLasFamiliasSinAplicar($restante->familiasSinAplicar);

        return self::FAILURE;
    }

    /**
     * EL PLAN de la correccion: que hecho del estado operativo se escribe, y
     * que asiento se corrige, con que delta y de que cifra a que cifra.
     */
    private function muestraElPlan(OpeningBalanceCorrection $previo): void
    {
        if ($previo->hechos !== []) {
            $this->line('HECHOS DEL ESTADO OPERATIVO que se van a escribir:');

            foreach ($previo->hechos as $hecho) {
                $this->line(sprintf(
                    '  [%s] Certificacion #%s | %s | %s',
                    $hecho['kind'],
                    (string) $hecho['id'],
                    $hecho['entity_name'],
                    $hecho['quantity'] === null
                        ? 'Importe: '.$hecho['amount']
                        : 'Cantidad: '.$hecho['quantity'].' | Valor: '.$hecho['amount'],
                ));
            }

            $this->line('');
        }

        if ($previo->ajustes !== []) {
            $this->line('AJUSTES DEL ESTADO OPERATIVO que se van a escribir (el DELTA, con su signo):');

            foreach ($previo->ajustes as $ajuste) {
                $this->line(sprintf(
                    '  [%s] Certificacion #%s | %s | Delta: %s %s',
                    $ajuste['kind'],
                    (string) $ajuste['id'],
                    $ajuste['entity_name'],
                    $this->conSigno((string) $ajuste['delta']),
                    $this->unidadDelAjuste($ajuste),
                ));
            }

            $this->line('');
        }

        if ($previo->correcciones === []) {
            return;
        }

        $this->line('Correcciones a escribir:');

        foreach ($previo->correcciones as $correccion) {
            $this->line(sprintf(
                '  [%s] Corrige el asiento #%s | Delta: %s | El total de la familia pasa de %s a %s',
                $correccion['familia'],
                (string) $correccion['entry_id'],
                $this->conSigno($correccion['delta']),
                $correccion['total'],
                $correccion['neto'],
            ));
        }

        $this->line('');
        $this->line('Los hechos y las correcciones se escriben en la MISMA transaccion: o entra el estado');
        $this->line('operativo y el libro, o no entra ninguno.');
    }

    /**
     * LAS CERTIFICACIONES QUE SIGUEN DESFASADAS: el libro cuadra, pero el
     * estado operativo no.
     *
     * REGLA que fija este metodo: *el estado operativo que no se puede
     * corregir se DICE*. Y LO QUE NO SE PUEDE CORREGIR SE DICE CON SU MOTIVO:
     * el lote de apertura no se puede rebajar (un lote es lo que entro en el
     * almacen, y rebajarlo es un consumo de correccion, y el consumo es del
     * FIFO: lo que BAJA se consume), y lo que SUBE, o lo que cambia de VALOR
     * sin cambiar de unidades, todavia no tiene camino.
     *
     * @param  list<array<string, mixed>>  $desfasadas
     */
    private function diceLasDesfasadas(array $desfasadas): void
    {
        foreach ($desfasadas as $certificacion) {
            $this->line(sprintf(
                '  [%s] Certificacion #%s | %s | El ACTA dice %s y el estado operativo dice %s',
                $certificacion['kind'],
                (string) $certificacion['id'],
                $certificacion['entity_name'],
                $certificacion['quantity'] === null
                    ? 'importe '.$certificacion['amount']
                    : 'cantidad '.$certificacion['quantity'].' y valor '.$certificacion['amount'],
                $certificacion['hecho_cantidad'] === null
                    ? 'nada'
                    : 'cantidad '.$certificacion['hecho_cantidad'].' y valor '.$certificacion['hecho_valor'],
            ));
        }

        $this->line('');
        $this->line('  Un lote de apertura NO se puede rebajar (un lote es lo que entro en el almacen, y rebajarlo es');
        $this->line('  un consumo de correccion, y el consumo es del FIFO): lo que BAJA se CONSUME, con su traza,');
        $this->line('  y lo que SUBE, o lo que cambia de VALOR sin cambiar de unidades, todavia NO se puede corregir.');
    }

    /**
     * LAS FAMILIAS SIN ASIENTO DE APERTURA: la tienda no esta aplicada para
     * ellas, y eso lo hace el aplicador.
     *
     * @param  list<string>  $familias
     */
    private function diceLasFamiliasSinAplicar(array $familias): void
    {
        if ($familias === []) {
            return;
        }

        $this->line('');
        $this->line('Familias SIN ASIENTO DE APERTURA: la tienda no esta aplicada para ellas, y sus');
        $this->line('certificaciones no se pueden corregir aqui (el aplicador escribe el hecho y el');
        $this->line('asiento en su propia transaccion):');

        foreach (array_unique($familias) as $familia) {
            $this->line(sprintf(
                '  [%s] Aplica primero: php artisan ops:apply-opening-balances --store=%s --confirm',
                $familia,
                (string) $this->option('store'),
            ));
        }
    }

    /**
     * La UNIDAD del delta de un ajuste: el del stock son UNIDADES (lo que se
     * consume del almacen), y el de las otras familias es un IMPORTE (el delta
     * del mini-libro).
     *
     * REGLA que fija este metodo: *un numero sin unidad no dice lo que es*.
     *
     * @param  array<string, mixed>  $ajuste
     */
    private function unidadDelAjuste(array $ajuste): string
    {
        return (string) ($ajuste['unidad'] ?? 'importe');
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
