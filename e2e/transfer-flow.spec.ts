import { clavesEnCrudo, translation } from './support/catalog';
import { expect, test } from './support/fixtures';
import { loginAsSupervisor } from './support/till';
import { abreElAlta, almacenDestino, declaraElTraslado, eligeElLote, importe, valorDeLaLinea } from './support/transfers';

/**
 * EL BACKOFFICE DE LAS TRANSFERENCIAS: el stock se mueve entre almacenes, y
 * se ve.
 *
 * REGLA que fija este fichero: *el RECORRIDO COMPLETO, en un navegador de
 * verdad*. La lista dice lo que hay que saber, el selector de lote ensena el
 * COSTE de la linea, y la ficha dice DONDE ESTA EL STOCK (que es lo que
 * distingue un traslado en camino de un stock perdido).
 *
 * Y POR QUE EN UN FICHERO PROPIO y no en el del cajero: el del cajero prueba
 * el COBRO, y esto prueba otra cosa: el stock que se MUEVE entre dos
 * almacenes, que no es una venta, no es un gasto y no es una compra.
 *
 * Y LA MONEDA es la de la tienda (sus decimales y sus separadores son
 * DATO): el importe se compara con el que la propia pantalla formatea, y no
 * con un numero escrito aqui.
 */
test.describe.configure({ mode: 'serial' });

test.describe('el backoffice de las transferencias', () => {
    test('la lista dice lo que hay que saber, el selector dice el coste y la ficha dice donde esta el stock', async ({ page }) => {
        const destino = almacenDestino();

        await loginAsSupervisor(page);

        const escenario = await abreElAlta(page, destino);

        // EL SELECTOR DE LOTE: el COSTE del lote de salida (el de la linea,
        // nunca el precio de venta). Un traslado sin su coste no se puede
        // revisar.
        const opcion = page.getByTestId(`transfer-lot-option-${escenario.lot.id}`);

        await expect(opcion).toBeVisible();
        await expect(opcion).toContainText(importe(escenario.lot.unit_cost, escenario.currency));

        // Y EL LOTE se elige: el stock sale de un lote CONCRETO.
        await eligeElLote(page, escenario);

        // Y LA DECLARACION: el traslado nace DECLARADO, y sin mover stock.
        const numero = await declaraElTraslado(page, escenario, '3');

        expect(numero).toMatch(/^TR-\d{6}$/);

        // LA LISTA: el traslado, con su numero y con su IMPORTE (el valor de
        // la mercaderia que cambia de sitio).
        const fila = page.getByTestId(/^transfer-row-/).first();

        await expect(fila).toBeVisible();
        await expect(fila).toContainText(numero);
        await expect(fila).toContainText(valorDeLaLinea('3', escenario.lot.unit_cost, escenario.currency));

        // Y LA PANTALLA NO MUESTRA CLAVES: ni una.
        expect(await clavesEnCrudo(page, 'inventory/transfers')).toEqual([]);

        // LA FICHA: el stock todavia NO ha salido.
        await page.getByTestId(/^transfer-number-/).first().click();

        await expect(page.getByTestId('transfer-stock-where')).toContainText(
            await translation(page, 'transfers.show.stock_draft'),
        );

        // EL DESPACHO: el stock sale del origen y queda EN CAMINO (ni en el
        // origen ni en el destino).
        await page.getByTestId('transfer-dispatch').click();

        await expect(page.getByTestId('transfer-stock-where')).toContainText(
            await translation(page, 'transfers.show.stock_in_transit'),
        );

        // Y SU VALOR: el stock que va de camino, que no esta en ninguna capa
        // y por eso falta del inventario valorado.
        await expect(page.getByTestId('transfer-stock-value')).toContainText(
            valorDeLaLinea('3', escenario.lot.unit_cost, escenario.currency),
        );

        // LA RECEPCION: el stock LLEGA al destino.
        await page.getByTestId('transfer-receive').click();

        await expect(page.getByTestId('transfer-stock-where')).toContainText(
            await translation(page, 'transfers.show.stock_received'),
        );

        expect(await clavesEnCrudo(page, 'inventory/transfer')).toEqual([]);
    });

    test('el borrador se anula con su motivo y no se borra', async ({ page }) => {
        const destino = almacenDestino();

        await loginAsSupervisor(page);

        // EL BORRADOR: se declara.
        const escenario = await abreElAlta(page, destino);

        await eligeElLote(page, escenario);

        const numero = await declaraElTraslado(page, escenario, '2');

        // LA FICHA: el boton de anular esta, y solo desde el borrador.
        await page.getByTestId(/^transfer-number-/).first().click();

        await expect(page.getByTestId('transfer-cancel')).toBeVisible();

        // Y EL MOTIVO es obligatorio: sin motivo, el boton no anula.
        await page.getByTestId('transfer-cancel').click();
        await expect(page.getByTestId('transfer-cancel-confirm')).toBeDisabled();

        // CON MOTIVO: se anula, y el traslado NO SE BORRA (queda escrito, con
        // su estado y su motivo).
        await page.getByTestId('transfer-reason').fill('El almacen destino no tiene espacio');
        await page.getByTestId('transfer-cancel-confirm').click();

        await expect(page.getByTestId('transfer-stock-where')).toContainText(
            await translation(page, 'transfers.show.stock_cancelled'),
        );

        await expect(page.getByTestId('transfer-cancel')).toHaveCount(0);

        // Y EL TRASLADO SIGUE EN LA LISTA, con su numero: anular no es
        // borrar.
        await page.goto('/transferencias');

        await expect(page.getByTestId(/^transfer-row-/).filter({ hasText: numero })).toHaveCount(1);
    });

    test('un traslado en camino NO se puede anular: devolver la mercaderia al origen es otra operacion', async ({ page }) => {
        const destino = almacenDestino();

        await loginAsSupervisor(page);

        // EL TRASLADO: se declara y se despacha (el stock sale del origen).
        const escenario = await abreElAlta(page, destino);

        await eligeElLote(page, escenario);
        await declaraElTraslado(page, escenario, '1');

        await page.getByTestId(/^transfer-number-/).first().click();

        await page.getByTestId('transfer-dispatch').click();

        await expect(page.getByTestId('transfer-stock-where')).toContainText(
            await translation(page, 'transfers.show.stock_in_transit'),
        );

        // Y EL BOTON DE ANULAR NO ESTA: con el stock en camino, anular seria
        // devolver la mercaderia al origen, y eso es OTRA operacion.
        await expect(page.getByTestId('transfer-cancel')).toHaveCount(0);
    });

    test('el valor en camino se informa: el inventario valorado lo declara y la cuenta en transito lo explica', async ({ page }) => {
        const destino = almacenDestino();

        await loginAsSupervisor(page);

        const escenario = await abreElAlta(page, destino);

        await eligeElLote(page, escenario);
        await declaraElTraslado(page, escenario, '3');

        await page.getByTestId(/^transfer-number-/).first().click();
        await page.getByTestId('transfer-dispatch').click();

        // LA FICHA: el stock esta en camino y dice lo que vale ESTE traslado.
        await expect(page.getByTestId('transfer-stock-value')).toContainText(
            valorDeLaLinea('3', escenario.lot.unit_cost, escenario.currency),
        );

        // EL INVENTARIO VALORADO: el valor en camino es una LINEA PROPIA (la
        // del ambito entero: puede haber mas traslados en camino que este).
        await page.goto('/reportes/inventario');

        const linea = page.getByTestId('inventory-transit-value');

        await expect(linea).toBeVisible();
        await expect(page.getByTestId('inventory-total-with-transit')).toBeVisible();

        const cifra = (await linea.innerText()).split(':').pop()?.trim() ?? '';

        // Y LA CUENTA EN TRANSITO DICE LA MISMA CIFRA DEL DOMINIO: las dos
        // pantallas no pueden decir dos valores de lo que viaja. Y explica por
        // que la cuenta esta abierta (la mercaderia viaja).
        await page.goto('/reportes/transito');

        await expect(page.getByTestId('transit-value')).toContainText(cifra);
        await expect(page.getByTestId('transit-reason-stock_on_the_road')).toBeVisible();

        // Y LA PANTALLA NO MUESTRA CLAVES: ni una.
        expect(await clavesEnCrudo(page, 'reports/in-transit')).toEqual([]);
    });

    test('la devolucion al origen: el stock vuelve a su lote, la ficha lo dice y ya no hay valor en camino', async ({ page }) => {
        const destino = almacenDestino();

        await loginAsSupervisor(page);

        const escenario = await abreElAlta(page, destino);

        await eligeElLote(page, escenario);
        await declaraElTraslado(page, escenario, '2');

        await page.getByTestId(/^transfer-number-/).first().click();

        // EL DESPACHO: el stock sale del origen y queda EN CAMINO.
        await page.getByTestId('transfer-dispatch').click();

        await expect(page.getByTestId('transfer-stock-where')).toContainText(
            await translation(page, 'transfers.show.stock_in_transit'),
        );
        await expect(page.getByTestId('transfer-stock-value')).toBeVisible();

        // LA DEVOLUCION: desde la ficha, y con su motivo (sin motivo no se
        // devuelve, y el boton lo sabe).
        await page.getByTestId('transfer-return').click();
        await expect(page.getByTestId('transfer-return-confirm')).toBeDisabled();

        await page.getByTestId('transfer-return-reason').fill('El camion no pudo cruzar');
        await page.getByTestId('transfer-return-confirm').click();

        // Y LA FICHA DICE DONDE ESTA EL STOCK: volvio al origen.
        await expect(page.getByTestId('transfer-stock-where')).toContainText(
            await translation(page, 'transfers.show.stock_returned'),
        );

        // Y YA NO HAY VALOR EN CAMINO: el bloque del valor en camino se va.
        await expect(page.getByTestId('transfer-stock-value')).toHaveCount(0);

        // Y EL MOTIVO QUEDA ESCRITO en la ficha.
        await expect(page.getByText('El camion no pudo cruzar')).toBeVisible();

        // Y LA PANTALLA NO MUESTRA CLAVES: ni una.
        expect(await clavesEnCrudo(page, 'inventory/transfer')).toEqual([]);
    });
});
