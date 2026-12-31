<?php

use App\Domain\Auth\Enums\Permission;
use App\Domain\Sms\SmsStatus;
use Database\Seeders\MessageTemplateSeeder;
use Database\Seeders\SmsProviderSeeder;
use Illuminate\Support\Facades\DB;
use Tests\Fixtures\CreditFixture;
use Tests\Fixtures\PermissionFixture;

/**
 * F3-79-i — LA PUERTA DEL ENVIO: componer el texto y encolarlo.
 *
 * REGLA que fija este fichero: *encolar NO es enviar*. La pantalla no espera
 * al transporte: escribe la fila y sigue, y el trabajo de la cola la manda.
 *
 * Y EL DINERO NO SE MUEVE: un SMS no es una venta (no hay factura, ni
 * documento fiscal, ni stock, ni se toca la caja). Y por eso tiene su propio
 * permiso (`sms.send`) y no el de la caja.
 *
 * Y EL TEXTO SE COMPONE CON LOS DATOS DE QUIEN LO RECIBE: el nombre y el
 * numero son de la persona, y lo demas (el texto libre de una campana) lo dice
 * la peticion. Y si a la plantilla le falta un dato, NO sale: el mensaje sale
 * entero o no sale.
 */
beforeEach(function () {
    $this->seed(MessageTemplateSeeder::class);
    $this->seed(SmsProviderSeeder::class);

    $this->tiendaId = (int) CreditFixture::store();
    $this->clienteId = (int) CreditFixture::customer($this->tiendaId, 'Cliente del SMS');
});

/**
 * Enviar encola el mensaje con su texto compuesto.
 *
 * REGLA que fija: *el texto va compuesto y en `pending`*, y el transporte no
 * se ha enterado de nada.
 */
test('test_enviar_encola_el_mensaje_con_su_texto_compuesto', function () {
    PermissionFixture::catalogo();

    $rol = PermissionFixture::rol('sms-'.uniqid(), [Permission::SmsSend->value]);
    $usuario = PermissionFixture::usuario($rol, $this->tiendaId);

    DB::table('customers')->where('id', $this->clienteId)->update(['mobile' => '+584121234567']);

    $this->actingAs($usuario)
        ->postJson('/api/sms/envios', [
            'customer_id' => $this->clienteId,
            'template' => 'birthday_greeting',
        ])
        ->assertCreated();

    $mensaje = DB::table('sms_messages')->orderByDesc('id')->first();

    expect((string) $mensaje->status)->toBe(SmsStatus::Pending->value)
        ->and((string) $mensaje->mobile_number)->toBe('+584121234567')
        ->and((string) $mensaje->body)->toContain('Cliente del SMS')
        ->and((string) $mensaje->body)->not->toContain('{{');
});

/**
 * Y LA PLANTILLA DICE QUE DATO LE FALTA: el mensaje sale entero o no sale.
 */
test('test_una_plantilla_con_un_dato_que_falta_no_sale', function () {
    PermissionFixture::catalogo();

    $rol = PermissionFixture::rol('sms-'.uniqid(), [Permission::SmsSend->value]);
    $usuario = PermissionFixture::usuario($rol, $this->tiendaId);

    DB::table('customers')->where('id', $this->clienteId)->update(['mobile' => '+584121234567']);

    $antes = DB::table('sms_messages')->count();

    $this->actingAs($usuario)
        ->postJson('/api/sms/envios', [
            'customer_id' => $this->clienteId,
            'template' => 'invoice_reminder',
        ])
        ->assertStatus(422);

    expect(DB::table('sms_messages')->count())->toBe($antes);
});

/**
 * Y UN CLIENTE QUE NO ES DE ESTA TIENDA NO RECIBE NADA.
 */
test('test_un_cliente_que_no_es_de_esta_tienda_no_recibe_nada', function () {
    PermissionFixture::catalogo();

    $rol = PermissionFixture::rol('sms-'.uniqid(), [Permission::SmsSend->value]);
    $usuario = PermissionFixture::usuario($rol, $this->tiendaId);

    $antes = DB::table('sms_messages')->count();

    $this->actingAs($usuario)
        ->postJson('/api/sms/envios', [
            'customer_id' => 999999,
            'template' => 'birthday_greeting',
        ])
        ->assertStatus(422);

    expect(DB::table('sms_messages')->count())->toBe($antes);
});

/**
 * Y SIN EL PERMISO NO SE MANDA NADA.
 */
test('test_sin_el_permiso_no_se_manda_nada', function () {
    PermissionFixture::catalogo();

    $rol = PermissionFixture::rol('sms-'.uniqid(), []);
    $usuario = PermissionFixture::usuario($rol, $this->tiendaId);

    $antes = DB::table('sms_messages')->count();

    $this->actingAs($usuario)
        ->postJson('/api/sms/envios', [
            'customer_id' => $this->clienteId,
            'template' => 'birthday_greeting',
        ])
        ->assertForbidden();

    expect(DB::table('sms_messages')->count())->toBe($antes);
});
