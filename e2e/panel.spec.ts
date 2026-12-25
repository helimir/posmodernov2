import { clavesEnCrudo, translation } from './support/catalog';
import { expect, test } from './support/fixtures';
import { login, loginAsSupervisor } from './support/till';

/**
 * EL PANEL DEL NEGOCIO: la primera pantalla, en un navegador de verdad.
 *
 * REGLA que fija este fichero: *el panel se ve, y lo que dice son las cifras
 * de SU tienda y de SU dia*.
 *
 * Y LA PANTALLA NO ES UNA CONSOLA: el panel informa, y por eso no ofrece ni
 * un formulario ni un boton. Mirar el negocio no puede cambiar el negocio, y
 * un panel con botones seria un panel con escrituras.
 *
 * Y LA COLA DE LAS ANULACIONES es la mesa de trabajo de quien puede
 * ejecutarlas: el cajero PIDE la anulacion, el supervisor la EJECUTA, y el
 * panel solo le enseña la cola a quien la puede ejecutar.
 */
test.describe('el panel del negocio', () => {
    test('el panel dice de que tienda habla, de que dia y como va el dia', async ({ page }) => {
        await login(page);
        await page.goto('/dashboard');

        // LA TIENDA Y EL DIA: el panel los dice, y no los deja en el aire.
        await expect(page.getByTestId('dashboard-store')).toBeVisible();
        await expect(page.getByTestId('dashboard-store')).not.toBeEmpty();
        await expect(page.getByTestId('dashboard-business-date')).toContainText(/\d{4}-\d{2}-\d{2}/);

        // EL ESTADO DEL DIA: el que dice el DOMINIO, y el panel lo lee.
        const estado = page.getByTestId('dashboard-day-state');

        await expect(estado).toBeVisible();
        await expect(estado).toHaveAttribute('data-state', /not_opened|open|closed/);

        // Y LAS CIFRAS del dia: las ventas, la caja y lo que se acaba.
        await expect(page.getByTestId('dashboard-sales-count')).toContainText(/\d/);
        await expect(page.getByTestId('dashboard-sales-total')).toContainText(/\d/);
        await expect(page.getByTestId('dashboard-cash-total')).toContainText(/\d/);
        await expect(page.getByTestId('dashboard-low-stock-count')).toContainText(/\d/);

        // Y LA CAJA: el saldo en curso y el desglose de lo que entro.
        await expect(page.getByTestId('dashboard-expected-balance')).toContainText(/\d/);

        // Y EL COPY es el del CATALOGO: el texto del estado se compara con el
        // paquete que la propia aplicacion entrego, no con un texto escrito
        // aqui (el idioma por defecto es el espanol).
        const etiqueta = await translation(page, 'dashboard.day_state_open');
        const cerrada = await translation(page, 'dashboard.day_state_closed');
        const noAbierta = await translation(page, 'dashboard.day_state_not_opened');

        await expect(estado).toHaveText(new RegExp(`${etiqueta}|${cerrada}|${noAbierta}`));

        // Y LA PANTALLA NO MUESTRA CLAVES: ni una. La comparacion del estado
        // dice que ESE texto llego; esto dice que no hay NINGUNA clave en
        // crudo en toda la pantalla (una que este test no mire).
        const crudas = await clavesEnCrudo(page, 'dashboard');

        expect(crudas).toEqual([]);
    });

    test('el panel no ofrece ninguna accion: informa y no escribe', async ({ page }) => {
        await login(page);
        await page.goto('/dashboard');

        const panel = page.getByTestId('dashboard-panel');

        await expect(panel).toBeVisible();

        // NI UN FORMULARIO NI UN BOTON dentro del panel: el panel es una
        // pantalla de cifras, y una pantalla de cifras no escribe.
        await expect(panel.locator('form')).toHaveCount(0);
        await expect(panel.getByRole('button')).toHaveCount(0);
    });

    test('la cola de las anulaciones solo la ve quien puede anular', async ({ page }) => {
        // EL CAJERO: PIDE la anulacion de una venta, pero no la ejecuta. La
        // cola es la mesa de trabajo de quien la ejecuta, y el panel no le
        // enseña la mesa ajena.
        await login(page);
        await page.goto('/dashboard');

        await expect(page.getByTestId('dashboard-panel')).toBeVisible();
        await expect(page.getByTestId('dashboard-void-requests')).toHaveCount(0);

        // Y EL SUPERVISOR: puede anular, asi que la ve.
        await loginAsSupervisor(page);
        await page.goto('/dashboard');

        await expect(page.getByTestId('dashboard-void-requests')).toBeVisible();
        await expect(page.getByTestId('dashboard-void-requests')).toContainText(
            await translation(page, 'common.void_requests'),
        );
    });
});
