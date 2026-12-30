<?php

namespace App\Domain\Sms;

/**
 * El CONTRATO del transporte: lo que el dominio necesita de quien manda el
 * SMS.
 *
 * REGLA que fija este interface: *el dominio NO sabe que existe Twilio*. sabe
 * que hay un transporte que coge un texto y devuelve un resultado, y nada
 * mas. Un proveedor nuevo es una clase nueva, no un `if` en el dominio.
 *
 * Y POR QUE ESTA EN EL DOMINIO y no en la infraestructura: el dominio es quien
 * la USA (el trabajo que envia), y el que la declara es quien la cumple. La
 * inversion de dependencias empieza aqui: la interfaz en el dominio y las
 * implementaciones fuera (ADR-0009).
 *
 * Y EL TRANSPORTE ES EL QUE SE RECLAMA, y no el que se busca: el trabajo
 * reclama un mensaje, y el mensaje dice que transporte es.
 */
interface SmsGateway
{
    /**
     * Manda el SMS y dice QUE PASO.
     *
     * Y NO LANZA: el transporte que falla se cuenta como un fallo, con su
     * motivo, y no como una excepcion. El motivo es lo que se escribe en la
     * fila del mensaje, y es lo que el operador ve en el informe.
     */
    public function enviar(SmsEnvio $envio): SmsRespuesta;
}
