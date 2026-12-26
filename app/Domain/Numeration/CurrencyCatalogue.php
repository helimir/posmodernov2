<?php

namespace App\Domain\Numeration;

use App\Domain\Exceptions\DomainErrorCode;
use App\Domain\Exceptions\DomainException;
use Illuminate\Database\Connection;

/**
 * EL CATALOGO DE LAS MONEDAS: la del pais, de lectura, y las de mas.
 *
 * Y NO VIVE EN `app/Domain/Tax/`: esa carpeta es el MOTOR de impuestos, y el
 * motor es PURO (ni base de datos ni reloj: lo comprueba
 * `tests/Unit/Tax/TaxCalculatorTest.php`). Un catalogo que consulta la base no
 * es el motor: por eso vive en `app/Domain/Numeration/`, con el resto de la
 * numeracion.
 *
 * REGLA que fija esta clase: *LA MONEDA DE UNA TIENDA NO SE ELIGE EN UN
 * FORMULARIO*. La moneda sale del PAIS y de su PERFIL FISCAL, y son DATOS (la
 * regla de oro: cambiar de pais = insertar filas). Por eso la moneda del pais
 * aqui es DE LECTURA: no se edita, no se apaga y no se borra.
 *
 * Y LO QUE SI SE HACE ES ANADIR MONEDAS DE MAS: las que el negocio necesita
 * para las que el pais no trae, con su CODIGO como clave natural (ISO 4217:
 * tres letras).
 *
 * Y UNA MONEDA NO SE BORRA NI SE DESACTIVA: no tiene estado. Los precios ya
 * escritos la usan como un hecho, y reescribirlos o apagarla reescribiria lo ya
 * cobrado.
 *
 * @frases copy
 */
final readonly class CurrencyCatalogue
{
    /** El tope de la PAGINA: la lista no se desborda. */
    private const LIMITE_MAXIMO = 200;

    /** La longitud del CODIGO de una moneda: tres letras (ISO 4217). */
    private const CODIGO_LONGITUD = 3;

    /** Los DECIMALES de una moneda: de 0 a 6. */
    private const DECIMALES_MAXIMOS = 6;

    /** El tope del NOMBRE de una moneda: el de la columna (`string(50)`). */
    private const NOMBRE_MAXIMO = 50;

    /** El tope del SIMBOLO de una moneda: el de la columna (`string(10)`). */
    private const SIMBOLO_MAXIMO = 10;

    public function __construct(private Connection $connection) {}

    /**
     * Las MONEDAS: la del pais (de lectura) y las de mas.
     *
     * REGLA que fija este metodo: *las monedas del PAIS se listan como lo que
     * son* (datos del pais, M01) y las de mas se listan como lo que son (las
     * que anade el negocio). Y la lista se pagina: el numero de monedas no se
     * desborda.
     *
     * @param  int|null  $countryId  El pais cuya moneda se lista; sin el, solo las de mas.
     * @return array{monedas: list<array<string, mixed>>, resumen: array{totales: int, del_pais: int, de_mas: int}}
     */
    public function list(?int $countryId = null, int $limite = 50, int $desplazamiento = 0): array
    {
        $limite = max(1, min($limite, self::LIMITE_MAXIMO));
        $desplazamiento = max(0, $desplazamiento);

        $delPais = $this->monedasDelPais($countryId);
        $deMas = $this->monedasDeMas(array_keys($delPais));

        $todas = array_merge(array_values($delPais), $deMas);

        return [
            'monedas' => array_slice($todas, $desplazamiento, $limite),
            'resumen' => [
                'totales' => count($todas),
                'del_pais' => count($delPais),
                'de_mas' => count($deMas),
            ],
        ];
    }

    /**
     * ANADE una moneda de mas.
     *
     * REGLA que fija este metodo: *el codigo es su clave natural* (tres
     * letras, ISO 4217) y no se repite; y la moneda se anade con su nombre, sus
     * decimales y su simbolo, que son DATOS.
     *
     * @param  string  $code  El codigo de tres letras.
     * @param  string  $name  El nombre de la moneda.
     * @param  int  $decimals  Los decimales (de 0 a 6).
     * @param  string|null  $symbol  El simbolo.
     * @param  string|null  $symbolPosition  Donde va el simbolo.
     * @param  string|null  $thousandSeparator  El separador de miles.
     * @param  string|null  $decimalSeparator  El separador de decimales.
     * @return array<string, mixed> La moneda anadida.
     *
     * @throws DomainException Cuando el codigo, el nombre o los decimales no valen.
     */
    public function create(
        string $code,
        string $name,
        int $decimals = 2,
        ?string $symbol = null,
        ?string $symbolPosition = null,
        ?string $thousandSeparator = null,
        ?string $decimalSeparator = null,
    ): array {
        $codigo = trim($code);

        if ($codigo === '') {
            throw new DomainException(DomainErrorCode::NUMERACION_MONEDA_CODIGO_VACIO, []);
        }

        $codigo = strtoupper($codigo);

        if (strlen($codigo) !== self::CODIGO_LONGITUD || preg_match('/^[A-Z]{3}$/', $codigo) !== 1) {
            throw new DomainException(DomainErrorCode::NUMERACION_MONEDA_CODIGO_INVALIDO, ['code' => $codigo]);
        }

        if ($this->existe($codigo)) {
            throw new DomainException(DomainErrorCode::NUMERACION_MONEDA_CODIGO_DUPLICADO, ['code' => $codigo]);
        }

        $nombre = trim($name);

        if ($nombre === '') {
            throw new DomainException(DomainErrorCode::NUMERACION_MONEDA_NOMBRE_VACIO, []);
        }

        if (strlen($nombre) > self::NOMBRE_MAXIMO) {
            throw new DomainException(DomainErrorCode::NUMERACION_MONEDA_NOMBRE_LARGO, ['max' => self::NOMBRE_MAXIMO]);
        }

        if ($decimals < 0 || $decimals > self::DECIMALES_MAXIMOS) {
            throw new DomainException(DomainErrorCode::NUMERACION_MONEDA_DECIMALES_INVALIDAS, [
                'decimals' => $decimals,
                'max' => self::DECIMALES_MAXIMOS,
            ]);
        }

        if ($symbol !== null && strlen($symbol) > self::SIMBOLO_MAXIMO) {
            throw new DomainException(DomainErrorCode::NUMERACION_MONEDA_SIMBOLO_LARGO, ['max' => self::SIMBOLO_MAXIMO]);
        }

        $id = (int) $this->connection->table('currencies')->insertGetId([
            'code' => $codigo,
            'name' => $nombre,
            'decimals' => $decimals,
            'symbol' => $symbol,
            'symbol_position' => $symbolPosition,
            'thousand_separator' => $thousandSeparator,
            'decimal_separator' => $decimalSeparator,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $fila = $this->connection->table('currencies')->where('id', $id)->first();

        return $this->moneda($fila, false);
    }

    /**
     * Las monedas DEL PAIS: la del pais y las de sus perfiles fiscales.
     *
     * @return array<string, array<string, mixed>>
     */
    private function monedasDelPais(?int $countryId): array
    {
        if ($countryId === null) {
            return [];
        }

        $ids = [];

        foreach ($this->connection->table('countries')->where('countries.id', $countryId)->get(['countries.default_currency_id as id']) as $fila) {
            $ids[] = (int) $fila->id;
        }

        foreach ($this->connection->table('fiscal_profiles')->where('fiscal_profiles.country_id', $countryId)->get(['fiscal_profiles.default_currency_id as id']) as $fila) {
            $ids[] = (int) $fila->id;
        }

        $ids = array_values(array_unique(array_filter($ids, static fn (int $id): bool => $id > 0)));

        if ($ids === []) {
            return [];
        }

        $monedas = [];

        foreach ($this->connection->table('currencies')->whereIn('currencies.id', $ids)->orderBy('currencies.code')->get() as $fila) {
            $monedas[(string) $fila->code] = $this->moneda($fila, true);
        }

        return $monedas;
    }

    /**
     * Las monedas DE MAS: las que no son la de ningun pais ni de ningun
     * perfil fiscal.
     *
     * @param  list<string>  $codigosDelPais
     * @return list<array<string, mixed>>
     */
    private function monedasDeMas(array $codigosDelPais): array
    {
        $consulta = $this->connection->table('currencies')
            ->orderBy('currencies.code');

        if ($codigosDelPais !== []) {
            $consulta->whereNotIn('currencies.code', $codigosDelPais);
        }

        return array_map(
            fn (object $fila): array => $this->moneda($fila, false),
            $consulta->get()->all()
        );
    }

    /**
     * Una moneda, como la ve la pantalla.
     *
     * @return array<string, mixed>
     */
    private function moneda(?object $fila, bool $delPais): array
    {
        return [
            'code' => (string) ($fila->code ?? ''),
            'name' => (string) ($fila->name ?? ''),
            'decimals' => (int) ($fila->decimals ?? 2),
            'symbol' => $fila->symbol ?? null,
            'symbol_position' => $fila->symbol_position ?? null,
            'thousand_separator' => $fila->thousand_separator ?? null,
            'decimal_separator' => $fila->decimal_separator ?? null,
            'de_pais' => $delPais,
        ];
    }

    /**
     * SI EXISTE la moneda con ese codigo.
     */
    private function existe(string $codigo): bool
    {
        return $this->connection->table('currencies')->where('code', $codigo)->exists();
    }
}
