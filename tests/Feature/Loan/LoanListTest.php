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
 * F3-68-h — LA LISTA DEL PRESTAMO: el backoffice del credito.
 *
 * REGLA que fija: *un prestamo que no se ve, no existe*. Y lo que se ve es el
 * prestamo de la TIENDA: un prestamo de otra tienda no se puede leer.
 *
 * Y LAS DOS REGLAS DE ESTE TEST:
 *
 *  - LA LISTA muestra el prestamo con su referencia, su cliente y lo que
 *    debe, y trae tambien los CANCELADOS: un prestamo cancelado es un hecho,
 *    y un hecho que no se puede consultar no se puede defender.
 *  - EL FILTRO acota: el estado que se pide es el que sale.
 */

/**
 * Una PERSONA con un ROL que tiene los permisos que se le pasan.
 *
 * @param  list<string>  $permisos
 */
function prestamo_de_pantalla_usuario(array $escenario, array $permisos): User
{
    PermissionFixture::catalogo();

    static $contador = 0;

    $rol = PermissionFixture::rol('prestamo-de-pantalla-'.(++$contador), $permisos);

    return PermissionFixture::usuario($rol, $escenario['store_id']);
}

/**
 * LA LISTA MUESTRA EL PRESTAMO, Y TAMBIEN LOS CANCELADOS.
 *
 * REGLA que fija: *la lista trae TODOS los prestamos de la tienda*. Lo que
 * acota es el filtro por estado, y un prestamo cancelado se ve.
 */
test('test_la_lista_muestra_el_prestamo_y_tambien_los_cancelados', function () {
    $escenario = PosFixture::escenario();
    $clienteId = CreditFixture::customer($escenario['store_id'], 'Cliente del prestamo');

    $usuario = prestamo_de_pantalla_usuario($escenario, [Permission::LoanRead->value]);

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

    $servicio->cancel((int) $prestamo->loanId, $escenario['store_id'], 'El cliente ya no lo quiere', null);

    $this->actingAs($usuario)->get('/prestamos')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $pagina) => $pagina
            ->component('loans/index')
            ->where('loans.0.reference_no', $prestamo->referenceNo)
            ->where('loans.0.status', 'cancelled')
            ->where('loans.0.customer_name', 'Cliente del prestamo')
            ->where('loans.0.due', '0.0000')
            ->has('loans', 1)
        );
});

/**
 * EL FILTRO ACOTA: LA LISTA TRAE LOS DE LA TIENDA Y LOS DEL ESTADO PEDIDO.
 *
 * REGLA que fija: *el filtro lo aplica el SERVIDOR*. La pantalla no filtra
 * sola: lo que sale es lo que el servidor decidio.
 */
test('test_el_filtro_acota_la_lista_de_prestamos_por_estado', function () {
    $escenario = PosFixture::escenario();
    $clienteId = CreditFixture::customer($escenario['store_id'], 'Cliente del prestamo');

    $usuario = prestamo_de_pantalla_usuario($escenario, [Permission::LoanRead->value]);

    $servicio = LoanFixture::servicio();

    $prestamo = $servicio->grant(new LoanInput(
        storeId: $escenario['store_id'],
        customerId: $clienteId,
        principal: '1000.0000',
        interestPercentage: '0.0000',
        installmentCount: 2,
        businessDate: PosFixture::businessDate($escenario['store_id']),
        grantedAt: new DateTimeImmutable('now'),
    ));

    // EL BORRADOR sale, y el CANCELADO no.
    $this->actingAs($usuario)->get('/prestamos?status=draft')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $pagina) => $pagina
            ->where('loans.0.reference_no', $prestamo->referenceNo)
            ->where('loans.0.status', 'draft')
            ->has('loans', 1)
        );

    $servicio->cancel((int) $prestamo->loanId, $escenario['store_id'], 'El cliente ya no lo quiere', null);

    // Y UN ESTADO QUE NO EXISTE NO FILTRA: el filtro es uno del catalogo.
    $this->actingAs($usuario)->get('/prestamos?status=inventado')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $pagina) => $pagina
            ->where('filters.status', null)
            ->has('loans', 1)
        );
});
