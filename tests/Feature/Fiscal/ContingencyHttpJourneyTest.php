<?php

use App\Domain\Auth\Enums\Permission;
use App\Domain\Exceptions\DomainErrorCode;
use App\Models\User;
use App\Support\I18n\TranslationCatalog;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\Fixtures\PermissionFixture;
use Tests\Fixtures\PosFixture;

/**
 * F3-06 — el CAMINO POR HTTP de la contingencia en papel.
 *
 * REGLAS que fija:
 *
 *  - la pantalla de la contingencia exige su permiso, y ENSENA las ocho
 *    causas del conjunto cerrado y los talonarios de la tienda;
 *  - abrir un talonario por la API lo ESCRIBE y lo AUDITA: el papel es un
 *    hecho, y un hecho sin anotacion es un hecho que nadie puede defender
 *    despues;
 *  - la hoja del talonario se imprime con su causa y sus rangos, y por el
 *    MISMO mecanismo que el Z y el comprobante;
 *  - registrar los documentos fisicos y remitir los PDF dejan constancia, y
 *    la remision es al dia siguiente y una sola vez;
 *  - el permiso es la ley: sin el, la puerta no se abre.
 */

/**
 * La PERSONA que opera la contingencia: un rol con los permisos que se le
 * pasan.
 *
 * @param  list<string>  $permisos
 */
function operador_de_contingencia(int $storeId, array $permisos = []): User
{
    PermissionFixture::catalogo();

    if ($permisos === []) {
        $permisos = [
            Permission::ContingencyRead->value,
            Permission::ContingencyOpen->value,
            Permission::ContingencyRegister->value,
            Permission::ContingencyRemit->value,
            Permission::ContingencyPrint->value,
        ];
    }

    $rol = PermissionFixture::rol('contingencia-'.uniqid(), $permisos);

    return PermissionFixture::usuario($rol, $storeId);
}

/**
 * Un TALONARIO abierto por la API, con el rango que trae.
 *
 * @param  object  $caso  El caso de prueba: hace la peticion en nombre del
 *                        operador.
 * @param  array<string, mixed>  $cambios
 */
function talonario_por_api(object $caso, User $operador, array $cambios = []): array
{
    $respuesta = $caso->actingAs($operador)->postJson('/api/fiscal/contingencia', array_merge([
        'cause' => 'power_failure',
        'control_from' => 1,
        'control_to' => 500,
        'document_from' => 1,
        'document_to' => 100,
    ], $cambios));

    $respuesta->assertCreated();

    return $respuesta->json();
}

/**
 * La PANTALLA de la contingencia entrega el catalogo de lo que se puede
 * hacer y los talonarios de la tienda.
 *
 * REGLA que fija: *la pantalla de la contingencia ensena las ocho causas y
 * los talonarios de la tienda*. El conjunto de causas es CERRADO (lo declara
 * el dominio), y los talonarios son los de la tienda donde se opera: un
 * papel de otra tienda no se ve.
 */
test('test_la_pantalla_de_contingencia_enseña_las_ocho_causas_y_los_talonarios_de_la_tienda', function () {
    $escenario = PosFixture::escenario();

    $operador = operador_de_contingencia($escenario['store_id']);

    $talonario = talonario_por_api($this, $operador);

    $this->actingAs($operador)
        ->get('/fiscal/contingencia')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('fiscal/contingency')
            // Los TALONARIOS de la tienda.
            ->has('forms')
            ->where('forms', fn ($formularios): bool => collect($formularios)
                ->firstWhere('id', $talonario['id']) !== null)
            // LAS OCHO CAUSAS del conjunto cerrado del dominio.
            ->has('causes', 8)
            ->where('causes', fn ($causas): bool => collect($causas)->pluck('value')->all() === [
                'power_failure',
                'connectivity_failure',
                'equipment_failure',
                'maintenance',
                'cannot_issue_notes',
                'third_party_operations',
                'export_operations',
                'multiple_copies_required',
            ])
            // LA TIENDA donde se opera.
            ->has('store')
            ->where('store.id', $escenario['store_id'])
            // Y la EVIDENCIA que el sistema ve.
            ->has('evidence')
            // Y lo que la pantalla TIENE que decir.
            ->has('warnings')
            ->etc());
});

test('test_abrir_un_talonario_por_la_api_lo_escribe_y_lo_audita', function () {
    $escenario = PosFixture::escenario();

    $operador = operador_de_contingencia($escenario['store_id']);

    $talonario = talonario_por_api($this, $operador, ['cause' => 'connectivity_failure']);

    // 1. La fila existe con la causa y con el rango declarado.
    $fila = DB::table('fiscal_contingency_forms')->where('id', $talonario['id'])->first();

    expect($fila)->not->toBeNull('El talonario no se abrio.')
        ->and((string) $fila->cause)->toBe('connectivity_failure')
        ->and((int) $fila->control_from)->toBe(1)
        ->and((int) $fila->control_to)->toBe(500)
        ->and((int) $fila->document_from)->toBe(1)
        ->and((int) $fila->document_to)->toBe(100);

    // 2. Y NO es un documento fiscal: abrir un talonario no emite ningun
    //    comprobante ni consume ningun correlativo.
    expect(DB::table('fiscal_documents')->count())->toBe(0)
        ->and(DB::table('fiscal_document_reservations')->count())->toBe(0);

    // 3. Y queda AUDITADO, con QUIEN lo abrio.
    $apertura = DB::table('audit_logs')
        ->where('action', 'fiscal_contingency_form.opened')
        ->orderByDesc('id')
        ->first();

    expect($apertura)->not->toBeNull('La apertura del talonario no quedo auditada.')
        ->and((int) $apertura->user_id)->toBe((int) $operador->id)
        ->and((string) $apertura->entity_type)->toBe('fiscal_contingency_form')
        ->and((int) $apertura->entity_id)->toBe((int) $talonario['id'])
        ->and((int) $apertura->store_id)->toBe($escenario['store_id']);

    $contexto = json_decode((string) $apertura->context, true);

    expect($contexto)->toBeArray()
        ->and((string) $contexto['cause'])->toBe('connectivity_failure')
        ->and((int) $contexto['document_from'])->toBe(1);
});

test('test_la_hoja_del_talonario_se_imprime_con_su_causa_y_sus_rangos', function () {
    $escenario = PosFixture::escenario();

    $operador = operador_de_contingencia($escenario['store_id']);

    $talonario = talonario_por_api($this, $operador);

    $hoja = $this->actingAs($operador)->get('/fiscal/contingencia/'.$talonario['id'].'/papel');

    $hoja->assertOk();

    $html = $hoja->getContent();

    // 1. La hoja dice la CAUSA y los RANGOS del talonario.
    expect($html)->toContain('Prolonged power failure')
        ->and($html)->toContain('Control range')
        ->and($html)->toContain('1 &ndash; 500')
        ->and($html)->toContain('Document range')
        // Y su ESTADO: el mismo que dice la pantalla.
        ->and($html)->toContain('State')
        ->and($html)->toContain('open');

    // 2. Y la designacion del documento la DECLARA el perfil: el papel lleva
    //    la palabra delante del numero.
    expect($html)->toContain('contingencia');

    // 3. Y se imprime con el MISMO mecanismo que el Z y el comprobante: la
    //    hoja tiene su barra de herramientas y su `@media print`.
    expect($html)->toContain('@media print')
        ->and($html)->toContain('window.print()');
});

test('test_registrar_y_remitir_los_pdfs_del_talonario_deja_constancia_en_la_auditoria', function () {
    $escenario = PosFixture::escenario();

    $operador = operador_de_contingencia($escenario['store_id']);

    $talonario = talonario_por_api($this, $operador);

    // 1. El REGISTRO de los documentos fisicos usados.
    $this->actingAs($operador)
        ->postJson('/api/fiscal/contingencia/'.$talonario['id'].'/registro', [
            'document_from' => 1,
            'document_to' => 37,
            'control_from' => 1,
            'control_to' => 37,
        ])
        ->assertOk()
        ->assertJsonPath('status', 'registered');

    $registro = DB::table('audit_logs')
        ->where('action', 'fiscal_contingency_form.registered')
        ->orderByDesc('id')
        ->first();

    expect($registro)->not->toBeNull('El registro no quedo auditado.')
        ->and((int) $registro->entity_id)->toBe((int) $talonario['id']);

    // 2. La REMISION es al dia siguiente: el mismo dia no vale.
    $mismoDia = $this->actingAs($operador)
        ->postJson('/api/fiscal/contingencia/'.$talonario['id'].'/remision', []);

    $mismoDia->assertStatus(422);

    // Y el motivo es el TEXTO del catalogo (F3-27): el codigo del dominio,
    // con sus parametros puestos.
    expect((string) $mismoDia->json('errorMsg'))->toBe(
        app(TranslationCatalog::class)->translateCode(
            DomainErrorCode::FISCAL_CONTINGENCIA_REMISION_MISMO_DIA,
            ['form' => (int) $talonario['id'], 'date' => now()->toDateString()],
        )
    );

    // 3. Y al dia siguiente, si.
    $this->travelTo(now()->addDay()->startOfDay()->addHours(9));

    $this->actingAs($operador)
        ->postJson('/api/fiscal/contingencia/'.$talonario['id'].'/remision', [])
        ->assertOk()
        ->assertJsonPath('status', 'remitted');

    $remision = DB::table('audit_logs')
        ->where('action', 'fiscal_contingency_form.pdf_remitted')
        ->orderByDesc('id')
        ->first();

    expect($remision)->not->toBeNull('La remision no quedo auditada.')
        ->and((int) $remision->entity_id)->toBe((int) $talonario['id']);

    // 4. Y la remision NO se repite: es un hecho, y una remision repetida es
    //    una remision duplicada.
    $repetida = $this->actingAs($operador)
        ->postJson('/api/fiscal/contingencia/'.$talonario['id'].'/remision', []);

    $repetida->assertStatus(422);

    expect((string) $repetida->json('errorMsg'))->toBe(
        app(TranslationCatalog::class)->translateCode(
            DomainErrorCode::FISCAL_CONTINGENCIA_YA_REMITIDO,
            ['form' => (int) $talonario['id']],
        )
    );
});

test('test_imprimir_la_hoja_por_segunda_vez_pide_un_motivo_y_deja_constancia', function () {

    $escenario = PosFixture::escenario();

    $operador = operador_de_contingencia($escenario['store_id']);

    $talonario = talonario_por_api($this, $operador);

    // 1. La PRIMERA impresion no pide motivo: no es una reimpresion.
    $this->actingAs($operador)
        ->postJson('/api/fiscal/contingencia/'.$talonario['id'].'/impresion', [])
        ->assertCreated()
        ->assertJsonPath('reprint', false);

    // 2. Y la SEGUNDA si: reimprimir deja constancia, con su motivo.
    $sinMotivo = $this->actingAs($operador)
        ->postJson('/api/fiscal/contingencia/'.$talonario['id'].'/impresion', []);

    $sinMotivo->assertStatus(422);

    // El MENSAJE sale del CATALOGO (F3-13b): el texto sigue al idioma
    // activo, y por eso la prueba compara con el texto del catalogo y no
    // con una palabra: el copy es DATO.
    expect((string) $sinMotivo->json('errorMsg'))
        ->toBe(app(TranslationCatalog::class)->trans('fiscal.contingency.reimpresion_motivo_requerido'))
        ->not->toBe('fiscal.contingency.reimpresion_motivo_requerido');

    $this->actingAs($operador)
        ->postJson('/api/fiscal/contingencia/'.$talonario['id'].'/impresion', [
            'reason' => 'La hoja se perdio con el corte',
        ])
        ->assertCreated()
        ->assertJsonPath('reprint', true);

    $reimpresion = DB::table('audit_logs')
        ->where('action', 'fiscal_contingency_form.reprinted')
        ->orderByDesc('id')
        ->first();

    expect($reimpresion)->not->toBeNull('La reimpresion no quedo auditada.');

    $contexto = json_decode((string) $reimpresion->context, true);

    expect((string) $contexto['reason'])->toBe('La hoja se perdio con el corte');
});

test('test_sin_el_permiso_de_contingencia_no_se_abre_el_talonario', function () {
    $escenario = PosFixture::escenario();

    PermissionFixture::catalogo();

    // Un cajero con permiso de venta, pero SIN permiso de contingencia.
    $cajero = PermissionFixture::usuario(
        PermissionFixture::rol('cajero-'.uniqid(), [Permission::SalesCreate->value]),
        $escenario['store_id'],
    );

    // 1. La pantalla no se abre.
    $this->actingAs($cajero)->get('/fiscal/contingencia')->assertStatus(403);

    // 2. Y ningun acto se puede escribir.
    $this->actingAs($cajero)->postJson('/api/fiscal/contingencia', [
        'cause' => 'power_failure',
        'control_from' => 1,
        'control_to' => 500,
        'document_from' => 1,
        'document_to' => 100,
    ])->assertStatus(403);

    expect(DB::table('fiscal_contingency_forms')->count())->toBe(0);
});

test('test_el_cajero_abre_el_talonario_y_el_contador_lo_remite', function () {
    $escenario = PosFixture::escenario();

    // EL MOSTRADOR: abre el talonario y declara los documentos que uso.
    PermissionFixture::catalogo();

    $cajero = PermissionFixture::usuario(
        PermissionFixture::rol('mostrador-'.uniqid(), [
            Permission::ContingencyRead->value,
            Permission::ContingencyOpen->value,
            Permission::ContingencyRegister->value,
            Permission::ContingencyPrint->value,
        ]),
        $escenario['store_id'],
    );

    // EL CONTADOR: remite los PDF. NO abre el talonario ni declara lo que se
    // uso: eso lo vio el mostrador.
    $contador = PermissionFixture::usuario(
        PermissionFixture::rol('contador-'.uniqid(), [
            Permission::ContingencyRead->value,
            Permission::ContingencyRemit->value,
            Permission::ContingencyPrint->value,
        ]),
        $escenario['store_id'],
    );

    $talonario = talonario_por_api($this, $cajero);

    // 1. El mostrador abre y registra; el contador NO puede abrir.
    $this->actingAs($cajero)
        ->postJson('/api/fiscal/contingencia/'.$talonario['id'].'/registro', [
            'document_from' => 1,
            'document_to' => 37,
            'control_from' => 1,
            'control_to' => 37,
        ])
        ->assertOk();

    $this->actingAs($contador)->postJson('/api/fiscal/contingencia', [
        'cause' => 'power_failure',
        'control_from' => 1001,
        'control_to' => 1500,
        'document_from' => 1001,
        'document_to' => 1100,
    ])->assertStatus(403);

    // 2. Y el contador remite (al dia siguiente), que es de lo que responde.
    $this->travelTo(now()->addDay()->startOfDay()->addHours(9));

    $this->actingAs($contador)
        ->postJson('/api/fiscal/contingencia/'.$talonario['id'].'/remision', [])
        ->assertOk()
        ->assertJsonPath('status', 'remitted');

    // 3. Y el mostrador NO remite.
    $this->travelTo(now()->addDay()->startOfDay()->addHours(10));

    $this->actingAs($cajero)
        ->postJson('/api/fiscal/contingencia/'.$talonario['id'].'/remision', [])
        ->assertStatus(403);
});
