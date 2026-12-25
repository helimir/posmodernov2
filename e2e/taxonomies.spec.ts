import { clavesEnCrudo, translation } from './support/catalog';
import { eliminarMaestro } from './support/database';
import { expect, test } from './support/fixtures';
import { loginAsSupervisor } from './support/till';

/**
 * LOS MAESTROS DEL CATALOGO (F3-65-c).
 *
 * REGLA que fija este fichero: *el cliente administra el catalogo maestro por
 * la PANTALLA, en un navegador de verdad*. El formulario, el endpoint, la
 * sesion y el aviso son los de la aplicacion, y el copy se compara con el
 * CATALOGO que la propia aplicacion entrego.
 *
 * Y LAS TRES COSAS QUE SE COMPRUEBAN EN PANTALLA: el maestro ENTRA por el
 * formulario, con su codigo NATURAL · su ESTADO se ve (activo o apagado),
 * porque el estado es lo que dice si el negocio lo ofrece · y APAGAR es un
 * ACTO y NO un borrado: la fila se queda en la pantalla, con su estado de
 * apagado, y la pantalla NO ofrece ninguna forma de borrar.
 *
 * Y EL MAESTRO QUE ESTE E2E CREA SE BORRA AL TERMINAR: la base del E2E es la
 * de todos los ficheros de prueba, y un maestro que se queda ensucia la lista
 * que ve la pantalla de las taxonomias.
 */
test('un maestro se da de alta por la pantalla y se apaga sin borrarse', async ({ page }) => {
    const sufijo = Date.now();
    const codigo = `E2E${sufijo}`;

    await loginAsSupervisor(page);

    try {
        await page.goto('/catalogos');

        // LA PESTANA de las categorias: las cuatro taxonomias estan en una sola
        // pantalla, y la de las categorias es la primera.
        await page.getByTestId('taxonomies-tab-category').click();

        // EL ALTA: el codigo (la clave natural) y el nombre.
        await page.locator('#taxonomy-code').fill(codigo);
        await page.locator('#taxonomy-name').fill('Categoria del E2E');
        await page.getByTestId('taxonomies-create').click();

        // EL AVISO: el maestro se ha creado, con el copy del catalogo.
        const aviso = page.getByTestId('taxonomies-notice');

        await expect(aviso).toBeVisible();
        await expect(aviso).toContainText(await translation(page, 'taxonomies.index.created'));

        // Y ESTA EN LA LISTA, con su codigo NATURAL.
        await expect(page.getByTestId(`taxonomies-row-${codigo}`)).toBeVisible();

        // Y SU ESTADO SE VE: nace activo.
        await expect(page.getByTestId(`taxonomies-state-${codigo}`)).toContainText(
            await translation(page, 'common.active'),
        );

        // EL APAGADO: un acto, no un borrado.
        await page.getByTestId(`taxonomies-deactivate-${codigo}`).click();

        await expect(page.getByTestId(`taxonomies-state-${codigo}`)).toContainText(
            await translation(page, 'common.inactive'),
        );

        // Y LA FILA SIGUE EN LA PANTALLA: apagar no borra (ADR-0004).
        await expect(page.getByTestId(`taxonomies-row-${codigo}`)).toBeVisible();

        // Y LA PANTALLA NO OFRECE NINGUNA FORMA DE BORRAR: el estado se cambia,
        // la fila no se destruye.
        await expect(page.getByTestId(/^taxonomies-delete-/)).toHaveCount(0);

        // Y LA PANTALLA NO MUESTRA CLAVES EN CRUDO: ni una.
        expect(await clavesEnCrudo(page, 'taxonomies/index')).toEqual([]);
    } finally {
        eliminarMaestro('categories', codigo);
    }
});
