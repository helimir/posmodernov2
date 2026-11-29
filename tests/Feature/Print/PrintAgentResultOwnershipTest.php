<?php

use App\Print\PrintJobStateMachine;
use Illuminate\Support\Facades\DB;
use Tests\Fixtures\PrintFixture;

/**
 * F3-10 — la IDEMPOTENCIA del resultado segun DE QUIEN es el trabajo.
 *
 * REGLA que fija: *el resultado se juzga por la PROPIEDAD del trabajo, y la
 * custodia se demuestra con los bytes*.
 *
 * La idempotencia NO depende del estado del trabajo: dependia, y por eso un
 * `result` REENViado (el agente ya imprimio y lo vuelve a mandar tras un lease
 * vencido) caia en 422. El agente que SI imprimio el papel se llevaba un error.
 *
 * El criterio es DE QUIEN ES EL TRABAJO:
 *
 *  - el trabajo TERMINADO (`printed`/`failed`) es un no-op: el agente que ya
 *    informo recibe el estado actual y nada mas;
 *  - el trabajo que lo tiene OTRO agente no se acepta (422): el resultado de
 *    un tercero no es el resultado de nadie;
 *  - el trabajo de este agente se aplica por la MAQUINA DE ESTADOS, que es la
 *    unica via por la que un trabajo cambia de estado;
 *  - el trabajo que NO tiene nadie (su lease se vencio y el barrido lo
 *    devolvio a la cola) lo puede cerrar el agente que lo imprimio, SI
 *    demuestra la custodia con el hash de los bytes: solo el agente que recibio
 *    el trabajo conoce ese hash.
 *
 * Y EL CONTRACTO: el `payload_sha256` pasa a ser OBLIGATORIO en el `result`.
 * Ya estaba en el cuerpo del research (§7.1) y en el codigo, pero era
 * opcional: sin el, el servidor no puede distinguir "el agente que imprimio" de
 * "un agente cualquiera de la tienda". El cliente .NET todavia no existe, y
 * endurecer el contrato ahora es mas barato que endurecerlo despues.
 */
test('test_el_resultado_reenviado_tras_un_lease_vencido_no_es_un_error_para_el_agente_que_imprimio', function () {
    config(['print.lan_agent_enabled' => true]);

    $tienda = PrintFixture::contexto();
    $agente = PrintFixture::agente($tienda['store_id']);

    $trabajo = PrintFixture::trabajo($tienda['store_id'], $tienda['target_id']);

    $maquina = app(PrintJobStateMachine::class);

    // 1. El agente TOMA el trabajo.
    $maquina->claim($trabajo, $agente['agent_id'], 60);

    // 2. El lease se vencio y el barrido lo devuelve a la cola: el trabajo
    //    PIERDE su dueno (la propiedad la pierde el lease, no el estado).
    DB::table('print_jobs')->where('id', $trabajo)->update(['lease_expires_at' => now()->subSecond()]);
    $maquina->releaseExpiredLeases($tienda['store_id']);

    $trasElBarrido = DB::table('print_jobs')->where('id', $trabajo)->first();

    expect($trasElBarrido->status)->toBe('queued')
        ->and($trasElBarrido->agent_id)->toBeNull();

    // 3. El agente que SI imprimio reenvia su resultado: NO es un error.
    $sha = (string) DB::table('print_jobs')->where('id', $trabajo)->value('payload_sha256');

    $this->withHeaders([
        'Authorization' => 'Bearer '.$agente['token'],
        'X-Agent-Id' => (string) $agente['agent_id'],
    ])->postJson('/api/print-jobs/'.$trabajo.'/result', [
        'status' => 'printed',
        'payload_sha256' => $sha,
    ])->assertOk()->assertJsonPath('status', 'ok');

    // 4. Y el trabajo queda CERRADO como impreso: el papel ya salio, y
    //    dejarlo en la cola seria imprimirlo otra vez.
    expect(DB::table('print_jobs')->where('id', $trabajo)->value('status'))->toBe('printed');
});

/**
 * El resultado de un trabajo que lo tiene OTRO agente no se acepta.
 *
 * REGLA que fija: *el resultado de un tercero no es el resultado de nadie*.
 *
 * El trabajo lo tiene el otro agente: este no puede cerrar el trabajo de otro
 * (ni decir que salio, ni decir que fallo). Y el error es claro, porque el
 * agente que lo recibe tiene que saber que|reporto a un trabajo que ya no
 * era suyo.
 */
test('test_el_resultado_de_un_trabajo_que_lo_tiene_otro_agente_es_un_error', function () {
    config(['print.lan_agent_enabled' => true]);

    $tienda = PrintFixture::contexto();

    $primero = PrintFixture::agente($tienda['store_id'], 'Caja uno');
    $segundo = PrintFixture::agente($tienda['store_id'], 'Caja dos');

    $trabajo = PrintFixture::trabajo($tienda['store_id'], $tienda['target_id']);

    // El trabajo lo tiene el PRIMERO.
    app(PrintJobStateMachine::class)->claim($trabajo, $primero['agent_id'], 60);

    $sha = (string) DB::table('print_jobs')->where('id', $trabajo)->value('payload_sha256');

    // El SEGUNDO informa: no es suyo.
    $this->withHeaders([
        'Authorization' => 'Bearer '.$segundo['token'],
        'X-Agent-Id' => (string) $segundo['agent_id'],
    ])->postJson('/api/print-jobs/'.$trabajo.'/result', [
        'status' => 'printed',
        'payload_sha256' => $sha,
    ])->assertStatus(422)->assertJsonStructure(['errorMsg']);

    // Y el trabajo sigue como estaba: no lo cerro un tercero.
    expect(DB::table('print_jobs')->where('id', $trabajo)->value('status'))->toBe('claimed')
        ->and((int) DB::table('print_jobs')->where('id', $trabajo)->value('agent_id'))->toBe($primero['agent_id']);
});

/**
 * El resultado de un trabajo que el agente NO tiene sigue siendo un error.
 *
 * REGLA que fija: *un trabajo que el agente no tiene no se puede cerrar*.
 *
 * Un trabajo encolado que NADIE ha tomado no es de nadie: un agente que no
 * lo recibio no puede cerrar su resultado. Y no puede ni demostrar la
 * custodia: no conoce el hash de unos bytes que nunca le dieron.
 */
test('test_el_resultado_de_un_trabajo_que_el_agente_no_tiene_es_un_error', function () {
    config(['print.lan_agent_enabled' => true]);

    $tienda = PrintFixture::contexto();
    $agente = PrintFixture::agente($tienda['store_id']);

    // Un trabajo encolado que NADIE ha tomado.
    $trabajo = PrintFixture::trabajo($tienda['store_id'], $tienda['target_id']);

    // Sin hash: no hay custodia.
    $this->withHeaders([
        'Authorization' => 'Bearer '.$agente['token'],
        'X-Agent-Id' => (string) $agente['agent_id'],
    ])->postJson('/api/print-jobs/'.$trabajo.'/result', [
        'status' => 'printed',
    ])->assertStatus(422)->assertJsonStructure(['errorMsg']);

    // Con un hash que NO es el del trabajo: la custodia es falsa.
    $this->withHeaders([
        'Authorization' => 'Bearer '.$agente['token'],
        'X-Agent-Id' => (string) $agente['agent_id'],
    ])->postJson('/api/print-jobs/'.$trabajo.'/result', [
        'status' => 'printed',
        'payload_sha256' => hash('sha256', 'unos bytes que no son los del trabajo'),
    ])->assertStatus(422)->assertJsonStructure(['errorMsg']);

    // Y el trabajo sigue en la cola: nadie lo cerro.
    expect(DB::table('print_jobs')->where('id', $trabajo)->value('status'))->toBe('queued');
});

/**
 * El hash de los bytes es OBLIGATORIO, y tiene que ser el del trabajo.
 *
 * REGLA que fija: *el agente declara el hash de lo que escribio, y el
 * servidor lo comprueba contra el hash del trabajo*.
 *
 * El hash ya era parte del contrato (research §7.1) y del codigo, pero
 * OPCIONAL: sin el, el servidor aceptaba el resultado de un agente que no
 * tenia el trabajo. Ahora es obligatorio: es la prueba de custodia, y sin
 * custodia no hay resultado.
 */
test('test_el_resultado_exige_el_hash_de_los_bytes_que_escribio_el_agente', function () {
    config(['print.lan_agent_enabled' => true]);

    $tienda = PrintFixture::contexto();
    $agente = PrintFixture::agente($tienda['store_id']);

    $trabajo = PrintFixture::trabajo($tienda['store_id'], $tienda['target_id']);

    // El agente TOMA el trabajo: el trabajo es suyo.
    app(PrintJobStateMachine::class)->claim($trabajo, $agente['agent_id'], 60);

    // 1. SIN hash: no se acepta.
    $this->withHeaders([
        'Authorization' => 'Bearer '.$agente['token'],
        'X-Agent-Id' => (string) $agente['agent_id'],
    ])->postJson('/api/print-jobs/'.$trabajo.'/result', [
        'status' => 'printed',
    ])->assertStatus(422)->assertJsonStructure(['errorMsg']);

    // 2. Con un hash que NO es el del trabajo: tampoco.
    $this->withHeaders([
        'Authorization' => 'Bearer '.$agente['token'],
        'X-Agent-Id' => (string) $agente['agent_id'],
    ])->postJson('/api/print-jobs/'.$trabajo.'/result', [
        'status' => 'printed',
        'payload_sha256' => hash('sha256', 'otros bytes'),
    ])->assertStatus(422)->assertJsonStructure(['errorMsg']);

    // 3. Con el hash DEL trabajo: se acepta.
    $sha = (string) DB::table('print_jobs')->where('id', $trabajo)->value('payload_sha256');

    $this->withHeaders([
        'Authorization' => 'Bearer '.$agente['token'],
        'X-Agent-Id' => (string) $agente['agent_id'],
    ])->postJson('/api/print-jobs/'.$trabajo.'/result', [
        'status' => 'printed',
        'payload_sha256' => $sha,
    ])->assertOk()->assertJsonPath('job_status', 'printed');

    expect(DB::table('print_jobs')->where('id', $trabajo)->value('status'))->toBe('printed');
});

/**
 * El resultado REPETIDO de un trabajo ya terminado es un no-op.
 *
 * REGLA que fija: *un resultado repetido no cambia nada y no es un error*.
 *
 * El agente puede perder la respuesta y reenviar el resultado sin miedo
 * (research §5.4): el reenvio de un trabajo ya impreso devuelve el estado
 * actual y no toca la fila.
 */
test('test_el_resultado_repetido_de_un_trabajo_terminado_no_cambia_nada', function () {
    config(['print.lan_agent_enabled' => true]);

    $tienda = PrintFixture::contexto();
    $agente = PrintFixture::agente($tienda['store_id']);

    $trabajo = PrintFixture::trabajo($tienda['store_id'], $tienda['target_id']);

    app(PrintJobStateMachine::class)->claim($trabajo, $agente['agent_id'], 60);

    $sha = (string) DB::table('print_jobs')->where('id', $trabajo)->value('payload_sha256');

    $cabeceras = [
        'Authorization' => 'Bearer '.$agente['token'],
        'X-Agent-Id' => (string) $agente['agent_id'],
    ];

    $this->withHeaders($cabeceras)
        ->postJson('/api/print-jobs/'.$trabajo.'/result', [
            'status' => 'printed',
            'payload_sha256' => $sha,
        ])->assertOk()->assertJsonPath('job_status', 'printed');

    // El REENVIO: el mismo resultado, otra vez. Y un resultado CONTRARIO
    // tambien: el trabajo ya esta, no se toca.
    $this->withHeaders($cabeceras)
        ->postJson('/api/print-jobs/'.$trabajo.'/result', [
            'status' => 'failed',
            'payload_sha256' => $sha,
            'error' => 'Este resultado repetido no debe cambiar nada',
        ])->assertOk()->assertJsonPath('job_status', 'printed');

    expect(DB::table('print_jobs')->where('id', $trabajo)->value('status'))->toBe('printed');
});
