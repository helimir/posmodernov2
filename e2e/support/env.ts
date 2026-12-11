/**
 * EL ENTORNO DEL E2E: el servidor, la base de datos y las credenciales.
 *
 * REGLA que fija este fichero: *el E2E habla con SU PROPIA base de datos*.
 *
 * La base de desarrollo se llama `pos_moderno_v2` (lo dice el `.env` de la
 * maquina) y el E2E corre un `migrate:fresh`: si apuntara a la de desarrollo,
 * una corrida local BORRARIA el trabajo del dia. Por eso la base del E2E
 * tiene su propio nombre, y ese nombre es el que se comprueba antes de
 * tocar una sola fila.
 */

/**
 * El HOST del servidor del E2E: la maquina, nunca la red.
 */
export const HOST = '127.0.0.1';

/**
 * El PUERTO del servidor del E2E.
 *
 * El 8123 y no el 8000: el 8000 es el del servidor de desarrollo, y el E2E
 * no puede pisar el servidor que alguien tiene abierto en otra pestana.
 */
export const PORT = Number(process.env.E2E_PORT ?? 8123);

/**
 * La URL base del servidor del E2E.
 */
export const BASE_URL = `http://${HOST}:${PORT}`;

/**
 * LA BASE DE DATOS DEL E2E.
 *
 * El nombre tiene que acabar en `_e2e`, y esa es la COMPROBACION que hace el
 * propio PHP antes de sembrar: una base que no se llama asi no se toca, ni
 * por accidente ni por una variable de entorno mal puesta.
 */
export const DATABASE = process.env.E2E_DATABASE ?? 'pos_moderno_v2_e2e';

/**
 * EL CAJERO de la semilla: el que entra por el mostrador.
 */
export const CASHIER = {
    email: 'cashier@example.com',
    password: 'password',
};

/**
 * EL SUPERVISOR de la semilla: el que puede REABRIR un dia cerrado.
 *
 * REGLA que fija esta constante: *reabrir un dia cerrado es `cash_day.reopen`,
 * y ese permiso NO es del cajero*. El cajero cierra la caja (puede), pero
 * deshacer un cierre sellado es una supervision, y es de quien la puede hacer.
 *
 * Y POR QUE EL E2E LO NECESITA: el recorrido de los TRES ESTADOS cierra la caja
 * del dia, y el cierre es de UNA unidad (una fecha de negocio, una caja): el
 * dia se cierra una vez y no se vuelve a abrir solo. Sin alguien con el
 * permiso de reabrir, el E2E que viene necesita una caja abierta y la
 * encontraria cerrada.
 */
export const SUPERVISOR = {
    email: 'test@example.com',
    password: 'password',
};

/**
 * EL ENTORNO FORZADO del E2E: el del servidor y el de la preparacion.
 *
 * Son las MISMAS variables para los dos, porque el servidor y la base tienen
 * que mirar la MISMA base de datos: si el servidor mirara una y la
 * preparacion otra, el E2E no probaria nada.
 *
 * Y LO QUE NO SE DECIDE AQUI: el servidor de la base (host, puerto, usuario y
 * contrasena) sale del `.env` de cada maquina, porque el E2E habla con el
 * PostgreSQL que esa maquina tiene. Lo unico que se fuerza es el NOMBRE de la
 * base, el interruptor de emision y el almacen de la sesion y de la cache.
 */
export function e2eEnvironment(): Record<string, string> {
    return {
        ...(process.env as Record<string, string>),
        APP_URL: BASE_URL,
        DB_DATABASE: DATABASE,
        // EL INTERRUPTOR DE EMISION ENCENDIDO: el comprobante sale emitido,
        // con su numero y su numero de control, y el E2E lo comprueba.
        FISCAL_EMISSION_ENABLED: 'true',
        // El DESPLIEGUE de pruebas: es el que la semilla siembra.
        FISCAL_ENVIRONMENT: 'testing',
        // La SESION en la base de datos: el contexto del navegador es el que
        // la mantiene, y con el almacen en memoria el login no sobrevive a la
        // peticion siguiente.
        SESSION_DRIVER: 'database',
        // La CACHE y la COLA en memoria: el E2E no necesita Redis, y una
        // dependencia menos es una causa de intermitencia menos.
        CACHE_STORE: 'array',
        QUEUE_CONNECTION: 'sync',
        // Los TRABAJADORES del servidor de PHP: el de desarrollo es de uno
        // solo, y el navegador abre varias conexiones a la vez.
        PHP_CLI_SERVER_WORKERS: '4',
    };
}
