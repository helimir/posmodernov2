<?php

namespace App\Support\Deployment;

use App\Console\Schedule\PosSchedule;
use App\Domain\Stores\BusinessStores;
use App\Support\I18n\CatalogIntegrity;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Redis;
use Throwable;

/**
 * La LISTA de comprobaciones del despliegue.
 *
 * REGLA que fija: *el despliegue se comprueba desde dentro, y lo que se
 * comprueba se DICE con su nombre*. Cada comprobacion mira una precondicion y
 * devuelve su veredicto: esta, avisa, o falta.
 *
 * Y ESTA CLASE NO ES EL DOMINIO: no habla de ventas, ni de STOCK, ni de
 * comprobantes fiscales. Habla de FICHEROS, de CONFIGURACION, de la BASE y de
 * los PROCESOS: las precondiciones que tienen que estar antes de que el
 * sistema sirva a nadie.
 *
 * Y NO MIENTE: comprueba lo que se puede comprobar desde el propio servidor.
 * De lo que solo se puede saber desde fuera (si el trabajador de la cola esta
 * VIVO, si el cron del planificador esta VIVO) SOLO dice que estan
 * CONFIGUREDADOS, y dice como se arrancan. Un comando que dice "todo bien" de
 * algo que no ha mirado es un comando que no sirve para nada.
 */
final readonly class DeploymentReadiness
{
    public function __construct(
        private Connection $connection,
        private CatalogIntegrity $integridad,
    ) {}

    /**
     * TODAS las comprobaciones, en el orden en que se leen.
     *
     * @return list<DeploymentCheck>
     */
    public function checks(): array
    {
        $checks = [];

        $checks[] = $this->manifest();
        $checks[] = $this->applicationKey();
        $checks[] = $this->publicUrl();
        $checks[] = $this->applicationEnvironment();
        $checks[] = $this->databaseDriver();
        $checks[] = $this->databaseVersion();
        $checks[] = $this->databaseMigrations();
        $checks[] = $this->redis();
        $checks[] = $this->phpExtensions();
        $checks[] = $this->storage();
        $checks[] = $this->catalogo();
        $checks[] = $this->tiendaDeDemostracion();

        // Los INTERRUPTORES: uno por interruptor, para que cada uno se lea con
        // su nombre de variable de entorno y no en un bloque de texto.
        foreach ($this->moduleSwitches() as $switch) {
            $checks[] = $switch;
        }

        $checks[] = $this->queueWorker();
        $checks[] = $this->scheduler();
        $checks[] = $this->mailTransport();

        return $checks;
    }

    /**
     * El MANIFIESTO de Vite.
     *
     * Sin el, las paginas NO RENDERIZAN: Vite lanza su
     * `ViteManifestNotFoundException` y el fallo se lee como un defecto de la
     * aplicacion cuando en realidad es del despliegue.
     */
    private function manifest(): DeploymentCheck
    {
        $path = (string) config('deployment.manifest_path');

        if (! is_file($path)) {
            return new DeploymentCheck(
                'manifest',
                'El manifiesto de Vite',
                DeploymentCheck::FAILED,
                "No existe {$path}. Sin el, las paginas no renderizan. Se genera con `npm ci && npm run build`.",
            );
        }

        return new DeploymentCheck(
            'manifest',
            'El manifiesto de Vite',
            DeploymentCheck::OK,
            "Existe ({$path}).",
        );
    }

    /**
     * La CLAVE de la aplicacion.
     *
     * Sin clave no hay sesiones ni cookies: la sesion no se puede cifrar. Y la
     * clave que trae el ejemplo esta VACIA, y una clave vacia es la que se
     * cuela en un despliegue que nadie reviso.
     */
    private function applicationKey(): DeploymentCheck
    {
        $label = 'La clave de la aplicacion (APP_KEY)';

        $key = trim((string) config('app.key'));

        if ($key === '') {
            return new DeploymentCheck(
                'app_key',
                $label,
                DeploymentCheck::FAILED,
                'APP_KEY esta vacio: las sesiones y las cookies no se pueden cifrar. Se genera con `php artisan key:generate`.',
            );
        }

        // Y tiene que ser una clave que Laravel pueda usar: 32 BYTES en
        // base64. Una cadena cualquiera no es una clave: es un texto que
        // rompe el cifrado en la primera peticion.
        $base64 = str_starts_with($key, 'base64:') ? substr($key, 7) : $key;

        $bytes = base64_decode($base64, true);

        if ($bytes === false || strlen($bytes) !== 32) {
            return new DeploymentCheck(
                'app_key',
                $label,
                DeploymentCheck::FAILED,
                'APP_KEY no es una clave valida: tiene que ser 32 bytes en base64. Se genera con `php artisan key:generate`.',
            );
        }

        return new DeploymentCheck(
            'app_key',
            $label,
            DeploymentCheck::OK,
            'Puesta.',
        );
    }

    /**
     * La URL PUBLICA del despliegue.
     *
     * Y DE DONDE SALE EL QR: el papel lleva una direccion COMPLETA, y del
     * papel no se navega a una ruta relativa. Una URL de ejemplo es un papel
     * que no lleva a ninguna parte, y un token que protege sin URL es un
     * token al que nadie llega.
     */
    private function publicUrl(): DeploymentCheck
    {
        $label = 'La URL publica (APP_URL)';

        $url = trim((string) config('app.url'));

        if ($url === '') {
            return new DeploymentCheck(
                'app_url',
                $label,
                DeploymentCheck::FAILED,
                'APP_URL esta vacio: el QR del comprobante y el enlace de consulta se construyen con ella, y sin URL no hay a donde llevan.',
            );
        }

        $partes = parse_url($url);

        $esUrl = is_array($partes)
            && isset($partes['scheme'], $partes['host'])
            && in_array(strtolower((string) $partes['scheme']), ['http', 'https'], true)
            && trim((string) $partes['host']) !== '';

        if (! $esUrl) {
            return new DeploymentCheck(
                'app_url',
                $label,
                DeploymentCheck::FAILED,
                "APP_URL no es una URL absoluta con http o https ('{$url}'). El QR del comprobante necesita una direccion completa.",
            );
        }

        if ($url === (string) config('deployment.example_app_url')) {
            return new DeploymentCheck(
                'app_url',
                $label,
                DeploymentCheck::FAILED,
                "APP_URL sigue siendo la de ejemplo ('{$url}'): el QR del comprobante lleva una direccion que no lleva a ninguna parte. Pon la URL publica del despliegue.",
            );
        }

        // Y EN PRODUCCION, CON TLS: el canal del agente lo exige, y el
        // comprobante lleva datos fiscales.
        if (config('app.env') === 'production' && strtolower((string) $partes['scheme']) !== 'https') {
            return new DeploymentCheck(
                'app_url',
                $label,
                DeploymentCheck::FAILED,
                'APP_URL es http y APP_ENV=production: el comprobante y el token del agente viajan sin cifrar. El despliegue publico va con https.',
            );
        }

        return new DeploymentCheck(
            'app_url',
            $label,
            DeploymentCheck::OK,
            "Es '{$url}'.",
        );
    }

    /**
     * El ENTORNO de la aplicacion.
     *
     * Y EL DEBUG: encendido en produccion, los errores muestran la traza al
     * usuario, con el nombre de la tabla, la consulta y el fichero.
     */
    private function applicationEnvironment(): DeploymentCheck
    {
        $label = 'El entorno de la aplicacion';

        $environment = (string) config('app.env');
        $debug = (bool) config('app.debug');

        if ($environment === 'production' && $debug) {
            return new DeploymentCheck(
                'environment',
                $label,
                DeploymentCheck::WARNING,
                'APP_ENV=production y APP_DEBUG encendido: los errores muestran la traza al usuario.',
            );
        }

        if ($environment !== 'production') {
            return new DeploymentCheck(
                'environment',
                $label,
                DeploymentCheck::OK,
                "APP_ENV={$environment} (el despliegue de produccion va en APP_ENV=production).",
            );
        }

        return new DeploymentCheck(
            'environment',
            $label,
            DeploymentCheck::OK,
            'APP_ENV=production y APP_DEBUG apagado.',
        );
    }

    /**
     * El MOTOR de la base de datos.
     *
     * Y NO SQLite: el bloqueo de filas y la reserva fiscal no se prueban
     * igual, y un despliegue sobre SQLite es un despliegue que no es el que
     * se ha probado.
     */
    private function databaseDriver(): DeploymentCheck
    {
        $label = 'El motor de la base de datos';

        $driver = (string) config('database.default');

        if ($driver !== 'pgsql') {
            return new DeploymentCheck(
                'database_driver',
                $label,
                DeploymentCheck::FAILED,
                "El motor de la base es '{$driver}': el motor de produccion es PostgreSQL. SQLite no vale: el bloqueo de filas y la reserva fiscal no se prueban igual.",
            );
        }

        return new DeploymentCheck(
            'database_driver',
            $label,
            DeploymentCheck::OK,
            'PostgreSQL.',
        );
    }

    /**
     * La VERSION de PostgreSQL.
     */
    private function databaseVersion(): DeploymentCheck
    {
        $label = 'La version de PostgreSQL';

        $minimum = (int) config('deployment.min_database_version');

        try {
            $version = trim((string) $this->connection->scalar('show server_version'));
        } catch (Throwable $e) {
            return new DeploymentCheck(
                'database_version',
                $label,
                DeploymentCheck::FAILED,
                'La base de datos no responde: '.$e->getMessage(),
            );
        }

        $major = (int) explode('.', $version)[0];

        if ($major < $minimum) {
            return new DeploymentCheck(
                'database_version',
                $label,
                DeploymentCheck::FAILED,
                "PostgreSQL {$version}: el motor de produccion es PostgreSQL {$minimum}.",
            );
        }

        return new DeploymentCheck(
            'database_version',
            $label,
            DeploymentCheck::OK,
            "PostgreSQL {$version}.",
        );
    }

    /**
     * La BASE esta migrada.
     *
     * Y COMPRUEBA CADA MIGRACION, no solo que la tabla `migrations` exista: una
     * base con el esquema a medias es una base que falla en la primera venta
     * que toca una tabla nueva.
     */
    private function databaseMigrations(): DeploymentCheck
    {
        $label = 'La base esta migrada';

        try {
            $aplicadas = $this->connection->table('migrations')->pluck('migration')->all();
        } catch (Throwable $e) {
            return new DeploymentCheck(
                'migrations',
                $label,
                DeploymentCheck::FAILED,
                'La base no tiene el esquema: '.$e->getMessage().' Se migra con `php artisan migrate --seed`.',
            );
        }

        $path = rtrim((string) config('deployment.migrations_path'), '/');

        $ficheros = is_dir($path) ? scandir($path) : [];

        $esperadas = array_values(array_map(
            static fn (string $fichero): string => basename($fichero, '.php'),
            array_filter((array) $ficheros, static fn (string $f): bool => str_ends_with($f, '.php'))
        ));

        $faltan = array_values(array_diff($esperadas, array_map('strval', $aplicadas)));

        if ($faltan !== []) {
            $primeras = array_slice($faltan, 0, 3);

            return new DeploymentCheck(
                'migrations',
                $label,
                DeploymentCheck::FAILED,
                'Faltan '.count($faltan).' migraciones ('.implode(', ', $primeras).($faltan !== $primeras ? ', ...' : '').'). Se migra con `php artisan migrate --seed`.',
            );
        }

        return new DeploymentCheck(
            'migrations',
            $label,
            DeploymentCheck::OK,
            count($esperadas).' migraciones aplicadas.',
        );
    }

    /**
     * REDIS responde.
     *
     * De el dependen la cache, la cola y los nonces del sync del legacy.
     */
    private function redis(): DeploymentCheck
    {
        $label = 'Redis';

        try {
            $respuesta = Redis::connection()->ping();
        } catch (Throwable $e) {
            return new DeploymentCheck(
                'redis',
                $label,
                DeploymentCheck::FAILED,
                'Redis no responde: '.$e->getMessage().' La cache, la cola y los nonces del sync dependen de el.',
            );
        }

        if ($respuesta === false || $respuesta === null) {
            return new DeploymentCheck(
                'redis',
                $label,
                DeploymentCheck::FAILED,
                'Redis no responde: el ping no devolvio nada. La cache, la cola y los nonces del sync dependen de el.',
            );
        }

        return new DeploymentCheck(
            'redis',
            $label,
            DeploymentCheck::OK,
            'Responde.',
        );
    }

    /**
     * Las EXTENSIONES de PHP.
     */
    private function phpExtensions(): DeploymentCheck
    {
        $label = 'Las extensiones de PHP';

        $requeridas = array_values((array) config('deployment.required_extensions'));

        $faltan = array_values(array_filter(
            $requeridas,
            static fn (string $extension): bool => ! extension_loaded($extension)
        ));

        if ($faltan !== []) {
            return new DeploymentCheck(
                'extensions',
                $label,
                DeploymentCheck::FAILED,
                'Faltan las extensiones de PHP: '.implode(', ', $faltan).'.',
            );
        }

        $minimum = (string) config('deployment.min_php_version');

        if (version_compare(PHP_VERSION, $minimum, '<')) {
            return new DeploymentCheck(
                'extensions',
                $label,
                DeploymentCheck::FAILED,
                'PHP '.PHP_VERSION.': el minimo es PHP '.$minimum.'.',
            );
        }

        return new DeploymentCheck(
            'extensions',
            $label,
            DeploymentCheck::OK,
            count($requeridas).' extensiones, PHP '.PHP_VERSION.'.',
        );
    }

    /**
     * El ALMACENAMIENTO es escribible.
     *
     * Y POR EL SERVIDOR WEB, no por el usuario del shell: el que escribe es el
     * proceso que sirve la pagina, y sus permisos no son los del administrador.
     */
    private function storage(): DeploymentCheck
    {
        $label = 'El almacenamiento es escribible';

        $root = (string) config('deployment.storage_path');

        if (! is_dir($root) || ! is_writable($root)) {
            return new DeploymentCheck(
                'storage',
                $label,
                DeploymentCheck::FAILED,
                "El almacenamiento no es escribible ({$root}). El servidor web, no el usuario del shell, tiene que poder escribir en el.",
            );
        }

        $problems = [];

        foreach ((array) config('deployment.storage_directories') as $directory) {
            $path = $root.'/'.$directory;

            if (! is_dir($path)) {
                $problems[] = "falta {$directory}";

                continue;
            }

            if (! is_writable($path)) {
                $problems[] = "no se puede escribir en {$directory}";
            }
        }

        if ($problems !== []) {
            return new DeploymentCheck(
                'storage',
                $label,
                DeploymentCheck::FAILED,
                'El almacenamiento tiene problemas: '.implode('; ', $problems).'.',
            );
        }

        return new DeploymentCheck(
            'storage',
            $label,
            DeploymentCheck::OK,
            'Escribible.',
        );
    }

    /**
     * El CATALOGO del copy: el de la base es el del CODIGO.
     *
     * REGLA que fija esta comprobacion: *la instalacion avisa si su catalogo
     * NO es el del codigo*. Con el MISMO criterio que el E2E (la F3-27): el
     * catalogo del codigo (el que declara el sembrador) contra el de la base
     * (el que resuelve el motor).
     *
     * Y POR QUE ES UNA COMPROBACION DEL DESPLIEGUE: el E2E lo comprueba, pero
     * el E2E es una puerta de la CI. El que instala el sistema en la tienda
     * del cliente no pasa por el E2E, y una base con el catalogo atrasado
     * servia las CLAVES en crudo (`pos.cart.title` en vez de "Carrito") sin
     * que nadie se enterara. Un despliegue que no se puede usar no esta
     * listo, aunque todo lo demas este en su sitio.
     *
     * Y LO QUE SE DICE: la clave que falta, SU AREA y el idioma. Un "el
     * catalogo esta atrasado" sin nombres obliga a otra ronda de busqueda.
     */
    private function catalogo(): DeploymentCheck
    {
        $label = 'El catalogo del copy';

        $faltan = $this->integridad->missingKeysByLocale();

        if ($faltan !== []) {
            $detalle = [];

            foreach ($faltan as $locale => $claves) {
                $nombres = [];

                foreach (array_slice($claves, 0, 10) as $clave) {
                    $nombres[] = $clave['key']." (area '".$clave['area']."')";
                }

                if (count($claves) > 10) {
                    $nombres[] = '... y '.(count($claves) - 10).' clave(s) mas.';
                }

                $detalle[] = "idioma '{$locale}': ".implode(', ', $nombres);
            }

            return new DeploymentCheck(
                'catalog',
                $label,
                DeploymentCheck::FAILED,
                'El catalogo de la base NO es el del codigo: faltan '.array_sum(array_map('count', $faltan)).' clave(s) ('
                    .implode(' | ', $detalle).'). Se siembra con `php artisan db:seed --class=LanguageCatalogSeeder`.',
            );
        }

        $idiomas = [];

        foreach ($this->integridad->declaredLocales() as $locale) {
            $idiomas[] = $locale.' ('.$this->integridad->declaredKeys($locale).' claves)';
        }

        return new DeploymentCheck(
            'catalog',
            $label,
            DeploymentCheck::OK,
            'El catalogo de la base es el del codigo: '.implode(', ', $idiomas).'.',
        );
    }

    /**
     * La TIENDA DE DEMOSTRACION.
     *
     * REGLA que fija esta comprobacion: *una tienda de demostracion ACTIVA se
     * avisa, y no se bloquea*. Un dato de una instalacion real se avisa: quien
     * decide es la persona, no el script. Y el aviso dice QUE HAY QUE HACER,
     * porque un aviso sin remedio obliga a otra ronda de busqueda.
     *
     * Y POR QUE AVISA Y NO FALLA: la tienda de demostracion la siembran los
     * sembradores, asi que esta en la base recien sembrada (y en la
     * instalacion de demostracion, donde es la tienda donde se cobra). Fallar
     * por su presencia seria romper la instalacion de demostracion; avisar la
     * deja en manos de quien despliega.
     *
     * Y LA REGLA DE QUE TIENDA ES DE DEMOSTRACION LA DICE `BusinessStores`: el
     * despliegue no tiene su propia nocion de tienda de demostracion.
     */
    private function tiendaDeDemostracion(): DeploymentCheck
    {
        $label = 'La tienda de demostracion';

        $demostraciones = (new BusinessStores($this->connection))->demoStores();

        if ($demostraciones === []) {
            return new DeploymentCheck(
                'demo_store',
                $label,
                DeploymentCheck::OK,
                'Ninguna tienda de demostracion esta activa.',
            );
        }

        $nombres = implode(', ', array_map(
            static fn (array $tienda): string => '#'.$tienda['id'].' ('.$tienda['name'].')',
            $demostraciones
        ));

        return new DeploymentCheck(
            'demo_store',
            $label,
            DeploymentCheck::WARNING,
            'Esta ACTIVA: '.$nombres.'. En una instalacion real hay que desactivarla en esta base '
                .'(stores.status = false): no es una tienda del negocio, y el mostrador no la ofrece.',
        );
    }

    /**
     * Los INTERRUPTORES de modulo.
     *
     * Y LA REGLA ES LA MISMA PARA TODOS: un interruptor fuera del estado que
     * declara la instalacion no es un despliegue roto, es una decision que
     * alguien tiene que revisar. El comando AVISA y no falla: quien decide es
     * la persona, no el script.
     *
     * @return list<DeploymentCheck>
     */
    private function moduleSwitches(): array
    {
        $checks = [];

        foreach ((array) config('deployment.switches') as $variable => $switch) {
            $label = (string) $switch['label'];

            $default = (bool) $switch['default'];

            $state = (bool) config((string) $switch['config'], $default);

            if ($state === $default) {
                $checks[] = new DeploymentCheck(
                    'switch_'.strtolower((string) $variable),
                    "{$label} ({$variable})",
                    DeploymentCheck::OK,
                    $default ? 'Encendido, como dice la instalacion.' : 'Apagado, como dice la instalacion.',
                );

                continue;
            }

            $checks[] = new DeploymentCheck(
                'switch_'.strtolower((string) $variable),
                "{$label} ({$variable})",
                DeploymentCheck::WARNING,
                ($state ? 'Esta ENCENDIDO: ' : 'Esta APAGADO: ').(string) $switch['aviso'],
            );
        }

        return $checks;
    }

    /**
     * El TRABAJADOR de la cola.
     *
     * Y LO QUE EL COMANDO NO PUEDE SABER: si el proceso esta VIVO. Lo que si
     * puede comprobar es que la cola esta CONFIGUREDADA para que haya un
     * trabajador (una cola asincrona), y decir como se arranca.
     */
    private function queueWorker(): DeploymentCheck
    {
        $label = 'El trabajador de la cola';

        $driver = (string) config('queue.default');

        if ($driver === 'sync') {
            return new DeploymentCheck(
                'queue',
                $label,
                DeploymentCheck::WARNING,
                "La cola es 'sync': los trabajos se ejecutan dentro de la peticion y NO hay trabajador que arrancar. En produccion la cola es asincrona y se arranca con `php artisan queue:work`.",
            );
        }

        if ($driver === 'database') {
            try {
                $exists = $this->connection->getSchemaBuilder()->hasTable('jobs');
            } catch (Throwable) {
                $exists = false;
            }

            if (! $exists) {
                return new DeploymentCheck(
                    'queue',
                    $label,
                    DeploymentCheck::FAILED,
                    "La cola es 'database' y no hay tabla 'jobs': las migraciones no estan aplicadas.",
                );
            }
        }

        return new DeploymentCheck(
            'queue',
            $label,
            DeploymentCheck::OK,
            "La cola es '{$driver}': hay que arrancar el trabajador con `php artisan queue:work`. Este comando NO puede saber si esta corriendo.",
        );
    }

    /**
     * El PLANIFICADOR.
     *
     * Y EL PLAN SE MONTA AQUI, y no se lee del planificador en caliente: el
     * planificador de Laravel llena los eventos cuando arranca la consola, y
     * un plan que se mira en caliente depende del orden de los comandos. El
     * plan esta en una clase (`PosSchedule`) precisamente para que se pueda
     * comprobar.
     */
    private function scheduler(): DeploymentCheck
    {
        $label = 'El planificador';

        $expected = array_values((array) config('deployment.scheduled_commands'));

        $schedule = new Schedule(config('app.timezone'));

        (new PosSchedule)->define($schedule);

        $declared = array_map(
            static fn ($event): string => (string) $event->command,
            $schedule->events()
        );

        $missing = [];

        foreach ($expected as $command) {
            if (! $this->declara($declared, $command)) {
                $missing[] = $command;
            }
        }

        if ($missing !== []) {
            return new DeploymentCheck(
                'scheduler',
                $label,
                DeploymentCheck::FAILED,
                'El plan no declara: '.implode(', ', $missing).'.',
            );
        }

        return new DeploymentCheck(
            'scheduler',
            $label,
            DeploymentCheck::OK,
            'El plan declara '.count($expected).' tareas. El planificador se arranca con `php artisan schedule:run` cada minuto; este comando NO puede saber si el cron esta vivo.',
        );
    }

    /**
     * El plan DECLARA este comando.
     *
     * Y LA DECLARACION NO ES EL NOMBRE A SECAS: Laravel compone la linea que
     * se ejecuta (`"php" "artisan" ops:print-pump`), con el binario delante y
     * los parametros detras. El nombre se busca como una palabra entera, para
     * que un comando no se confunda con otro que lo lleva dentro.
     *
     * @param  list<string>  $declared
     */
    private function declara(array $declared, string $command): bool
    {
        $pattern = '/(^|[\s"\'])'.preg_quote($command, '/').'(?=[\s"\']|$)/';

        foreach ($declared as $declaration) {
            if (preg_match($pattern, $declaration) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * El TRANSPORTE del correo.
     *
     * Y LA TRAMPA: con el transporte `log` los correos NO SALEN, se escriben
     * en el log. El acuse de entrega dira "sent" sin que nadie lo recibiera, y
     * ese es el peor estado posible: parece que funciona.
     */
    private function mailTransport(): DeploymentCheck
    {
        $label = 'El transporte del correo';

        $mailer = (string) config('mail.default');

        if (in_array($mailer, ['log', 'array'], true)) {
            return new DeploymentCheck(
                'mail',
                $label,
                DeploymentCheck::WARNING,
                "El transporte del correo es '{$mailer}': los correos NO salen, se escriben en el log. El acuse de entrega diria 'sent' sin que nadie lo recibiera.",
            );
        }

        return new DeploymentCheck(
            'mail',
            $label,
            DeploymentCheck::OK,
            "El transporte del correo es '{$mailer}'.",
        );
    }
}
