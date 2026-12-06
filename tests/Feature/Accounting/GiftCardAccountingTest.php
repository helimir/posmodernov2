<?php

use App\Domain\Accounting\Enums\AccountRole;
use App\Domain\Accounting\Enums\AccountType;
use App\Domain\GiftCard\GiftCardService;
use Illuminate\Support\Facades\DB;
use Tests\Fixtures\PosFixture;

/**
 * El PASIVO de las TARJETAS DE REGALO en el plan de cuentas.
 *
 * Reglas que fija:
 *
 *  - EL PASIVO DE LAS TARJETAS TIENE SU PROPIA CUENTA: el rol `liability` es
 *    el de los proveedores y el credito a favor del cliente, y el pasivo de
 *    las tarjetas es OTRO hecho. Con un solo rol, el saldo de las tarjetas se
 *    pierde dentro de las cuentas por pagar y nadie puede auditar cuanto debe
 *    la tienda por sus tarjetas.
 *  - EL ROL ES UN VALOR DEL ENUM DE POSTGRES, NO UN VARCHAR CON UN CHECK: el
 *    conjunto cerrado de los roles es del esquema.
 *  - EL ROL EXIGE SU TIPO: el pasivo de las tarjetas es un pasivo, y el plan no
 *    admite un rol de pasivo en una cuenta de ingresos.
 *  - EL ROL NO ES OBLIGATORIO DEL COBRO: una tienda sin el sigue cobrando (la
 *    decision de la F2-13b: NINGUNA TIENDA DEJA DE COBRAR).
 *  - LA PROMOCION TIENE SU CATEGORIA DE GASTO, Y LA CATEGORIA DECLARA LA
 *    CUENTA: la cuenta en la que se carga un gasto es un dato del negocio.
 */

/**
 * EL ROL del pasivo de las tarjetas es un valor del enum de Postgres, y exige
 * una cuenta de pasivo.
 */
test('test_el_pasivo_de_las_tarjetas_tiene_su_rol_propio_en_el_plan', function () {
    // 1. EL ROL EXISTE, y es un valor del enum de Postgres.
    $roles = DB::select(
        'SELECT unnest(enum_range(NULL::account_role))::text AS role'
    );

    $valores = array_map(static fn ($fila): string => (string) $fila->role, $roles);

    expect($valores)->toContain('gift_card_liability')
        ->and(AccountRole::tryFrom('gift_card_liability'))->toBe(AccountRole::GiftCardLiability);

    // 2. Y EXIGE SU TIPO: un pasivo de tarjetas es un pasivo.
    expect(AccountRole::GiftCardLiability->requiredType())->toBe(AccountType::Liability);

    // 3. Y NO ES OBLIGATORIO DEL COBRO: una tienda sin el sigue cobrando.
    expect(AccountRole::GiftCardLiability->esObligatorio())->toBeFalse()
        ->and(AccountRole::GiftCardLiability->esDelCobro())->toBeFalse();
});

/**
 * EL PLAN DE LA TIENDA declara el pasivo de las tarjetas, y lo declara en una
 * cuenta de pasivo.
 */
test('test_el_plan_de_la_tienda_declara_el_pasivo_de_las_tarjetas', function () {
    $escenario = PosFixture::escenario();

    $vinculo = DB::table('store_accounts')
        ->join('accounts', 'accounts.id', '=', 'store_accounts.account_id')
        ->where('store_accounts.store_id', $escenario['store_id'])
        ->where('store_accounts.role', 'gift_card_liability')
        ->first(['accounts.code', 'accounts.type']);

    expect($vinculo)->not->toBeNull()
        ->and((string) $vinculo->type)->toBe('liability');
});

/**
 * LA PROMOCION TIENE SU CATEGORIA, Y LA CATEGORIA DECLARA LA CUENTA donde se
 * carga: la cuenta de un gasto es un dato del negocio, no un literal del
 * dominio.
 */
test('test_la_categoria_de_promocion_declare_la_cuenta_de_marketing', function () {
    // El escenario siembra los CATALOGOS del modulo de gastos (las categorias
    // de gasto, con su cuenta) y el catalogo de cuentas.
    PosFixture::escenario();

    $categoria = DB::table('expense_categories')
        ->where('code', GiftCardService::CATEGORIA_DE_PROMOCION)
        ->first();

    expect($categoria)->not->toBeNull()
        ->and((string) $categoria->account_code)->not->toBe('');

    // Y la cuenta que declara es una cuenta de GASTO del catalogo.
    $cuenta = DB::table('accounts')->where('code', (string) $categoria->account_code)->first();

    expect($cuenta)->not->toBeNull()
        ->and((string) $cuenta->type)->toBe('expense');
});
