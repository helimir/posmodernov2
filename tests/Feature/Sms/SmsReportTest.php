<?php

use App\Domain\Auth\Enums\Permission;
use App\Domain\Sms\SmsStatus;
use Database\Seeders\MessageTemplateSeeder;
use Database\Seeders\SmsProviderSeeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Fixtures\CreditFixture;
use Tests\Fixtures\PermissionFixture;

/**
 * F3-79-k — EL INFORME DE LAS ENTREGAS Y EL REENVIO.
 *
 * REGLA que fija este fichero: *el informe trae TODOS los mensajes* (los que
 * salieron ✗, los que fallaron ✗, los muertos ✗ y los que aun no han salido ✗)
 * ✗: un envio que salio es un HECHO ✗, y uno que fallo sin verse ✗ es un
 * envio que se pierde en silencio ✗ ✗.
 *
 * Y EL REENVIO ES UN ACTO HUMANO ✗: solo se reenvia lo que fallo o se agoto ✗,
 * y el que lo pide sabe por que ✗ ✗.
 */
beforeEach(function () {
    $this->seed(MessageTemplateSeeder::class);
    $this->seed(SmsProviderSeeder::class);

    $this->tiendaId = (int) CreditFixture::store();
});

/**
 * Un mensaje encolado, con el estado que se le quiera dar.
 */
function mensaje_de_la_tienda(int $tiendaId, string $estado, string $respuesta = ''): int
{
    // Y EL ESQUEMA LO EXIGE: lo resuelto dice SIEMPRE lo que respondio el
    // transporte (el `CHECK` de un solo desenlace ✗).
    if ($respuesta === '' && in_array($estado, [
        SmsStatus::Sent->value,
        SmsStatus::Failed->value,
        SmsStatus::Dead->value,
    ], true)) {
        $respuesta = 'Lo que respondio el transporte.';
    }

    return (int) DB::table('sms_messages')->insertGetId([
        'store_id' => $tiendaId,
        'mobile_number' => '+584121234567',
        'recipient_name' => 'Ana',
        'body' => 'Le recordamos su saldo.',
        'status' => $estado,
        'attempts' => 1,
        'response' => $respuesta === '' ? null : $respuesta,
        'sent_at' => $estado === SmsStatus::Sent->value ? now() : null,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

/**
 * EL INFORME TRAE TODOS LOS MENSAJES, con su estado y lo que respondio el
 * transporte.
 */
test('test_el_informe_trae_los_mensajes_con_su_estado_y_su_motivo', function () {
    PermissionFixture::catalogo();

    $rol = PermissionFixture::rol('sms-'.uniqid(), [Permission::SmsRead->value]);
    $usuario = PermissionFixture::usuario($rol, $this->tiendaId);

    $enviado = mensaje_de_la_tienda($this->tiendaId, SmsStatus::Sent->value, 'SM1234567890');
    $fallido = mensaje_de_la_tienda($this->tiendaId, SmsStatus::Failed->value, 'El transporte rechazo el numero.');

    $this->actingAs($usuario)->get('/sms/mensajes')
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('sms/messages')
            ->has('messages', 2)
            ->has('statuses', 5)
            ->where('messages', fn (Collection $mensajes): bool => collect($mensajes)
                ->firstWhere('id', $enviado)['response'] === 'SM1234567890'
                && collect($mensajes)->firstWhere('id', $fallido)['attempts'] === 1)
        );
});

/**
 * Y EL FILTRO ES POR ESTADO: uno que no existe no filtra.
 */
test('test_el_informe_filtra_por_estado', function () {
    PermissionFixture::catalogo();

    $rol = PermissionFixture::rol('sms-'.uniqid(), [Permission::SmsRead->value]);
    $usuario = PermissionFixture::usuario($rol, $this->tiendaId);

    mensaje_de_la_tienda($this->tiendaId, SmsStatus::Sent->value);
    mensaje_de_la_tienda($this->tiendaId, SmsStatus::Failed->value);

    $this->actingAs($usuario)->get('/sms/mensajes?status=failed')
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->has('messages', 1)
            ->where('filter', 'failed')
        );
});

/**
 * EL REENVIO DEVUELVE A LA COLA LO QUE FALLO, Y NO TOCA LO QUE SALIO.
 *
 * REGLA que fija: *un mensaje enviado es un HECHO y no se manda otra vez*.
 */
test('test_el_reenvio_devuelve_a_la_cola_lo_que_fallo_y_no_toca_lo_que_salio', function () {
    PermissionFixture::catalogo();

    $rol = PermissionFixture::rol('sms-'.uniqid(), [Permission::SmsSend->value]);
    $usuario = PermissionFixture::usuario($rol, $this->tiendaId);

    $fallido = mensaje_de_la_tienda($this->tiendaId, SmsStatus::Failed->value, 'El transporte rechazo el numero.');
    $enviado = mensaje_de_la_tienda($this->tiendaId, SmsStatus::Sent->value, 'SM1234567890');

    $this->actingAs($usuario)
        ->postJson("/api/sms/mensajes/{$fallido}/reenvio", [])
        ->assertOk();

    expect((string) DB::table('sms_messages')->where('id', $fallido)->value('status'))
        ->toBe(SmsStatus::Pending->value);

    // Y EL QUE YA SALIO NO SE MANDA OTRA VEZ.
    $this->actingAs($usuario)
        ->postJson("/api/sms/mensajes/{$enviado}/reenvio", [])
        ->assertStatus(422);

    expect((string) DB::table('sms_messages')->where('id', $enviado)->value('status'))
        ->toBe(SmsStatus::Sent->value);
});

/**
 * Y SIN EL PERMISO NO SE ABRE EL INFORME NI SE REENVIA.
 */
test('test_sin_el_permiso_no_se_abre_el_informe_ni_se_reenvia', function () {
    PermissionFixture::catalogo();

    $rol = PermissionFixture::rol('sms-'.uniqid(), []);
    $usuario = PermissionFixture::usuario($rol, $this->tiendaId);

    $fallido = mensaje_de_la_tienda($this->tiendaId, SmsStatus::Failed->value);

    $this->actingAs($usuario)->get('/sms/mensajes')->assertForbidden();

    $this->actingAs($usuario)
        ->postJson("/api/sms/mensajes/{$fallido}/reenvio", [])
        ->assertForbidden();

    expect((string) DB::table('sms_messages')->where('id', $fallido)->value('status'))
        ->toBe(SmsStatus::Failed->value);
});
