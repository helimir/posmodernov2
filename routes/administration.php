<?php

use App\Http\Controllers\EnrollmentAdministrationController;
use App\Http\Controllers\RoleAdministrationController;
use App\Http\Controllers\StoreAdministrationController;
use App\Http\Controllers\UserAdministrationController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| La ADMINISTRACION de usuarios y roles
|--------------------------------------------------------------------------
|
| La pantalla que el sistema no tenia: quien es cada persona, que rol tiene
| y que puede ese rol.
|
| REGLA que fija este fichero: *el permiso de una ruta se declara JUNTO a la
| ruta*. Y LAS REGLAS SON DISTINTAS:
|
|  - VER (`user.read`, `role.read`) no es lo mismo que CAMBIAR
|    (`user.update`, `role.update`): quien puede ver el reparto de roles no
|    puede cambiarlo.
|  - Los CAMBIOS SE AUDITAN: cada cambio queda en `audit_logs` con su
|    usuario, su entidad y su IP.
|
*/

Route::middleware(['auth'])->group(function () {
    // Las PERSONAS: quien es, que rol tiene y en que tiendas opera.
    Route::get('usuarios', [UserAdministrationController::class, 'index'])
        ->middleware('permission:user.read')
        ->name('usuarios.index');

    Route::prefix('api')->group(function () {
        // El ALTA de una persona: su rol, su ambito de tiendas y sus
        // credenciales. Y `user.create` NO es `user.update`: asignar un rol a
        // quien ya esta es supervisar, y dar de alta a una persona es
        // instalarla.
        Route::post('usuarios', [UserAdministrationController::class, 'store'])
            ->middleware('permission:user.create')
            ->name('api.usuarios.store');

        // El ROL de una persona: se asigna o se quita.
        Route::put('usuarios/{user}/rol', [UserAdministrationController::class, 'updateRole'])
            ->whereNumber('user')
            ->middleware('permission:user.update')
            ->name('api.usuarios.rol.update');
    });

    // La COLA de las solicitudes de alta: las que esperan una DECISION de un
    // administrador.
    //
    // Y LA COLA SE VE EN LA PANTALLA DE LAS PERSONAS (la mesa de trabajo de
    // quien puede instalar), y aqui esta su RECURSO: la puerta que la
    // devuelve, para lo que la pida por la API.
    //
    // Y EL PERMISO de VER la cola es el de VER las personas (`user.read`):
    // quien mira el reparto de roles puede mirar las peticiones.
    Route::get('api/solicitudes-de-alta', [EnrollmentAdministrationController::class, 'index'])
        ->middleware('permission:user.read')
        ->name('api.solicitudes-de-alta.index');

    Route::prefix('api')->group(function () {
        // La APROBACION de una solicitud: instala a la persona (con su rol,
        // con su ambito y con las credenciales que da el administrador) y
        // decide la solicitud, en la MISMA transaccion.
        //
        // Y EL PERMISO es `user.create`: aprobar una solicitud ES dar de alta
        // a una persona, y dar de alta a una persona es INSTALARLA (no
        // `user.update`, que es supervisar).
        Route::post('solicitudes-de-alta/{solicitud}/aprobacion', [EnrollmentAdministrationController::class, 'approve'])
            ->whereNumber('solicitud')
            ->middleware('permission:user.create')
            ->name('api.solicitudes-de-alta.aprobacion');

        // El RECHAZO de una solicitud, con su MOTIVO: el "no lo hago", y sin
        // instalar a nadie.
        //
        // Y EL PERMISO es el MISMO (`user.create`): la cola del alta la decide
        // quien puede instalar personas, y el rechazo es el "no" de esa misma
        // mesa.
        Route::post('solicitudes-de-alta/{solicitud}/rechazo', [EnrollmentAdministrationController::class, 'reject'])
            ->whereNumber('solicitud')
            ->middleware('permission:user.create')
            ->name('api.solicitudes-de-alta.rechazo');
    });

    // Los ROLES: el reparto de permisos y el ambito de tiendas.
    Route::get('roles', [RoleAdministrationController::class, 'index'])
        ->middleware('permission:role.read')
        ->name('roles.index');
    Route::get('roles/{role}', [RoleAdministrationController::class, 'show'])
        ->whereNumber('role')
        ->middleware('permission:role.read')
        ->name('roles.show');

    Route::prefix('api')->group(function () {
        // Los PERMISOS de un rol: se ponen o se quitan.
        Route::put('roles/{role}/permisos', [RoleAdministrationController::class, 'updatePermissions'])
            ->whereNumber('role')
            ->middleware('permission:role.update')
            ->name('api.roles.permisos.update');

        // El AMBITO de tiendas de un rol: las tiendas donde puede operar.
        Route::put('roles/{role}/tiendas', [RoleAdministrationController::class, 'updateStores'])
            ->whereNumber('role')
            ->middleware('permission:role.update')
            ->name('api.roles.tiendas.update');
    });

    // Las TIENDAS: las del negocio, y el ALTA de una tienda.
    Route::get('tiendas', [StoreAdministrationController::class, 'index'])
        ->middleware('permission:store.read')
        ->name('tiendas.index');

    Route::prefix('api')->group(function () {
        // El ALTA de una TIENDA: su nombre, su codigo natural, su pais y su
        // inscripcion fiscal. Y `store.create` NO es `store.update`: cambiar
        // la configuracion de la tienda activa es supervisar, e INSTALAR una
        // tienda es otra cosa.
        Route::post('tiendas', [StoreAdministrationController::class, 'store'])
            ->middleware('permission:store.create')
            ->name('api.tiendas.store');
    });
});
