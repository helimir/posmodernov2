import { type SharedData } from '@/types';
import { usePage } from '@inertiajs/react';
import { useCallback } from 'react';

/**
 * El CATALOGO de la interfaz, del lado del navegador.
 *
 * REGLA que fija este fichero: *el copy no vive en el codigo*. El texto sale
 * del CATALOGO (la tabla `language_translations`), que el servidor resuelve y
 * manda en la prop compartida `i18n`. Aqui no hay literales de interfaz, solo
 * la CLAVE: una clave es un identificador, no un texto.
 *
 * Y EL ESPACIO DE CLAVES ES EL MISMO QUE EN PHP: `pos.cart.title` es la misma
 * clave en el servidor y en el navegador. Un texto y su clave no pueden
 * separarse, o la traduccion deja de traducir la pantalla.
 *
 * LA CADENA DE RESPALDO la resuelve el servidor (idioma activo, luego idioma
 * de respaldo, luego la clave). Aqui solo queda el ultimo eslabon: una clave
 * que no llega se muestra tal cual, VISIBLE y nunca vacia.
 */

/** The values of an INTERPOLATION: `{nombre}` and its replacement. */
export type TranslateValues = Record<string, string | number>;

/** The TRANSLATOR: a key of the catalogue, and its text. */
export type Translate = (key: string, values?: TranslateValues) => string;

/**
 * El catalogo VACIO: el que se usa cuando la prop compartida no ha llegado.
 * Es una constante para que el traductor sea estable.
 */
const SIN_CATALOGO: Record<string, string> = {};

/**
 * Resolves a key of the catalogue, with the INTERPOLATION.
 *
 * Un marcador que no tiene valor se queda como esta: una traduccion
 * incompleta se ve, no desaparece.
 */
export function translate(translations: Record<string, string>, key: string, values?: TranslateValues): string {
    const template = translations[key] ?? key;

    if (values === undefined) {
        return template;
    }

    return template.replace(/\{([A-Za-z0-9_]+)\}/g, (match, name: string) => {
        const value = values[name];

        return value === undefined ? match : String(value);
    });
}

/**
 * The TRANSLATOR of the screen: the catalogue of the ACTIVE language.
 *
 * El CATALOGO llega por los datos COMPARTIDOS de Inertia (`usePage().props`),
 * y no por los props de la pagina: el copy es el mismo en todas las
 * pantallas, y meterlo en los props de cada pagina seria una segunda verdad
 * (y un prop por pagina).
 *
 * Y EL TRADUCTOR ES ESTABLE: el mismo mapa de traducciones da el mismo
 * traductor, y los `useCallback` de la pantalla no se rehacen en cada
 * render.
 */
export function useTranslator(): Translate {
    const { i18n } = usePage<SharedData>().props;

    const translations = i18n?.translations ?? SIN_CATALOGO;

    return useCallback((key, values) => translate(translations, key, values), [translations]);
}
