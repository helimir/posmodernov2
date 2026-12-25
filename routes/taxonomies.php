<?php

use App\Domain\Catalog\TaxonomyCatalog;
use App\Http\Controllers\TaxonomyAdministrationController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| La puerta del CATALOGO MAESTRO
|--------------------------------------------------------------------------
|
| Las categorias, las marcas, las unidades y las cajas: los cuatro selectores
| que el negocio tiene que administrar, y que hasta ahora se administraban por
| SQL.
|
| REGLA que fija este fichero: *el permiso de una ruta se declara JUNTO a la
| ruta*, y cada acto tiene SU permiso: VER los maestros (`taxonomy.read`) NO
| es ver el catalogo de PRODUCTOS (`catalog.read`), y DAR DE ALTA un maestro
| (`taxonomy.create`) NO es cambiarlo (`taxonomy.update`): instalar un maestro
| no es supervisarlo, el mismo criterio con el que `store.create` no es
| `store.update`.
|
| Y LA TAXONOMIA es el IDENTIFICADOR y sale de la lista blanca del DOMINIO
| (`TaxonomyCatalog::TAXONOMIAS`): una taxonomia que no existe es un 404 y no
| llega a la consulta.
|
*/

Route::middleware(['auth'])->group(function () {
    // LA PANTALLA de las taxonomias: las CUATRO en una sola, con sus
    // pestanas (categorias, marcas, unidades y cajas) y el estado de cada
    // maestro.
    Route::get('catalogos', [TaxonomyAdministrationController::class, 'index'])
        ->middleware('permission:taxonomy.read')
        ->name('catalogos.index');

    // La LISTA de los maestros de una taxonomia, con su estado.
    Route::get('api/catalogos/{taxonomy}', [TaxonomyAdministrationController::class, 'masters'])
        ->whereIn('taxonomy', array_keys(TaxonomyCatalog::TAXONOMIAS))
        ->middleware('permission:taxonomy.read')
        ->name('api.catalogos.maestros');

    // El ALTA de un maestro: su codigo (la clave natural) y su nombre.
    Route::post('api/catalogos/{taxonomy}', [TaxonomyAdministrationController::class, 'store'])
        ->whereIn('taxonomy', array_keys(TaxonomyCatalog::TAXONOMIAS))
        ->middleware('permission:taxonomy.create')
        ->name('api.catalogos.store');

    // La EDICION de un maestro: su nombre (y su padre, si lo tiene). El codigo
    // NO se edita: es la clave natural.
    Route::put('api/catalogos/{taxonomy}/{master}', [TaxonomyAdministrationController::class, 'update'])
        ->whereIn('taxonomy', array_keys(TaxonomyCatalog::TAXONOMIAS))
        ->whereNumber('master')
        ->middleware('permission:taxonomy.update')
        ->name('api.catalogos.update');

    // EL APAGADO de un maestro: deja de ofrecerse, y su fila SE QUEDA (con su
    // historia). Un maestro en uso no se borra: se apaga (ADR-0004).
    Route::post('api/catalogos/{taxonomy}/{master}/desactivar', [TaxonomyAdministrationController::class, 'deactivate'])
        ->whereIn('taxonomy', array_keys(TaxonomyCatalog::TAXONOMIAS))
        ->whereNumber('master')
        ->middleware('permission:taxonomy.update')
        ->name('api.catalogos.desactivar');

    // EL ENCENDIDO de un maestro apagado: la fila vuelve a ofrecerse.
    Route::post('api/catalogos/{taxonomy}/{master}/encender', [TaxonomyAdministrationController::class, 'activate'])
        ->whereIn('taxonomy', array_keys(TaxonomyCatalog::TAXONOMIAS))
        ->whereNumber('master')
        ->middleware('permission:taxonomy.update')
        ->name('api.catalogos.encender');
});
