<?php

use App\Domain\Auth\Enums\Permission;
use Database\Seeders\SmsProviderSeeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Fixtures\CreditFixture;
use Tests\Fixtures\PermissionFixture;

/**
 * F3-79-g — LA PANTALLA DE LOS TRANSPORTES DEL SMS.
 *
 * REGLA que fija este fichero: *la pantalla dice que canales hay, cuales estan
 * encendidos y que variables de entorno necesita cada uno*.
 *
 * Y NINGUN SECRETO EN PANTALLA: el prefijo dice de donde sale el secreto, y
 * las banderas dicen si esta puesto. Un secreto en una pantalla es un secreto
 * en un log.
 *
 * Y EL PERMISO va EN LA RUTA: `sms.read` para VER el catalogo y `sms.update`
 * para ENCENDER un transporte (que no es lo mismo: mirar no es encender).
 */
beforeEach(function () {
    $this->seed(SmsProviderSeeder::class);

    $this->tiendaId = (int) CreditFixture::store();
});

/**
 * La pantalla MUESTRA los transportes con su estado y sus credenciales.
 */
test('test_la_pantalla_muestra_los_transportes_con_su_estado_y_sus_credenciales', function () {
    PermissionFixture::catalogo();

    $rol = PermissionFixture::rol('sms-'.uniqid(), [Permission::SmsRead->value]);
    $usuario = PermissionFixture::usuario($rol, $this->tiendaId);

    $this->actingAs($usuario)->get('/sms/transportes')
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('sms/transports')
            ->has('transports', 2)
            ->where('transports', function (Collection $transportes): bool {
                $local = collect($transportes)->firstWhere('code', 'local');
                $twilio = collect($transportes)->firstWhere('code', 'twilio');

                return $local['status'] === true
                    && $local['has_implementation'] === true
                    && $local['credential_env_prefix'] === null
                    && $local['credentials'] === []
                    && $twilio['status'] === true
                    && $twilio['has_implementation'] === true
                    && $twilio['credential_env_prefix'] === 'TWILIO';
            })
        );
});

/**
 * Y LOS SECRETOS NO SE VEN: solo el prefijo y si la variable esta puesta.
 */
test('test_la_pantalla_no_muestra_el_valor_de_ninguna_credencial', function () {
    PermissionFixture::catalogo();

    $rol = PermissionFixture::rol('sms-'.uniqid(), [Permission::SmsRead->value]);
    $usuario = PermissionFixture::usuario($rol, $this->tiendaId);

    $this->actingAs($usuario)->get('/sms/transportes')
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('transports', function (Collection $transportes): bool {
                foreach ($transportes as $transporte) {
                    // Lo que viaja es el NOMBRE de la variable y un SI o un NO:
                    // ningun valor.
                    foreach ($transporte['credentials'] as $variable => $puesta) {
                        if (! is_bool($puesta) || $variable === '') {
                            return false;
                        }
                    }
                }

                return true;
            })
        );
});

/**
 * Y EL INTERRUPTOR SE MUEVE CON SU PERMISO.
 */
test('test_el_interruptor_de_un_transporte_se_mueve_con_su_permiso', function () {
    PermissionFixture::catalogo();

    $rol = PermissionFixture::rol('sms-'.uniqid(), [
        Permission::SmsRead->value,
        Permission::SmsUpdate->value,
    ]);
    $usuario = PermissionFixture::usuario($rol, $this->tiendaId);

    $twilio = (int) DB::table('sms_providers')->where('code', 'twilio')->value('id');

    $this->actingAs($usuario)
        ->putJson("/api/sms/transportes/{$twilio}", ['status' => false])
        ->assertOk();

    expect((bool) DB::table('sms_providers')->where('id', $twilio)->value('status'))->toBeFalse();

    // Y A LA INTRESA, EL INTERRUPTOR VUELVE A ENCENDERSE.
    $this->actingAs($usuario)
        ->putJson("/api/sms/transportes/{$twilio}", ['status' => true])
        ->assertOk();

    expect((bool) DB::table('sms_providers')->where('id', $twilio)->value('status'))->toBeTrue();
});

/**
 * Y SIN EL PERMISO NO SE ABRE: ni la pantalla ni el interruptor.
 */
test('test_sin_el_permiso_no_se_abre_la_pantalla_ni_se_mueve_el_interruptor', function () {
    PermissionFixture::catalogo();

    $rol = PermissionFixture::rol('sms-'.uniqid(), []);
    $usuario = PermissionFixture::usuario($rol, $this->tiendaId);

    $twilio = (int) DB::table('sms_providers')->where('code', 'twilio')->value('id');

    $this->actingAs($usuario)->get('/sms/transportes')->assertForbidden();

    $this->actingAs($usuario)
        ->putJson("/api/sms/transportes/{$twilio}", ['status' => false])
        ->assertForbidden();

    // Y EL INTERRUPTOR NO SE HA MOVIDO.
    expect((bool) DB::table('sms_providers')->where('id', $twilio)->value('status'))->toBeTrue();
});
