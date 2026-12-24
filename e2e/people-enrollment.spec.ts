import { clavesEnCrudo, translation } from './support/catalog';
import { expect, test } from './support/fixtures';
import { loginAsSupervisor } from './support/till';

/**
 * EL ALTA DE UNA PERSONA (F3-71).
 *
 * REGLA que fija este fichero: *el alta se hace por la PANTALLA, en un
 * navegador de verdad*. El formulario, el endpoint, la sesion y el aviso son
 * los de la aplicacion, y el copy se compara con el CATALOGO que la propia
 * aplicacion entrego. Y LA PERSONA NUEVA ENTRA: el alta no solo escribe la
 * fila, entrega unas credenciales que funcionan.
 */
test('una persona se da de alta y entra con las credenciales que se le han dado', async ({ page }) => {
    const sufijo = Date.now();
    const correo = `cajero.nuevo.${sufijo}@example.com`;

    await loginAsSupervisor(page);

    await page.goto('/usuarios');

    await page.locator('#user-username').fill(`cajero.nuevo.${sufijo}`);
    await page.locator('#user-name').fill('Cajero Nuevo');
    await page.locator('#user-email').fill(correo);
    await page.locator('#user-password').fill('una-clave-larga');
    await page.locator('#user-password-confirmation').fill('una-clave-larga');

    await page.locator('#user-role').click();
    await page.getByRole('option', { name: 'Cashier' }).click();

    await page.getByTestId('user-store').first().click();

    await page.getByTestId('users-create').click();

    // EL AVISO: la persona se ha creado, con el copy del catalogo.
    const aviso = page.getByTestId('users-notice');

    await expect(aviso).toBeVisible();
    await expect(aviso).toContainText(await translation(page, 'users.index.created'));

    // Y ESTA EN LA LISTA.
    await expect(page.getByText(correo)).toBeVisible();

    // Y LA PANTALLA NO MUESTRA CLAVES EN CRUDO: ni una.
    expect(await clavesEnCrudo(page, 'users/index')).toEqual([]);

    // Y LA PERSONA NUEVA ENTRA con las credenciales que se le han dado.
    await page.context().clearCookies();
    await page.goto('/login');
    await page.locator('#email').fill(correo);
    await page.locator('#password').fill('una-clave-larga');
    await page.locator('form button[type="submit"]').click();

    await expect(page).not.toHaveURL(/\/login/);
});
