import { clavesEnCrudo, translation } from './support/catalog';
import { expect, test } from './support/fixtures';
import {
    addProductToCart,
    chooseCashPayment,
    closeRegisterOfTheDay,
    ensureRegisterOfTheDay,
    expectTotal,
    firstProductCode,
    login,
    loginAsSupervisor,
    openRegisterOfTheDay,
    reopenRegisterOfTheDay,
    searchProduct,
    typeReceivedAmount,
} from './support/till';

/**
 * EL FLUJO DEL CAJERO, de punta a punta, en un navegador de verdad.
 *
 * REGLA que fija este fichero: *el E2E habla con el SERVIDOR de verdad*.
 *
 * El `webServer` de la configuracion levanta `php artisan serve` contra la
 * base DEL E2E, y estas pruebas entran por el formulario de verdad, buscan un
 * producto, lo anaden al carrito, cobran y consultan el comprobante. Un E2E
 * que hablara con un mock probaria el mock.
 *
 * Y LA CAJA DEL DIA ES LA PRECONDICION REAL, y se afirma por las DOS caras:
 * sin caja abierta el cobro se RECHAZA con su motivo, y con la caja abierta
 * el cobro ENTRA. Las dos pruebas son en serie porque el estado es el de la
 * base de datos: la primera mira el rechazo y la segunda, la que abre la
 * caja, mira la venta.
 */
test.describe.configure({ mode: 'serial' });

test.describe('el flujo del cajero', () => {
    test('sin la caja del dia abierta, el cobro se rechaza con su motivo', async ({ page }) => {
        await login(page);
        await page.goto('/caja');

        // EL AVISO, ANTES de cobrar: el mostrador dice que la caja del dia no
        // esta abierta, y lo dice con el COPY DEL CATALOGO que la propia
        // aplicacion entrego (no con un texto escrito en el test). El copy se
        // lee POR EL AREA (`pos`), que es el recurso que pide el navegador: la
        // prop compartida NO lleva copy (F3-32), ni el `common` ni ninguna otra
        // area.
        const aviso = page.getByTestId('pos-register-notice');

        await expect(aviso).toBeVisible();

        const textoAviso = await translation(page, 'pos.register.not_opened_notice');

        await expect(aviso).toContainText(textoAviso);

        // Y LA PANTALLA NO MUESTRA CLAVES: ni una. La comparacion del aviso
        // dice que ESE texto llego; esto dice que no hay NINGUNA clave en
        // crudo en toda la pantalla (una que este test no mire). El copy se
        // pide ANTES de pintar, asi que una etiqueta en crudo no puede
        // aparecer ni un instante.
        const crudas = await clavesEnCrudo(page, 'pos/index');

        expect(crudas).toEqual([]);

        const codigo = await firstProductCode(page);

        await searchProduct(page, codigo);
        await addProductToCart(page, codigo);
        await expectTotal(page);
        await typeReceivedAmount(page);
        await chooseCashPayment(page);

        await page.getByTestId('pos-charge').click();

        // EL RECHAZO: el motivo del servidor esta a la vista. El motivo se
        // compara con el CATALOGO que la propia aplicacion entrego (no con
        // un texto escrito en el test): el copy es dato, y el E2E no depende
        // del idioma. Y sale del MISMO recurso que ve el navegador, que es lo
        // que hace que la comparacion pruebe a la aplicacion y no al E2E.
        const error = page.getByTestId('pos-charge-error');

        await expect(error).toBeVisible();

        const motivo = await translation(page, 'pos.cobro.caja_no_abierta');

        await expect(error).toContainText(motivo.split('{detalle}')[0] ?? motivo);

        // Y NO HAY VENTA: el resumen no se abre y el carrito sigue ahi.
        await expect(page.getByTestId('pos-summary')).toBeHidden();
        await expect(page.getByTestId('pos-cart-line')).toHaveCount(1);
    });

    test('con la caja del dia abierta, el cobro entra y el comprobante sale emitido', async ({ page }) => {
        await login(page);

        // LA CAJA DEL DIA, desde el propio MOSTRADOR: el aviso, el enlace y
        // el formulario de apertura (el endpoint `POST /caja/dia/abrir`, con
        // el permiso `cash_day.open` que el cajero tiene). El helper deja el
        // mostrador cargado, y sin caja abierta.
        await openRegisterOfTheDay(page);

        const codigo = await firstProductCode(page);

        await searchProduct(page, codigo);
        await addProductToCart(page, codigo);
        await expectTotal(page);
        await typeReceivedAmount(page);
        await chooseCashPayment(page);

        await page.getByTestId('pos-charge').click();

        // EL RESUMEN: la venta existe, con su numero de documento y su
        // numero de control.
        await expect(page.getByTestId('pos-summary')).toBeVisible();

        // EL ESTADO FISCAL: EMITIDO. Se mira el atributo, no la etiqueta: la
        // etiqueta sale del catalogo y su texto depende del idioma.
        await expect(page.getByTestId('pos-summary-fiscal')).toHaveAttribute('data-fiscal-status', 'issued');

        const numero = ((await page.getByTestId('pos-summary-document').textContent()) ?? '').trim();
        const control = ((await page.getByTestId('pos-summary-control').textContent()) ?? '').trim();

        expect(numero).not.toBe('');
        expect(control).toMatch(/\d/);

        // LA VENTA EXISTE: esta en la lista de ventas, con su numero.
        await page.goto('/ventas');

        const venta = page.getByRole('link', { name: numero, exact: true });

        await expect(venta).toBeVisible();
        await venta.click();

        // EL COMPROBANTE SE PUEDE CONSULTAR: desde la ficha de la venta, con
        // el enlace al papel.
        const comprobante = page.locator('a[href^="/comprobantes/"]');

        await expect(comprobante).toBeVisible();
        await comprobante.click();

        await expect(page.locator('body')).toContainText(numero);
        await expect(page.locator('body')).toContainText(control);
    });

    test('con la caja del dia cerrada, el mostrador dice que esta cerrada y no ofrece lo que no se puede hacer', async ({ page }) => {
        await login(page);

        // LA CAJA DEL DIA, ABIERTA: el flujo del cajero la abre, y esta prueba
        // la cierra (el cierre es de UNA unidad: una fecha de negocio, una
        // caja).
        await ensureRegisterOfTheDay(page);

        // SE CIERRA, desde la pantalla del dia, contando las piezas que dice
        // el libro.
        await closeRegisterOfTheDay(page);

        // EL MOSTRADOR: ahora el aviso dice OTRA cosa. El estado va en el
        // atributo, que es DATO y no depende del idioma.
        await page.goto('/caja');

        const aviso = page.getByTestId('pos-register-notice');

        await expect(aviso).toBeVisible();
        await expect(aviso).toHaveAttribute('data-register-state', 'closed');

        // LAS TRES FRASES del catalogo: que esta cerrada, que no se puede
        // abrir, y que reabrirlo es `cash_day.reopen`. El copy se compara con
        // el CATALOGO que la propia aplicacion entrego.
        await expect(aviso).toContainText(await translation(page, 'pos.register.closed_notice'));
        await expect(aviso).toContainText(await translation(page, 'pos.register.closed_cannot_open'));
        await expect(aviso).toContainText(await translation(page, 'pos.register.closed_reopen_permission'));

        // Y NO HAY NINGUNA ACCION: el cajero NO tiene `cash_day.reopen`, y el
        // aviso no le ofrece una accion que no puede hacer. Ni reabrir (que
        // es de otro permiso) ni abrir (que un dia cerrado no se abre).
        await expect(page.getByTestId('pos-reopen-register')).toHaveCount(0);
        await expect(page.getByTestId('pos-open-register')).toHaveCount(0);

        // Y EL COBRO SIGUE RECHAZANDOSE, con su motivo: una caja cerrada no
        // admite movimientos, y la regla del cobro no se toca.
        const codigo = await firstProductCode(page);

        await searchProduct(page, codigo);
        await addProductToCart(page, codigo);
        await expectTotal(page);
        await typeReceivedAmount(page);
        await chooseCashPayment(page);

        await page.getByTestId('pos-charge').click();

        const error = page.getByTestId('pos-charge-error');

        await expect(error).toBeVisible();

        const motivo = await translation(page, 'pos.cobro.caja_no_abierta');

        await expect(error).toContainText(motivo.split('{detalle}')[0] ?? motivo);

        // Y QUIEN TIENE EL PERMISO SI VE LA ACCION: el supervisor, que tiene
        // `cash_day.reopen` (que el cajero NO tiene).
        await loginAsSupervisor(page);
        await page.goto('/caja');

        await expect(page.getByTestId('pos-register-notice')).toHaveAttribute('data-register-state', 'closed');
        await expect(page.getByTestId('pos-reopen-register')).toBeVisible();

        // Y LA CAJA SE REABRE, para que el E2E que venga la encuentre abierta:
        // una caja cerrada no admite movimientos, y el E2E que cobra la
        // necesita.
        await reopenRegisterOfTheDay(page);

        await page.goto('/caja');

        await expect(page.getByTestId('pos-register-notice')).toHaveCount(0);
    });
});
