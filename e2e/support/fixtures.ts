import { test as base, expect } from '@playwright/test';

/**
 * LOS TESTES DEL E2E, con la red exterior cortada.
 *
 * REGLA que fija este fichero: *el E2E no depende de la red*.
 *
 * La pantalla carga la tipografia de un CDN, y un CDN que no responde es un
 * tiempo de espera que no dice nada del sistema. Aqui toda peticion que no
 * sea del servidor del E2E se ABORTA: el E2E prueba la aplicacion, no la
 * conexion a internet de la maquina que lo corre.
 */
export const test = base.extend({
    page: async ({ page }, provide) => {
        await page.route('**/*', (route) => {
            const url = new URL(route.request().url());

            if (url.hostname === '127.0.0.1' || url.hostname === 'localhost') {
                route.continue();

                return;
            }

            route.abort();
        });

        await provide(page);
    },
});

export { expect };
