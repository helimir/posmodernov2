<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M37 — el NUMERO de la transferencia, y la secuencia que lo reparte.
 *
 * El esquema de la M29 (la cabecera y sus lineas) no tenia numero: el legacy
 * multiplicaba una compra por cada articulo y la "referencia" que tecleaba
 * el usuario era lo unico que identificaba el traslado. Aqui la transferencia
 * es UN documento del v2, y un documento tiene numero: el que lo identifica
 * y el que NO se repite.
 *
 * La secuencia es de POSTGRES (`transfer_number_seq`) y no un contador de la
 * tabla: el numero se reparte con `nextval`, que es ATOMICO (dos operaciones
 * simultaneas no se pueden llevar el mismo numero), y el indice UNICO de la
 * columna es la ultima red: si dos numeros se repitieran, la base no lo
 * deja pasar.
 *
 * Y LA COLUMNA es NULLABLE: las transferencias que hubiera antes de esta
 * migracion no tienen numero, y una fila sin numero no es un numero
 * repetido (en PostgreSQL los NULL no chocan entre si en un indice unico).
 *
 * Y LA SECUENCIA NO SE REINICIA CON LA TABLA: un `TRUNCATE ... RESTART
 * IDENTITY` deja la secuencia donde estaba, y un numero que se vuelve a dar
 * seria un numero repetido.
 */
return new class extends Migration
{
    /**
     * El nombre de la secuencia que reparte los numeros.
     */
    private const SECUENCIA = 'transfer_number_seq';

    public function up(): void
    {
        Schema::table('transfers', function (Blueprint $table) {
            // EL NUMERO del v2: `TR-000001`. Unico en todo el sistema: dos
            // transferencias no pueden llevar el mismo numero.
            $table->string('number', 20)->nullable();
            $table->unique('number');
        });

        DB::statement('CREATE SEQUENCE IF NOT EXISTS '.self::SECUENCIA.' AS BIGINT START WITH 1 INCREMENT BY 1');
    }

    public function down(): void
    {
        DB::statement('DROP SEQUENCE IF EXISTS '.self::SECUENCIA);

        Schema::table('transfers', function (Blueprint $table) {
            $table->dropUnique(['number']);
            $table->dropColumn('number');
        });
    }
};
