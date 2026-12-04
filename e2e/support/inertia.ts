import { type Page } from '@playwright/test';

/**
 * Los PROPS de Inertia de la pagina actual.
 *
 * REGLA que fija este fichero: *los props son lo que la aplicacion entrego al
 * navegador*. Leerlos es leer la verdad de la pagina, sin depender del texto
 * que se ve.
 *
 * Y ESTE MODULO NO ES DEL E2E: es la lectura de la pagina, y la usan el
 * mostrador (los medios de pago) y el catalogo (el idioma activo). Vive solo
 * para que los dos no dependan el uno del otro.
 */
export async function inertiaProps(page: Page): Promise<Record<string, unknown>> {
    const crudo = await page.locator('#app').getAttribute('data-page');

    if (crudo === null || crudo === '') {
        throw new Error('La pagina no trae los props de Inertia.');
    }

    const pagina = JSON.parse(crudo) as { props?: Record<string, unknown> };

    return pagina.props ?? {};
}
