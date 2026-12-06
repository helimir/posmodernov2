import react from '@vitejs/plugin-react';
import laravel from 'laravel-vite-plugin';
import {
    defineConfig
} from 'vite';
import tailwindcss from "@tailwindcss/vite";

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.tsx'],
            // Y NO HAY ENTRADA DE SSR, y no es un olvido (F3-32).
            //
            // Hubo una (`resources/js/ssr.jsx`), y era MUERTA: no habia
            // `bootstrap/ssr.js`, el `npm run build` no la construia, y el
            // servidor de la aplicacion no la servia. Ademas, con el catalogo
            // POR AREAS (F3-25) renderizaria SIN el copy de las areas: un
            // punto de entrada que pinta sin el texto es una trampa.
            //
            // Y SI ALGUNA VEZ HACE FALTA: un punto de entrada de SSR tiene que
            // pedir los paquetes de las areas ANTES de renderizar (con una
            // URL ABSOLUTA: en Node no hay `document`, y una URL relativa no se
            // puede pedir), y la entrada tiene que existir en `bootstrap/`.
            // Sin las dos cosas, no hay SSR.
            refresh: true,
        }),
        react(),
        tailwindcss(),
    ],
    esbuild: {
        jsx: 'automatic',
    },
});
