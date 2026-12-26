<?php

namespace App\Http\Controllers;

use App\Domain\Exceptions\DomainErrorCode;
use App\Domain\Exceptions\DomainException;
use App\Domain\Numeration\CurrencyCatalogue;
use App\Domain\Numeration\PaymentMethodCatalogue;
use App\Domain\Numeration\TaxRateCatalogue;
use App\Support\Audit\AuditWriter;
use App\Support\I18n\TranslationCatalog;
use App\Support\Pos\PosContext;
use Illuminate\Database\Connection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * LA PUERTA DE LA NUMERACION: las tres listas que el negocio tiene que
 * administrar.
 *
 * REGLA que fija esta clase: *el dominio decide y la puerta traduce*. Los
 * catálogos son los que saben (que tasa se puede confirmar, que medio de pago
 * existe, que moneda es valida), y aqui su fallo se convierte en el contrato
 * de la API: un 422 con su `errorMsg`, con el texto del CATALOGO (un texto
 * escrito aqui es un mensaje que nadie traduce y nadie revisa).
 *
 * Y LAS TRES LISTAS SON TRES COSAS DISTINTAS:
 *
 *  - las ALICUOTAS son del PAIS (del perfil fiscal de la tienda) y se CONFIRMAN
 *    con quien, cuando y con que fuente: confirmar una tasa es certificar un
 *    hecho contable, y por eso tiene su propio permiso;
 *  - las FORMAS DE PAGO tienen un maestro GLOBAL y su estado POR TIENDA (el que
 *    lee la caja), asi que activar y desactivar son de la tienda que opera;
 *  - y las MONEDAS: la del pais se LEE (es dato del pais) y las de mas se
 *    anaden con su codigo natural.
 */
final class NumerationAdministrationController extends Controller
{
    /** La ACCION de la auditoria: se ha confirmado una tasa. */
    private const ACCION_TASA_CONFIRMADA = 'numeration.rate_confirmed';

    /** La ACCION de la auditoria: se ha activado un medio de pago en una tienda. */
    private const ACCION_MEDIO_ACTIVADO = 'numeration.payment_method_enabled';

    /** La ACCION de la auditoria: se ha desactivado un medio de pago en una tienda. */
    private const ACCION_MEDIO_DESACTIVADO = 'numeration.payment_method_disabled';

    /** La ACCION de la auditoria: se ha anadido una moneda. */
    private const ACCION_MONEDA_ANADIDA = 'numeration.currency_added';

    /** El tope de la PAGINA de la pantalla: el que declara el DOMINIO. */
    private const LIMITE_PAGINA = 200;

    public function __construct(
        private readonly Connection $connection,
        private readonly AuditWriter $audit,
    ) {}

    /**
     * LA PANTALLA de la numeracion: las tres listas, en una sola pantalla.
     *
     * Y LAS TRES EN UNA SOLA: son la misma cosa con distinto nombre, y tres
     * pantallas serian tres copias de la misma pantalla y tres entradas de
     * menu para el mismo acto.
     *
     * Y SIN TIENDA NO HAY PANTALLA: el estado de un medio de pago es POR
     * TIENDA, y una pantalla de una tienda que no existe no dice la verdad.
     */
    public function index(Request $request): Response
    {
        try {
            $contexto = $this->contexto($request);
            $perfil = $this->perfilFiscal($contexto['store_id']);
        } catch (DomainException $fallo) {
            abort(409, $this->mensajeDelDominio($fallo));
        }

        $monedas = $this->monedas()->list($contexto['country_id'], self::LIMITE_PAGINA);

        return Inertia::render('numeracion/index', [
            'rates' => $this->tasas()->all($perfil, null, self::LIMITE_PAGINA),
            'payment_methods' => $this->medios()->inStore($contexto['store_id']),
            'currencies' => $monedas['monedas'],
        ]);
    }

    /**
     * LAS ALICUOTAS del perfil fiscal de la tienda, con su evidencia.
     */
    public function rates(Request $request): JsonResponse
    {
        try {
            $contexto = $this->contexto($request);
            $perfil = $this->perfilFiscal($contexto['store_id']);
            $filtro = $this->texto($request->query('filtro'));
            $limite = $this->limite($request);
            $desplazamiento = $this->desplazamiento($request);

            $tasas = $this->tasas()->all($perfil, $filtro, $limite, $desplazamiento);
            $total = $this->tasas()->total($perfil, $filtro);
        } catch (DomainException $fallo) {
            return $this->falloDelDominio($fallo);
        }

        return response()->json([
            'rates' => $tasas,
            'total' => $total,
            'fiscal_profile_id' => $perfil,
        ]);
    }

    /**
     * LA CONFIRMACION de una tasa: quien la confirma, cuando y con que fuente.
     *
     * Y LA FUENTE NO ES OPCIONAL: el dominio la exige (sin ella, una cifra que
     * nadie respalda no se defiende).
     */
    public function confirmRate(Request $request, int $rate): JsonResponse
    {
        try {
            $datos = $request->validate([
                'source_ref' => ['nullable', 'string'],
            ]);
        } catch (ValidationException $fallo) {
            return $this->datosInvalidos();
        }

        // La FUENTE llega como cadena: que la vacia la rechace el DOMINIO (sin
        // respaldo, una cifra no se defiende).
        $fuente = trim((string) ($datos['source_ref'] ?? ''));

        try {
            $this->tasas()->confirm($rate, (int) $request->user()?->id, $fuente);
        } catch (DomainException $fallo) {
            return $this->falloDelDominio($fallo);
        }

        $this->audit->recordFor(
            $request,
            self::ACCION_TASA_CONFIRMADA,
            'tax_rate',
            $rate,
            ['source_ref' => $fuente],
            null,
        );

        return response()->json([
            'id' => $rate,
            'confirmed' => true,
        ]);
    }

    /**
     * LAS FORMAS DE PAGO: el maestro global y el estado de esta tienda.
     */
    public function paymentMethods(Request $request): JsonResponse
    {
        try {
            $contexto = $this->contexto($request);
            $metodos = $this->medios()->inStore($contexto['store_id']);
        } catch (DomainException $fallo) {
            return $this->falloDelDominio($fallo);
        }

        return response()->json([
            'payment_methods' => $metodos,
        ]);
    }

    /**
     * ACTIVAR un medio de pago EN ESTA TIENDA: el estado es por tienda (el que
     * lee la caja).
     */
    public function enablePaymentMethod(Request $request, int $method): JsonResponse
    {
        try {
            $contexto = $this->contexto($request);
            $this->medios()->enableIn($method, $contexto['store_id']);
        } catch (DomainException $fallo) {
            return $this->falloDelDominio($fallo);
        }

        $this->audit->recordFor(
            $request,
            self::ACCION_MEDIO_ACTIVADO,
            'payment_method',
            $method,
            ['store_id' => $contexto['store_id']],
            $contexto['store_id'],
        );

        return response()->json([
            'id' => $method,
            'store_id' => $contexto['store_id'],
            'active' => true,
        ]);
    }

    /**
     * DESACTIVAR un medio de pago en esta tienda: deja de ofrecerse aqui, y su
     * fila SE QUEDA (con su historia).
     */
    public function disablePaymentMethod(Request $request, int $method): JsonResponse
    {
        try {
            $contexto = $this->contexto($request);
            $this->medios()->disableIn($method, $contexto['store_id']);
        } catch (DomainException $fallo) {
            return $this->falloDelDominio($fallo);
        }

        $this->audit->recordFor(
            $request,
            self::ACCION_MEDIO_DESACTIVADO,
            'payment_method',
            $method,
            ['store_id' => $contexto['store_id']],
            $contexto['store_id'],
        );

        return response()->json([
            'id' => $method,
            'store_id' => $contexto['store_id'],
            'active' => false,
        ]);
    }

    /**
     * LAS MONEDAS: la del pais (de lectura) y las de mas.
     */
    public function currencies(Request $request): JsonResponse
    {
        try {
            $contexto = $this->contexto($request);
            $lista = $this->monedas()->list(
                $contexto['country_id'],
                $this->limite($request),
                $this->desplazamiento($request),
            );
        } catch (DomainException $fallo) {
            return $this->falloDelDominio($fallo);
        }

        return response()->json($lista);
    }

    /**
     * ANADIR una moneda de mas: su codigo (la clave natural), su nombre y sus
     * decimales.
     */
    public function storeCurrency(Request $request): JsonResponse
    {
        try {
            $datos = $request->validate([
                'code' => ['nullable', 'string'],
                'name' => ['nullable', 'string'],
                'decimals' => ['nullable', 'integer'],
                'symbol' => ['nullable', 'string'],
                'symbol_position' => ['nullable', 'string'],
                'thousand_separator' => ['nullable', 'string'],
                'decimal_separator' => ['nullable', 'string'],
            ]);
        } catch (ValidationException $fallo) {
            return $this->datosInvalidos();
        }

        try {
            $moneda = $this->monedas()->create(
                (string) ($datos['code'] ?? ''),
                (string) ($datos['name'] ?? ''),
                (int) ($datos['decimals'] ?? 2),
                $datos['symbol'] ?? null,
                $datos['symbol_position'] ?? null,
                $datos['thousand_separator'] ?? null,
                $datos['decimal_separator'] ?? null,
            );
        } catch (DomainException $fallo) {
            return $this->falloDelDominio($fallo);
        }

        $this->audit->recordFor(
            $request,
            self::ACCION_MONEDA_ANADIDA,
            'currency',
            null,
            ['code' => $moneda['code']],
            null,
        );

        return response()->json([
            'currency' => $moneda,
        ], 201);
    }

    /**
     * EL CONTEXTO: la tienda donde se opera (y su pais).
     *
     * @return array{store_id: int, country_id: int}
     */
    private function contexto(Request $request): array
    {
        $contexto = new PosContext($this->connection, $request->user()?->id);
        $tienda = $contexto->store();

        return [
            'store_id' => (int) $tienda->id,
            'country_id' => (int) $tienda->country_id,
        ];
    }

    /**
     * EL PERFIL FISCAL de la tienda: el del PAIS (cambiar de pais = insertar
     * filas, y las tasas son del regimen del pais).
     *
     * @throws DomainException Cuando el pais no declara perfil.
     */
    private function perfilFiscal(int $storeId): int
    {
        $pais = (int) $this->connection->table('stores')->where('id', $storeId)->value('country_id');

        $perfil = (int) $this->connection->table('fiscal_profiles')
            ->where('country_id', $pais)
            ->orderBy('id')
            ->value('id');

        if ($perfil === 0) {
            throw new DomainException(DomainErrorCode::FISCAL_PERFIL_SIN_ENTORNO, ['store' => $storeId]);
        }

        return $perfil;
    }

    /**
     * LA PAGINA de la lista: el tope es el del dominio.
     */
    private function limite(Request $request): int
    {
        return max(1, min((int) $request->query('limite', 50), 200));
    }

    /**
     * CUANTAS filas se dejan pasar.
     */
    private function desplazamiento(Request $request): int
    {
        return max(0, (int) $request->query('desplazamiento', 0));
    }

    /**
     * Un TEXTO limpio.
     */
    private function texto(mixed $valor): ?string
    {
        $texto = trim((string) ($valor ?? ''));

        return $texto === '' ? null : $texto;
    }

    /**
     * EL CONTRATO DE ERROR de la API: un 422 con su `errorMsg`, y el motivo
     * sale del CATALOGO.
     */
    private function datosInvalidos(): JsonResponse
    {
        return response()->json([
            'errorMsg' => app(TranslationCatalog::class)->trans('numeration.datos_invalidos'),
        ], 422);
    }

    /**
     * El catalogo de las ALICUOTAS.
     */
    private function tasas(): TaxRateCatalogue
    {
        return new TaxRateCatalogue($this->connection);
    }

    /**
     * El catalogo de las FORMAS DE PAGO.
     */
    private function medios(): PaymentMethodCatalogue
    {
        return new PaymentMethodCatalogue($this->connection);
    }

    /**
     * El catalogo de las MONEDAS.
     */
    private function monedas(): CurrencyCatalogue
    {
        return new CurrencyCatalogue($this->connection);
    }
}
