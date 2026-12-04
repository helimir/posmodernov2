<?php

namespace App\Domain\Fiscal;

use App\Domain\Exceptions\DomainErrorCode;
use App\Domain\Exceptions\DomainException;
use App\Domain\Fiscal\Contracts\ElectronicInvoiceProvider;
use App\Domain\Fiscal\Enums\EnvironmentRole;
use App\Domain\Fiscal\Enums\ProviderKind;
use App\Models\FiscalProfileEnvironment;
use App\Models\FiscalProvider;
use Illuminate\Database\Connection;

/**
 * La RESOLUCION del proveedor fiscal.
 *
 * REGLA que fija esta clase: *el proveedor fiscal de una tienda se RESUELVE,
 * no se hardcodea*. El camino es una cadena de DATOS, y cada eslabon dice
 * cual es el siguiente:
 *
 *  1. la SERIE del documento -> el PERFIL FISCAL y la TIENDA;
 *  2. el PERFIL FISCAL -> el ENTORNO de emision (el de papel `issuer`), segun
 *     el interruptor `fiscal.environment`;
 *  3. el ENTORNO -> el PROVEEDOR, que tiene que estar ACTIVO;
 *  4. el PROVEEDOR -> su TIPO (`ProviderKind`), y del tipo sale la
 *     IMPLEMENTACION.
 *
 * Y EL DOMINIO SOLO RAMIFICA SOBRE `ProviderKind`: el tipo de canal es un
 * dato generico (design Â§C.1, ADR-0003). Un tipo sin implementacion es un
 * ERROR CON MENSAJE, no un silencio: no hay a que actor externo conectarse, y
 * un actor emulado emitiria comprobantes que no existen.
 *
 * Y LA RESOLUCION TIENE DOS PUERTAS: `resolve()` devuelve la IMPLEMENTACION
 * (y falla si el canal no la tiene), y `kind()` devuelve solo el TIPO del
 * canal (y no falla por eso). Preguntar por el canal de una tienda no es
 * emitir por ese canal, y una pregunta no puede ser un fallo.
 *
 * Y EL DOMINIO HABLA CODIGOS: cada fallo de la resolucion lanza la excepcion
 * base con un codigo estable y sus parametros, y la frase vive en el
 * CATALOGO. Un canal que no se puede resolver NO se dice con una frase
 * escrita en el codigo: se dice con un codigo que se busca, se traduce y se
 * revisa.
 */
final class FiscalProviderResolver
{
    /**
     * Los entornos que la resolucion admite.
     */
    private const ENTORNOS = ['testing', 'production'];

    /**
     * La DEMANDA de las credenciales del canal.
     *
     * No tiene dependencias: la regla (que credencial falta, y de que
     * variable sale) la fija ella.
     */
    private readonly ProviderCredentialResolver $credenciales;

    public function __construct(private readonly Connection $connection)
    {
        $this->credenciales = new ProviderCredentialResolver;
    }

    /**
     * Resuelve el proveedor del perfil fiscal de la tienda.
     *
     * @param  int  $documentSeriesId  La serie del DOCUMENTO de la venta: de
     *                                 ella salen el perfil fiscal y la
     *                                 tienda.
     * @param  int|null  $saleId  La VENTA que se esta emitiendo: el canal la
     *                            necesita para reutilizar su numero de
     *                            control.
     *
     * @throws DomainException Cuando no hay entorno, el proveedor esta
     *                         inactivo, o su tipo no tiene implementacion.
     */
    public function resolve(int $documentSeriesId, ?int $saleId = null): ElectronicInvoiceProvider
    {
        $serie = $this->serie($documentSeriesId);

        $perfilId = (int) $serie->fiscal_profile_id;
        $tiendaId = (int) $serie->store_id;

        $proveedor = $this->proveedorDe($serie);

        return $this->implementacion($proveedor, $perfilId, $documentSeriesId, $tiendaId, $saleId);
    }

    /**
     * El TIPO del canal: el `ProviderKind` del proveedor que emite.
     *
     * REGLA que fija este mÃ©todo: *el canal se RESUELVE sin instanciarlo*.
     * El camino es el MISMO que el de `resolve()` (la serie del documento ->
     * el perfil -> el entorno -> el proveedor), pero se detiene ANTES de
     * deducir la implementacion. Asi se puede preguntar por el canal de una
     * tienda cuyo canal todavia NO tiene adaptador (un `portal`), sin que la
     * pregunta sea un fallo: preguntar por el canal no es emitir.
     *
     * @throws DomainException Cuando no hay entorno, el proveedor esta
     *                         inactivo, o su tipo no existe.
     */
    public function kind(int $documentSeriesId): ProviderKind
    {
        $serie = $this->serie($documentSeriesId);

        return $this->tipo($this->proveedorDe($serie));
    }

    /**
     * La CREDENCIAL que un canal necesita, o un ERROR UTIL.
     *
     * El camino es el de la RESOLUCION: la serie -> el perfil -> el entorno ->
     * el proveedor. El canal no sabe de que proveedor se trata (eso lo dicen
     * las FILAS), y el proveedor es el que declara el prefijo de la variable
     * de entorno donde vive el secreto.
     *
     * Y EL SECRETO NO SE ESCRIBE EN NINGUN SITIO: solo se devuelve a quien
     * lo pide, y el mensaje que dice que falta nombra la VARIABLE, no el
     * valor.
     *
     * @throws DomainException Cuando el canal local la pide, cuando la fila
     *                         no declara prefijo o cuando la variable de
     *                         entorno no esta definida.
     */
    public function credential(int $documentSeriesId, string $variable): string
    {
        $serie = $this->serie($documentSeriesId);

        $perfilId = (int) $serie->fiscal_profile_id;

        $entorno = $this->entorno($perfilId);
        $proveedor = $this->proveedor($entorno, $perfilId);

        return $this->credenciales->resolve($proveedor, $variable);
    }

    /**
     * La SERIE del documento: de ella salen el perfil y la tienda.
     */
    private function serie(int $documentSeriesId): object
    {
        $serie = $this->connection->table('fiscal_series')
            ->where('id', $documentSeriesId)
            ->first();

        if ($serie === null) {
            throw new DomainException(DomainErrorCode::FISCAL_SERIE_INEXISTENTE, ['series' => $documentSeriesId]);
        }

        return $serie;
    }

    /**
     * El ENTORNO de emision del perfil: el que dice el interruptor.
     *
     * El interruptor `fiscal.environment` elige el entorno: el de pruebas
     * cuando es `testing` y el de produccion cuando es `production`. El
     * entorno es el de PAPEL `issuer`: el papel es el del despliegue (el
     * sistema es emisor, imprenta o ambos) y no un literal del codigo.
     */
    private function entorno(int $perfilId): FiscalProfileEnvironment
    {
        $nombre = $this->entornoNombre();

        $columna = $nombre === 'production' ? 'is_production' : 'is_testing';

        $entorno = FiscalProfileEnvironment::query()
            ->where('fiscal_profile_id', $perfilId)
            ->where('role', EnvironmentRole::Issuer->value)
            ->where($columna, true)
            ->orderBy('id')
            ->first();

        if ($entorno === null) {
            throw new DomainException(DomainErrorCode::FISCAL_PERFIL_SIN_ENTORNO, [
                'profile' => $perfilId,
                'environment' => $nombre,
            ]);
        }

        return $entorno;
    }

    /**
     * El NOMBRE del entorno configurado.
     */
    private function entornoNombre(): string
    {
        $nombre = (string) config('fiscal.environment', 'testing');

        if (! in_array($nombre, self::ENTORNOS, true)) {
            throw new DomainException(DomainErrorCode::FISCAL_ENTORNO_DESCONOCIDO, [
                'environment' => $nombre,
                'allowed' => implode(' y ', self::ENTORNOS),
            ]);
        }

        return $nombre;
    }

    /**
     * El PROVEEDOR del entorno, que tiene que estar ACTIVO.
     */
    private function proveedor(FiscalProfileEnvironment $entorno, int $perfilId): FiscalProvider
    {
        if ($entorno->provider_id === null) {
            throw new DomainException(DomainErrorCode::FISCAL_ENTORNO_SIN_PROVEEDOR, [
                'environment' => (string) $entorno->code,
                'profile' => $perfilId,
            ]);
        }

        $proveedor = FiscalProvider::query()->find($entorno->provider_id);

        if ($proveedor === null) {
            throw new DomainException(DomainErrorCode::FISCAL_PROVEEDOR_INEXISTENTE, [
                'provider' => (int) $entorno->provider_id,
            ]);
        }

        if (! $proveedor->is_active) {
            throw new DomainException(DomainErrorCode::FISCAL_PROVEEDOR_INACTIVO, [
                'provider' => (string) $proveedor->code,
                'profile' => $perfilId,
            ]);
        }

        return $proveedor;
    }

    /**
     * El PROVEEDOR del canal de una SERIE: el del entorno que le toca.
     *
     * REGLA que fija este mÃ©todo: *el camino de la resoluciÃ³n es UNO*. La
     * serie dice el perfil, el perfil dice el entorno (el que dice el
     * interruptor), el entorno dice el proveedor, y el proveedor dice el
     * tipo. Tanto `resolve()` como `kind()` pasan por aquÃ­: dos caminos
     * serÃ­an dos reglas, y las dos divergirÃ­an.
     */
    private function proveedorDe(object $serie): FiscalProvider
    {
        $perfilId = (int) $serie->fiscal_profile_id;

        $entorno = $this->entorno($perfilId);

        return $this->proveedor($entorno, $perfilId);
    }

    /**
     * El TIPO del proveedor: el `ProviderKind` que declara.
     *
     * @throws DomainException Cuando el tipo declarado no existe.
     */
    private function tipo(FiscalProvider $proveedor): ProviderKind
    {
        $tipo = ProviderKind::tryFrom((string) $proveedor->kind);

        if ($tipo === null) {
            throw new DomainException(DomainErrorCode::FISCAL_CANAL_DESCONOCIDO, [
                'kind' => (string) $proveedor->kind,
                'allowed' => implode(', ', array_column(ProviderKind::cases(), 'value')),
            ]);
        }

        return $tipo;
    }

    /**
     * La IMPLEMENTACION, deducida del TIPO del proveedor.
     *
     * REGLA que fija este metodo: *un tipo sin implementacion NO se emula*.
     * El dominio solo ramifica sobre `ProviderKind`, que es un dato generico
     * (design Â§C.1).
     */
    private function implementacion(
        FiscalProvider $proveedor,
        int $perfilId,
        int $documentSeriesId,
        int $storeId,
        ?int $saleId = null,
    ): ElectronicInvoiceProvider {
        $tipo = $this->tipo($proveedor);

        return match ($tipo) {
            // El ROL DUAL: el sistema es emisor E imprenta, y el numero de
            // control lo genera el generador local.
            ProviderKind::Printer => new LocalPrinterProvider(
                $this->connection,
                new ControlNumberGenerator($this->connection, new NumberSeries($this->connection)),
                $documentSeriesId,
                $perfilId,
                $storeId,
                $saleId,
            ),

            // Un canal EXTERNO no se emula: no hay a que actor conectarse, y
            // un actor de mentira emitiria comprobantes que no existen.
            ProviderKind::Pac, ProviderKind::Portal => throw new DomainException(
                DomainErrorCode::FISCAL_CANAL_SIN_IMPLEMENTACION,
                [
                    'provider' => (string) $proveedor->code,
                    'profile' => $perfilId,
                    'kind' => (string) $proveedor->kind,
                ],
            ),
        };
    }
}
