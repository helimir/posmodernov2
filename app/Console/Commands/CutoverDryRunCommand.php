<?php

namespace App\Console\Commands;

use App\Domain\Cutover\CutoverSwitches;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Database\Connection;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * El ENSAYO del dia del corte: el dia entero, en orden, con un veredicto.
 *
 * REGLA que fija este comando: *el dia del corte se ENSAYA entero, sin tocar
 * produccion*. La guia del corte tiene el guion del dia (su Anexo), pero el
 * guion estaba ESCRITO, no EJECUTABLE: el operador teclea cuatro comandos y
 * lee cuatro salidas, y el veredicto ("el corte puede hacerse") lo pronuncia
 * el operador. Y no habia forma de ensayo el dia entero sin tocar produccion.
 *
 * Y EL DIA SE HACE CON LOS COMANDOS DEL DIA: este comando llama a
 * `ops:import-opening-balances`, `ops:certify-opening-balances`,
 * `ops:apply-opening-balances` y `ops:check-opening-balances`. No hay una
 * segunda copia de la carga, ni de la firma, ni de la aplicacion: el guion
 * escrito y el guion ejecutado son el MISMO codigo, y por eso no pueden
 * discrepar.
 *
 * Y EL VEREDICTO es el del codigo de salida: cero cuando el corte puede
 * hacerse, distinto de cero cuando falta algo. Y el comando DICE que falta.
 *
 * Y ES IDEMPOTENTE: el dia se puede repetir (el import salta lo ya cargado,
 * la firma salta lo ya firmado y la aplicacion salta lo ya aplicado), y el
 * segundo ensayo dice lo mismo que el primero sin duplicar nada.
 *
 * Y EL CORTE NO SE DA POR HECHO SIN SUS CONDICIONES: los interruptores que el
 * dia exige se comprueban (la emision fiscal encendida, el sync del legacy y
 * el del adaptador apagados), y los que estan encendidos y no deberian se
 * AVIISAN con su motivo.
 *
 * Y SIN `--confirm` NO SE ESCRIBE NADA: el ensayo dice QUE va a hacer. Y el
 * ensayo se hace contra una base DE USAR Y TIRAR: el comando dice contra que
 * base esta escribiendo, para que nadie confunda un ensayo con el dia de
 * verdad.
 */
class CutoverDryRunCommand extends Command
{
    protected $signature = 'ops:cutover-dry-run
                            {--store= : La tienda del v2 (obligatorio)}
                            {--csv= : El fichero CSV con las cifras (obligatorio)}
                            {--by= : El id del usuario del v2 que firma (obligatorio)}
                            {--confirm : Ejecuta el dia. Sin esta opcion, el comando dice QUE va a hacer y no escribe NADA}';

    protected $description = 'Ensaya el dia del corte con el legacy, en orden, y da el veredicto.';

    public function __construct(private readonly Connection $connection)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        $storeId = $this->tienda();

        if ($storeId === null) {
            return self::FAILURE;
        }

        $csv = $this->fichero();

        if ($csv === null) {
            return self::FAILURE;
        }

        $firma = $this->firma();

        if ($firma === null) {
            return self::FAILURE;
        }

        $tienda = $this->connection->table('stores')->where('id', $storeId)->first(['id', 'name']);

        if ($tienda === null) {
            $this->error("La tienda {$storeId} no existe.");

            return self::FAILURE;
        }

        $this->line('ENSAYO DEL CORTE CON EL LEGACY');
        $this->line(sprintf(
            'Base de datos: %s | Tienda: #%d %s | Cifras: %s',
            $this->connection->getDatabaseName(),
            (int) $tienda->id,
            (string) $tienda->name,
            $csv,
        ));
        $this->line('');

        $problemas = $this->lineaDeLosInterruptores();

        if (! $this->option('confirm')) {
            $this->line('');
            $this->line('SIN --confirm no se ha escrito NADA. Vuelve con --confirm para ensayar el dia entero.');

            return self::SUCCESS;
        }

        $pasos = [];

        $pasos[] = $this->lineaDe(
            '2. CARGA de las cifras',
            'ops:import-opening-balances',
            ['--store' => $storeId, '--file' => $csv],
        );

        $pasos[] = $this->lineaDe(
            '3. FIRMA de los saldos',
            'ops:certify-opening-balances',
            ['--store' => $storeId, '--by' => $firma, '--confirm' => true],
        );

        $pasos[] = $this->lineaDe(
            '4. APLICACION al estado operativo',
            'ops:apply-opening-balances',
            ['--store' => $storeId, '--by' => $firma, '--confirm' => true],
        );

        $pasos[] = $this->lineaDe(
            '5. COMPROBACION de los saldos',
            'ops:check-opening-balances',
            [],
        );

        $fallos = array_values(array_filter($pasos, static fn (array $paso): bool => $paso['codigo'] !== 0));

        $this->line('');
        $this->line('VEREDICTO: '.($fallos === [] && $problemas === []
            ? 'el corte puede hacerse'
            : 'esto es lo que falta'));

        if ($fallos !== []) {
            $this->line('');
            $this->error('Lo que falta:');

            foreach ($fallos as $fallo) {
                $this->line('  '.$fallo['titulo'].' -> el comando salio con codigo '.$fallo['codigo']);
            }
        }

        if ($problemas !== []) {
            $this->line('');
            $this->error('Lo que falta:');

            foreach ($problemas as $problema) {
                $this->line('  '.$problema);
            }
        }

        if ($fallos === [] && $problemas === []) {
            $this->line('');
            $this->info('El dia se puede hacer: las cifras estan cargadas, firmadas y aplicadas, y los interruptores son los del dia.');

            return self::SUCCESS;
        }

        return self::FAILURE;
    }

    /**
     * Los INTERRUPTORES del dia: los que bloquean y los que se avisan.
     *
     * @return list<string>
     */
    private function lineaDeLosInterruptores(): array
    {
        $this->line('1. INTERRUPTORES');

        foreach (CutoverSwitches::interruptores() as $interruptor) {
            $estado = $interruptor['estado'] ? $interruptor['encendido'] : $interruptor['apagado'];
            $esperado = $interruptor['esperado'] ? $interruptor['encendido'] : $interruptor['apagado'];

            $this->line(sprintf(
                '  %s: %s | el dia la necesita %s',
                $interruptor['etiqueta'],
                $estado,
                $esperado,
            ));
        }

        $problemas = [];

        foreach (CutoverSwitches::problemas() as $problema) {
            $this->line('');
            $this->error('  '.$problema['que']);

            $problemas[] = $problema['que'];
        }

        foreach (CutoverSwitches::avisos() as $aviso) {
            $this->line('');
            $this->line('  AVISO: '.$aviso['que']);
        }

        return $problemas;
    }

    /**
     * Un PASO del dia: el comando que lo hace y lo que dice.
     *
     * @param  array<string, mixed>  $opciones
     * @return array{titulo: string, codigo: int, salida: string}
     */
    private function lineaDe(string $titulo, string $comando, array $opciones): array
    {
        $buffer = new BufferedOutput;

        $codigo = $this->getApplication()->find($comando)->run(new ArrayInput($opciones), $buffer);

        $salida = trim($buffer->fetch());

        $this->line('');
        $this->line($titulo.': '.($codigo === 0 ? 'OK' : 'FALLO (codigo '.$codigo.')'));

        if ($salida !== '') {
            foreach (explode("\n", $salida) as $linea) {
                $this->line('  '.$linea);
            }
        }

        return ['titulo' => $titulo, 'codigo' => $codigo, 'salida' => $salida];
    }

    /**
     * La TIENDA del v2: sin ella no hay a quien aplicar.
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
     * El FICHERO de cifras: el CSV que la extraccion del legacy produce.
     */
    private function fichero(): ?string
    {
        $valor = $this->option('csv');

        if ($valor === null || $valor === '') {
            $this->error('El comando necesita el FICHERO de cifras (--csv=<csv>).');

            return null;
        }

        if (! is_file($valor) || ! is_readable($valor)) {
            $this->error("El fichero '{$valor}' no existe o no se puede leer.");

            return null;
        }

        return (string) $valor;
    }

    /**
     * QUIEN FIRMA: la firma es un hecho humano, y `certified_by` es una clave
     * foranea a `users`.
     */
    private function firma(): ?int
    {
        $valor = $this->option('by');

        if ($valor === null || $valor === '' || ! is_numeric($valor)) {
            $this->error('El comando necesita QUIEN FIRMA (--by=<user-id>): la firma es de una persona.');

            return null;
        }

        $id = (int) $valor;

        if (! User::query()->whereKey($id)->exists()) {
            $this->error("El usuario {$id} no existe: la firma necesita a una persona con usuario en el v2.");

            return null;
        }

        return $id;
    }
}
