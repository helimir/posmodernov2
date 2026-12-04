import { mensajeDeCatalogoAtrasado } from './catalog';
import { catalogueComplete, databaseState, ensureDatabase, isPrepared, seed } from './database';
import { DATABASE } from './env';

/**
 * LA PREPARACION DEL E2E: la base, antes de los tests.
 *
 * REGLA que fija este modulo: *el E2E arranca siempre sobre una base propia,
 * sembrada y CON EL CATALOGO DEL CODIGO*.
 *
 * La base se crea si no existe, y se siembra si no esta PREPARADA (con el
 * cajero de la semilla, sin caja del dia abierta y con el catalogo del codigo).
 * Sembrarla es lo que hace que dos corridas seguidas sean iguales: la primera
 * deja la caja del dia abierta y una venta, y la segunda vuelve a empezar de
 * cero.
 *
 * Y EL CATALOGO SE COMPRUEBA, y NO SE DA POR BUENO: la F3-25 lo dejo escrito
 * ("EL E2E NO SABE SI EL CATALOGO DE SU BASE ES EL DEL CODIGO"), y el rojo
 * heredado vino de ahi. Una base con el catalogo atrasado se siembra otra vez
 * (el arreglo automatico), y si despues de sembrar sigue atrasada, el E2E lo
 * dice con el NOMBRE de las claves que faltan y con COMO se arregla: un
 * E2E es una puerta del go-live, no un obstaculo, y una puerta que no se puede
 * abrir sin saber por que no se abre no es una puerta.
 */
export default async function globalSetup(): Promise<void> {
    ensureDatabase();

    const estado = databaseState();

    if (estado.error !== '') {
        console.log(`[e2e] La base del E2E no se pudo mirar (${estado.error}): se vuelve a sembrar.`);
    } else if (estado.missing.length > 0) {
        console.log(
            `[e2e] El catalogo de la base del E2E esta atrasado: faltan ${estado.missing.length} clave(s) del catalogo del codigo (idioma '${estado.locale}'). Se vuelve a sembrar.`,
        );

        for (const clave of estado.missing.slice(0, 10)) {
            console.log(`[e2e]   - ${clave.key} (area '${clave.area}')`);
        }
    }

    if (isPrepared(estado)) {
        console.log('[e2e] La base del E2E ya esta preparada: no se vuelve a sembrar.');

        return;
    }

    console.log('[e2e] Se siembra la base del E2E (migrate:fresh --seed).');
    seed();

    // Y DESPUES DE SEMBRAR SE COMPRUEBA: sembrar es lo que deja la base con
    // el catalogo del codigo, y comprobarlo es lo que dice si lo ha
    // conseguido.
    const despues = databaseState();

    if (!catalogueComplete(despues)) {
        throw new Error(mensajeDeLaBase(despues));
    }

    console.log('[e2e] La base del E2E esta sembrada y con el catalogo del codigo.');
}

/**
 * El MENSAJE de una base que, sembrada, sigue sin el catalogo del codigo.
 *
 * Y DICE QUE FALTA (con su nombre y su area) Y COMO SE ARREGLA: el que lo lee
 * tiene que poder arreglarlo sin abrir el codigo.
 */
function mensajeDeLaBase(estado: { locale: string; missing: { key: string; area: string }[]; error: string }): string {
    if (estado.error !== '') {
        return [
            `La base del E2E no se pudo comprobar (${estado.error}).`,
            `Arreglo: mira el error de la base y vuelve a sembrar: php artisan migrate:fresh --seed --force (DB_DATABASE=${DATABASE}).`,
        ].join('\n');
    }

    return mensajeDeCatalogoAtrasado(estado.missing, estado.locale);
}
