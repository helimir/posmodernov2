import { defineConfig, devices } from '@playwright/test';

import { BASE_URL, HOST, PORT, e2eEnvironment } from './e2e/support/env';

/**
 * EL E2E DEL CAJERO: el flujo del mostrador, en un navegador de verdad.
 *
 * REGLA que fija esta configuracion: *el E2E habla con un servidor de
 * verdad, y ese servidor habla con una base de datos propia*.
 *
 *  - El `webServer` levanta `php artisan serve` y espera a que responda: un
 *    E2E que no levanta el servidor probaria un mock, y un mock no es un E2E.
 *  - El entorno del servidor FUERZA el nombre de la base (`pos_moderno_v2_e2e`)
 *    y el interruptor de emision (`FISCAL_EMISSION_ENABLED=true`), para que
 *    el comprobante salga emitido con su numero y su numero de control. El
 *    `.env` de la maquina apunta a `pos_moderno_v2`: sin esa fuerza, el E2E
 *    correria contra la base de desarrollo.
 *  - UN SOLO NAVEGADOR (Chromium): los demas son recursos, y un E2E que
 *    prueba un motor es un E2E que multiplica el tiempo sin probar el
 *    negocio.
 *  - SIN REINTENTOS: un E2E intermitente se arregla en su causa, no se
 *    reintenta a lo bruto. Un reintento esconde el defecto y lo convierte en
 *    un verde que no es verde.
 *  - UN SOLO TRABAJADOR: los tests comparten la base de datos, y el estado de
 *    la caja del dia es el de la base, no el de cada test.
 *  - LOS PLAZOS SON DE ESPERA, NO DE DESCANSO: la aplicacion arranca el
 *    framework entero en cada peticion, y sin cache de opcode eso son hasta
 *    veinte segundos (el primer `/login` despues de sembrar la base). Las
 *    esperas miran una CONDICION, con un margen que aguanta ese arranque
 *    lento: un plazo corto no es "rapido", es intermitente.
 */
export default defineConfig({
    testDir: './e2e',
    globalSetup: './e2e/support/global-setup.ts',
    fullyParallel: false,
    workers: 1,
    retries: 0,
    timeout: 300_000,
    expect: {
        timeout: 45_000,
    },
    reporter: [['list'], ['html', { open: 'never', outputFolder: 'playwright-report' }]],
    use: {
        baseURL: BASE_URL,
        actionTimeout: 45_000,
        navigationTimeout: 90_000,
        trace: 'retain-on-failure',
        screenshot: 'only-on-failure',
        video: 'off',
    },
    projects: [
        {
            name: 'chromium',
            use: { ...devices['Desktop Chrome'] },
        },
    ],
    webServer: {
        command: `php artisan serve --host=${HOST} --port=${PORT} --no-reload`,
        url: `${BASE_URL}/up`,
        reuseExistingServer: false,
        timeout: 180_000,
        stdout: 'pipe',
        stderr: 'pipe',
        env: e2eEnvironment(),
    },
});
