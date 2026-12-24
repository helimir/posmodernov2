import { execFileSync } from 'node:child_process';

import { expect, type Page } from '@playwright/test';

import { formatAmount, multiplyAmount, type PosCurrency } from '@/lib/pos';

import { e2eEnvironment } from './env';
import { inertiaProps } from './inertia';

/**
 * EL ESCENARIO de las transferencias: el almacen DESTINO y los LOTES del
 * almacen ORIGEN.
 *
 * REGLA que fija este fichero: *el E2E necesita DOS almacenes, y la semilla
 * solo trae uno*. La segunda tienda se escribe por debajo (con PHP), porque
 * es el ESCENARIO de la prueba y no una pantalla: el E2E prueba el backoffice
 * de las transferencias, no el alta de una tienda.
 *
 * Y SE ESCRIBE UNA VEZ: la tienda se busca por su `code_name` (que es su
 * clave natural), y si ya esta no se vuelve a crear. Un E2E que puede correr
 * dos veces sobre la misma base no puede duplicar el almacen.
 */
export interface E2eStore {
    id: number;
    name: string;
}

const STORE_MARK = 'E2E_STORE:';

const CREATE_STORE = `
    $existe = \\Illuminate\\Support\\Facades\\DB::table('stores')->where('code_name', 'E2E-ALMACEN')->first();

    if ($existe !== null) {
        echo '${STORE_MARK}'.json_encode(['id' => (int) $existe->id, 'name' => (string) $existe->name]);

        return;
    }

    // La tienda de DEMOSTRACION: el MODELO de una tienda de la instalacion (el
    // pais, el perfil fiscal y la zona horaria). Y es que el POS ya no ofrece
    // la tienda de demostracion (F3-62): el almacen de destino es una tienda
    // DEL NEGOCIO, y una tienda sin moneda es una tienda donde la caja no
    // puede cobrar.
    $demostracion = \\Illuminate\\Support\\Facades\\DB::table('stores')->where('code_name', 'DEMO')->first();

    $id = \\Illuminate\\Support\\Facades\\DB::table('stores')->insertGetId([
        'name' => 'Almacen destino del E2E',
        'code_name' => 'E2E-ALMACEN',
        'country_id' => $demostracion->country_id,
        'fiscal_profile_id' => $demostracion->fiscal_profile_id,
        'status' => true,
        'sort_order' => 99,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    // Y la CONFIGURACION: la zona horaria de la tienda de demostracion (el dia
    // de negocio es el de la TIENDA, no el del servidor).
    \\Illuminate\\Support\\Facades\\DB::table('store_settings')->insert([
        'store_id' => $id,
        'timezone' => \\Illuminate\\Support\\Facades\\DB::table('store_settings')
            ->where('store_id', $demostracion->id)->value('timezone'),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    echo '${STORE_MARK}'.json_encode(['id' => $id, 'name' => 'Almacen destino del E2E']);
`;

/**
 * El ALMACEN DESTINO del traslado: el que recibe la mercaderia.
 */
export function almacenDestino(): E2eStore {
    const salida = php(CREATE_STORE);

    const posicion = salida.lastIndexOf(STORE_MARK);

    if (posicion === -1) {
        throw new Error('El almacen destino del E2E no se pudo crear.');
    }

    return JSON.parse(salida.slice(posicion + STORE_MARK.length).split('\n')[0].trim()) as E2eStore;
}

/**
 * Un fragmento de PHP con la aplicacion arrancada, sobre la base del E2E.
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
 * Un LOTE de la tienda de demostracion: el stock sale de un lote CONCRETO, y
 * el coste de la linea es el de ESE lote.
 */
export interface E2eLot {
    id: number;
    product_id: number;
    store_id: number;
    available: string;
    unit_cost: string;
}

/**
 * El LOTE del ESCENARIO: el primero vivo de la tienda de demostracion.
 */
export function loteDelEscenario(): E2eLot {
    const salida = php(`
        $lote = \\Illuminate\\Support\\Facades\\DB::table('inventory_lots')
            ->where('available', '>', 0)
            ->orderBy('id')
            ->first();

        if ($lote === null) {
            echo 'E2E_LOT:{}';

            return;
        }

        echo 'E2E_LOT:'.json_encode([
            'id' => (int) $lote->id,
            'product_id' => (int) $lote->product_id,
            'store_id' => (int) $lote->store_id,
            'available' => (string) $lote->available,
            'unit_cost' => (string) $lote->unit_cost,
        ]);
    `);

    const posicion = salida.lastIndexOf('E2E_LOT:');

    if (posicion === -1) {
        throw new Error('El lote del E2E no se pudo leer.');
    }

    return JSON.parse(salida.slice(posicion + 'E2E_LOT:'.length).split('\n')[0].trim()) as E2eLot;
}

/**
 * Un PRODUCTO del almacen de origen: el que sale con el lote.
 */
export interface E2eProduct {
    id: number;
    code: string;
    name: string;
}

/**
 * EL ESCENARIO de la pagina: lo que la aplicacion entrego, leido de sus
 * PROPS (que son la verdad de la pagina).
 */
export interface E2eTransferScenario {
    store: { id: number; name: string };
    origen: { id: number; name: string };
    currency: PosCurrency;
    lot: E2eLot;
    product: E2eProduct;
    transfers: number;
}

/**
 * EL ESCENARIO de la pagina de las transferencias: la tienda activa, la
 * moneda, el lote de salida y el producto que sale con el.
 *
 * REGLA que fija esta funcion: *el escenario sale de los PROPS de la
 * pagina*, no de una lista escrita aqui: la pagina es la que sabe que
 * almacen esta activo y que lote hay en el.
 *
 * Y EL ALMACEN DE ORIGEN: el que tiene el LOTE (la tienda de demostracion,
 * con su catalogo y su stock). El POS ya no ofrece la tienda de demostracion
 * (F3-62), asi que el almacen activo es el de destino, y el traslado sale
 * del almacen que TIENE el stock: se elige en el formulario.
 */
export async function escenarioDeLaPagina(page: Page): Promise<E2eTransferScenario> {
    const props = (await inertiaProps(page)) as {
        store?: { id: number; name: string };
        currency?: PosCurrency;
        lots?: E2eLot[];
        products?: E2eProduct[];
        stores?: { id: number; name: string }[];
        transfers?: unknown[];
    };

    const store = props.store;
    const lot = (props.lots ?? []).find((l) => Number(l.available) > 0);
    const product = (props.products ?? []).find((p) => p.id === lot?.product_id);
    const origen = (props.stores ?? []).find((s) => s.id === lot?.store_id);

    if (store === undefined || props.currency === undefined || lot === undefined || product === undefined || origen === undefined) {
        throw new Error(
            `El E2E no encuentra el almacen, la moneda, el lote ni el producto del escenario. Claves: ${Object.keys(props).join(', ')} | lotes: ${JSON.stringify(props.lots)} | productos: ${JSON.stringify(props.products)} | tienda: ${JSON.stringify(props.store)}`,
        );
    }

    return {
        store,
        origen,
        currency: props.currency,
        lot,
        product,
        transfers: props.transfers?.length ?? 0,
    };
}

/**
 * El IMPORTE de una mercaderia, formateado como lo formatea la pantalla: con
 * la moneda de la tienda (sus decimales y sus separadores son DATO).
 */
export function importe(valor: string, moneda: PosCurrency): string {
    return formatAmount(valor, moneda);
}

/**
 * El VALOR DE LA LINEA: la cantidad por el coste del lote de salida.
 *
 * REGLA que fija esta funcion: *el valor de la linea se calcula con la
 * aritmetica de la aplicacion* (`multiplyAmount`), que es la misma que usa
 * la pantalla: un numero escrito a mano aqui seria una segunda verdad.
 */
export function valorDeLaLinea(cantidad: string, coste: string, moneda: PosCurrency): string {
    return formatAmount(multiplyAmount(cantidad, coste), moneda);
}

/**
 * ABRE el ALTA de un traslado: el origen, el destino, el producto y el
 * selector de lote (abierto, para poder MIRAR el coste del lote).
 *
 * REGLA que fija esta funcion: *el alta se hace por la PANTALLA*, con el
 * formulario y los selectores de verdad. Un E2E que escribiera el traslado por
 * debajo probaria la API, no la pantalla.
 *
 * Y EL ORIGEN SE ELIGE: el almacen que tiene el LOTE (la tienda de
 * demostracion, con su catalogo). El almacen activo es el de destino, y el
 * traslado sale del que tiene la mercaderia.
 */
export async function abreElAlta(page: Page, destino: E2eStore): Promise<E2eTransferScenario> {
    await page.goto('/transferencias');

    const escenario = await escenarioDeLaPagina(page);

    await page.getByTestId('transfer-new').click();

    // El ORIGEN: el almacen que tiene el stock.
    await page.locator('#transfer-source').click();
    await page.getByRole('option', { name: escenario.origen.name }).click();

    // El DESTINO: el almacen que recibe la mercaderia.
    await page.locator('#transfer-destination').click();
    await page.getByRole('option', { name: destino.name }).click();

    // EL PRODUCTO: el que sale con el lote. Y puede haber VARIAS filas con
    // el mismo codigo (una por tienda con ficha del mismo producto), asi que
    // se elige la primera: es el MISMO producto.
    await page.locator('#transfer-product-0').click();
    await page.getByRole('option', { name: escenario.product.code }).first().click();

    // EL LOTE: el selector queda ABIERTO, para poder mirar su coste.
    await page.locator('#transfer-lot-0').click();

    return escenario;
}

/**
 * ELIGE el LOTE de salida: el stock sale de un lote CONCRETO, y el coste de
 * la linea es el de ESE lote.
 */
export async function eligeElLote(page: Page, escenario: E2eTransferScenario): Promise<void> {
    await page.getByTestId(`transfer-lot-option-${escenario.lot.id}`).click();
}

/**
 * DECLARA el traslado: la cantidad y el boton. Y devuelve su NUMERO, que es
 * lo que la lista muestra.
 */
export async function declaraElTraslado(page: Page, escenario: E2eTransferScenario, cantidad: string): Promise<string> {
    await page.locator('#transfer-quantity-0').fill(cantidad);
    await page.getByTestId('transfer-create').click();

    // Y EL TRASLADO DECLARADO: la lista lo muestra (uno mas que antes).
    await expect(page.getByTestId(/^transfer-row-/)).toHaveCount(escenario.transfers + 1);

    const numero = (await page.getByTestId(/^transfer-number-/).first().innerText()).trim();

    return numero;
}
