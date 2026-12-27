<?php

/*
|--------------------------------------------------------------------------
| Los REQUISITOS del despliegue
|--------------------------------------------------------------------------
|
| Lo que el despliegue tiene que cumplir, como DATO y no como codigo: las
| rutas, las extensiones, las versiones y los interruptores con el estado que
| declara la instalacion.
|
| Y ESTA CONFIGURACION NO ES DEL DOMINIO: es la lista de comprobaciones de
| `ops:check-deployment`, la puerta que dice si el despliegue esta listo. Los
| interruptores se DECLARAN aqui (con su estado por defecto) y no se cambian:
| cambiarlos es decision del mantenedor, no del codigo.
|
*/

return [

    /*
    |--------------------------------------------------------------------------
    | El MANIFIESTO de Vite
    |--------------------------------------------------------------------------
    |
    | Sin el, las paginas no renderizan: Vite lanza su
    | `ViteManifestNotFoundException` y el fallo se lee como un defecto de la
    | aplicacion cuando en realidad es del despliegue. Lo genera
    | `npm ci && npm run build`.
    |
    */
    'manifest_path' => public_path('build/manifest.json'),

    /*
    |--------------------------------------------------------------------------
    | El ALMACENAMIENTO
    |--------------------------------------------------------------------------
    |
    | La carpeta que el servidor web tiene que poder escribir, y las carpetas
    | de dentro que el framework usa: las vistas compiladas, las sesiones, la
    | cache de archivos y los logs.
    |
    */
    'storage_path' => storage_path(),

    'storage_directories' => [
        'framework/cache/data',
        'framework/sessions',
        'framework/views',
        'logs',
    ],

    /*
    |--------------------------------------------------------------------------
    | Las MIGRACIONES
    |--------------------------------------------------------------------------
    |
    | Las migraciones que el despliegue tiene que tener aplicadas. La base se
    | migra con `php artisan migrate --seed`: el esquema lo dan las
    | migraciones y los datos los seeders.
    |
    */
    'migrations_path' => database_path('migrations'),

    /*
    |--------------------------------------------------------------------------
    | Las EXTENSIONES de PHP
    |--------------------------------------------------------------------------
    |
    | Las que el arbol de dependencias exige de verdad: `pdo_pgsql` (la base es
    | PostgreSQL), `intl` (el renderizador ESC/POS lo exige), y las que exige
    | el framework. `bcmath` NO esta en la lista porque el motor de decimal
    | tiene un equivalente en PHP puro: es una recomendacion, no un requisito.
    |
    */
    'required_extensions' => [
        'pdo_pgsql',
        'intl',
        'json',
        'mbstring',
        'ctype',
        'openssl',
        'tokenizer',
        'fileinfo',
        'filter',
        'session',
        'pcre',
        'dom',
        'libxml',
        'xml',
        'zlib',
    ],

    /*
    |--------------------------------------------------------------------------
    | Las VERSIONES
    |--------------------------------------------------------------------------
    |
    | El motor de produccion es PostgreSQL 17 y PHP 8.2. SQLite NO es una
    | opcion: el bloqueo de filas y la reserva fiscal no se prueban igual.
    |
    */
    'min_php_version' => '8.2',

    'min_database_version' => 17,

    /*
    |--------------------------------------------------------------------------
    | La URL DE EJEMPLO
    |--------------------------------------------------------------------------
    |
    | El valor que trae `.env.example`. La URL publica sale del papel (el QR
    | del comprobante) y del enlace de consulta, asi que una URL de ejemplo es
    | un papel que no lleva a ninguna parte.
    |
    */
    'example_app_url' => 'http://localhost',

    /*
    |--------------------------------------------------------------------------
    | Los INTERRUPTORES de modulo
    |--------------------------------------------------------------------------
    |
    | Cada interruptor con el estado que declara la instalacion y el aviso que
    | se lee cuando NO esta en ese estado. La regla es la misma para todos:
    | un interruptor fuera de su estado por defecto no es un despliegue roto,
    | es una decision que alguien tiene que revisar.
    |
    */
    'switches' => [

        'FISCAL_EMISSION_ENABLED' => [
            'label' => 'La emision fiscal',
            'config' => 'fiscal.emission_enabled',
            'default' => false,
            'aviso' => 'encenderla antes de que el canal del pais este validado emite comprobantes que nadie puede emitir',
        ],

        'SYNC_ENABLED' => [
            'label' => 'El protocolo de sync del legacy',
            'config' => 'sync.enabled',
            'default' => false,
            'aviso' => 'encenderlo hace que el maestro acepte lotes de los terminales legacy: es el canal del corte, y el corte lo enciende el mantenedor el dia del corte',
        ],

        'SYNC_LEGACY_ADAPTER_ENABLED' => [
            'label' => 'El adaptador del terminal legacy',
            'config' => 'sync.legacy_adapter_enabled',
            'default' => false,
            'aviso' => 'encenderlo traduce y aplica lotes del legacy: el mapa de traduccion tiene que estar sembrado y auditado antes',
        ],

        'PRINT_LAN_AGENT_ENABLED' => [
            'label' => 'El agente de impresion LAN',
            'config' => 'print.lan_agent_enabled',
            'default' => false,
            'aviso' => 'encenderlo deja que los agentes saquen tickets: el destino y la rotacion del token tienen que estar validados antes',
        ],

        'FISCAL_DELIVERY_ENABLED' => [
            'label' => 'La entrega del comprobante al cliente',
            'config' => 'fiscal.delivery_enabled',
            'default' => true,
            'aviso' => 'apagarla deja los comprobantes emitidos sin entregar: el acuse de entrega no llega nunca',
        ],

        'PRINT_REQUIRE_TLS' => [
            'label' => 'El TLS del canal del agente LAN',
            'config' => 'print.require_tls',
            'default' => true,
            'aviso' => 'apagarlo deja el token del agente y los datos fiscales del ticket viajando en claro por la red',
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | El PLAN del planificador
    |--------------------------------------------------------------------------
    |
    | Las tareas que tienen que correr solas. El plan vive en
    | `App\Console\Schedule\PosSchedule`, y esta lista es lo que el comando
    | comprueba: el planificador tiene que estar CONFIGUREDADO con ellas, y
    | vivo es otra cosa que el comando no puede saber.
    |
    */
    'scheduled_commands' => [
        'ops:print-lease-sweep',
        'ops:print-pump',
        'ops:emit-fiscal',
        'ops:deliver-receipts',
        'ops:deliver-quotations',
        'ops:deliver-enrollment-notices',
        'ops:expire-enrollment-requests',
        'ops:backup',
        'ops:audit-purge',
    ],

];
