<?php

namespace App\Console\Commands;

use App\Domain\Cutover\LegacyCatalogueCsv;
use App\Domain\Cutover\LegacyCatalogueExtractor;
use Illuminate\Console\Command;
use Illuminate\Database\Connection;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\QueryException;
use PDOException;

/**
 * La EXTRACCION del CATALOGO del legacy: el SCRIPT que lo saca, para que el
 * dia del corte no dependa de que alguien lo teclee.
 *
 * REGLA que fija este comando: *el catalogo del legacy se SACA CON UN SCRIPT*.
 * El dia del corte el POS tiene que vender, y para vender hacen falta los
 * productos: sin catalogo, el stock que trae la importacion de los saldos no
 * tiene a quien colgar.
 *
 * LA SALIDA son los CSV que el import del v2 espera: uno por familia (las
 * categorias, las marcas, las unidades, los productos, las categorias de
 * gasto, los ingresos y las formas de pago), cada uno con su cabecera, que es
 * su contrato.
 *
 * Y LO QUE NO SE SACA:
 *
 *  - las EXISTENCIAS: el contador del legacy no se lee. El stock es cosa de
 *    la importacion de los saldos (que ya existe), y dos fuentes para el
 *    stock son dos verdades;
 *  - la IDENTIDAD FISCAL de la tienda (el RIF, el regimen, el certificado): el
 *    legacy trae datos de mentira, y el v2 tiene los suyos;
 *  - las SERIES de numeracion fiscal: las tiene el v2, y la numeracion es
 *    atomica: traer las del legacy la romperia.
 *
 * Y EL CATALOGO PROPIO DEL LEGACY SE SACA ENTERO, EN INGLES: las categorias de
 * gasto, los ingresos y las formas de pago. No se copian al v2: se MAPEAN (por
 * su equivalencia) y lo que no se puede mapear se dice en voz alta el dia del
 * corte.
 */
class ExtractLegacyCatalogueCommand extends Command
{
    protected $signature = 'ops:extract-legacy-catalogue
                            {--store= : La tienda del LEGACY (obligatorio)}
                            {--out= : El DIRECTORIO con los CSV del catalogo (obligatorio)}
                            {--force : Sobrescribe los ficheros de salida si ya existen}';

    protected $description = 'Extrae del legacy el catalogo (definiciones y precios por tienda), en los CSV que el import espera.';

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
            $this->error('El comando necesita el DIRECTORIO de salida (--out=<directorio>).');

            return self::FAILURE;
        }

        if (! $this->puedeEscribir($ruta)) {
            return self::FAILURE;
        }

        try {
            $catalogo = (new LegacyCatalogueExtractor($this->legacy()))->catalogue($storeId);
        } catch (QueryException|PDOException $fallo) {
            $this->error('No se puede leer el legacy: '.$fallo->getMessage());

            return self::FAILURE;
        }

        $lineas = LegacyCatalogueCsv::lineas($catalogo);

        $this->escribe($ruta, $lineas);

        $this->line("Extraccion del catalogo del legacy: tienda #{$storeId}");
        $this->line('');

        foreach (LegacyCatalogueCsv::FAMILIAS as $familia => $contrato) {
            $this->line(sprintf(
                '  [%s] %d fila(s) en el legacy',
                $familia,
                count($lineas[$familia] ?? []),
            ));
        }

        $this->line('');
        $this->line(sprintf(
            '  [CSV] %d fichero(s) escritos en: %s',
            count(LegacyCatalogueCsv::FAMILIAS),
            $ruta,
        ));

        if ($catalogo['avisos'] !== []) {
            $this->line('');
            $this->line('  AVISOS (lo que NO ha venido, y por que):');

            foreach ($catalogo['avisos'] as $aviso) {
                $this->line('    '.$this->textoDelAviso($aviso));
            }
        }

        $this->line('');
        $this->info("Catalogo extraido en: {$ruta}");
        $this->line('Se carga con: php artisan ops:import-legacy-catalogue --store=<id> --dir='.$ruta);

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
     * El DIRECTORIO de salida: se crea si no existe, y no se pisa una
     * extraccion anterior (hace falta `--force`).
     */
    private function puedeEscribir(string $ruta): bool
    {
        if (is_dir($ruta)) {
            $ficheros = array_values(array_filter(
                scandir($ruta) ?: [],
                static fn (string $fichero): bool => $fichero !== '.' && $fichero !== '..',
            ));

            if ($ficheros !== [] && ! $this->option('force')) {
                $this->error("El directorio '{$ruta}' ya tiene ficheros: no se pisa una extraccion anterior. Usa --force.");

                return false;
            }
        } elseif (! @mkdir($ruta, 0o755, true) && ! is_dir($ruta)) {
            $this->error("No se puede crear el directorio '{$ruta}'.");

            return false;
        }

        return true;
    }

    /**
     * Escribe los CSV: uno por familia, con su cabecera.
     *
     * @param  array<string, list<array<string, string>>>  $lineas
     */
    private function escribe(string $ruta, array $lineas): void
    {
        foreach (LegacyCatalogueCsv::FAMILIAS as $familia => $contrato) {
            $contenido = LegacyCatalogueCsv::cabecera($familia)."\n";

            foreach ($lineas[$familia] ?? [] as $linea) {
                $celdas = [];

                foreach ($contrato['columnas'] as $columna) {
                    $celdas[] = $this->csv((string) ($linea[$columna] ?? ''));
                }

                $contenido .= implode(',', $celdas)."\n";
            }

            file_put_contents($ruta.DIRECTORY_SEPARATOR.$contrato['fichero'], $contenido);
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

    /**
     * El TEXTO de un aviso de la extraccion, en castellano.
     *
     * @param  array{tipo: string, codigo: string, nombre: string}  $aviso
     */
    private function textoDelAviso(array $aviso): string
    {
        if ($aviso['tipo'] === 'sin_codigo') {
            return sprintf(
                'El producto "%s" del legacy no tiene codigo: el v2 lo identifica por codigo, y un codigo no se inventa.',
                $aviso['nombre'],
            );
        }

        return sprintf(
            'El codigo "%s" lo tienen mas de un producto del legacy ("%s"): el v2 no sabe cual es, y no se elige por el.',
            $aviso['codigo'],
            $aviso['nombre'],
        );
    }
}
