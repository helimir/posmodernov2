<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * M54 — el LIBRO DEL PROVEEDOR ACEPTA el MOVIMIENTO DE AJUSTE DE APERTURA.
 *
 * EL HUECO QUE ESTA MIGRACION CIERRA: el libro del proveedor (`supplier_ledger_entries`)
 * tiene el movimiento de APERTURA (el saldo certificado del corte), pero no
 * tiene el de AJUSTE. Y sin el, una certificacion del proveedor que se corrige
 * deja al libro con la cifra VIEJA: el libro se corrige (el asiento, con su
 * delta) y el mini-libro del proveedor se queda como estaba. Son DOS VERDADES,
 * y el que mide tiene que mirar los movimientos del proveedor, no solo los
 * asientos.
 *
 * Y EL AJUSTE ES UN MOVIMIENTO PROPIO, con su tipo: `opening_adjustment`. No es
 * una compra, ni una devolucion, ni un pago (los tres se derivan de sus
 * tablas), ni una apertura (la apertura es UNA por par (tienda, proveedor), y
 * el ajuste es OTRO hecho).
 *
 * Y EL TIPO es un ENUM DE POSTGRES (como el de la apertura), asi que el valor
 * nuevo entra con `ALTER TYPE ... ADD VALUE`: un enum no admite un `varchar`
 * con un `CHECK`, porque el conjunto es cerrado.
 *
 * Y EL `down()` NO QUITA EL VALOR: un valor de un enum de PostgreSQL no se
 * puede quitar (`ALTER TYPE ... DROP VALUE` no existe), y recrear el tipo se
 * lleva por delante los datos. El valor se deja de usar, y el tipo lo conserva.
 */
return new class extends Migration
{
    public function up(): void
    {
        // El `IF NOT EXISTS` hace la migracion idempotente: volver a correrla
        // sobre una base que ya lo tiene no falla.
        DB::statement("ALTER TYPE supplier_ledger_entry_type ADD VALUE IF NOT EXISTS 'opening_adjustment'");
    }

    public function down(): void
    {
        // Un enum de PostgreSQL no pierde valores: la operacion seria recrear
        // el tipo, y eso se lleva por delante los datos.
    }
};
