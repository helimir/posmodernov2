<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\WithoutWrappingTransaction;
use Tests\Fixtures\PosFixture;
use Tests\Fixtures\ReceiptFixture;

/**
 * F3-76 — LOS DOS ACUSES SON UNO.
 *
 * REGLA que fija este fichero: *el acuse es UNA tabla, y las filas del acuse
 * fiscal NO se inventan ni se pierden: se MUEVEN*.
 *
 * Y POR QUE IMPORTA: el acuse es UNA cosa (¿llego esto a esta persona por este
 * canal con este mensaje?). Con dos tablas (`fiscal_document_deliveries` y
 * `document_deliveries`) hay dos verdades, dos append-only, y el correo de la
 * cotizacion (que sigue sin acuse) tiene que elegir una: si elige la general,
 * el fiscal y el correo quedan en tablas distintas.
 *
 * Y LA TABLA QUE SOBREVIVE es la GENERAL, con sus CUATRO ejes: `document_type`
 * (que tabla es), `document_id` (que fila), `channel` (el TRANSPORTE) y
 * `message_type` (que mensaje).
 *
 * Los tests van SIN transaccion envolvente (`WithoutWrappingTransaction`): un
 * `migrate:rollback` DENTRO de una transaccion la aborta entera, porque el
 * DDL de PostgreSQL no vive dentro de la transaccion que la prueba abrio.
 */
uses(WithoutWrappingTransaction::class);

/**
 * EL ACUSE FISCAL SE MUEVE A LA TABLA GENERAL, Y LA TABLA VIEJA DESAPARECE.
 *
 * REGLA que fija: *las filas del acuse fiscal se MUEVEN, con su estado y sus
 * instantes intactos*. Un `sent` del acuse fiscal sigue siendo un `sent` (un
 * hecho), y ahora lo dice la tabla que lo dice de todos. Y la tabla vieja deja
 * de existir: un acuse es una cosa, y una cosa vive en una tabla.
 */
test('test_el_acuse_fiscal_se_mueve_a_la_tabla_general_y_la_tabla_vieja_desaparece', function () {
    $escenario = PosFixture::escenario();
    $documentId = ReceiptFixture::documento((int) $escenario['store_id']);

    // 1. LA VUELTA ATRAS: la tabla del acuse fiscal vuelve a existir (es lo
    //    que hace el `down()` de la migracion).
    //
    //    Y NO SE SUPONE QUE LA MIGRACION DEL ACUSE SEA LA ULTIMA: detras
    //    viene la del prestamo (y detras vendra la que sea). Volver atras
    //    "la ultima" es volver atras la de otro. Se vuelve atras HASTA QUE
    //    la tabla del acuse fiscal vuelva a existir: ni una migracion mas
    //    (que dejaria el prestamo a medias), ni una menos (que no llegaria).
    //
    //    Y EL LIMITE es una red: cinco pasos son mas que las migraciones que
    //    hay detras de la del acuse, y sialguna vez no llegara, el
    //    `expect` de abajo lo dice en vez de comerse el esquema.
    $pasos = 0;

    while (! Schema::hasTable('fiscal_document_deliveries') && $pasos < 5) {
        Artisan::call('migrate:rollback', ['--step' => 1]);
        $pasos++;
    }

    expect(Schema::hasTable('fiscal_document_deliveries'))->toBeTrue();

    // 2. Un ACUSE FISCAL escrito: una entrega que llego, con su instante y su
    //    contador de intentos.
    DB::table('fiscal_document_deliveries')->insert([
        'fiscal_document_id' => $documentId,
        'channel' => 'email',
        'address' => 'cliente@comprobante.test',
        'status' => 'sent',
        'attempts' => 2,
        'sent_at' => now(),
        'created_at' => now()->subHour(),
        'updated_at' => now(),
    ]);

    // 3. LA MIGRACION: las filas se MUEVEN y la tabla vieja desaparece.
    Artisan::call('migrate');

    expect(Schema::hasTable('fiscal_document_deliveries'))->toBeFalse();

    // 4. Y LA FILA esta en la tabla general, con sus cuatro ejes y su estado.
    $movido = DB::table('document_deliveries')
        ->where('document_type', 'fiscal_document')
        ->first();

    expect($movido)->not->toBeNull()
        ->and((int) $movido->document_id)->toBe($documentId)
        ->and((string) $movido->channel)->toBe('email')
        ->and((string) $movido->message_type)->toBe('receipt')
        ->and((string) $movido->address)->toBe('cliente@comprobante.test')
        ->and((string) $movido->status)->toBe('sent')
        ->and((int) $movido->attempts)->toBe(2)
        ->and($movido->sent_at)->not->toBeNull()
        ->and($movido->delivered_at)->toBeNull();
});
