import { expect, test } from './support/fixtures';
import { pedidoRecebido } from './support/database';
import { loginAsSupervisor } from './support/till';

/**
 * EL BACKOFFICE DEL PEDIDO: el compromiso se ve y se mueve.
 *
 * REGLA que fija este fichero: *el pedido se MIRA y se CONFIRMA en una
 * pantalla de verdad*. La lista lo enseña con su numero y su estado, y la
 * ficha lo enseña con sus lineas, su total y lo que se le puede hacer.
 *
 * Y POR QUE NO ABRE LA CAJA DEL DIA: porque CONFIRMAR un pedido NO es cobrar,
 * y una confirmacion no toca la caja del dia (no escribe asiento ni mueve el
 * efectivo). Y abrirla ataria este E2E al ORDEN de los ficheros: el flujo del
 * cajero deja la caja abierta, y un E2E que depende del orden de los ficheros
 * es un E2E que depende del alfabeto (lo que la F3-33 dejo escrito).
 */
test.describe.configure({ mode: 'serial' });

test.describe('los pedidos', () => {
    test('la lista muestra el pedido y la ficha lo confirma', async ({ page }) => {
        await loginAsSupervisor(page);

        // EL PEDIDO RECIBIDO: la fila que el mostrador deja cuando el cliente
        // pide. Se escribe a mano porque el formulario de alta del pedido es
        // todavia otro trabajo.
        const pedido = pedidoRecebido();

        // LA LISTA: el backoffice lo muestra, con su numero y su estado.
        await page.goto('/pedidos');

        const fila = page.getByTestId(/^order-reference-/).first();

        await expect(fila).toBeVisible();
        await expect(fila).toContainText(pedido.reference_no);

        // Y LA FICHA: sus lineas y su total.
        await page.getByTestId(`order-reference-${pedido.id}`).click();

        await expect(page.getByTestId('order-reference')).toContainText(pedido.reference_no);
        await expect(page.getByTestId('order-line')).toHaveCount(1);
        await expect(page.getByTestId('order-total')).toContainText(/\d/);

        // Y EL ESTADO: RECIBIDO, que es lo primero que se ve de un pedido.
        await expect(page.getByTestId('order-status')).toContainText('Recibido');

        // LA CONFIRMACION: el negocio se compra el compromiso, y la pantalla
        // lo dice cuando el servidor lo dice.
        const confirmar = page.getByTestId('order-confirm');

        await expect(confirmar).toBeVisible();
        await confirmar.click();

        await expect(page.getByTestId('order-notice')).toBeVisible();

        // Y EL PEDIDO QUEDA CONFIRMADO: el estado lo dice la pantalla.
        await expect
            .poll(async () => {
                await page.goto(`/pedidos/${pedido.id}`);

                return (await page.getByTestId('order-status').textContent()) ?? '';
            })
            .toContain('Confirmado');
    });
});
