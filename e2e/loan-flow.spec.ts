import { expect, test } from './support/fixtures';
import { prestamoEnBorrador } from './support/database';
import { loginAsSupervisor } from './support/till';

/**
 * EL BACKOFFICE DEL PRESTAMO: el credito se ve y se cierra.
 *
 * REGLA que fija este fichero: *el prestamo se MIRA y se CIERRA en una
 * pantalla de verdad*. La lista lo enseña con su referencia, su cliente y lo
 * que debe, y la ficha lo enseña con sus cifras, su calendario y lo que se le
 * puede hacer.
 *
 * Y POR QUE NO ABRE LA CAJA DEL DIA: porque el E2E mira la LISTA y la FICHA
 * y CIERRA el papel, y nada de eso mueve el efectivo (dar el dinero y cobrarlo
 * si lo mueven, y la caja abierta ataria este E2E al ORDEN de los ficheros: el
 * flujo del cajero deja la caja abierta, y un E2E que depende del orden de
 * los ficheros es un E2E que depende del alfabeto).
 */
test.describe.configure({ mode: 'serial' });

test.describe('los prestamos', () => {
    test('la lista muestra el prestamo y la ficha lo cierra', async ({ page }) => {
        await loginAsSupervisor(page);

        // EL PRESTAMO ACORDADO: la fila que el mostrador deja cuando acuerda el
        // credito con el cliente. Se escribe a mano porque el formulario de
        // alta del prestamo es todavia otro trabajo.
        const prestamo = prestamoEnBorrador();

        // LA LISTA: el backoffice lo muestra, con su referencia y lo que debe.
        await page.goto('/prestamos');

        const fila = page.getByTestId(/^loan-reference-/).first();

        await expect(fila).toBeVisible();
        await expect(fila).toContainText(prestamo.reference_no);

        // Y LA FICHA: sus cifras y su calendario.
        await page.getByTestId(`loan-reference-${prestamo.id}`).click();

        await expect(page.getByTestId('loan-reference')).toContainText(prestamo.reference_no);
        await expect(page.getByTestId('loan-principal')).toContainText(/\d/);
        await expect(page.getByTestId('loan-total')).toContainText(/\d/);
        await expect(page.getByTestId('loan-quota')).toHaveCount(2);

        // Y EL ESTADO: BORRADOR, que es lo primero que se ve de un prestamo
        // (el dinero todavia no ha salido de la caja).
        await expect(page.getByTestId('loan-status')).toContainText('Borrador');

        // LA CANCELACION: el papel se cierra, con su motivo.
        const motivo = page.getByTestId('loan-cancel-reason');

        await motivo.fill('El cliente ya no lo quiere');

        await page.getByTestId('loan-cancel').click();

        await expect(page.getByTestId('loan-notice')).toBeVisible();

        // Y EL PRESTAMO QUEDA CANCELADO: el estado lo dice la pantalla.
        await expect
            .poll(async () => {
                await page.goto(`/prestamos/${prestamo.id}`);

                return (await page.getByTestId('loan-status').textContent()) ?? '';
            })
            .toContain('Cancelado');
    });
});
