<?php

namespace App\Domain\Numeration;

use App\Domain\Exceptions\DomainErrorCode;
use App\Domain\Exceptions\DomainException;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;

/**
 * EL CATALOGO DE LAS ALICUOTAS: las tasas con su vigencia y su EVIDENCIA.
 *
 * Y NO VIVE EN `app/Domain/Tax/`: esa carpeta es el MOTOR de impuestos, y el
 * motor es PURO (ni base de datos ni reloj: lo comprueba
 * `tests/Unit/Tax/TaxCalculatorTest.php`). Un catalogo que consulta la base y
 * pone la hora de la confirmacion no es el motor: por eso vive en
 * `app/Domain/Numeration/`, con el resto de la numeracion.
 *
 * REGLA que fija esta clase: *CONFIRMAR UNA TASA ES UN HECHO CONTABLE, NO UN
 * ALTA*. Una tasa nace PENDIENTE (la declara el perfil fiscal del pais) y
 * confirmarla es un ACTO de una PERSONA: se guarda QUIEN la confirmo, CUANDO
 * y CON QUE FUENTE (el decreto, la factura del proveedor, lo que sea).
 *
 * Y POR QUE NO HAY OTRA VIA: la UNICA forma de que una tasa pase a CONFIRMADA
 * es este metodo, y exige las TRES cosas. Un formulario que cambia la fila a
 * pelo no confirma una tasa: pone una etiqueta y deja la evidencia sin nadie.
 *
 * Y LAS TASAS NO SE EDITAN: el PORCENTAJE es un DATO de la norma (viene del
 * perfil fiscal del pais) y no lo reescribe la aplicacion. Un decreto nuevo
 * es una tasa NUEVA, con su vigencia.
 *
 * Y LA FUENTE SE PUEDE VOLVER A DECLARAR: repetir el ACTO es repetir la
 * confirmacion, y la que queda es la ultima; la anterior, en la auditoria.
 *
 * Y LA LISTA se filtra y se pagina: la deuda que dejo la F3-65 (las listas no
 * se paginaban) esta viva.
 *
 * @frases copy
 */
final readonly class TaxRateCatalogue
{
    /** La EVIDENCIA de una tasa que NADIE ha confirmado. */
    public const EVIDENCIA_PENDIENTE = 'pending_confirmation';

    /** La EVIDENCIA de una tasa que una PERSONA ha confirmado. */
    public const EVIDENCIA_CONFIRMADA = 'confirmed';

    /** El tope de la PAGINA: la lista no se desborda. */
    private const LIMITE_MAXIMO = 200;

    /** El tope de la FUENTE: el de la columna (`string(255)`). */
    private const FUENTE_MAXIMO = 255;

    public function __construct(private Connection $connection) {}

    /**
     * CONFIRMAR UNA TASA: quien la confirma, cuando y con que fuente.
     *
     * Y LA FUENTE NO ES OPCIONAL: un dato contable sin respaldo no se defiende.
     *
     * @param  int  $rateId  La tasa que se confirma.
     * @param  int  $userId  QUIEN la confirma: la persona de la sesion.
     * @param  string  $sourceRef  CON QUE FUENTE: el decreto, la factura, lo que sea.
     *
     * @throws DomainException Cuando la tasa no existe o la fuente esta vacia.
     */
    public function confirm(int $rateId, int $userId, string $sourceRef): void
    {
        $tasa = $this->tasa($rateId);

        $fuente = $this->fuente($sourceRef, $rateId);

        $this->connection->table('tax_rates')->where('id', $tasa->id)->update([
            'evidence_status' => self::EVIDENCIA_CONFIRMADA,
            'source_ref' => $fuente,
            'confirmed_by' => $userId,
            'confirmed_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * LAS TASAS de un perfil fiscal, con su evidencia.
     *
     * Y EL PERFIL es el que acota: las tasas son del regimen del pais, y una
     * tienda que no declara perfil usa el de su pais.
     *
     * @param  int  $fiscalProfileId  El perfil fiscal de la tienda.
     * @param  string|null  $filtro  La categoria o la fuente que se busca.
     * @param  int  $limite  Cuantas tasas entran en la pagina.
     * @param  int  $desplazamiento  Cuantas tasas se dejan pasar.
     * @return list<array{id: int, tax_category_id: int, category_code: string, category_name: string, percentage: string, evidence_status: string, source_ref: string|null, confirmed_at: string|null, confirmed_by: int|null, valid_from: string, valid_to: string|null}>
     */
    public function all(
        int $fiscalProfileId,
        ?string $filtro = null,
        int $limite = 50,
        int $desplazamiento = 0,
    ): array {
        $consulta = $this->connection->table('tax_rates')
            ->join('tax_categories', 'tax_categories.id', '=', 'tax_rates.tax_category_id')
            ->where('tax_categories.fiscal_profile_id', $fiscalProfileId)
            ->orderBy('tax_categories.code')
            ->orderBy('tax_rates.valid_from')
            ->orderBy('tax_rates.id');

        $this->filtra($consulta, $filtro);

        $filas = $consulta
            ->limit(max(1, min($limite, self::LIMITE_MAXIMO)))
            ->offset(max(0, $desplazamiento))
            ->get([
                'tax_rates.id',
                'tax_rates.tax_category_id',
                'tax_categories.code as category_code',
                'tax_categories.name as category_name',
                'tax_rates.percentage',
                'tax_rates.evidence_status',
                'tax_rates.source_ref',
                'tax_rates.confirmed_at',
                'tax_rates.confirmed_by',
                'tax_rates.valid_from',
                'tax_rates.valid_to',
            ]);

        $tasas = [];

        foreach ($filas as $fila) {
            $tasas[] = [
                'id' => (int) $fila->id,
                'tax_category_id' => (int) $fila->tax_category_id,
                'category_code' => (string) $fila->category_code,
                'category_name' => (string) $fila->category_name,
                'percentage' => (string) $fila->percentage,
                'evidence_status' => (string) $fila->evidence_status,
                'source_ref' => $fila->source_ref === null ? null : (string) $fila->source_ref,
                'confirmed_at' => $fila->confirmed_at === null ? null : (string) $fila->confirmed_at,
                'confirmed_by' => $fila->confirmed_by === null ? null : (int) $fila->confirmed_by,
                'valid_from' => (string) $fila->valid_from,
                'valid_to' => $fila->valid_to === null ? null : (string) $fila->valid_to,
            ];
        }

        return $tasas;
    }

    /**
     * CUANTAS TASAS tiene el perfil: el total de la lista, para el paginador.
     */
    public function total(int $fiscalProfileId, ?string $filtro = null): int
    {
        $consulta = $this->connection->table('tax_rates')
            ->join('tax_categories', 'tax_categories.id', '=', 'tax_rates.tax_category_id')
            ->where('tax_categories.fiscal_profile_id', $fiscalProfileId);

        $this->filtra($consulta, $filtro);

        return $consulta->count();
    }

    /**
     * EL FILTRO de la lista: por la categoria o por la fuente.
     */
    private function filtra(Builder $consulta, ?string $filtro): void
    {
        $texto = trim((string) $filtro);

        if ($texto === '') {
            return;
        }

        $consulta->where(function ($query) use ($texto): void {
            $query->where('tax_categories.code', 'ilike', '%'.$texto.'%')
                ->orWhere('tax_categories.name', 'ilike', '%'.$texto.'%')
                ->orWhere('tax_rates.source_ref', 'ilike', '%'.$texto.'%');
        });
    }

    /**
     * LA FUENTE: el dato que respalda la tasa. Y NO ESTA VACIA: una cifra que
     * nadie respalda no se puede defender.
     *
     * @throws DomainException Cuando la fuente esta vacia o no cabe.
     */
    private function fuente(string $sourceRef, int $rateId): string
    {
        $fuente = trim($sourceRef);

        if ($fuente === '') {
            throw new DomainException(DomainErrorCode::NUMERACION_TASA_SIN_FUENTE, ['id' => $rateId]);
        }

        if (mb_strlen($fuente) > self::FUENTE_MAXIMO) {
            throw new DomainException(DomainErrorCode::NUMERACION_TASA_FUENTE_LARGA, [
                'id' => $rateId,
                'max' => self::FUENTE_MAXIMO,
            ]);
        }

        return $fuente;
    }

    /**
     * LA TASA, o un fallo si no existe.
     *
     * @throws DomainException Cuando la tasa no existe.
     */
    private function tasa(int $rateId): object
    {
        $fila = $this->connection->table('tax_rates')->where('id', $rateId)->first();

        if ($fila === null) {
            throw new DomainException(DomainErrorCode::NUMERACION_TASA_INEXISTENTE, ['id' => $rateId]);
        }

        return $fila;
    }
}
