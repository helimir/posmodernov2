<?php

namespace App\Http\Controllers;

use App\Domain\Auth\Enums\Permission;
use App\Domain\Dashboard\BusinessPanel;
use App\Domain\Exceptions\DomainException;
use App\Support\Pos\PosContext;
use Illuminate\Database\Connection;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

/**
 * EL PANEL del negocio: la primera pantalla de la aplicacion.
 *
 * REGLA que fija esta clase: *el panel es de SOLO LECTURA*. Enforma, y no
 * escribe: mirar el negocio no puede cambiar el negocio. Ni una venta, ni un
 * asiento, ni una auditoria. Por eso aqui no hay ni un `POST` ni una
 * escritura, y por eso el dominio del panel (`BusinessPanel`) no tiene un
 * solo metodo que escriba.
 *
 * Y EL PANEL HABLA DE UNA TIENDA: la ACTIVA, la donde se opera (F3-11). El
 * ambito del rol es lo que se puede LEER (las listas y los reportes), y el
 * panel es el sitio donde se esta cobrando: un contador que vigila tres
 * tiendas ve el panel de la tienda donde esta y cambia de tienda con el
 * selector. El panel NUNCA agrega tiendas: si lo hiciera, dejaria de ser el
 * panel de la tienda donde se opera.
 *
 * Y LOS DATOS DE HOY SON LOS DEL DIA DE NEGOCIO de esa tienda, no los del
 * servidor: el reloj es el de la tienda (`PosContext::businessDate()`), y un
 * panel que cambia de cifra a medianoche no sirve para cerrar el dia.
 *
 * Y UNA SECCION QUE ES DE OTRO: las peticiones de anulacion pendientes solo
 * se enseñan a quien puede ejecutarlas (`sales.void`), porque esa cola es la
 * mesa de trabajo de quien anula, no un parte del dia.
 *
 * Los importes viajan como TEXTO decimal: las columnas son `numeric(25,4)` y
 * un `float` no es un dinero.
 */
class DashboardController extends Controller
{
    public function __construct(
        private readonly Connection $connection,
        private readonly BusinessPanel $panel,
    ) {}

    /**
     * El PANEL, tal y como lo ve la pantalla.
     *
     * Y SIN TIENDA ACTIVA NO HAY PANEL: una pantalla de una tienda que no
     * existe es una pantalla que miente, y el motivo sale del catalogo.
     */
    public function index(Request $request): Response
    {
        $contexto = new PosContext($this->connection, $request->user()?->id);

        try {
            $tienda = $contexto->store();
            $moneda = $contexto->currency();
        } catch (DomainException $fallo) {
            abort(409, $this->mensajeDelDominio($fallo));
        } catch (RuntimeException $fallo) {
            abort(409, $fallo->getMessage());
        }

        // EL DIA DE NEGOCIO de la tienda: el dato que manda en el panel.
        $fecha = $contexto->businessDate();
        $storeId = (int) $tienda->id;

        $panel = $this->panel->for($storeId, $fecha);

        return Inertia::render('dashboard', [
            // DE QUE TIENDA HABLA: el panel lo dice, con su nombre y su
            // codigo natural.
            'store' => [
                'id' => $storeId,
                'name' => (string) $tienda->name,
                'code_name' => $tienda->code_name,
            ],
            'business_date' => $fecha->format('Y-m-d'),
            // LA MONEDA es la de la tienda: el simbolo y los separadores son
            // dato, no un literal por pais.
            'currency' => $moneda,
            ...$panel,
            'void_requests' => $this->puedeAnular($request)
                ? $this->panel->voidRequests($storeId)
                : null,
        ]);
    }

    /**
     * ¿Quien mira puede ANULAR una venta?
     *
     * Y LA PREGUNTA LA HACE EL BORDE: el permiso es del usuario de la
     * sesion, y el panel solo enseña la cola de las anulaciones a quien puede
     * ejecutarlas.
     */
    private function puedeAnular(Request $request): bool
    {
        return $request->user()?->can(Permission::SalesVoid->value) ?? false;
    }
}
