<?php

namespace App\Domain\Stores;

use App\Domain\Accounting\DefaultChartOfAccounts;
use App\Domain\Accounting\TreasuryAccounts;
use App\Domain\Exceptions\DomainErrorCode;
use App\Domain\Exceptions\DomainException;
use App\Domain\Fiscal\StoreFiscalProfileResolver;
use Illuminate\Database\Connection;

/**
 * El ALTA de una TIENDA: lo que una tienda es cuando nace.
 *
 * REGLA que fija esta clase: *una tienda se da de alta CON SUS CINCO
 * PIEZAS, o no se da de alta*. Una tienda sin reloj no tiene dia de negocio,
 * una tienda sin inscripcion fiscal emite comprobantes sin identificativo
 * (art. 8.4), una tienda sin plan de cuentas no cobra y una tienda sin medio
 * de pago en efectivo no cobra en efectivo. Por eso el alta es UNA
 * TRANSACCION: media tienda es una tienda que nadie puede usar y que nadie
 * sabe quien dejo a medias.
 *
 * Y LAS CINCO PIEZAS, Y DE DONDE SALE CADA UNA:
 *
 *  - el NOMBRE y el CODIGO NATURAL (`code_name`), que es su clave natural: el
 *    codigo se NORMALIZA (en mayusculas, sin espacios), como los codigos
 *    contables, porque un codigo tecleado de dos maneras es dos tiendas;
 *  - el PAIS, del que salen la MONEDA y el PERFIL FISCAL (el vigente de su
 *    pais, con el mismo resolutor que usa la caja);
 *  - la CONFIGURACION (`store_settings`), con la zona horaria DEL PAIS: el
 *    reloj del negocio es un dato de la tienda, y la zona horaria del pais es
 *    DATO, no un literal del codigo;
 *  - la INSCRIPCION FISCAL, con el identificativo que declara quien la da de
 *    alta y con el esquema que declara su perfil; y
 *  - el PLAN DE CUENTAS por defecto y el MEDIO DE PAGO EN EFECTIVO, que son
 *    la CONFIGURACION MINIMA con la que la caja cobra.
 *
 * Y LO QUE EL ALTA NO INVENTA:
 *
 *  - NI UNA CUENTA DE CAJA (`bank_accounts`): la cuenta de caja de una
 *    tienda es un SALDO, y un saldo lo firma una persona. Crearla aqui
 *    haria que la puerta del arranque pidiera certificar un cero que el
 *    sistema se invento;
 *  - NI UNA SERIE FISCAL: el rango de numeracion lo concede una autoridad, y
 *    se declara en la administracion fiscal;
 *  - NI UN SALDO: ni de stock, ni de clientes, ni de proveedores. Eso es la
 *    certificacion de la direccion financiera, y es un acto humano.
 *
 * Y LA TIENDA DE DEMOSTRACION SIGUE SIENDO LA DE DEMOSTRACION: su codigo
 * natural no se puede tomar, y la regla de que tienda cuenta es la de
 * `BusinessStores`.
 */
final readonly class StoreEnrollment
{
    /**
     * El CODIGO del medio de pago EN EFECTIVO: su clave natural en el
     * maestro de medios de pago.
     *
     * Y LO DECLARA EL DOMINIO: el maestro de medios de pago es del NEGOCIO
     * (lo comparten todas sus tiendas) y el estado es de cada tienda. El
     * sembrador de demostracion apunta aqui, y no al reves.
     */
    public const CODIGO_MEDIO_EFECTIVO = 'EFECTIVO';

    /**
     * El TIPO del medio de pago en efectivo: un COBRO, no una deuda.
     *
     * Y ES EL MISMO VOCABULARIO que usa la tesoreria: el efectivo de la
     * caja es el mismo tipo de pago.
     */
    public const TIPO_MEDIO_EFECTIVO = TreasuryAccounts::PAGO_CAJA;

    /**
     * El NOMBRE del medio de pago en efectivo: el texto que ve la persona.
     */
    public const NOMBRE_MEDIO_EFECTIVO = 'Efectivo';

    public function __construct(private Connection $connection) {}

    /**
     * Da de alta una tienda y devuelve su identificador.
     *
     * @param  string  $name  El nombre de la tienda.
     * @param  string  $codeName  El codigo NATURAL de la tienda.
     * @param  int  $countryId  El pais del que salen la moneda y el regimen.
     * @param  string  $taxId  El identificativo fiscal del emisor.
     *
     * @throws DomainException Cuando el codigo natural ya esta en uso, cuando
     *                         es el de la tienda de demostracion, o cuando
     *                         el pais no tiene perfil fiscal vigente.
     */
    public function enroll(string $name, string $codeName, int $countryId, string $taxId): int
    {
        $nombre = trim($name);
        $codigo = $this->normaliza($codeName);
        $identificativo = trim($taxId);

        $this->exigeCodigoPropio($codigo);
        $this->exigeCodigoLibre($codigo);

        $perfilId = $this->perfilVigente($countryId);

        return $this->connection->transaction(function () use ($nombre, $codigo, $countryId, $identificativo, $perfilId): int {
            $tiendaId = (int) $this->connection->table('stores')->insertGetId([
                'name' => $nombre,
                'code_name' => $codigo,
                'country_id' => $countryId,
                'fiscal_profile_id' => $perfilId,
                'sort_order' => $this->siguienteOrden(),
                'status' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->configuracion($tiendaId, $countryId);
            $this->inscripcionFiscal($tiendaId, $perfilId, $identificativo);

            (new DefaultChartOfAccounts($this->connection))->assignTo($tiendaId);

            $this->medioDePagoEnEfectivo($tiendaId);

            return $tiendaId;
        });
    }

    /**
     * El codigo NATURAL, normalizado: en mayusculas y sin espacios.
     *
     * Y COMO LOS CODIGOS CONTABLES: un codigo tecleado de dos maneras es dos
     * tiendas, y la clave natural tiene que ser la misma. Los espacios se
     * quitan TODOS: "Sucursal Norte" y "SUCURSALNORTE" son el mismo codigo,
     * y una clave natural repetida son dos filas apuntando al mismo negocio.
     */
    private function normaliza(string $codigo): string
    {
        return (string) preg_replace('/\s+/u', '', mb_strtoupper(trim($codigo)));
    }

    /**
     * El codigo natural NO ES EL DE LA TIENDA DE DEMOSTRACION.
     *
     * Y LA REGLA ES LA DE `BusinessStores`: la tienda de demostracion es la
     * que se siembra con ese codigo, y si otra tienda lo tomara, la regla
     * que decide que tienda cuenta dejaria de contar a una tienda de mentira
     * como si fuera del negocio.
     *
     * @throws DomainException Cuando el codigo es el de la demostracion.
     */
    private function exigeCodigoPropio(string $codigo): void
    {
        if ($codigo === BusinessStores::DEMO_CODE_NAME) {
            throw new DomainException(DomainErrorCode::STORES_CODIGO_DE_DEMOSTRACION, [
                'code' => $codigo,
            ]);
        }
    }

    /**
     * El codigo natural ESTA LIBRE: es la clave natural de una tienda, y una
     * clave repetida es dos filas apuntando al mismo negocio.
     *
     * @throws DomainException Cuando el codigo ya esta en uso.
     */
    private function exigeCodigoLibre(string $codigo): void
    {
        if ($this->connection->table('stores')->where('code_name', $codigo)->exists()) {
            throw new DomainException(DomainErrorCode::STORES_CODIGO_REPETIDO, [
                'code' => $codigo,
            ]);
        }
    }

    /**
     * El PERFIL FISCAL VIGENTE del pais: el regimen con el que la tienda
     * emite.
     *
     * Y ES EL MISMO RESOLUTOR que usa la caja: la regla de la vigencia es
     * una sola, y un resolutor reimplementado seria una segunda verdad.
     *
     * @throws DomainException Cuando el pais no tiene perfil vigente.
     */
    private function perfilVigente(int $countryId): int
    {
        $fecha = now()->format('Y-m-d');

        $perfilId = (new StoreFiscalProfileResolver($this->connection))
            ->vigenteDePais($countryId, $fecha);

        if ($perfilId === null) {
            throw new DomainException(DomainErrorCode::STORES_PAIS_SIN_PERFIL_VIGENTE, [
                'country' => $countryId,
                'date' => $fecha,
            ]);
        }

        return $perfilId;
    }

    /**
     * La CONFIGURACION de la tienda: su reloj.
     *
     * Y LA ZONA HORARIA ES LA DEL PAIS, no la del servidor: el legacy
     * escribia la zona horaria en el arranque de la aplicacion y la cambiaba
     * desde la pantalla de tienda, con lo que dos tiendas en paises
     * distintos compartian reloj.
     */
    private function configuracion(int $tiendaId, int $countryId): void
    {
        $zona = $this->connection->table('countries')
            ->where('id', $countryId)
            ->value('timezone');

        $this->connection->table('store_settings')->insert([
            'store_id' => $tiendaId,
            'timezone' => $zona === null ? null : (string) $zona,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * La INSCRIPCION FISCAL de la tienda: su identificativo de emisor.
     *
     * Y EL ESQUEMA lo declara el PERFIL: el tipo de identificativo fiscal es
     * un dato del regimen, y el codigo no lo adivina.
     */
    private function inscripcionFiscal(int $tiendaId, int $perfilId, string $identificativo): void
    {
        $esquema = $this->connection->table('fiscal_profiles')
            ->where('id', $perfilId)
            ->value('id_scheme_code');

        $this->connection->table('store_fiscal_registrations')->insert([
            'store_id' => $tiendaId,
            'tax_id' => $identificativo,
            'tax_id_scheme' => $esquema === null ? null : (string) $esquema,
            'issued_at' => null,
            'is_primary' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * El MEDIO DE PAGO EN EFECTIVO de la tienda: sin el, la caja no cobra.
     *
     * Y EL MAESTRO es del NEGOCIO (lo comparten todas sus tiendas) y el
     * VINCULO es de la tienda: el estado de un medio de pago es de cada
     * tienda, y el maestro se escribe por su codigo, que es su clave natural.
     */
    private function medioDePagoEnEfectivo(int $tiendaId): void
    {
        $ahora = now();

        $this->connection->table('payment_methods')->upsert([
            [
                'code' => self::CODIGO_MEDIO_EFECTIVO,
                'name' => self::NOMBRE_MEDIO_EFECTIVO,
                'type' => self::TIPO_MEDIO_EFECTIVO,
                'created_at' => $ahora,
                'updated_at' => $ahora,
            ],
        ], ['code'], ['name', 'type', 'updated_at']);

        $medioId = (int) $this->connection->table('payment_methods')
            ->where('code', self::CODIGO_MEDIO_EFECTIVO)
            ->value('id');

        $vinculo = $this->connection->table('payment_method_stores')
            ->where('payment_method_id', $medioId)
            ->where('store_id', $tiendaId)
            ->value('id');

        if ($vinculo !== null) {
            $this->connection->table('payment_method_stores')->where('id', $vinculo)->update([
                'status' => 'active',
                'sort_order' => 0,
                'updated_at' => $ahora,
            ]);

            return;
        }

        $this->connection->table('payment_method_stores')->insert([
            'payment_method_id' => $medioId,
            'store_id' => $tiendaId,
            'status' => 'active',
            'sort_order' => 0,
            'created_at' => $ahora,
            'updated_at' => $ahora,
        ]);
    }

    /**
     * El ORDEN de la tienda nueva: el siguiente, para que la lista de
     * tiendas no dependa del orden en que se escribieron.
     */
    private function siguienteOrden(): int
    {
        $mayor = $this->connection->table('stores')->max('sort_order');

        return (int) $mayor + 1;
    }
}
