import { ensureDatabase, isPrepared, seed } from './database';

/**
 * LA PREPARACION DEL E2E: la base, antes de los tests.
 *
 * REGLA que fija este modulo: *el E2E arranca siempre sobre una base propia y
 * sembrada*.
 *
 * La base se crea si no existe, y se siembra si no esta PREPARADA (con el
 * cajero de la semilla y sin caja del dia abierta). Sembrarla es lo que hace
 * que dos corridas seguidas sean iguales: la primera deja la caja del dia
 * abierta y una venta, y la segunda vuelve a empezar de cero.
 */
export default async function globalSetup(): Promise<void> {
    ensureDatabase();

    if (isPrepared()) {
        console.log('[e2e] La base del E2E ya esta preparada: no se vuelve a sembrar.');

        return;
    }

    console.log('[e2e] Se siembra la base del E2E (migrate:fresh --seed).');
    seed();
    console.log('[e2e] La base del E2E esta sembrada.');
}
