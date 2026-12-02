<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Los MEDIOS DE PAGO de la tienda de demostracion.
 *
 * REGLA que fija este sembrador: *la tienda de demostracion declara SUS
 * medios de pago*.
 *
 * El maestro de medios de pago (`PaymentMethodSeeder`) siembra el de CREDITO,
 * que es parte del MODELO (sin el, la caja no puede vender a credito). Los
 * demas los declara cada NEGOCIO, y la tienda de demostracion es un
 * negocio: ya declara su moneda, su plan de cuentas, sus piezas de caja, su
 * destino de impresion y su catalogo. Le faltaba lo ULTIMO que un mostrador
 * necesita para cobrar de verdad: el EFECTIVO.
 *
 * Y POR QUE IMPORTA: sin un medio de pago de tipo `cash`, la caja de
 * demostracion NO PUEDE COBRAR EN EFECTIVO, y el E2E del cajero (que cobra
 * en efectivo, como el mostrador) no tendria contra que cobrar. El comando de
 * humo se lo inventaba en cada ejecucion, y un dato del NEGOCIO que se
 * escribe en caliente es un dato que nadie ha declarado.
 *
 * Y SOLO PARA LA TIENDA DE DEMOSTRACION: los demas negocios declaran los
 * suyos, y sembrar el efectivo en todas las tiendas inventaria una
 * configuracion que nadie ha decidido.
 *
 * El TIPO es DATO, no codigo (`payment_methods.type`): cambiar de medio de
 * pago es INSERTAR FILAS, no tocar el motor (ADR-0003).
 *
 * Es IDEMPOTENTE: el maestro se apoya en la restriccion unica del `code`, y
 * el vinculo por tienda NO tiene ninguna, asi que se busca por su clave
 * natural antes de escribirse. Sembrar dos veces no puede dejar dos vinculos
 * del mismo metodo en la misma tienda.
 */
class DemoPaymentMethodSeeder extends Seeder
{
    /**
     * La clave natural de la tienda de demostracion.
     */
    private const CODE_NAME = 'DEMO';

    /**
     * El codigo del medio de pago de EFECTIVO.
     */
    public const CODIGO_EFECTIVO = 'EFECTIVO';

    /**
     * El TIPO del medio de pago de EFECTIVO.
     *
     * El tipo es lo que decide si un pago es un COBRO o es DEUDA, y el
     * efectivo es un cobro por definicion.
     */
    public const TIPO_EFECTIVO = 'cash';

    /**
     * Siembra el medio de pago de efectivo y lo vincula a la tienda de
     * demostracion.
     */
    public function run(): void
    {
        $storeId = DB::table('stores')->where('code_name', self::CODE_NAME)->value('id');

        if ($storeId === null) {
            $this->command?->warn('No hay tienda de demostracion: no se siembran sus medios de pago.');

            return;
        }

        $ahora = now();

        DB::table('payment_methods')->upsert([
            [
                'code' => self::CODIGO_EFECTIVO,
                'name' => 'Efectivo',
                'type' => self::TIPO_EFECTIVO,
                'created_at' => $ahora,
                'updated_at' => $ahora,
            ],
        ], ['code'], ['name', 'type', 'updated_at']);

        $medioId = (int) DB::table('payment_methods')->where('code', self::CODIGO_EFECTIVO)->value('id');

        $vinculo = DB::table('payment_method_stores')
            ->where('payment_method_id', $medioId)
            ->where('store_id', (int) $storeId)
            ->value('id');

        if ($vinculo === null) {
            DB::table('payment_method_stores')->insert([
                'payment_method_id' => $medioId,
                'store_id' => (int) $storeId,
                'status' => 'active',
                'sort_order' => 0,
                'created_at' => $ahora,
                'updated_at' => $ahora,
            ]);

            return;
        }

        DB::table('payment_method_stores')->where('id', $vinculo)->update([
            'status' => 'active',
            'updated_at' => $ahora,
        ]);
    }
}
