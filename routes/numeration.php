<?php

use App\Http\Controllers\NumerationAdministrationController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| La puerta de la NUMERACION
|--------------------------------------------------------------------------
|
| Las tres listas de la numeracion: las ALICUOTAS (que se confirman), las
| FORMAS DE PAGO (cuyo estado es por tienda) y las MONEDAS (la del pais se
| lee, las de mas se anaden).
|
| REGLA que fija este fichero: *el permiso de una ruta se declara JUNTO a la
| ruta*, y cada acto tiene SU permiso.
|
| Y POR QUE CONFIRMAR UNA TASA TIENE PERMISO APARTE: confirmar una tasa es
| CERTIFICAR UN HECHO CONTABLE (quien lo confirma, cuando y con que fuente), y
| no es instalar ni supervisar. Es el mismo criterio con el que `user.create`
| no es `user.update`, ni `store.create` no es `store.update`, ni
| `taxonomy.create` no es `taxonomy.update`.
|
*/

Route::middleware(['auth'])->group(function () {
    // LA PANTALLA de la numeracion: las TRES listas en una sola, con sus
    // pestanas (alicuotas, formas de pago y monedas).
    //
    // Y UNA SOLA PANTALLA: las tres son la misma cosa con distinto nombre, y
    // tres pantallas serian tres copias y tres entradas de menu para el mismo
    // acto.
    Route::get('numeracion', [NumerationAdministrationController::class, 'index'])
        ->middleware('permission:numeration.read')
        ->name('numeracion.index');

    // LAS ALICUOTAS: las del perfil fiscal de la tienda, con su evidencia
    // (quien las confirmA3, cuando y con que fuente).
    Route::get('api/numeracion/alicuotas', [NumerationAdministrationController::class, 'rates'])
        ->middleware('permission:numeration.read')
        ->name('api.numeracion.alicuotas');

    // LA CONFIRMACION de una tasa: la fuente es obligatoria (sin ella, una cifra
    // que nadie respalda no se defiende).
    Route::post('api/numeracion/alicuotas/{rate}/confirmar', [NumerationAdministrationController::class, 'confirmRate'])
        ->whereNumber('rate')
        ->middleware('permission:numeration.confirm')
        ->name('api.numeracion.alicuotas.confirmar');

    // LAS FORMAS DE PAGO: el maestro es global, su estado es POR TIENDA.
    Route::get('api/numeracion/formas-de-pago', [NumerationAdministrationController::class, 'paymentMethods'])
        ->middleware('permission:numeration.read')
        ->name('api.numeracion.formas-de-pago');

    Route::post('api/numeracion/formas-de-pago/{method}/activar', [NumerationAdministrationController::class, 'enablePaymentMethod'])
        ->whereNumber('method')
        ->middleware('permission:numeration.update')
        ->name('api.numeracion.formas-de-pago.activar');

    Route::post('api/numeracion/formas-de-pago/{method}/desactivar', [NumerationAdministrationController::class, 'disablePaymentMethod'])
        ->whereNumber('method')
        ->middleware('permission:numeration.update')
        ->name('api.numeracion.formas-de-pago.desactivar');

    // LAS MONEDAS: la del pais se lee, y las de mas se anaden.
    Route::get('api/numeracion/monedas', [NumerationAdministrationController::class, 'currencies'])
        ->middleware('permission:numeration.read')
        ->name('api.numeracion.monedas');

    Route::post('api/numeracion/monedas', [NumerationAdministrationController::class, 'storeCurrency'])
        ->middleware('permission:numeration.create')
        ->name('api.numeracion.monedas.store');
});
