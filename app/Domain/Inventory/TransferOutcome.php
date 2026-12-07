<?php

namespace App\Domain\Inventory;

/**
 * El RESULTADO de una operacion de transferencia.
 *
 * REGLA que fija esta clase: *el resultado dice lo que PASO y avisa de lo que
 * NO se pudo asentar*. El `value` es el VALOR de la mercaderia trasladada (el
 * coste de las existencias que cambian de sitio): NO es un importe que se
 * mueve, porque una transferencia no mueve dinero.
 *
 * Y EL AVISO (`accountingNotice`) es un CODIGO, no una frase: el texto lo
 * resuelve el borde, del catalogo. El dominio dice QUE pasa y el borde dice
 * COMO se lee.
 */
final readonly class TransferOutcome
{
    /**
     * @param  int  $transferId  La cabecera de la transferencia.
     * @param  string  $number  El numero del v2 (no se repite).
     * @param  string  $status  El estado en que queda la transferencia.
     * @param  string  $value  El valor de la mercaderia trasladada (texto decimal).
     * @param  string|null  $accountingNotice  El aviso de contabilidad, si lo hay.
     */
    public function __construct(
        public int $transferId,
        public string $number,
        public string $status,
        public string $value,
        public ?string $accountingNotice = null,
    ) {}
}
