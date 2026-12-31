<?php

namespace App\Domain\Sms;

use Psr\Log\LoggerInterface;

/**
 * EL TRANSPORTE LOCAL: el que NO sale a la red.
 *
 * REGLA que fija esta clase: *el transporte local escribe el envio en el
 * registro y lo dice*. No hay ni una credencial, ni un destino, ni un tercero
 * al que llamar: es el unico transporte que se puede sembrar sin afirmar una
 * conexion que no existe.
 *
 * Y POR QUE EXISTE: una instalacion recien hecha tiene el modulo **VIVO**, y
 * lo que no tiene son credenciales. Un modulo muerto (un "no hay ningun
 * transporte") es un modulo que nadie puede ni probar ni enseñar. Y el
 * transporte local es el mismo truco que el canal fiscal local (`printer`).
 *
 * Y LO QUE ESCRIBE ES EL MENSAJE ENTERO (el numero y el texto): es un
 * transporte de DESARROLLO y de ENSAYO, y su registro es la prueba de que el
 * modulo funciona de punta a punta.
 *
 * Y NO MIENTE CON SU ESTADO: lo que dice es que lo ACEPTO (lo escribio), y no
 * que llego a ningun telefono. El estado `sent` del v2 significa "el
 * transporte lo acepto" y no hay ningun estado que afirme una entrega que
 * nadie ha confirmado.
 */
final readonly class LocalSmsGateway implements SmsGateway
{
    public function __construct(private LoggerInterface $registro) {}

    /**
     * El transporte local NO NECESITA CREDENCIALES: no hay a quien
     * autenticarse.
     *
     * @return array<string, bool>
     */
    public function credenciales(): array
    {
        return [];
    }

    /**
     * Escribe el envio en el registro y lo acepta.
     */
    public function enviar(SmsEnvio $envio): SmsRespuesta
    {
        $this->registro->info('SMS local (este transporte no sale a la red)', [
            'numero' => $envio->numero,
            'cuerpo' => $envio->cuerpo,
        ]);

        return SmsRespuesta::aceptada('escrito en el registro local: este transporte no sale a la red');
    }
}
