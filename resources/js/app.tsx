import '../css/app.css';

import { createInertiaApp } from '@inertiajs/react';
import { type Page } from '@inertiajs/core';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { createRoot } from 'react-dom/client';
import { route as routeFn } from 'ziggy-js';
import { initializeTheme } from './hooks/use-appearance';
import { areasDe, cargarAreas, prepararIdioma } from './lib/i18n';
import { type SharedData } from './types';

declare global {
    const route: typeof routeFn;
}

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';

/**
 * The INITIAL page: what the server rendered, read before the app starts.
 *
 * Y POR QUE SE LEE AQUI: el idioma de los paquetes del catalogo sale de la
 * pagina inicial, y el primer `resolve` (el de la primera pantalla) ocurre
 * ANTES de que la aplicacion se monte: sin el idioma, el paquete se pediria
 * en el idioma equivocado.
 *
 * Y SI NO HAY PAGINA (el servidor de SSR): se devuelve `undefined` y cada
 * uno resuelve lo suyo.
 */
function paginaInicial(): Page<SharedData> | undefined {
    if (typeof document === 'undefined') {
        return undefined;
    }

    const datos = document.getElementById('app')?.getAttribute('data-page');

    if (!datos) {
        return undefined;
    }

    try {
        return JSON.parse(datos) as Page<SharedData>;
    } catch {
        return undefined;
    }
}

const inicial = paginaInicial();

// El IDIOMA de los paquetes: el de la pagina inicial.
if (inicial?.props.i18n?.locale) {
    prepararIdioma(inicial.props.i18n.locale);
}

createInertiaApp({
    page: inicial,
    title: (title) => `${title} - ${appName}`,
    resolve: async (name) => {
        // Las AREAS de la pantalla se piden ANTES de que la pantalla se
        // pinte: una pantalla que se pinta sin su area enseña claves en vez
        // de texto, y una clave en crudo es un fallo que se ve.
        await cargarAreas(areasDe(name));

        return resolvePageComponent(`./pages/${name}.tsx`, import.meta.glob('./pages/**/*.tsx'));
    },
    setup({ el, App, props }) {
        const root = createRoot(el);

        root.render(<App {...props} />);
    },
    progress: {
        color: '#4B5563',
    },
});

// This will set light / dark mode on load...
initializeTheme();
