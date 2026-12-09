<?php

namespace App\Domain\GiftCard;

/**
 * EL PAPEL de la tarjeta de regalo: lo que dice el documento que el cliente
 * se lleva.
 *
 * REGLA que fija esta clase: *el papel es una FOTOGRAFIA del saldo*. Su
 * verdad es el LIBRO de la tarjeta (la suma de sus movimientos), el papel NO
 * mueve el saldo (solo lo mueve el codigo de la tarjeta) y dice la FECHA del
 * dia de la TIENDA a la que esa fotografia esta hecha.
 *
 * Y POR QUE UNA CLASE Y NO UN ARRAY: el papel lo dibuja una vista (la del
 * mostrador, de 80 mm) y lo que el papel dice tiene que ser SIEMPRE lo
 * mismo: un array se puede cambiar en cualquier sitio y el papel dejaria de
 * decir lo que dice hoy. Una foto es una foto.
 *
 * Y LO QUE NO LLEVA: ni serie, ni numero fiscal, ni QR fiscal. La venta de
 * una tarjeta NO emite comprobante fiscal (es una decision del mantenedor),
 * y un papel que parece un comprobante fiscal es un problema.
 */
final readonly class GiftCardStatement
{
    /**
     * @param  string  $balance  El saldo: la SUMA de los movimientos del libro.
     * @param  string  $granted  Lo concedido: la suma de los movimientos que
     *                           conceden valor.
     * @param  string  $paid  Lo pagado: la suma de lo pagado por la tarjeta.
     * @param  string  $promotion  La promocion: la suma de las promociones.
     * @param  string|null  $expiresAt  La caducidad, si la tiene.
     * @param  bool  $expired  ¿Ha caducado? (una fecha, no un estado).
     * @param  string  $businessDate  El dia de la TIENDA al que esta hecha la
     *                                fotografia.
     * @param  string|null  $customerName  De quien es la tarjeta, si es de
     *                                     alguien: una tarjeta ANONIMA no nombra
     *                                     a nadie.
     * @param  list<array{type: string, date: string, amount: string, balance_after: string, paid_amount: string, promotion_amount: string}>  $movements
     *                                                                                                                                                    El libro, con sus fechas.
     */
    public function __construct(
        public string $cardNo,
        public string $balance,
        public string $granted,
        public string $paid,
        public string $promotion,
        public ?string $expiresAt,
        public bool $expired,
        public string $status,
        public string $businessDate,
        public string $storeName,
        public ?string $customerName,
        public array $movements,
    ) {}
}
