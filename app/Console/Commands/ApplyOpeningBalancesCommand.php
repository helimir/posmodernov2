<?php

namespace App\Console\Commands;

use App\Domain\Accounting\OpeningBalanceApplication;
use App\Domain\Accounting\OpeningBalanceApplier;
use App\Domain\Accounting\OpeningBalanceRequirements;
use App\Domain\Exceptions\DomainException;
use App\Models\User;
use App\Support\Domain\DomainErrorResolver;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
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
 * movimientos, la deuda del proveedor es la suma de sus hechos y de los
 * movimientos de su libro, y el libro contable tiene sus asientos. Este
 * comando es el camino que convierte el acta en esos hechos.
 *
 * Y LAS CUATRO FAMILIAS tienen camino: el stock (su lote), el cliente (su
 * movimiento de apertura), el proveedor (su movimiento de apertura en el libro
 * del proveedor) y la cuenta de efectivo (su asiento, en la cuenta donde vive
 * ese dinero). El resumen por familia lo dice, y no existe el hueco de las
 * familias "sin camino".
 *
 * `--confirm` es OBLIGATORIO para escribir: sin el, el comando dice QUE va a
 * aplicar y no escribe nada. La aplicacion es IDEMPOTENTE (aplicar dos veces
 * no carga el stock dos veces), pero una aplicacion no se da por accidente.
 *
 * Y EL CODIGO DE SALIDA es el veredicto de la aplicacion: cero cuando los
 * saldos certificados de la tienda estan en el estado operativo, y DISTINTO
 * DE CERO cuando hay un asiento de apertura DESFIASADO (su importe ya no es
 * la linea neta de la familia, porque despues se certifico un saldo mas): el
 * asiento es un hecho y no se reescribe, y eso lo decide el mantenedor.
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
                $previo = $this->applier->preview($storeId);
            } catch (DomainException $fallo) {
                $this->line('');
                $this->error('Los saldos NO se pueden aplicar:');
                $this->line('  '.app(DomainErrorResolver::class)->resolve($fallo));

                return self::FAILURE;
            } catch (RuntimeException $fallo) {
                $this->line('');
                $this->error('Los saldos NO se pueden aplicar:');
                $this->line('  '.$fallo->getMessage());

                return self::FAILURE;
            }

            $this->muestra($previo);
            $this->muestraElResumen($previo);
            $this->muestraLosAsientos($previo->asientos);

            // EL DESFASE se dice en la previsualizacion tambien: el
            // mantenedor tiene que saberlo ANTES de aplicar, no despues.
            if ($this->diceLosDesfases($previo)) {
                return self::FAILURE;
            }

            $this->line('');
            $this->line('SIN --confirm no se ha escrito NADA. Vuelve con --confirm para aplicarlos.');

            return self::SUCCESS;
        }

        try {
            $resultado = $this->applier->apply($storeId, $actorId);
        } catch (DomainException $fallo) {
            $this->line('');
            $this->error('Los saldos NO se han aplicado:');
            $this->line('  '.app(DomainErrorResolver::class)->resolve($fallo));

            return self::FAILURE;
        } catch (RuntimeException $fallo) {
            $this->line('');
            $this->error('Los saldos NO se han aplicado:');
            $this->line('  '.$fallo->getMessage());

            return self::FAILURE;
        }

        $this->muestra($resultado);

        $this->line('');
        $this->muestraElResumen($resultado);

        $this->muestraLosAsientos($resultado->asientos);

        // EL DESFASE: el asiento es un HECHO y no se reescribe, pero si su
        // importe ya no es la linea neta de la familia, el estado operativo
        // tiene una cifra y el libro contable otra. Eso se DICE, y el codigo
        // de salida lo refleja: corregir un asiento es una DECISION del
        // mantenedor.
        if ($this->diceLosDesfases($resultado)) {
            return self::FAILURE;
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
     * Muestra los ASIENTOS de apertura de la tienda, con su estado.
     *
     * @param  list<array{familia: string, entry_id: int|null, amount: string, neto: string, estado: string}>  $asientos
     */
    private function muestraLosAsientos(array $asientos): void
    {
        if ($asientos === []) {
            return;
        }

        $this->line('');
        $this->line('Asientos de apertura:');

        foreach ($asientos as $asiento) {
            $this->line(sprintf(
                '  [%s] Asiento #%s | Total de la familia: %s | %s',
                $asiento['familia'],
                $asiento['entry_id'] === null ? '-' : (string) $asiento['entry_id'],
                $asiento['amount'],
                $this->estadoDelAsiento($asiento),
            ));
        }
    }

    /**
     * DICE los DESPLAZAMIENTOS, y dice si los hay.
     *
     * Y EL AVISO DISTINGUE LOS DOS: el del LIBRO CONTABLE (los asientos de la
     * familia no suman su linea neta) y el del ESTADO OPERATIVO (una
     * certificacion no tiene su hecho: el lote o el movimiento). Son dos
     * desplazamientos distintos, y quien mide tiene que mirar los lotes y los
     * mini-libros, no solo los asientos.
     *
     * Y EL AVISO DICE COMO CORREGIRLOS: un aviso que solo dice que hay un
     * desfase deja al mantenedor sin camino. El camino es el comando de
     * correccion, con su motivo, y los dos desplazamientos los corrige EL
     * MISMO comando (en la misma transaccion: o entra el estado operativo y
     * el libro, o no entra ninguno).
     */
    private function diceLosDesfases(OpeningBalanceApplication $resultado): bool
    {
        $desfasados = array_values(array_filter(
            $resultado->asientos,
            static fn (array $asiento): bool => $asiento['estado'] === 'desfasado',
        ));

        $sinHecho = $resultado->estado->sinHecho();
        $desfasadas = $resultado->estado->desfasadas();

        if ($desfasados === [] && $sinHecho === [] && $desfasadas === []) {
            return false;
        }

        $this->line('');
        $this->error('Hay DESPLAZAMIENTOS en la tienda:');

        foreach ($sinHecho as $certificacion) {
            $this->line(sprintf(
                '  [ESTADO OPERATIVO] La certificacion #%d (%s, %s) no tiene su hecho: %s. Se corrige con un HECHO NUEVO.',
                $certificacion['id'],
                $certificacion['kind'],
                $certificacion['entity_name'],
                $this->queFalta($certificacion),
            ));
        }

        if ($sinHecho !== []) {
            $this->line(sprintf(
                '  [ESTADO OPERATIVO] El desfase del estado operativo es %s: el stock que falta por vender y la deuda que falta por cobrar.',
                $resultado->estado->desfase,
            ));
        }

        foreach ($desfasadas as $certificacion) {
            $this->line(sprintf(
                '  [ESTADO OPERATIVO] La certificacion #%d (%s, %s) dice %s y su hecho dice %s: el ESTADO OPERATIVO quedo DESFASADO.',
                $certificacion['id'],
                $certificacion['kind'],
                $certificacion['entity_name'],
                $this->cifrasDeLaCertificacion($certificacion),
                $this->cifrasDelHecho($certificacion),
            ));

            foreach ($this->porQueEstaDesfasado($certificacion) as $linea) {
                $this->line('                 '.$linea);
            }
        }

        foreach ($desfasados as $asiento) {
            $this->line(sprintf(
                '  [LIBRO] Los asientos de la familia #%s suman %s y la linea neta de la familia es %s. Se corrige con un ASIENTO NUEVO, con el delta.',
                $asiento['entry_id'] === null ? '-' : (string) $asiento['entry_id'],
                $asiento['amount'],
                $asiento['neto'],
            ));
        }

        foreach ($desfasados as $asiento) {
            $this->line(sprintf(
                '  [LIBRO] El desfase del libro de la familia "%s" es %s.',
                $asiento['familia'],
                $this->deltaDelLibro($asiento),
            ));
        }

        $this->line('');
        $this->line('  El HECHO es un hecho y no se reescribe, y el ASIENTO es un hecho y no se reescribe:');
        $this->line('  lo que falta es un HECHO NUEVO (el lote o el movimiento de la certificacion) y un');
        $this->line('  ASIENTO NUEVO (con el delta). Los dos los corrige el MISMO comando, y los dos entran');
        $this->line('  en la MISMA transaccion: o entra el estado operativo y el libro, o no entra ninguno.');
        $this->line('');
        $this->line('    php artisan ops:correct-opening-balances --store='.$this->tiendaDelAviso().' --reason="<motivo>" --confirm');

        return true;
    }

    /**
     * POR QUE ESTA DESFASADA una certificacion, y como se corrige.
     *
     * Y EL POR QUE ES EL DE LA FAMILIA: una cifra que esta en el acta y no en
     * los lotes es un stock que no se puede vender, y una que esta en el acta y
     * no en el mini-libro del cliente es una deuda que no se puede cobrar. Y el
     * camino es el de la familia: el mini-libro admite un delta (un hecho
     * nuevo), y el lote no (un lote solo puede sumar).
     *
     * @param  array<string, mixed>  $certificacion
     * @return list<string>
     */
    private function porQueEstaDesfasado(array $certificacion): array
    {
        return match ($certificacion['kind']) {
            'customer_balance' => [
                'Una cifra que esta en el acta y no en el mini-libro del cliente es una deuda que no se puede cobrar.',
                'Se corrige con un HECHO NUEVO (el delta del mini-libro, con su signo) y un ASIENTO NUEVO (con el delta),',
                'en la MISMA transaccion. El hecho que ya existe NO se reescribe: un hecho es un hecho.',
            ],
            'stock' => [
                'Una cifra que esta en el acta y no en los lotes es un stock que no se puede vender.',
                'Un lote de apertura NO se puede rebajar (un lote es lo que entro en el almacen, y rebajarlo es un consumo',
                'de correccion, y el consumo es del FIFO): lo que BAJA se CONSUME, y su delta va con el ASIENTO NUEVO.',
            ],
            'supplier_balance' => [
                'Una cifra que esta en el acta y no en el libro del proveedor es una deuda que no se puede pagar.',
                'Se corrige con un HECHO NUEVO (el delta del libro del proveedor, con su signo) y un ASIENTO NUEVO (con el delta),',
                'en la MISMA transaccion. El hecho que ya existe NO se reescribe: un hecho es un hecho.',
            ],
            default => [
                'Una cifra que esta en el acta y no en el estado operativo es una cifra que no se puede cobrar.',
                'Se corrige con un HECHO NUEVO (el delta) y un ASIENTO NUEVO (con el delta), en la MISMA transaccion.',
            ],
        };
    }

    /**
     * LO QUE LE FALTA a una certificacion: su lote o su movimiento.
     *
     * @param  array<string, mixed>  $certificacion
     */
    private function queFalta(array $certificacion): string
    {
        return match ($certificacion['kind']) {
            'stock' => 'el lote de apertura no existe',
            'customer_balance' => 'el movimiento de apertura del mini-libro del cliente no existe',
            'supplier_balance' => 'el movimiento de apertura del libro del proveedor no existe',
            default => 'el hecho no existe',
        };
    }

    /**
     * LAS CIFRAS de una certificacion, como las ve quien lee la salida.
     *
     * @param  array<string, mixed>  $certificacion
     */
    private function cifrasDeLaCertificacion(array $certificacion): string
    {
        if ($certificacion['quantity'] === null) {
            return 'importe '.$certificacion['amount'];
        }

        return 'cantidad '.$certificacion['quantity'].' y valor '.$certificacion['amount'];
    }

    /**
     * LAS CIFRAS del hecho de una certificacion.
     *
     * @param  array<string, mixed>  $certificacion
     */
    private function cifrasDelHecho(array $certificacion): string
    {
        if ($certificacion['hecho_cantidad'] === null) {
            return 'importe '.$certificacion['hecho_valor'];
        }

        return 'cantidad '.$certificacion['hecho_cantidad'].' y valor '.$certificacion['hecho_valor'];
    }

    /**
     * EL DELTA del libro: la linea neta menos lo que los asientos suman.
     *
     * @param  array{familia: string, entry_id: int|null, amount: string, neto: string, estado: string}  $asiento
     */
    private function deltaDelLibro(array $asiento): string
    {
        $delta = BigDecimal::of((string) $asiento['neto'])
            ->minus(BigDecimal::of((string) $asiento['amount']))
            ->toScale(4, RoundingMode::HALF_UP);

        return (string) $delta;
    }

    /**
     * La TIENDA del aviso: la que se esta mirando ahora mismo.
     */
    private function tiendaDelAviso(): string
    {
        $valor = $this->option('store');

        return $valor === null ? '<id>' : (string) $valor;
    }

    /**
     * El ESTADO de un asiento, como lo ve quien lee la salida.
     *
     * @param  array{familia: string, entry_id: int|null, amount: string, neto: string, estado: string}  $asiento
     */
    private function estadoDelAsiento(array $asiento): string
    {
        return match ($asiento['estado']) {
            'ya_escrito' => 'ya estaba escrito',
            'desfasado' => 'DESFIASADO: su total ya no es la linea neta de la familia',
            default => 'escrito',
        };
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
    }

    /**
     * El RESUMEN POR FAMILIA: lo que hizo la corrida, familia por familia.
     *
     * REGLA que fija este metodo: *las cuatro familias de saldos certificados
     * tienen camino al estado operativo, y el comando lo dice una vez y una
     * sola*. Antes habia una lista de "saldos sin camino" (el proveedor y la
     * cuenta bancaria): ese hueco ya no existe, y el resumen por familia es
     * donde se ve que las cuatro han llegado.
     */
    private function muestraElResumen(OpeningBalanceApplication $resultado): void
    {
        $this->line('Familias de saldos certificados:');

        foreach (array_keys(OpeningBalanceRequirements::familias()) as $familia) {
            $this->line(sprintf(
                '  [%s] Aplicados: %d | Ya aplicados: %d | Sin certificar: %d',
                $familia,
                $this->deLaFamilia($resultado->aplicados, $familia),
                $this->deLaFamilia($resultado->yaAplicados, $familia),
                $this->deLaFamilia($resultado->sinCertificar, $familia),
            ));
        }
    }

    /**
     * Los saldos de UNA familia de una lista.
     *
     * @param  list<array<string, mixed>>  $saldos
     */
    private function deLaFamilia(array $saldos, string $familia): int
    {
        $cuenta = 0;

        foreach ($saldos as $saldo) {
            if (($saldo['kind'] ?? null) === $familia) {
                $cuenta++;
            }
        }

        return $cuenta;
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
