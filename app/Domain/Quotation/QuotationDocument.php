<?php

namespace App\Domain\Quotation;

use App\Domain\Exceptions\DomainErrorCode;
use App\Domain\Exceptions\DomainException;
use App\Support\Pos\PosBudget;
use App\Support\Pos\PosContext;
use App\Support\Pos\PosCurrency;
use App\Support\Pos\PosQuotationLines;
use DateTimeImmutable;
use Illuminate\Database\Connection;

/**
 * EL DOCUMENTO de la cotizacion: el modelo que se compone desde la fila.
 *
 * REGLA que fija esta clase: *el modelo de la cotizacion se COMPOSE, y lo
 * compone el DOMINIO, no un controlador*.
 *
 * Y POR QUE ESTA CLASE EXISTE: el modelo vivia dentro del controlador que
 * dibuja el papel, y un REPRODUCTOR no puede leer un controlador. El correo de
 * la cotizacion se puede reintentar (F3-78), y para reintentarlo hay que
 * poder VOLVER A COMPONER el correo: el reproductor no lleva el modelo en su
 * carga util, lo compone, con la MISMA pieza que compone el papel. Un correo
 * rehecho con otro modelo es un correo que no es el papel.
 *
 * Y EL MODELO NO SE CALCULA AQUI: los totales y el desglose del impuesto los
 * da el MOTOR (`PosBudget`), y la plantilla los RECIBE. Una plantilla que
 * calculara su propio total seria una segunda verdad del precio cotizado.
 *
 * Y LA MONEDA ES LA DE SU SERIE, no la de la tienda activa: el papel de una
 * cotizacion de otra tienda sale con la moneda de ESA cotizacion.
 *
 * Y LA CADUCIDAD SE MIDE CON EL DIA DE LA TIENDA, no con el del servidor: la
 * misma regla que la del resto de las cotizaciones.
 *
 * @frases copy
 */
final readonly class QuotationDocument
{
    public function __construct(
        private Connection $connection,
        private PosBudget $budget,
        private PosCurrency $currency,
        private QuotationExpiry $expiry,
    ) {}

    /**
     * EL MODELO de una cotizacion, con el desglose del motor.
     *
     * Y DEVUELVE EL MODELO DE LA FILA: el papel, el correo y la impresora
     * toman todos el de aqui, y por eso los tres dicen lo mismo.
     *
     * @throws DomainException Cuando la cotizacion no existe.
     */
    public function model(int $quotationId): QuotationTemplate
    {
        $quotation = $this->connection->table('quotations')->where('id', $quotationId)->first();

        if ($quotation === null) {
            throw new DomainException(DomainErrorCode::QUOTATION_INEXISTENTE, ['quotation' => $quotationId]);
        }

        $storeId = (int) $quotation->store_id;
        $seriesId = (int) $quotation->series_id;

        $totales = $this->budget->quoteDetallada(
            $storeId,
            $seriesId,
            $this->instanteDeEmision($quotation),
            PosQuotationLines::deCobro($this->lineas($quotationId)),
        );

        $moneda = $this->currency->forSeries($seriesId);

        return QuotationTemplate::fromQuotation(
            $this->connection,
            $quotationId,
            $totales,
            $this->nombreDeLaTienda($storeId),
            (string) $moneda['code'],
            $this->expiry->isExpired(
                $quotation->valid_until === null ? '' : (string) $quotation->valid_until,
                $this->expiry->businessDateOf($storeId),
            ),
        );
    }

    /**
     * LAS LINEAS de la cotizacion, tal como las entiende el motor.
     *
     * Y EN EL ORDEN DE LA FILA: el desglose del motor se empareja por
     * POSICION, y las dos listas tienen que ir en el mismo orden.
     *
     * @return list<array{product_id: int, quantity: string, unit_price: string, discount: string}>
     */
    private function lineas(int $quotationId): array
    {
        $filas = $this->connection->table('quotation_items')
            ->where('quotation_id', $quotationId)
            ->orderBy('id')
            ->get(['product_id', 'quantity', 'unit_price', 'discount']);

        $lineas = [];

        foreach ($filas as $fila) {
            $lineas[] = [
                'product_id' => (int) $fila->product_id,
                'quantity' => (string) $fila->quantity,
                // El PRECIO COTIZADO: el comprometido, no el de catalogo.
                'unit_price' => (string) $fila->unit_price,
                'discount' => (string) $fila->discount,
            ];
        }

        return $lineas;
    }

    /**
     * EL INSTANTE de emision, en la ZONA de su tienda.
     *
     * Y POR QUE LA ZONA: la tasa vigente se resuelve por la FECHA, y la fecha
     * del documento es la de la TIENDA que lo emitio, no la del servidor. La
     * misma regla que el reloj de la caja.
     */
    private function instanteDeEmision(object $quotation): DateTimeImmutable
    {
        $zona = (new PosContext($this->connection))->timezoneOf((int) $quotation->store_id);

        $emitido = $quotation->issued_at;

        if ($emitido === null) {
            return new DateTimeImmutable('now', $zona);
        }

        return (new DateTimeImmutable((string) $emitido))->setTimezone($zona);
    }

    /**
     * EL NOMBRE de la tienda que emitio la cotizacion.
     */
    private function nombreDeLaTienda(int $storeId): string
    {
        $nombre = $this->connection->table('stores')->where('id', $storeId)->value('name');

        return $nombre === null ? '' : (string) $nombre;
    }
}
