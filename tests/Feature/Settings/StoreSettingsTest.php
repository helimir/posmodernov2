<?php

use App\Domain\Auth\Enums\Permission;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\Fixtures\PermissionFixture;
use Tests\Fixtures\PosFixture;

/**
 * LA CONFIGURACION POR TIENDA: las columnas de `store_settings` que el
 * SISTEMA LEE tienen puerta.
 *
 * REGLA que fija este fichero: *una columna que el sistema lee y que nadie
 * puede cambiar es un dato que nadie posee*. Y el criterio para darle puerta
 * es UNO: la columna la lee el sistema. Las que no las lee nadie se quedan
 * fuera, porque un campo editable que no cambia nada es una trampa.
 *
 * Y LAS QUE LEE EL SISTEMA SON CUATRO: la zona horaria (el reloj del
 * negocio), la impresion automatica (si el ticket se encola al cobrar) y los
 * dos umbrales (el descuadre de caja y el documento del consumidor final).
 * Los dos umbrales ya tenian puerta; esta unidad les da la suya a las otras
 * dos.
 *
 * Y LA CONFIGURACION ES DE LA TIENDA ACTIVA: la misma que usa la caja. La
 * pantalla no elige tienda: la resuelve el contexto.
 */
test('test_la_pantalla_de_la_tienda_guarda_la_zona_horaria_y_la_impresion_automatica', function () {
    $escenario = ajustes_escenario();

    $this->actingAs($escenario['usuario'])
        ->putJson('/settings/store', [
            'timezone' => 'America/Lima',
            'auto_print' => true,
        ])
        ->assertRedirect();

    $guardado = DB::table('store_settings')->where('store_id', $escenario['store_id'])->first();

    expect((string) $guardado->timezone)->toBe('America/Lima')
        ->and((bool) $guardado->auto_print)->toBeTrue();
});

test('test_una_zona_horaria_que_no_existe_no_se_guarda', function () {
    $escenario = ajustes_escenario();

    $this->actingAs($escenario['usuario'])
        ->putJson('/settings/store', [
            'timezone' => 'America/Inventada',
            'auto_print' => false,
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors('timezone');

    // Y la zona horaria de la tienda SIGUE SIENDO la de antes: una zona que
    // no existe no se guarda, porque el reloj del negocio no puede ser uno.
    $guardado = DB::table('store_settings')->where('store_id', $escenario['store_id'])->first();

    expect((string) $guardado->timezone)->toBe('America/Caracas');
});

test('test_cambiar_la_configuracion_de_la_tienda_se_anota_en_la_auditoria', function () {
    $escenario = ajustes_escenario();

    $this->actingAs($escenario['usuario'])
        ->putJson('/settings/store', [
            'timezone' => 'America/Lima',
            'auto_print' => true,
        ])
        ->assertRedirect();

    $anotacion = DB::table('audit_logs')
        ->where('action', 'store.settings_updated')
        ->orderByDesc('id')
        ->first();

    expect($anotacion)->not->toBeNull('El cambio de la configuracion no quedo auditado.')
        ->and((int) $anotacion->user_id)->toBe((int) $escenario['usuario']->id)
        ->and((int) $anotacion->entity_id)->toBe($escenario['store_id'])
        ->and((int) $anotacion->store_id)->toBe($escenario['store_id']);
});

test('test_la_pantalla_de_la_tienda_enseña_la_configuracion_de_la_tienda_activa', function () {
    $escenario = ajustes_escenario();

    $this->actingAs($escenario['usuario'])
        ->get('/settings/store')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('settings/store')
            ->where('store.id', $escenario['store_id'])
            ->where('timezone', 'America/Caracas')
            // Y LA IMPRESION AUTOMATICA ENCEDIDA: la tienda de demostracion
            // encola el ticket de cada cobro (F3-16), porque el demo tiene que
            // ensayar el camino entero: la venta, el comprobante y el papel
            // en la cola del agente LAN.
            ->where('auto_print', true)
            ->etc());
});

/**
 * El ESCENARIO de la configuracion: la tienda de demostracion y una persona
 * que puede leerla y cambiarla.
 *
 * @return array{store_id: int, usuario: User}
 */
function ajustes_escenario(): array
{
    $escenario = PosFixture::escenario();

    PermissionFixture::catalogo();

    $rol = PermissionFixture::rol('administrador-de-tienda-'.uniqid(), [
        Permission::StoreRead->value,
        Permission::StoreUpdate->value,
    ]);

    $usuario = PermissionFixture::usuario($rol, (int) $escenario['store_id']);

    return [
        'store_id' => (int) $escenario['store_id'],
        'usuario' => $usuario,
    ];
}
