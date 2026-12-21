<?php

namespace App\Console\Commands;

use App\Domain\Cutover\CutoverSwitches;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\File;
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
 * `ops:import-legacy-catalogue`, `ops:import-opening-balances`,
 * `ops:certify-opening-balances`, `ops:apply-opening-balances` y
 * `ops:check-opening-balances`. No hay una segunda copia de la carga, ni de la
 * firma, ni de la aplicacion: el guion escrito y el guion ejecutado son el
 * MISMO codigo, y por eso no pueden discrepar.
 *
 * Y EL CATALOGO VA PRIMERO: el dia del corte el POS tiene que vender, y para
 * vender hacen falta los productos. El stock lo traen los saldos, y una
 * cantidad de stock sin el producto al que pertenece no es nada: por eso la
 * carga del catalogo va ANTES que la de las cifras, y por eso el ensayo
 * COMPRUEBA que el catalogo este cargado (sin productos, el stock no tiene a
 * quien colgar, y el veredicto lo dice).
 *
 * Y EL VEREDICTO es el del codigo de salida: cero cuando el corte puede
 * hacerse, distinto de cero cuando falta algo. Y el comando DICE que falta.
 *
 * Y EL CORTE NO SE DA POR HECHO SIN SUS CONDICIONES: los interruptores que el
 * dia exige se comprueban (la emision fiscal encendida, el sync del legacy y
 * el del adaptador apagados), y los que estan encendidos y no deberian se
 * AVIISAN con su motivo.
 *
 * Y ES IDEMPOTENTE: el dia se puede repetir (el import salta lo ya cargado,
 * la firma salta lo ya firmado y la aplicacion salta lo ya aplicado), y el
 * segundo ensayo dice lo mismo que el primero sin duplicar nada.
 *
 * Y SIN `--confirm` NO SE ESCRIBE NADA EN LA BASE DE DATOS: el ensayo dice
 * QUE va a hacer. Y el ensayo se hace contra una base DE USAR Y TIRAR: el
 * comando dice contra que base esta escribiendo, para que nadie confunda un
 * ensayo con el dia de verdad.
 *
 * Y EL ENSAYO TAMBIEN ENSAYA LA EXTRACCION (F3-59): con `--legacy` el comando
 * extrae del legacy las cifras y el catalogo ANTES de ensayar, con los MISMOS
 * comandos que el dia usa, y ensaya el dia con esa extraccion. Antes el ensayo
 * NUNCA tocaba la conexion `legacy`, y la extraccion (uno de los dos pasos del
 * corte que no se ensayan) se quedaba sin ensayo. Sin `--legacy` el ensayo es
 * EXACTAMENTE el de antes: el `--csv` es obligatorio.
 *
 * Y LA EXTRACCION ESCRIBE FICHEROS, NO DATOS: por eso el mensaje del ensayo
 * sin `--confirm` dice que no se ha escrito nada EN LA BASE DE DATOS (los
 * ficheros son la ENTRADA del ensayo, no el negocio). Y no quedan: el
 * directorio temporal se borra al terminar.
 */
class CutoverDryRunCommand extends Command
{
    protected $signature = 'ops:cutover-dry-run
                            {--store= : La tienda del v2 (obligatorio)}
                            {--csv= : El fichero CSV con las cifras (obligatorio, salvo con --legacy)}
                            {--legacy : Extrae del LEGACY las cifras y el catalogo antes de ensayar}
                            {--legacy-store= : La tienda del LEGACY (obligatorio con --legacy)}
                            {--as-of= : La fecha de negocio del corte (AAAA-MM-DD; solo con --legacy)}
                            {--stock-values= : El FICHERO code,value con el VALOR del inventario, certificado por la direccion financiera del cliente (solo con --legacy)}
                            {--catalogue= : El DIRECTORIO con los CSV del catalogo del legacy (opcional: si no viene, se comprueba el que ya este cargado)}
                            {--by= : El id del usuario del v2 que firma (obligatorio)}
                            {--confirm : Ejecuta el dia. Sin esta opcion, el comando dice QUE va a hacer y no escribe NADA en la base de datos}';

    protected $description = 'Ensaya el dia del corte con el legacy, en orden, y da el veredicto.';

    /**
     * El DIRECTORIO TEMPORAL de la extraccion: se borra al terminar, porque la
     * extraccion del ensayo es la ENTRADA del ensayo, no un archivo.
     */
    private ?string $directorioTemporal = null;

    public function __construct(private readonly Connection $connection)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        try {
            return $this->ensaya();
        } finally {
            // LA EXTRACCION NO DEJA BASURA: sus ficheros son la entrada del
            // ensayo, y el ensayo no es un archivo que se archiva.
            $this->limpiaLaExtraccion();
        }
    }

    private function ensaya(): int
    {
        $storeId = $this->tienda();

        if ($storeId === null) {
            return self::FAILURE;
        }

        $origen = $this->origen();

        if ($origen === null) {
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
            $origen['descripcion'],
        ));

        // LA EXTRACCION: con `--legacy` el ensayo se extrae a si mismo, con los
        // MISMOS comandos que el dia usa. Sin `--legacy`, las cifras las trae
        // el operador.
        $extraccion = $origen['modo'] === 'legacy' ? $this->extraeDelLegacy($origen) : null;

        $csv = $origen['modo'] === 'legacy' ? $extraccion['csv'] : $origen['csv'];
        $catalogo = $origen['modo'] === 'legacy' ? $extraccion['catalogue'] : $this->catalogue();

        if ($catalogo === null && $this->option('catalogue') !== null && $this->option('catalogue') !== '') {
            // El DIRECTORIO se ha dado y no vale: el ensayo no puede seguir sin
            // el catalogo que el dia necesita.
            return self::FAILURE;
        }

        if ($catalogo !== null && $origen['modo'] === 'csv') {
            // Con `--legacy` el catalogo viene de la extraccion, y su ruta es
            // temporal: la extraccion ya ha dicho donde esta.
            $this->line('Catalogo: '.$catalogo);
        }

        $this->line('');

        $problemas = $this->lineaDeLosInterruptores();

        // LOS FALLOS DE LA EXTRACCION: sin cifras (o sin catalogo) no hay ensayo.
        $fallos = $extraccion !== null ? $extraccion['fallos'] : [];

        if (! $this->option('confirm')) {
            if ($fallos !== []) {
                $this->line('');
                $this->error('Lo que falta:');

                foreach ($fallos as $fallo) {
                    $this->line('  '.$fallo['titulo'].' -> el comando salio con codigo '.$fallo['codigo']);
                }
            }

            $this->line('');
            $this->line('SIN --confirm no se ha escrito NADA EN LA BASE DE DATOS.'
                .($origen['modo'] === 'legacy'
                    ? ' Los ficheros de la extraccion son la ENTRADA del ensayo, no el negocio.'
                    : '')
                .' Vuelve con --confirm para ensayar el dia entero.');

            // EL CODIGO DE SALIDA ES EL VEREDICTO, tambien sin `--confirm`: un
            // "0" leido como "listo" es un corte que se hace sin estar
            // preparado. Lo que no cambia es que aqui no se escribe NADA.
            return $problemas === [] && $fallos === [] ? self::SUCCESS : self::FAILURE;
        }

        // LA EXTRACCION NO HA SALIDO: el dia no se puede ensayar, y el
        // veredicto lo dice.
        if ($fallos !== []) {
            $this->line('');
            $this->line('VEREDICTO: esto es lo que falta');
            $this->line('');
            $this->error('Lo que falta:');

            foreach ($fallos as $fallo) {
                $this->line('  '.$fallo['titulo'].' -> el comando salio con codigo '.$fallo['codigo']);
            }

            return self::FAILURE;
        }

        $pasos = [];

        // EL CATALOGO VA PRIMERO: el dia del corte el POS tiene que vender, y
        // para vender hacen falta los productos. El stock lo traen los saldos,
        // y una cantidad de stock sin el producto al que pertenece no es nada.
        if ($catalogo !== null) {
            $pasos[] = $this->lineaDe(
                '2. CARGA del catalogo',
                'ops:import-legacy-catalogue',
                ['--store' => $storeId, '--dir' => $catalogo],
            );
        }

        $pasos[] = $this->lineaDe(
            '3. CARGA de las cifras',
            'ops:import-opening-balances',
            ['--store' => $storeId, '--file' => $csv],
        );

        $pasos[] = $this->lineaDe(
            '4. FIRMA de los saldos',
            'ops:certify-opening-balances',
            ['--store' => $storeId, '--by' => $firma, '--confirm' => true],
        );

        $pasos[] = $this->lineaDe(
            '5. APLICACION al estado operativo',
            'ops:apply-opening-balances',
            ['--store' => $storeId, '--by' => $firma, '--confirm' => true],
        );

        $pasos[] = $this->lineaDe(
            '6. COMPROBACION de los saldos',
            'ops:check-opening-balances',
            [],
        );

        // EL CATALOGO TIENE QUE ESTAR CARGADO: sin productos, el stock que
        // traen los saldos no tiene a quien colgar, y el corte puede hacerse
        // con un POS que no vende.
        $problemas = array_merge($problemas, $this->compruebaElCatalogo($storeId));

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
     * La EXTRACCION del ensayo: el legacy se extrae ANTES de ensayar, con los
     * MISMOS comandos que el dia usa.
     *
     * Y LA EXTRACCION ESCRIBE FICHEROS, NO DATOS: por eso no es "escribir en
     * el negocio", y por eso el mensaje del ensayo sin `--confirm` dice que no
     * se ha escrito nada EN LA BASE DE DATOS.
     *
     * @param  array{legacy_store: int, as_of: string, stock_values: ?string}  $origen
     * @return array{csv: ?string, catalogue: ?string, fallos: list<array{titulo: string, codigo: int}>}
     */
    private function extraeDelLegacy(array $origen): array
    {
        $directorio = $this->directorioDeLaExtraccion();

        if ($directorio === null) {
            return [
                'csv' => null,
                'catalogue' => null,
                'fallos' => [['titulo' => 'Extraccion del legacy', 'codigo' => 1]],
            ];
        }

        $this->directorioTemporal = $directorio;

        $this->line('');
        $this->line('EXTRACCION del legacy (la entrada del ensayo)');

        $opciones = array_filter([
            '--store' => $origen['legacy_store'],
            '--out' => $directorio.DIRECTORY_SEPARATOR.'cifras.csv',
            '--as-of' => $origen['as_of'],
            '--stock-values' => $origen['stock_values'],
        ], static fn (mixed $valor): bool => $valor !== null && $valor !== '');

        $cifras = $this->lineaDe(
            'Extraccion de las cifras',
            'ops:extract-legacy-balances',
            $opciones,
            '  ',
        );

        $catalogo = $this->lineaDe(
            'Extraccion del catalogo',
            'ops:extract-legacy-catalogue',
            [
                '--store' => $origen['legacy_store'],
                '--out' => $directorio.DIRECTORY_SEPARATOR.'catalogo',
            ],
            '  ',
        );

        $this->line('');
        $this->line('Ficheros de la extraccion: '.$directorio.' (se borran al terminar)');

        return [
            'csv' => $directorio.DIRECTORY_SEPARATOR.'cifras.csv',
            'catalogue' => $directorio.DIRECTORY_SEPARATOR.'catalogo',
            'fallos' => array_values(array_filter(
                [$cifras, $catalogo],
                static fn (array $paso): bool => $paso['codigo'] !== 0,
            )),
        ];
    }

    /**
     * El DIRECTORIO TEMPORAL de la extraccion: uno NUEVO cada vez, para que
     * el ensayo se pueda repetir (una extraccion anterior no se pisa).
     */
    private function directorioDeLaExtraccion(): ?string
    {
        $directorio = storage_path(
            'app/private/ensayo-del-corte/'.now()->format('Ymd-His').'-'.bin2hex(random_bytes(4))
        );

        if (! @mkdir($directorio, 0o755, true) && ! is_dir($directorio)) {
            $this->error("No se puede crear el directorio de la extraccion '{$directorio}'.");

            return null;
        }

        return $directorio;
    }

    /**
     * LA EXTRACCION NO DEJA BASURA: sus ficheros son la entrada del ensayo y
     * el ensayo no es un archivo que se archiva.
     */
    private function limpiaLaExtraccion(): void
    {
        if ($this->directorioTemporal === null) {
            return;
        }

        File::deleteDirectory($this->directorioTemporal);

        $this->directorioTemporal = null;
    }

    /**
     * COMPRUEBA que el CATALOGO este cargado.
     *
     * REGLA que fija este metodo: *sin productos, el stock no tiene a quien
     * colgar*. El dia del corte el POS tiene que vender, y el stock lo traen
     * los saldos: un corte con el stock cargado y sin catalogo es un corte con
     * una caja que no vende. Asi que el ensayo lo COMPRUEBA y el veredicto lo
     * dice.
     *
     * @return list<string>
     */
    private function compruebaElCatalogo(int $storeId): array
    {
        $productos = $this->connection->table('product_stores')
            ->where('store_id', $storeId)
            ->where('status', 'active')
            ->distinct()
            ->count('product_id');

        $this->line('');
        $this->line(sprintf(
            '  CATALOGO: %d producto(s) con ficha en la tienda',
            $productos,
        ));

        if ($productos > 0) {
            return [];
        }

        $problema = 'el catalogo no esta cargado: sin productos, el stock no tiene a quien colgar, y el POS no tiene que vender';

        $this->error('  '.$problema);

        return [$problema];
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
    private function lineaDe(string $titulo, string $comando, array $opciones, string $sangria = ''): array
    {
        $buffer = new BufferedOutput;

        $codigo = $this->getApplication()->find($comando)->run(new ArrayInput($opciones), $buffer);

        $salida = trim($buffer->fetch());

        $this->line('');
        $this->line($sangria.$titulo.': '.($codigo === 0 ? 'OK' : 'FALLO (codigo '.$codigo.')'));

        if ($salida !== '') {
            foreach (explode("\n", $salida) as $linea) {
                $this->line($sangria.'  '.$linea);
            }
        }

        return ['titulo' => $titulo, 'codigo' => $codigo, 'salida' => $salida];
    }

    /**
     * La ORIGEN de las cifras: las trae el operador (`--csv`) o las extrae el
     * mismo comando (`--legacy`). NUNCA LAS DOS.
     *
     * @return array{modo: string, descripcion: string, csv: ?string, legacy_store: ?int, as_of: ?string, stock_values: ?string}|null
     */
    private function origen(): ?array
    {
        $csv = $this->option('csv');
        $catalogue = $this->option('catalogue');
        $legacy = (bool) $this->option('legacy');

        if ($legacy && $csv !== null && $csv !== '') {
            $this->error('El ensayo no puede usar --csv y --legacy a la vez: --csv son las cifras que trae el operador, y --legacy las extrae el mismo comando del legacy. Elige una.');

            return null;
        }

        if ($legacy && $catalogue !== null && $catalogue !== '') {
            $this->error('El ensayo no puede usar --catalogue y --legacy a la vez: con --legacy el catalogo se extrae del legacy. Elige una.');

            return null;
        }

        if (! $legacy && $this->option('legacy-store') !== null && $this->option('legacy-store') !== '') {
            $this->error('--legacy-store solo se usa con --legacy: sin --legacy, las cifras las trae el --csv.');

            return null;
        }

        if ($legacy) {
            return $this->origenDelLegacy();
        }

        // SIN `--legacy` EL ENSAYO ES EL DE ANTES: el CSV es obligatorio.
        $fichero = $this->fichero();

        if ($fichero === null) {
            return null;
        }

        return [
            'modo' => 'csv',
            'descripcion' => $fichero,
            'csv' => $fichero,
            'legacy_store' => null,
            'as_of' => null,
            'stock_values' => null,
        ];
    }

    /**
     * La ORIGEN DEL LEGACY: la tienda del legacy (que es un espacio de
     * identificadores DISTINTO al de la tienda del v2), la fecha de negocio del
     * corte y el fichero con el VALOR del inventario.
     */
    private function origenDelLegacy(): ?array
    {
        $legacyStore = $this->option('legacy-store');

        if ($legacyStore === null || $legacyStore === '' || ! is_numeric($legacyStore)) {
            $this->error('El ensayo con --legacy necesita la TIENDA del LEGACY (--legacy-store=<id>): son dos espacios de identificadores, y la tienda del legacy no se deduce de la del v2.');

            return null;
        }

        $asOf = $this->fecha();

        $stockValues = $this->option('stock-values');

        if ($stockValues !== null && $stockValues !== '' && (! is_file($stockValues) || ! is_readable($stockValues))) {
            $this->error("El fichero de valores '{$stockValues}' no existe o no se puede leer.");

            return null;
        }

        return [
            'modo' => 'legacy',
            'descripcion' => sprintf(
                'extraidas del legacy (tienda #%d del legacy, fecha %s)',
                (int) $legacyStore,
                $asOf,
            ),
            'csv' => null,
            'legacy_store' => (int) $legacyStore,
            'as_of' => $asOf,
            'stock_values' => $stockValues,
        ];
    }

    /**
     * La FECHA de negocio del corte: la que viajan las cifras extraidas.
     *
     * Y LA VALIDA LA EXTRACCION, que es la que la usa: una fecha que no vale
     * la dice el comando que la pide, y el ensayo no tiene dos reglas para lo
     * mismo.
     */
    private function fecha(): string
    {
        $valor = $this->option('as-of');

        if ($valor === null || $valor === '') {
            return now()->format('Y-m-d');
        }

        return (string) $valor;
    }

    /**
     * El DIRECTORIO del catalogo: el que produce la extraccion del legacy.
     *
     * Es OPCIONAL: si no viene, el ensayo no carga el catalogo y se limita a
     * COMPROBAR que el que ya esta cargado sirve (que es lo que importa: el
     * dia necesita un catalogo, de donde venga).
     */
    private function catalogue(): ?string
    {
        $valor = $this->option('catalogue');

        if ($valor === null || $valor === '') {
            return null;
        }

        if (! is_dir($valor)) {
            $this->error("El directorio del catalogo '{$valor}' no existe.");

            return null;
        }

        return (string) $valor;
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
