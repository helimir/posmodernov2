<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M60 - la CAMPANA de tarjetas: el lote declarado, y las tarjetas que emite.
 *
 * REGLA que fija esta migracion: *una campana es un LOTE DECLARADO*. La
 * tienda declara su nombre, cuantas tarjetas, el saldo que concede cada una, la
 * caducidad y la categoria donde se carga su promocion; y la campana EMITE
 * las tarjetas (un codigo por tarjeta, en el libro de cada una, como
 * `issued`).
 *
 * Y LO QUE HAY EN LA CABECERA, Y POR QUE:
 *
 *  - `store_id`: la tienda es parte de la identidad. Una campana es de una
 *    tienda, y la de otra no se ve.
 *  - `name`: como la llama el negocio. Un lote sin nombre no se puede
 *    seguir, y una campana que no se puede seguir no es una campana.
 *  - `card_count`: CUANTAS tarjetas emite la campana. Es lo DECLARADO, no lo
 *    contado: el conteo real sale de las tarjetas, y un contador guardado en
 *    la cabecera es una segunda verdad que se desincroniza.
 *  - `granted_amount`: el SALDO que concede cada tarjeta. Es DECLARADO
 *    (la campana es una oferta) y no se toca al vender: lo que el cliente
 *    paga en el mostrador es un hecho del mostrador.
 *  - `expires_at`: la CADUCIDAD de las tarjetas de la campana.
 *  - `promotion_expense_category_id`: la CATEGORIA de gasto donde se carga la
 *    PROMOCION de la campana. Y POR QUE UNA CATEGORIA Y NO UNA CUENTA: la
 *    cuenta en la que se carga un gasto es un DATO del negocio
 *    (`expense_categories.account_code`), y el dominio no inventa un plan de
 *    cuentas. Y POR QUE UNA FK: una categoria que se renombra no rompe la
 *    campana, y una campana es una declaracion del negocio, no un texto.
 *
 * Y EN `gift_cards`:
 *
 *  - `campaign_id`: la campana a la que pertenece la tarjeta. `NULL` para las
 *    tarjetas que no son de ninguna campana (las que se venden en el
 *    mostrador). Y NO se puede borrar una campana con tarjetas encima: una
 *    campana sin tarjetas ya no es una campana.
 *  - El ESTADO gana un valor: `issued` (emitida y TODAVIA NO VENDIDA). Y POR
 *    QUE: una tarjeta que no se ha vendido es un PAPEL con un numero, no un
 *    pasivo, y su estado lo dice para que no se pueda usar como forma de pago.
 *
 * Y LOS IMPORTES son `numeric(25,4)`: los mismos que los de la tarjeta, y el
 * dinero es `BigDecimal` en el codigo, nunca `float`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gift_card_campaigns', function (Blueprint $table) {
            $table->id();

            // LA TIENDA ES PARTE DE LA IDENTIDAD: una campana es de una
            // tienda, y la de otra no se ve ni se puede vender.
            $table->foreignId('store_id')->index()->constrained('stores')->restrictOnDelete();

            // COMO LA LLAMA EL NEGOCIO: un lote sin nombre no se puede seguir.
            $table->string('name', 150);

            // CUANTAS tarjetas emite: lo DECLARADO, no lo contado.
            $table->unsignedInteger('card_count');

            // El SALDO que concede cada tarjeta.
            $table->decimal('granted_amount', 25, 4)->default(0);

            // La CADUCIDAD de las tarjetas de la campana.
            $table->date('expires_at')->nullable();

            // LA CATEGORIA donde se carga la promocion: un dato del negocio.
            $table->foreignId('promotion_expense_category_id')
                ->index()
                ->constrained('expense_categories')
                ->restrictOnDelete();

            // Quien declaro la campana: una persona del equipo.
            $table->foreignId('created_by')->nullable()->index()->constrained('users')->nullOnDelete();

            $table->timestamps();
        });

        Schema::table('gift_cards', function (Blueprint $table) {
            // LA CAMPANA de la tarjeta: `NULL` para las que no son de ninguna.
            $table->foreignId('campaign_id')
                ->nullable()
                ->index()
                ->constrained('gift_card_campaigns')
                ->restrictOnDelete();
        });

        // EL ESTADO de la tarjeta gana un valor: `issued` (emitida y todavia
        // NO VENDIDA).
        //
        // Y POR QUE CON SQL CRUDO: el estado de la tarjeta es una lista
        // CERRADA (el `check` de Postgres), y cambiarla es cambiar el
        // constraint, no el tipo de la columna.
        DB::statement('ALTER TABLE gift_cards DROP CONSTRAINT IF EXISTS gift_cards_status_check');
        DB::statement('ALTER TABLE gift_cards ALTER COLUMN status TYPE varchar(255)');
        DB::statement(
            "ALTER TABLE gift_cards ADD CONSTRAINT gift_cards_status_check CHECK (status IN ('issued', 'active', 'expired', 'cancelled'))"
        );
    }

    public function down(): void
    {
        Schema::table('gift_cards', function (Blueprint $table) {
            $table->dropForeign(['campaign_id']);
            $table->dropColumn('campaign_id');
        });

        DB::statement('ALTER TABLE gift_cards DROP CONSTRAINT IF EXISTS gift_cards_status_check');
        DB::statement('ALTER TABLE gift_cards ALTER COLUMN status TYPE varchar(255)');
        DB::statement(
            "ALTER TABLE gift_cards ADD CONSTRAINT gift_cards_status_check CHECK (status IN ('active', 'expired', 'cancelled'))"
        );

        Schema::dropIfExists('gift_card_campaigns');
    }
};
