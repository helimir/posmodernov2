<?php

namespace Tests\Fixtures;

use App\Models\Customer;
use Illuminate\Support\Facades\DB;

/**
 * El ESCENARIO de la ENTREGA del comprobante: un cliente con su correo y un
 * comprobante fiscal emitido, con su token publico.
 *
 * REGLA que fija este fixture: *el comprobante que se entrega se construye
 * con el perfil y la moneda de la tienda*, como el que emite el dominio. Un
 * comprobante de otra moneda o de otro perfil probaria una entrega que la
 * aplicacion no haria.
 *
 * Y EL TOKEN PUBLICO se acuña con el MISMO mecanismo que usa el dominio
 * (`PublicReceiptToken`), para que la prueba no mida un token inventado: lo
 * que se prueba es el mecanismo, con su URL y su longitud.
 */
final class ReceiptFixture
{
    /**
     * Un CLIENTE con su correo, con su ficha en la tienda.
     *
     * El CORREO es lo que hace que el comprobante se pueda entregar: sin el,
     * la entrega no se intenta (y el resultado lo dice).
     */
    public static function clienteConCorreo(int $storeId, ?string $correo = 'cliente@comprobante.test'): Customer
    {
        $cliente = Customer::query()->create([
            'name' => 'Cliente del comprobante',
            'tax_id' => 'V-REC-0001',
            'email' => $correo,
            'is_active' => true,
        ]);

        DB::table('customer_stores')->insert([
            'customer_id' => $cliente->id,
            'store_id' => $storeId,
            'status' => 'active',
            'sort_order' => 0,
            'balance' => '0.0000',
            'due' => '0.0000',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $cliente;
    }

    /**
     * Un COMPROBANTE fiscal de la tienda, con su cliente y su token publico.
     *
     * @param  string  $estado  `issued` o `draft`: un borrador no es un
     *                          comprobante, y no se entrega ni se consulta.
     */
    public static function documento(
        int $storeId,
        ?int $customerId = null,
        string $estado = 'issued',
    ): int {
        $profileId = DB::table('stores')->where('id', $storeId)->value('fiscal_profile_id');

        $currencyId = DB::table('fiscal_profiles')
            ->where('id', (int) $profileId)
            ->value('default_currency_id');

        $documentId = (int) DB::table('fiscal_documents')->insertGetId([
            'fiscal_profile_id' => (int) $profileId,
            'store_id' => $storeId,
            'document_type' => 'invoice',
            'status' => $estado,
            'number' => 9001,
            'issue_date' => PosFixture::businessDate($storeId),
            'issued_at' => $estado === 'issued' ? now() : null,
            'currency_id' => $currencyId === null ? null : (int) $currencyId,
            'customer_id' => $customerId,
            'subtotal' => '50.0000',
            'tax_total' => '8.0000',
            'total_amount' => '58.0000',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('fiscal_document_control_assignments')->insert([
            'fiscal_document_id' => $documentId,
            'control_number' => '00-00009001',
            'control_range_from' => 1,
            'control_range_to' => 9999,
            'control_assigned_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $documentId;
    }
}
