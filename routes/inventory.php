<?php

use App\Http\Controllers\Inventory\TransferController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Las rutas de las transferencias entre almacenes
|--------------------------------------------------------------------------
|
| REGLA que fija este fichero: *el PERMISO de una ruta se declara JUNTO a la
| ruta, no dentro del controlador*. El inventario de "que protege cada ruta"
| se lee de un vistazo, aqui.
|
| Y LA REGLA que separa las dos cosas: *las PAGINAS son Inertia y las
| ESCRITURAS son JSON*. La pantalla se pide con un GET y se dibuja en el
| navegador; lo que se escribe (el alta, la confirmacion, la recepcion y la
| anulacion) viaja por la API, con el mismo contrato de siempre (422 con
| `{"errorMsg": "..."}`).
|
| Y LOS PERMISOS SON PROPIOS, y no los de las compras: una transferencia NO
| es una compra (no genera deuda ni compra mercaderia: es el mismo
| inventario en otro sitio). `transfer.read` para verlas y
| `transfer.create` para mover el stock.
|
| Y LAS TRES ESCRITURAS DEL TRASLADO SON UN MOVIMIENTO EN TRES MOMENTOS:
| se DECLARA (que no mueve nada), se CONFIRMA (el stock sale del origen) y
| se RECIBE (el stock llega al destino). Por eso las tres llevan el mismo
| permiso: son la misma operacion.
*/

Route::middleware(['auth'])->group(function () {
    // LAS TRANSFERENCIAS: la lista y la ficha.
    Route::get('transferencias', [TransferController::class, 'index'])
        ->middleware('permission:transfer.read')
        ->name('transferencias.index');

    Route::get('transferencias/{transfer}', [TransferController::class, 'show'])
        ->whereNumber('transfer')
        ->middleware('permission:transfer.read')
        ->name('transferencias.show');

    Route::prefix('api')->group(function () {
        // EL TRASLADO: el alta, la confirmacion, la recepcion y la anulacion.
        Route::post('transferencias', [TransferController::class, 'store'])
            ->middleware('permission:transfer.create')
            ->name('api.transferencias.store');
        Route::post('transferencias/{transfer}/confirmar', [TransferController::class, 'confirm'])
            ->whereNumber('transfer')
            ->middleware('permission:transfer.create')
            ->name('api.transferencias.confirmar');
        Route::post('transferencias/{transfer}/recibir', [TransferController::class, 'receive'])
            ->whereNumber('transfer')
            ->middleware('permission:transfer.create')
            ->name('api.transferencias.recibir');
        Route::post('transferencias/{transfer}/anular', [TransferController::class, 'cancel'])
            ->whereNumber('transfer')
            ->middleware('permission:transfer.create')
            ->name('api.transferencias.anular');
        // LA DEVOLUCION AL ORIGEN: la mercaderia que viaja VUELVE. Lleva el
        // MISMO permiso que las otras tres: mover el stock es una operacion.
        Route::post('transferencias/{transfer}/devolver', [TransferController::class, 'returnToOrigin'])
            ->whereNumber('transfer')
            ->middleware('permission:transfer.create')
            ->name('api.transferencias.devolver');
    });
});
