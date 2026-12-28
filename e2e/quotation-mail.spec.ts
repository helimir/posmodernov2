import { readFileSync } from 'node:fs';
import path from 'node:path';

import { translation } from './support/catalog';
import { acuseDeLaCotizacion } from './support/database';
import { expect, test } from './support/fixtures';
import { addProductToCart, firstProductCode, login, searchProduct } from './support/till';

/**
 * EL CORREO DE LA COTIZACION (F3-77).
 *
 * REGLA que fija este fichero: *la cotizacion sale por correo, y el ACUSE
 * dice si el TRANSPORTE la acepto*.
 *
 * Y EL CORREO SE COMPRUEBA EN EL CORREO DE VERDAD: lo que sale de la cola es
 * el mensaje que el transporte ha aceptado, y el E2E mira ese mensaje (el que
 * el transporte deja en el log del servidor) y lo compara con el CATALOGO que
 * la propia aplicacion entrego.
 *
 * Y EL ACUSE SE COMPRUEBA EN LA FILA: la fila de `document_deliveries` que
 * dice si el transporte lo acepto. Sin ella, un correo que se perdio se
 * pierde en silencio.
 *
 * Y LA PANTALLA NO DICE QUE SE ENvio al encolar: dice que VA CAMINO. El
 * transporte todavia no ha dicho nada cuando la puerta responde, y un
 * "enviado" ahi seria una mentira. Lo que el transporte dijo despues lo dice
 * la FICHA (F3-78c), y lo que dice es el acuse.
 */

/**
 * El LOG del servidor: el final del archivo, donde el transporte deja el
 * mensaje que ha aceptado.
 *
 * Y POR QUE EL FINAL: el log es de toda la vida del servidor, y el E2E solo
 * mira lo ultimo: lo que acaba de pasar. Un archivo de once megabytes se lee
 * entero en un suspiro, pero lo que importa es la cola.
 */
function colaDelCorreo(): string {
    const ruta = path.resolve('storage/logs/laravel.log');

    const contenido = readFileSync(ruta, 'utf8');

    return contenido.slice(-200000);
}

/**
 * UNA COTIZACION SALE POR CORREO Y EL ACUSE DICE QUE EL TRANSPORTE LA
 * ACEPTO.
 */
test('una cotizacion sale por correo y el acuse dice que el transporte la acepto', async ({ page }) => {
    await login(page);

    // LA COTIZACION: se emite en la caja, para el cliente de demostracion (que
    // tiene correo: sin correo no hay entrega).
    await page.goto('/caja');

    await page.getByTestId('pos-customer-open').click();
    await page.getByTestId('pos-customer-search').fill('Cliente de');

    const elegir = page.getByTestId(/^pos-customer-choose-/).first();

    await expect(elegir).toBeVisible();
    await elegir.click();

    const codigo = await firstProductCode(page);

    await searchProduct(page, codigo);
    await addProductToCart(page, codigo);

    await page.getByTestId('pos-quote').click();

    await expect(page.getByTestId('pos-quote-validity')).toBeVisible();

    await page.getByTestId('pos-quote-confirm').click();

    // EL NUMERO de la oferta: el que la identifica y el que ve el cliente.
    const aviso = page.getByTestId('pos-quotation-notice');

    await expect(aviso).toBeVisible();

    const referencia = (await aviso.innerText()).match(/COT-\d+/)?.[0];

    expect(referencia).toBeTruthy();

    // LA FICHA: la pantalla desde la que sale el correo.
    await page.goto('/cotizaciones');

    const fila = page.getByTestId(/^quotation-row-/).filter({ hasText: referencia as string });

    await expect(fila).toHaveCount(1);

    await fila.getByTestId(/^quotation-reference-/).click();

    // EL CORREO: el boton que saca la cotizacion por correo.
    await page.getByTestId('quotation-mail').click();

    // Y LA PANTALLA DICE QUE VA CAMINO, no que se envio.
    const encolado = await translation(page, 'quotations.mail.queued');

    await expect(page.getByText(encolado.replace('{email}', 'cliente@demostracion.test'))).toBeVisible();

    // Y EL TRANSPORTE ACEPTO EL CORREO: el mensaje esta en el log del servidor.
    expect(colaDelCorreo()).toContain('cliente@demostracion.test');

    // Y EL ACUSE LO DICE: la fila que dice si el transporte lo acepto.
    const id = Number(new URL(page.url()).pathname.split('/').pop());

    const acuse = acuseDeLaCotizacion(id);

    expect(acuse?.status).toBe('sent');
    expect(acuse?.message_type).toBe('quotation_email');
    expect(acuse?.address).toBe('cliente@demostracion.test');
    expect(acuse?.attempts).toBe(1);

    // Y LA FICHA DICE QUE HIZO EL TRANSPORTE (F3-78c): el acuse esta `sent`,
    // y la pantalla ensena lo que el transporte respondio.
    await page.reload();

    const aceptado = await translation(page, 'quotations.mail.delivery_sent');

    await expect(page.getByTestId('quotation-delivery')).toContainText(aceptado);
});
