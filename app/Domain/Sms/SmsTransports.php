<?php

namespace App\Domain\Sms;

/**
 * El CATALOGO de transportes del SMS.
 *
 * REGLA que fija esta clase: *un transporte sin implementacion NO se emula*. El
 * resolutor lo dice con un error con mensaje (`SmsProviderResolver`), y no con
 * un silencio: no hay a que actor externo quedarse, y un actor emulado
 * mandaria SMS que no salen.
 *
 * Y LA PANTALLA NO FINGE: la administracion de los transportes muestra el
 * canal de cada uno y AVISA de que ese transporte no envia todavia. Un
 * transporte declarado y no implementado es una DECLARACION PENDIENTE, no un
 * fallo silencioso.
 *
 * Y LA LISTA CON IMPLEMENTACION esta aqui, y no en el resolutor, porque el
 * resolutor la tiene en un `match` PRIVADO: la administracion necesita
 * PREGUNTAR y el resolutor no expone la pregunta. Si el transporte de Twilio
 * llega, esta lista y el `match` del resolutor cambian juntos.
 */
final class SmsTransports
{
    /**
     * Los transportes que TIENEN implementacion en esta version.
     *
     * Y LA LISTA ES POSITIVA, y no la de los que no la tienen: el codigo del
     * transporte es DATO (una fila del catalogo), no un conjunto cerrado, y un
     * dato nuevo no puede deducirse de una lista de ausencias. Un transporte
     * que no esta aqui no envia, y se dice.
     *
     * Y LA LISTA CON IMPLEMENTACION esta aqui, y no en el resolutor, porque el
     * resolutor la tiene en un `match` PRIVADO: la administracion necesita
     * PREGUNTAR y el dominio no expone la pregunta. Si el siguiente
     * transporte llega, esta lista y el `match` del resolutor cambian juntos.
     *
     * @return list<string>
     */
    public static function conImplementacion(): array
    {
        return [
            'local',
            'twilio',
        ];
    }

    /**
     * El transporte TIENE implementacion, o no la tiene.
     *
     * REGLA que fija este metodo: *preguntar por el transporte NO es enviar por
     * el transporte*. Un transporte sin implementacion se puede preguntar sin
     * que la pregunta sea un fallo, y la pantalla lo necesita para avisar.
     */
    public static function tieneImplementacion(string $codigo): bool
    {
        return in_array($codigo, self::conImplementacion(), true);
    }

    /**
     * El AVISO de un transporte que no puede enviar, o `null` si puede.
     *
     * Es un texto de PANTALLA, y por eso esta en ingles.
     */
    public static function aviso(string $codigo): ?string
    {
        if (self::tieneImplementacion($codigo)) {
            return null;
        }

        return "The transport '{$codigo}' has no implementation in this version: it cannot send. "
            .'The transport is declared, but no message can go through it until it is implemented.';
    }
}
