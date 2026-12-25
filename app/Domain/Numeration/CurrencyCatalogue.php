<?php

namespace App\Domain\Numeration;

use App\Domain\Exceptions\DomainErrorCode;
use App\Domain\Exceptions\DomainException;
use App\Support\Pos\PosAmount;
use Illuminate\Database\Connection;

/**
 * EL CATALOGO DE LAS MONEDAS: las del pais y las de mas.
 *
 * Y NO VIVE EN `app/Domain/Tax/`: esa carpeta es el MOTOR de impuestos, y el
 * motor es PURO (ni base de datos ni reloj: lo comprueba
 * `tests/Unit/Tax/TaxCalculatorTest.php`). Un catalogo que consulta la base y
 * pone la hora del alta no es el motor: por eso vive en
 * `app/Domain/Numeration/`, con el resto de la numeracion.
 *
 * REGLA que fija esta clase: *LAS MONEDAS DEL PAIS SON DE LECTURA*. La moneda
 * de un negocio la trae su PAIS (`countries.default_currency_id`) y su PERFIL
 * FISCAL (`fiscal_profiles.default_currency_id`), y NUNCA sale de un
 * formulario: cambiar de pais es INSERTAR FILAS (ADR-0003), no tocar un
 * formulario.
 *
 * Y LO QUE SE PUEDE AÑADIR SON FILAS NUEVAS: las monedas DE MAS, para las que
 * el pais no trae. Su CODIGO es su clave natural (el codigo ISO 4217: tres
 * letras), y por eso no se repite y se normaliza en mayusculas (el codigo es
 * tambien la clave por la que se busca la moneda: una moneda escrita en
 * minusculas seria invisible).
 *
 * Y UNA MONEDA ES UN HECHO: los precios ya escritos la usan, y por eso NO SE
 * BORRA, NO SE DESACTIVA y NO SE REESCRIBE. Una moneda no tiene estado (a
 * diferencia de un maestro, que se apaga: ADR-0004), y esta clase no ofrece
 * ninguna de esas operaciones.
 *
 * Y LA LISTA es la del CATALOGO (global: las monedas son un dato compartido),
 * y el PAIS de la tienda decide cuales son suyas y de lectura. Y el PAIS es el
 * ancla, no el perfil fiscal: el pais es quien POSSEE la moneda
 * (`countries.default_currency_id`), y el perfil la APUNTA
 * (`fiscal_profiles.default_currency_id`).
 *
 * @frases copy
 */
final readonly class CurrencyCatalogue
{
    /**
     * El CODIGO de una moneda: TRES LETRAS (el codigo ISO 4217, y el ancho
     * de la columna: `string(3)`).
     */
    private const CODIGO_LETRAS = 3;

    /** El tope del NOMBRE: el de la columna (`string(50)`). */
    private const NOMBRE_MAXIMO = 50;

    /** El tope del SIMBOLO: el de la columna (`string(10)`). */
    private const SIMBOLO_MAXIMO = 10;

    /**
     * El tope de los DECIMALES: la ESCALA DEL DINERO (`PosAmount::SCALE`).
     *
     * Y POR QUE ES EL: los importes se guardan con cuatro decimales, y una
     * moneda con mas escala redondea lo ya escrito. Una moneda con CERO
     * decimales si vale: hay monedas sin centavos.
     */
    private const DECIMALES_MAXIMOS = PosAmount::SCALE;

    public function __construct(private Connection $connection) {}

    /**
     * LAS MONEDAS del catalogo, con la marca de las que son DEL PAIS de esta
     * tienda.
     *
     * Y LA DEL PAIS VA PRIMERO: es la que el negocio usa, y la primera que se
     * lee es la que importa.
     *
     * @param  int  $storeId  La tienda cuyas monedas del pais se marcan.
     * @return list<array{id: int, code: string, name: string, decimals: int, symbol: string|null, symbol_position: string|null, thousand_separator: string|null, decimal_separator: string|null, is_country: bool}>
     */
    public function forStore(int $storeId): array
    {
        $delPais = $this->monedasDelPais($storeId);

        $filas = $this->connection->table('currencies')->orderBy('code')->get([
            'id',
            'code',
            'name',
            'decimals',
            'symbol',
            'symbol_position',
            'thousand_separator',
            'decimal_separator',
        ]);

        $monedas = [];

        foreach ($filas as $fila) {
            $monedas[] = [
                'id' => (int) $fila->id,
                'code' => (string) $fila->code,
                'name' => (string) $fila->name,
                'decimals' => (int) $fila->decimals,
                'symbol' => $fila->symbol === null ? null : (string) $fila->symbol,
                'symbol_position' => $fila->symbol_position === null ? null : (string) $fila->symbol_position,
                'thousand_separator' => $fila->thousand_separator === null ? null : (string) $fila->thousand_separator,
                'decimal_separator' => $fila->decimal_separator === null ? null : (string) $fila->decimal_separator,
                'is_country' => in_array((int) $fila->id, $delPais, true),
            ];
        }

        // Y LAS DEL PAIS VAN PRIMERO: la del negocio, la primera que se lee.
        usort($monedas, static function (array $una, array $otra): int {
            if ($una['is_country'] !== $otra['is_country']) {
                return $una['is_country'] ? -1 : 1;
            }

            return $una['code'] <=> $otra['code'];
        });

        return $monedas;
    }

    /**
     * EL ALTA de una moneda DE MAS: la que el pais no trae.
     *
     * Y EL CODIGO es su clave natural: no se repite. Y su nombre, sus
     * decimales y su simbolo son los que la ven.
     *
     * @param  string  $code  El codigo de la moneda (ISO 4217: tres letras).
     * @param  string  $name  El nombre de la moneda.
     * @param  int  $decimals  Cuantos decimales tiene la moneda.
     * @param  string|null  $symbol  El simbolo, si lo tiene.
     *
     * @throws DomainException Cuando el codigo o el nombre estan vacios, el
     *                         codigo no es el de una moneda, el codigo ya esta
     *                         en uso, los decimales no caben en la escala del
     *                         dinero o el simbolo no cabe en su columna.
     */
    public function create(string $code, string $name, int $decimals, ?string $symbol = null): int
    {
        $codigo = $this->codigo($code);
        $nombre = $this->nombre($name);
        $escala = $this->decimales($decimals);
        $simbolo = $this->simbolo($symbol);

        // La clave natural es UNICA: el error lo dice el DOMINIO, con sus
        // palabras, y no PostgreSQL con las suyas.
        if ($this->existe($codigo)) {
            throw new DomainException(DomainErrorCode::NUMERACION_MONEDA_CODIGO_DUPLICADO, ['code' => $codigo]);
        }

        return (int) $this->connection->table('currencies')->insertGetId([
            'code' => $codigo,
            'name' => $nombre,
            'decimals' => $escala,
            'symbol' => $simbolo,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * LAS MONEDAS DEL PAIS de la tienda: las que son de LECTURA.
     *
     * Y SON DOS: la del PAIS (`countries.default_currency_id`) y la del PERFIL
     * FISCAL que declara la tienda (`fiscal_profiles.default_currency_id`).
     *
     * Y EL PERFIL es el DECLARADO, no el vigente del pais: el declarado es el
     * regimen que la tienda dice que es (la regla de
     * `StoreFiscalProfileResolver`: si la tienda declara un perfil, ese
     * manda), y es el unico que puede traer una moneda distinta de la del
     * pais. El vigente del pais trae la moneda del pais, que ya esta aqui.
     *
     * @return list<int> Los identificadores de las monedas de lectura.
     */
    private function monedasDelPais(int $storeId): array
    {
        $tienda = $this->connection->table('stores')->where('id', $storeId)->first();

        if ($tienda === null) {
            return [];
        }

        $ids = [];

        // 1. La del PAIS de la tienda.
        if ($tienda->country_id !== null) {
            $moneda = $this->connection->table('countries')
                ->where('id', (int) $tienda->country_id)
                ->value('default_currency_id');

            if ($moneda !== null) {
                $ids[] = (int) $moneda;
            }
        }

        // 2. Y la del PERFIL FISCAL DECLARADO: el regimen de la tienda, y su
        //    moneda es la de ese regimen.
        if ($tienda->fiscal_profile_id !== null) {
            $moneda = $this->connection->table('fiscal_profiles')
                ->where('id', (int) $tienda->fiscal_profile_id)
                ->value('default_currency_id');

            if ($moneda !== null) {
                $ids[] = (int) $moneda;
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * El CODIGO: la clave natural de la moneda.
     *
     * Y SON TRES LETRAS: el codigo de una moneda es el ISO 4217, y la columna
     * es `string(3)`. Un codigo de otra cosa no identifica una moneda.
     *
     * Y SE NORMALIZA en mayusculas: el codigo es tambien la clave por la que
     * se busca la moneda, y una moneda escrita en minusculas seria invisible.
     *
     * @throws DomainException Cuando el codigo esta vacio o no es el de una
     *                         moneda.
     */
    private function codigo(string $code): string
    {
        $codigo = mb_strtoupper(trim($code));

        if ($codigo === '') {
            throw new DomainException(DomainErrorCode::NUMERACION_MONEDA_CODIGO_VACIO, []);
        }

        if (preg_match('/^[A-Z]{'.self::CODIGO_LETRAS.'}$/', $codigo) !== 1) {
            throw new DomainException(DomainErrorCode::NUMERACION_MONEDA_CODIGO_INVALIDO, ['code' => $codigo]);
        }

        return $codigo;
    }

    /**
     * El NOMBRE de la moneda: lo que ve la persona.
     *
     * @throws DomainException Cuando el nombre esta vacio o no cabe.
     */
    private function nombre(string $name): string
    {
        $nombre = trim($name);

        if ($nombre === '') {
            throw new DomainException(DomainErrorCode::NUMERACION_MONEDA_NOMBRE_VACIO, []);
        }

        if (mb_strlen($nombre) > self::NOMBRE_MAXIMO) {
            throw new DomainException(DomainErrorCode::NUMERACION_MONEDA_NOMBRE_LARGO, ['max' => self::NOMBRE_MAXIMO]);
        }

        return $nombre;
    }

    /**
     * Los DECIMALES: la escala de la moneda, y no pasa de la escala del
     * dinero.
     *
     * @throws DomainException Cuando los decimales no caben.
     */
    private function decimales(int $decimals): int
    {
        if ($decimals < 0 || $decimals > self::DECIMALES_MAXIMOS) {
            throw new DomainException(DomainErrorCode::NUMERACION_MONEDA_DECIMALES_FUERA_DE_RANGO, [
                'decimals' => $decimals,
                'max' => self::DECIMALES_MAXIMOS,
            ]);
        }

        return $decimals;
    }

    /**
     * El SIMBOLO: lo que va delante o detras del importe.
     *
     * @throws DomainException Cuando el simbolo no cabe.
     */
    private function simbolo(?string $symbol): ?string
    {
        if ($symbol === null) {
            return null;
        }

        $simbolo = trim($symbol);

        if ($simbolo === '') {
            return null;
        }

        if (mb_strlen($simbolo) > self::SIMBOLO_MAXIMO) {
            throw new DomainException(DomainErrorCode::NUMERACION_MONEDA_SIMBOLO_LARGO, ['max' => self::SIMBOLO_MAXIMO]);
        }

        return $simbolo;
    }

    /** ¿Ya hay una moneda con este CODIGO? (sin distinguir mayusculas) */
    private function existe(string $codigo): bool
    {
        return $this->connection->table('currencies')
            ->whereRaw('upper(code) = ?', [mb_strtoupper($codigo)])
            ->exists();
    }
}
