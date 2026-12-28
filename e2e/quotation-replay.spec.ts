import { readFileSync } from 'node:fs';
import path from 'node:path';

import { acuseDeLaCotizacion, acuseFallido, reproducirCorreos } from './support/database';
import { expect, test } from './support/fixtures';
import { addProductToCart, firstProductCode, login, searchProduct } from './support/till';

/**
 * EL REPRODUCTOR DEL CORREO DE LA COTIZACION (F3-78b).
 *
 * REGLA que fija este fichero: *lo que el TRANSPORTE no acepto se vuelve a
 * probar solo*.
 *
 * Y POR QUE ESTA EN UN E2E Y NO SOLO EN UN TEST: el reproductor es un comando
 * del plan, y lo que se prueba aqui es la cadena ENTERA: el comando esta
 * registrado, encuentra el acuse, lo re-arma, el trabajo sale, el transporte
 * acepta el correo y el acuse queda `sent`. Un test de unidad no prueba la
 * cadena; un E2E si.
 *
 * Y EL ACUSE FALLIDO SE PONE A MANO: el E2E no puede hacer fallar al
 * transporte (el correo del E2E sale al log, y el log no rechaza nada). Lo que
 * el reproductor encuentra es ESA fila, y la fila se pone a mano para poder
 * mirar lo que el comando hace con ella.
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
 * UN CORREO DE COTIZACION QUE FALLO LO VUELVE A MANDAR EL REPRODUCTOR.
 */
test('un correo de cotizacion que fallo lo vuelve a mandar el reproductor', async ({ page }) => {
    await login(page);

    // LA COTIZACION: se emite en la caja, para el cliente de demostracion.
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

    const aviso = page.getByTestId('pos-quotation-notice');

    await expect(aviso).toBeVisible();

    const referencia = (await aviso.innerText()).match(/COT-\d+/)?.[0];

    expect(referencia).toBeTruthy();

    // LA FICHA: la pantalla desde la que sale el correo.
    await page.goto('/cotizaciones');

    const fila = page.getByTestId(/^quotation-row-/).filter({ hasText: referencia as string });

    await expect(fila).toHaveCount(1);

    await fila.getByTestId(/^quotation-reference-/).click();

    // LA FICHA: la navegacion de Inertia es asincrona, y el id sale de la
    // URL (es el de la fila que se acaba de abrir).
    await expect(page).toHaveURL(new RegExp('/cotizaciones/\\d+$'));

    const id = Number(new URL(page.url()).pathname.split('/').pop());

    // EL TRANSPORTE RECHAZO EL CORREO: el acuse queda `failed`, con su motivo.
    const acuseId = acuseFallido(id);

    expect(acuseId).toBeGreaterThan(0);

    // Y EL REPRODUCTOR PASA: el comando del plan, con el mismo entorno.
    reproducirCorreos();

    // 1. EL ACUSE ESTA ENVIADO: el transporte lo acepto.
    const acuse = acuseDeLaCotizacion(id);

    expect(acuse?.status).toBe('sent');
    expect(acuse?.message_type).toBe('quotation_email');
    expect(acuse?.attempts).toBe(2);

    // 2. Y EL CORREO SALIO DE VERDAD: esta en el log del servidor.
    expect(colaDelCorreo()).toContain('cliente@demostracion.test');
});
