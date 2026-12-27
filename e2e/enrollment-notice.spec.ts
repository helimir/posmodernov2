import { readFileSync } from 'node:fs';
import path from 'node:path';

import { clavesEnCrudo, translation } from './support/catalog';
import { expect, test } from './support/fixtures';

/**
 * EL AVISO DEL ALTA (F3-73-b).
 *
 * REGLA que fija este fichero: *quien pide el alta se entera de que su
 * solicitud esta registrada y ESPERA a que un administrador la apruebe*.
 *
 * Y EL AVISO SE COMPRUEBA EN EL CORREO DE VERDAD: el aviso es un TRABAJO en
 * cola, y lo que sale de la cola es el mensaje que el transporte ha
 * aceptado. El E2E mira ese mensaje (el que el transporte deja en el log del
 * servidor) y lo compara con el CATALOGO que la propia aplicacion entrego.
 *
 * Y LA PANTALLA NO MUESTRA CLAVES EN CRUDO: ni una.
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
 * UNA SOLICITUD DE ALTA AVISA A QUIEN LA PIDIO.
 */
test('una solicitud de alta avisa a quien la pidio y el aviso dice que espera', async ({ page }) => {
    const sufijo = Date.now();
    const correo = `solicitud.aviso.${sufijo}@example.com`;

    // LA PUERTA PUBLICA: sin sesion, en un navegador de verdad.
    await page.goto('/register');

    await page.locator('#name').fill('Persona del aviso');
    await page.locator('#email').fill(correo);

    await page.locator('form button[type="submit"]').click();

    // Y LA PERSONA SIGUE FUERA: la solicitud espera a un administrador.
    await expect(page).toHaveURL(/\/register\/pending/);

    // LA PANTALLA lo dice con el copy del catalogo.
    await expect(
        page.getByRole('heading', { name: await translation(page, 'auth.register.pendiente_titulo') }),
    ).toBeVisible();

    // Y EL AVISO SALIO: el transporte tiene el mensaje, con el ASUNTO del
    // catalogo.
    const asunto = await translation(page, 'mail.enrollment.asunto');

    expect(colaDelCorreo()).toContain(asunto);

    // Y va SOLO al correo de quien pidio el alta, con el CUERPO del catalogo.
    const cuerpo = await translation(page, 'mail.enrollment.cuerpo');

    expect(colaDelCorreo()).toContain(correo);
    expect(colaDelCorreo()).toContain(cuerpo);

    // Y LA PANTALLA NO MUESTRA CLAVES EN CRUDO: ni una.
    expect(await clavesEnCrudo(page, 'auth/register')).toEqual([]);
});
