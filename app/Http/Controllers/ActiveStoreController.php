<?php

namespace App\Http\Controllers;

use App\Models\Store;
use App\Support\Audit\AuditWriter;
use App\Support\I18n\TranslationCatalog;
use App\Support\Pos\ActiveStore;
use App\Support\Pos\PosContext;
use Illuminate\Database\Connection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * EL SELECTOR DE TIENDA: cambiar la TIENDA ACTIVA de la sesion.
 *
 * REGLA que fija esta clase: *la tienda la elige la persona, y su eleccion se
 * COMPRUEBA antes de guardarse*. La peticion PROPONE una tienda y el servidor
 * la contrasta con las tiendas donde el usuario puede operar; una tienda que
 * no esta permitida se rechaza con un 422 y el contexto no se mueve.
 *
 * Y POR QUE EL CUERPO DE LA PETICION NO DECIDE: en el resto de la aplicacion
 * la tienda se resuelve del CONTEXTO y nunca del cuerpo (ver `StoreAccess`).
 * Aqui la excepcion es NECESARIA y esta acotada: cambiar de tienda es
 * justamente cambiar el contexto, asi que el cuerpo tiene que decir a cual
 * se cambia. Lo que el cuerpo NO puede hacer es saltarse la regla: la
 * tienda propuesta se comprueba contra el ambito del rol y los vinculos de la
 * persona, y solo entonces se guarda.
 *
 * Y EL CAMBIO SE ANOTA: cambiar de tienda es cambiar donde se cobra, y una
 * escritura sin anotacion es una escritura que nadie puede defender despues.
 * La anotacion dice de que tienda a que tienda y quien lo hizo.
 */
class ActiveStoreController extends Controller
{
    public function __construct(private readonly Connection $connection) {}

    /**
     * CAMBIA la tienda activa de la sesion.
     *
     * Y RESPONDE CON LA TIENDA NUEVA: el navegador la pinta en la barra y en
     * la caja sin tener que recargar la pagina entera.
     *
     * Y EL 422 LLEVA SU MOTIVO: un rechazo sin motivo es un error sin
     * informacion, y quien lo recibe necesita saber si la tienda no existe,
     * esta desactivada o queda fuera de su ambito.
     */
    public function activate(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'store_id' => ['required', 'integer', 'min:1'],
        ]);

        $contexto = new PosContext($this->connection, $request->user()?->id);

        $storeId = (int) $datos['store_id'];

        if (! in_array($storeId, $contexto->permittedStoreIds(), true)) {
            return response()->json([
                'errorMsg' => app(TranslationCatalog::class)->trans('store.activa.no_operable', [
                    'store' => $storeId,
                ]),
            ], 422);
        }

        $anterior = $contexto->activeStoreId();

        (new ActiveStore)->activate($storeId);

        $tienda = Store::query()->find($storeId);

        if ($tienda === null) {
            return response()->json([
                'errorMsg' => app(TranslationCatalog::class)->trans('store.activa.no_existe', [
                    'store' => $storeId,
                ]),
            ], 422);
        }

        (new AuditWriter($this->connection))->recordFor(
            $request,
            'store.active_changed',
            'store',
            $storeId,
            [
                'from_store_id' => $anterior,
                'to_store_id' => $storeId,
            ],
            $storeId
        );

        return response()->json([
            'id' => (int) $tienda->id,
            'name' => (string) $tienda->name,
            'code_name' => $tienda->code_name,
        ]);
    }
}
