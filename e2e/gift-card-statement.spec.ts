import { expect, test } from './support/fixtures';
import { ensureRegisterOfTheDay, login } from './support/till';

/**
 * EL PAPEL DEL SALDO DE LA TARJETA: el documento que el cliente se lleva.
 *
 * REGLA que fija este fichero: *la caja IMPRIME el papel, y el papel trae el
 * saldo*. No que el fichero exista: un papel vacio es un papel que no dice
 * nada, y un documento que no dice lo que ofrece es un documento falso.
 *
 * Y POR QUE EN UN FICHERO PROPIO y no en el del cajero: el del cajero prueba
 * el COBRO de una venta, y esto prueba otra cosa: que la VENTA de una tarjeta
 * de regalo (que no emite comprobante fiscal) produce un PAPEL con su saldo,
 * y que ese papel se imprime desde el mostrador.
 *
 * Y LA CAJA DEL DIA se abre SOLO si no esta abierta: el E2E no depende del
 * ORDEN de los ficheros (lo que la F3-33 dejo escrito), y otra prueba puede
 * haberla abierto ya.
 */
test.describe.configure({ mode: 'serial' });

test.describe('el papel del saldo de la tarjeta', () => {
    test('la caja vende una tarjeta, imprime su papel y el papel trae el saldo', async ({ page }) => {
        await login(page);

        // LA CAJA DEL DIA: abierta (si otra prueba no la abrio ya), porque
        // vender una tarjeta mete dinero en el cajon.
        await ensureRegisterOfTheDay(page);

        // EL MOSTRADOR: la pantalla donde se cobra.
        await page.goto('/caja');

        // LAS TARJETAS: el boton sale del mostrador, con su propio permiso.
        await page.getByTestId('pos-gift-cards-open').click();

        // LA VENTA de la tarjeta: lo que paga el cliente y lo que concede la
        // tarjeta. La diferencia es la promocion.
        await page.getByTestId('pos-gift-card-sell-open').click();

        await page.getByTestId('pos-gift-card-paid').fill('80.0000');
        await page.getByTestId('pos-gift-card-granted').fill('100.0000');

        await page.getByTestId('pos-gift-card-sell-confirm').click();

        // EL AVISO: la tarjeta se vendio, con su numero y su saldo.
        const aviso = page.getByTestId('pos-gift-card-notice');

        await expect(aviso).toBeVisible();
        await expect(aviso).toContainText('GC-');

        // EL PAPEL: se abre en otra pestana (el papel se imprime desde el
        // navegador, como el comprobante fiscal).
        const [papel] = await Promise.all([
            page.waitForEvent('popup'),
            page
                .getByTestId(/^pos-gift-card-print-/)
                .first()
                .click(),
        ]);

        await papel.waitForLoadState('domcontentloaded');

        // Y DICE LO QUE TIENE QUE DECIR: el numero de la tarjeta, su SALDO y
        // la fecha a la que ese saldo es verdad.
        await expect(papel.locator('[data-field="card_no"]')).toContainText('GC-');
        await expect(papel.locator('[data-field="balance"]')).toContainText('100.0000');
        await expect(papel.locator('[data-field="as_of"]')).toContainText(/\d{4}-\d{2}-\d{2}/);

        // Y LO QUE SE ESCANEA: el codigo de barras, que lleva el numero de la
        // tarjeta.
        await expect(papel.locator('svg.barcode')).toHaveCount(1);
        await expect(papel.locator('svg.barcode')).toHaveAttribute('data-barcode', /^GC-[A-Z0-9]{10}$/);

        // Y NO PARECE UN COMPROBANTE FISCAL: ni numero de control, ni QR.
        await expect(papel.locator('[data-field="control_number"]')).toHaveCount(0);
        await expect(papel.locator('[data-qr-content]')).toHaveCount(0);
    });
});
