import { clavesEnCrudo, translation } from './support/catalog';
import { eliminarTienda } from './support/database';
import { expect, test } from './support/fixtures';
import { loginAsSupervisor } from './support/till';

/**
 * EL ALTA DE UNA TIENDA (F3-71-b).
 *
 * REGLA que fija este fichero: *el alta se hace por la PANTALLA, en un
 * navegador de verdad*. El formulario, el endpoint, la sesion y el aviso son
 * los de la aplicacion, y el copy se compara con el CATALOGO que la propia
 * aplicacion entrego.
 *
 * Y LAS TRES COSAS QUE EL ALTA DEJA, Y QUE SE COMPRUEBAN EN PANTALLA:
 *
 *  - la tienda ESTA EN LA LISTA, con su codigo NATURAL normalizado (en
 *    mayusculas, como lo declara el dominio);
 *  - la tienda de DEMOSTRACION NO esta en la lista: no es una tienda del
 *    negocio, y la lista sale de `BusinessStores`;
 *  - la pantalla NO MUESTRA CLAVES EN CRUDO.
 *
 * Y LA TIENDA QUE ESTE E2E CREA SE BORRA AL TERMINAR: la base del E2E es la
 * de todos los ficheros de prueba, y una tienda del negocio que se queda
 * cambia la lista de tiendas que ve la pantalla de las personas.
 */
test('una tienda se da de alta por la pantalla y queda con su codigo natural', async ({ page }) => {
    const sufijo = Date.now();
    const codigo = `NORTE${sufijo}`;

    await loginAsSupervisor(page);

    try {
        await page.goto('/tiendas');

        await page.locator('#store-name').fill('Sucursal Norte');
        // El codigo se teclea en minusculas: el DOMINIO lo normaliza (en
        // mayusculas y sin espacios), y la pantalla ensena el codigo ya
        // normalizado.
        await page.locator('#store-code').fill(codigo.toLowerCase());
        await page.locator('#store-tax-id').fill('J-12345678-9');

        await page.locator('#store-country').click();
        await page.getByRole('option', { name: 'Venezuela' }).click();

        await page.getByTestId('stores-create').click();

        // EL AVISO: la tienda se ha creado, con el copy del catalogo.
        const aviso = page.getByTestId('stores-notice');

        await expect(aviso).toBeVisible();
        await expect(aviso).toContainText(await translation(page, 'stores.index.created'));

        // Y ESTA EN LA LISTA, con su codigo NATURAL normalizado.
        await expect(page.getByTestId('stores-code')).toHaveCount(1);
        await expect(page.getByTestId('stores-code')).toHaveText(codigo);

        // Y LA TIENDA DE DEMOSTRACION NO ESTA: no es una tienda del negocio, y
        // la lista sale de `BusinessStores`.
        await expect(page.getByText('Tienda de demostracion')).toHaveCount(0);

        // Y LA PANTALLA NO MUESTRA CLAVES EN CRUDO: ni una.
        expect(await clavesEnCrudo(page, 'stores/index')).toEqual([]);
    } finally {
        eliminarTienda(codigo);
    }
});
