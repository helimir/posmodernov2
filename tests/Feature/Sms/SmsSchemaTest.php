<?php

use Database\Seeders\SmsProviderSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * F3-79-b — EL ESQUEMA DEL SMS: SU OUTBOX Y SUS TRANSPORTES.
 *
 * REGLA que fija este fichero: *el SMS se puede RECLAMAR (con lease), su estado
 * es UNO DE LOS CINCO, y un envio resuelto dice SIEMPRE lo que respondio el
 * transporte*.
 *
 * Y POR QUE EL ESQUEMA PROHIBE LOS IMPOSIBLES, y no solo el codigo: una regla
 * que solo vive en la aplicacion la puede saltar el codigo que la escribe (o
 * un script, o una consola). El `CHECK` lo prohibe en la base de datos.
 *
 * Y EL TRANSPORTE LOCAL NO TIENE CREDENCIALES, y su prefijo en `null` es una
 * configuracion **legitima**, no un olvido: es lo mismo que hace el canal
 * fiscal local con su `credential_env_prefix`.
 */
test('test_el_outbox_del_sms_tiene_el_lease_del_reclamo_y_los_intentos', function () {
    expect(Schema::hasColumn('sms_messages', 'lease_expires_at'))->toBeTrue()
        ->and(Schema::hasColumn('sms_messages', 'attempts'))->toBeTrue()
        ->and(Schema::hasColumn('sms_messages', 'sent_at'))->toBeTrue()
        ->and(Schema::hasColumn('sms_messages', 'response'))->toBeTrue()
        ->and(Schema::hasColumn('sms_messages', 'scheduled_at'))->toBeTrue();
});

/**
 * EL ESTADO ES UNO DE LOS CINCO, Y EL ESQUEMA PROHIBE LOS IMPOSIBLES.
 *
 * REGLA que fija: *un SMS esta PENDIENTE, EN CURSO, ENVIADO, FALLIDO o
 * MUERTO* (ADR-0009). Un estado inventado no entra: un estado que no existe
 * no se sabe lo que significa, y un envio con un estado imposible no se puede
 * ni leer ni reintentar.
 */
test('test_el_estado_del_sms_es_uno_de_los_cinco_y_el_esquema_prohibe_los_imposibles', function () {
    $base = [
        'mobile_number' => '+584121234567',
        'body' => 'Estimado cliente: le recordamos su saldo.',
        'created_at' => now(),
        'updated_at' => now(),
    ];

    // Y LA SENTENCIA VA EN UN SAVEPOINT: un error de PostgreSQL aborta la
    // transaccion entera, y sin el savepoint el resto del test no podria
    // seguir mirando.
    expect(fn () => DB::transaction(function () use ($base): void {
        DB::table('sms_messages')->insert($base + ['status' => 'inventado']);
    }))->toThrow(QueryException::class);
});

/**
 * EL ESTADO DICE QUE COLUMNAS VAN CON EL, Y EL ESQUEMA LO EXIGE.
 *
 * REGLA que fija: *un envio EN CURSO tiene lease (lo tiene un trabajo) y un
 * envio RESUELTO dice lo que respondio el transporte*. Un fallo sin motivo no
 * se puede corregir, y un `sent` sin lo que dijo el transporte no se puede
 * auditar.
 */
test('test_un_envio_en_curso_lleva_lease_y_un_envio_resuelto_dice_lo_que_respondio_el_transporte', function () {
    $base = [
        'mobile_number' => '+584121234567',
        'body' => 'Estimado cliente: le recordamos su saldo.',
        'created_at' => now(),
        'updated_at' => now(),
    ];

    // 1. UN ENVIO EN CURSO SIN LEASE no entra: el lease es lo que evita que dos
    //    trabajos manden el mismo SMS.
    expect(fn () => DB::transaction(function () use ($base): void {
        DB::table('sms_messages')->insert($base + ['status' => 'sending']);
    }))->toThrow(QueryException::class);

    // 2. Y UN ENVIO ENVIADO SIN LO QUE RESPONDIO EL TRANSPORTE tampoco.
    expect(fn () => DB::transaction(function () use ($base): void {
        DB::table('sms_messages')->insert($base + ['status' => 'sent', 'sent_at' => now()]);
    }))->toThrow(QueryException::class);

    // 3. Y UN ENVIO FALLIDO SIN MOTIVO tampoco: un fallo sin motivo no se
    //    puede corregir.
    expect(fn () => DB::transaction(function () use ($base): void {
        DB::table('sms_messages')->insert($base + ['status' => 'failed']);
    }))->toThrow(QueryException::class);

    // 4. Y EL QUE SI CUMPLE, ENTRA.
    $mensaje = DB::table('sms_messages')->insertGetId($base + [
        'status' => 'failed',
        'response' => 'El transporte rechazo el numero.',
    ]);

    expect($mensaje)->toBeGreaterThan(0)
        ->and((string) DB::table('sms_messages')->where('id', $mensaje)->value('status'))->toBe('failed');
});

/**
 * EL CATALOGO DE TRANSPORTES: EL LOCAL Y EL TWILIO.
 *
 * REGLA que fija: *el catalogo de transportes son el local y el Twilio*. El
 * local es el que no sale a la red (para que una instalacion sin credenciales
 * tenga el modulo vivo), y el Twilio es el primer transporte real (ADR-0009).
 *
 * Y LOS DEMAS DEL LEGACY NO ESTAN: sembrarlos afirmaria un canal que nadie ha
 * verificado.
 */
test('test_el_catalogo_de_transportes_es_el_local_y_el_twilio', function () {
    $this->seed(SmsProviderSeeder::class);

    $local = DB::table('sms_providers')->where('code', 'local')->first();
    $twilio = DB::table('sms_providers')->where('code', 'twilio')->first();

    expect($local)->not->toBeNull()
        ->and((string) $local->name)->not->toBe('')
        ->and((bool) $local->status)->toBeTrue()
        ->and((bool) $local->supports_scheduling)->toBeFalse()
        ->and($twilio)->not->toBeNull()
        ->and((string) $twilio->name)->not->toBe('')
        ->and((bool) $twilio->status)->toBeTrue()
        ->and((bool) $twilio->supports_scheduling)->toBeTrue()
        ->and(DB::table('sms_providers')->count())->toBe(2);
});

/**
 * LAS CREDENCIALES NO ENTRAN EN LA BASE: NI EL SECRETO, NI UN PREFIJO FALSO.
 *
 * REGLA que fija: *la fila del proveedor guarda el PREFIJO de la variable de
 * entorno, y el secreto se resuelve en runtime*. Y el transporte LOCAL no tiene
 * con que autenticarse, asi que su prefijo es `null`: una configuracion
 * **legitima**, no un olvido (y el esquema lo permite).
 */
test('test_las_credenciales_no_entran_en_la_base_y_el_prefijo_del_local_es_nulo', function () {
    $this->seed(SmsProviderSeeder::class);

    // 1. EL TWILIO guarda el PREFIJO, no el secreto.
    expect((string) DB::table('sms_providers')->where('code', 'twilio')->value('credential_env_prefix'))
        ->toBe('TWILIO');

    // 2. Y EL LOCAL NO TIENE PREFIJO, y el esquema lo PERMITE.
    $nullable = DB::select(
        "SELECT is_nullable FROM information_schema.columns
          WHERE table_schema = 'public' AND table_name = 'sms_providers'
            AND column_name = 'credential_env_prefix'"
    );

    expect((string) ($nullable[0]->is_nullable ?? ''))->toBe('YES')
        ->and(DB::table('sms_providers')->where('code', 'local')->value('credential_env_prefix'))->toBeNull();
});

/**
 * Y SEMBRAR DOS VECES NO DUPLICA NADA: el catalogo es idempotente.
 *
 * REGLA que fija: *el catalogo de transportes se puede sembrar otra vez*. El
 * `upsert` se apoya en la restriccion unica del `code`.
 */
test('test_sembrar_el_catalogo_de_transportes_dos_veces_no_duplica_nada', function () {
    $this->seed(SmsProviderSeeder::class);
    $this->seed(SmsProviderSeeder::class);

    expect(DB::table('sms_providers')->count())->toBe(2);
});
