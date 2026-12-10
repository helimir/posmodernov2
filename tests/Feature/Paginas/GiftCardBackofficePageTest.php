<?php

use App\Domain\Auth\Enums\Permission;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\Fixtures\CatalogFixture;
use Tests\Fixtures\PermissionFixture;
use Tests\Fixtures\PosFixture;

/**
 * F3-44 — EL BACKOFFICE DE LAS TARJETAS SUELTAS: la lista de las tarjetas de
 * la tienda, con su saldo y su titular.
 *
 * Reglas que fija:
 *
 *  - la pantalla es de LECTURA y es de la TIENDA ACTIVA: las tarjetas de otra
 *    tienda no se ven;
 *  - el SALDO que muestra es el DERIVADO (la suma de los movimientos del
 *    libro), no el cache de la fila: una copia que dice la verdad no
 *    distingue una cosa de la otra;
 *  - una tarjeta ANONIMA no nombra a nadie;
 *  - y la entrada del MENU abre esta PANTALLA (y no un recurso JSON).
 */
beforeEach(function () {
    $this->escenario = PosFixture::escenario();

    $this->storeId = (int) $this->escenario['store_id'];

    PermissionFixture::catalogo();
});

/**
 * Una PERSONA con un ROL que tiene los permisos que se le pasan.
 *
 * @param  list<string>  $permisos
 */
function tarjetas_usuario(array $escenario, array $permisos): User
{
    PermissionFixture::catalogo();

    static $contador = 0;

    $rol = PermissionFixture::rol('backoffice-de-tarjetas-'.(++$contador), $permisos);

    return PermissionFixture::usuario($rol, (int) $escenario['store_id']);
}

/**
 * Una TARJETA emitida en la tienda, con su libro.
 *
 * @return array<string, mixed>
 */
function tarjetas_emitida(int $storeId, ?int $customerId = null, string $granted = '100.0000'): array
{
    $tarjetaId = (int) DB::table('gift_cards')->insertGetId([
        'store_id' => $storeId,
        'card_no' => 'GC-TEST-'.str_pad((string) random_int(1, 999999), 6, '0', STR_PAD_LEFT),
        'customer_id' => $customerId,
        // El CACHE: una copia. El saldo de la pantalla sale del LIBRO.
        'value' => '0.0000',
        'balance' => '0.0000',
        'expires_at' => '2027-06-30',
        'status' => 'active',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    DB::table('gift_card_ledger_entries')->insert([
        'gift_card_id' => $tarjetaId,
        'store_id' => $storeId,
        'type' => 'issued',
        'amount' => $granted,
        'paid_amount' => $granted,
        'promotion_amount' => '0.0000',
        'balance_after' => $granted,
        'entry_date' => PosFixture::businessDate($storeId),
        'reference_no' => null,
        'sale_id' => null,
        'reason' => null,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return ['id' => $tarjetaId, 'balance' => $granted];
}

/**
 * LA PANTALLA DE LAS TARJETAS SE VE: con su codigo, su saldo, su caducidad,
 * su estado y su titular.
 */
test('test_la_pantalla_de_las_tarjetas_de_regalo_se_ve_con_su_saldo_y_su_titular', function () {
    $usuario = tarjetas_usuario($this->escenario, [Permission::GiftCardRead->value]);

    $cliente = PermissionFixture::cliente($this->storeId);

    $tarjeta = tarjetas_emitida($this->storeId, (int) $cliente->id, '80.0000');

    $this->actingAs($usuario)
        ->get('/tarjetas')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('giftcards/cards')
            ->has('gift_cards', 1)
            ->where('gift_cards.0.id', $tarjeta['id'])
            ->where('gift_cards.0.balance', '80.0000')
            ->where('gift_cards.0.expires_at', '2027-06-30')
            ->where('gift_cards.0.status', 'active')
            ->where('gift_cards.0.owner_name', 'Cliente del escenario de permisos')
            ->etc());
});

/**
 * EL SALDO QUE MUESTRA ES EL DERIVADO: la suma de los movimientos del libro,
 * NO el cache de la fila.
 *
 * Y EL CACHE MIENTE a proposito: si la pantalla leyera el cache, el saldo
 * seria otro, y el pasivo de la tienda se veria distinto de como es.
 */
test('test_el_saldo_de_la_pantalla_es_la_suma_de_los_movimientos_y_no_el_cache', function () {
    $usuario = tarjetas_usuario($this->escenario, [Permission::GiftCardRead->value]);

    $tarjeta = tarjetas_emitida($this->storeId, null, '120.0000');

    // EL CACHE MIENTE: la fila dice 999, el libro dice 120.
    DB::table('gift_cards')->where('id', $tarjeta['id'])->update(['balance' => '999.0000']);

    $this->actingAs($usuario)
        ->get('/tarjetas')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('giftcards/cards')
            ->where('gift_cards.0.balance', '120.0000')
            ->etc());
});

/**
 * UNA TARJETA ANONIMA NO NOMBRA A NADIE: la tienda no sabe de quien es.
 */
test('test_una_tarjeta_anonima_no_nombra_a_nadie', function () {
    $usuario = tarjetas_usuario($this->escenario, [Permission::GiftCardRead->value]);

    tarjetas_emitida($this->storeId, null, '50.0000');

    $this->actingAs($usuario)
        ->get('/tarjetas')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('giftcards/cards')
            ->has('gift_cards', 1)
            ->where('gift_cards.0.customer_id', null)
            ->where('gift_cards.0.owner_name', null)
            ->etc());
});

/**
 * LA PANTALLA ES DE LA TIENDA ACTIVA: las tarjetas de otra tienda no se ven.
 */
test('test_las_tarjetas_de_otra_tienda_no_se_ven', function () {
    $usuario = tarjetas_usuario($this->escenario, [Permission::GiftCardRead->value]);

    $otra = (int) CatalogFixture::tienda('Tienda de las tarjetas ajenas', 'OTRA')->id;

    tarjetas_emitida($otra, null, '70.0000');

    $this->actingAs($usuario)
        ->get('/tarjetas')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('giftcards/cards')
            ->has('gift_cards', 0)
            ->etc());
});

/**
 * Y EL PERMISO ABRE Y CIERRA SU PUERTA: sin `gift_card.read` no se ve.
 */
test('test_el_permiso_de_ver_las_tarjetas_abre_y_cierra_su_puerta', function () {
    $sinNada = tarjetas_usuario($this->escenario, []);

    test()->actingAs($sinNada)->get('/tarjetas')->assertForbidden();
});

/**
 * Y LA ENTRADA DEL MENU ABRE ESTA PANTALLA: no un recurso JSON.
 */
test('test_la_entrada_del_menu_de_las_tarjetas_abre_una_pantalla', function () {
    $usuario = tarjetas_usuario($this->escenario, [Permission::GiftCardRead->value]);

    test()->actingAs($usuario)
        ->get('/tarjetas')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('giftcards/cards'));
});
