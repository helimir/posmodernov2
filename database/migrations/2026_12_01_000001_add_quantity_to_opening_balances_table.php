<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M46 — la CANTIDAD del saldo de stock: la cifra certificada del stock son
 * DOS numeros.
 *
 * EL `amount` de `opening_balances` es DINERO en las tres familias que no son
 * stock (el saldo del cliente, la deuda del proveedor y el saldo de caja). En
 * el stock, el `amount` era la CANTIDAD: un contador, no un saldo. Y un
 * contador no es un valor: el legacy NO tiene el valor del inventario (el
 * contador esta en `product_to_store.quantity_in_stock`, y del precio no hay
 * nada).
 *
 * POR QUE LA CANTIDAD GANA SU PROPIA COLUMNA: porque el `amount` del stock
 * pasa a ser el VALOR certificado, y el valor se compara con dinero. Un
 * `amount` que unas veces son unidades y otras veces son pesos es un `amount`
 * que nadie puede sumar.
 *
 * Y LA COHERENCIA ES DEL ESQUEMA, como la de `kind`: el stock EXIGE su
 * cantidad y las otras tres la PROHIBEN. Los CHECK de `kind` ya dicen que un
 * saldo de stock no puede llevar la FK de un cliente; estos dicen lo mismo de
 * la cantidad: la cantidad es del stock y de nadie mas.
 *
 * EL TRASPASO DE LOS DATOS QUE YA HUBIERA: el `amount` viejo del stock era el
 * CONTADOR, asi que se copia a la columna nueva (dato real, no se pierde). Y
 * el `amount` pasa a valer CERO: el VALOR no se inventa, lo certify la
 * direccion financiera del cliente (el legacy no lo tiene), asi que ese saldo
 * hay que recertificarlo antes de aplicarlo.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('opening_balances', function (Blueprint $table): void {
            $table->decimal('quantity', 25, 4)->nullable();
        });

        // EL CONTADOR VIEJO: el `amount` del stock era la cantidad. Se copia a
        // su columna ANTES de que el `amount` pase a ser el valor.
        DB::statement("UPDATE opening_balances SET quantity = amount WHERE kind = 'stock'");

        // Y EL VALOR NO SE INVENTA: el legacy solo tiene el contador. El
        // saldo queda en cero, con la nota que dice lo que hay que hacer.
        DB::statement(
            <<<'SQL'
            UPDATE opening_balances
               SET amount = 0.0000,
                   note = LEFT(
                       COALESCE(note, '') || ' | El VALOR del stock lo certify la direccion financiera del cliente: el legacy solo tiene el CONTADOR de existencias. Recertifique el valor antes de aplicar.',
                       255
                   )
             WHERE kind = 'stock'
            SQL
        );

        // LA COHERENCIA: el stock EXIGE su cantidad...
        DB::statement(
            'ALTER TABLE opening_balances ADD CONSTRAINT opening_balances_kind_stock_quantity_coherence '
            ."CHECK (kind <> 'stock' OR quantity IS NOT NULL)"
        );

        // ...y las otras tres la PROHIBEN: su `amount` es dinero, y una
        // cantidad no es dinero.
        DB::statement(
            'ALTER TABLE opening_balances ADD CONSTRAINT opening_balances_kind_non_stock_quantity_coherence '
            ."CHECK (kind = 'stock' OR quantity IS NULL)"
        );
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE opening_balances DROP CONSTRAINT IF EXISTS opening_balances_kind_non_stock_quantity_coherence');
        DB::statement('ALTER TABLE opening_balances DROP CONSTRAINT IF EXISTS opening_balances_kind_stock_quantity_coherence');

        Schema::table('opening_balances', function (Blueprint $table): void {
            $table->dropColumn('quantity');
        });

        // Y el `amount` del stock NO se puede recuperar: era el CONTADOR, y el
        // VALOR certificado no estaba (el legacy no lo tiene). La vuelta atras
        // devuelve el esquema, no los datos: los saldos de stock hay que
        // volver a cargarlos.
    }
};
