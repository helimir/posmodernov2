import { useCallback, useSyncExternalStore } from 'react';
import areasPorPantalla from './i18n-areas.json';

/**
 * El CATALOGO de la interfaz, del lado del navegador.
 *
 * REGLA que fija este fichero: *el copy no vive en el codigo*. El texto sale
 * del CATALOGO (la tabla `language_translations`), que el servidor resuelve y
 * que el navegador pide POR AREAS. Aqui no hay literales de interfaz, solo la
 * CLAVE: una clave es un identificador, no un texto.
 *
 * Y EL ESPACIO DE CLAVES ES EL MISMO QUE EN PHP: `pos.cart.title` es la misma
 * clave en el servidor y en el navegador. Un texto y su clave no pueden
 * separarse, o la traduccion deja de traducir la pantalla.
 *
 * Y EL CATALOGO VIJA POR AREAS (F3-25), Y EL `common` TAMBIEN (F3-32): la
 * prop compartida NO lleva copy, ni el `common` ni ninguna otra area. Cada
 * area viaja en su propio recurso, con cache: el navegador pide el area una
 * vez y la reutiliza. El area de una clave es su PREFIJO (`pos.`, `sales.`,
 * `fiscal.`...), que ya existe.
 *
 * Y LA CADENA DE RESPALDO la resuelve el servidor (idioma activo, luego idioma
 * de respaldo, luego la clave). Aqui solo queda el ultimo eslabon: una clave
 * que no llega se muestra tal cual, VISIBLE y nunca vacia.
 */

/** The values of an INTERPOLATION: `{nombre}` and its replacement. */
export type TranslateValues = Record<string, string | number>;

/** The TRANSLATOR: a key of the catalogue, and its text. */
export type Translate = (key: string, values?: TranslateValues) => string;

/**
 * Los PAQUETES ya descargados, por area.
 *
 * Y EL NAVEGADOR LOS GUARDA: cada area es un recurso con cache (`ETag` y
 * `Cache-Control`), y por eso la segunda visita a una pantalla no vuelve a
 * pagar el copy. Aqui solo se guarda lo que YA ha llegado, para no pedirlo
 * dos veces.
 */
const paquetes = new Map<string, Record<string, string>>();

/**
 * Las PETICIONES en marcha: un area que se esta descargando no se pide otra
 * vez (dos pantallas pueden necesitarlo a la vez).
 */
const enMarcha = new Map<string, Promise<void>>();

/**
 * Los SUSCRIPTORES del almacen: los ganchos que estan pintando un texto.
 */
const suscriptores = new Set<() => void>();

/**
 * La FOTOGRAFIA del almacen: los paquetes cargados, juntos.
 *
 * Y SOLO CAMBIA cuando llega un paquete: el traductor es estable, y un
 * traductor que se rehace en cada render es un traductor que nadie puede
 * memorizar.
 */
let cargados: Record<string, string> = {};

/**
 * El IDIOMA ACTIVO: el idioma en el que se piden los paquetes.
 *
 * Y ESTA EN EL NOMBRE DE LA URL: el paquete se cachea en el navegador, y la
 * cache tiene que distinguir el idioma (si no, un cambio de idioma serviria
 * el texto viejo).
 */
let idioma = 'en';

/**
 * Avisa a los suscriptores de que el almacen ha cambiado.
 */
function notificar(): void {
    cargados = Object.assign({}, ...paquetes.values());

    suscriptores.forEach((suscriptor) => suscriptor());
}

/**
 * Se APUNTA a los cambios del almacen, y devuelve como desapuntarse.
 */
function suscribir(suscriptor: () => void): () => void {
    suscriptores.add(suscriptor);

    return () => {
        suscriptores.delete(suscriptor);
    };
}

/**
 * La FOTOGRAFIA del almacen: la misma referencia hasta que llega un paquete.
 */
function estado(): Record<string, string> {
    return cargados;
}

/**
 * Prepara el IDIOMA con el que se piden los paquetes.
 *
 * Y SE LLAMA UNA VEZ, al arrancar: el idioma es el ajuste de la persona, y
 * cambiarlo recarga la pagina (el copy entero cambia de idioma, y el copy
 * cacheado en el navegador es del idioma anterior).
 */
export function prepararIdioma(locale: string): void {
    idioma = locale;
}

/**
 * Las AREAS que usa una pantalla.
 *
 * Y LA DECLARACION esta en `i18n-areas.json`, que leen el navegador y el
 * escaner de areas: no hay dos verdades. El area de una clave es su prefijo,
 * y una pantalla que use un area que no declara enseñaria la clave en crudo.
 *
 * Y EL `common` SE DECLARA COMO CUALQUIERA (F3-32): ya no viaja en la prop
 * compartida, asi que se pide por su recurso, y cada pantalla lo declara.
 */
export function areasDe(pantalla: string): string[] {
    const declaradas = (areasPorPantalla as Record<string, string[]>)[pantalla] ?? [];

    return [...declaradas];
}

/**
 * Descarga los PAQUETES de las areas de una pantalla.
 *
 * Y SE ESPERA A QUE LLEGUEN: el `resolve` de Inertia espera a esta llamada
 * ANTES de pintar la pantalla, y por eso el copy no puede aparecer como clave
 * ni un instante (una pantalla con las etiquetas en crudo es peor que una
 * pantalla un poco mas lenta).
 *
 * Y NO FALLA: si el area no llega (sin red, o un 404), la clave se ve en
 * crudo, VISIBLE y nunca vacia, la consola avisa, y el area se pide otra vez
 * en la siguiente pantalla. Un fallo de la red no puede dejar la aplicacion
 * sin pintar.
 */
export async function cargarAreas(areas: string[]): Promise<void> {
    await Promise.all(areas.map((area) => cargarArea(area)));
}

/**
 * Descarga el PAQUETE de un area, si no lo tiene ya.
 */
async function cargarArea(area: string): Promise<void> {
    if (paquetes.has(area)) {
        return;
    }

    const peticion = enMarcha.get(area);

    if (peticion !== undefined) {
        return peticion;
    }

    const descarga = descargarArea(area).finally(() => {
        enMarcha.delete(area);
    });

    enMarcha.set(area, descarga);

    return descarga;
}

/**
 * PIDE un area al servidor y la guarda en el almacen.
 *
 * Y EL FALLO SE AVISA: un area que no llega deja sus claves EN CRUDO, y una
 * pantalla con las etiquetas en crudo es un fallo que se ve. El aviso va a la
 * CONSOLA (que es donde lo mira quien diagnostica) y el traductor cae en la
 * clave, que es visible y nunca vacia.
 */
async function descargarArea(area: string): Promise<void> {
    try {
        const respuesta = await fetch(`/i18n/${idioma}/${area}`, {
            headers: { Accept: 'application/json' },
        });

        if (!respuesta.ok) {
            console.warn(`[i18n] El area "${area}" del idioma "${idioma}" no se pudo pedir (HTTP ${respuesta.status}): sus claves saldran en crudo.`);

            return;
        }

        const paquete = (await respuesta.json()) as Record<string, string>;

        paquetes.set(area, paquete);

        notificar();
    } catch (error) {
        // SIN RED: la clave se ve en crudo y el area se pide otra vez.
        console.warn(`[i18n] El area "${area}" del idioma "${idioma}" no se pudo pedir: sus claves saldran en crudo.`, error);
    }
}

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
 * Y EL TRADUCTOR ES ESTABLE: el mismo mapa de traducciones da el mismo
 * traductor, y los `useCallback` de la pantalla no se rehacen en cada
 * render.
 *
 * Y EL MAPA son los PAQUETES de las areas que la pantalla ha descargado: el
 * `common` y las demas areas de la pantalla viajan en sus propios recursos
 * (con cache), y la prop compartida NO lleva copy (F3-32).
 *
 * Y LO QUE NO SE VE NUNCA: una pantalla que pide su area ANTES de pintarse
 * (el `resolve` de Inertia espera a las areas) no muestra ni una clave en
 * crudo. Si el area no llega, el traductor cae en la clave: VISIBLE y nunca
 * vacia, y la consola avisa de que el area no se pudo pedir.
 */
export function useTranslator(): Translate {
    const cargados = useSyncExternalStore(suscribir, estado, estado);

    return useCallback((key, values) => translate(cargados, key, values), [cargados]);
}
