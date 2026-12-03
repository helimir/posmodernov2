import { expect, type Page } from '@playwright/test';

import { CASHIER } from './env';

/**
 * EL MOSTRADOR, paso a paso: las piezas del flujo del cajero.
 *
 * REGLA que fija este fichero: *los selectores son `data-testid`, nunca
 * texto*.
 *
 * El copy de la interfaz esta en el catalogo y el idioma por defecto de la
 * instalacion es el espanol: un selector por texto es un selector que se
 * rompe con el idioma, y el E2E tiene que seguir valiendo con cualquier
 * idioma. Los identificadores que hacen falta estan en la pantalla de la caja
 * (`resources/js/pages/pos/index.tsx`) y son los minimos.
 */

/**
 * El medio de pago, tal y como lo entrega la caja.
 */
export interface TillPaymentMethod {
    id: number;
    code: string;
    name: string;
    type: string;
}

/**
 * ENTRA como el cajero de la semilla.
 *
 * El login es el de verdad: el formulario, el token CSRF de la pagina y la
 * sesion que devuelve el servidor. Un `actingAs` de las pruebas de PHP no
 * pasaria por el arranque, y el arranque es justo lo que fallo dos veces en
 * produccion (el 419 del CSRF y las mayusculas de las rutas de Inertia).
 */
export async function login(page: Page): Promise<void> {
    await page.goto('/login');

    await page.locator('#email').fill(CASHIER.email);
    await page.locator('#password').fill(CASHIER.password);
    await page.locator('form button[type="submit"]').click();

    await expect(page).not.toHaveURL(/\/login/);
}

/**
 * ABRE la caja del dia, DESDE EL MOSTRADOR.
 *
 * REGLA que fija esta funcion: *la caja del dia se abre desde donde se
 * cobra*. El mostrador es la pantalla COMPLETA, sin menu: el cajero no
 * sale de ella, y por eso el aviso del mostrador lleva el enlace a la caja
 * del dia. El camino es el de verdad: el aviso -> el enlace -> el formulario
 * -> abrir, y eso llama al endpoint `POST /caja/dia/abrir` (con el permiso
 * `cash_day.open` que el cajero tiene) desde la propia aplicacion.
 *
 * Y POR QUE POR LA PANTALLA y no por una llamada suelta: una navegacion del
 * cliente (Inertia) cambia el cuerpo de la pagina pero no su `meta` del
 * CSRF, y la escritura que sale de ahi es la que se rompia con un 419. Un
 * E2E que no recorre ese camino no ve ese defecto.
 *
 * Y EL COPY NO ESTA ESCRITO AQUI: el aviso se compara con el CATALOGO que
 * la propia aplicacion entrego, y los selectores son `data-testid`: el
 * idioma por defecto es el espanol y un selector por texto se rompe con el
 * idioma.
 */
export async function openRegisterOfTheDay(page: Page): Promise<void> {
    // EL MOSTRADOR: la pantalla donde se cobra.
    await page.goto('/caja');

    // EL AVISO: la caja del dia no esta abierta, y el mostrador lo dice
    // ANTES de cobrar.
    const aviso = page.getByTestId('pos-register-notice');

    await expect(aviso).toBeVisible();

    const texto = await translation(page, 'pos.register.notice');

    await expect(aviso).toContainText(texto);

    // EL ENLACE: el que lleva a la pantalla de la caja del dia.
    const enlace = page.getByTestId('pos-open-register');

    await expect(enlace).toBeVisible();
    await enlace.click();

    await page.waitForURL(/\/caja\/dia/);

    // El FORMULARIO de apertura: el saldo de partida va escrito y el boton lo
    // abre.
    await page.locator('#opening_balance').fill('0.0000');
    await page.locator('form:has(#opening_balance) button[type="submit"]').click();

    // Y la caja esta ABIERTA: el formulario de apertura solo se enseña cuando
    // NO hay caja, asi que su ausencia es la senal.
    await expect(page.locator('#opening_balance')).toHaveCount(0);

    // Y EL AVISO DESAPARECE: con la caja abierta el aviso estorba, y el
    // mostrador vuelve a ser la pantalla completa de cobro.
    await page.goto('/caja');

    await expect(page.getByTestId('pos-register-notice')).toHaveCount(0);
}

/**
 * Los PROPS de Inertia de la pagina actual.
 *
 * Los props son lo que la aplicacion entrego al navegador: leerlos es leer
 * la verdad de la pagina, sin depender del texto que se ve.
 */
export async function inertiaProps(page: Page): Promise<Record<string, unknown>> {
    const crudo = await page.locator('#app').getAttribute('data-page');

    if (crudo === null || crudo === '') {
        throw new Error('La pagina no trae los props de Inertia.');
    }

    const pagina = JSON.parse(crudo) as { props?: Record<string, unknown> };

    return pagina.props ?? {};
}

/**
 * Los MEDIOS DE PAGO de la caja, con su tipo.
 */
export async function paymentMethods(page: Page): Promise<TillPaymentMethod[]> {
    const props = await inertiaProps(page);
    const metodos = props.payment_methods;

    if (!Array.isArray(metodos)) {
        throw new Error('La caja no entrego sus medios de pago.');
    }

    return metodos as TillPaymentMethod[];
}

/**
 * La TRADUCCION de una clave del catalogo, tal y como la aplicacion la
 * resolvio.
 *
 * Es la forma de comprobar un MOTIVO sin escribirlo en el test: el mensaje
 * que ve el cajero sale del catalogo, y el catalogo es el que la aplicacion
 * entrego en los props.
 */
export async function translation(page: Page, clave: string): Promise<string> {
    const props = await inertiaProps(page);
    const i18n = props.i18n as { translations?: Record<string, string> } | undefined;
    const texto = i18n?.translations?.[clave];

    if (texto === undefined) {
        throw new Error(`El catalogo no tiene la clave '${clave}'.`);
    }

    return texto;
}

/**
 * El CODIGO del primer producto del catalogo.
 *
 * El codigo es DATO (no copy): el E2E lo lee de la pantalla y lo usa como
 * termino de busqueda, que es como el cajero busca un producto con el
 * escaner.
 */
export async function firstProductCode(page: Page): Promise<string> {
    const producto = page.getByTestId(/^pos-product-/).first();

    await expect(producto).toBeVisible();

    const testid = await producto.getAttribute('data-testid');

    if (testid === null) {
        throw new Error('El producto del catalogo no trae su identificador.');
    }

    return testid.replace('pos-product-', '');
}

/**
 * BUSCA un producto por su codigo.
 *
 * La busqueda del servidor es por nombre (prefijo) o por codigo (exacto), y
 * el codigo es exacto: la busqueda deja un solo producto en la pantalla.
 */
export async function searchProduct(page: Page, code: string): Promise<void> {
    await page.getByTestId('pos-search').fill(code);

    await expect(page.getByTestId(/^pos-product-/)).toHaveCount(1);
    await expect(page.getByTestId(`pos-product-${code}`)).toBeVisible();
}

/**
 * ANADE un producto al carrito.
 */
export async function addProductToCart(page: Page, code: string): Promise<void> {
    await page.getByTestId(`pos-product-${code}`).click();

    await expect(page.getByTestId('pos-cart-line')).toHaveCount(1);
}

/**
 * TECLEA el efectivo recibido, con el TECLADO FISICO.
 *
 * El teclado de la pantalla y el teclado de la maquina son el mismo teclado:
 * el manejador de las teclas de la pagina escribe el importe recibido. Con
 * dos decimales, los ultimos digitos son los centimos: cinco digitos ("99900")
 * son novecientos noventa y nueve, y eso cubre cualquier total del catalogo
 * de demostracion.
 *
 * Y LA COMPROBACION mira los DIGITOS del importe, no su texto: el separador
 * de miles es dato de la moneda, y un "0,00" (que es lo que enseña la
 * pantalla antes de teclear) tambien tiene digitos.
 */
export async function typeReceivedAmount(page: Page): Promise<void> {
    await page.keyboard.type('99900');

    // Y LA COMPROBACION mira los DIGITOS del importe, no su texto: el
    // separador de miles es dato de la moneda, y un "0,00" (que es lo que
    // enseña la pantalla antes de teclear) tambien tiene digitos. La espera
    // es una CONDICION (sondeada), no un descanso: el importe llega cuando
    // la pantalla lo pinta.
    await expect
        .poll(async () => {
            const texto = (await page.getByTestId('pos-received').textContent()) ?? '';

            return texto.replace(/\D/g, '');
        })
        .toContain('999');
}

/**
 * EL TOTAL, tal y como lo dice el motor.
 *
 * El navegador no calcula el total: lo pide al servidor (el motor de
 * impuestos) y lo enseña. Antes de cobrar, el total tiene que estar: cobrar
 * sin total es cobrar a ciegas.
 */
export async function expectTotal(page: Page): Promise<void> {
    await expect(page.getByTestId('pos-total')).toContainText(/\d/);
}

/**
 * ELIGE el medio de pago de EFECTIVO.
 *
 * El medio de pago se busca por su TIPO (`cash`), que es el dato que decide
 * si un pago es un cobro o es deuda, y no por su nombre: el nombre lo cambia
 * el negocio.
 */
export async function chooseCashPayment(page: Page): Promise<void> {
    const metodos = await paymentMethods(page);
    const efectivo = metodos.find((metodo) => metodo.type === 'cash');

    if (efectivo === undefined) {
        throw new Error('La caja no tiene ningun medio de pago de tipo efectivo.');
    }

    await page.getByTestId('pos-payment-method').click();
    await page.getByTestId(`pos-payment-option-${efectivo.id}`).click();

    await expect(page.getByTestId('pos-payment-method')).toContainText(efectivo.name);
}
