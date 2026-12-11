import { expect, type Page } from '@playwright/test';

import { translation } from './catalog';
import { CASHIER, SUPERVISOR } from './env';
import { inertiaProps } from './inertia';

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
    await loginAs(page, CASHIER);
}

/**
 * ENTRA como la persona que se le diga.
 *
 * REGLA que fija esta funcion: *el login es el de verdad y es el de la
 * semilla*. Cada persona entra por el formulario, con su token CSRF y su
 * sesion: un E2E que "cambia" de persona sin pasar por el login no prueba la
 * sesion que la aplicacion de verdad da.
 *
 * Y PARA QUE HAYA DOS PERSONAS: el cajero abre y CIERRA la caja del dia, pero
 * no la REABRE (eso es `cash_day.reopen`, y es de la supervision).
 */
export async function loginAs(page: Page, persona: { email: string; password: string }): Promise<void> {
    // EL LOGIN es de GUESTS: con la sesion de otra persona puesta, el
    // formulario no sale. Se borran las cookies (que es "otro navegador") y
    // se entra por el formulario de verdad: el token CSRF, la sesion y el
    // servidor son los de verdad.
    await page.context().clearCookies();
    await page.goto('/login');

    await page.locator('#email').fill(persona.email);
    await page.locator('#password').fill(persona.password);
    await page.locator('form button[type="submit"]').click();

    await expect(page).not.toHaveURL(/\/login/);
}

/**
 * ENTRA como el SUPERVISOR: el que puede reabrir un dia cerrado.
 */
export async function loginAsSupervisor(page: Page): Promise<void> {
    await loginAs(page, SUPERVISOR);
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

    const texto = await translation(page, 'pos.register.not_opened_notice');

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
 * LA CAJA DEL DIA, ABIERTA O ABRIENDOLA.
 *
 * REGLA que fija esta funcion: *el E2E NO depende del ORDEN de los ficheros*.
 * Otra prueba del E2E puede haber abierto ya la caja del dia (el flujo del
 * cajero la abre), y esta tiene que valer en los dos casos: si el aviso esta,
 * se abre; si no esta, ya esta abierta.
 *
 * Y POR QUE NO SE ABRE SIEMPRE: la caja del dia es UNA por tienda y fecha de
 * negocio, y quien la abre la abre una vez. Abrirla dos veces es un fallo.
 */
export async function ensureRegisterOfTheDay(page: Page): Promise<void> {
    // EL MOSTRADOR: la pantalla donde se cobra.
    await page.goto('/caja');

    // Y LA PANTALLA CARGADA: sin esto, el aviso se miraria antes de que el
    // navegador lo pintara, y un E2E que mira antes de tiempo no mira nada.
    await expect(page.getByTestId('pos-search')).toBeVisible();

    // EL AVISO: si esta, la caja del dia NO esta abierta.
    const aviso = page.getByTestId('pos-register-notice');

    if ((await aviso.count()) === 0) {
        return;
    }

    // Y SI ESTA CERRADA, SE REABRE COMO EL SUPERVISOR: reabrir un dia cerrado
    // es `cash_day.reopen`, y el cajero NO lo tiene → pero el E2E tiene que
    // poder seguir cobrando ✅ → asi que entra como quien si puede ✅ y vuelve
    // a entrar como el cajero ✅.
    //
    // Y POR QUE ESTO NO ES UN ATajo: la base del E2E PERSISTE entre corridas
    // (en la CI ✅ el contenedor de Postgres ✅ se reutiliza ✅) → una prueba
    // que cierra la caja ✅ la deja cerrada ✅ → y la siguiente ✅ la encuentra
    // cerrada ✅ → y sin esto ✅ el E2E dependeria del ORDEN ✅ de los ficheros
    // ✅ → y un E2E que depende del orden ✅ es un E2E que pasa en local ✅ y
    // falla en la CI ✅ (un verde que no es verde ✅ ✅).
    const estado = await aviso.getAttribute('data-register-state');

    if (estado === 'closed') {
        await loginAsSupervisor(page);
        await reopenRegisterOfTheDay(page);

        // Y DE NUEVO COMO EL CAJERO: la prueba sigue siendo la del cajero ✅
        // (cerrar ✅ y cobrar ✅ son suyos ✅ ✅).
        await login(page);

        return;
    }

    await openRegisterOfTheDay(page);
}

/**
 * CIERRA la caja del dia, desde la pantalla del dia.
 *
 * REGLA que fija esta funcion: *el cierre se cuenta por PIEZAS*. El cajero
 * cuenta lo que hay en el cajon, y el desglose que espera el libro es lo que
 * se cuenta: por eso el E2E cuenta el desglose que la propia pantalla le
 * entrego (los props), y no escribe el catalogo de piezas de la tienda.
 *
 * Y EL MOTIVO se escribe solo si lo pide: un descuadre por encima del umbral
 * no se cierra sin explicacion, y el E2E no tiene que inventar un descuadre
 * para poder cerrar.
 *
 * Y EL CIERRE SE ESPERA, NO SE SUPONE: el cierre es una escritura y una
 * escritura se comprueba con su RESPUESTA, no con lo que el navegador hace
 * despues. El `201` es la prueba de que el cierre ha pasado (el servidor
 * responde `201` DESPUES de cerrar, en la misma transaccion), y un `422` es un
 * cierre que NO ha pasado: su motivo se enseña, no se traga.
 */
export async function closeRegisterOfTheDay(page: Page): Promise<void> {
    // LA CAJA DEL DIA: la pantalla donde se cierra.
    await page.goto('/caja/dia');

    // LAS PIEZAS contadas: el desglose que dice el libro.
    const props = await inertiaProps(page);
    const conteo = props.count as { expected?: { id: number; count: number }[] } | undefined;
    const esperadas = conteo?.expected ?? [];

    for (const pieza of esperadas) {
        if (pieza.count > 0) {
            await page.locator(`#pieza-${pieza.id}`).fill(String(pieza.count));
        }
    }

    // EL MOTIVO: el cierre lo pide cuando hay descuadre, y el desglose puede
    // no formar el importe entero (la moneda no tiene la pieza que falta). Se
    // espera a que la pantalla lo pida: el motivo sale cuando lo pide.
    //
    // Y SI NO LO PIDE, NO HAY QUE ESCRIBIRLO: el campo no sale cuando el
    // descuadre no pasa del umbral, y el servidor tampoco lo pide. Por eso la
    // espera tiene un plazo y no se convierte en un fallo: lo que DECIDE es la
    // respuesta del cierre, que se mira mas abajo.
    const motivo = page.locator('#close_reason');

    await expect
        .poll(async () => (await motivo.count()) > 0, { timeout: 5_000 })
        .toBe(true)
        .catch(() => undefined);

    if ((await motivo.count()) > 0) {
        await motivo.fill('Conteo del E2E: el desglose que dice el libro');
    }

    // EL FORMULARIO de cierre: con la caja abierta hay UN solo formulario con
    // boton (el de apertura solo sale sin caja, y el de reapertura solo con la
    // caja cerrada).
    //
    // Y EL CIERRE SE ESPERA A SU RESPUESTA: el clic no es el cierre, la
    // respuesta lo es. Sin esta espera, la pagina que se pide a continuacion
    // puede ser una pagina de ANTES del cierre (el servidor de la CI tiene
    // cuatro trabajadores y la lectura puede adelantarse a la escritura), y
    // un estado viejo no se arregla esperando: hay que volver a pedir la
    // pagina.
    const [respuesta] = await Promise.all([
        page.waitForResponse((r) => r.url().endsWith('/caja/dia/cerrar') && r.request().method() === 'POST'),
        page.locator('form button[type="submit"]').click(),
    ]);

    // Y EL CIERRE HA PASADO: lo dice el servidor. Un `422` es un cierre que no
    // ha pasado (un descuadre que pide motivo y no lo tiene, por ejemplo), y
    // su motivo se ENSEÑA: un fallo que se traga es un fallo que no se puede
    // arreglar.
    expect(respuesta.status(), await respuesta.text()).toBe(201);

    // Y la caja esta CERRADA: el estado lo dice la pagina. Y la pagina se
    // vuelve a pedir ENTERA, porque la recarga de Inertia no reescribe el
    // atributo `data-page` (los props que se leen de ahi son los de la
    // visita, no los de la recarga).
    //
    // Y LA ESPERA VUELVE A PEDIR LA PAGINA: la espera mira una CONDICION que
    // cambia (el estado de la caja del dia), no un atributo que ya esta
    // escrito. Un atributo que no cambia no se espera: se lee una vez y se
    // acepta lo que haya.
    await expect
        .poll(
            async () => {
                await page.goto('/caja/dia');

                return (await inertiaProps(page)).state;
            },
            { intervals: [500, 1_000, 2_000, 3_000, 5_000] },
        )
        .toBe('closed');
}

/**
 * REABRE la caja del dia, desde la pantalla del dia.
 *
 * REGLA que fija esta funcion: *reabrir un dia cerrado es una SUPERVISION*.
 * El motivo es obligatorio (sin motivo no se deshace un cierre sellado) y el
 * permiso es `cash_day.reopen`, que NO es del cajero: por eso esta funcion la
 * usa quien puede, y el E2E entra antes como ese.
 */
export async function reopenRegisterOfTheDay(page: Page): Promise<void> {
    // LA CAJA DEL DIA: la pantalla donde se reabre.
    await page.goto('/caja/dia');

    // EL MOTIVO: obligatorio.
    await page.locator('#reopen_reason').fill('El E2E deja la caja abierta para las demas pruebas');

    // Y EL BOTON de reapertura. Y LA RESPUESTA: la reapertura es una escritura
    // y una escritura se comprueba con su respuesta (el `200` del servidor),
    // no con lo que el navegador hace despues.
    const [respuesta] = await Promise.all([
        page.waitForResponse((r) => r.url().endsWith('/caja/dia/reabrir') && r.request().method() === 'POST'),
        page.locator('form:has(#reopen_reason) button[type="submit"]').click(),
    ]);

    // Y LA REAPERTURA HA PASADO: un `422` es una reapertura que no ha pasado,
    // y su motivo se enseña.
    expect(respuesta.status(), await respuesta.text()).toBe(200);

    // Y la caja esta ABIERTA otra vez: el estado lo dice la pagina. Y la
    // pagina se vuelve a pedir ENTERA, porque la recarga de Inertia no
    // reescribe el atributo `data-page`.
    //
    // Y LA ESPERA VUELVE A PEDIR LA PAGINA: la espera mira una CONDICION que
    // cambia (el estado de la caja del dia), no un atributo que ya esta
    // escrito.
    await expect
        .poll(
            async () => {
                await page.goto('/caja/dia');

                return (await inertiaProps(page)).state;
            },
            { intervals: [500, 1_000, 2_000, 3_000, 5_000] },
        )
        .toBe('open');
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
