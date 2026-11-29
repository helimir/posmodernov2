<?php

use Illuminate\Support\Facades\DB;
use Tests\Fixtures\PrintFixture;

/**
 * F3-10 — el REGISTRO del agente que NO pisa el token de otro.
 *
 * REGLA que fija: *el `instance_id` es la UNICA clave que puede reemplazar una
 * fila del registro; el nombre es una etiqueta y NUNCA una clave*.
 *
 * El `instance_id` es el identificador ESTABLE de la INSTALACION (migracion
 * `2026_11_20_000002_harden_print_agent_channel.php`), y por eso es lo que
 * permite reconocer un terminal REINSTALADO: si la instalacion es la misma, la
 * fila se reemplaza y el token anterior deja de valer. Eso es lo que dice el
 * research (`escpos-agente-lan.md` §7.1 y §7.3) y lo que dice la migracion.
 *
 * Lo que NO dice, y lo que hoy se hace, es que el NOMBRE sirva de clave: si
 * el `instance_id` no coincide, el registro buscaba por nombre y REEMPLAZABA la
 * fila encontrada. Dos agentes con el mismo nombre en la misma tienda se
 * pisaban, y el segundo invalidaba el token del primero SIN AUDITAR.
 *
 * Y EL CONFLICTO (research §7.1: `409 { status: 'conflict' }`): el agente que
 * ya tiene un `agent_id` y se vuelve a registrar con una instalacion que no es
 * la suya dice las dos cosas a la vez. El servidor NO decide cual de las dos
 * dice la verdad: lo dice, y no escribe nada.
 */
test('test_el_registro_no_pisa_el_token_de_otro_agente_con_el_mismo_nombre', function () {
    // El canal LAN esta apagado hasta que se valida (`config/print.php`).
    config(['print.lan_agent_enabled' => true]);

    $tienda = PrintFixture::contexto();
    $secreto = PrintFixture::secretoDeRegistro($tienda['store_id']);

    // 1. El PRIMER agente se registra: es una instalacion.
    $primero = $this->postJson('/api/print-agents/register', [
        'name' => 'Caja 1',
        'store_id' => $tienda['store_id'],
        'instance_id' => 'inst-uno',
    ], ['X-Registration-Secret' => $secreto]);

    $primero->assertCreated()->assertJsonPath('status', 'registered');

    $idPrimero = (int) $primero->json('agent_id');
    $tokenPrimero = (string) $primero->json('token');

    // 2. OTRO agente, con OTRA instalacion y el MISMO nombre. El nombre es una
    //    etiqueta: no es el mismo agente, asi que NO lo pisa.
    $segundo = $this->postJson('/api/print-agents/register', [
        'name' => 'Caja 1',
        'store_id' => $tienda['store_id'],
        'instance_id' => 'inst-dos',
    ], ['X-Registration-Secret' => $secreto]);

    $segundo->assertCreated()->assertJsonPath('status', 'registered');

    $idSegundo = (int) $segundo->json('agent_id');
    $tokenSegundo = (string) $segundo->json('token');

    // Son DOS filas: la segunda instalacion se registra AL LADO de la primera.
    expect($idSegundo)->not->toBe($idPrimero)
        ->and(DB::table('print_agents')->where('store_id', $tienda['store_id'])->count())->toBe(2)
        ->and(DB::table('print_agents')->where('id', $idSegundo)->value('instance_id'))->toBe('inst-dos')
        ->and(DB::table('print_agents')->where('id', $idPrimero)->value('instance_id'))->toBe('inst-uno');

    // 3. Y el token del PRIMERO sigue valiendo: no se invalido en silencio.
    $this->withHeaders([
        'Authorization' => 'Bearer '.$tokenPrimero,
        'X-Agent-Id' => (string) $idPrimero,
    ])->getJson('/api/print-agents/jobs?wait=0')->assertOk();

    // Y el del segundo tambien: cada agente es una caja.
    $this->withHeaders([
        'Authorization' => 'Bearer '.$tokenSegundo,
        'X-Agent-Id' => (string) $idSegundo,
    ])->getJson('/api/print-agents/jobs?wait=0')->assertOk();
});

/**
 * El REINSTALADO: la MISMA instalacion se registra otra vez.
 *
 * REGLA que fija: *la MISMA instalacion se reemplaza a si misma, y el token
 * anterior deja de valer*.
 *
 * Es el caso que el `instance_id` existe para (migracion
 * `2026_11_20_000002_harden_print_agent_channel.php`): un terminal
 * reinstalado se registra con el mismo `instance_id`, replaces la fila y mata
 * el token anterior, para que un token robado no sobreviva a la reinstalacion.
 * Y NO se crea un agente duplicado.
 */
test('test_el_registro_con_el_mismo_instance_id_reemplaza_la_fila_y_mata_el_token_anterior', function () {
    config(['print.lan_agent_enabled' => true]);

    $tienda = PrintFixture::contexto();
    $secreto = PrintFixture::secretoDeRegistro($tienda['store_id']);

    $primero = $this->postJson('/api/print-agents/register', [
        'name' => 'Caja de la tienda',
        'store_id' => $tienda['store_id'],
        'instance_id' => 'inst-uno',
    ], ['X-Registration-Secret' => $secreto]);

    $primero->assertCreated();

    $idAgente = (int) $primero->json('agent_id');
    $tokenViejo = (string) $primero->json('token');

    // La MISMA instalacion se vuelve a registrar: es el reinstalado.
    $segundo = $this->postJson('/api/print-agents/register', [
        'name' => 'Caja de la tienda',
        'store_id' => $tienda['store_id'],
        'instance_id' => 'inst-uno',
    ], ['X-Registration-Secret' => $secreto]);

    $segundo->assertCreated()
        ->assertJsonPath('agent_id', $idAgente)
        ->assertJsonPath('replaced', true);

    // NO hay un agente duplicado: una instalacion es una fila.
    expect(DB::table('print_agents')->where('store_id', $tienda['store_id'])->count())->toBe(1);

    // Y el token ANTERIOR deja de valer: no hay ventana de gracia para un
    // reinstalado.
    $this->withHeaders([
        'Authorization' => 'Bearer '.$tokenViejo,
        'X-Agent-Id' => (string) $idAgente,
    ])->getJson('/api/print-agents/jobs?wait=0')->assertUnauthorized();

    // El token NUEVO vale.
    $tokenNuevo = (string) $segundo->json('token');

    expect($tokenNuevo)->not->toBe($tokenViejo);

    $this->withHeaders([
        'Authorization' => 'Bearer '.$tokenNuevo,
        'X-Agent-Id' => (string) $idAgente,
    ])->getJson('/api/print-agents/jobs?wait=0')->assertOk();
});

/**
 * El REGISTRO queda AUDITADO.
 *
 * REGLA que fija: *el registro del agente es un hecho que se puede revisar*.
 *
 * El registro es la puerta por la que un terminal entra en la tienda, y es el
 * hecho que hace que un token MUERA (cuando la instalacion se reemplaza a si
 * misma). Sin auditoria, un token invalidado no deja rastro: nadie puede
 * revisar despues que un terminal se registro ni que el token de otro murio.
 *
 * El actor es el AGENTE (el canal del agente no tiene usuario de sesion), pero
 * la IP si es la de verdad: de donde vino el terminal.
 */
test('test_el_registro_del_agente_queda_auditado', function () {
    config(['print.lan_agent_enabled' => true]);

    $tienda = PrintFixture::contexto();
    $secreto = PrintFixture::secretoDeRegistro($tienda['store_id']);

    // 1. El agente se REGISTRA: queda escrito.
    $this->postJson('/api/print-agents/register', [
        'name' => 'Caja de la tienda',
        'store_id' => $tienda['store_id'],
        'instance_id' => 'inst-uno',
    ], ['X-Registration-Secret' => $secreto])->assertCreated();

    $auditoria = DB::table('audit_logs')
        ->where('action', 'print_agent.registered')
        ->orderByDesc('id')
        ->first();

    expect($auditoria)->not->toBeNull('El registro del agente no quedo auditado.')
        ->and((string) $auditoria->entity_type)->toBe('print_agent')
        ->and((int) $auditoria->store_id)->toBe($tienda['store_id'])
        ->and((string) $auditoria->ip_address)->not->toBe('');

    $contexto = json_decode((string) $auditoria->context, true);

    expect($contexto['instance_id'])->toBe('inst-uno')
        ->and($contexto['name'])->toBe('Caja de la tienda')
        ->and($contexto['replaced'])->toBeFalse();

    // 2. Y la instalacion se REEMPLAZA a si misma (el reinstalado): el token
    //    anterior muere, y la auditoria lo dice.
    $this->postJson('/api/print-agents/register', [
        'name' => 'Caja de la tienda',
        'store_id' => $tienda['store_id'],
        'instance_id' => 'inst-uno',
    ], ['X-Registration-Secret' => $secreto])->assertCreated();

    $auditoria = DB::table('audit_logs')
        ->where('action', 'print_agent.registered')
        ->orderByDesc('id')
        ->first();

    $contexto = json_decode((string) $auditoria->context, true);

    expect($contexto['replaced'])->toBeTrue();
});

/**
 * El CONFLICTO: el agente dice a la vez quien es y que instalacion tiene.
 *
 * REGLA que fija: *un `agent_id` que no cuadra con el `instance_id` es un
 * CONFLICTO, y un conflicto no escribe nada*.
 *
 * El research (§7.1) lo fija: `POST /api/print-agents/register` responde
 * `409 { status: 'conflict' }` cuando "agent_id ya registrado con otro
 * instance_id", y §5.3 lo explica: el servidor lo MARCA y lo MUESTRA como
 * conflicto, porque el peor caso (un token filtrado) tiene que verse, no
 * pasar en silencio.
 *
 * Aqui el conflicto viaja con el `errorMsg` de siempre (422) y con el
 * `status: 'conflict'` del research, para que el cliente .NET distinga este
 * caso de los demas errores. Y lo que NO pasa: ni se cambia la fila del
 * agente declarado, ni se emite un token, ni se pisa a nadie.
 */
test('test_el_registro_con_un_agent_id_que_no_cuadra_con_el_instance_id_es_un_conflicto', function () {
    config(['print.lan_agent_enabled' => true]);

    $tienda = PrintFixture::contexto();
    $secreto = PrintFixture::secretoDeRegistro($tienda['store_id']);

    $registro = $this->postJson('/api/print-agents/register', [
        'name' => 'Caja de la tienda',
        'store_id' => $tienda['store_id'],
        'instance_id' => 'inst-uno',
    ], ['X-Registration-Secret' => $secreto]);

    $registro->assertCreated();

    $idAgente = (int) $registro->json('agent_id');
    $token = (string) $registro->json('token');

    // El agente se vuelve a registrar diciendo que es el agente {id} pero con
    // OTRA instalacion: las dos cosas no pueden ser verdad a la vez.
    $conflicto = $this->postJson('/api/print-agents/register', [
        'name' => 'Caja de la tienda',
        'store_id' => $tienda['store_id'],
        'instance_id' => 'inst-otro',
        'agent_id' => $idAgente,
    ], ['X-Registration-Secret' => $secreto]);

    $conflicto->assertStatus(422)
        ->assertJsonPath('status', 'conflict')
        ->assertJsonStructure(['errorMsg', 'status']);

    // Y NO se escribe nada: la fila sigue siendo la que era.
    expect(DB::table('print_agents')->where('id', $idAgente)->value('instance_id'))->toBe('inst-uno')
        ->and(DB::table('print_agents')->where('store_id', $tienda['store_id'])->count())->toBe(1);

    // Y el token del agente NO se invalido: un conflicto no es una revocacion.
    $this->withHeaders([
        'Authorization' => 'Bearer '.$token,
        'X-Agent-Id' => (string) $idAgente,
    ])->getJson('/api/print-agents/jobs?wait=0')->assertOk();
});
