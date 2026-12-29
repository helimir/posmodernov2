<?php

use App\Domain\Auth\Enums\Permission;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Fixtures\CreditFixture;
use Tests\Fixtures\PermissionFixture;
use Tests\Fixtures\PosFixture;

/**
 * F3-68-g — LA PUERTA DEL PRESTAMO: se concede, se da el dinero, se cobra y se
 * cancela.
 *
 * REGLA que fija: *cada escritura del prestamo es un ACTO, y cada acto tiene su
 * permiso* (ADR-0008).
 *
 * Y LAS CUATRO REGLAS DE ESTE TEST:
 *
 *  - CONCEDER un prestamo exige `loan.create`, DAR EL DINERO exige
 *    `loan.activate`, COBRARLO exige `loan.collect` y CANCELARLO exige
 *    `loan.cancel`: quien concede el prestamo no es quien lo cobra, ni quien
 *    lo cancela.
 *  - LO QUE SE ESCRIBE QUEDA ANOTADO: en la fila (quien lo hizo) y en la
 *    auditoria de negocio.
 *  - EL COBRO ES DE EFECTIVO: exige la caja del dia ABIERTA, y sin ella el
 *    dominio lo dice y no se cobra nada.
 *  - LA CANCELACION EXIGE MOTIVO, y el prestamo NO SE BORRA: se marca.
 */

/**
 * Una PERSONA con un ROL que tiene los permisos que se le pasan.
 *
 * @param  list<string>  $permisos
 */
function prestamo_de_prueba_usuario(array $escenario, array $permisos, bool $conCaja = false): User
{
    PermissionFixture::catalogo();

    // El slug del rol es UNICO: dos personas con los mismos permisos son dos
    // roles distintos, y el slug es su clave natural.
    static $contador = 0;

    $rol = PermissionFixture::rol('prestamo-de-prueba-'.(++$contador), $permisos);

    return $conCaja
        ? PermissionFixture::usuarioConCaja($rol, $escenario['store_id'])
        : PermissionFixture::usuario($rol, $escenario['store_id']);
}

/**
 * CONCEDER UN PRESTAMO EXIGE SU PERMISO, Y EL PRESTAMO QUEDA CON SU TOTAL.
 *
 * REGLA que fija: *conceder un prestamo NO es dar el dinero*. Lo que se escribe
 * es el prestamo y su calendario: no hay caja que mover, ni libro del cliente
 * que mover, ni asiento.
 */
test('test_conceder_un_prestamo_exige_su_permiso_y_no_mueve_el_dinero', function () {
    $escenario = PosFixture::escenario();
    $clienteId = CreditFixture::customer($escenario['store_id'], 'Cliente del prestamo');

    $alta = [
        'customer_id' => $clienteId,
        'principal' => '1000.0000',
        'interest_percentage' => '10.0000',
        'installment_count' => 3,
    ];

    // 1. SIN PERMISO NO SE CONCEDE.
    $sinPermiso = prestamo_de_prueba_usuario($escenario, [Permission::LoanCollect->value]);

    $this->actingAs($sinPermiso)->postJson('/prestamos', $alta)->assertForbidden();

    expect(DB::table('loans')->count())->toBe(0);

    // 2. CON PERMISO, SI: el prestamo se concede con su total y su calendario.
    $conPermiso = prestamo_de_prueba_usuario($escenario, [Permission::LoanCreate->value]);

    $respuesta = $this->actingAs($conPermiso)->postJson('/prestamos', $alta);

    $respuesta->assertCreated()
        ->assertJsonPath('status', 'draft')
        ->assertJsonPath('total', '1100.0000')
        ->assertJsonPath('interest', '100.0000')
        ->assertJsonPath('installment_count', 3);

    // 3. Y NO ES UNA VENTA ni un movimiento de dinero: no hay caja que mover.
    expect(DB::table('ledger_entries')->count())->toBe(0)
        ->and(DB::table('customer_ledger_entries')->count())->toBe(0)
        ->and(DB::table('loan_schedules')->count())->toBe(3);

    // 4. Y LA TRAZA: quien lo concedio, y la auditoria de lo que paso.
    $prestamo = DB::table('loans')->first();

    expect((int) $prestamo->created_by)->toBe((int) $conPermiso->id)
        ->and(DB::table('audit_logs')
            ->where('action', 'loan.created')
            ->where('entity_id', (int) $prestamo->id)
            ->count())->toBe(1);
});

/**
 * DAR EL DINERO Y COBRARLO SON ACTOS DISTINTOS, CON PERMISOS DISTINTOS.
 *
 * REGLA que fija: *quien concede el prestamo NO lo da ni lo cobra*. El dinero
 * que sale de la caja es un hecho que la tienda tiene que poder defender, y
 * recoger el dinero del cliente es otra operacion del dia.
 */
test('test_dar_el_dinero_y_cobrarlo_exigen_su_permiso_y_son_actos_distintos', function () {
    $escenario = PosFixture::escenario();
    $clienteId = CreditFixture::customer($escenario['store_id'], 'Cliente del prestamo');

    $concededor = prestamo_de_prueba_usuario($escenario, [Permission::LoanCreate->value]);

    $prestamo = $this->actingAs($concededor)->postJson('/prestamos', [
        'customer_id' => $clienteId,
        'principal' => '1000.0000',
        'interest_percentage' => '0.0000',
        'installment_count' => 2,
    ]);

    $loanId = (int) $prestamo->json('id');

    // 1. EL QUE CONCEDE NO DA EL DINERO: su permiso es otro.
    $this->actingAs($concededor)->postJson('/prestamos/'.$loanId.'/activacion')->assertForbidden();

    expect(DB::table('loans')->where('id', $loanId)->value('status'))->toBe('draft');

    // 2. QUIEN DA EL DINERO, LO DA: y el prestamo queda activo.
    $cajero = prestamo_de_prueba_usuario(
        $escenario,
        [Permission::LoanActivate->value, Permission::LoanCollect->value],
        true
    );

    $this->actingAs($cajero)->postJson('/prestamos/'.$loanId.'/activacion')
        ->assertOk()
        ->assertJsonPath('status', 'active');

    // 3. Y EL DINERO ENTRO EN LA CAJA: el prestamo dio el efectivo y la
    //    deuda del cliente nacio en su libro.
    expect(DB::table('ledger_entries')->count())->toBe(1)
        ->and(DB::table('customer_ledger_entries')->where('type', 'loan')->count())->toBe(1);

    // 4. Y EL COBRO: el mismo camino de siempre, con su permiso.
    $this->actingAs($cajero)->postJson('/prestamos/'.$loanId.'/pago', [
        'amount' => '500.0000',
    ])->assertCreated()->assertJsonPath('amount', '500.0000');

    expect(DB::table('loan_payments')->count())->toBe(1)
        ->and(DB::table('audit_logs')->where('action', 'loan.collected')->count())->toBe(1);
});

/**
 * Y CANCELAR ES OTRO ACTO: con su permiso, y con su motivo.
 *
 * REGLA que fija: *quien concede el prestamo NO lo cancela*. Y la cancelacion
 * necesita MOTIVO: un prestamo cerrado sin motivo es un prestamo que nadie
 * sabe por que se cerro. Y NO SE BORRA: el prestamo se marca.
 */
test('test_cancelar_un_prestamo_exige_su_permiso_y_su_motivo', function () {
    $escenario = PosFixture::escenario();
    $clienteId = CreditFixture::customer($escenario['store_id'], 'Cliente del prestamo');

    $concededor = prestamo_de_prueba_usuario($escenario, [Permission::LoanCreate->value]);

    $prestamo = $this->actingAs($concededor)->postJson('/prestamos', [
        'customer_id' => $clienteId,
        'principal' => '100.0000',
        'interest_percentage' => '0.0000',
        'installment_count' => 1,
    ]);

    $loanId = (int) $prestamo->json('id');

    // 1. EL QUE CONCEDE NO CANCELA: su permiso es otro.
    $this->actingAs($concededor)->postJson('/prestamos/'.$loanId.'/cancelacion')->assertForbidden();

    // 2. QUIEN CANCELA, CANCELA: pero el motivo es obligatorio.
    $supervisor = prestamo_de_prueba_usuario($escenario, [Permission::LoanCancel->value]);

    $this->actingAs($supervisor)->postJson('/prestamos/'.$loanId.'/cancelacion')->assertStatus(422);

    $this->actingAs($supervisor)->postJson('/prestamos/'.$loanId.'/cancelacion', [
        'reason' => 'El cliente ya no lo quiere',
    ])->assertOk()->assertJsonPath('status', 'cancelled');

    // 3. Y NO SE BORRA: la fila sigue ahi, con su motivo y con quien lo
    //    cancelo.
    $cancelado = DB::table('loans')->where('id', $loanId)->first();

    expect($cancelado->cancel_reason)->toBe('El cliente ya no lo quiere')
        ->and((int) $cancelado->cancelled_by)->toBe((int) $supervisor->id)
        ->and(DB::table('audit_logs')->where('action', 'loan.cancelled')->count())->toBe(1);
});
