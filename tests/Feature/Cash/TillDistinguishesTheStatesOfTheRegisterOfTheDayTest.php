<?php

use App\Domain\Accounting\CashDay;
use App\Domain\Accounting\CashRegisterService;
use App\Domain\Auth\Enums\Permission;
use App\Support\I18n\TranslationCatalog;
use App\Support\Pos\PosContext;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\Fixtures\PermissionFixture;
use Tests\Fixtures\PosFixture;

/**
 * EL MOSTRADOR DISTINGUE LOS TRES ESTADOS DE LA CAJA DEL DIA.
 *
 * Esta es la deuda que la unidad cierra: el aviso del mostrador NO
 * distinguia un dia que NUNCA se abrio de un dia que YA se cerro. En los dos
 * casos enseñaba lo mismo y el enlace llevaba a la pantalla del dia, donde en
 * el primer caso se puede abrir y en el segundo NO: reabrir es
 * `cash_day.reopen`, y es OTRO permiso. El mostrador acababa prometiendo una
 * accion que el usuario no podia hacer.
 *
 * Reglas que fija:
 *
 *  - el ESTADO de la caja del dia se PROPAGA con un prop FINO (`register_state`)
 *    y lo dice el DOMINIO: `not_opened` (el dia que nunca se abrio), `open`
 *    (esta abierta) y `closed` (esta cerrada). La pantalla no lo deduce: lo
 *    lee;
 *  - la caja del dia es POR TIENDA: el estado es el de la caja de la TIENDA
 *    ACTIVA en la FECHA DE NEGOCIO de esa tienda, y el de otra tienda no dice
 *    nada de esta;
 *  - el aviso del mostrador CAMBIA segun el caso: el dia que no esta abierto
 *    ofrece el enlace que lo abre, y el dia cerrado dice que NO se puede abrir
 *    y que reabrirlo es `cash_day.reopen`;
 *  - y NO se ofrece una accion que el usuario no puede hacer: quien no tiene
 *    `cash_day.reopen` no ve la accion de reabrir;
 *  - el COPY sale del CATALOGO, en los dos idiomas: las claves son claves, no
 *    literales.
 */

/**
 * El pedido de una venta de dos unidades a 25, con un 16 % de impuesto.
 *
 * @param  array<string, int>  $escenario
 * @return array<string, mixed>
 */
function mostrador_estados_pedido(array $escenario): array
{
    return [
        'lines' => [
            [
                'product_id' => $escenario['product_id'],
                'quantity' => '2',
                'unit_price' => '25.0000',
            ],
        ],
        'payments' => [
            [
                'payment_method_id' => $escenario['payment_method_id'],
                'amount' => '58.0000',
            ],
        ],
    ];
}

/**
 * La CAJA del dia CERRADA, con su Z: el estado que el mostrador tiene que
 * distinguir del dia que nunca se abrio.
 *
 * Y EL CONTADO es el del LIBRO: el cierre compara el contado con el esperado,
 * y un descuadre por encima del umbral exige un motivo. Por eso el contado es
 * el esperado, y no un numero inventado.
 */
function mostrador_estados_cierra_la_caja(int $storeId, int $actorId, ?string $contado = null): void
{
    $caja = DB::table('cash_registers')->where('store_id', $storeId)->first();

    if ($caja === null) {
        throw new RuntimeException('La caja del dia no existe: no se puede cerrar lo que no se abrio.');
    }

    $saldo = $contado ?? (string) $caja->opening_balance;

    (new CashRegisterService(DB::connection()))->close((int) $caja->id, $saldo, $actorId);
}

/**
 * El ESPERADO del dia: lo que dice el LIBRO, y lo que el cierre compara con
 * el conteo.
 *
 * Y NO ES UN NUMERO ESCRITO: es el saldo en curso de la fecha de negocio de
 * la tienda, derivado de sus asientos, que es lo que el dominio compara con
 * el conteo.
 */
function mostrador_estados_esperado(int $storeId, int $usuarioId): string
{
    $contexto = new PosContext(DB::connection(), $usuarioId);
    $dia = new CashDay(DB::connection());

    return $dia->expected(
        $dia->runningBalance((int) $storeId, $contexto->businessDate(), $contexto->accounts()['cash'])
    );
}

/**
 * Una TIENDA mas, con su zona horaria y su plan de cuentas minimo.
 *
 * La caja del dia es POR TIENDA, y para probarlo hace falta una segunda
 * tienda: una caja abierta en otra tienda no puede cambiar lo que ve el
 * mostrador de la tienda activa.
 *
 * @return int El id de la tienda nueva.
 */
function mostrador_estados_tienda_remanente(): int
{
    $storeId = (int) DB::table('stores')->insertGetId([
        'name' => 'Tienda remanente de los estados del mostrador',
        'code_name' => 'REMANENTE-ESTADOS',
        'country_id' => DB::table('stores')->where('code_name', 'DEMO')->value('country_id'),
        'sort_order' => 98,
        'status' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    DB::table('store_settings')->insert([
        'store_id' => $storeId,
        'timezone' => 'America/Caracas',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    // El PLAN minimo: sin cuenta de efectivo la tienda no abre caja.
    PosFixture::planDeCaja($storeId);

    return $storeId;
}

/**
 * El MOSTRADOR dice que la caja de HOY NO esta abierta: el dia que nunca se
 * abrio.
 *
 * REGLA que fija: *el prop del estado es FINO*. `not_opened` no es lo mismo
 * que `closed`, y el mostrador tiene que poder distinguirlos.
 */
test('test_el_mostrador_dice_que_la_caja_de_hoy_no_esta_abierta_cuando_no_hay_caja', function () {
    $escenario = PosFixture::escenario();
    $usuario = PosFixture::usuarioSinCaja($escenario['store_id']);

    $this->actingAs($usuario)
        ->get('/caja')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('pos/index')
            // El dia que NUNCA se abrio.
            ->where('register_state', 'not_opened')
            // Y este usuario PUEDE abrirlo: el superusuario lo puede todo.
            ->where('can_open_register', true)
            ->etc());
});

/**
 * El MOSTRADOR dice que la caja de HOY esta CERRADA: el dia que ya se cerro.
 *
 * REGLA que fija: *cerrada NO es no abierta*. El prop lo dice con otro valor,
 * y sin el, el mostrador no puede distinguir los dos casos.
 */
test('test_el_mostrador_dice_que_la_caja_de_hoy_esta_cerrada_cuando_ya_se_cerro', function () {
    $escenario = PosFixture::escenario();
    $usuario = PosFixture::usuarioSinCaja($escenario['store_id']);

    // La caja se abre y se cierra: el dia ya OCURRIO.
    $this->actingAs($usuario)
        ->postJson('/caja/dia/abrir', ['opening_balance' => '0.0000'])
        ->assertCreated();

    mostrador_estados_cierra_la_caja($escenario['store_id'], (int) $usuario->id);

    $this->actingAs($usuario)
        ->get('/caja')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('pos/index')
            // El dia CERRADO: otro estado, y no el de "no abierta".
            ->where('register_state', 'closed')
            ->etc());
});

/**
 * Con la caja ABIERTA el estado es `open`: el tercero de los tres.
 *
 * REGLA que fija: *los tres estados del dia son tres, y ninguno se confunde
 * con otro*.
 */
test('test_el_mostrador_dice_que_la_caja_de_hoy_esta_abierta', function () {
    $escenario = PosFixture::escenario();

    // El escenario de la caja trae la caja del dia ABIERTA.
    $usuario = PosFixture::usuario($escenario['store_id']);

    $this->actingAs($usuario)
        ->get('/caja')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('pos/index')
            ->where('register_state', 'open')
            ->etc());
});

/**
 * El ESTADO lo dice el DOMINIO, y no la pantalla.
 *
 * REGLA que fija: *el estado del dia es del DOMINIO*. El servicio lo resuelve
 * por la CLAVE NATURAL `(store_id, business_date)` y devuelve uno de los tres
 * estados, y la pantalla solo lo lee.
 */
test('test_el_estado_de_la_caja_del_dia_lo_dice_el_dominio', function () {
    $escenario = PosFixture::escenario();
    $usuario = PosFixture::usuarioSinCaja($escenario['store_id']);

    $servicio = new CashRegisterService(DB::connection());
    $fecha = (new PosContext(DB::connection(), (int) $usuario->id))->businessDate();

    // 1. Sin caja: el dia que nunca se abrio.
    expect($servicio->stateFor($escenario['store_id'], $fecha)->value)->toBe('not_opened');

    // 2. Abierta.
    $this->actingAs($usuario)
        ->postJson('/caja/dia/abrir', ['opening_balance' => '0.0000'])
        ->assertCreated();

    expect($servicio->stateFor($escenario['store_id'], $fecha)->value)->toBe('open');

    // 3. Cerrada.
    mostrador_estados_cierra_la_caja($escenario['store_id'], (int) $usuario->id);

    expect($servicio->stateFor($escenario['store_id'], $fecha)->value)->toBe('closed');
});

/**
 * La caja del dia es POR TIENDA: el estado es el de la caja de la TIENDA
 * ACTIVA, y el de otra tienda no dice nada de esta.
 *
 * REGLA que fija: *el estado del mostrador es el de SU tienda*. Una caja
 * cerrada en otra tienda no convierte en cerrada la de la tienda donde se
 * cobra.
 */
test('test_el_estado_de_la_caja_del_dia_es_por_tienda', function () {
    $escenario = PosFixture::escenario();
    $usuario = PosFixture::usuarioSinCaja($escenario['store_id']);

    // La caja de la TIENDA ACTIVA se cierra.
    $this->actingAs($usuario)
        ->postJson('/caja/dia/abrir', ['opening_balance' => '0.0000'])
        ->assertCreated();

    mostrador_estados_cierra_la_caja($escenario['store_id'], (int) $usuario->id);

    // Y otra tienda, con su caja ABIERTA: la de la tienda donde se cobra
    // sigue siendo la de su tienda.
    $otraTienda = mostrador_estados_tienda_remanente();

    (new CashRegisterService(DB::connection()))->open(
        $otraTienda,
        (new PosContext(DB::connection()))->businessDateOf($otraTienda),
        '0.0000',
        null,
        (int) $usuario->id
    );

    $this->actingAs($usuario)
        ->get('/caja')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('pos/index')
            ->where('register_state', 'closed')
            ->etc());
});

/**
 * Quien NO tiene `cash_day.reopen` NO ve la accion de reabrir.
 *
 * REGLA que fija: *no se ofrece una accion que el usuario no puede hacer*.
 * El permiso lo decide el SERVIDOR (los props), y el boton del navegador es
 * una cortesia.
 */
test('test_el_mostrador_no_ofrece_reabrir_a_quien_no_tiene_el_permiso_de_reabrir', function () {
    PermissionFixture::catalogo();

    $escenario = PosFixture::escenario();

    // Un rol que puede COBRAR y ABRIR la caja del dia, pero NO reabrirla:
    // reabrir un dia cerrado es una supervision, y es otro permiso.
    $rol = PermissionFixture::rol('mostrador_estados_sin_reapertura', [
        Permission::PosAccess->value,
        Permission::PosBudget->value,
        Permission::SalesCreate->value,
        Permission::CashDayOpen->value,
        Permission::CashDayClose->value,
    ]);

    $usuario = PermissionFixture::usuario($rol, $escenario['store_id']);

    expect($usuario->can(Permission::CashDayReopen->value))->toBeFalse();

    // La caja del dia, CERRADA.
    $this->actingAs($usuario)
        ->postJson('/caja/dia/abrir', ['opening_balance' => '0.0000'])
        ->assertCreated();

    mostrador_estados_cierra_la_caja($escenario['store_id'], (int) $usuario->id);

    $this->actingAs($usuario)
        ->get('/caja')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('pos/index')
            // El dia esta CERRADA.
            ->where('register_state', 'closed')
            // Y este usuario NO puede reabrirlo: el aviso no le ofrece la
            // accion.
            ->where('can_reopen_register', false)
            ->etc());
});

/**
 * Quien TIENE `cash_day.reopen` ve la accion de reabrir.
 *
 * REGLA que fija: *la accion se ofrece a quien la puede hacer*. El permiso
 * abre la puerta, y la pantalla lo dice con el prop.
 */
test('test_el_mostrador_ofrece_reabrir_a_quien_tiene_el_permiso_de_reabrir', function () {
    PermissionFixture::catalogo();

    $escenario = PosFixture::escenario();

    $rol = PermissionFixture::rol('mostrador_estados_con_reapertura', [
        Permission::PosAccess->value,
        Permission::PosBudget->value,
        Permission::SalesCreate->value,
        Permission::CashDayOpen->value,
        Permission::CashDayClose->value,
        Permission::CashDayReopen->value,
    ]);

    $usuario = PermissionFixture::usuario($rol, $escenario['store_id']);

    expect($usuario->can(Permission::CashDayReopen->value))->toBeTrue();

    $this->actingAs($usuario)
        ->postJson('/caja/dia/abrir', ['opening_balance' => '0.0000'])
        ->assertCreated();

    mostrador_estados_cierra_la_caja($escenario['store_id'], (int) $usuario->id);

    $this->actingAs($usuario)
        ->get('/caja')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('pos/index')
            ->where('register_state', 'closed')
            ->where('can_reopen_register', true)
            ->etc());
});

/**
 * El COPY de los TRES estados del mostrador esta en el CATALOGO, en los dos
 * idiomas.
 *
 * REGLA que fija: *el copy no vive en el codigo*. El aviso del dia que no
 * esta abierto, el del dia que esta cerrado, el que dice que no se puede
 * abrir y el que dice que reabrirlo es `cash_day.reopen` son CLAVES, y el E2E
 * las toma del catalogo que entrega la aplicacion.
 */
test('test_el_copy_de_los_tres_estados_del_mostrador_esta_en_el_catalogo_en_los_dos_idiomas', function () {
    $catalogo = app(TranslationCatalog::class);

    $claves = [
        'pos.register.not_opened_notice',
        'pos.register.open_link',
        'pos.register.closed_notice',
        'pos.register.closed_cannot_open',
        'pos.register.closed_reopen_permission',
        'pos.register.reopen_link',
    ];

    foreach (['en', 'es'] as $idioma) {
        $texto = $catalogo->catalog($idioma);

        foreach ($claves as $clave) {
            expect($texto)->toHaveKey($clave)
                // El texto es de verdad: una clave sin texto ensena la clave.
                ->and($texto[$clave])->not->toBe($clave)
                ->and($texto[$clave])->not->toBe('');
        }
    }

    // Y los dos idiomas DICEN cosas distintas: una traduccion que copia el
    // original no es una traduccion.
    foreach ($claves as $clave) {
        expect($catalogo->catalog('es')[$clave])
            ->not->toBe($catalogo->catalog('en')[$clave]);
    }

    // Y EL AVISO DE CERRADA DICE LAS DOS COSAS: que no se puede abrir, y que
    // reabrirlo es `cash_day.reopen`. Un aviso que solo dice "esta cerrada"
    // deja a la persona sin saber que hacer.
    expect(mb_strtolower($catalogo->catalog('es')['pos.register.closed_cannot_open']))
        ->toContain('no se puede abrir')
        ->and($catalogo->catalog('es')['pos.register.closed_reopen_permission'])
        ->toContain('cash_day.reopen');
});

/**
 * EL RECORRIDO COMPLETO: los TRES ESTADOS, de punta a punta.
 *
 * REGLA que fija: *el aviso del mostrador recorre los tres estados sin
 * romperse*. El dia que no esta abierto ofrece el enlace que lo abre; con la
 * caja abierta no hay aviso; con la caja cerrada el aviso dice otra cosa. Y
 * el COBRO sigue rechazandose cuando la caja no esta abierta, con su motivo.
 */
test('test_el_aviso_del_mostrador_recorre_los_tres_estados_de_la_caja_del_dia', function () {
    $escenario = PosFixture::escenario();
    $usuario = PosFixture::usuarioSinCaja($escenario['store_id']);

    $estado = function () use ($usuario): string {
        $estado = 'desconocido';

        $this->actingAs($usuario)
            ->get('/caja')
            ->assertOk()
            ->assertInertia(function (AssertableInertia $page) use (&$estado): AssertableInertia {
                $estado = (string) $page->toArray()['props']['register_state'];

                return $page->component('pos/index');
            });

        return $estado;
    };

    // 1. EL DIA QUE NUNCA SE ABRIO: el estado lo dice y el cobro se rechaza
    //    con su motivo.
    expect($estado())->toBe('not_opened');

    $rechazo = $this->actingAs($usuario)
        ->postJson('/caja/cobrar', mostrador_estados_pedido($escenario));

    $rechazo->assertStatus(422)->assertJsonStructure(['errorMsg']);

    $frase = trim(app(TranslationCatalog::class)->trans('pos.cobro.caja_no_abierta', ['detalle' => '']));

    expect((string) $rechazo->json('errorMsg'))->toContain($frase);

    // 2. SE ABRE: el estado cambia y el cobro entra.
    $this->actingAs($usuario)
        ->postJson('/caja/dia/abrir', ['opening_balance' => '0.0000'])
        ->assertCreated();

    expect($estado())->toBe('open');

    $this->actingAs($usuario)
        ->postJson('/caja/cobrar', mostrador_estados_pedido($escenario))
        ->assertCreated()
        ->assertJsonPath('status', 'paid');

    // 3. SE CIERRA: el estado cambia OTRA VEZ, y el cobro se vuelve a
    //    rechazar con su motivo: la regla del cobro no se toca.
    mostrador_estados_cierra_la_caja(
        $escenario['store_id'],
        (int) $usuario->id,
        mostrador_estados_esperado($escenario['store_id'], (int) $usuario->id)
    );

    expect($estado())->toBe('closed');

    $rechazo = $this->actingAs($usuario)
        ->postJson('/caja/cobrar', mostrador_estados_pedido($escenario));

    $rechazo->assertStatus(422)->assertJsonStructure(['errorMsg']);

    expect((string) $rechazo->json('errorMsg'))->toContain($frase);
});
