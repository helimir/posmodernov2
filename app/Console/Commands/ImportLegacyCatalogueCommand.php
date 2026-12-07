<?php

namespace App\Console\Commands;

use App\Domain\Cutover\LegacyCatalogueCsv;
use App\Domain\Cutover\LegacyCatalogueImporter;
use App\Domain\Exceptions\DomainException;
use App\Support\Domain\DomainErrorResolver;
use Illuminate\Console\Command;
use Illuminate\Database\Connection;
use RuntimeException;

/**
 * La CARGA del CATALOGO del legacy: el comando que lo trae.
 *
 * REGLA que fija: *el catalogo se carga de un fichero, no a mano*. El
 * catalogo escala con el negocio (cientos de productos), y el dia del corte no
 * puede depender de que alguien escriba un `tinker` por producto. El
 * directorio de ficheros sale del legacy (que es donde esta el catalogo) y
 * entra en el v2 con una sola operacion.
 *
 * EL DIRECTORIO es el que produce `ops:extract-legacy-catalogue`: uno CSV por
 * familia, cada uno con su cabecera, que es su contrato. No hay que "adaptar"
 * uno al otro: la prueba de ida y vuelta es el ensayo del dia.
 *
 * Y LA IDENTIFICACION ES POR CODIGO: el legacy identifica por id (el
 * `category_id` de un producto es un id, y el `taxrate_id` tambien) y el v2 por
 * codigo. La importacion RESUELVE O CREA por codigo (la clave natural), de
 * manera que el mismo catalogo importado dos veces NO duplica nada: lo
 * actualiza.
 *
 * Y EL CATALOGO NUNCA ESCRIBE EXISTENCIAS: las traen los saldos. Y los saldos
 * no traen definiciones: son dos importaciones distintas, y ninguna escribe en
 * el terreno de la otra.
 *
 * Y LA IMPORTACION ES ATOMICA: un error en una linea aborta el fichero entero
 * (o entra todo el fichero o no entra nada).
 */
class ImportLegacyCatalogueCommand extends Command
{
    protected $signature = 'ops:import-legacy-catalogue
                            {--store= : La tienda del v2 (obligatorio)}
                            {--dir= : El DIRECTORIO con los CSV del catalogo (obligatorio)}';

    protected $description = 'Carga el catalogo del legacy (definiciones y precios por tienda) desde un directorio de CSV.';

    public function __construct(
        private readonly Connection $connection,
        private readonly LegacyCatalogueImporter $importer,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $storeId = $this->option('store');

        if ($storeId === null || $storeId === '' || ! is_numeric($storeId)) {
            $this->error('El comando necesita la TIENDA (--store=<id>).');

            return self::FAILURE;
        }

        $storeId = (int) $storeId;

        $tienda = $this->connection->table('stores')->where('id', $storeId)->first(['id', 'name']);

        if ($tienda === null) {
            $this->error("La tienda {$storeId} no existe.");

            return self::FAILURE;
        }

        $ruta = $this->option('dir');

        if ($ruta === null || $ruta === '') {
            $this->error('El comando necesita el DIRECTORIO (--dir=<directorio>).');

            return self::FAILURE;
        }

        if (! is_dir($ruta)) {
            $this->error("El directorio '{$ruta}' no existe.");

            return self::FAILURE;
        }

        $this->line("Importacion del catalogo del legacy: tienda #{$storeId} {$tienda->name}");
        $this->line('');

        try {
            $catalogo = $this->lee($ruta);

            $informe = $this->importer->import($storeId, $catalogo);
        } catch (DomainException $fallo) {
            // NADA HA ENTRADO: la transaccion ha EXPECTADO la excepcion.
            $this->line('Creados: 0 | Actualizados: 0 | Errores: 1');
            $this->line('');
            $this->error('El fichero se ha RECHAZADO y no ha entrado nada:');
            $this->line('  '.app(DomainErrorResolver::class)->resolve($fallo));

            return self::FAILURE;
        } catch (RuntimeException $fallo) {
            // NADA HA ENTRADO: la transaccion ha EXPECTADO la excepcion.
            $this->line('Creados: 0 | Actualizados: 0 | Errores: 1');
            $this->line('');
            $this->error('El fichero se ha RECHAZADO y no ha entrado nada:');
            $this->line('  '.$fallo->getMessage());

            return self::FAILURE;
        }

        $this->line(sprintf(
            'Creados: %d | Actualizados: %d | Errores: 0',
            array_sum($informe['creados']),
            array_sum($informe['actualizados']),
        ));

        foreach (['categorias', 'marcas', 'unidades', 'productos', 'fichas', 'medios_de_pago'] as $familia) {
            $this->line(sprintf(
                '  [%s] %d creado(s) | %d actualizado(s)',
                $familia,
                $informe['creados'][$familia] ?? 0,
                $informe['actualizados'][$familia] ?? 0,
            ));
        }

        if ($informe['mapeados'] !== []) {
            $this->line('');
            $this->line('MAPEADOS (el catalogo del legacy, traducido al del v2):');

            foreach ($informe['mapeados'] as $mapeado) {
                $this->line(sprintf(
                    '  %s: "%s" (legacy) -> %s "%s" (v2)',
                    $mapeado['familia'],
                    $mapeado['nombre'],
                    $mapeado['nuevo'],
                    $mapeado['destino'],
                ));
            }
        }

        if ($informe['sin_mapear'] !== []) {
            $this->line('');
            $this->error('SIN MAPEAR (el legacy trae un nombre que el v2 no tiene, y no se copia):');

            foreach ($informe['sin_mapear'] as $sinMapear) {
                $this->line(sprintf(
                    '  %s: "%s" (legacy) | %s',
                    $sinMapear['familia'],
                    $sinMapear['nombre'],
                    $sinMapear['motivo'],
                ));
            }
        }

        if ($informe['avisos'] !== []) {
            $this->line('');
            $this->line('AVISOS:');

            foreach ($informe['avisos'] as $aviso) {
                $this->line(sprintf(
                    '  %s | %s',
                    $aviso['codigo'] === '' ? $aviso['familia'] : $aviso['codigo'],
                    $aviso['detalle'],
                ));
            }
        }

        $this->line('');
        $this->info('El catalogo cargado NO tiene existencias: las traen los saldos (ops:import-opening-balances).');

        return self::SUCCESS;
    }

    /**
     * LEE el directorio de CSV: un fichero por familia.
     *
     * La primera linea de cada fichero puede ser la CABECERA (las columnas de
     * esa familia): se salta, porque un fichero de verdad la lleva. Y el BOM
     * (la marca de orden de bytes que Excel pone al principio de un CSV) se
     * quita, porque sin quitarlo la cabecera no se reconoce y el fichero
     * entero se rechaza con un motivo que no dice nada de la marca invisible
     * que lleva delante.
     *
     * @return array<string, list<array<string, string>>>
     *
     * @throws RuntimeException Cuando un fichero no se puede leer o una linea
     *                          no tiene las columnas de su familia.
     */
    private function lee(string $ruta): array
    {
        $catalogo = [];

        foreach (LegacyCatalogueCsv::FAMILIAS as $familia => $contrato) {
            $fichero = $ruta.DIRECTORY_SEPARATOR.$contrato['fichero'];

            if (! is_file($fichero)) {
                // Una familia que no viene es una familia VACIA: el fichero
                // del legacy puede no traerla.
                $catalogo[$familia] = [];

                continue;
            }

            $catalogo[$familia] = $this->leeElFichero($fichero, $contrato['columnas'], $familia);
        }

        return $catalogo;
    }

    /**
     * LEE un fichero de una familia.
     *
     * @param  list<string>  $columnas
     * @return list<array<string, string>>
     *
     * @throws RuntimeException Cuando el fichero no se puede leer o una linea
     *                          no tiene las columnas de su familia.
     */
    private function leeElFichero(string $fichero, array $columnas, string $familia): array
    {
        $manejador = fopen($fichero, 'rb');

        if ($manejador === false) {
            throw new RuntimeException("El fichero '{$fichero}' no se puede leer.");
        }

        $lineas = [];
        $numero = 0;

        try {
            while (($fila = fgetcsv($manejador, 0, ',', '"', '')) !== false) {
                $numero++;

                if ($fila === [null] || $fila === []) {
                    continue;
                }

                $campos = array_map(static fn ($valor): string => trim((string) $valor), $fila);

                if ($numero === 1 && strtolower(ltrim($campos[0], "\xEF\xBB\xBF")) === $columnas[0]) {
                    continue;
                }

                if (count($campos) !== count($columnas)) {
                    throw new RuntimeException(sprintf(
                        'La linea %d del fichero de "%s" no tiene las %d columnas (%s).',
                        $numero,
                        $familia,
                        count($columnas),
                        implode(', ', $columnas),
                    ));
                }

                $linea = [];

                foreach ($columnas as $indice => $columna) {
                    $linea[$columna] = $campos[$indice];
                }

                $lineas[] = $linea;
            }
        } finally {
            fclose($manejador);
        }

        return $lineas;
    }
}
