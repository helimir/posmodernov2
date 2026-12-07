<?php

namespace App\Domain\GiftCard;

use App\Domain\Exceptions\DomainErrorCode;
use App\Domain\Exceptions\DomainException;
use Illuminate\Database\Connection;

/**
 * El NUMERO de la tarjeta de regalo: su CREDENCIAL.
 *
 * REGLA que fija esta clase: *el numero de la tarjeta es ALEATORIO y no se
 * adivina*. Quien lo tiene, lo gasta: un numero consecutivo es un numero que
 * se puede adivinar, y adivinar el numero de otra tarjeta es robarle el
 * saldo a alguien.
 *
 * Y EL FORMATO es el de la F3-34 (el `GC-` y la parte aleatoria del alfabeto
 * que no confunde letras con numeros: la `O` con el cero, la `I` con el uno,
 * y sin vocaleas). Y EL NUMERO SE NORMALIZA en mayusculas: se teclea, y el
 * cajero lo teclea en mayusculas aunque el papel lo traiga en minusculas (un
 * teclado sin shift, un movil que lo pone solo). El numero es la credencial
 * de la tarjeta, y una credencial que hay que teclear bien no es una
 * credencial.
 *
 * Y LA CLASE ES UNA, porque el formato es UNO: la tarjeta que emite una
 * campana y la que se vende en el mostrador llevan el MISMO numero, y dos
 * formatos serian dos credenciales.
 *
 * Y SU FRASE ES COPY: la ve la persona en la pantalla (no se encontro un
 * numero libre).
 *
 * @frases copy
 */
final class GiftCardNumber
{
    /**
     * El PREFIJO del numero de la tarjeta.
     */
    public const PREFIJO = 'GC-';

    /**
     * El ALFABETO del numero de tarjeta: sin las letras que se confunden con
     * numeros (la `O` con el cero, la `I` con el uno) y sin vocaleas.
     */
    private const ALFABETO = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    /**
     * Los DIGITOS del numero de tarjeta, despues del prefijo.
     */
    private const DIGITOS_DEL_NUMERO = 10;

    /**
     * Los INTENTOS de generar un numero libre antes de rendirse.
     */
    private const INTENTOS_DEL_NUMERO = 10;

    public function __construct(private readonly Connection $connection) {}

    /**
     * Un NUMERO LIBRE: uno que no existe todavia.
     *
     * @throws DomainException Cuando no se encuentra un numero libre.
     */
    public function generate(): string
    {
        for ($intento = 0; $intento < self::INTENTOS_DEL_NUMERO; $intento++) {
            $numero = self::PREFIJO;

            for ($digito = 0; $digito < self::DIGITOS_DEL_NUMERO; $digito++) {
                $numero .= self::ALFABETO[random_int(0, strlen(self::ALFABETO) - 1)];
            }

            $existe = $this->connection->table('gift_cards')
                ->where('card_no', $numero)
                ->exists();

            if (! $existe) {
                return $numero;
            }
        }

        throw new DomainException(DomainErrorCode::GIFT_CARD_SIN_NUMERO, []);
    }

    /**
     * El numero NORMALIZADO: en mayusculas y sin espacios.
     */
    public static function normalize(string $cardNo): string
    {
        return mb_strtoupper(trim($cardNo));
    }
}
