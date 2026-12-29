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
 * efectivo de la tienda, SIN caja del dia abierta Y CON EL CATALOGO DEL
 * CODIGO*.
 *
 * La caja abierta es la senal de que el E2E ya corrio (el flujo abre la caja
 * del dia para cobrar). Sin esa senal, una corrida interrupted deja la base a
 * medias y la siguiente arrancaria con un dia ya abierto: el rechazo del
 * cobro (que el E2E comprueba) no se podria ver.
 *
 * Y EL EFECTIVO entra en la comprobacion porque es parte del ESCENARIO: si la
 * semilla cambia (o si la base es de antes de un cambio), el E2E vuelve a
 * sembrar y no se prueba contra una instalacion vieja.
 *
 * Y EL CATALOGO entra porque es lo que la F3-25 dejo escrito: *"EL E2E NO
 * SABE SI EL CATALOGO DE SU BASE ES EL DEL CODIGO"*. Mirando el cajero, el
 * efectivo y el numero de cajas, el E2E daba el catalogo por bueno: una base
 * con el catalogo VIEJO pasaba la preparacion y se caia despues, con un
 * error que no decia que faltaba ni como se arreglaba. Aqui el catalogo se
 * COMPRUEBA contra el del codigo (el que declara el sembrador), y lo que
 * falta se DEVUELVE CON SU NOMBRE y su area.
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

        // EL CATALOGO: el de la base y el del codigo. El idioma es el del
        // CAJERO (el ajuste de la persona), que es el idioma en el que el
        // E2E va a comparar el copy con la pantalla.
        $motor = app(\\App\\Support\\I18n\\TranslationCatalog::class);
        $integridad = app(\\App\\Support\\I18n\\CatalogIntegrity::class);
        $persona = \\App\\Models\\User::where('email', 'cashier@example.com')->first();
        $idioma = $motor->locale($persona);
        $faltan = $integridad->missingKeys($idioma);

        echo 'E2E_STATE:'.json_encode([
            'cashier' => $cajero,
            'registers' => $cajas,
            'cash' => $efectivo,
            'locale' => $idioma,
            'missing' => $faltan,
            'error' => '',
        ]);
    } catch (\\Throwable $fallo) {
        // EL ERROR SE DEVUELVE: una base que no se puede mirar NO es una base
        // preparada, y se dice por que (un error sin texto es un fallo que no
        // se puede arreglar).
        echo 'E2E_STATE:'.json_encode([
            'cashier' => false,
            'registers' => 0,
            'cash' => false,
            'locale' => '',
            'missing' => [],
            'error' => $fallo->getMessage(),
        ]);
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
 */
export interface DatabaseState {
    /** El cajero de la semilla esta sembrado. */
    cashier: boolean;
    /** Las cajas del dia abiertas: cero, porque el E2E todavia no corrio. */
    registers: number;
    /** El efectivo de la tienda esta sembrado. */
    cash: boolean;
    /** El idioma en el que el E2E va a comparar el copy. */
    locale: string;
    /** Las claves del catalogo del codigo que la base NO tiene, con su area. */
    missing: { key: string; area: string }[];
    /** El error al mirar la base, si hubo. */
    error: string;
}

/**
 * La MARCA del estado: lo que separa la salida de `tinker` del JSON.
 *
 * Y POR QUE UNA MARCA y no "el ultimo `{`": el estado lleva las claves que
 * faltan CON su area, y un area es un objeto (`{"key":…,"area":…}`): el
 * ultimo `{` caeria DENTRO del JSON y lo partiria. Una marca es lo que dice
 * "aquí empieza el estado", y no depende de la forma del JSON.
 */
const MARCA = 'E2E_STATE:';

/**
 * El ESTADO de la base del E2E.
 */
export function databaseState(): DatabaseState {
    const salida = php(STATE).trim();
    const posicion = salida.lastIndexOf(MARCA);

    if (posicion === -1) {
        return {
            cashier: false,
            registers: 0,
            cash: false,
            locale: '',
            missing: [],
            error: 'El estado de la base no se pudo leer.',
        };
    }

    try {
        const json = salida
            .slice(posicion + MARCA.length)
            .split('\n')[0]
            .trim();

        return JSON.parse(json) as DatabaseState;
    } catch {
        return { cashier: false, registers: 0, cash: false, locale: '', missing: [], error: 'El estado de la base no se pudo leer.' };
    }
}

/**
 * La base del E2E esta PREPARADA: con el cajero sembrado, con el efectivo de
 * la tienda, sin caja del dia abierta y con el catalogo del codigo.
 */
export function isPrepared(estado: DatabaseState): boolean {
    return estado.cashier && estado.cash && estado.registers === 0 && estado.error === '' && estado.missing.length === 0;
}

/**
 * El CATALOGO de la base es el del CODIGO: no falta ninguna clave declarada.
 *
 * Y ESTO SE COMPRUEBA DESPUES DE SEMBRAR: sembrar es lo que deja la base con
 * el catalogo del codigo, y comprobarlo es lo que dice si lo ha conseguido.
 */
export function catalogueComplete(estado: DatabaseState): boolean {
    return estado.error === '' && estado.missing.length === 0;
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

/**
 * BORRA una tienda de la base del E2E, por su codigo NATURAL.
 *
 * REGLA que fija este fichero: *un E2E que deja estado rompe el E2E que viene
 * despues*. La base del E2E es la de TODOS los ficheros de prueba, y una
 * tienda del negocio que se queda cambia la lista de tiendas que ve la
 * pantalla de las personas (la de demostracion deja de ser la unica, y el rol
 * del cajero no la alcanza). Un E2E que depende del orden de los ficheros es
 * un verde que no es verde.
 *
 * Y EL BORRADO VA POR EL CODIGO NATURAL, con la MISMA COMPROBACION de la base
 * (una base que no se llama `..._e2e` no se toca) y con el codigo COMPROBADO
 * antes de tocar la fila: un codigo escrito a mano en una cadena de SQL es un
 * codigo que puede romperla.
 *
 * @param  code  El codigo natural de la tienda.
 */
export function eliminarTienda(code: string): void {
    if (!/^[A-Za-z0-9_-]+$/.test(code)) {
        throw new Error(`El codigo de la tienda '${code}' no es un codigo natural: no se borra nada.`);
    }

    php(`${GUARD}
        $codigo = '${code}';

        if (! preg_match('/^[A-Za-z0-9_-]+$/', $codigo)) {
            fwrite(STDERR, "El codigo de la tienda no es un codigo natural: no se borra nada.\\n");

            exit(2);
        }

        \\Illuminate\\Support\\Facades\\DB::table('stores')->where('code_name', $codigo)->delete();
    `);
}

/**
 * LAS TABLAS de los maestros del catalogo: las cuatro, y ninguna mas.
 *
 * Y LA LISTA ESTA AQUI y no se adivina: el nombre de la tabla viaja a una
 * cadena de SQL, y un nombre que no esta en la lista no se toca.
 */
const TABLAS_DE_MAESTROS = ['categories', 'brands', 'units', 'boxes'];

/**
 * BORRA un maestro de la base del E2E, por su codigo NATURAL.
 *
 * REGLA que fija esta funcion: *un E2E que deja estado rompe el E2E que viene
 * despues*. Y EL BORRADO VA POR EL CODIGO NATURAL, con la MISMA COMPROBACION
 * de la base (una base que no se llama `..._e2e` no se toca) y con la TABLA Y
 * EL CODIGO COMPROBADOS antes de tocar la fila.
 *
 * @param  tabla  La tabla del maestro: `categories`, `brands`, `units` o
 *                 `boxes`.
 * @param  code  El codigo natural del maestro.
 */
export function eliminarMaestro(tabla: string, code: string): void {
    if (!TABLAS_DE_MAESTROS.includes(tabla)) {
        throw new Error(`La tabla '${tabla}' no es la de un maestro del catalogo: no se borra nada.`);
    }

    if (!/^[A-Za-z0-9_-]+$/.test(code)) {
        throw new Error(`El codigo del maestro '${code}' no es un codigo natural: no se borra nada.`);
    }

    php(`${GUARD}
        $codigo = '${code}';

        if (! preg_match('/^[A-Za-z0-9_-]+$/', $codigo)) {
            fwrite(STDERR, "El codigo del maestro no es un codigo natural: no se borra nada.\\n");

            exit(2);
        }

        \\Illuminate\\Support\\Facades\\DB::table('${tabla}')->where('code', $codigo)->delete();
    `);
}

/**
 * BORRA una moneda de la base del E2E, por su codigo NATURAL.
 *
 * REGLA que fija esta funcion: *un E2E que deja estado rompe el E2E que viene
 * despues*. Y EN LA APLICACION UNA MONEDA NO SE BORRA: aqui se borra la que
 * el E2E mismo creo, porque la base del E2E es la de todos los ficheros de
 * prueba y una moneda de mas ensucia la lista que ve la pantalla.
 *
 * @param  code  El codigo natural de la moneda (tres letras).
 */
export function eliminarMoneda(code: string): void {
    if (!/^[A-Z]{3}$/.test(code)) {
        throw new Error(`El codigo de la moneda '${code}' no es un codigo natural: no se borra nada.`);
    }

    php(`${GUARD}
        $codigo = '${code}';

        if (! preg_match('/^[A-Z]{3}$/', $codigo)) {
            fwrite(STDERR, "El codigo de la moneda no es un codigo natural: no se borra nada.\\n");

            exit(2);
        }

        \\Illuminate\\Support\\Facades\\DB::table('currencies')->where('code', $codigo)->delete();
    `);
}

/**
 * DEJA UNA TASA como estaba: pendiente de confirmar.
 *
 * REGLA que fija esta funcion: *un E2E que deja estado rompe el E2E que viene
 * despues*. Y CONFIRMAR UNA TASA ES CERTIFICAR UN HECHO CONTABLE: el E2E que
 * la confirma la devuelve a su estado, porque una tasa confirmada ya no es una
 * tasa que otro E2E pueda confirmar.
 *
 * @param  id  El id de la tasa.
 */
export function restaurarTasa(id: number): void {
    if (!Number.isInteger(id) || id <= 0) {
        throw new Error(`El id de la tasa '${id}' no es un id: no se toca nada.`);
    }

    php(`${GUARD}
        \\Illuminate\\Support\\Facades\\DB::table('tax_rates')->where('id', ${id})->update([
            'evidence_status' => 'pending_confirmation',
            'source_ref' => null,
            'confirmed_by' => null,
            'confirmed_at' => null,
        ]);
    `);
}

/**
 * DEJA UN MEDIO DE PAGO en el estado que tenia EN ESTA TIENDA.
 *
 * Y EL ESTADO ES POR TIENDA: lo que se devuelve es el vinculo con la tienda
 * (el maestro es global y no lo cambia nadie).
 *
 * @param  id  El id del medio de pago.
 * @param  storeId  La tienda donde se opera.
 * @param  status  El estado que tenia: `active` o `inactive`.
 */
export function restaurarMedioDePago(id: number, storeId: number, status: string): void {
    if (!Number.isInteger(id) || id <= 0 || !Number.isInteger(storeId) || storeId <= 0) {
        throw new Error(`El id del medio de pago '${id}' no es un id: no se toca nada.`);
    }

    if (!['active', 'inactive'].includes(status)) {
        throw new Error(`El estado '${status}' no es un estado de un medio de pago: no se toca nada.`);
    }

    php(`${GUARD}
        \\Illuminate\\Support\\Facades\\DB::table('payment_method_stores')
            ->where('payment_method_id', ${id})
            ->where('store_id', ${storeId})
            ->update(['status' => '${status}']);
    `);
}

/**
 * EL ACUSE FALLIDO de una cotizacion: la fila que deja el TRANSPORTE cuando
 * rechaza el correo.
 *
 * Y POR QUE SE ESCRIBE A MANO: el E2E no puede hacer fallar al transporte
 * (el correo del E2E sale al log, y el log no rechaza nada). Lo que el
 * reproductor encuentra es ESTA fila, y la fila se pone a mano para poder
 * mirar lo que el comando hace con ella.
 *
 * Y ES EL ACUSE DEL PRIMER CORREO (`quotation_email`): el transporte rechazo
 * el correo y la fila se quedo asi. Un acuse resuelto (`sent`) es un hecho
 * que la base de datos prohibe editar, asi que el E2E no puede "desenviar"
 * uno que ya salio: pone el que fallo.
 */
export function acuseFallido(quotationId: number): number {
    if (!Number.isInteger(quotationId) || quotationId <= 0) {
        throw new Error(`El id de la cotizacion '${quotationId}' no es un id: no se toca nada.`);
    }

    const salida = php(`${GUARD}
        $id = \\Illuminate\\Support\\Facades\\DB::table('document_deliveries')->insertGetId([
            'document_type' => 'quotation',
            'document_id' => ${quotationId},
            'channel' => 'email',
            'message_type' => 'quotation_email',
            'address' => 'cliente@demostracion.test',
            'status' => 'failed',
            'attempts' => 1,
            'failed_at' => now(),
            'failure_reason' => 'El transporte no acepto el envio.',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        echo 'E2E_ACK:' . json_encode(['id' => (int) $id]);
    `).trim();

    const posicion = salida.lastIndexOf(MARCA_ACK);

    if (posicion === -1) {
        throw new Error('El acuse fallido no se pudo escribir.');
    }

    const json = salida.slice(posicion + MARCA_ACK.length).split('\n')[0].trim();

    return Number(JSON.parse(json).id);
}

/**
 * EL REPRODUCTOR: el comando que re-arma los acuses que el transporte no
 * acepto.
 *
 * Y SE CORRE DE VERDAD, con el mismo entorno del E2E (la misma base y el
 * mismo servidor): un reproductor probado con una copia de la logica no
 * prueba el reproductor.
 */
export function reproducirCorreos(): void {
    execFileSync('php', ['artisan', 'ops:deliver-quotations'], {
        cwd: process.cwd(),
        env: e2eEnvironment(),
        encoding: 'utf8',
        stdio: ['ignore', 'pipe', 'pipe'],
    });
}

/**
 * EL ACUSE de una cotizacion: lo que dice la fila.
 *
 * Y QUE ES EL ACUSE: la fila de `document_deliveries` que dice SI EL
 * TRANSPORTE acepto el correo de la cotizacion, y con que resultado. El
 * E2E lo mira porque es la verdad del envio: la pantalla dice que el correo
 * "va camino", y el acuse dice lo que el transporte respondio.
 */
export interface DeliveryAck {
    /** El estado del acuse: `sent` (lo acepto el transporte) o `failed`. */
    status: string;
    /** Que mensaje es: el correo de la cotizacion, o un reenvio suyo. */
    message_type: string;
    /** A quien se le mando. */
    address: string;
    /** Cuantos intentos llevo. */
    attempts: number;
}

/**
 * La MARCA del acuse: lo que separa la salida de `tinker` del JSON.
 */
const MARCA_ACK = 'E2E_ACK:';

/**
 * EL PEDIDO RECIBIDO: la fila que el mostrador deja cuando el cliente pide.
 *
 * Y POR QUE SE ESCRIBE A MANO: la pantalla del pedido todavia no tiene el
 * formulario de alta (el pedido se recibe por la API, y el formulario es otro
 * trabajo), y el E2E tiene que poder mirar la LISTA y la FICHA de un pedido. La
 * fila se pone con la MISMA forma que deja el dominio: con su numero, su
 * cliente, su serie y su linea con su precio.
 */
export function pedidoRecebido(): { id: number; reference_no: string } {
    const salida = php(`${GUARD}
        $tienda = \\Illuminate\\Support\\Facades\\DB::table('stores')->where('code_name', 'DEMO')->first();

        if ($tienda === null) {
            fwrite(STDERR, "La tienda de demostracion no esta sembrada.\\n");

            exit(2);
        }

        $serie = \\Illuminate\\Support\\Facades\\DB::table('fiscal_series')
            ->where('store_id', $tienda->id)
            ->where('series_role', 'order')
            ->first();

        if ($serie === null) {
            fwrite(STDERR, "La tienda no tiene serie de pedidos.\\n");

            exit(2);
        }

        $cliente = \\Illuminate\\Support\\Facades\\DB::table('customers')->first();

        if ($cliente === null) {
            fwrite(STDERR, "La base no tiene clientes.\\n");

            exit(2);
        }

        $producto = \\Illuminate\\Support\\Facades\\DB::table('product_stores')
            ->where('store_id', $tienda->id)
            ->where('status', 'active')
            ->first();

        if ($producto === null) {
            fwrite(STDERR, "La tienda no tiene productos.\\n");

            exit(2);
        }

        $numero = (int) \\Illuminate\\Support\\Facades\\DB::table('orders')->count() + 1;
        $referencia = 'PED-E2E-' . str_pad((string) $numero, 4, '0', STR_PAD_LEFT);

        $id = \\Illuminate\\Support\\Facades\\DB::table('orders')->insertGetId([
            'store_id' => $tienda->id,
            'customer_id' => $cliente->id,
            'series_id' => $serie->id,
            'number' => $numero,
            'reference_no' => $referencia,
            'status' => 'placed',
            'business_date' => now()->format('Y-m-d'),
            'placed_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        \\Illuminate\\Support\\Facades\\DB::table('order_items')->insert([
            'order_id' => $id,
            'product_id' => $producto->product_id,
            'quantity' => '2.0000',
            'unit_price' => '25.0000',
            'discount' => '0.0000',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        echo 'E2E_ACK:' . json_encode(['id' => (int) $id, 'reference_no' => $referencia]);
    `).trim();

    const posicion = salida.lastIndexOf(MARCA_ACK);

    if (posicion === -1) {
        throw new Error('El pedido no se pudo escribir.');
    }

    const json = salida.slice(posicion + MARCA_ACK.length).split('\n')[0].trim();

    return JSON.parse(json) as { id: number; reference_no: string };
}

/**
 * EL PRESTAMO EN BORRADOR: la fila que deja el mostrador cuando acuerda el
 * credito con el cliente.
 *
 * Y POR QUE SE ESCRIBE A MANO: el E2E tiene que poder mirar la LISTA y la
 * FICHA de un prestamo, y el prestamo se concede por la API (su formulario de
 * alta es otro trabajo). La fila se pone con la MISMA forma que deja el
 * dominio: con su cliente, su principal, su interes, su numero de cuotas y su
 * calendario.
 */
export function prestamoEnBorrador(): { id: number; reference_no: string } {
    const salida = php(`${GUARD}
        $tienda = \\Illuminate\\Support\\Facades\\DB::table('stores')->where('code_name', 'DEMO')->first();

        if ($tienda === null) {
            fwrite(STDERR, "La tienda de demostracion no esta sembrada.\\n");

            exit(2);
        }

        $cliente = \\Illuminate\\Support\\Facades\\DB::table('customers')->first();

        if ($cliente === null) {
            fwrite(STDERR, "La base no tiene clientes.\\n");

            exit(2);
        }

        $numero = (int) \\Illuminate\\Support\\Facades\\DB::table('loans')->count() + 1;
        $referencia = 'PREST-E2E-' . str_pad((string) $numero, 4, '0', STR_PAD_LEFT);

        $id = \\Illuminate\\Support\\Facades\\DB::table('loans')->insertGetId([
            'store_id' => $tienda->id,
            'customer_id' => $cliente->id,
            'reference_no' => $referencia,
            'principal' => '1000.0000',
            'interest_percentage' => '10.0000',
            'installment_count' => 2,
            'date' => now()->format('Y-m-d'),
            'status' => 'draft',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // EL CALENDARIO: las dos cuotas, con la ultima absorbiendo la
        // diferencia de redondeo (550,0000 y 550,0000 del total de 1100,0000).
        \\Illuminate\\Support\\Facades\\DB::table('loan_schedules')->insert([
            [
                'loan_id' => $id,
                'number' => 1,
                'due_date' => now()->addMonth()->format('Y-m-d'),
                'amount' => '550.0000',
                'paid_amount' => '0.0000',
                'status' => 'pending',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'loan_id' => $id,
                'number' => 2,
                'due_date' => now()->addMonths(2)->format('Y-m-d'),
                'amount' => '550.0000',
                'paid_amount' => '0.0000',
                'status' => 'pending',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        echo 'E2E_ACK:' . json_encode(['id' => (int) $id, 'reference_no' => $referencia]);
    `).trim();

    const posicion = salida.lastIndexOf(MARCA_ACK);

    if (posicion === -1) {
        throw new Error('El prestamo no se pudo escribir.');
    }

    const json = salida.slice(posicion + MARCA_ACK.length).split('\n')[0].trim();

    return JSON.parse(json) as { id: number; reference_no: string };
}

/**
 * EL ACUSE de una cotizacion, como lo ve la base.
 *
 * REGLA que fija esta funcion: *el E2E mira el ACUSE por la MISMA base que
 * usa el servidor*, y con la MISMA comprobacion del nombre (una base que no
 * se llama `..._e2e` no se toca). Y EL ID SE COMPRUEBA: un id que no es un
 * id no se mira, y no se escribe nada.
 */
export function acuseDeLaCotizacion(quotationId: number): DeliveryAck | null {
    if (!Number.isInteger(quotationId) || quotationId <= 0) {
        throw new Error(`El id de la cotizacion '${quotationId}' no es un id: no se mira nada.`);
    }

    const salida = php(`${GUARD}
        $fila = \\Illuminate\\Support\\Facades\\DB::table('document_deliveries')
            ->where('document_type', 'quotation')
            ->where('document_id', ${quotationId})
            ->orderBy('id')
            ->first();

        echo 'E2E_ACK:' . json_encode($fila === null ? null : [
            'status' => (string) $fila->status,
            'message_type' => (string) $fila->message_type,
            'address' => (string) $fila->address,
            'attempts' => (int) $fila->attempts,
        ]);
    `).trim();

    const posicion = salida.lastIndexOf(MARCA_ACK);

    if (posicion === -1) {
        return null;
    }

    const json = salida.slice(posicion + MARCA_ACK.length).split('\n')[0].trim();

    if (json === '') {
        return null;
    }

    return JSON.parse(json) as DeliveryAck | null;
}
