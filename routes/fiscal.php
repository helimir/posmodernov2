<?php

use App\Http\Controllers\ContingencyController;
use App\Http\Controllers\FiscalAdministrationController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| La ADMINISTRACION FISCAL
|--------------------------------------------------------------------------
|
| Las series, los perfiles y los proveedores fiscales: lo que hoy solo
| existe en los sembradores.
|
 | REGLA que fija este fichero: *el permiso de una ruta se declara JUNTO a la
 | ruta*, y las reglas son DISTINTAS:
 |
 |  - VER (`fiscal.read`) no es lo mismo que CREAR (`fiscal.create`) ni que
 |    CAMBIAR (`fiscal.update`): quien puede ver la numeracion declarada de
 |    una tienda no puede declararla;
 |  - las PAGINAS SON INERTIA y las ESCRITURAS SON JSON, como en el resto del
 |    repositorio: la pantalla se pide con un GET y lo que se escribe viaja por
 |    la API, con el mismo contrato de siempre (422 con `{"errorMsg": "..."}`);
 |  - las SERIES son POR TIENDA, y el ambito de tiendas lo resuelve
 |    `PosContext`: las series que se ven son las de las tiendas donde el
 |    usuario puede operar.
 |
 | Y EL PERMISO ES EL DEL MODULO, COMO EL DE LA IMPRESION: la administracion
 | fiscal es UN area con tres pantallas, y el area tiene su modulo (`fiscal`)
 | y sus tres acciones. El catalogo entero usa la forma `{modulo}.{accion}`.
 |
 | Y LO QUE ESTA RUTA NO HACE: no numera. El correlativo lo reserva el
 | dominio (`NumberSeries`, con `UPDATE ... RETURNING`), y el alta de una serie
 | no consume ningun numero.
 */

Route::middleware(['auth'])->group(function () {
    // Las SERIES fiscales: la numeracion declarada de las tiendas.
    Route::get('fiscal/series', [FiscalAdministrationController::class, 'series'])
        ->middleware('permission:fiscal.read')
        ->name('fiscal.series.index');

    // Los PERFILES fiscales: los regimenes declarados.
    Route::get('fiscal/perfiles', [FiscalAdministrationController::class, 'profiles'])
        ->middleware('permission:fiscal.read')
        ->name('fiscal.profiles.index');

    // Los PROVEEDORES fiscales: los canales de emision.
    Route::get('fiscal/proveedores', [FiscalAdministrationController::class, 'providers'])
        ->middleware('permission:fiscal.read')
        ->name('fiscal.providers.index');

    Route::prefix('api')->group(function () {
        // Las SERIES, en JSON.
        Route::get('fiscal/series', [FiscalAdministrationController::class, 'indexSeries'])
            ->middleware('permission:fiscal.read')
            ->name('api.fiscal.series.index');

        Route::post('fiscal/series', [FiscalAdministrationController::class, 'storeSeries'])
            ->middleware('permission:fiscal.create')
            ->name('api.fiscal.series.store');

        Route::put('fiscal/series/{series}', [FiscalAdministrationController::class, 'updateSeries'])
            ->whereNumber('series')
            ->middleware('permission:fiscal.update')
            ->name('api.fiscal.series.update');

        // Los PERFILES, en JSON.
        Route::get('fiscal/profiles', [FiscalAdministrationController::class, 'indexProfiles'])
            ->middleware('permission:fiscal.read')
            ->name('api.fiscal.profiles.index');

        Route::post('fiscal/profiles', [FiscalAdministrationController::class, 'storeProfile'])
            ->middleware('permission:fiscal.create')
            ->name('api.fiscal.profiles.store');

        Route::put('fiscal/profiles/{profile}', [FiscalAdministrationController::class, 'updateProfile'])
            ->whereNumber('profile')
            ->middleware('permission:fiscal.update')
            ->name('api.fiscal.profiles.update');

        // Los PROVEEDORES, en JSON.
        Route::get('fiscal/proveedores', [FiscalAdministrationController::class, 'indexProviders'])
            ->middleware('permission:fiscal.read')
            ->name('api.fiscal.providers.index');

        Route::post('fiscal/proveedores', [FiscalAdministrationController::class, 'storeProvider'])
            ->middleware('permission:fiscal.create')
            ->name('api.fiscal.providers.store');

        Route::put('fiscal/proveedores/{provider}', [FiscalAdministrationController::class, 'updateProvider'])
            ->whereNumber('provider')
            ->middleware('permission:fiscal.update')
            ->name('api.fiscal.providers.update');
    });

    // La CONTINGENCIA EN PAPEL: el talonario, su hoja y su remision.
    //
    // Y ESTA RUTA ES OTRO CAMINO, NO OTRO MODO: la contingencia NO es una
    // emision por el papel. El documento fiscal sigue siendo el digital, y el
    // papel es un mecanismo CONCILIADO: abrir un talonario no emite ningun
    // comprobante ni consume ningun correlativo.
    //
    // Y LOS PERMISOS SON DISTINTOS, uno por acto, porque los actos los hace
    // gente distinta: el MOSTRADOR abre el talonario y registra los documentos
    // que uso (los vio), y el CONTADOR remite los PDF al dia siguiente (de
    // eso responde). Los dos pueden imprimir la hoja, porque la hoja es el
    // documento de la conciliacion y la necesita quien la lleva.
    Route::get('fiscal/contingencia', [ContingencyController::class, 'index'])
        ->middleware('permission:contingency.read')
        ->name('fiscal.contingencia.index');

    // La HOJA del talonario: el papel que se imprime.
    Route::get('fiscal/contingencia/{form}/papel', [ContingencyController::class, 'show'])
        ->whereNumber('form')
        ->middleware('permission:contingency.read')
        ->name('fiscal.contingencia.papel');

    Route::prefix('api')->group(function () {
        // ABRIR un talonario: la causa tasada y el rango que trae.
        Route::post('fiscal/contingencia', [ContingencyController::class, 'open'])
            ->middleware('permission:contingency.open')
            ->name('api.fiscal.contingencia.store');

        // REGISTRAR los documentos fisicos usados: es lo que se concilia.
        Route::post('fiscal/contingencia/{form}/registro', [ContingencyController::class, 'registrar'])
            ->whereNumber('form')
            ->middleware('permission:contingency.register')
            ->name('api.fiscal.contingencia.registro');

        // REMITIR los PDF: al dia siguiente, y una sola vez.
        Route::post('fiscal/contingencia/{form}/remision', [ContingencyController::class, 'remitir'])
            ->whereNumber('form')
            ->middleware('permission:contingency.remit')
            ->name('api.fiscal.contingencia.remision');

        // IMPRIMIR la hoja: y reimprimirla deja constancia, con su motivo.
        Route::post('fiscal/contingencia/{form}/impresion', [ContingencyController::class, 'imprimir'])
            ->whereNumber('form')
            ->middleware('permission:contingency.print')
            ->name('api.fiscal.contingencia.impresion');
    });
});
