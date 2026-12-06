<?php

namespace App\Console\Commands;

use App\Domain\Cutover\LegacyBalanceExtractor;
use App\Domain\Cutover\LegacyOpeningBalancesCsv;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Console\Command;
use Illuminate\Database\Connection;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\QueryException;
use PDOException;
use RuntimeException;

/**
 * La EXTRACCION de las cifras del legacy: el SCRIPT que las saca, para que
 * el dia del corte no dependa de que alguien las teclee.
 *
 * REGLA que fija este comando: *las cifras del legacy se SACAN CON UN SCRIPT*.
 * La guia del corte dice de donde sale cada cifra (guia §4.4), pero no habia
 * con que sacarlas: cada quien las sacaba a mano, de una pantalla o de un
 * `tinker`, y el dia del corte las teclea. Una cifra copiada a mano es una
 * cifra que nadie ha contrastado, y el dia del corte tiene que ser MECANICO.
 *
 * LA SALIDA es el CSV que el import del v2 espera (`kind,entity_code,
 * quantity,amount,as_of`), con las reglas de signo del v2 (guia §4.4): el
 * cliente con `due - balance` y el signo invertido, el proveedor con
 * `max(0, balance)`, la cuenta bancaria con sus cuatro contadores, y el stock
 * con la cantidad del CONTADOR del legacy y el VALOR que certifica la
 * direccion financiera del cliente (el legacy NO lo tiene).
 *
 * Y EL VALOR DEL STOCK VIENE DE UN FICHERO, no de aqui: el legacy solo tiene
 * el CONTADOR de existencias, y el valor del inventario lo certifica la
 * direccion financiera del cliente. Sin ese fichero, los saldos de stock NO
 * salen: un valor de CERO seria certificar un cero, que es justo las dos
 * verdades que el corte evita.
 */
class ExtractLegacyBalancesCommand extends Command
{
    protected $signature = 'ops:extract-legacy-balances
                            {--store= : La tienda del LEGACY (obligatorio)}
                            {--out= : El fichero CSV con las cifras (obligatorio)}
                            {--as-of= : La fecha del saldo (por defecto, hoy)}
                            {--stock-values= : El fichero con los VALORES del stock, certificados por la direccion financiera del cliente}
                            {--force : Sobrescribe el fichero de salida si ya existe}';

    protected $description = 'Extrae del legacy las cifras de los cuatro saldos de apertura, en el CSV que el import espera.';

    public function __construct(private readonly DatabaseManager $manager)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        $storeId = $this->option('store');

        if ($storeId === null || $storeId === '' || ! is_numeric($storeId)) {
            $this->error('El comando necesita la tienda del LEGACY (--store=<id>).');

            return self::FAILURE;
        }

        $storeId = (int) $storeId;
        $ruta = $this->option('out');

        if ($ruta === null || $ruta === '') {
            $this->error('El comando necesita el FICHERO de salida (--out=<csv>).');

            return self::FAILURE;
        }

        if (file_exists($ruta) && ! $this->option('force')) {
            $this->error("El fichero '{$ruta}' ya existe: no se pisa una extraccion anterior. Usa --force.");

            return self::FAILURE;
        }

        $asOf = $this->fecha();

        if ($asOf === null) {
            return self::FAILURE;
        }

        try {
            $valoresDelStock = $this->valoresDelStock();
        } catch (RuntimeException $fallo) {
            $this->error($fallo->getMessage());

            return self::FAILURE;
        }

        try {
            $cifras = (new LegacyBalanceExtractor($this->legacy()))->figures($storeId);
        } catch (QueryException|PDOException $fallo) {
            $this->error('No se puede leer el legacy: '.$fallo->getMessage());

            return self::FAILURE;
        }

        $resultado = LegacyOpeningBalancesCsv::lineas($cifras, $valoresDelStock, $asOf);

        $this->line("Extraccion de las cifras del legacy: tienda #{$storeId} | fecha del saldo: {$asOf}");
        $this->line('');

        foreach (['stock', 'customer_balance', 'supplier_balance', 'cash'] as $familia) {
            $this->line(sprintf(
                '  [%s] %d cifra(s) en el legacy',
                $familia,
                count($cifras[$familia] ?? []),
            ));
        }

        $this->line('');
        $this->line(sprintf(
            '  [CSV] %d linea(s) escritas',
            count($resultado['lineas']),
        ));

        if ($resultado['anticipos'] !== []) {
            $this->line('');
            $this->line('  ANTICIPOS: lo que el legacy pago de mas NO se traslada (el v2 no representa un anticipo):');

            foreach ($resultado['anticipos'] as $anticipo) {
                $this->line(sprintf(
                    '    Proveedor %s | Anticipo: %s | Se carga con 0.0000',
                    $anticipo['entity_code'],
                    $anticipo['amount'],
                ));
            }
        }

        if ($resultado['valoresQueFaltan'] !== []) {
            $this->error('El VALOR del stock lo certifica la direccion financiera del cliente, y el legacy NO lo tiene:');
            $this->line('  Faltan los valores de estos productos:');

            foreach ($resultado['valoresQueFaltan'] as $falta) {
                $this->line(sprintf(
                    '    %s | Cantidad del contador del legacy: %s',
                    $falta['entity_code'],
                    $falta['quantity'],
                ));
            }

            $this->line('');
            $this->line('  El fichero se ha escrito, pero NO se puede cargar: el importe del stock va vacio.');
            $this->line('  Vuelve con --stock-values=<fichero> cuando la direccion financiera certifique los valores.');
        }

        $this->escribe($ruta, $resultado['lineas']);

        $this->line('');
        $this->info("Cifras extraidas en: {$ruta}");

        if ($resultado['valoresQueFaltan'] !== []) {
            return self::FAILURE;
        }

        $this->line('Se carga con: php artisan ops:import-opening-balances --store=<id> --file='.$ruta);

        return self::SUCCESS;
    }

    /**
     * La CONEXION del legacy: otra base, en otra maquina, y con sus propias
     * credenciales (`LEGACY_DB_*`).
     */
    private function legacy(): Connection
    {
        return $this->manager->connection('legacy');
    }

    /**
     * Los VALORES del stock, por codigo de producto: los que certifica la
     * direccion financiera del cliente.
     *
     * @return array<string, string>
     *
     * @throws RuntimeException Cuando el fichero no se puede leer o una linea
     *                          no trae un importe valido.
     */
    private function valoresDelStock(): array
    {
        $ruta = $this->option('stock-values');

        if ($ruta === null || $ruta === '') {
            return [];
        }

        if (! is_file($ruta) || ! is_readable($ruta)) {
            throw new RuntimeException("El fichero de valores '{$ruta}' no existe o no se puede leer.");
        }

        $valores = [];
        $numero = 0;
        $manejador = fopen($ruta, 'rb');

        if ($manejador === false) {
            throw new RuntimeException("El fichero de valores '{$ruta}' no se puede leer.");
        }

        try {
            while (($fila = fgetcsv($manejador, 0, ',', '"', '')) !== false) {
                $numero++;

                if ($fila === [null] || $fila === []) {
                    continue;
                }

                $campos = array_map(static fn ($valor): string => trim((string) $valor), $fila);

                // LA CABECERA se salta: la primera linea que dice `code`.
                if ($numero === 1 && strtolower(ltrim($campos[0], "\xEF\xBB\xBF")) === 'code') {
                    continue;
                }

                if (count($campos) !== 2) {
                    throw new RuntimeException(
                        "La linea {$numero} del fichero de valores no tiene las dos columnas (code,value)."
                    );
                }

                if (preg_match('/^-?\d+(\.\d+)?$/', $campos[1]) !== 1) {
                    throw new RuntimeException(sprintf(
                        "La linea %d del fichero de valores: el importe '%s' no es un decimal valido.",
                        $numero,
                        $campos[1],
                    ));
                }

                $valores[$campos[0]] = (string) BigDecimal::of($campos[1])->toScale(4, RoundingMode::HALF_UP);
            }
        } finally {
            fclose($manejador);
        }

        return $valores;
    }

    /**
     * La FECHA del saldo: la del corte.
     */
    private function fecha(): ?string
    {
        $valor = $this->option('as-of');

        if ($valor === null || $valor === '') {
            return now()->format('Y-m-d');
        }

        $fecha = \DateTimeImmutable::createFromFormat('!Y-m-d', (string) $valor);
        $errores = \DateTimeImmutable::getLastErrors();

        if ($fecha === false) {
            $this->error("La fecha '{$valor}' no es una fecha valida (AAAA-MM-DD).");

            return null;
        }

        if (is_array($errores) && ($errores['warning_count'] > 0 || $errores['error_count'] > 0)) {
            $this->error("La fecha '{$valor}' no es una fecha valida (AAAA-MM-DD).");

            return null;
        }

        return $fecha->format('Y-m-d');
    }

    /**
     * Escribe el CSV: la cabecera del import y las lineas.
     *
     * @param  list<array{kind: string, entity_code: string, quantity: string, amount: string, as_of: string}>  $lineas
     */
    private function escribe(string $ruta, array $lineas): void
    {
        $contenido = 'kind,entity_code,quantity,amount,as_of'."\n";

        foreach ($lineas as $linea) {
            $contenido .= implode(',', [
                $linea['kind'],
                $this->csv($linea['entity_code']),
                $linea['quantity'],
                $linea['amount'],
                $linea['as_of'],
            ])."\n";
        }

        if (file_put_contents($ruta, $contenido) === false) {
            $this->error("No se puede escribir el fichero '{$ruta}'.");
        }
    }

    /**
     * Un VALOR de una celda del CSV: entrecomillado si trae coma.
     */
    private function csv(string $valor): string
    {
        if (! str_contains($valor, ',') && ! str_contains($valor, '"') && ! str_contains($valor, "\n")) {
            return $valor;
        }

        return '"'.str_replace('"', '""', $valor).'"';
    }
}
