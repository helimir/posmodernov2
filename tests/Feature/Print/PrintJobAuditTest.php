<?php

use Illuminate\Support\Facades\DB;
use Tests\Fixtures\PermissionFixture;
use Tests\Fixtures\PosFixture;
use Tests\Fixtures\PrintFixture;

/**
 * F3-56 — EL REINTENTO Y LA REIMPRESION DEJAN CONSTANCIA.
 *
 * Reglas que fija:
 *
 *  - UN TRABAJO QUE SE REIMPRIME O SE REINTENTA QUEDA ESCRITO, con QUIEN lo
 *    hizo y desde DONDE: es el hueco consciente de la F2-13 (la auditoria de
 *    la impresion cubria la revocacion del agente y no cubria estas dos).
 *  - Y LA CONSTANCIA LA ESCRIBE EL BORDE (la pantalla), no el dominio: el
 *    dominio tambien reencola los trabajos cuyo lease caduca (el bombeo), y
 *    eso es una MAQUINA sin actor. La auditoria es del ACTO DE
 *    ADMINISTRACION, y ese acto vive en la pantalla.
 *  - Y LA REIMPRESION DICE CUAL TRABAJO SE REIMPRIMIO: una reimpresion sin el
 *    original no se puede revisar.
 */

/**
 * La REIMPRESION deja constancia: el trabajo nuevo, el original y quien la hizo.
 */
test('test_la_reimpresion_deja_constancia_en_la_auditoria', function () {
    $escenario = PosFixture::escenario();

    PermissionFixture::catalogo();

    $rol = PermissionFixture::rol('reimpresor-'.uniqid(), ['printing.retry', 'printing.reprint']);

    $usuario = PermissionFixture::usuarioConCaja($rol, $escenario['store_id']);

    $destino = PrintFixture::destino($escenario['store_id']);

    $originalId = PrintFixture::trabajo($escenario['store_id'], $destino['target_id'], [
        'status' => 'printed',
    ]);

    $this->actingAs($usuario)
        ->postJson('/api/print-jobs/'.$originalId.'/reimprimir')
        ->assertCreated();

    $auditoria = DB::table('audit_logs')->where('action', 'print_job.reprinted')->first();

    expect($auditoria)->not->toBeNull()
        ->and((string) $auditoria->entity_type)->toBe('print_job')
        ->and((int) $auditoria->user_id)->toBe((int) $usuario->id)
        ->and((int) $auditoria->store_id)->toBe((int) $escenario['store_id'])
        // Y dice QUE trabajo se reimprimio: una reimpresion sin el original no
        // se puede revisar.
        ->and(json_decode((string) $auditoria->context, true))
        ->toHaveKey('original_job_id', (int) $originalId);
});

/**
 * El REINTENTO deja constancia: el trabajo vuelve a la cola y queda escrito.
 */
test('test_el_reintento_deja_constancia_en_la_auditoria', function () {
    $escenario = PosFixture::escenario();

    PermissionFixture::catalogo();

    $rol = PermissionFixture::rol('reintentador-'.uniqid(), ['printing.retry', 'printing.reprint']);

    $usuario = PermissionFixture::usuarioConCaja($rol, $escenario['store_id']);

    $destino = PrintFixture::destino($escenario['store_id']);

    $fallidoId = PrintFixture::trabajo($escenario['store_id'], $destino['target_id'], [
        'status' => 'failed',
    ]);

    $this->actingAs($usuario)
        ->postJson('/api/print-jobs/'.$fallidoId.'/reintentar')
        ->assertOk();

    $auditoria = DB::table('audit_logs')->where('action', 'print_job.retried')->first();

    expect($auditoria)->not->toBeNull()
        ->and((string) $auditoria->entity_type)->toBe('print_job')
        ->and((int) $auditoria->entity_id)->toBe((int) $fallidoId)
        ->and((int) $auditoria->user_id)->toBe((int) $usuario->id)
        ->and((int) $auditoria->store_id)->toBe((int) $escenario['store_id']);
});
