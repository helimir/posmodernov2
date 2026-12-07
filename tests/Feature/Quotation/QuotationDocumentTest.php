<?php

use App\Domain\Auth\Enums\Permission;
use App\Models\Store;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Fixtures\CreditFixture;
use Tests\Fixtures\PermissionFixture;
use Tests\Fixtures\PosFixture;
use Tests\Fixtures\PrintFixture;

/**
 * F3-37 — la COTIZACION SALE DE LA TIENDA: el papel y la impresora.
 *
 * Reglas que fija:
 *
 *  - LA COTIZACION ES UN DOCUMENTO PARA EL CLIENTE: sale en papel, con su
 *    numero, su cliente, sus lineas y sus totales.
 *  - EL PAPEL USA EL MISMO MOTOR QUE EL COMPROBANTE: el PDF es el navegador
 *    imprimiendo, y el ticket sale por la MISMA cola de impresion. No hay un
 *    segundo sistema de impresion para las cotizaciones.
 *  - Y EL CONTENIDO SE COMPRUEBA: el papel lleva el contenido del documento, no
 *    solo un archivo que existe.
 */

/**
 * Una PERSONA con un ROL que tiene los permisos que se le pasan.
 *
 * @param  list<string>  $permisos
 */
function documento_usuario(array $escenario, array $permisos): User
{
    PermissionFixture::catalogo();

    static $contador = 0;

    $rol = PermissionFixture::rol('documento-de-cotizacion-'.(++$contador), $permisos);

    return PermissionFixture::usuario($rol, $escenario['store_id']);
}

/**
 * La FECHA DE VALIDEZ de una cotizacion.
 */
function documento_validez(array $escenario, int $dias = 1): string
{
    return (new DateTimeImmutable(PosFixture::businessDate($escenario['store_id'])))
        ->modify('+'.$dias.' day')
        ->format('Y-m-d');
}

/**
 * EMITE una cotizacion en la caja y devuelve su id.
 */
function documento_emite(mixed $test, User $usuario, array $escenario, int $customerId): int
{
    $respuesta = $test->actingAs($usuario)->postJson('/caja/cotizaciones', [
        'customer_id' => $customerId,
        'valid_until' => documento_validez($escenario),
        'lines' => [[
            'product_id' => $escenario['product_id'],
            'quantity' => '2',
            'unit_price' => '25.0000',
            'discount' => '0.0000',
        ]],
    ]);

    $respuesta->assertCreated();

    return (int) $respuesta->json('id');
}

/**
 * EL PAPEL DE LA COTIZACION LLEVA EL CONTENIDO DEL DOCUMENTO: su numero, su
 * cliente, sus lineas y su total.
 *
 * REGLA que fija: *la cotizacion sale de la tienda con lo que el negocio
 * ofrecio*. Y no se comprueba que el archivo existe: se comprueba que DICE lo
 * que tiene que decir.
 */
test('test_el_papel_de_la_cotizacion_lleva_el_contenido_del_documento', function () {
    $escenario = PosFixture::escenario();
    $usuario = documento_usuario($escenario, [
        Permission::QuotationCreate->value,
        Permission::QuotationRead->value,
    ]);

    $clienteId = CreditFixture::customer($escenario['store_id'], 'Cliente del papel');

    $quotationId = documento_emite($this, $usuario, $escenario, $clienteId);

    $papel = $this->actingAs($usuario)
        ->get('/cotizaciones/'.$quotationId.'/documento')
        ->assertOk();

    $html = $papel->getContent();

    // EL NUMERO, el CLIENTE, la LINEA y el TOTAL: el contenido del documento.
    expect($html)->toContain('COT-000001')
        ->and($html)->toContain('Cliente del papel')
        ->and($html)->toContain('Producto de la caja')
        ->and($html)->toContain('25.0000')
        ->and($html)->toContain('58.0000')
        // Y la FECHA DE VALIDEZ: el cliente tiene que saber hasta cuando vale.
        ->and($html)->toContain(documento_validez($escenario));
});

/**
 * Y EL TICKET SALE POR LA MISMA COLA DE IMPRESION, con el mismo contenido.
 *
 * REGLA que fija: *la cotizacion se imprime por el pipeline que ya existe*.
 * El trabajo dice QUE imprime (`document_kind`), apunta a la cotizacion que
 * imprime y lleva el contenido del documento congelado.
 */
test('test_la_cotizacion_se_encola_a_la_impresora_con_el_contenido_del_documento', function () {
    $escenario = PosFixture::escenario();
    $usuario = documento_usuario($escenario, [
        Permission::QuotationCreate->value,
        Permission::QuotationRead->value,
        Permission::QuotationPrint->value,
    ]);

    $clienteId = CreditFixture::customer($escenario['store_id'], 'Cliente del ticket');

    $quotationId = documento_emite($this, $usuario, $escenario, $clienteId);

    $destino = PrintFixture::destino($escenario['store_id']);

    $respuesta = $this->actingAs($usuario)
        ->postJson('/cotizaciones/'.$quotationId.'/imprimir', [
            'print_target_id' => $destino['target_id'],
        ])
        ->assertCreated()
        ->assertJsonPath('quotation_id', $quotationId);

    $trabajo = DB::table('print_jobs')->where('id', (int) $respuesta->json('job_id'))->first();

    expect($trabajo)->not->toBeNull()
        // QUE documento imprime: la cotizacion, y no el comprobante de la venta.
        ->and((string) $trabajo->document_kind)->toBe('quotation')
        // Y A cual: la cotizacion que imprime.
        ->and((int) $trabajo->quotation_id)->toBe($quotationId)
        // Y el CONTENIDO: el modelo del ticket lleva el numero y el cliente.
        ->and((string) $trabajo->payload)->toContain('COT-000001')
        ->and((string) $trabajo->payload)->toContain('Cliente del ticket')
        ->and((string) $trabajo->payload)->toContain('58.0000')
        // Y los BYTES: congelados, como los de cualquier ticket.
        ->and((string) $trabajo->payload_bytes)->not->toBe('')
        ->and((string) $trabajo->payload_sha256)->not->toBe('');
});

/**
 * UNA COTIZACION DE OTRA TIENDA NO SE IMPRIME: el documento que sale de la
 * tienda es el de ESA tienda.
 *
 * REGLA que fija: *imprimir es de la tienda del documento*. Un 404, no un 403:
 * no se le dice que la cotizacion existe.
 */
test('test_la_cotizacion_de_otra_tienda_no_se_imprime', function () {
    $escenario = PosFixture::escenario();
    $usuario = documento_usuario($escenario, [
        Permission::QuotationCreate->value,
        Permission::QuotationRead->value,
        Permission::QuotationPrint->value,
    ]);

    $clienteId = CreditFixture::customer($escenario['store_id'], 'Cliente de otra tienda');

    $quotationId = documento_emite($this, $usuario, $escenario, $clienteId);

    $otra = Store::create(['name' => 'Tienda de otra impresion']);

    PermissionFixture::catalogo();

    $rol = PermissionFixture::rol('impresor-de-otra-tienda', [
        Permission::QuotationRead->value,
        Permission::QuotationPrint->value,
    ]);

    PermissionFixture::ambito($rol, [(int) $otra->id]);

    $otro = PermissionFixture::usuario($rol, (int) $otra->id);

    // 1. El PAPEL: un 404.
    $this->actingAs($otro)
        ->get('/cotizaciones/'.$quotationId.'/documento')
        ->assertNotFound();

    // 2. Y la IMPRESORA: tambien un 404, y sin trabajoqueued.
    $this->actingAs($otro)
        ->postJson('/cotizaciones/'.$quotationId.'/imprimir', [
            'print_target_id' => PrintFixture::destino((int) $otra->id)['target_id'],
        ])
        ->assertNotFound();

    expect(DB::table('print_jobs')->count())->toBe(0);
});

/**
 * EL DESTINO DE IMPRESION TIENE QUE SER FISICO: el navegador es el destino
 * del papel, no de la cola.
 *
 * REGLA que fija: *el papel del navegador no se encola*. Lo encolado es lo
 * que escribe bytes en una impresora.
 */
test('test_la_cotizacion_no_se_encola_a_un_destino_que_no_es_impresora', function () {
    $escenario = PosFixture::escenario();
    $usuario = documento_usuario($escenario, [
        Permission::QuotationCreate->value,
        Permission::QuotationRead->value,
        Permission::QuotationPrint->value,
    ]);

    $clienteId = CreditFixture::customer($escenario['store_id'], 'Cliente del destino');

    $quotationId = documento_emite($this, $usuario, $escenario, $clienteId);

    $navegador = PrintFixture::destino($escenario['store_id'], 'browser');

    $this->actingAs($usuario)
        ->postJson('/cotizaciones/'.$quotationId.'/imprimir', [
            'print_target_id' => $navegador['target_id'],
        ])
        ->assertStatus(422)
        ->assertJsonStructure(['errorMsg']);

    expect(DB::table('print_jobs')->count())->toBe(0);
});
