import { clavesEnCrudo, translation } from './support/catalog';
import { eliminarMoneda, restaurarMedioDePago, restaurarTasa } from './support/database';
import { expect, test } from './support/fixtures';
import { inertiaProps } from './support/inertia';
import { loginAsSupervisor } from './support/till';

/**
 * LA PANTALLA DE LA NUMERACION (F3-65-f).
 *
 * REGLA que fija este fichero: *la numeracion se administra en UNA pantalla
 * con TRES pestanas, y en la pantalla no se borra nada*.
 *
 * Y LAS TRES COSAS QUE SE COMPRUEBAN EN PANTALLA: las ALICUOTAS se confirman
 * con la FUENTE que las respalda (sin fuente, una cifra que nadie respalda no
 * se puede defender); las FORMAS DE PAGO se encienden y se apagan EN ESTA
 * TIENDA (el estado es por tienda, y apagar NO borra: la fila se queda); y las
 * MONEDAS se anaden con su codigo y NO SE APAGAN (una moneda no tiene estado).
 *
 * Y EL COPY se compara con el CATALOGO que la propia aplicacion entrego, y la
 * pantalla no muestra ni una clave en crudo.
 *
 * Y LO QUE EL E2E TOCA SE DEVUELVE AL FINAL: la tasa confirmada vuelve a
 * estar pendiente, el medio de pago vuelve a su estado y la moneda se borra.
 * La base del E2E es la de todos los ficheros de prueba, y un E2E que deja
 * estado rompe el E2E que viene despues.
 */
test('la numeracion se administra en una sola pantalla y nada se borra', async ({ page }) => {
    const codigo = codigoDeMoneda();

    let tasa = 0;
    let medio = 0;
    let tienda = 0;

    await loginAsSupervisor(page);

    try {
        await page.goto('/numeracion');

        // LAS TRES PESTANAS: una pantalla, tres listas.
        await expect(page.getByTestId('numeracion-tab-rates')).toBeVisible();
        await expect(page.getByTestId('numeracion-tab-payment_methods')).toBeVisible();
        await expect(page.getByTestId('numeracion-tab-currencies')).toBeVisible();

        // Y LA PANTALLA NO MUESTRA CLAVES EN CRUDO: ni una.
        expect(await clavesEnCrudo(page, 'numeracion/index')).toEqual([]);

        // --- LAS ALICUOTAS: CONFIRMAR ES CERTIFICAR UN HECHO CONTABLE ---
        const insignia = page
            .getByTestId(/^numeracion-rate-state-\d+$/)
            .filter({ hasText: await translation(page, 'numeration.index.pending_evidence') })
            .first();

        await expect(insignia).toBeVisible();

        tasa = Number((await insignia.getAttribute('data-testid'))?.replace('numeracion-rate-state-', ''));

        // LA FUENTE: la pantalla la pide, porque sin ella el dominio rechaza.
        await page.getByTestId(`numeracion-rate-confirm-${tasa}`).click();
        await expect(page.locator('#tax-rate-source')).toBeVisible();
        await page.locator('#tax-rate-source').fill('Decreto del E2E');
        await page.getByTestId('numeracion-rate-confirm-submit').click();

        const aviso = page.getByTestId('numeracion-notice');

        await expect(aviso).toBeVisible();
        await expect(aviso).toContainText(await translation(page, 'numeration.index.confirmed'));

        // Y LA TASA QUEDA CONFIRMADA: el estado se ve.
        await expect(page.getByTestId(`numeracion-rate-state-${tasa}`)).toContainText(await translation(page, 'numeration.index.confirmed_evidence'));

        // --- LAS FORMAS DE PAGO: EL ESTADO ES POR TIENDA ---
        await page.getByTestId('numeracion-tab-payment_methods').click();

        const props = await inertiaProps(page);
        const metodos = props.payment_methods as { id: number; code: string; type: string; status: string }[];

        tienda = (props.active_store as { id: number }).id;

        // Y EL MEDIO que se apaga NO es el de efectivo: el efectivo es el que
        // lee la caja, y el E2E del cajero lo necesita encendido.
        const elegido = metodos.find((item) => item.type !== 'cash' && item.status === 'active');

        expect(elegido).toBeDefined();

        medio = elegido!.id;

        await page.getByTestId(`numeracion-method-toggle-${elegido!.code}`).click();
        await expect(page.getByTestId(`numeracion-method-state-${elegido!.code}`)).toContainText(await translation(page, 'common.inactive'));

        // Y APAGAR NO BORRA: la fila se queda en la pantalla (ADR-0004).
        await expect(page.getByTestId(`numeracion-method-${elegido!.code}`)).toBeVisible();

        // Y SE VUELVE A ENCENDER: apagar es un acto, y el acto se deshace.
        await page.getByTestId(`numeracion-method-toggle-${elegido!.code}`).click();
        await expect(page.getByTestId(`numeracion-method-state-${elegido!.code}`)).toContainText(await translation(page, 'common.active'));

        // --- LAS MONEDAS: SE ANADEN Y NO SE APAGAN ---
        await page.getByTestId('numeracion-tab-currencies').click();

        await page.locator('#currency-code').fill(codigo);
        await page.locator('#currency-name').fill('Moneda del E2E');
        await page.locator('#currency-decimals').fill('2');
        await page.locator('#currency-symbol').fill('E2E');
        await page.getByTestId('numeracion-currency-create').click();

        await expect(page.getByTestId('numeracion-notice')).toContainText(await translation(page, 'numeration.index.created'));
        await expect(page.getByTestId(`numeracion-currency-${codigo}`)).toBeVisible();

        // Y LA MONEDA NO TIENE ESTADO: no hay ninguna forma de apagarla.
        await expect(page.getByTestId(`numeracion-currency-toggle-${codigo}`)).toHaveCount(0);

        // Y LA PANTALLA NO OFRECE NINGUNA FORMA DE BORRAR: ni una.
        await expect(page.getByTestId(/^numeracion-(delete|borrar)-/)).toHaveCount(0);
    } finally {
        if (tasa > 0) {
            restaurarTasa(tasa);
        }

        if (medio > 0) {
            restaurarMedioDePago(medio, tienda, 'active');
        }

        eliminarMoneda(codigo);
    }
});

/**
 * EL CODIGO de la moneda del E2E: tres letras, y unicas.
 *
 * Y `XTS` es el codigo que la norma reserva para las pruebas, y las dos
 * ultimas letras salen del instante: dos corridas no chocan.
 */
function codigoDeMoneda(): string {
    const instante = Date.now();
    const letra = (resto: number): string => String.fromCharCode(65 + (resto % 26));

    return `X${letra(Math.floor(instante / 26))}${letra(instante)}`;
}
