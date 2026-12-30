<?php

namespace App\Domain\Sms;

/**
 * LO QUE VA A SALIR: el numero y el texto.
 *
 * REGLA que fija esta clase: *el texto que se manda es el texto que se
 * compuso al encolar*. Un SMS que compusiera su texto al enviarlo mandaria
 * los datos de HOY, no los del dia en que se encolo.
 *
 * Y EL NUMERO va tal cual: el transporte lo formatea (el prefijo del pais, los
 * espacios, los guiones), y un numero con espacios no es un numero
 * distinto: es el mismo numero escrito de otra manera.
 */
final readonly class SmsEnvio
{
    public function __construct(
        public string $numero,
        public string $cuerpo,
    ) {}
}
