<?php

use App\Domain\Numeration\PaymentMethodCatalogue;
use Illuminate\Support\Facades\DB;
use Tests\Fixtures\PermissionFixture;
use Tests\Fixtures\PosFixture;

/**
 * F3-65-e — LA PUERTA DE LA NUMERACION: ver las tres listas, confirmar una
 * tasa y administrar las formas de pago.
 *
 * Reglas que fija:
 *
 *  - LAS TRES LISTAS SE VEN CON SU PERMISO (`numeration.read`), y sin el no se
 *    ve ninguna.
 *  - CONFIRMAR UNA TASA TIENE PERMISO APARTE (`numeration.confirm`): confirmar
 *    una tasa es CERTIFICAR UN HECHO CONTABLE, no instalar ni supervisar. Y la
 *    **fuente es obligatoria**: sin ella, una cifra que nadie respalda no se
 *    defiende.
 *  - EL ESTADO DE UN MEDIO DE PAGO ES POR TIENDA (el que lee la caja).
 *  - Y CADA ESCRITURA DEJA CONSTANCIA.
 */
test('test_las_tres_listas_se_veen_con_su_permiso', function () {
    $escenario = PosFixture::escenario();
    PermissionFixture::catalogo();

    $rol = PermissionFixture::rol('numerador-'.uniqid(), ['numeration.read']);
    $usuario = PermissionFixture::usuario($rol, $escenario['store_id']);

    $this->actingAs($usuario)
        ->getJson('/api/numeracion/alicuotas')
        ->assertOk()
        ->assertJsonStructure(['rates', 'total', 'fiscal_profile_id']);

    $this->actingAs($usuario)
        ->getJson('/api/numeracion/formas-de-pago')
        ->assertOk()
        ->assertJsonStructure(['payment_methods']);

    $this->actingAs($usuario)
        ->getJson('/api/numeracion/monedas')
        ->assertOk()
        ->assertJsonStructure(['monedas', 'resumen']);

    // Y SIN EL PERMISO NO SE VE NINGUNA.
    $sinPermiso = PermissionFixture::usuario(
        PermissionFixture::rol('anonimo-'.uniqid(), []),
        $escenario['store_id']
    );

    $this->actingAs($sinPermiso)->getJson('/api/numeracion/alicuotas')->assertForbidden();
    $this->actingAs($sinPermiso)->getJson('/api/numeracion/monedas')->assertForbidden();
});

test('test_confirmar_una_tasa_exige_su_permiso_y_una_fuente', function () {
    $escenario = PosFixture::escenario();
    PermissionFixture::catalogo();

    $rol = PermissionFixture::rol('confirmador-'.uniqid(), ['numeration.read', 'numeration.confirm']);
    $usuario = PermissionFixture::usuario($rol, $escenario['store_id']);

    $tasa = (int) DB::table('tax_rates')->where('evidence_status', 'pending_confirmation')->value('id');

    // SIN EL PERMISO APARTE NO SE CONFIRMA (aunque se pueda ver la tasa).
    $sinConfirmar = PermissionFixture::usuario(
        PermissionFixture::rol('solo-lector-'.uniqid(), ['numeration.read']),
        $escenario['store_id']
    );

    $this->actingAs($sinConfirmar)
        ->postJson('/api/numeracion/alicuotas/'.$tasa.'/confirmar', ['source_ref' => 'Decreto'])
        ->assertForbidden();

    // SIN FUENTE NO SE CONFIRMA: una cifra que nadie respalda no se defiende.
    $this->actingAs($usuario)
        ->postJson('/api/numeracion/alicuotas/'.$tasa.'/confirmar', ['source_ref' => '   '])
        ->assertStatus(422)
        ->assertJsonStructure(['errorMsg']);

    expect((string) DB::table('tax_rates')->where('id', $tasa)->value('evidence_status'))->toBe('pending_confirmation');

    // CON FUENTE SI: y queda quien la confirmo y cuando.
    $this->actingAs($usuario)
        ->postJson('/api/numeracion/alicuotas/'.$tasa.'/confirmar', ['source_ref' => 'Decreto 1234'])
        ->assertOk()
        ->assertJsonPath('confirmed', true);

    $fila = DB::table('tax_rates')->where('id', $tasa)->first();

    expect((string) $fila->evidence_status)->toBe('confirmed')
        ->and((string) $fila->source_ref)->toBe('Decreto 1234')
        ->and((int) $fila->confirmed_by)->toBe((int) $usuario->id)
        ->and($fila->confirmed_at)->not->toBeNull();
});

test('test_un_medio_de_pago_se_activa_y_se_desactiva_en_esta_tienda', function () {
    $escenario = PosFixture::escenario();
    PermissionFixture::catalogo();

    $rol = PermissionFixture::rol('cajero-'.uniqid(), ['numeration.read', 'numeration.update']);
    $usuario = PermissionFixture::usuario($rol, $escenario['store_id']);

    $metodo = (int) (new PaymentMethodCatalogue(DB::connection()))->create('TARJ', 'Tarjeta', PaymentMethodCatalogue::TIPO_TARJETA);

    $this->actingAs($usuario)
        ->postJson('/api/numeracion/formas-de-pago/'.$metodo.'/activar')
        ->assertOk()
        ->assertJsonPath('active', true);

    // Y EL ESTADO SE VE EN LA LISTA: el estado es POR TIENDA (el que lee la
    // caja), y la lista es el contrato que consume la pantalla.
    $lista = $this->actingAs($usuario)->getJson('/api/numeracion/formas-de-pago')->json('payment_methods');

    expect(collect($lista)->firstWhere('id', $metodo)['status'])->toBe('active');

    $this->actingAs($usuario)
        ->postJson('/api/numeracion/formas-de-pago/'.$metodo.'/desactivar')
        ->assertOk()
        ->assertJsonPath('active', false);

    // Y LA FILA SE QUEDA: desactivar no es borrar.
    $lista = $this->actingAs($usuario)->getJson('/api/numeracion/formas-de-pago')->json('payment_methods');

    expect(collect($lista)->firstWhere('id', $metodo)['status'])->toBe('inactive')
        ->and(DB::table('payment_method_stores')
            ->where('payment_method_id', $metodo)
            ->where('store_id', $escenario['store_id'])
            ->count())->toBe(1);
});

test('test_una_moneda_de_mas_se_anade', function () {
    $escenario = PosFixture::escenario();
    PermissionFixture::catalogo();

    $rol = PermissionFixture::rol('monetero-'.uniqid(), ['numeration.read', 'numeration.create']);
    $usuario = PermissionFixture::usuario($rol, $escenario['store_id']);

    $this->actingAs($usuario)
        ->postJson('/api/numeracion/monedas', [
            'code' => 'eur',
            'name' => 'Euro',
            'decimals' => 2,
            'symbol' => '€',
        ])
        ->assertCreated()
        ->assertJsonPath('currency.code', 'EUR');

    expect(DB::table('currencies')->where('code', 'EUR')->count())->toBe(1);
});

test('test_cada_escritura_deja_constancia_en_la_auditoria', function () {
    $escenario = PosFixture::escenario();
    PermissionFixture::catalogo();

    $rol = PermissionFixture::rol('auditor-'.uniqid(), ['numeration.read', 'numeration.update', 'numeration.create', 'numeration.confirm']);
    $usuario = PermissionFixture::usuario($rol, $escenario['store_id']);

    $tasa = (int) DB::table('tax_rates')->where('evidence_status', 'pending_confirmation')->value('id');

    $this->actingAs($usuario)
        ->postJson('/api/numeracion/alicuotas/'.$tasa.'/confirmar', ['source_ref' => 'Decreto 1234'])
        ->assertOk();

    $this->actingAs($usuario)
        ->postJson('/api/numeracion/monedas', ['code' => 'CHF', 'name' => 'Franco', 'decimals' => 2])
        ->assertCreated();

    $acciones = DB::table('audit_logs')->whereIn('action', [
        'numeration.rate_confirmed',
        'numeration.currency_added',
    ])->pluck('action')->all();

    expect($acciones)->toContain('numeration.rate_confirmed')
        ->and($acciones)->toContain('numeration.currency_added');
});
