import { readFileSync } from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

import { type Page } from '@playwright/test';

import { DATABASE } from './env';
import { inertiaProps } from './inertia';

/**
 * EL CATALOGO del E2E: por donde se lee y que se dice cuando falta.
 *
 * REGLA que fija este fichero: *el E2E lee el catalogo POR EL AREA, por el
 * mismo recurso que pide el navegador*.
 *
 * EL PROBLEMA que esta unidad cierra: la prop compartida de Inertia lleva
 * SOLO el `common.*` (F3-25), y el resto del catalogo viaja por areas, en
 * recursos aparte que el navegador pide una vez y reutiliza. Un E2E que busca
 * el copy en la prop compartida ya no lo encuentra, y el fallo se lee como un
 * fallo del CATALOGO ("el catalogo no tiene la clave 'pos.register.notice'")
 * cuando lo que falta es la VIA por la que se lee.
 *
 * Y POR QUE EL RECURSO Y NO LA BASE: el recurso es lo que ve el NAVEGADOR. Si
 * el E2E leyera el texto por otro lado (por la base, por un fichero), la
 * comparacion con la pantalla probaria el E2E contra si mismo. Leyendo por el
 * mismo camino que el navegador, la comparacion prueba que la aplicacion
 * ENTREGA el copy a quien la usa.
 *
 * Y CUANDO FALTA, EL MENSAJE DICE QUE FALTA Y COMO SE ARREGLA: el E2E es una
 * puerta del go-live, no un obstaculo. Un fallo que no se puede arreglar no es
 * una puerta: es una obscuridad.
 */

/**
 * Una clave del catalogo del CODIGO que la base NO tiene, con su area.
 */
export interface MissingCatalogKey {
    key: string;
    area: string;
}

/**
 * El AREA de una clave: su prefijo.
 *
 * REGLA que fija esta funcion: *el area de una clave es su prefijo*. No es un
 * esquema nuevo: es el que ya usan el motor y el navegador, y el E2E tiene que
 * pedir el area con el MISMO nombre que pide el navegador.
 */
export function areaOf(key: string): string {
    const posicion = key.indexOf('.');

    return posicion === -1 ? key : key.slice(0, posicion);
}

/**
 * Los PAQUETES ya descargados, por idioma y area.
 *
 * Y EL NAVEGADOR LOS GUARDA, igual que el navegador: cada area es un recurso
 * con cache (`ETag` y `Cache-Control`), y la segunda visita a una pantalla no
 * vuelve a pagar el copy. Aqui solo se guarda lo que YA ha llegado.
 */
const paquetes = new Map<string, Record<string, string>>();

/**
 * El PAQUETE de un area, tal y como lo sirve la aplicacion.
 *
 * Y EL 404 SE DICE COMO ES: un area que no existe no es un paquete vacio, y un
 * paquete vacio es un copy que no se ve.
 */
export async function areaBundle(page: Page, locale: string, area: string): Promise<Record<string, string>> {
    const llave = `${locale}/${area}`;
    const guardado = paquetes.get(llave);

    if (guardado !== undefined) {
        return guardado;
    }

    const respuesta = await page.request.get(`/i18n/${locale}/${area}`);

    if (respuesta.status() === 404) {
        throw new Error(
            [
                `El area '${area}' del catalogo no existe en la base del E2E (404 en /i18n/${locale}/${area}).`,
                `Arreglo: vuelve a sembrar la base del E2E: php artisan migrate:fresh --seed --force (DB_DATABASE=${DATABASE}).`,
            ].join('\n'),
        );
    }

    if (!respuesta.ok()) {
        throw new Error(`El area '${area}' del catalogo no se pudo pedir (HTTP ${respuesta.status()}).`);
    }

    const paquete = (await respuesta.json()) as Record<string, string>;

    paquetes.set(llave, paquete);

    return paquete;
}

/**
 * El IDIOMA ACTIVO de la pagina: el que la aplicacion entrego.
 *
 * Y ES EL DE LA PERSONA, no el de la instalacion: el idioma es el ajuste del
 * usuario, y el E2E compara el copy con el del idioma que ve la pantalla.
 */
export async function activeLocale(page: Page): Promise<string> {
    const props = await inertiaProps(page);
    const i18n = props.i18n as { locale?: string } | undefined;

    return i18n?.locale ?? 'en';
}

/**
 * La TRADUCCION de una clave del catalogo, tal y como la aplicacion la
 * resuelve.
 *
 * REGLA que fija esta funcion: *el copy se lee por su AREA, y el area es el
 * prefijo de la clave*. Y SI LA CLAVE NO ESTA, EL MENSAJE LO DICE: con el
 * nombre de la clave, su area, y como se arregla.
 */
export async function translation(page: Page, key: string): Promise<string> {
    const locale = await activeLocale(page);
    const area = areaOf(key);
    const paquete = await areaBundle(page, locale, area);
    const texto = paquete[key];

    if (texto === undefined) {
        throw new Error(
            [
                `El catalogo que sirve la aplicacion no tiene la clave '${key}' (area '${area}', idioma '${locale}').`,
                'O la base del E2E esta atrasada respecto del codigo, o el codigo pide una clave que el catalogo no declara.',
                `Arreglo: vuelve a sembrar la base del E2E: php artisan migrate:fresh --seed --force (DB_DATABASE=${DATABASE}).`,
            ].join('\n'),
        );
    }

    return texto;
}

/**
 * El MAPA de las areas por pantalla: la MISMA declaracion que lee el
 * navegador (`resources/js/lib/i18n-areas.json`).
 *
 * Y POR QUE SE LEE EL FICHERO y no se adivina: la declaracion de las areas de
 * cada pantalla es una sola verdad, y esa verdad esta en el fichero. El E2E
 * que la leyera de otro sitio seria otra verdad.
 */
export function mapaDeAreas(): Record<string, string[]> {
    const raiz = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..', '..');

    const contenido = readFileSync(path.join(raiz, 'resources/js/lib/i18n-areas.json'), 'utf8');

    return JSON.parse(contenido) as Record<string, string[]>;
}

/**
 * Las CLAVES del catalogo que se ven EN CRUDO en la pantalla.
 *
 * REGLA que fija esta funcion: *la pantalla no enseña ninguna clave*. Una
 * clave en crudo (`pos.register.notice`) es un fallo que se ve: la persona
 * esta leyendo el identificador del copy, no el copy. Y el E2E tiene que
 * poder decirlo de TODA la pantalla, no solo de la etiqueta que el test mira.
 *
 * Y SE COMPARA con el CATALOGO que la propia aplicacion entrego (el area por
 * area, por el mismo recurso que pide el navegador), y no con una lista
 * escrita aqui: la comparacion tiene que probar a la aplicacion, no al E2E.
 */
export async function clavesEnCrudo(page: Page, pantalla: string): Promise<string[]> {
    const locale = await activeLocale(page);

    const areas = mapaDeAreas()[pantalla] ?? [];

    const texto = await page.locator('body').innerText();

    const encontradas: string[] = [];

    for (const area of areas) {
        const paquete = await areaBundle(page, locale, area);

        for (const clave of Object.keys(paquete)) {
            if (texto.includes(clave)) {
                encontradas.push(clave);
            }
        }
    }

    return encontradas;
}

/**
 * El MENSAJE de un catalogo ATRASADO: las claves que faltan, con su area, y
 * como se arregla.
 *
 * Y NINGUN NOMBRE SE TACA: el mensaje dice la clave que falta porque un
 * "el catalogo esta atrasado" sin nombres no dice nada.
 */
export function mensajeDeCatalogoAtrasado(missing: MissingCatalogKey[], locale: string): string {
    const cuerpo = missing.slice(0, 10).map((clave) => `  - ${clave.key} (area '${clave.area}')`);

    if (missing.length > 10) {
        cuerpo.push(`  ... y ${missing.length - 10} clave(s) mas.`);
    }

    return [
        `El catalogo de la base del E2E (${DATABASE}) esta ATRASADO: le faltan ${missing.length} clave(s) del catalogo del codigo (idioma '${locale}').`,
        ...cuerpo,
        `Arreglo: vuelve a sembrar la base del E2E: php artisan migrate:fresh --seed --force (DB_DATABASE=${DATABASE}).`,
    ].join('\n');
}
