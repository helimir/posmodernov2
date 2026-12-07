<?php

namespace App\Domain\Quotation;

use App\Support\Pos\PosContext;
use Illuminate\Database\Connection;

/**
 * LA CADUCIDAD de la cotizacion: su fecha de validez ya paso.
 *
 * REGLA que fija esta clase: *la caducidad se mide con el dia de la TIENDA*,
 * no con el del servidor. Y con el dia de SU tienda: cada tienda tiene su
 * reloj, y una oferta que caduca a medianoche en la tienda que la emitio.
 *
 * Y LA CADUCIDAD NO ES UN ESTADO: es una COMPARACION entre la fecha de
 * validez de la fila y el dia de la tienda. Por eso la lista puede
 * filtrar por "caducadas" sin que la fila guarde un estado que se mentira:
 * la fila dice hasta cuando vale, y la caducidad se deduce.
 *
 * Y ESTE OBJETO NO MEMORIZA NADA, Y POR QUE:
 *
 * El dia de la tienda es un DATO QUE CAMBIA: el reloj sigue corriendo. Un
 * objeto vivo que se guardara el dia de ayer SE QUEDARIA CON EL RELOJ
 * VIEJO, y una caducidad medida con el reloj de ayer es una caducidad que
 * MIENTE. Y no es una hipotesis: el enrutador de Laravel GUARDA la
 * instancia del controlador entre peticiones (una pantalla abierta, un
 * mostrador con dos pestanas), asi que un dia guardado en un servicio vivo
 * sobrevive a la peticion que lo pidio.
 *
 * La memoria de la peticion la tiene QUIEN LA PIDE (el controlador, que
 * lee el reloj una vez y lo pasa), no el reloj. Por eso la comparacion es
 * PURA: dos fechas, una respuesta.
 */
final class QuotationExpiry
{
    public function __construct(private readonly Connection $connection) {}

    /**
     * El DIA de negocio de una tienda, como texto.
     *
     * Y NO SE MEMORIZA: el reloj de la tienda se lee cada vez que se
     * necesita, y quien lo lee es el que lo guarda mientras dura su
     * peticion.
     */
    public function businessDateOf(int $storeId): string
    {
        return (new PosContext($this->connection))
            ->businessDateOf($storeId)
            ->format('Y-m-d');
    }

    /**
     * ¿Esta cotizacion CADUCO?
     *
     * REGLA que fija este metodo: *caducada es la que su fecha de validez ya
     * paso*. La fecha es inclusiva: la oferta vale SU dia de validez.
     *
     * Y LA COMPARACION ES PURA: el dia de la tienda entra como dato, y no se
     * resuelve dentro. Un reloj que se resuelve dentro puede quedarse
     * viejo; un reloj que entra como dato, no.
     *
     * @param  string  $validUntil  La fecha de validez de la fila (`Y-m-d`).
     * @param  string  $businessDate  El dia de la tienda (`Y-m-d`).
     */
    public function isExpired(string $validUntil, string $businessDate): bool
    {
        return $validUntil < $businessDate;
    }

    /**
     * Los DIAS de negocio de varias tiendas, de una vez.
     *
     * Y EL RESULTADO ES LA MEMORIA DE LA PETICION: un array con el dia de
     * cada tienda, que el controlador usa mientras dura la peticion y que
     * se vuelve a leer en la siguiente.
     *
     * @param  list<int>  $storeIds
     * @return array<int, string>
     */
    public function businessDatesOf(array $storeIds): array
    {
        $dates = [];

        foreach ($storeIds as $storeId) {
            $dates[$storeId] = $this->businessDateOf($storeId);
        }

        return $dates;
    }
}
