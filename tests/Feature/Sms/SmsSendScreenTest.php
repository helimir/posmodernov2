<?php

use App\Domain\Auth\Enums\Permission;
use Database\Seeders\MessageTemplateSeeder;
use Database\Seeders\SmsProviderSeeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Fixtures\CreditFixture;
use Tests\Fixtures\PermissionFixture;

/**
 * F3-79-j — LA PANTALLA DEL ENVIO: a quien, con que plantilla y cuando.
 *
 * REGLA que fija este fichero: *la pantalla ensena lo que hace falta para
 * mandar* (los clientes con su numero ✗, las plantillas con su texto ✗ y los
 * transportes ✗) ✗, y **no manda nada**: encolar es lo que hace el servidor ✗.
 *
 * Y SOLO LOS CLIENTES CON MOVIL: un cliente sin numero no puede recibir un
 * SMS ✗, y ofrecerlo es ofrecer una opcion que falla ✗.
 */
beforeEach(function () {
    $this->seed(MessageTemplateSeeder::class);
    $this->seed(SmsProviderSeeder::class);

    $this->tiendaId = (int) CreditFixture::store();
    $this->clienteId = (int) CreditFixture::customer($this->tiendaId, 'Cliente del SMS');
});

/**
 * LA PANTALLA ENSEÑA LOS TRES CATALOGOS QUE NECESITA.
 */
test('test_la_pantalla_muestra_los_clientes_las_plantillas_y_los_transportes', function () {
    PermissionFixture::catalogo();

    $rol = PermissionFixture::rol('sms-'.uniqid(), [Permission::SmsSend->value]);
    $usuario = PermissionFixture::usuario($rol, $this->tiendaId);

    DB::table('customers')->where('id', $this->clienteId)->update(['mobile' => '+584121234567']);

    $this->actingAs($usuario)->get('/sms/enviar')
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('sms/send')
            ->has('customers')
            ->has('templates')
            ->has('transports')
            ->where('templates', fn (Collection $plantillas): bool => collect($plantillas)
                ->firstWhere('tag_name', 'birthday_greeting')['body'] !== '')
            ->where('customers', fn (Collection $clientes): bool => collect($clientes)
                ->firstWhere('id', $this->clienteId)['mobile'] === '+584121234567')
        );
});

/**
 * Y UN CLIENTE SIN NUMERO NO SE OFRECE: no puede recibir un SMS.
 */
test('test_un_cliente_sin_numero_no_se_ofrece', function () {
    PermissionFixture::catalogo();

    $rol = PermissionFixture::rol('sms-'.uniqid(), [Permission::SmsSend->value]);
    $usuario = PermissionFixture::usuario($rol, $this->tiendaId);

    DB::table('customers')->where('id', $this->clienteId)->update(['mobile' => null]);

    $this->actingAs($usuario)->get('/sms/enviar')
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('customers', fn (Collection $clientes): bool => collect($clientes)
                ->firstWhere('id', $this->clienteId) === null)
        );
});

/**
 * Y SIN EL PERMISO NO SE ABRE: la pantalla del envio es de quien manda.
 */
test('test_sin_el_permiso_no_se_abre_la_pantalla_del_envio', function () {
    PermissionFixture::catalogo();

    $rol = PermissionFixture::rol('sms-'.uniqid(), []);
    $usuario = PermissionFixture::usuario($rol, $this->tiendaId);

    $this->actingAs($usuario)->get('/sms/enviar')->assertForbidden();
});
