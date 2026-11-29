<?php

use Illuminate\Support\Facades\DB;
use Tests\Fixtures\PrintFixture;

/**
 * F3-10 — la REVOCACION tiene salida.
 *
 * REGLA que fija: *la revocacion es definitiva y la levanta un operador, pero
 * no es un callejon sin salida*.
 *
 * La revocacion es una SENTENCE: un agente revocado no habla, ni con su token
 * ni con el token anterior de la ventana de gracia, y no se puede volver a
 * registrar con su `instance_id` hasta que un operador la levante. Levantarla
 * NO resucita el token: el agente se registra otra vez y recibe uno nuevo.
 *
 * Lo que NO puede pasar es que la revocacion cierre la puerta a OTRO: como el
 * `instance_id` es la unica clave del registro y el nombre es una etiqueta, la
 * revocacion ata SOLO a la instalacion que se revoco. Una revocacion ya no es
 * un rehén de otra instalacion.
 *
 * Y LA SALIDA NO ES SOLO LA PANTALLA: la revocacion y su levantada tambien se
 * hacen desde la CONSOLA (`ops:print-agent-revocation`), con la misma
 * semantica y la misma auditoria. Asi el que revoca (incluso el agente de su
 * propio terminal) tiene una salida cuando la pantalla no llega: la aplicacion
 * caida, la sesion perdida, el contexto de tienda equivocado.
 */
test('test_la_revocacion_ata_solo_a_su_instalacion_y_no_impide_a_otra_a_registrarse', function () {
    config(['print.lan_agent_enabled' => true]);

    $tienda = PrintFixture::contexto();
    $secreto = PrintFixture::secretoDeRegistro($tienda['store_id']);

    // 1. Un agente con un nombre.
    $registro = $this->postJson('/api/print-agents/register', [
        'name' => 'Caja 1',
        'store_id' => $tienda['store_id'],
        'instance_id' => 'inst-uno',
    ], ['X-Registration-Secret' => $secreto]);

    $registro->assertCreated();

    $idAgente = (int) $registro->json('agent_id');

    // 2. Se revoca.
    $this->artisan('ops:print-agent-revocation', [
        'store' => $tienda['store_id'],
        'agent' => $idAgente,
    ])->assertSuccessful();

    expect(DB::table('print_agents')->where('id', $idAgente)->value('revoked_at'))->not->toBeNull();

    // 3. OTRA instalacion con el MISMO nombre se registra igual: la revocacion
    //    ata a SU instalacion, no a un nombre.
    $otro = $this->postJson('/api/print-agents/register', [
        'name' => 'Caja 1',
        'store_id' => $tienda['store_id'],
        'instance_id' => 'inst-dos',
    ], ['X-Registration-Secret' => $secreto]);

    $otro->assertCreated();

    expect((int) $otro->json('agent_id'))->not->toBe($idAgente);

    // 4. Y la revocacion del primero SIGUE en pie: la fila no se toco.
    expect(DB::table('print_agents')->where('id', $idAgente)->value('revoked_at'))->not->toBeNull();
});

/**
 * La revocacion y su levantada se hacen tambien desde la CONSOLA.
 *
 * REGLA que fija: *la salida de la revocacion no depende de la pantalla*.
 *
 * La pantalla de agentes es la puerta de la revocacion, pero no la UNICA: el
 * comando `ops:print-agent-revocation` hace lo mismo, con la misma
 * semantica (el token NO resucita) y la misma auditoria (con el sistema como
 * actor, porque no hay sesion).
 */
test('test_la_revocacion_se_puede_levantar_desde_la_consola_y_queda_auditada', function () {
    $tienda = PrintFixture::contexto();

    $agente = PrintFixture::agente($tienda['store_id']);

    // 1. La consola REVOCA.
    $this->artisan('ops:print-agent-revocation', [
        'store' => $tienda['store_id'],
        'agent' => $agente['agent_id'],
    ])->assertSuccessful();

    $fila = DB::table('print_agents')->where('id', $agente['agent_id'])->first();

    expect($fila->revoked_at)->not->toBeNull()
        ->and((bool) $fila->is_active)->toBeFalse();

    // 2. Y la revocacion QUEDA AUDITADA, con el sistema como actor.
    $auditoria = DB::table('audit_logs')
        ->where('action', 'print_agent.revoked')
        ->orderByDesc('id')
        ->first();

    expect($auditoria)->not->toBeNull('La revocacion no quedo auditada.')
        ->and((string) $auditoria->entity_type)->toBe('print_agent')
        ->and((int) $auditoria->entity_id)->toBe($agente['agent_id']);

    // 3. Y la consola la LEVANTA.
    $this->artisan('ops:print-agent-revocation', [
        'store' => $tienda['store_id'],
        'agent' => $agente['agent_id'],
        '--lift' => true,
    ])->assertSuccessful();

    $fila = DB::table('print_agents')->where('id', $agente['agent_id'])->first();

    expect($fila->revoked_at)->toBeNull()
        ->and((bool) $fila->is_active)->toBeTrue();

    // 4. Y la levantada tambien queda auditada.
    $auditoria = DB::table('audit_logs')
        ->where('action', 'print_agent.restored')
        ->orderByDesc('id')
        ->first();

    expect($auditoria)->not->toBeNull('La levantada no quedo auditada.')
        ->and((int) $auditoria->entity_id)->toBe($agente['agent_id']);
});

/**
 * El agente revocado VUELVE SOLO cuando la revocacion se levanta.
 *
 * REGLA que fija: *levantar la revocacion devuelve al agente, con un token
 * NUEVO*.
 *
 * Mientras la revocacion stands, el agente no habla y no se puede volver a
 * registrar: la revocacion es definitiva. En cuanto un operador la levanta, el
 * agente se registra otra vez (con su `instance_id`, que ya conoce) y recibe un
 * token NUEVO: el anterior NO resucita.
 */
test('test_el_agente_revocado_vuelve_solo_cuando_la_revocacion_se_levanta', function () {
    config(['print.lan_agent_enabled' => true]);

    $tienda = PrintFixture::contexto();
    $secreto = PrintFixture::secretoDeRegistro($tienda['store_id']);

    // 1. El agente se registra.
    $registro = $this->postJson('/api/print-agents/register', [
        'name' => 'Caja de la tienda',
        'store_id' => $tienda['store_id'],
        'instance_id' => 'inst-uno',
    ], ['X-Registration-Secret' => $secreto]);

    $registro->assertCreated();

    $idAgente = (int) $registro->json('agent_id');
    $tokenViejo = (string) $registro->json('token');

    $cabeceras = [
        'Authorization' => 'Bearer '.$tokenViejo,
        'X-Agent-Id' => (string) $idAgente,
    ];

    // 2. Se revoca: el agente deja de hablar.
    $this->artisan('ops:print-agent-revocation', [
        'store' => $tienda['store_id'],
        'agent' => $idAgente,
    ])->assertSuccessful();

    $this->withHeaders($cabeceras)->getJson('/api/print-agents/jobs?wait=0')->assertUnauthorized();

    // 3. Y NO se puede volver a registrar mientras la revocacion stands.
    $this->postJson('/api/print-agents/register', [
        'name' => 'Caja de la tienda',
        'store_id' => $tienda['store_id'],
        'instance_id' => 'inst-uno',
    ], ['X-Registration-Secret' => $secreto])->assertStatus(403);

    // 4. La revocacion se levanta.
    $this->artisan('ops:print-agent-revocation', [
        'store' => $tienda['store_id'],
        'agent' => $idAgente,
        '--lift' => true,
    ])->assertSuccessful();

    // 5. Y el agente VUELVE SOLO: se registra y recibe un token NUEVO.
    $vuelta = $this->postJson('/api/print-agents/register', [
        'name' => 'Caja de la tienda',
        'store_id' => $tienda['store_id'],
        'instance_id' => 'inst-uno',
    ], ['X-Registration-Secret' => $secreto]);

    $vuelta->assertCreated()->assertJsonPath('agent_id', $idAgente);

    $tokenNuevo = (string) $vuelta->json('token');

    expect($tokenNuevo)->not->toBe($tokenViejo)->not->toBe('');

    // El token ANTERIOR sigue muerto: levantar la revocacion no lo resucita.
    $this->withHeaders($cabeceras)->getJson('/api/print-agents/jobs?wait=0')->assertUnauthorized();

    // Y el nuevo vale.
    $this->withHeaders([
        'Authorization' => 'Bearer '.$tokenNuevo,
        'X-Agent-Id' => (string) $idAgente,
    ])->getJson('/api/print-agents/jobs?wait=0')->assertOk();
});
