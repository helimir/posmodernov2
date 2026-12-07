import { clavesEnCrudo, translation } from './support/catalog';
import { expect, test } from './support/fixtures';
import { addProductToCart, firstProductCode, login, searchProduct } from './support/till';

/**
 * EL BACKOFFICE DE LAS COTIZACIONES: la oferta sale de la tienda.
 *
 * REGLA que fija este fichero: *el recorrido COMPLETO, en un navegador de
 * verdad*. La caja emite la cotizacion, la LISTA la muestra, la FICHA enseña
 * sus lineas y su total, y el PAPEL sale con el contenido del documento.
 *
 * Y POR QUE EN UN FICHERO PROPIO y no en el del cajero: el del cajero prueba
 * el COBRO, y el cobro es un camino distinto del de cotizar. Cotizar no cobra:
 * no consume stock, no mueve la caja y no emite un comprobante fiscal.
 *
 * Y POR QUE NO ABRE LA CAJA DEL DIA: porque cotizar NO ES cobrar, y una
 * cotizacion no toca la caja del dia (no escribe asiento ni mueve el
 * efectivo). Y abrirla ataria este E2E al ORDEN de los ficheros: el flujo
 * del cajero deja la caja abierta, y un E2E que depende del orden de los
 * ficheros es un E2E que depende del alfabeto (lo que la F3-33 dejo
 * escrito).
 *
 * Y EL PAPEL SE COMPRUEBA POR SU CONTENIDO, no por que el fichero exista: un
 * papel vacio es un papel que no dice nada, y un documento que no dice lo que
 * ofrece es un documento falso.
 */
test.describe.configure({ mode: 'serial' });

test.describe('las cotizaciones', () => {
    test('la caja emite una cotizacion, la lista la muestra y el papel sale con su contenido', async ({ page }) => {
        await login(page);

        // EL MOSTRADOR: la pantalla donde se cotiza.
        await page.goto('/caja');

        // EL CLIENTE: una cotizacion es un documento PARA el cliente, y sin
        // cliente no hay documento.
        await page.getByTestId('pos-customer-open').click();
        await page.getByTestId('pos-customer-search').fill('Cliente de');

        const elegir = page.getByTestId(/^pos-customer-choose-/).first();

        await expect(elegir).toBeVisible();
        await elegir.click();

        // EL CARRITO: un producto del catalogo, como en cualquier cobro.
        const codigo = await firstProductCode(page);

        await searchProduct(page, codigo);
        await addProductToCart(page, codigo);

        // LA COTIZACION: su fecha de validez y su boton.
        await page.getByTestId('pos-quote').click();

        await expect(page.getByTestId('pos-quote-validity')).toBeVisible();

        await page.getByTestId('pos-quote-confirm').click();

        // EL AVISO: la oferta se emitio, con su numero. El numero es el que
        // ve el cliente (el prefijo de la serie de las cotizaciones), y por eso
        // se comprueba el PREFIJO y no el numero entero: el numero depende de
        // cuantas ofertas se han emitido antes en esta base.
        const aviso = page.getByTestId('pos-quotation-notice');

        await expect(aviso).toBeVisible();
        await expect(aviso).toContainText('COT-');

        // Y LA PANTALLA NO MUESTRA CLAVES: ni una.
        expect(await clavesEnCrudo(page, 'pos/index')).toEqual([]);

        // LA LISTA: el backoffice la muestra, con su numero y su estado.
        await page.goto('/cotizaciones');

        const fila = page.getByTestId(/^quotation-row-/).first();

        await expect(fila).toBeVisible();
        await expect(fila).toContainText('COT-');

        expect(await clavesEnCrudo(page, 'quotations/index')).toEqual([]);

        // LA FICHA: sus lineas y su total.
        await page.getByTestId(/^quotation-reference-/).first().click();

        await expect(page.getByTestId('quotation-line')).toHaveCount(1);
        await expect(page.getByTestId('quotation-total')).toContainText(/\d/);

        expect(await clavesEnCrudo(page, 'quotations/show')).toEqual([]);

        // EL PAPEL: el documento que sale de la tienda, con su contenido. Se
        // abre en otra pestana (el papel se imprime desde el navegador).
        const [papel] = await Promise.all([
            page.waitForEvent('popup'),
            page.getByTestId('quotation-paper').click(),
        ]);

        await papel.waitForLoadState('domcontentloaded');

        // Y DICE LO QUE TIENE QUE DECIR: su numero, su cliente y su total.
        await expect(papel.locator('[data-field="reference_no"]')).toContainText('COT-');
        await expect(papel.locator('[data-field="customer"]')).toContainText('Cliente de');
        await expect(papel.locator('[data-field="grand_total"]')).toContainText(/\d/);
        await expect(papel.locator('[data-field="line_0"]')).toBeVisible();

        // Y EL COPY DEL CATALOGO: la pantalla del mostrador avisa con el texto
        // que la propia aplicacion entrego, no con un texto escrito aqui.
        const emitido = await translation(page, 'pos.quotation.issued_notice');

        expect(emitido).toContain('{reference}');
    });
});
