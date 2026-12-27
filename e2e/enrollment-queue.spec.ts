import { clavesEnCrudo, translation } from './support/catalog';
import { expect, test } from './support/fixtures';
import { loginAsSupervisor } from './support/till';

/**
 * LA COLA DE LAS SOLICITUDES DE ALTA (F3-72-c).
 *
 * REGLA que fija este fichero: *la cola se vacia EN LA PANTALLA DE LAS
 * PERSONAS, en un navegador de verdad*. La solicitud se pide por la PUERTA
 * PUBLICA (la de quien no tiene sesion), el administrador la ve en la cola,
 * y la decide con el formulario de la pantalla.
 *
 * Y LAS DOS DECISIONES, Y LO QUE DEJAN:
 *
 *  - APROBAR instala a la persona (con su rol, con su ambito y con la clave
 *    que escribe el administrador) y la persona ENTRE con esas credenciales;
 *  - RECHAZAR deja su motivo, no instala a nadie y saca la solicitud de la
 *    cola.
 *
 * Y EL COPY se compara con el CATALOGO que la propia aplicacion entrego, y la
 * pantalla no muestra ni una clave en crudo.
 */

/**
 * PIDE una solicitud de alta por la PUERTA PUBLICA, en un navegador de verdad.
 *
 * Y LA PUERTA ES LA DE VERDAD: el formulario, el limite y la respuesta (la
 * pantalla de "tu solicitud espera"). Un `actingAs` de las pruebas de PHP no
 * pasaria por el arranque, y el arranque es justo lo que falla en produccion.
 */
async function pedirSolicitud(page: import('@playwright/test').Page, correo: string, nombre: string): Promise<void> {
    await page.goto('/register');

    await page.locator('#name').fill(nombre);
    await page.locator('#email').fill(correo);

    await page.locator('form button[type="submit"]').click();

    // Y LA PERSONA SIGUE FUERA: la solicitud espera a un administrador.
    await expect(page).toHaveURL(/\/register\/pending/);
}

/**
 * UNA SOLICITUD SE APRUEBA: la persona se instala y entra.
 */
test('una solicitud de alta se aprueba en la pantalla de las personas y la persona entra', async ({ page }) => {
    const sufijo = Date.now();
    const correo = `solicitud.${sufijo}@example.com`;

    // LA SOLICITUD: por la puerta publica, sin sesion.
    await pedirSolicitud(page, correo, 'Persona del E2E');

    // EL ADMINISTRADOR: la cola de las personas.
    await loginAsSupervisor(page);
    await page.goto('/usuarios');

    // LA COLA: la solicitud esta, y no hay ninguna vacia.
    await expect(page.getByTestId('users-queue-empty')).toHaveCount(0);
    await expect(page.getByText(correo)).toBeVisible();

    // APROBAR: con el rol, con el ambito y con las credenciales.
    // LA FILA DE ESTA SOLICITUD: la base del E2E es compartida y la cola
    // puede traer solicitudes de otro recorrido.
    const fila = page.getByTestId(/^users-request-\d+$/).filter({ hasText: correo });

    await fila.getByTestId(/^users-request-approve-\d+$/).click();

    await page.locator('#request-username').fill(`persona.${sufijo}`);
    await page.locator('#request-password').fill('una-clave-larga');
    await page.locator('#request-password-confirmation').fill('una-clave-larga');

    await page.locator('#request-role').click();
    await page.getByRole('option', { name: 'Cashier' }).click();

    await page.getByTestId('user-request-store').first().click();

    await page.getByTestId('users-request-approve-submit').click();

    // EL AVISO: la solicitud se ha aprobado, con el copy del catalogo.
    const aviso = page.getByTestId('users-notice');

    await expect(aviso).toBeVisible();
    await expect(aviso).toContainText(await translation(page, 'users.index.approved'));

    // Y LA PERSONA ESTA EN LA LISTA: la aprobacion instala a la persona.
    await expect(page.getByText(correo)).toBeVisible();

    // Y LA COLA YA NO LA TIENE: una solicitud se decide una vez.
    await expect(page.getByTestId(/^users-request-\d+$/).filter({ hasText: correo })).toHaveCount(0);

    // Y LA PANTALLA NO MUESTRA CLAVES EN CRUDO: ni una.
    expect(await clavesEnCrudo(page, 'users/index')).toEqual([]);

    // Y LA PERSONA NUEVA ENTRA con las credenciales que le dio el
    // administrador.
    await page.context().clearCookies();
    await page.goto('/login');
    await page.locator('#email').fill(correo);
    await page.locator('#password').fill('una-clave-larga');
    await page.locator('form button[type="submit"]').click();

    await expect(page).not.toHaveURL(/\/login/);
});

/**
 * UNA SOLICITUD SE RECHAZA: con su motivo, y sin instalar a nadie.
 */
test('una solicitud de alta se rechaza con su motivo y no instala a nadie', async ({ page }) => {
    const sufijo = Date.now();
    const correo = `rechazada.${sufijo}@example.com`;

    // LA SOLICITUD: por la puerta publica, sin sesion.
    await pedirSolicitud(page, correo, 'Persona que se rechaza');

    // EL ADMINISTRADOR: la cola de las personas.
    await loginAsSupervisor(page);
    await page.goto('/usuarios');

    await expect(page.getByText(correo)).toBeVisible();

    // RECHAZAR: con su motivo.
    const fila = page.getByTestId(/^users-request-\d+$/).filter({ hasText: correo });

    await fila.getByTestId(/^users-request-reject-\d+$/).click();

    await page.locator('#request-reason').fill('No es del negocio');
    await page.getByTestId('users-request-reject-submit').click();

    // EL AVISO: la solicitud se ha rechazado, con el copy del catalogo.
    const aviso = page.getByTestId('users-notice');

    await expect(aviso).toBeVisible();
    await expect(aviso).toContainText(await translation(page, 'users.index.rejected'));

    // Y LA COLA YA NO LA TIENE: la solicitud se decidio.

    // Y NO HAY PERSONA: un rechazo no instala a nadie.
    await expect(page.getByTestId(/^users-request-\d+$/).filter({ hasText: correo })).toHaveCount(0);

    // Y LA PANTALLA NO MUESTRA CLAVES EN CRUDO: ni una.
    expect(await clavesEnCrudo(page, 'users/index')).toEqual([]);
});
