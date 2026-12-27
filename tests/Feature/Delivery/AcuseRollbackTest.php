<?php

use Illuminate\Support\Facades\DB;

/**
 * F3-76 — LA VUELTA ATRAS DEL ACUSE DICE QUE FILA LA IMPIDE.
 *
 * REGLA que fija este fichero: *la vuelta atras del acuse no se hace a costa
 * de un HECHO, y dice por que*.
 *
 * Y EL CASO: la clave del acuse paso de tres columnas (documento, canal) a
 * cuatro (documento, canal, mensaje), porque un documento puede tener varios
 * mensajes por el mismo canal (el aviso del alta y el de su caducidad). Y la
 * vuelta atras NO puede reconstruir la clave de tres columnas si hay dos
 * mensajes: la fila de mas es un HECHO escrito, y un hecho no se borra.
 *
 * Y POR QUE NO SE RESUELVE SOLO: la fila repetida tiene que estar ARCHIVADA
 * antes, y archivar un acuse es otro trabajo (el propio `document_deliveries`
 * lo dice: "un acuse NUNCA se borra: se archiva, si alguna vez hace falta, y
 * eso es otro trabajo"). Asi que la migracion RECHAZA la vuelta atras y NOMBRA
 * la fila que lo impide, en vez de dejar que PostgreSQL falle con un error de
 * clave que no dice nada.
 */
test('test_la_vuelta_atras_dice_que_fila_impide_rehacer_la_clave_de_tres_columnas', function () {
    // 1. LA MIGRACION DEL TIPO DE MENSAJE, tal cual la corre el migrador.
    $migracion = require base_path('database/migrations/2026_12_27_000002_add_message_type_to_document_deliveries_table.php');

    // 2. DOS MENSAJES del mismo documento por el mismo canal: el aviso del
    //    alta y el aviso de la caducidad.
    DB::table('document_deliveries')->insert([
        [
            'document_type' => 'enrollment_request',
            'document_id' => 7,
            'channel' => 'email',
            'message_type' => 'registration',
            'address' => 'ana@example.com',
            'status' => 'sent',
            'attempts' => 1,
            'sent_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ],
        [
            'document_type' => 'enrollment_request',
            'document_id' => 7,
            'channel' => 'email',
            'message_type' => 'expiry',
            'address' => 'ana@example.com',
            'status' => 'sent',
            'attempts' => 1,
            'sent_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ],
    ]);

    // 3. LA VUELTA ATRAS SE RECHAZA, Y DICE POR QUE (y por quien).
    $fallo = null;

    try {
        $migracion->down();
    } catch (Throwable $e) {
        $fallo = $e;
    }

    expect($fallo)->toBeInstanceOf(RuntimeException::class)
        ->and($fallo->getMessage())->toContain('enrollment_request')
        ->and($fallo->getMessage())->toContain('archivada');

    // 4. Y NADA SE HA MOVIDO: la rechazada deja la base como estaba (la
    //    guardia va ANTES de tocar nada).
    expect(DB::table('document_deliveries')->count())->toBe(2)
        ->and(DB::table('document_deliveries')->where('message_type', 'expiry')->count())->toBe(1);
});
