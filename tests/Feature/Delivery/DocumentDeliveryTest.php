<?php

use App\Domain\Delivery\DocumentDelivery;
use App\Domain\Exceptions\DomainException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * F3-73a — EL ACUSE: una fila por (documento, canal) que dice si llego.
 *
 * REGLA que fija este fichero: *el ACUSE es una fila por documento y canal, y
 * dice SI LLEGO y con que resultado*.
 *
 * Y POR QUE HACE FALTA: la DEUDA con nombre ("EL CORREO DE LA COTIZACION NO
 * TIENE ACUSE") no es que el correo no se envie: es que nadie sabe si llego.
 * Sin una fila que lo diga, un correo que se perdio se pierde en silencio, y
 * un correo que llego no se puede distinguir de uno que no.
 *
 * Y LA MAQUINARIA ES GENERAL: el acuse habla de un DOCUMENTO y un CANAL, no
 * de una tabla concreta. Hoy lo usa el aviso del alta; mañana lo adoptara el
 * correo de la cotizacion, sin cambiar una sola linea del acuse.
 *
 * Y EL ACUSE ES APPEND-ONLY: un acuse RESUELTO es un hecho (se intento, con
 * que resultado), y los hechos no se editan. Lo prohibe la BASE DE DATOS, no
 * la aplicacion: un trigger, como el de `audit_logs`.
 */
beforeEach(function () {
    $this->delivery = app(DocumentDelivery::class);
});

/**
 * EL ACUSE ES UNA FILA POR DOCUMENTO Y CANAL: abrirlo dos veces no hace dos.
 *
 * REGLA que fija: *un acuse por (documento, canal)*. Un segundo acuse del
 * mismo documento y del mismo canal seria una segunda verdad sobre la misma
 * entrega, y dos verdades no se pueden defender.
 */
test('test_el_acuse_es_una_fila_por_documento_y_canal', function () {
    $acuse = $this->delivery->abrir('enrollment_request', 7, DocumentDelivery::CANAL_CORREO, 'ana@example.com');

    expect($acuse)->not->toBeNull()
        ->and((int) $acuse->id)->toBeGreaterThan(0)
        ->and((string) $acuse->status)->toBe('pending')
        ->and((string) $acuse->document_type)->toBe('enrollment_request')
        ->and((int) $acuse->document_id)->toBe(7)
        ->and((string) $acuse->address)->toBe('ana@example.com');

    // Y ABRIRLO OTRA VEZ no crea otra fila: el mismo acuse.
    $otro = $this->delivery->abrir('enrollment_request', 7, DocumentDelivery::CANAL_CORREO, 'ana@example.com');

    expect((int) $otro->id)->toBe((int) $acuse->id)
        ->and(DB::table('document_deliveries')->count())->toBe(1);
});

/**
 * EL ACUSE RESUELTO NO SE EDITA NI SE BORRA: es un hecho.
 *
 * REGLA que fija: *un acuse resuelto es un hecho, y los hechos no se
 * editan*. Lo prohibe la BASE DE DATOS (un trigger), no la aplicacion: una
 * regla que solo vive en el codigo la Puede saltar el codigo que la escribe.
 */
test('test_un_acuse_resuelto_no_se_edita_ni_se_borra', function () {
    $acuse = $this->delivery->abrir('enrollment_request', 7, DocumentDelivery::CANAL_CORREO, 'ana@example.com');

    $this->delivery->reclamar((int) $acuse->id);
    $this->delivery->marcarEnviado((int) $acuse->id);

    // 1. Un UPDATE sobre el acuse RESUELTO falla: el hecho ya esta escrito.
    //
    // Y LA SENTENCIA VA EN UN SAVEPOINT: un error de PostgreSQL aborta la
    // transaccion entera, y sin el savepoint el resto del test no podria
    // seguir mirando.
    expect(fn () => DB::transaction(function () use ($acuse): void {
        DB::table('document_deliveries')
            ->where('id', (int) $acuse->id)
            ->update(['address' => 'otro@example.com']);
    }))->toThrow(QueryException::class);

    // 2. Y un DELETE tambien: un acuse no se borra para que el historico quede
    //    limpio. Se archiva, si alguna vez hace falta, y eso es otro trabajo.
    expect(fn () => DB::transaction(function () use ($acuse): void {
        DB::table('document_deliveries')->where('id', (int) $acuse->id)->delete();
    }))->toThrow(QueryException::class);

    // 3. Y el acuse sigue siendo el que era.
    $intacto = DB::table('document_deliveries')->where('id', (int) $acuse->id)->first();

    expect((string) $intacto->address)->toBe('ana@example.com')
        ->and((string) $intacto->status)->toBe('sent');
});

/**
 * EL RECLAMO DEL ACUSE ES ATOMICO: solo un trabajo envia.
 *
 * REGLA que fija: *el reclamo es una sola sentencia*. Dos trabajos del mismo
 * acuse (el automatico y el reintento, o dos pasadas del reproductor) no
 * pueden mandar el mismo correo dos veces.
 */
test('test_el_reclamo_del_acuse_es_atomico', function () {
    $acuse = $this->delivery->abrir('enrollment_request', 7, DocumentDelivery::CANAL_CORREO, 'ana@example.com');

    $primero = $this->delivery->reclamar((int) $acuse->id);
    $segundo = $this->delivery->reclamar((int) $acuse->id);

    expect($primero)->not->toBeNull()
        ->and((string) $primero->status)->toBe('sending')
        ->and($segundo)->toBeNull()
        ->and((int) DB::table('document_deliveries')->where('id', (int) $acuse->id)->value('attempts'))->toBe(1);
});

/**
 * UN ACUSE EN CURSO CON EL LEASE CADUCADO SE VUELVE A RECLAMAR.
 *
 * REGLA que fija: *un acuse en `sending` no es un callejon sin salida*. Si el
 * proceso muere en pleno envio, el lease caduca y el reproductor lo recoge:
 * sin lease, esa entrega se perdia para siempre.
 */
test('test_el_acuse_con_el_lease_caducado_se_vuelve_a_reclamar', function () {
    $acuseId = DB::table('document_deliveries')->insertGetId([
        'document_type' => 'enrollment_request',
        'document_id' => 7,
        'channel' => DocumentDelivery::CANAL_CORREO,
        'address' => 'ana@example.com',
        'status' => 'sending',
        'attempts' => 1,
        'lease_expires_at' => now()->subMinute(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $reclamado = $this->delivery->reclamar($acuseId);

    expect($reclamado)->not->toBeNull()
        ->and((int) $reclamado->attempts)->toBe(2)
        ->and((string) $reclamado->status)->toBe('sending');
});

/**
 * EL ACUSE QUE AGOTA LOS INTENTOS QUEDA MUERTO, Y NO SE REARMA.
 *
 * REGLA que fija: *los intentos tienen TOPE*. Sin el, un transporte caido
 * reintentaria para siempre. Al tope el acuse queda `dead`: no se reintenta y
 * no se pierde en silencio, queda escrito con su motivo.
 */
test('test_el_acuse_que_agota_los_intentos_queda_muerto_y_no_se_rearma', function () {
    $acuseId = DB::table('document_deliveries')->insertGetId([
        'document_type' => 'enrollment_request',
        'document_id' => 7,
        'channel' => DocumentDelivery::CANAL_CORREO,
        'address' => 'ana@example.com',
        'status' => 'sending',
        'attempts' => DocumentDelivery::MAX_INTENTOS,
        'lease_expires_at' => now()->addMinutes(5),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->delivery->marcarFallido($acuseId, 'El transporte no acepto el envio.');

    $muerto = DB::table('document_deliveries')->where('id', $acuseId)->first();

    expect((string) $muerto->status)->toBe('dead')
        ->and((string) $muerto->failure_reason)->toContain('intentos')
        ->and($muerto->failed_at)->not->toBeNull();

    // Y ABRIRLO NO LO REARMA: un acuse muerto no se reintenta solo.
    $this->delivery->abrir('enrollment_request', 7, DocumentDelivery::CANAL_CORREO, 'ana@example.com');

    expect((string) DB::table('document_deliveries')->where('id', $acuseId)->value('status'))->toBe('dead')
        ->and((int) DB::table('document_deliveries')->where('id', $acuseId)->value('attempts'))->toBe(DocumentDelivery::MAX_INTENTOS);
});

/**
 * EL ACUSE SOLO DICE QUE LLEGO CUANDO EL TRANSPORTE LO ACEPTO.
 *
 * REGLA que fija: *el acuse dice lo que el TRANSPORTE sabe, y solo eso*. No
 * hay confirmacion de entrega, asi que el instante de la entrega es `null` y
 * no existe un estado `delivered`: un acuse que dice `delivered` sin saberlo
 * es una mentira.
 */
test('test_el_acuse_solo_dice_que_llego_cuando_el_transporte_lo_acepto', function () {
    $acuse = $this->delivery->abrir('enrollment_request', 7, DocumentDelivery::CANAL_CORREO, 'ana@example.com');

    // 1. Antes del envio, NO llego.
    expect($this->delivery->llego('enrollment_request', 7, DocumentDelivery::CANAL_CORREO))->toBeFalse();

    // 2. Y cuando el transporte lo acepta, SI.
    $this->delivery->reclamar((int) $acuse->id);
    $this->delivery->marcarEnviado((int) $acuse->id);

    expect($this->delivery->llego('enrollment_request', 7, DocumentDelivery::CANAL_CORREO))->toBeTrue();

    $enviado = DB::table('document_deliveries')->where('id', (int) $acuse->id)->first();

    // 3. Y el instante de la ENTREGA REAL no existe: nadie lo confirma.
    expect($enviado->sent_at)->not->toBeNull()
        ->and($enviado->delivered_at)->toBeNull()
        ->and((string) $enviado->status)->not->toBe('delivered');
});

/**
 * EL ACUSE QUE NO EXISTE NO SE PUEDE MARCAR: lo dice el codigo del dominio.
 *
 * REGLA que fija: *el fallo del dominio es un CODIGO*. El acuse que no existe
 * es un fallo de OPERADOR (lo ve el que lee el log), asi que su frase viaja
 * en el `detail` del codigo y no en el catalogo.
 */
test('test_el_acuse_que_no_existe_no_se_puede_marcar', function () {
    $fallo = null;

    try {
        $this->delivery->marcarEnviado(9999);
    } catch (DomainException $e) {
        $fallo = $e;
    }

    expect($fallo)->toBeInstanceOf(DomainException::class)
        ->and($fallo->errorCode())->toBe('domain.delivery.diagnostico.acuse_inexistente');
});
