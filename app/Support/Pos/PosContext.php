<?php

namespace App\Support\Pos;

use App\Domain\Accounting\ChartOfAccounts;
use App\Domain\Exceptions\DomainErrorCode;
use App\Domain\Exceptions\DomainException;
use App\Domain\Fiscal\Enums\ProviderKind;
use App\Domain\Fiscal\FiscalProviderResolver;
use App\Domain\Fiscal\StoreFiscalProfileResolver;
use App\Domain\Stores\BusinessStores;
use App\Models\Store;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\Connection;
use Illuminate\Support\Carbon;
use RuntimeException;

/**
 * El CONTEXTO de la caja: la tienda donde se cobra, sus series fiscales, sus
 * dos fechas y su plan de cuentas.
 *
 * REGLA que fija esta clase: *la caja trabaja sobre UN contexto y ese
 * contexto se resuelve UNA vez por peticion*. La pantalla de la caja, la
 * busqueda de productos y el cobro tienen que hablar de la MISMA tienda, de
 * las MISMAS series y de la MISMA fecha de negocio: si cada uno resolviera su
 * propia tienda por su cuenta, la pantalla podria ensenar un producto de una
 * tienda y el cobro escribir la venta en otra.
 *
 * Por eso el contexto se cachea: cada dato se resuelve la PRIMERA vez que se
 * pide y de ahi en adelante sale de la memoria de la peticion.
 *
 * QUE RESUELVE, Y POR QUE:
 *
 *  - LA TIENDA ACTIVA: la que la persona ha ELEGIDO (la de la sesion, si
 *    esta dentro de las tiendas donde puede operar), y si no ha elegido
 *    ninguna, la primera tienda del usuario (`user_stores`) DENTRO del ambito
 *    de tiendas de su rol (`role_store_scopes`), y si el usuario no tiene
 *    ninguna, la primera tienda activa del sistema que este en ese ambito.
 *    Un rol sin ambito alcanza todas las tiendas. Ver `store()`,
 *    `activeStoreId()` y `permittedStoreIds()`.
 *
 *    Y EL AMBITO DEL ROL NO SE MUDA CON LA ELECCION: el selector elige DONDE
 *    se opera, no lo que se puede LEER. El alcance de las listas y de los
 *    reportes sigue siendo el del rol (`scopeIds()`), y el `StoreScope` de las
 *    ventas (F3-04) sigue siendo el que acota la lectura.
 *  - LAS SERIES: la del documento y la del CONTROL de esa tienda. Las dos
 *    salen del PERFIL FISCAL de la tienda, y el perfil se RESUELVE: el que la
 *    tienda declara, o el vigente de su pais. Ver `documentSeriesId()` y
 *    `controlSeriesId()`.
 *  - EL CANAL FISCAL: el tipo de proveedor por el que emite la tienda, y la
 *    respuesta a la pregunta de quien asigna el numero de control. Ver
 *    `providerKind()` e `issuerReservesControl()`.
 *  - LAS DOS FECHAS: la de emision (el instante) y la de NEGOCIO (la que
 *    manda la caja). Las dos en la zona horaria de la TIENDA, no la del
 *    servidor. Ver `issuedAt()` y `businessDate()`.
 *  - EL PLAN DE CUENTAS: el de la tienda, leido de sus vinculos. Si le falta
 *    un rol, la resolucion falla con un mensaje util: no hay plan por defecto.
 *    Ver `accounts()`.
 *
 * NO ES UN SERVICIO DE DOMINIO: no cobra, no escribe y no decide nada de
 * negocio. Solo resuelve y cachea el escenario. Por eso NO es `readonly`: para
 * cachear tiene que poder guardar lo ya resuelto.
 */
final class PosContext
{
    /** La tienda ya resuelta. */
    private ?Store $store = null;

    /** Las series ya resueltas. */
    private bool $seriesResolved = false;

    /** El id de la serie del documento. */
    private ?int $documentSeriesId = null;

    /** El id de la serie del control. */
    private ?int $controlSeriesId = null;

    /** El id de la serie de las cotizaciones. */
    private ?int $quotationSeriesId = null;

    /** El id de la serie de los pedidos. */
    private ?int $orderSeriesId = null;

    /** El canal fiscal ya resuelto. */
    private ?ProviderKind $providerKind = null;

    /** La moneda ya resuelta. */
    private ?string $currencyCode = null;

    /** El plan de cuentas ya resuelto. */
    private ?array $accounts = null;

    /** La zona horaria ya resuelta. */
    private ?DateTimeZone $timezone = null;

    /** El instante de emision ya resuelto. */
    private ?DateTimeImmutable $issuedAt = null;

    /** La fecha de negocio ya resuelta. */
    private ?DateTimeImmutable $businessDate = null;

    /**
     * El AMBITO DE TIENDAS del rol del usuario, ya resuelto.
     *
     * Una lista vacia significa "sin ambito": el alcance son todas las
     * tiendas. `null` significa "todavia no resuelto".
     *
     * @var list<int>|null
     */
    private ?array $ambito = null;

    /**
     * La REGLA de que tienda cuenta, ya resuelta.
     */
    private ?BusinessStores $businessStores = null;

    /**
     * LAS TIENDAS DEL NEGOCIO, ya leidas.
     *
     * @var array{stores: list<array{id: int, name: string, code_name: string|null}>, demo_excluded: int}|null
     */
    private ?array $negocio = null;

    /**
     * @param  Connection  $connection  La MISMA conexion que usa el checkout:
     *                                  si el contexto leyera por otra, no veria
     *                                  la transaccion de la venta.
     * @param  int|null  $userId  El usuario autenticado; `null` si no hay
     *                            ninguno (una consola sin sesion).
     */
    public function __construct(
        private readonly Connection $connection,
        private readonly ?int $userId = null,
    ) {}

    /**
     * La TIENDA ACTIVA de la caja.
     *
     * REGLA que fija este metodo: *la tienda de la caja es la del usuario, y
     * solo si el usuario no tiene ninguna, la primera tienda activa*.
     *
     *  1. La PRIMERA tienda del usuario: la de `user_stores` con estado
     *     `active` y con la tienda ACTIVA, por `sort_order` y, a igualdad, por
     *     id. Un vinculo desactivado NO es una tienda donde el usuario venda:
     *     la desactivacion es por tienda, y el usuario que se da de baja en
     *     una tienda sigue operando en las demas. Y una tienda desactivada
     *     (`stores.status`) no es una tienda donde se cobre: en una tienda
     *     desactivada no se vende.
     *  2. Si el usuario no tiene ninguna (o no hay usuario), la PRIMERA
     *     tienda activa del sistema (`stores.status`), por id.
     *
     * @throws RuntimeException Cuando no hay ninguna tienda activa: sin
     *                          tienda la caja no tiene donde cobrar.
     */
    public function store(): Store
    {
        if ($this->store !== null) {
            return $this->store;
        }

        $store = $this->resolveStore();

        if ($store === null) {
            throw new DomainException(DomainErrorCode::POS_SIN_TIENDA_ACTIVA, []);
        }

        return $this->store = $store;
    }

    /**
     * La serie que reparte el numero de DOCUMENTO de la tienda.
     *
     * Es `null` cuando la tienda no tiene serie de documento: el numero de
     * un documento fiscal no se inventa, se reserva, y sin serie no hay nada
     * que reservar.
     */
    public function documentSeriesId(): ?int
    {
        $this->resolveSeries();

        return $this->documentSeriesId;
    }

    /**
     * La serie que reparte el numero de CONTROL de la tienda.
     *
     * Es `null` cuando la tienda no tiene serie de control: no todas las
     * tiendas necesitan numero de control, y su ausencia no es un error.
     */
    public function controlSeriesId(): ?int
    {
        $this->resolveSeries();

        return $this->controlSeriesId;
    }

    /**
     * La serie que reparte el numero de las COTIZACIONES de la tienda.
     *
     * Y POR QUE ES OTRA SERIE, Y NO LA DEL DOCUMENTO: la cotizacion es un
     * documento COMERCIAL, no fiscal. Su numero va en su propia serie (el
     * papel `quotation`), y una cotizacion que nadie acepta no puede quemar
     * un correlativo fiscal (ADR-0001: el numero emitido no vuelve).
     *
     * Es `null` cuando la tienda no tiene serie de cotizaciones: no todas las
     * tiendas cotizan, y su ausencia no es un error.
     */
    public function quotationSeriesId(): ?int
    {
        $this->resolveSeries();

        return $this->quotationSeriesId;
    }

    /**
     * La serie que reparte el numero de los PEDIDOS de la tienda.
     *
     * Y POR QUE ES OTRA SERIE, Y NO LA DEL DOCUMENTO: el pedido es un
     * documento COMERCIAL, no fiscal (ADR-0007). Su numero va en su propia
     * serie (el papel `order`), y un pedido que nadie convierte no puede
     * quemar un correlativo fiscal (ADR-0001: el numero emitido no vuelve).
     *
     * Es `null` cuando la tienda no tiene serie de pedidos: no todas las
     * tiendas los toman, y su ausencia no es un error.
     */
    public function orderSeriesId(): ?int
    {
        $this->resolveSeries();

        return $this->orderSeriesId;
    }

    /**
     * El CANAL fiscal de la tienda: el tipo de proveedor por el que emite.
     *
     * REGLA que fija este método: *el canal se RESUELVE, no se supone*. La
     * pregunta "¿quien asigna el numero de control?" es una propiedad del
     * CANAL, y el canal sale de las FILAS: la serie del documento -> el perfil
     * fiscal -> el entorno de emision -> el proveedor -> su tipo. El resolutor
     * (`FiscalProviderResolver`) es el dueño de ese camino, y aqui no se
     * reimplementa: se le pregunta.
     *
     * Y SE RESUELVE SIN INSTANTIAR EL CANAL: preguntar por el tipo del canal
     * no es emitir por ese canal, asi que un canal que todavia no tiene
     * adaptador (un `portal`) se puede preguntar sin que la pregunta sea un
     * fallo.
     *
     * @throws RuntimeException Cuando la tienda no tiene serie de documento,
     *                          o su perfil no declara ningun canal de
     *                          emision.
     */
    public function providerKind(): ProviderKind
    {
        if ($this->providerKind !== null) {
            return $this->providerKind;
        }

        $seriesId = $this->documentSeriesId();

        if ($seriesId === null) {
            throw new DomainException(DomainErrorCode::POS_SIN_SERIE_DOCUMENTO, ['store' => (int) $this->store()->id]);
        }

        return $this->providerKind = (new FiscalProviderResolver($this->connection))
            ->kind($seriesId);
    }

    /**
     * ¿El EMISOR reserva el numero de control en este canal?
     *
     * REGLA que fija este método: *la respuesta la da el DOMINIO*. El canal
     * es un dato, y el dato sabe quien asigna el control
     * (`ProviderKind::issuerReservesControl()`): el emisor reserva el
     * numero cuando es tambien la imprenta, y no lo reserva cuando hay una
     * autoridad detras.
     */
    public function issuerReservesControl(): bool
    {
        return $this->providerKind()->issuerReservesControl();
    }

    /**
     * El CODIGO de la moneda de la tienda.
     *
     * REGLA que fija este metodo: *la moneda es la del perfil fiscal de la
     * tienda, y si no lo hay, la del pais de la tienda*. Las dos son FILAS:
     * no hay ningun literal de pais aqui.
     *
     * @throws RuntimeException Cuando la tienda no tiene moneda.
     */
    public function currencyCode(): string
    {
        if ($this->currencyCode !== null) {
            return $this->currencyCode;
        }

        $delPerfil = $this->currencyOfProfile();

        if ($delPerfil !== null) {
            return $this->currencyCode = $delPerfil;
        }

        $delPais = $this->currencyOfCountry();

        if ($delPais !== null) {
            return $this->currencyCode = $delPais;
        }

        throw new DomainException(DomainErrorCode::POS_SIN_MONEDA, ['store' => (int) $this->store()->id]);
    }

    /**
     * La MONEDA de la tienda, con su simbolo y sus separadores.
     *
     * REGLA que fija este metodo: *el codigo de la moneda no basta para
     * enseñar un importe*. Un importe sin el simbolo y sin los separadores no
     * se lee, asi que la fila de `currencies` viaja entera a la pantalla: el
     * simbolo, donde va el simbolo, los decimales y los dos separadores.
     *
     * Los datos son de la FILA, no de la interfaz: el simbolo y los
     * separadores cambian de pais a pais, y un literal en la pantalla es un
     * fork por pais.
     *
     * @return array{code: string, symbol: string|null, symbol_position: string|null, decimals: int, thousand_separator: string|null, decimal_separator: string|null}
     *
     * @throws RuntimeException Cuando la moneda declarada no existe.
     */
    public function currency(): array
    {
        $code = $this->currencyCode();

        $row = $this->connection->table('currencies')->where('code', $code)->first();

        if ($row === null) {
            throw new DomainException(DomainErrorCode::POS_MONEDA_INEXISTENTE, ['currency' => (string) $code, 'store' => (int) $this->store()->id]);
        }

        return [
            'code' => (string) $row->code,
            'symbol' => $row->symbol === null ? null : (string) $row->symbol,
            'symbol_position' => $row->symbol_position === null ? null : (string) $row->symbol_position,
            'decimals' => (int) $row->decimals,
            'thousand_separator' => $row->thousand_separator === null ? null : (string) $row->thousand_separator,
            'decimal_separator' => $row->decimal_separator === null ? null : (string) $row->decimal_separator,
        ];
    }

    /**
     * El PLAN DE CUENTAS de la tienda: rol => codigo de cuenta.
     *
     * REGLA que fija este metodo: *el plan de la tienda se LEE DE SUS
     * VINCULOS, y si le falta un rol, la resolucion FALLA*. NO hay un plan por
     * defecto: el plan de una tienda es un dato del negocio, y un plan
     * incompleto es un plan que hay que ver.
     *
     * @return array<string, string>
     *
     * @throws RuntimeException Cuando al plan de la tienda le falta un rol.
     */
    public function accounts(): array
    {
        if ($this->accounts !== null) {
            return $this->accounts;
        }

        return $this->accounts = (new ChartOfAccounts($this->connection))
            ->plan((int) $this->store()->id);
    }

    /**
     * La ZONA HORARIA de la tienda.
     *
     * Es la de `store_settings.timezone`, y si la tienda no la declara, la
     * de la aplicacion. El reloj de la caja es el de la TIENDA: dos tiendas
     * en paises distintos no comparten reloj.
     */
    public function timezone(): DateTimeZone
    {
        if ($this->timezone !== null) {
            return $this->timezone;
        }

        return $this->timezone = $this->timezoneOf((int) $this->store()->id);
    }

    /**
     * La ZONA HORARIA de una TIENDA CONCRETA.
     *
     * Y POR QUE ES PARA UNA TIENDA Y NO SOLO PARA LA ACTIVA: *el reloj del
     * negocio es el de la tienda*, y hay quien tiene que preguntarle a una
     * tienda que no es la activa: la venta de ayer, el informe de otra
     * tienda, y los escenarios de las pruebas, que tienen que escribir la
     * fecha de negocio de la TIENDA que les da y no la del servidor.
     *
     * Y SI LA TIENDA NO LA DECLARA, LA DE LA APLICACION: una tienda sin zona
     * declarada no tiene reloj propio, y el del servidor es el que hay.
     */
    public function timezoneOf(int $storeId): DateTimeZone
    {
        $timezone = $this->connection->table('store_settings')
            ->where('store_id', $storeId)
            ->value('timezone');

        $nombre = is_string($timezone) ? trim($timezone) : '';

        if ($nombre === '') {
            $nombre = (string) config('app.timezone');
        }

        return new DateTimeZone($nombre);
    }

    /**
     * La FECHA DE NEGOCIO de una TIENDA CONCRETA: el dia de esa tienda.
     *
     * Y ES EL DIA DE LA TIENDA, NO EL DEL SERVIDOR: una venta cobrada a las
     * once de la noche pertenece al dia de la tienda, no al del servidor. Y
     * por eso los escenarios tienen que escribir ESTA fecha: una venta con la
     * fecha del servidor y una caja con la fecha de la tienda son DOS dias
     * distintos, y la guarda del dia cerrado compararia dos dias que no son
     * el mismo (y pasaria por el motivo equivocado).
     *
     * @param  int  $storeId  La tienda cuyo dia de negocio se quiere.
     */
    public function businessDateOf(int $storeId): DateTimeImmutable
    {
        $zona = $this->timezoneOf($storeId);

        $ahora = Carbon::now($zona);

        return new DateTimeImmutable($ahora->format('Y-m-d'), $zona);
    }

    /**
     * El INSTANTE de emision del documento: el ahora de la tienda.
     *
     * Y EL AHORA ES DE CARBON, NO DE LA BIBLIOTECA NATIVA: asi el reloj se
     * puede CONGELAR en una prueba (`travelTo`), que es lo que permite
     * probar el dia de negocio sin depender de la hora en que corra la
     * suite.
     */
    public function issuedAt(): DateTimeImmutable
    {
        return $this->issuedAt ??= Carbon::now($this->timezone())->toDateTimeImmutable();
    }

    /**
     * La FECHA DE NEGOCIO: la que manda la caja.
     *
     * Es el dia de la tienda, a medianoche. Puede NO ser el dia de emision:
     * una venta que se emite a las once de la noche pertenece, si el negocio
     * dice que el dia cierra a las seis, al dia de NEGOCIO de la tienda.
     */
    public function businessDate(): DateTimeImmutable
    {
        if ($this->businessDate !== null) {
            return $this->businessDate;
        }

        $issuedAt = $this->issuedAt();

        return $this->businessDate = new DateTimeImmutable(
            $issuedAt->format('Y-m-d'),
            $this->timezone()
        );
    }

    /**
     * La tienda del usuario, o la primera tienda activa.
     */
    private function resolveStore(): ?Store
    {
        $storeId = $this->activeStoreId() ?? $this->firstActiveStoreId();

        if ($storeId === null) {
            return null;
        }

        return Store::query()->find($storeId);
    }

    /**
     * El id de la TIENDA ACTIVA: la de la SESION si el usuario puede operar
     * en ella, y si no, la primera donde puede operar.
     *
     * REGLA que fija este metodo: *la tienda activa la elige la persona, y su
     * eleccion se guarda en la SESION*. Sin eleccion, la tienda activa es la
     * primera donde el usuario puede operar: el comportamiento de siempre.
     *
     * Y LA ELECCION SE COMPRUEBA, NO SE CREE: el id de la sesion solo vale si
     * es una de las tiendas donde el usuario puede operar. Un id guardado a
     * mano, o de una sesion de una persona que ya no opera en esa tienda, no
     * mueve la caja de sitio.
     *
     * Y SIN USUARIO NO HAY SESION QUE CONSULtar: la consola no tiene tienda
     * activa, y su tienda es la primera activa del sistema.
     *
     * Y LA TIENDA DE DEMOSTRACION NO ES UNA OPCION: si no hay ninguna tienda
     * del negocio donde la persona pueda operar, la caja se abre en la tienda
     * de demostracion SOLO si la instalacion es una demostracion (es decir,
     * si no tiene ninguna tienda del negocio). Ver `tiendaDeDemostracion()`.
     */
    public function activeStoreId(): ?int
    {
        $permitidas = $this->permittedStoreIds();

        if ($permitidas === []) {
            return $this->tiendaDeDemostracion();
        }

        if ($this->userId !== null) {
            $deLaSesion = (new ActiveStore)->sessionStoreId();

            if ($deLaSesion !== null && in_array($deLaSesion, $permitidas, true)) {
                return $deLaSesion;
            }
        }

        return $permitidas[0];
    }

    /**
     * LA TIENDA DE DEMOSTRACION, CUANDO ES LA TIENDA DE LA INSTALACION.
     *
     * REGLA que fija este metodo: *la tienda de demostracion es la tienda de
     * una instalacion de DEMOSTRACION, y de ninguna otra*. Una instalacion
     * recien sembrada no tiene ninguna tienda del negocio (la unica que hay es
     * la de demostracion, con su catalogo, su stock y sus series), y una caja
     * sin tienda no tiene donde cobrar: ahi la tienda de demostracion ES la
     * tienda.
     *
     * Y EN CUALQUIER OTRO CASO NO: en cuanto la instalacion tiene una tienda
     * del negocio, la de demostracion es el resto que vino de la semilla, y ahi
     * avisa el despliegue (`ops:check-deployment`) para que la desactive.
     *
     * @return int|null La tienda de demostracion, si la persona puede operar
     *                  en ella; `null` si no hay ninguna.
     */
    private function tiendaDeDemostracion(): ?int
    {
        // La instalacion TIENE tiendas del negocio: la de demostracion no es la
        // tienda de nadie, y una persona sin tienda donde cobrar se queda sin
        // caja (que se dice), no con una tienda de mentira.
        if ($this->negocio()['stores'] !== []) {
            return null;
        }

        $candidatas = $this->candidatas();

        foreach ($this->businessStores()->demoStores() as $tienda) {
            if (in_array($tienda['id'], $candidatas, true)) {
                return $tienda['id'];
            }
        }

        return null;
    }

    /**
     * Las TIENDAS donde el usuario puede OPERAR.
     *
     * REGLA que fija este metodo: *se puede operar donde se esta vinculado Y
     * dentro del ambito del rol Y la tienda es del NEGOCIO*. Las tres cosas,
     * y en ese orden: el vinculo dice dentro de cual se opera, el ambito del
     * rol es la frontera, y la tienda de DEMOSTRACION no es una tienda del
     * negocio (no tiene cuentas, ni perfil fiscal de produccion, ni nada del
     * negocio).
     *
     * Y LA REGLA DE QUE TIENDA CUENTA LA DICE `BusinessStores`, la MISMA que
     * leen la puerta del arranque y el checklist del corte: el mostrador no
     * tiene su propia nocion de que tienda cuenta. Si la tuviera, habria dos
     * verdades, y la segunda se queda atras: en una instalacion real, el cajero
     * podria operar y vender en la tienda de demostracion.
     *
     * @return list<int> Los ids de las tiendas, en el orden en que se ofrecen.
     */
    public function permittedStoreIds(): array
    {
        $idsDelNegocio = array_column($this->negocio()['stores'], 'id');

        return array_values(array_intersect($this->candidatas(), $idsDelNegocio));
    }

    /**
     * Las TIENDAS donde el usuario puede OPERAR, con su nombre.
     *
     * Y EN EL MISMO ORDEN que `permittedStoreIds()`: el orden es el del
     * vinculo (`sort_order`), y es el orden en que el selector las ofrece.
     *
     * @return list<array{id: int, name: string, code_name: string|null}>
     */
    public function permittedStores(): array
    {
        $ids = $this->permittedStoreIds();

        if ($ids === []) {
            return [];
        }

        $filas = $this->connection->table('stores')
            ->whereIn('id', $ids)
            ->get()
            ->keyBy('id');

        $tiendas = [];

        foreach ($ids as $id) {
            $fila = $filas->get($id);

            if ($fila === null) {
                continue;
            }

            $tiendas[] = [
                'id' => (int) $fila->id,
                'name' => (string) $fila->name,
                'code_name' => $fila->code_name,
            ];
        }

        return $tiendas;
    }

    /**
     * LAS TIENDAS donde la persona PODRIA operar, sin la regla del negocio: el
     * vinculo por tienda y el ambito del rol.
     *
     * @return list<int>
     */
    private function candidatas(): array
    {
        $vinculadas = $this->linkedStoreIds();

        if ($vinculadas !== []) {
            return $vinculadas;
        }

        return $this->activeStoreIdsInScope();
    }

    /**
     * LAS TIENDAS DEL NEGOCIO: las que cuentan.
     *
     * Y LA REGLA ES LA DE `BusinessStores`, la misma que leen la puerta del
     * arranque (`ops:check-opening-balances`) y el checklist del corte
     * (`ops:opening-balances-checklist`): la tienda de demostracion NO es una
     * tienda del negocio.
     *
     * @return array{stores: list<array{id: int, name: string, code_name: string|null}>, demo_excluded: int}
     */
    private function negocio(): array
    {
        return $this->negocio ??= $this->businessStores()->ofTheBusiness();
    }

    /**
     * LA REGLA de que tienda cuenta, en su unico sitio.
     */
    private function businessStores(): BusinessStores
    {
        return $this->businessStores ??= new BusinessStores($this->connection);
    }

    /**
     * Las tiendas VINCULADAS al usuario que estan dentro del ambito del rol.
     *
     * La tienda tambien tiene que estar ACTIVA: una tienda desactivada no es
     * una tienda donde se cobre.
     *
     * Y TIENE QUE ESTAR EN EL AMBITO DEL ROL: un usuario cuyo rol tiene
     * ambito en la tienda A no vende en la tienda B, ni aunque tenga el
     * vinculo. El ambito manda sobre el vinculo.
     *
     * @return list<int>
     */
    private function linkedStoreIds(): array
    {
        if ($this->userId === null) {
            return [];
        }

        $consulta = $this->connection->table('user_stores')
            ->join('stores', 'stores.id', '=', 'user_stores.store_id')
            ->where('user_stores.user_id', $this->userId)
            ->where('user_stores.status', 'active')
            ->where('stores.status', true);

        $ambito = $this->scopeIds();

        if ($ambito !== null) {
            $consulta->whereIn('stores.id', $ambito);
        }

        $ids = $consulta
            ->orderBy('user_stores.sort_order')
            ->orderBy('user_stores.id')
            ->pluck('stores.id')
            ->all();

        return array_values(array_map('intval', $ids));
    }

    /**
     * Las tiendas ACTIVAS dentro del ambito del rol.
     *
     * Y la primera DENTRO del ambito del rol: el recurso es la tienda donde
     * se puede cobrar, y el ambito del rol dice donde se puede cobrar.
     *
     * @return list<int>
     */
    private function activeStoreIdsInScope(): array
    {
        $consulta = $this->connection->table('stores')
            ->where('status', true);

        $ambito = $this->scopeIds();

        if ($ambito !== null) {
            $consulta->whereIn('id', $ambito);
        }

        $ids = $consulta
            ->orderBy('id')
            ->pluck('id')
            ->all();

        return array_values(array_map('intval', $ids));
    }

    /**
     * La PRIMERA tienda activa del sistema.
     *
     * Y la primera DENTRO del ambito del rol: el recurso es la tienda donde
     * se puede cobrar, y el ambito del rol dice donde se puede cobrar.
     */
    private function firstActiveStoreId(): ?int
    {
        $ids = $this->activeStoreIdsInScope();

        return $ids === [] ? null : $ids[0];
    }

    /**
     * El AMBITO DE TIENDAS del rol del usuario: las tiendas donde puede
     * operar.
     *
     * REGLA que fija este metodo: *el ambito es del ROL, y si el rol no tiene
     * ninguno, el alcance son todas las tiendas*. El ambito se lee de
     * `role_store_scopes`, que es la fila: el codigo no escribe el nombre de
     * ninguna tienda.
     *
     * Y UN USUARIO SIN ROL NO TIENE AMBITO: sin rol no hay ambito, y el
     * alcance es todo. Los permisos son los que ordenan lo que puede hacer,
     * no el ambito.
     *
     * @return list<int>|null Las tiendas del ambito, o `null` si el alcance
     *                        son todas.
     */
    public function scopeIds(): ?array
    {
        if ($this->ambito === null) {
            $this->ambito = $this->tiendasDelAmbito();
        }

        return $this->ambito === [] ? null : $this->ambito;
    }

    /**
     * Las TIENDAS del ambito del rol del usuario.
     *
     * Una lista VACIA significa "sin ambito": el alcance son todas las
     * tiendas.
     *
     * @return list<int>
     */
    private function tiendasDelAmbito(): array
    {
        if ($this->userId === null) {
            return [];
        }

        $roleId = $this->connection->table('users')
            ->where('id', $this->userId)
            ->value('group_id');

        if ($roleId === null) {
            return [];
        }

        $tiendas = $this->connection->table('role_store_scopes')
            ->where('role_id', (int) $roleId)
            ->orderBy('store_id')
            ->pluck('store_id')
            ->all();

        return array_values(array_map('intval', $tiendas));
    }

    /**
     * LAS DOS SERIES de la tienda: la del documento y la del control.
     *
     * REGLA que fija este metodo: *la serie de la tienda es la de su PERFIL
     * FISCAL, y el perfil se RESUELVE*. Una tienda puede tener series de
     * VARIOS perfiles (el sembrador de demostracion deja las de los cinco
     * paises en la tienda de demostracion), y la que vale es la del perfil
     * que le corresponde: el que la tienda DECLARA, o el VIGENTE de su pais.
     *
     * Y CUANDO LA TIENDA DECLARA PAIS Y NO HAY PERFIL VIGENTE, el fallo es
     * UTIL: la tienda no tiene series, y el mensaje dice que tienda es, que
     * pais tiene y que no hay perfil vigente. NO se cae a "la primera serie
     * por rol": esa serie puede ser de otro pais, y una serie ajena no se
     * ve. La PRIMERA SERIE POR ROL queda solo para la tienda que no declara
     * pais, que es el caso en el que no hay nada mas que saber.
     */
    private function resolveSeries(): void
    {
        if ($this->seriesResolved) {
            return;
        }

        $storeId = (int) $this->store()->id;

        // EL PERFIL FISCAL DE LA TIENDA: el que declara, o el vigente de su
        // pais. La VIGENCIA se mide con la FECHA DE LA TIENDA: el reloj de la
        // caja es el de la tienda, y el regimen tambien.
        //
        // Y EL FALLO NO SE MEMORIZA: si la resolucion falla, la marca de
        // "resuelto" NO se pone, y la siguiente llamada falla IGUAL. Un fallo
        // guardado como "no hay series" devolveria una caja sin serie en
        // lugar del motivo, y el motivo es lo que hay que ver.
        $profileId = (new StoreFiscalProfileResolver($this->connection))
            ->resolve($storeId, $this->businessDate()->format('Y-m-d'));

        if ($profileId === null) {
            // La tienda NO declara pais: no hay forma de saber mas, y se toma
            // la primera serie por rol.
            $this->documentSeriesId = $this->firstSeriesIdOfRole($storeId, 'document');
            $this->controlSeriesId = $this->firstSeriesIdOfRole($storeId, 'control');
            $this->quotationSeriesId = $this->firstSeriesIdOfRole($storeId, 'quotation');
            $this->orderSeriesId = $this->firstSeriesIdOfRole($storeId, 'order');
        } else {
            $this->documentSeriesId = $this->seriesIdOfRole($storeId, $profileId, 'document');
            $this->controlSeriesId = $this->seriesIdOfRole($storeId, $profileId, 'control');
            $this->quotationSeriesId = $this->seriesIdOfRole($storeId, $profileId, 'quotation');
            $this->orderSeriesId = $this->seriesIdOfRole($storeId, $profileId, 'order');
        }

        $this->seriesResolved = true;
    }

    /**
     * La serie de un ROL dentro de un perfil fiscal y una tienda.
     */
    private function seriesIdOfRole(int $storeId, int $profileId, string $role): ?int
    {
        $seriesId = $this->connection->table('fiscal_series')
            ->where('store_id', $storeId)
            ->where('fiscal_profile_id', $profileId)
            ->where('series_role', $role)
            ->orderBy('id')
            ->value('id');

        return $seriesId === null ? null : (int) $seriesId;
    }

    /**
     * La primera serie de un ROL en una tienda, sin filtrar por perfil.
     */
    private function firstSeriesIdOfRole(int $storeId, string $role): ?int
    {
        $seriesId = $this->connection->table('fiscal_series')
            ->where('store_id', $storeId)
            ->where('series_role', $role)
            ->orderBy('id')
            ->value('id');

        return $seriesId === null ? null : (int) $seriesId;
    }

    /**
     * La moneda del PERFIL FISCAL de la tienda.
     */
    private function currencyOfProfile(): ?string
    {
        $seriesId = $this->documentSeriesId();

        if ($seriesId === null) {
            return null;
        }

        $profileId = $this->connection->table('fiscal_series')
            ->where('id', $seriesId)
            ->value('fiscal_profile_id');

        if ($profileId === null) {
            return null;
        }

        $code = $this->connection->table('currencies')
            ->join('fiscal_profiles', 'fiscal_profiles.default_currency_id', '=', 'currencies.id')
            ->where('fiscal_profiles.id', (int) $profileId)
            ->value('currencies.code');

        return $code === null ? null : (string) $code;
    }

    /**
     * La moneda del PAIS de la tienda.
     */
    private function currencyOfCountry(): ?string
    {
        $countryId = $this->connection->table('stores')
            ->where('id', $this->store()->id)
            ->value('country_id');

        if ($countryId === null) {
            return null;
        }

        $code = $this->connection->table('currencies')
            ->join('countries', 'countries.default_currency_id', '=', 'currencies.id')
            ->where('countries.id', (int) $countryId)
            ->value('currencies.code');

        return $code === null ? null : (string) $code;
    }
}
