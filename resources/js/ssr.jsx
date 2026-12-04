/* prettier-ignore */
import {
    createInertiaApp
} from '@inertiajs/react';
import createServer from '@inertiajs/react/server';
import ReactDOMServer from 'react-dom/server';

/**
 * El servidor de SSR.
 *
 * Y SU DEUDA, CON NOMBRE: el catalogo viaja por areas (F3-25), y aqui NO se
 * piden los paquetes de las areas. El HTML que sale de este servidor tendria
 * el `common` (que viaja en los datos compartidos) y las demas areas en
 * crudo, hasta que el navegador monte la aplicacion y las pida.
 *
 * NO SE ARREGLA AQUI porque este servidor NO ESTA EN SERVICIO: no hay
 * `bootstrap/ssr.js` en el repositorio, y el `npm run build` del CI no
 * construye la entrada de SSR. Cuando se enchufe, el `resolve` tiene que
 * pedir los paquetes (con una URL ABSOLUTA: en Node no hay `document`, y una
 * URL relativa no se puede pedir).
 */
createServer((page) =>
    createInertiaApp({
        page,
        render: ReactDOMServer.renderToString,
        resolve: (name) => {
            const pages = import.meta.glob('./pages/**/*.tsx', {
                eager: true,
            });
            return pages[`./pages/${name}.tsx`];
        },
        // prettier-ignore
        setup: ({ App, props }) => <App {...props} />,
    }),
);
