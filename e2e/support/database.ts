import { execFileSync } from 'node:child_process';

import { e2eEnvironment } from './env';

/**
 * LA PREPARACION DE LA BASE DEL E2E: crearla, mirarla y sembrarla.
 *
 * REGLA que fija este fichero: *el E2E NUNCA toca la base de desarrollo*.
 *
 * El `migrate:fresh` DROPA todas las tablas, y el `.env` de la maquina
 * apunta a `pos_moderno_v2`: sin un nombre propio, una corrida del E2E en
 * local borraria el trabajo del dia. Por eso el nombre de la base se comprueba
 * ANTES de sembrar, y la comprobacion esta en el PHP (que es quien borra), no
 * solo en el TypeScript (que es quien llama).
 */

/**
 * La COMPROBACION del nombre de la base, en PHP.
 *
 * REGLA que fija este fragmento: *la base tiene que llamarse `..._e2e`*. Un
 * nombre que no acaba asi no es una base de E2E, y el proceso sale con codigo
 * 2 sin tocar nada.
 */
const GUARD = `
    $name = (string) config('database.connections.pgsql.database');

    if (! preg_match('/^[a-z0-9_]+$/', $name) || ! str_ends_with($name, '_e2e')) {
        fwrite(STDERR, "The E2E refuses to touch the database '{$name}': an E2E database ends in '_e2e'.\\n");
        exit(2);
    }
`;

/**
 * La CREACION de la base, si no existe.
 *
 * El `migrate:fresh` de PostgreSQL no crea la base: la base la crea el
 * servidor. En la CI la crea el servicio de PostgreSQL (con su
 * `POSTGRES_DB`), y en local la crea este metodo.
 */
const CREATE = `${GUARD}
    $conexion = config('database.connections.pgsql');

    $administrador = new PDO(
        sprintf('pgsql:host=%s;port=%s;dbname=postgres', $conexion['host'], $conexion['port']),
        (string) $conexion['username'],
        (string) $conexion['password'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );

    $existe = $administrador->prepare('SELECT 1 FROM pg_database WHERE datname = ?');
    $existe->execute([$name]);

    if ($existe->fetchColumn() === false) {
        $administrador->exec('CREATE DATABASE "'.$name.'"');
        echo "CREATED\\n";

        return;
    }

    echo "EXISTS\\n";
`;

/**
 * EL ESTADO de la base: si esta PREPARADA para el E2E o no.
 *
 * REGLA que fija este fragmento: *preparada es con el cajero sembrado, con el
 * efectivo de la tienda y SIN caja del dia abierta*.
 *
 * La caja abierta es la senal de que el E2E ya corrio (el flujo abre la caja
 * del dia para cobrar). Sin esa senal, una corrida interrupted deja la base a
 * medias y la siguiente arrancaria con un dia ya abierto: el rechazo del
 * cobro (que el E2E comprueba) no se podria ver.
 *
 * Y EL EFECTIVO entra en la comprobacion porque es parte del ESCENARIO: si la
 * semilla cambia (o si la base es de antes de un cambio), el E2E vuelve a
 * sembrar y no se prueba contra una instalacion vieja.
 */
const STATE = `${GUARD}
    try {
        $cajero = \\App\\Models\\User::where('email', 'cashier@example.com')->exists();
        $cajas = \\Illuminate\\Support\\Facades\\DB::table('cash_registers')->count();
        $efectivo = \\Illuminate\\Support\\Facades\\DB::table('payment_methods')
            ->where('type', 'cash')
            ->whereIn('id', \\Illuminate\\Support\\Facades\\DB::table('payment_method_stores')
                ->where('status', 'active')
                ->select('payment_method_id'))
            ->exists();

        echo json_encode(['cashier' => $cajero, 'registers' => $cajas, 'cash' => $efectivo]);
    } catch (\\Throwable $fallo) {
        echo json_encode(['cashier' => false, 'registers' => 0, 'cash' => false]);
    }
`;

/**
 * Corre un fragmento de PHP con la aplicacion arrancada.
 *
 * El fragmento se evalua con `artisan tinker`, que arranca la aplicacion
 * entera: asi el `.env` de la maquina aporta el servidor de la base (host,
 * puerto, usuario y contrasena) y el entorno del E2E aporta el NOMBRE de la
 * base, que es lo unico que se fuerza.
 *
 * @param  code  El PHP que se evalua.
 * @return La salida del comando.
 */
function php(code: string): string {
    return execFileSync('php', ['artisan', 'tinker', `--execute=${code}`], {
        cwd: process.cwd(),
        env: e2eEnvironment(),
        encoding: 'utf8',
        stdio: ['ignore', 'pipe', 'pipe'],
    });
}

/**
 * La base del E2E EXISTE: si no, se crea.
 */
export function ensureDatabase(): void {
    const salida = php(CREATE).trim();

    console.log(`[e2e] La base del E2E (${salida.split('\n').pop() ?? ''}).`);
}

/**
 * El ESTADO de la base del E2E.
 *
 * @return {{ cashier: boolean; registers: number; cash: boolean }}
 */
export function databaseState(): { cashier: boolean; registers: number; cash: boolean } {
    const salida = php(STATE).trim();
    const ultimo = salida.slice(salida.lastIndexOf('{'));

    try {
        return JSON.parse(ultimo) as { cashier: boolean; registers: number; cash: boolean };
    } catch {
        return { cashier: false, registers: 0, cash: false };
    }
}

/**
 * La base del E2E esta PREPARADA: con el cajero sembrado, con el efectivo de
 * la tienda y sin caja del dia abierta.
 */
export function isPrepared(): boolean {
    const estado = databaseState();

    return estado.cashier && estado.cash && estado.registers === 0;
}

/**
 * SEMBRA la base del E2E: el esquema y los datos, desde cero.
 *
 * El `migrate:fresh --seed` es el camino de instalacion del repositorio, y
 * aqui corre sobre la base del E2E y no sobre la de desarrollo.
 */
export function seed(): void {
    execFileSync('php', ['artisan', 'migrate:fresh', '--seed', '--force'], {
        cwd: process.cwd(),
        env: e2eEnvironment(),
        encoding: 'utf8',
        stdio: ['ignore', 'pipe', 'pipe'],
    });
}
