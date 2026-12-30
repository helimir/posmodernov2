<?php

use App\Domain\Auth\Enums\Permission;
use App\Domain\Loan\LoanInput;
use App\Models\User;
use Inertia\Testing\AssertableInertia;
use Tests\Fixtures\CreditFixture;
use Tests\Fixtures\LoanFixture;
use Tests\Fixtures\PermissionFixture;
use Tests\Fixtures\PosFixture;

/**
 * F3-68-i — LA FICHA DEL PRESTAMO: sus cifras, su calendario y lo que se le
 * puede hacer.
 *
 * REGLA que fija: *la ficha enseña el prestamo CON SUS CUOTAS*, y los botones
 * que aparecen son los que el estado y el permiso permiten: el permiso es la
 * ley y el boton es una cortesia.
 */

/**
 * Una PERSONA con un ROL que tiene los permisos que se le pasan.
 *
 * @param  list<string>  $permisos
 */
function prestamo_de_ficha_usuario(array $escenario, array $permisos): User
{
    PermissionFixture::catalogo();

    static $contador = 0;

    $rol = PermissionFixture::rol('prestamo-de-ficha-'.(++$contador), $permisos);

    return PermissionFixture::usuario($rol, $escenario['store_id']);
}

/**
 * LA FICHA ENSEÑA LAS CIFRAS, EL CALENDARIO Y LOS BOTONES DEL PERMISO.
 *
 * REGLA que fija: *los botones son los que el estado y el permiso permiten*.
 * Un prestamo en borrador se puede dar (si el permiso lo dice) y no se puede
 * cobrar (el dinero todavia no ha salido de la caja).
 */
test('test_la_ficha_del_prestamo_enseña_sus_cifras_y_su_calendario', function () {
    $escenario = PosFixture::escenario();
    $clienteId = CreditFixture::customer($escenario['store_id'], 'Cliente del prestamo');

    $usuario = prestamo_de_ficha_usuario($escenario, [
        Permission::LoanRead->value,
        Permission::LoanActivate->value,
    ]);

    $servicio = LoanFixture::servicio();

    $prestamo = $servicio->grant(new LoanInput(
        storeId: $escenario['store_id'],
        customerId: $clienteId,
        principal: '1000.0000',
        interestPercentage: '10.0000',
        installmentCount: 2,
        businessDate: PosFixture::businessDate($escenario['store_id']),
        grantedAt: new DateTimeImmutable('now'),
    ));

    $this->actingAs($usuario)->get('/prestamos/'.$prestamo->loanId)
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $pagina) => $pagina
            ->component('loans/show')
            ->where('loan.reference_no', $prestamo->referenceNo)
            ->where('loan.status', 'draft')
            ->where('loan.customer.name', 'Cliente del prestamo')
            ->where('loan.principal', '1000.0000')
            ->where('loan.interest_percentage', '10.0000')
            // EL TOTAL: el principal mas su interes simple (1000 + 100).
            ->where('loan.total', '1100.0000')
            // Un prestamo en BORRADOR no debe nada: el dinero no ha salido.
            ->where('loan.due', '0.0000')
            ->has('loan.quotas', 2)
            ->where('loan.quotas.0.number', 1)
            // LA CUOTA: el total repartido en dos (1100 / 2 = 550).
            ->where('loan.quotas.0.amount', '550.0000')
            ->has('loan.payments', 0)
            // Y LOS BOTONES: el permiso es la ley.
            ->where('loan.can_activate', true)
            ->where('loan.can_collect', false)
            ->where('loan.can_cancel', false)
        );
});
