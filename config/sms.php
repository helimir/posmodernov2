<?php

return [

    /*
     * EL INTERRUPTOR DEL MODULO SMS.
     *
     * Y POR QUE ESTA APAGADO: el canal del SMS (Twilio) NO esta validado todavia,
     * y un modulo se enciende cuando su canal esta validado. Lo mismo que la
     * emision fiscal (`FISCAL_EMISSION_ENABLED`, apagada hasta validar el
     * canal del pais).
     *
     * Y LO QUE APAGAR NO HACE: no renumera nada (el SMS no tiene numero), no
     * borra nada y no pierde ningun mensaje: lo que queda en el outbox se
     * sigue viendo, y el comando lo dice ("el interruptor esta apagado: no se
     * envia nada"). Apagar es quitarse el envio, no perder el trabajo.
     *
     * Y COMO SE ENCIENDE: `SMS_ENABLED=true` en el entorno. Sin desplegar.
     */
    'enabled' => env('SMS_ENABLED', false),

];
