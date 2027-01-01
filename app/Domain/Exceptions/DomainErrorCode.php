<?php

namespace App\Domain\Exceptions;

/**
 * La LISTA DECLARADA de los codigos que el DOMINIO puede lanzar.
 *
 * REGLA que fija esta clase: *el codigo del fallo es DATO, y esta clase es
 * su declaracion*.
 *
 * EL PROBLEMA que esta clase cierra: cuando el codigo del fallo es un literal
 * suelto en el `throw`, NADA lo ata al catalogo. Si el seeder pierde la clave,
 * la pantalla ensena `domain.cash_day.ya_abierta` en vez del texto, y la
 * suite sigue en VERDE: nadie mira la pantalla y el seeder no sabe quien lo
 * lee. Un codigo y un catalogo que no se hablan son dos verdades.
 *
 * Y POR QUE UNA LISTA Y NO UN ESCANER DE TEXTO: el codigo tiene que poder
 * LEERSE (por el que opera, por el que escribe el log) y tiene que poder
 * COMPROBARSE. Una constante con nombre se lee en el `throw` y se comprueba
 * contra el catalogo; un literal suelto solo se comprueba.
 *
 * Y LA LISTA CRECE CON EL DOMINIO: un codigo nuevo es una constante nueva
 * aqui, una fila nueva en el catalogo (en los dos idiomas) y nada mas. Y el
 * test que la vigila afirma las DOS direcciones: todo codigo declarado esta
 * sembrado, y ninguna clave del catalogo sobra.
 */
final class DomainErrorCode
{
    // -----------------------------------------------------------------------
    // `domain.pos.*`: el CONTEXTO de la tienda y el calculo del presupuesto.
    // -----------------------------------------------------------------------

    public const POS_SIN_TIENDA_ACTIVA = 'domain.pos.sin_tienda_activa';

    public const POS_SIN_SERIE_DOCUMENTO = 'domain.pos.sin_serie_documento';

    public const POS_SIN_MONEDA = 'domain.pos.sin_moneda';

    public const POS_MONEDA_INEXISTENTE = 'domain.pos.moneda_inexistente';

    public const POS_PERFIL_SIN_MONEDA = 'domain.pos.perfil_sin_moneda';

    public const POS_CATEGORIA_SIN_TASA = 'domain.pos.categoria_sin_tasa';

    public const POS_SERIE_INEXISTENTE = 'domain.pos.serie_inexistente';

    public const POS_PERFIL_DE_SERIE_INEXISTENTE = 'domain.pos.perfil_de_serie_inexistente';

    public const POS_PRODUCTO_SIN_CATEGORIA = 'domain.pos.producto_sin_categoria';

    // -----------------------------------------------------------------------
    // `domain.pos.holding.*`: el PEDIDO EN ESPERA de la caja.
    // -----------------------------------------------------------------------

    /**
     * El pedido en espera NO EXISTE (o es de otra tienda).
     *
     * Y LAS DOS COSAS SON EL MISMO FALLO: un pedido en espera es de una
     * tienda, y el cajero de otra no lo ve. Decirle "no existe" a quien
     * existe pero no puede verlo es la verdad: para el que pregunta, no hay
     * ningun pedido en su mostrador.
     */
    public const POS_HOLDING_INEXISTENTE = 'domain.pos.holding.inexistente';

    /** El pedido en espera CADUCO: un pedido apartado hace dias es basura. */
    public const POS_HOLDING_CADUCADO = 'domain.pos.holding.caducado';

    /** El pedido en espera ya se COBRO: no se puede volver a cobrar. */
    public const POS_HOLDING_YA_COBRADO = 'domain.pos.holding.ya_cobrado';

    /** El pedido en espera ya se DESCARTA: el cliente se lo llevo. */
    public const POS_HOLDING_YA_DESCARTADO = 'domain.pos.holding.ya_descartado';

    /** Un pedido en espera SIN LINEAS no es un pedido: no se guarda. */
    public const POS_HOLDING_SIN_LINEAS = 'domain.pos.holding.sin_lineas';

    /** El PRODUCTO no existe, o no se vende en esta tienda. */
    public const POS_HOLDING_PRODUCTO_INEXISTENTE = 'domain.pos.holding.producto_inexistente';

    /** El CLIENTE del pedido en espera no existe. */
    public const POS_HOLDING_CLIENTE_INEXISTENTE = 'domain.pos.holding.cliente_inexistente';

    // -----------------------------------------------------------------------
    // `domain.quotation.*`: la COTIZACION de la caja.
    //
    // Y LA REGLA DE ESTE BLOQUE: la cotizacion es un documento COMERCIAL. No
    // toca la venta, ni el stock, ni la caja, ni el asiento, y su numero sale
    // de SU serie, no de la fiscal.
    // -----------------------------------------------------------------------

    /** La cotizacion NO EXISTE (o es de otra tienda). */
    public const QUOTATION_INEXISTENTE = 'domain.quotation.inexistente';

    /** Una cotizacion SIN LINEAS no es una cotizacion: no se emite. */
    public const QUOTATION_SIN_LINEAS = 'domain.quotation.sin_lineas';

    /** La cotizacion NO TIENE CLIENTE: un documento sin destinatario no es un documento. */
    public const QUOTATION_SIN_CLIENTE = 'domain.quotation.sin_cliente';

    /** El CLIENTE de la cotizacion no existe, o no es de esta tienda. */
    public const QUOTATION_CLIENTE_INEXISTENTE = 'domain.quotation.cliente_inexistente';

    /** El PRODUCTO de la linea no existe, o no se vende en esta tienda. */
    public const QUOTATION_PRODUCTO_INEXISTENTE = 'domain.quotation.producto_inexistente';

    /** La TIENDA no tiene serie de cotizaciones: sin serie no hay numero. */
    public const QUOTATION_SIN_SERIE = 'domain.quotation.sin_serie';

    /** La FECHA DE VALIDEZ de la cotizacion no es una fecha, o ya paso. */
    public const QUOTATION_VALIDEZ_INVALIDA = 'domain.quotation.validez_invalida';

    /** La cotizacion ya se ACEPTO: no se puede volver a convertir. */
    public const QUOTATION_YA_ACEPTADA = 'domain.quotation.ya_aceptada';

    /** La cotizacion esta CANCELADA: una oferta cerrada no se cobra. */
    public const QUOTATION_CANCELADA = 'domain.quotation.cancelada';

    /** La CANCELACION no tiene MOTIVO: nadie sabria por que se cerro la oferta. */
    public const QUOTATION_CANCELACION_SIN_MOTIVO = 'domain.quotation.cancelacion_sin_motivo';

    /** La cotizacion NO SE PUEDE CANCELAR: ya es una venta, o ya esta cancelada. */
    public const QUOTATION_NO_CANCELABLE = 'domain.quotation.no_cancelable';

    // -----------------------------------------------------------------------
    // `domain.order.*`: el PEDIDO (F3-67).
    //
    // Y LA REGLA DE ESTE BLOQUE: el pedido es un COMPROMISO comercial con su
    // PROPIA maquina de estados (ADR-0007). No es una cotizacion con una
    // bandera, y no es el carrito apartado del mostrador.
    // -----------------------------------------------------------------------

    /** El pedido NO EXISTE (o es de otra tienda). */
    public const ORDER_INEXISTENTE = 'domain.order.inexistente';

    /** Un pedido SIN LINEAS no es un pedido: no se registra. */
    public const ORDER_SIN_LINEAS = 'domain.order.sin_lineas';

    /** El pedido NO TIENE CLIENTE: un compromiso sin destinatario no es un compromiso. */
    public const ORDER_SIN_CLIENTE = 'domain.order.sin_cliente';

    /** El CLIENTE del pedido no existe, o no es de esta tienda. */
    public const ORDER_CLIENTE_INEXISTENTE = 'domain.order.cliente_inexistente';

    /** El PRODUCTO de la linea no existe, o no se vende en esta tienda. */
    public const ORDER_PRODUCTO_INEXISTENTE = 'domain.order.producto_inexistente';

    /** La TIENDA no tiene serie de pedidos: sin serie no hay numero. */
    public const ORDER_SIN_SERIE = 'domain.order.sin_serie';

    /** El pedido YA ESTA CONFIRMADO: no se confirma dos veces. */
    public const ORDER_YA_CONFIRMADO = 'domain.order.ya_confirmado';

    /** El pedido NO SE PUEDE CONFIRMAR: ya esta cerrado o ya es una venta. */
    public const ORDER_NO_CONFIRMABLE = 'domain.order.no_confirmable';

    /** El pedido esta CANCELADO: un compromiso cerrado no se cobra. */
    public const ORDER_CANCELADA = 'domain.order.cancelada';

    /** La CANCELACION no tiene MOTIVO: nadie sabria por que se cerro el compromiso. */
    public const ORDER_CANCELACION_SIN_MOTIVO = 'domain.order.cancelacion_sin_motivo';

    /** El pedido NO SE PUEDE CANCELAR: ya es una venta, o ya esta cancelado. */
    public const ORDER_NO_CANCELABLE = 'domain.order.no_cancelable';

    /** El pedido YA SE FACTURO: una venta no se factura dos veces. */
    public const ORDER_YA_CONVERTIDO = 'domain.order.ya_convertido';

    /** El pedido NO SE PUEDE FACTURAR: sin confirmar es una intencion, no una venta. */
    public const ORDER_NO_CONVERTIBLE = 'domain.order.no_convertible';

    // -----------------------------------------------------------------------
    // `domain.loan.*`: el PRESTAMO (F3-68).
    //
    // Y LA REGLA DE ESTE BLOQUE: el prestamo es un CREDITO que la tienda
    // concede a un cliente. El dinero SALE de la caja al activarlo y ENTRA al
    // cobrarlo, y sus fallos los ve alguien en la pantalla del prestamo: son
    // COPY (la unica excepcion es el diagnostico del final, que es un
    // invariante del codigo).
    // -----------------------------------------------------------------------

    /** El prestamo NO EXISTE (o es de otra tienda). */
    public const LOAN_INEXISTENTE = 'domain.loan.inexistente';

    /** El prestamo NO TIENE CLIENTE: un credito sin destinatario no es un credito. */
    public const LOAN_SIN_CLIENTE = 'domain.loan.sin_cliente';

    /** El CLIENTE del prestamo no existe, o no es de esta tienda. */
    public const LOAN_CLIENTE_INEXISTENTE = 'domain.loan.cliente_inexistente';

    /** El PRINCIPAL del prestamo no es POSITIVO: un prestamo de cero no es un prestamo. */
    public const LOAN_PRINCIPAL_NO_POSITIVO = 'domain.loan.principal_no_positivo';

    /** El INTERES del prestamo no es un numero decimal. */
    public const LOAN_INTERES_NO_NUMERO = 'domain.loan.interes_no_numero';

    /** El INTERES del prestamo es NEGATIVO: un recargo negativo es un descuento, y eso es otra cosa. */
    public const LOAN_INTERES_NEGATIVO = 'domain.loan.interes_negativo';

    /** El IMPORTE del prestamo no es un numero decimal. */
    public const LOAN_IMPORTE_NO_NUMERO = 'domain.loan.importe_no_numero';

    /** El prestamo NO TIENE CUOTAS: un numero de cuotas que no vale no es un plan de cobro. */
    public const LOAN_SIN_CUOTAS = 'domain.loan.sin_cuotas';

    /** El prestamo YA ESTA ACTIVO: el dinero ya salio de la caja. */
    public const LOAN_YA_ACTIVO = 'domain.loan.ya_activo';

    /** El prestamo NO SE PUEDE ACTIVAR: ya esta saldado o ya esta cerrado. */
    public const LOAN_NO_ACTIVABLE = 'domain.loan.no_activable';

    /** El PLAN DE CUENTAS de la tienda no declara la cuenta que el prestamo necesita. */
    public const LOAN_SIN_CUENTA_ROL = 'domain.loan.sin_cuenta_rol';

    /** El prestamo YA ESTA PAGADO: no se cobra dos veces. */
    public const LOAN_YA_PAGADO = 'domain.loan.ya_pagado';

    /** El prestamo esta CANCELADO: se cerro antes de que el dinero saliera. */
    public const LOAN_CANCELADO = 'domain.loan.cancelado';

    /** El prestamo NO SE PUEDE COBRAR: esta en borrador, o ya no debe nada. */
    public const LOAN_NO_COBRABLE = 'domain.loan.no_cobrable';

    /** El PAGO del prestamo no es POSITIVO: un cobro de cero no es un cobro. */
    public const LOAN_PAGO_NO_POSITIVO = 'domain.loan.pago_no_positivo';

    /** El PAGO EXCEDE lo que el prestamo debe: el legacy lo cobraba de mas (P0 #19). */
    public const LOAN_PAGO_EXCEDE_EL_SALDO = 'domain.loan.pago_excede_el_saldo';

    /** El prestamo NO SE PUEDE CANCELAR: el dinero ya salio de la caja. */
    public const LOAN_NO_CANCELABLE = 'domain.loan.no_cancelable';

    /** La CANCELACION no tiene MOTIVO: nadie sabria por que se cerro el prestamo. */
    public const LOAN_CANCELACION_SIN_MOTIVO = 'domain.loan.cancelacion_sin_motivo';

    /**
     * El DIAGNOSTICO del prestamo: el importe que llega como `float` (un
     * float es un numero con perdida: el dinero no admite perdidas).
     */
    public const LOAN_DIAGNOSTICO_IMPORTE_NO_TEXTO = 'domain.loan.diagnostico.importe_no_texto';

    // -----------------------------------------------------------------------
    // `domain.sms.*`: el SMS.
    //
    // Y LA REGLA DE ESTE BLOQUE: el SMS se ESCRIBE primero y se ENVIA despues
    // (ADR-0009), y sus fallos son de la PERSONA que lo manda: un mensaje sin
    // numero, un transporte que no existe o que esta apagado. El unico
    // DIAGNOSTICO es el de un mensaje que no existe, que solo ve el operador en
    // la consola o en el log.
    // -----------------------------------------------------------------------

    /** El TEXTO del SMS no tiene NUMERO: sin destino no hay mensaje. */
    public const SMS_SIN_NUMERO = 'domain.sms.sin_numero';

    /** El CLIENTE al que se manda el SMS no existe, o no es de esta tienda. */
    public const SMS_CLIENTE_INEXISTENTE = 'domain.sms.cliente_inexistente';

    /** El NUMERO del SMS no es un numero de telefono. */
    public const SMS_NUMERO_INVALIDO = 'domain.sms.numero_invalido';

    /** El TEXTO del SMS esta VACIO: un mensaje sin texto no es un mensaje. */
    public const SMS_TEXTO_VACIO = 'domain.sms.texto_vacio';

    /** El TRANSPORTE del SMS no existe. */
    public const SMS_PROVEEDOR_INEXISTENTE = 'domain.sms.proveedor_inexistente';

    /** El TRANSPORTE del SMS esta APAGADO. */
    public const SMS_PROVEEDOR_INACTIVO = 'domain.sms.proveedor_inactivo';

    /** NO HAY NINGUN TRANSPORTE de SMS encendido: no se puede encolar nada. */
    public const SMS_SIN_TRANSPORTE = 'domain.sms.sin_transporte';

    /** La PLANTILLA del SMS no existe. */
    public const SMS_SIN_PLANTILLA = 'domain.sms.sin_plantilla';

    /**
     * El mensaje del SMS NO SE PUEDE REENVIAR: ya se envio (es un hecho) o
     * todavia no ha salido (nadie tiene que mandarlo otra vez).
     */
    public const SMS_MENSAJE_NO_REENVIABLE = 'domain.sms.mensaje_no_reenviable';

    /**
     * La PLANTILLA del SMS tiene un marcador SIN DATO: el mensaje saldría
     * entero o no sale, y un texto a medias dice una cosa que no quiere decir.
     */
    public const SMS_PLANTILLA_SIN_DATO = 'domain.sms.plantilla_sin_dato';

    /**
     * El DIAGNOSTICO del SMS: el mensaje que no existe (solo lo ve el operador
     * en la consola o en el log).
     */
    public const SMS_DIAGNOSTICO_MENSAJE_INEXISTENTE = 'domain.sms.diagnostico.mensaje_inexistente';

    /**
     * El DIAGNOSTICO del TRANSPORTE que no existe: el mensaje apunta a un
     * proveedor que no esta en el catalogo.
     */
    public const SMS_DIAGNOSTICO_TRANSPORTE_INEXISTENTE = 'domain.sms.diagnostico.transporte_inexistente';

    /**
     * El DIAGNOSTICO del TRANSPORTE apagado.
     */
    public const SMS_DIAGNOSTICO_TRANSPORTE_INACTIVO = 'domain.sms.diagnostico.transporte_inactivo';

    /**
     * El DIAGNOSTICO del TRANSPORTE SIN IMPLEMENTACION: esta declarado, pero
     * en esta version no puede enviar.
     */
    public const SMS_DIAGNOSTICO_TRANSPORTE_SIN_IMPLEMENTACION = 'domain.sms.diagnostico.transporte_sin_implementacion';

    // -----------------------------------------------------------------------
    // `domain.gift_card.*`: las TARJETAS DE REGALO.
    //
    // Y LA REGLA DE ESTE BLOQUE: el saldo de una tarjeta es un PASIVO, no
    // efectivo. Los fallos se distinguen porque el que cobra tiene que saber
    // el MOTIVO: una tarjeta que no existe, una cancelada, una caducada y
    // una sin saldo son cuatro hechos distintos.
    // -----------------------------------------------------------------------

    /** La tarjeta NO EXISTE (o es de otra tienda). */
    public const GIFT_CARD_INEXISTENTE = 'domain.gift_card.inexistente';

    /** La tarjeta esta CANCELADA: la tienda ya la dio por terminada. */
    public const GIFT_CARD_CANCELADA = 'domain.gift_card.cancelada';

    /** La tarjeta YA ESTA CANCELADA: no se cancela dos veces. */
    public const GIFT_CARD_YA_CANCELADA = 'domain.gift_card.ya_cancelada';

    /** La tarjeta HA CADUCADO: su fecha de validez ya paso. */
    public const GIFT_CARD_CADUCADA = 'domain.gift_card.caducada';

    /** El SALDO de la tarjeta NO CUBRE lo que se quiere pagar con ella. */
    public const GIFT_CARD_SIN_SALDO = 'domain.gift_card.sin_saldo';

    /** El importe de la tarjeta no es POSITIVO: una tarjeta no vale cero. */
    public const GIFT_CARD_IMPORTE_NO_POSITIVO = 'domain.gift_card.importe_no_positivo';

    /** Lo CONCEDIDO es menor que lo PAGADO: conceder menos no es una promocion. */
    public const GIFT_CARD_PROMOCION_NEGATIVA = 'domain.gift_card.promocion_negativa';

    /** La CADUCIDAD no es una fecha, o ya paso. */
    public const GIFT_CARD_CADUCIDAD_INVALIDA = 'domain.gift_card.caducidad_invalida';

    /** La CANCELACION no tiene MOTIVO: nadie sabria por que se cancelo. */
    public const GIFT_CARD_CANCELACION_SIN_MOTIVO = 'domain.gift_card.cancelacion_sin_motivo';

    /** El PLAN de la tienda no tiene la cuenta del pasivo de las tarjetas. */
    public const GIFT_CARD_SIN_CUENTA_ROL = 'domain.gift_card.sin_cuenta_rol';

    /** La CATEGORIA de promocion no existe o no dice donde se carga. */
    public const GIFT_CARD_SIN_CUENTA_PROMOCION = 'domain.gift_card.sin_cuenta_promocion';

    /** No se encontro un NUMERO de tarjeta libre. */
    public const GIFT_CARD_SIN_NUMERO = 'domain.gift_card.sin_numero';

    /**
     * La CAMPANA no tiene NOMBRE: un lote sin nombre no se puede seguir.
     */
    public const GIFT_CARD_CAMPANA_SIN_NOMBRE = 'domain.gift_card.campana_sin_nombre';

    /**
     * La CAMPANA no tiene TARJETAS: un lote sin tarjetas no es un lote.
     */
    public const GIFT_CARD_CAMPANA_SIN_TARJETAS = 'domain.gift_card.campana_sin_tarjetas';

    /**
     * El SALDO que concede la campana no es POSITIVO: una tarjeta no vale cero.
     */
    public const GIFT_CARD_CAMPANA_SALDO_NO_POSITIVO = 'domain.gift_card.campana_saldo_no_positivo';

    /**
     * La CADUCIDAD de la campana no es una fecha, o ya paso.
     */
    public const GIFT_CARD_CAMPANA_CADUCIDAD_INVALIDA = 'domain.gift_card.campana_caducidad_invalida';

    /**
     * La CATEGORIA de la promocion de la campana no existe, o no dice donde se
     * carga.
     */
    public const GIFT_CARD_CAMPANA_CATEGORIA_INVALIDA = 'domain.gift_card.campana_categoria_invalida';

    /** La CAMPANA no existe (o es de otra tienda). */
    public const GIFT_CARD_CAMPANA_INEXISTENTE = 'domain.gift_card.campana_inexistente';

    /** La TARJETA no pertenece a ninguna campana. */
    public const GIFT_CARD_SIN_CAMPANA = 'domain.gift_card.sin_campana';

    /** La TARJETA YA SE VENDIO: no se vende dos veces. */
    public const GIFT_CARD_YA_VENDIDA = 'domain.gift_card.ya_vendida';

    /** La TARJETA todavia NO se vendio: no se puede usar como forma de pago. */
    public const GIFT_CARD_NO_VENDIDA = 'domain.gift_card.no_vendida';

    // -----------------------------------------------------------------------
    // `domain.cash_day.*`: la caja del dia.
    // -----------------------------------------------------------------------

    public const CASH_DAY_YA_ABIERTA = 'domain.cash_day.ya_abierta';

    public const CASH_DAY_SIN_CUENTA_CAPITAL = 'domain.cash_day.sin_cuenta_capital';

    public const CASH_DAY_INEXISTENTE = 'domain.cash_day.inexistente';

    public const CASH_DAY_YA_CERRADA = 'domain.cash_day.ya_cerrada';

    public const CASH_DAY_CIERRE_SIN_SALDO = 'domain.cash_day.cierre_sin_saldo';

    public const CASH_DAY_DESCUADRE_UMBRAL = 'domain.cash_day.descuadre_umbral';

    public const CASH_DAY_REAPERTURA_SIN_MOTIVO = 'domain.cash_day.reapertura_sin_motivo';

    public const CASH_DAY_NO_ESTA_CERRADA = 'domain.cash_day.no_esta_cerrada';

    public const CASH_DAY_SIN_Z_SELLADO = 'domain.cash_day.sin_z_sellado';

    public const CASH_DAY_SIN_CAJA_PARA_FECHA = 'domain.cash_day.sin_caja_para_fecha';

    public const CASH_DAY_CAJA_CERRADA_EN_FECHA = 'domain.cash_day.caja_cerrada_en_fecha';

    public const CASH_DAY_SIN_CUENTA_EFECTIVO = 'domain.cash_day.sin_cuenta_efectivo';

    // -----------------------------------------------------------------------
    // `domain.chart.*`: el plan de cuentas.
    // -----------------------------------------------------------------------

    public const CHART_PLAN_INCOMPLETO = 'domain.chart.plan_incompleto';

    public const CHART_CUENTA_INEXISTENTE = 'domain.chart.cuenta_inexistente';

    public const CHART_CUENTA_APAGADA = 'domain.chart.cuenta_apagada';

    public const CHART_TIPO_INCORRECTO = 'domain.chart.tipo_incorrecto';

    public const CHART_ROL_YA_CUBIERTO = 'domain.chart.rol_ya_cubierto';

    public const CHART_CODIGO_DUPLICADO = 'domain.chart.codigo_duplicado';

    public const CHART_CON_MOVIMIENTOS = 'domain.chart.con_movimientos';

    public const CHART_CUMPLE_ROL = 'domain.chart.cumple_rol';

    public const CHART_CON_PLAN = 'domain.chart.con_plan';

    // -----------------------------------------------------------------------
    // `domain.catalog.*`: el CATALOGO MAESTRO (F3-65).
    //
    // Y SON COPY, NO DIAGNOSTICOS: los ve quien administra el catalogo, en la
    // pantalla del catalogo, y le dicen que hacer.
    // -----------------------------------------------------------------------

    /** La TAXONOMIA no existe: los maestros son categorias, marcas, unidades y cajas. */
    public const CATALOG_TAXONOMY_UNKNOWN = 'domain.catalog.taxonomia_desconocida';

    /** El CODIGO del maestro esta vacio: el codigo es su clave natural. */
    public const CATALOG_CODE_EMPTY = 'domain.catalog.codigo_vacio';

    /** El CODIGO del maestro no cabe en su columna. */
    public const CATALOG_CODE_TOO_LONG = 'domain.catalog.codigo_largo';

    /** El CODIGO del maestro ya esta en uso: el codigo es su clave natural. */
    public const CATALOG_CODE_DUPLICATED = 'domain.catalog.codigo_duplicado';

    /** El NOMBRE del maestro esta vacio: dos maestros sin nombre no se distinguen. */
    public const CATALOG_NAME_EMPTY = 'domain.catalog.nombre_vacio';

    /** El NOMBRE del maestro no cabe en su columna. */
    public const CATALOG_NAME_TOO_LONG = 'domain.catalog.nombre_largo';

    /** El MAESTRO no existe (o ya no esta). */
    public const CATALOG_MASTER_NOT_FOUND = 'domain.catalog.maestro_inexistente';

    /** El PADRE de la categoria no existe. */
    public const CATALOG_PARENT_NOT_FOUND = 'domain.catalog.padre_inexistente';

    /** El PADRE de la categoria es un descendiente de la propia: el arbol tendria un ciclo. */
    public const CATALOG_PARENT_CYCLE = 'domain.catalog.padre_ciclo';

    // -----------------------------------------------------------------------
    // `domain.numeracion.*`: la NUMERACION (F3-65-d): las alicuotas, las
    // formas de pago y las MONEDAS. Son COPY: los ve quien administra la
    // numeracion, en la pantalla de la numeracion, y le dicen que hacer.
    // -----------------------------------------------------------------------

    /** La TASA no existe: confirmar lo que no esta no es confirmar. */
    public const NUMERACION_TASA_INEXISTENTE = 'domain.numeracion.tasa_inexistente';

    /** La CONFIRMACION no tiene FUENTE: un dato contable sin respaldo no se defiende. */
    public const NUMERACION_TASA_SIN_FUENTE = 'domain.numeracion.tasa_sin_fuente';

    /** La FUENTE no cabe en su columna: la referencia se corta, no se inventa. */
    public const NUMERACION_TASA_FUENTE_LARGA = 'domain.numeracion.tasa_fuente_larga';

    /** El MEDIO DE PAGO no existe. */
    public const NUMERACION_MEDIO_PAGO_INEXISTENTE = 'domain.numeracion.medio_pago_inexistente';

    /** El CODIGO del medio de pago esta vacio: el codigo es su clave natural. */
    public const NUMERACION_MEDIO_PAGO_CODIGO_VACIO = 'domain.numeracion.medio_pago_codigo_vacio';

    /** El CODIGO del medio de pago no cabe en su columna. */
    public const NUMERACION_MEDIO_PAGO_CODIGO_LARGO = 'domain.numeracion.medio_pago_codigo_largo';

    /** El CODIGO del medio de pago ya esta en uso: el codigo es su clave natural. */
    public const NUMERACION_MEDIO_PAGO_CODIGO_DUPLICADO = 'domain.numeracion.medio_pago_codigo_duplicado';

    /** El NOMBRE del medio de pago esta vacio. */
    public const NUMERACION_MEDIO_PAGO_NOMBRE_VACIO = 'domain.numeracion.medio_pago_nombre_vacio';

    /** El NOMBRE del medio de pago no cabe en su columna. */
    public const NUMERACION_MEDIO_PAGO_NOMBRE_LARGO = 'domain.numeracion.medio_pago_nombre_largo';

    /** El TIPO del medio de pago no es uno de los declarados. */
    public const NUMERACION_MEDIO_PAGO_TIPO_DESCONOCIDO = 'domain.numeracion.medio_pago_tipo_desconocido';

    /** La MONEDA no tiene codigo: el codigo es su clave natural. */
    public const NUMERACION_MONEDA_CODIGO_VACIO = 'domain.numeracion.moneda_codigo_vacio';

    /** El CODIGO de la moneda no son tres letras (ISO 4217). */
    public const NUMERACION_MONEDA_CODIGO_INVALIDO = 'domain.numeracion.moneda_codigo_invalido';

    /** El CODIGO de la moneda ya esta en uso: el codigo es su clave natural. */
    public const NUMERACION_MONEDA_CODIGO_DUPLICADO = 'domain.numeracion.moneda_codigo_duplicado';

    /** La MONEDA no tiene nombre. */
    public const NUMERACION_MONEDA_NOMBRE_VACIO = 'domain.numeracion.moneda_nombre_vacio';

    /** El NOMBRE de la moneda no cabe en su columna. */
    public const NUMERACION_MONEDA_NOMBRE_LARGO = 'domain.numeracion.moneda_nombre_largo';

    /** Una MONEDA tiene entre 0 y {max} decimales. */
    public const NUMERACION_MONEDA_DECIMALES_INVALIDAS = 'domain.numeracion.moneda_decimales_invalidas';

    /** El SIMBOLO de la moneda no cabe en su columna. */
    public const NUMERACION_MONEDA_SIMBOLO_LARGO = 'domain.numeracion.moneda_simbolo_largo';

    /** El CODIGO de la moneda esta vacio: el codigo es su clave natural. */

    /** El CODIGO de la moneda no es el codigo de una moneda: son tres letras. */

    /** El CODIGO de la moneda ya esta en uso: el codigo es su clave natural. */

    /** El NOMBRE de la moneda esta vacio: dos monedas sin nombre no se distinguen. */

    /** El NOMBRE de la moneda no cabe en su columna. */

    /** Los DECIMALES de la moneda no caben en la escala del dinero. */

    /** El SIMBOLO de la moneda no cabe en su columna. */
    // -----------------------------------------------------------------------
    // `domain.credito.*`: el libro del cliente.
    // -----------------------------------------------------------------------

    public const CREDITO_SIN_CUENTA = 'domain.credito.sin_cuenta';

    public const CREDITO_LIMITE_SUPERADO = 'domain.credito.limite_superado';

    public const CREDITO_SIN_FICHA = 'domain.credito.sin_ficha';

    // -----------------------------------------------------------------------
    // `domain.checkout.*`: el cobro de la venta.
    // -----------------------------------------------------------------------

    public const CHECKOUT_SERIE_INEXISTENTE = 'domain.checkout.serie_inexistente';

    public const CHECKOUT_PERFIL_SIN_MONEDA = 'domain.checkout.perfil_sin_moneda';

    public const CHECKOUT_CATEGORIA_SIN_TASA = 'domain.checkout.categoria_sin_tasa';

    public const CHECKOUT_PAGO_INSUFICIENTE = 'domain.checkout.pago_insuficiente';

    public const CHECKOUT_PERFIL_INEXISTENTE = 'domain.checkout.perfil_inexistente';

    public const CHECKOUT_PRODUCTO_SIN_CATEGORIA = 'domain.checkout.producto_sin_categoria';

    public const CHECKOUT_SIN_CUENTA_ROL = 'domain.checkout.sin_cuenta_rol';

    /** El pago con una TARJETA excede lo que queda del total: una tarjeta no da cambio. */
    public const CHECKOUT_TARJETA_EXCEDE_TOTAL = 'domain.checkout.tarjeta_excede_total';

    // -----------------------------------------------------------------------
    // `domain.sales.void.*`: la anulacion de la venta.
    // -----------------------------------------------------------------------

    public const SALES_VOID_SIN_PASIVO = 'domain.sales.void.sin_pasivo';

    // -----------------------------------------------------------------------
    // `domain.fiscal.*`: las series, los perfiles y los proveedores.
    // -----------------------------------------------------------------------

    public const FISCAL_SERIE_INEXISTENTE = 'domain.fiscal.serie_inexistente';

    public const FISCAL_SERIE_SIN_PERFIL = 'domain.fiscal.serie_sin_perfil';

    public const FISCAL_PERFIL_INEXISTENTE = 'domain.fiscal.perfil_inexistente';

    public const FISCAL_SERIE_SIN_TIENDA = 'domain.fiscal.serie_sin_tienda';

    public const FISCAL_TIENDA_INEXISTENTE = 'domain.fiscal.tienda_inexistente';

    public const FISCAL_PAPEL_DESCONOCIDO = 'domain.fiscal.papel_desconocido';

    public const FISCAL_AUTORIDAD_DESCONOCIDA = 'domain.fiscal.autoridad_desconocida';

    public const FISCAL_SERIE_DUPLICADA = 'domain.fiscal.serie_duplicada';

    public const FISCAL_PROVEEDOR_INEXISTENTE = 'domain.fiscal.proveedor_inexistente';

    public const FISCAL_PROVEEDOR_DE_OTRO_PERFIL = 'domain.fiscal.proveedor_de_otro_perfil';

    public const FISCAL_RANGO_DESDE = 'domain.fiscal.rango_desde';

    public const FISCAL_RANGO_INVERTIDO = 'domain.fiscal.rango_invertido';

    public const FISCAL_VIGENCIA_SERIE_INVERTIDA = 'domain.fiscal.vigencia_serie_invertida';

    public const FISCAL_VIGENCIA_PERFIL_INVERTIDA = 'domain.fiscal.vigencia_perfil_invertida';

    public const FISCAL_PERFIL_SIN_PAIS = 'domain.fiscal.perfil_sin_pais';

    public const FISCAL_PAIS_INEXISTENTE = 'domain.fiscal.pais_inexistente';

    public const FISCAL_PERFIL_CODIGO_DUPLICADO = 'domain.fiscal.perfil_codigo_duplicado';

    public const FISCAL_PERFIL_SIN_CODIGO = 'domain.fiscal.perfil_sin_codigo';

    public const FISCAL_PERFIL_SIN_NOMBRE = 'domain.fiscal.perfil_sin_nombre';

    public const FISCAL_PERFIL_SIN_MONEDA = 'domain.fiscal.perfil_sin_moneda';

    public const FISCAL_MONEDA_INEXISTENTE = 'domain.fiscal.moneda_inexistente';

    public const FISCAL_PROVEEDOR_SIN_PERFIL = 'domain.fiscal.proveedor_sin_perfil';

    public const FISCAL_PROVEEDOR_CODIGO_DUPLICADO = 'domain.fiscal.proveedor_codigo_duplicado';

    public const FISCAL_PROVEEDOR_SIN_CODIGO = 'domain.fiscal.proveedor_sin_codigo';

    public const FISCAL_PROVEEDOR_SIN_NOMBRE = 'domain.fiscal.proveedor_sin_nombre';

    public const FISCAL_CANAL_DESCONOCIDO = 'domain.fiscal.canal_desconocido';

    // -----------------------------------------------------------------------
    // `domain.fiscal.*`: la EMISION. El camino del corredor, del resolutor
    // del canal y del proveedor local: aqui es donde el cajero lee el motivo
    // de un comprobante que no salio.
    // -----------------------------------------------------------------------

    public const FISCAL_VENTA_INEXISTENTE = 'domain.fiscal.venta_inexistente';

    public const FISCAL_VENTA_SIN_RESERVA = 'domain.fiscal.venta_sin_reserva';

    public const FISCAL_VENTA_SIN_TOTALES = 'domain.fiscal.venta_sin_totales';

    public const FISCAL_CLIENTE_INEXISTENTE = 'domain.fiscal.cliente_inexistente';

    public const FISCAL_DOCUMENTO_INEXISTENTE = 'domain.fiscal.documento_inexistente';

    public const FISCAL_PERFIL_SIN_ENTORNO = 'domain.fiscal.perfil_sin_entorno';

    public const FISCAL_ENTORNO_DESCONOCIDO = 'domain.fiscal.entorno_desconocido';

    public const FISCAL_ENTORNO_SIN_PROVEEDOR = 'domain.fiscal.entorno_sin_proveedor';

    public const FISCAL_PROVEEDOR_INACTIVO = 'domain.fiscal.proveedor_inactivo';

    public const FISCAL_CANAL_SIN_IMPLEMENTACION = 'domain.fiscal.canal_sin_implementacion';

    public const FISCAL_ENTREGA_NO_SOPORTADA = 'domain.fiscal.entrega_no_soportada';

    public const FISCAL_ACUSE_SIN_DOCUMENTO = 'domain.fiscal.acuse_sin_documento';

    public const FISCAL_PERFIL_SIN_SERIE_CONTROL = 'domain.fiscal.perfil_sin_serie_control';

    public const FISCAL_PERFIL_SIN_VOCABULARIO = 'domain.fiscal.perfil_sin_vocabulario';

    public const FISCAL_CONTROL_AUSENTE = 'domain.fiscal.control_ausente';

    public const FISCAL_SERIE_CONTROL_INEXISTENTE = 'domain.fiscal.serie_control_inexistente';

    public const FISCAL_SECUENCIAL_EXCEDIDO = 'domain.fiscal.secuencial_excedido';

    public const FISCAL_FALLO_INESPERADO = 'domain.fiscal.fallo_inesperado';

    public const FISCAL_PERFIL_DECLARADO_INEXISTENTE = 'domain.fiscal.perfil_declarado_inexistente';

    public const FISCAL_PERFIL_DE_OTRO_PAIS = 'domain.fiscal.perfil_de_otro_pais';

    public const FISCAL_PAIS_SIN_PERFIL_VIGENTE = 'domain.fiscal.pais_sin_perfil_vigente';

    // -----------------------------------------------------------------------
    // `domain.fiscal.contingencia.*`: la CONTINGENCIA EN PAPEL. El papel se
    // usa SOLO por contingencia, ante una causa tasada, y su conciliacion es
    // al dia siguiente. Sus frases las ve el ADMINISTRADOR en la pantalla de
    // la contingencia: son COPY.
    // -----------------------------------------------------------------------

    public const FISCAL_CONTINGENCIA_YA_REGISTRADO = 'domain.fiscal.contingencia.ya_registrado';

    public const FISCAL_CONTINGENCIA_SIN_REGISTRAR = 'domain.fiscal.contingencia.sin_registrar';

    public const FISCAL_CONTINGENCIA_YA_REMITIDO = 'domain.fiscal.contingencia.ya_remitido';

    public const FISCAL_CONTINGENCIA_REMISION_MISMO_DIA = 'domain.fiscal.contingencia.remision_mismo_dia';

    public const FISCAL_CONTINGENCIA_NO_EXISTE = 'domain.fiscal.contingencia.no_existe';

    public const FISCAL_CONTINGENCIA_RANGO_CONTROL_INVERTIDO = 'domain.fiscal.contingencia.rango_control_invertido';

    public const FISCAL_CONTINGENCIA_RANGO_DOCUMENTO_INVERTIDO = 'domain.fiscal.contingencia.rango_documento_invertido';

    public const FISCAL_CONTINGENCIA_RANGO_SOLAPADO = 'domain.fiscal.contingencia.rango_solapado';

    public const FISCAL_CONTINGENCIA_DOCUMENTOS_FUERA = 'domain.fiscal.contingencia.documentos_fuera';

    public const FISCAL_CONTINGENCIA_CONTROLES_FUERA = 'domain.fiscal.contingencia.controles_fuera';

    // -----------------------------------------------------------------------
    // `domain.fiscal.nota.*` y `domain.fiscal.retencion.*`: los DOCUMENTOS
    // DERIVADOS (la nota de credito o debito, y el comprobante de retencion).
    // Sus frases las ve el ADMINISTRADOR en la pantalla de la anulacion: son
    // COPY.
    // -----------------------------------------------------------------------

    public const FISCAL_NOTA_TIPO_INEXISTENTE = 'domain.fiscal.nota.tipo_inexistente';

    public const FISCAL_NOTA_DOCUMENTO_INEXISTENTE = 'domain.fiscal.nota.documento_inexistente';

    public const FISCAL_RETENCION_SERIE_INEXISTENTE = 'domain.fiscal.retencion.serie_inexistente';

    public const FISCAL_RETENCION_DOCUMENTO_INEXISTENTE = 'domain.fiscal.retencion.documento_inexistente';

    // -----------------------------------------------------------------------
    // `domain.fiscal.consumidor_final.*`: el DOCUMENTO de quien compra, sin
    // cliente. Lo ve el CAJERO en el mostrador: es COPY.
    // -----------------------------------------------------------------------

    public const FISCAL_CONSUMIDOR_FINAL_SIN_DOCUMENTO = 'domain.fiscal.consumidor_final.sin_documento';

    public const FISCAL_CONSUMIDOR_FINAL_DOCUMENTO_VACIO = 'domain.fiscal.consumidor_final.documento_vacio';

    public const FISCAL_CONSUMIDOR_FINAL_TIPO_VACIO = 'domain.fiscal.consumidor_final.tipo_vacio';

    public const FISCAL_CONSUMIDOR_FINAL_TIPO_NO_ADMITIDO = 'domain.fiscal.consumidor_final.tipo_no_admitido';

    // -----------------------------------------------------------------------
    // `domain.fiscal.borrador.*`: el OUTBOX (el borrador del comprobante).
    // Lo ve el CAJERO en el mostrador: es COPY.
    // -----------------------------------------------------------------------

    public const FISCAL_BORRADOR_VENTA_INEXISTENTE = 'domain.fiscal.borrador.venta_inexistente';

    public const FISCAL_BORRADOR_RESERVA_INEXISTENTE = 'domain.fiscal.borrador.reserva_inexistente';

    public const FISCAL_BORRADOR_SERIE_INEXISTENTE = 'domain.fiscal.borrador.serie_inexistente';

    public const FISCAL_BORRADOR_PERFIL_INEXISTENTE = 'domain.fiscal.borrador.perfil_inexistente';

    public const FISCAL_BORRADOR_VENTA_SIN_TOTALES = 'domain.fiscal.borrador.venta_sin_totales';

    // -----------------------------------------------------------------------
    // `domain.fiscal.serie.*`: la SERIE y su NUMERACION. El rango
    // autorizado se agota: lo ve el CAJERO en el mostrador: es COPY.
    // -----------------------------------------------------------------------

    public const FISCAL_SERIE_SIN_NUMEROS = 'domain.fiscal.serie.sin_numeros';

    public const FISCAL_SERIE_SIN_RESERVA = 'domain.fiscal.serie.sin_reserva';

    // -----------------------------------------------------------------------
    // `domain.fiscal.diagnostico.*`: los DIAGNOSTICOS. Su frase NO la ve
    // ninguna pantalla (la plantilla imprime el documento, la entrega ocurre
    // en segundo plano, la credencial se resuelve en la consola): viaja en el
    // `detail` del codigo, y la lee el operador en la consola o en el log.
    // -----------------------------------------------------------------------

    public const FISCAL_DIAGNOSTICO_TALONARIO_INEXISTENTE = 'domain.fiscal.diagnostico.talonario_inexistente';

    public const FISCAL_DIAGNOSTICO_PERFIL_DEL_TALONARIO_INEXISTENTE = 'domain.fiscal.diagnostico.perfil_del_talonario_inexistente';

    public const FISCAL_DIAGNOSTICO_PROVEEDOR_LOCAL = 'domain.fiscal.diagnostico.proveedor_local';

    public const FISCAL_DIAGNOSTICO_PROVEEDOR_SIN_PREFIJO = 'domain.fiscal.diagnostico.proveedor_sin_prefijo';

    public const FISCAL_DIAGNOSTICO_CREDENCIAL_AUSENTE = 'domain.fiscal.diagnostico.credencial_ausente';

    public const FISCAL_DIAGNOSTICO_DOCUMENTO_INEXISTENTE = 'domain.fiscal.diagnostico.documento_inexistente';

    public const FISCAL_DIAGNOSTICO_SIN_EMISION_EN_CURSO = 'domain.fiscal.diagnostico.sin_emision_en_curso';

    // -----------------------------------------------------------------------
    // `domain.print.*`: las impresoras, los destinos y los trabajos.
    // -----------------------------------------------------------------------

    public const PRINT_IMPRESORA_INEXISTENTE = 'domain.print.impresora_inexistente';

    public const PRINT_IMPRESORA_CODIGO_DUPLICADO = 'domain.print.impresora_codigo_duplicado';

    public const PRINT_DESTINO_INEXISTENTE = 'domain.print.destino_inexistente';

    public const PRINT_DESTINO_SIN_IMPRESORA = 'domain.print.destino_sin_impresora';

    public const PRINT_DESTINO_NOMBRE_DUPLICADO = 'domain.print.destino_nombre_duplicado';

    public const PRINT_DESTINO_SIN_PERFIL = 'domain.print.destino_sin_perfil';

    public const PRINT_DESTINO_SIN_ANCHO = 'domain.print.destino_sin_ancho';

    public const PRINT_DESTINO_DE_OTRA_TIENDA = 'domain.print.destino_de_otra_tienda';

    public const PRINT_AGENTE_INEXISTENTE = 'domain.print.agente_inexistente';

    public const PRINT_AGENTE_YA_REVOCADO = 'domain.print.agente_ya_revocado';

    public const PRINT_AGENTE_NO_REVOCADO = 'domain.print.agente_no_revocado';

    public const PRINT_TRABAJO_INEXISTENTE = 'domain.print.trabajo_inexistente';

    public const PRINT_TRABAJO_NO_REIMPRIMIBLE = 'domain.print.trabajo_no_reimprimible';

    public const PRINT_TRABAJO_ES_Z = 'domain.print.trabajo_es_z';

    public const PRINT_TRABAJO_SIN_BYTES = 'domain.print.trabajo_sin_bytes';

    public const PRINT_TRABAJO_NO_REENCOLABLE = 'domain.print.trabajo_no_reencolable';

    public const PRINT_TRANSICION_INVALIDA = 'domain.print.transicion_invalida';

    // -----------------------------------------------------------------------
    // `domain.accounting.*`: la CONTABILIDAD (F3-29). El libro de la tienda:
    // el plan de cuentas, la caja, los gastos, los ingresos, la tesoreria y
    // el ASIENTO.
    //
    // Y LA REGLA DE ESTE BLOQUE: lo que ve la persona en una pantalla es COPY
    // (sale del catalogo) y lo que solo ve el operador en la consola o en el
    // log es DIAGNOSTICO (viaja en el `detail` del codigo).
    // -----------------------------------------------------------------------

    public const ACCOUNTING_IMPORTE_MOVIMIENTO_NO_POSITIVO = 'domain.accounting.importe_movimiento_no_positivo';

    public const ACCOUNTING_MOVIMIENTO_MISMA_CUENTA = 'domain.accounting.movimiento_misma_cuenta';

    public const ACCOUNTING_DENOMINACION_FUERA_DE_CATALOGO = 'domain.accounting.denominacion_fuera_de_catalogo';

    public const ACCOUNTING_IMPORTE_CAJA_NO_NUMERO = 'domain.accounting.importe_caja_no_numero';

    public const ACCOUNTING_CODIGO_CUENTA_VACIO = 'domain.accounting.codigo_cuenta_vacio';

    public const ACCOUNTING_CODIGO_CUENTA_LARGO = 'domain.accounting.codigo_cuenta_largo';

    public const ACCOUNTING_NOMBRE_CUENTA_VACIO = 'domain.accounting.nombre_cuenta_vacio';

    public const ACCOUNTING_NOMBRE_CUENTA_LARGO = 'domain.accounting.nombre_cuenta_largo';

    public const ACCOUNTING_IMPORTE_GASTO_NO_POSITIVO = 'domain.accounting.importe_gasto_no_positivo';

    public const ACCOUNTING_ANULACION_GASTO_SIN_MOTIVO = 'domain.accounting.anulacion_gasto_sin_motivo';

    public const ACCOUNTING_GASTO_INEXISTENTE = 'domain.accounting.gasto_inexistente';

    public const ACCOUNTING_GASTO_YA_ANULADO = 'domain.accounting.gasto_ya_anulado';

    public const ACCOUNTING_GASTO_SIN_CATEGORIA = 'domain.accounting.gasto_sin_categoria';

    public const ACCOUNTING_CATEGORIA_GASTO_INEXISTENTE = 'domain.accounting.categoria_gasto_inexistente';

    public const ACCOUNTING_CATEGORIA_GASTO_SIN_CUENTA = 'domain.accounting.categoria_gasto_sin_cuenta';

    public const ACCOUNTING_GASTO_SIN_ASIENTO = 'domain.accounting.gasto_sin_asiento';

    public const ACCOUNTING_GASTO_SIN_LINEAS = 'domain.accounting.gasto_sin_lineas';

    public const ACCOUNTING_IMPORTE_INGRESO_NO_POSITIVO = 'domain.accounting.importe_ingreso_no_positivo';

    public const ACCOUNTING_ANULACION_INGRESO_SIN_MOTIVO = 'domain.accounting.anulacion_ingreso_sin_motivo';

    public const ACCOUNTING_INGRESO_INEXISTENTE = 'domain.accounting.ingreso_inexistente';

    public const ACCOUNTING_INGRESO_YA_ANULADO = 'domain.accounting.ingreso_ya_anulado';

    public const ACCOUNTING_INGRESO_SIN_ORIGEN = 'domain.accounting.ingreso_sin_origen';

    public const ACCOUNTING_ORIGEN_INGRESO_INEXISTENTE = 'domain.accounting.origen_ingreso_inexistente';

    public const ACCOUNTING_ORIGEN_INGRESO_SIN_CUENTA = 'domain.accounting.origen_ingreso_sin_cuenta';

    public const ACCOUNTING_INGRESO_SIN_ASIENTO = 'domain.accounting.ingreso_sin_asiento';

    public const ACCOUNTING_INGRESO_SIN_LINEAS = 'domain.accounting.ingreso_sin_lineas';

    public const ACCOUNTING_TIENDA_SIN_CUENTA_EFECTIVO = 'domain.accounting.tienda_sin_cuenta_efectivo';

    public const ACCOUNTING_CUENTA_BANCARIA_DE_OTRA_TIENDA = 'domain.accounting.cuenta_bancaria_de_otra_tienda';

    public const ACCOUNTING_CUENTA_BANCARIA_APAGADA = 'domain.accounting.cuenta_bancaria_apagada';

    public const ACCOUNTING_CUENTA_BANCARIA_SIN_CUENTA_CONTABLE = 'domain.accounting.cuenta_bancaria_sin_cuenta_contable';

    public const ACCOUNTING_PAGO_EFECTIVO_DESDE_BANCO = 'domain.accounting.pago_efectivo_desde_banco';

    public const ACCOUNTING_PAGO_BANCO_SIN_CUENTA = 'domain.accounting.pago_banco_sin_cuenta';

    public const ACCOUNTING_TIPO_PAGO_INEXISTENTE = 'domain.accounting.tipo_pago_inexistente';

    // -----------------------------------------------------------------------
    // `domain.accounting.diagnostico.*`: los DIAGNOSTICOS de la contabilidad.
    //
    // Su frase NO la ve ninguna pantalla: son los INVARIANTES del codigo (el
    // asiento que no cuadra, la linea sin cuenta, el importe que llega como
    // float) y los del SALDO DE APERTURA (que se aplican y se corrigen desde
    // la CONSOLA). Viajan en el `detail` del codigo, que es texto libre, y
    // la lee el operador en la consola o en el log.
    // -----------------------------------------------------------------------

    public const ACCOUNTING_DIAGNOSTICO_TIPO_ASIENTO_INACTIVO = 'domain.accounting.diagnostico.tipo_asiento_inactivo';

    public const ACCOUNTING_DIAGNOSTICO_ASIENTO_SIN_LINEAS = 'domain.accounting.diagnostico.asiento_sin_lineas';

    public const ACCOUNTING_DIAGNOSTICO_LINEA_SIN_CUENTA = 'domain.accounting.diagnostico.linea_sin_cuenta';

    public const ACCOUNTING_DIAGNOSTICO_LINEA_IMPORTE_NEGATIVO = 'domain.accounting.diagnostico.linea_importe_negativo';

    public const ACCOUNTING_DIAGNOSTICO_LINEA_DEBE_Y_HABER = 'domain.accounting.diagnostico.linea_debe_y_haber';

    public const ACCOUNTING_DIAGNOSTICO_LINEA_SIN_IMPORTE = 'domain.accounting.diagnostico.linea_sin_importe';

    public const ACCOUNTING_DIAGNOSTICO_ASIENTO_DESCUADRADO = 'domain.accounting.diagnostico.asiento_descuadrado';

    public const ACCOUNTING_DIAGNOSTICO_IMPORTE_ASIENTO_NO_TEXTO = 'domain.accounting.diagnostico.importe_asiento_no_texto';

    public const ACCOUNTING_DIAGNOSTICO_IMPORTE_ASIENTO_NO_NUMERO = 'domain.accounting.diagnostico.importe_asiento_no_numero';

    public const ACCOUNTING_DIAGNOSTICO_IMPORTE_CAJA_NO_TEXTO = 'domain.accounting.diagnostico.importe_caja_no_texto';

    public const ACCOUNTING_DIAGNOSTICO_SALDO_STOCK_CERO_CON_VALOR = 'domain.accounting.diagnostico.saldo_stock_cero_con_valor';

    public const ACCOUNTING_DIAGNOSTICO_CUENTA_EFECTIVO_SIN_VINCULO = 'domain.accounting.diagnostico.cuenta_efectivo_sin_vinculo';

    public const ACCOUNTING_DIAGNOSTICO_CORRECCION_SIN_MOTIVO = 'domain.accounting.diagnostico.correccion_sin_motivo';

    public const ACCOUNTING_DIAGNOSTICO_ASIENTO_ABIERTA_CONTRAPARTIDAS = 'domain.accounting.diagnostico.asiento_abierta_contrapartidas';

    public const ACCOUNTING_DIAGNOSTICO_ASIENTO_ABIERTA_SIN_FAMILIA = 'domain.accounting.diagnostico.asiento_abierta_sin_familia';

    public const ACCOUNTING_DIAGNOSTICO_FAMILIA_SIN_HECHO = 'domain.accounting.diagnostico.familia_sin_hecho';

    public const ACCOUNTING_DIAGNOSTICO_FAMILIA_SIN_AJUSTE = 'domain.accounting.diagnostico.familia_sin_ajuste';

    public const ACCOUNTING_DIAGNOSTICO_FECHA_SALDO_INVALIDA = 'domain.accounting.diagnostico.fecha_saldo_invalida';

    public const ACCOUNTING_DIAGNOSTICO_ASIENTO_ABIERTA_SIN_CUENTA = 'domain.accounting.diagnostico.asiento_abierta_sin_cuenta';

    public const ACCOUNTING_DIAGNOSTICO_TIENDA_SIN_CUENTA_DEL_ROL = 'domain.accounting.diagnostico.tienda_sin_cuenta_del_rol';

    public const ACCOUNTING_DIAGNOSTICO_FAMILIA_DE_APERTURA_DESCONOCIDA = 'domain.accounting.diagnostico.familia_de_apertura_desconocida';

    // -----------------------------------------------------------------------
    // `domain.credito.*`: el LIBRO DEL CLIENTE (F3-29). Las cuotas, el plan
    // de cuotas y el cobro.
    // -----------------------------------------------------------------------

    public const CREDITO_IMPORTE_NO_NUMERO = 'domain.credito.importe_no_numero';

    public const CREDITO_IMPORTE_COBRO_NO_NUMERO = 'domain.credito.importe_cobro_no_numero';

    public const CREDITO_CUOTA_YA_COBRADA = 'domain.credito.cuota_ya_cobrada';

    public const CREDITO_PLAN_CANCELADO = 'domain.credito.plan_cancelado';

    public const CREDITO_CUOTA_SIN_IMPORTE_PENDIENTE = 'domain.credito.cuota_sin_importe_pendiente';

    public const CREDITO_CUOTA_INEXISTENTE = 'domain.credito.cuota_inexistente';

    public const CREDITO_VENTA_ANULADA = 'domain.credito.venta_anulada';

    public const CREDITO_VENTA_SIN_CLIENTE = 'domain.credito.venta_sin_cliente';

    public const CREDITO_VENTA_SIN_IMPORTE_PENDIENTE = 'domain.credito.venta_sin_importe_pendiente';

    public const CREDITO_VENTA_CON_PLAN_YA = 'domain.credito.venta_con_plan_ya';

    public const CREDITO_VENTA_INEXISTENTE = 'domain.credito.venta_inexistente';

    public const CREDITO_TIENDA_SIN_CUENTA_DE_INTERES = 'domain.credito.tienda_sin_cuenta_de_interes';

    public const CREDITO_PLAN_SIN_CUOTAS = 'domain.credito.plan_sin_cuotas';

    public const CREDITO_IMPORTE_CUOTA_NO_NUMERO = 'domain.credito.importe_cuota_no_numero';

    /**
     * Los DIAGNOSTICOS del credito: el importe que llega como `float` (un
     * float es un numero con perdida: el libro del cliente no admite
     * perdidas).
     */
    public const CREDITO_DIAGNOSTICO_IMPORTE_NO_TEXTO = 'domain.credito.diagnostico.importe_no_texto';

    public const CREDITO_DIAGNOSTICO_IMPORTE_COBRO_NO_TEXTO = 'domain.credito.diagnostico.importe_cobro_no_texto';

    public const CREDITO_DIAGNOSTICO_IMPORTE_CUOTA_NO_TEXTO = 'domain.credito.diagnostico.importe_cuota_no_texto';

    // -----------------------------------------------------------------------
    // `domain.inventory.*`: el INVENTARIO (F3-29). Los lotes y la
    // transferencia entre almacenes.
    // -----------------------------------------------------------------------

    public const INVENTORY_STOCK_INSUFICIENTE = 'domain.inventory.stock_insuficiente';

    public const INVENTORY_LINEA_VENTA_SIN_TRAZA = 'domain.inventory.linea_venta_sin_traza';

    /**
     * Los DIAGNOSTICOS del inventario: el LOTE DE APERTURA (que se abre desde
     * la consola, con el saldo de apertura).
     *
     * Y LA TRANSFERENCIA YA NO ES UN DIAGNOSTICO: tiene PANTALLA (F3-39), y
     * un fallo que ve una persona en una pantalla es COPY: su frase sale del
     * catalogo y lleva DATOS (los parametros), no texto libre.
     */
    public const INVENTORY_DIAGNOSTICO_LOTE_APERTURA_CANTIDAD_NO_POSITIVA = 'domain.inventory.diagnostico.lote_apertura_cantidad_no_positiva';

    public const INVENTORY_DIAGNOSTICO_LOTE_APERTURA_VALOR_NEGATIVO = 'domain.inventory.diagnostico.lote_apertura_valor_negativo';

    // -----------------------------------------------------------------------
    // `domain.inventory.transferencia_*`: la TRANSFERENCIA entre almacenes
    // (F3-39).
    //
    // Y SON COPY, NO DIAGNOSTICOS: la transferencia tiene pantalla (la lista,
    // la ficha y el alta), y su fallo lo ve la persona. Su frase sale del
    // catalogo y lleva los DATOS del fallo (la tienda, el lote, el producto),
    // no texto libre.
    // -----------------------------------------------------------------------

    /** La transferencia NO EXISTE (o es de otra tienda). */
    public const INVENTORY_TRANSFERENCIA_INEXISTENTE = 'domain.inventory.transferencia_inexistente';

    /** Una transferencia A LA MISMA TIENDA no es una transferencia. */
    public const INVENTORY_TRANSFERENCIA_MISMA_TIENDA = 'domain.inventory.transferencia_misma_tienda';

    /** Una transferencia SIN LINEAS no es una transferencia. */
    public const INVENTORY_TRANSFERENCIA_SIN_LINEAS = 'domain.inventory.transferencia_sin_lineas';

    /** La transferencia esta en un estado en el que la operacion no aplica. */
    public const INVENTORY_TRANSFERENCIA_ESTADO_NO_VALIDO = 'domain.inventory.transferencia_estado_no_valido';

    /** El LOTE DE SALIDA no existe. */
    public const INVENTORY_TRANSFERENCIA_LOTE_INEXISTENTE = 'domain.inventory.transferencia_lote_inexistente';

    /** El LOTE DE SALIDA no es del producto de la linea. */
    public const INVENTORY_TRANSFERENCIA_LOTE_DE_OTRO_PRODUCTO = 'domain.inventory.transferencia_lote_de_otro_producto';

    /** El LOTE DE SALIDA no esta en el almacen ORIGEN. */
    public const INVENTORY_TRANSFERENCIA_LOTE_DE_OTRA_TIENDA = 'domain.inventory.transferencia_lote_de_otra_tienda';

    /** El LOTE DE SALIDA no tiene stock suficiente. */
    public const INVENTORY_TRANSFERENCIA_LOTE_SIN_STOCK = 'domain.inventory.transferencia_lote_sin_stock';

    /** El PRODUCTO no tiene ficha en el almacen ORIGEN. */
    public const INVENTORY_TRANSFERENCIA_PRODUCTO_FUERA_DE_ORIGEN = 'domain.inventory.transferencia_producto_fuera_de_origen';

    /** Una linea pide una cantidad que no es positiva. */
    public const INVENTORY_TRANSFERENCIA_LINEA_CANTIDAD_NO_POSITIVA = 'domain.inventory.transferencia_linea_cantidad_no_positiva';

    /** Una linea no tiene producto. */
    public const INVENTORY_TRANSFERENCIA_LINEA_SIN_PRODUCTO = 'domain.inventory.transferencia_linea_sin_producto';

    /** Una linea no tiene lote de salida. */
    public const INVENTORY_TRANSFERENCIA_LINEA_SIN_LOTE = 'domain.inventory.transferencia_linea_sin_lote';

    /** La CANCELACION de una transferencia necesita un motivo. */
    public const INVENTORY_TRANSFERENCIA_CANCELACION_SIN_MOTIVO = 'domain.inventory.transferencia_cancelacion_sin_motivo';

    /** La DEVOLUCION de la mercaderia en camino necesita un motivo. */
    public const INVENTORY_TRANSFERENCIA_DEVOLUCION_SIN_MOTIVO = 'domain.inventory.transferencia_devolucion_sin_motivo';

    /** Una linea no tiene traza del lote del que salio: no hay a que lote reponer. */
    public const INVENTORY_TRANSFERENCIA_LINEA_SIN_TRAZA = 'domain.inventory.transferencia_linea_sin_traza';

    // -----------------------------------------------------------------------
    // `domain.purchasing.*`: las COMPRAS (F3-29). La compra, la devolucion al
    // proveedor y el proveedor.
    // -----------------------------------------------------------------------

    public const PURCHASING_LINEA_DESCUENTO_MAYOR_QUE_IMPORTE = 'domain.purchasing.linea_descuento_mayor_que_importe';

    public const PURCHASING_IMPORTE_COMPRA_NO_POSITIVO = 'domain.purchasing.importe_compra_no_positivo';

    public const PURCHASING_ANULACION_COMPRA_SIN_MOTIVO = 'domain.purchasing.anulacion_compra_sin_motivo';

    public const PURCHASING_COMPRA_INEXISTENTE = 'domain.purchasing.compra_inexistente';

    public const PURCHASING_COMPRA_YA_ANULADA = 'domain.purchasing.compra_ya_anulada';

    public const PURCHASING_COMPRA_ANULADA_SIN_MERCADERIA = 'domain.purchasing.compra_anulada_sin_mercaderia';

    public const PURCHASING_DEVOLUCION_SIN_LINEAS = 'domain.purchasing.devolucion_sin_lineas';

    public const PURCHASING_CANTIDAD_DEVUELTA_NO_POSITIVA = 'domain.purchasing.cantidad_devuelta_no_positiva';

    public const PURCHASING_LINEA_DE_OTRA_COMPRA = 'domain.purchasing.linea_de_otra_compra';

    public const PURCHASING_LINEA_SIN_LOTE = 'domain.purchasing.linea_sin_lote';

    public const PURCHASING_LINEA_FUERA_DE_ALMACEN = 'domain.purchasing.linea_fuera_de_almacen';

    public const PURCHASING_COMPRA_SIN_LINEAS = 'domain.purchasing.compra_sin_lineas';

    public const PURCHASING_LINEA_SIN_PRODUCTO = 'domain.purchasing.linea_sin_producto';

    public const PURCHASING_LINEA_CANTIDAD_NO_POSITIVA = 'domain.purchasing.linea_cantidad_no_positiva';

    public const PURCHASING_LINEA_PRECIO_NEGATIVO = 'domain.purchasing.linea_precio_negativo';

    public const PURCHASING_LINEA_DESCUENTO_NEGATIVO = 'domain.purchasing.linea_descuento_negativo';

    public const PURCHASING_PRODUCTO_FUERA_DE_TIENDA = 'domain.purchasing.producto_fuera_de_tienda';

    public const PURCHASING_LINEA_REVERSION_SIN_LOTE = 'domain.purchasing.linea_reversion_sin_lote';

    public const PURCHASING_LINEA_YA_VENDIDA = 'domain.purchasing.linea_ya_vendida';

    public const PURCHASING_PROVEEDOR_SIN_NOMBRE = 'domain.purchasing.proveedor_sin_nombre';

    public const PURCHASING_PROVEEDOR_FUERA_DE_TIENDA = 'domain.purchasing.proveedor_fuera_de_tienda';

    // -----------------------------------------------------------------------
    // `domain.reports.*`: los REPORTES (F3-29). El periodo y la fecha.
    // -----------------------------------------------------------------------

    public const REPORTS_PERIODO_INVERTIDO = 'domain.reports.periodo_invertido';

    public const REPORTS_FECHA_INVALIDA = 'domain.reports.fecha_invalida';

    // -----------------------------------------------------------------------
    // `domain.sales.*`: las VENTAS (F3-29). El estado de pago y la
    // devolucion de mercaderia.
    // -----------------------------------------------------------------------

    public const SALES_VENTA_SIN_TOTALES = 'domain.sales.venta_sin_totales';

    public const SALES_DEVOLUCION_SIN_LINEAS = 'domain.sales.devolucion_sin_lineas';

    public const SALES_VENTA_INEXISTENTE = 'domain.sales.venta_inexistente';

    public const SALES_VENTA_DE_OTRA_TIENDA = 'domain.sales.venta_de_otra_tienda';

    public const SALES_VENTA_ANULADA = 'domain.sales.venta_anulada';

    public const SALES_CANTIDAD_DEVUELTA_NO_POSITIVA = 'domain.sales.cantidad_devuelta_no_positiva';

    public const SALES_LINEA_DE_OTRA_VENTA = 'domain.sales.linea_de_otra_venta';

    public const SALES_LINEA_SIN_DISPONIBLE = 'domain.sales.linea_sin_disponible';

    // -----------------------------------------------------------------------
    // `domain.stores.*`: el ALTA de una TIENDA (F3-71).
    //
    // Y SON COPY, NO DIAGNOSTICOS: los ve quien da de alta la tienda, en la
    // pantalla del alta, y le dicen que hacer.
    // -----------------------------------------------------------------------

    /**
     * El CODIGO NATURAL de la tienda ya esta en uso: es la clave natural de
     * una tienda, y una clave repetida son dos filas apuntando al mismo
     * negocio.
     */
    public const STORES_CODIGO_REPETIDO = 'domain.stores.codigo_repetido';

    /**
     * El CODIGO NATURAL es el de la TIENDA DE DEMOSTRACION: la demo seguiria
     * siendo la de demostracion, y el negocio tendria una tienda de mentira.
     */
    public const STORES_CODIGO_DE_DEMOSTRACION = 'domain.stores.codigo_de_demostracion';

    /**
     * El PAIS no tiene PERFIL FISCAL VIGENTE: sin regimen no hay serie de
     * documento, y una tienda sin serie no cobra.
     */
    public const STORES_PAIS_SIN_PERFIL_VIGENTE = 'domain.stores.pais_sin_perfil_vigente';

    // -----------------------------------------------------------------------
    // `domain.enrollment.*`: la SOLICITUD DE ALTA (F3-72). La peticion que
    // hace una persona desde la puerta publica y decide un administrador.
    //
    // Y SON COPY, NO DIAGNOSTICOS: los ve quien administra las personas, en la
    // pantalla de las personas, y le dicen que hacer.
    // -----------------------------------------------------------------------

    /** El NOMBRE de la solicitud esta vacio: una solicitud sin nombre no es una solicitud. */
    public const ENROLLMENT_NAME_EMPTY = 'domain.enrollment.nombre_vacio';

    /** El NOMBRE de la solicitud no cabe en su columna. */
    public const ENROLLMENT_NAME_TOO_LONG = 'domain.enrollment.nombre_largo';

    /** El CORREO de la solicitud no es un correo: sin correo no hay a quien responder. */
    public const ENROLLMENT_EMAIL_INVALID = 'domain.enrollment.correo_invalido';

    /** El CORREO de la solicitud no cabe en su columna. */
    public const ENROLLMENT_EMAIL_TOO_LONG = 'domain.enrollment.correo_largo';

    /** El CORREO ya esta en uso: el correo es la identidad de la persona, y no hay dos. */
    public const ENROLLMENT_EMAIL_TAKEN = 'domain.enrollment.correo_ya_usado';

    /** La solicitud NO EXISTE. */
    public const ENROLLMENT_REQUEST_NOT_FOUND = 'domain.enrollment.solicitud_inexistente';

    /** La solicitud YA SE DECIDIO: una aprobacion o un rechazo son hechos, y un hecho no se repite. */
    public const ENROLLMENT_ALREADY_DECIDED = 'domain.enrollment.ya_decidida';

    /** La solicitud CADUCO: una solicitud vencida ya no espera a nadie. */
    public const ENROLLMENT_EXPIRED = 'domain.enrollment.caducada';

    /** La aprobacion va SIN ROL: una persona sin rol no puede hacer nada. */
    public const ENROLLMENT_WITHOUT_ROLE = 'domain.enrollment.sin_rol';

    /** La aprobacion va SIN AMBITO: una persona sin tiendas no puede cobrar en ninguna parte. */
    public const ENROLLMENT_WITHOUT_SCOPE = 'domain.enrollment.sin_ambito';

    /** El RECHAZO no tiene MOTIVO: un "no" sin explicacion no le dice nada a quien pidio el alta. */
    public const ENROLLMENT_REJECTION_WITHOUT_REASON = 'domain.enrollment.rechazo_sin_motivo';

    // -----------------------------------------------------------------------
    // `domain.delivery.diagnostico.*`: el ACUSE de la entrega de un documento
    // por un canal (F3-73). La entrega ocurre EN SEGUNDO PLANO (el trabajador
    // de la cola y el comando que la reprise), asi que su fallo NO lo ve
    // ninguna pantalla: lo ve el operador en la consola o en el log, y su
    // frase viaja en el `detail` del codigo.
    // -----------------------------------------------------------------------

    /** El ACUSE no existe: no se puede marcar una entrega que no esta escrita. */
    public const DELIVERY_DIAGNOSTICO_ACUSE_INEXISTENTE = 'domain.delivery.diagnostico.acuse_inexistente';

    /** El ACUSE no se pudo escribir: la entrega se decidio y no queda rastro. */
    public const DELIVERY_DIAGNOSTICO_ACUSE_NO_ESCRITO = 'domain.delivery.diagnostico.acuse_no_escrito';

    // -----------------------------------------------------------------------
    // `domain.personas.*`: el ALTA de una PERSONA (F3-71 y F3-72-c). Lo que
    // instala a una persona: su rol, su ambito y sus credenciales.
    //
    // Y SON COPY, NO DIAGNOSTICOS: los ve quien administra las personas, en la
    // pantalla de las personas, y le dicen que hacer.
    // -----------------------------------------------------------------------

    /** El ROL de la persona no existe: sin rol, la persona no puede hacer nada. */
    public const PERSONAS_ROL_NO_EXISTE = 'domain.personas.rol_no_existe';

    /** La TIENDA no es una tienda del NEGOCIO: la tienda de demostracion no es una tienda del negocio. */
    public const PERSONAS_TIENDA_NO_DISPONIBLE = 'domain.personas.tienda_no_disponible';

    /** La TIENDA queda FUERA del ambito del ROL: el ambito del rol es la frontera. */
    public const PERSONAS_TIENDA_FUERA_DEL_AMBITO = 'domain.personas.tienda_fuera_del_ambito';

    // -----------------------------------------------------------------------
    // `domain.cutover.diagnostico.*`: el CORTE con el legacy (F3-36). Los
    // fallos de la carga del catalogo.
    //
    // Y SON DIAGNOSTICOS: la carga del catalogo la hace el mantenedor, desde
    // la consola, el dia del corte. Su frase la lee el operador (en la consola
    // o en el log), y viaja en el `detail` del codigo: no la ve ninguna
    // pantalla, y traducirla perderia el dato que la hace util (el codigo del
    // producto, el nombre de la clasificacion que no se resuelve).
    // -----------------------------------------------------------------------

    /** Una linea del catalogo sin CODIGO: el v2 lo identifica por codigo. */
    public const CUTOVER_DIAGNOSTICO_CATALOGO_CODIGO_FALTANTE = 'domain.cutover.diagnostico.catalogo_codigo_faltante';

    /** Un IMPORTE del catalogo que no es un decimal: el fichero se rechaza. */
    public const CUTOVER_DIAGNOSTICO_CATALOGO_IMPORTE_INVALIDO = 'domain.cutover.diagnostico.catalogo_importe_invalido';

    /** Una CLASIFICACION que el catalogo no tiene: la linea no se puede traer. */
    public const CUTOVER_DIAGNOSTICO_CATALOGO_CLASIFICACION_DESCONOCIDA = 'domain.cutover.diagnostico.catalogo_clasificacion_desconocida';

    /**
     * Los CODIGOS declarados: la lista que el catalogo tiene que hablar.
     *
     * @return list<string>
     */
    public static function all(): array
    {
        return array_keys(self::declarados());
    }

    /**
     * Los codigos DECLARADOS como DIAGNOSTICO: los que llevan su frase en el
     * `detail`.
     *
     * REGLA que fija este metodo: *un DIAGNOSTICO no lo ve ninguna pantalla*.
     * Su frase la lee el operador en la consola o en el log, y viaja en el
     * `detail` del codigo (texto libre). Un codigo de COPY, en cambio, lleva
     * DATOS en sus parametros, y su frase sale del CATALOGO.
     *
     * Y POR QUE LA LISTA ESTA AQUI Y NO EN EL CODIGO QUE LA USA: el BORDE la
     * necesita (para ensenar el codigo y su `detail`, y no una frase
     * traducida que nadie pidio) y el ESCANER la necesita (para saber que
     * codigos pueden llevar una frase dentro). Las dos la leen de aqui: una
     * lista en dos sitios son dos verdades.
     *
     * @return array<string, true>
     */
    public static function diagnosticos(): array
    {
        return [
            self::FISCAL_DIAGNOSTICO_TALONARIO_INEXISTENTE => true,
            self::FISCAL_DIAGNOSTICO_PERFIL_DEL_TALONARIO_INEXISTENTE => true,
            self::FISCAL_DIAGNOSTICO_PROVEEDOR_LOCAL => true,
            self::FISCAL_DIAGNOSTICO_PROVEEDOR_SIN_PREFIJO => true,
            self::FISCAL_DIAGNOSTICO_CREDENCIAL_AUSENTE => true,
            self::FISCAL_DIAGNOSTICO_DOCUMENTO_INEXISTENTE => true,
            self::FISCAL_DIAGNOSTICO_SIN_EMISION_EN_CURSO => true,

            // Los DIAGNOSTICOS de la CONTABILIDAD (F3-29): los invariantes
            // del asiento y los del saldo de apertura (que se aplican y se
            // corrigen desde la consola).
            self::ACCOUNTING_DIAGNOSTICO_TIPO_ASIENTO_INACTIVO => true,
            self::ACCOUNTING_DIAGNOSTICO_ASIENTO_SIN_LINEAS => true,
            self::ACCOUNTING_DIAGNOSTICO_LINEA_SIN_CUENTA => true,
            self::ACCOUNTING_DIAGNOSTICO_LINEA_IMPORTE_NEGATIVO => true,
            self::ACCOUNTING_DIAGNOSTICO_LINEA_DEBE_Y_HABER => true,
            self::ACCOUNTING_DIAGNOSTICO_LINEA_SIN_IMPORTE => true,
            self::ACCOUNTING_DIAGNOSTICO_ASIENTO_DESCUADRADO => true,
            self::ACCOUNTING_DIAGNOSTICO_IMPORTE_ASIENTO_NO_TEXTO => true,
            self::ACCOUNTING_DIAGNOSTICO_IMPORTE_ASIENTO_NO_NUMERO => true,
            self::ACCOUNTING_DIAGNOSTICO_IMPORTE_CAJA_NO_TEXTO => true,
            self::ACCOUNTING_DIAGNOSTICO_SALDO_STOCK_CERO_CON_VALOR => true,
            self::ACCOUNTING_DIAGNOSTICO_CUENTA_EFECTIVO_SIN_VINCULO => true,
            self::ACCOUNTING_DIAGNOSTICO_CORRECCION_SIN_MOTIVO => true,
            self::ACCOUNTING_DIAGNOSTICO_ASIENTO_ABIERTA_CONTRAPARTIDAS => true,
            self::ACCOUNTING_DIAGNOSTICO_ASIENTO_ABIERTA_SIN_FAMILIA => true,
            self::ACCOUNTING_DIAGNOSTICO_FAMILIA_SIN_HECHO => true,
            self::ACCOUNTING_DIAGNOSTICO_FAMILIA_SIN_AJUSTE => true,
            self::ACCOUNTING_DIAGNOSTICO_FECHA_SALDO_INVALIDA => true,
            self::ACCOUNTING_DIAGNOSTICO_ASIENTO_ABIERTA_SIN_CUENTA => true,
            self::ACCOUNTING_DIAGNOSTICO_TIENDA_SIN_CUENTA_DEL_ROL => true,
            self::ACCOUNTING_DIAGNOSTICO_FAMILIA_DE_APERTURA_DESCONOCIDA => true,

            // Los DIAGNOSTICOS del CREDITO: el importe que llega como float.
            self::CREDITO_DIAGNOSTICO_IMPORTE_NO_TEXTO => true,
            self::CREDITO_DIAGNOSTICO_IMPORTE_COBRO_NO_TEXTO => true,
            self::CREDITO_DIAGNOSTICO_IMPORTE_CUOTA_NO_TEXTO => true,

            // El DIAGNOSTICO del PRESTAMO: el importe que llega como float.
            self::LOAN_DIAGNOSTICO_IMPORTE_NO_TEXTO => true,

            // Los DIAGNOSTICOS del INVENTARIO: el lote de apertura (que se
            // abre desde la consola, con el saldo de apertura). La
            // TRANSFERENCIA ya no es un diagnostico: tiene pantalla (F3-39).
            self::INVENTORY_DIAGNOSTICO_LOTE_APERTURA_CANTIDAD_NO_POSITIVA => true,
            self::INVENTORY_DIAGNOSTICO_LOTE_APERTURA_VALOR_NEGATIVO => true,

            // Los DIAGNOSTICOS del ACUSE (F3-73): la entrega ocurre en segundo
            // plano (el trabajador de la cola y el comando que la reprise), y
            // su fallo no lo ve ninguna pantalla: lo ve el operador en la
            // consola o en el log, y su frase viaja en el `detail`.
            self::DELIVERY_DIAGNOSTICO_ACUSE_INEXISTENTE => true,
            self::DELIVERY_DIAGNOSTICO_ACUSE_NO_ESCRITO => true,

            // El DIAGNOSTICO del SMS (F3-79-c): el envio ocurre en segundo
            // plano (el trabajador de la cola y el comando que la reprise), y
            // su fallo no lo ve ninguna pantalla: lo ve el operador en la
            // consola o en el log, y su frase viaja en el `detail`.
            self::SMS_DIAGNOSTICO_MENSAJE_INEXISTENTE => true,
            self::SMS_DIAGNOSTICO_TRANSPORTE_INEXISTENTE => true,
            self::SMS_DIAGNOSTICO_TRANSPORTE_INACTIVO => true,
            self::SMS_DIAGNOSTICO_TRANSPORTE_SIN_IMPLEMENTACION => true,

            // Los DIAGNOSTICOS del CORTE con el legacy (F3-36): la carga del
            // catalogo la hace el mantenedor, desde la consola, el dia del
            // corte. Su frase la lee el operador, en el `detail`.
            self::CUTOVER_DIAGNOSTICO_CATALOGO_CODIGO_FALTANTE => true,
            self::CUTOVER_DIAGNOSTICO_CATALOGO_IMPORTE_INVALIDO => true,
            self::CUTOVER_DIAGNOSTICO_CATALOGO_CLASIFICACION_DESCONOCIDA => true,
        ];
    }

    /**
     * ¿Este codigo es un DIAGNOSTICO?
     */
    public static function esDiagnostico(string $codigo): bool
    {
        return array_key_exists($codigo, self::diagnosticos());
    }

    /**
     * Los codigos declarados, SIN repetir: un codigo declarado dos veces es
     * una fila del catalogo de mas, y el catalogo no admite filas de mas.
     *
     * @return array<string, true>
     */
    private static function declarados(): array
    {
        return [
            self::POS_SIN_TIENDA_ACTIVA => true,
            self::POS_SIN_SERIE_DOCUMENTO => true,
            self::POS_SIN_MONEDA => true,
            self::POS_MONEDA_INEXISTENTE => true,
            self::POS_PERFIL_SIN_MONEDA => true,
            self::POS_CATEGORIA_SIN_TASA => true,
            self::POS_SERIE_INEXISTENTE => true,
            self::POS_PERFIL_DE_SERIE_INEXISTENTE => true,
            self::POS_PRODUCTO_SIN_CATEGORIA => true,

            self::POS_HOLDING_INEXISTENTE => true,
            self::POS_HOLDING_CADUCADO => true,
            self::POS_HOLDING_YA_COBRADO => true,
            self::POS_HOLDING_YA_DESCARTADO => true,
            self::POS_HOLDING_SIN_LINEAS => true,
            self::POS_HOLDING_PRODUCTO_INEXISTENTE => true,
            self::POS_HOLDING_CLIENTE_INEXISTENTE => true,

            self::QUOTATION_INEXISTENTE => true,
            self::QUOTATION_SIN_LINEAS => true,
            self::QUOTATION_SIN_CLIENTE => true,
            self::QUOTATION_CLIENTE_INEXISTENTE => true,
            self::QUOTATION_PRODUCTO_INEXISTENTE => true,
            self::QUOTATION_SIN_SERIE => true,
            self::QUOTATION_VALIDEZ_INVALIDA => true,
            self::QUOTATION_YA_ACEPTADA => true,
            self::QUOTATION_CANCELADA => true,
            self::QUOTATION_CANCELACION_SIN_MOTIVO => true,
            self::QUOTATION_NO_CANCELABLE => true,

            self::ORDER_INEXISTENTE => true,
            self::ORDER_SIN_LINEAS => true,
            self::ORDER_SIN_CLIENTE => true,
            self::ORDER_CLIENTE_INEXISTENTE => true,
            self::ORDER_PRODUCTO_INEXISTENTE => true,
            self::ORDER_SIN_SERIE => true,
            self::ORDER_YA_CONFIRMADO => true,
            self::ORDER_NO_CONFIRMABLE => true,
            self::ORDER_CANCELADA => true,
            self::ORDER_CANCELACION_SIN_MOTIVO => true,
            self::ORDER_NO_CANCELABLE => true,
            self::ORDER_YA_CONVERTIDO => true,
            self::ORDER_NO_CONVERTIBLE => true,

            self::LOAN_INEXISTENTE => true,
            self::LOAN_SIN_CLIENTE => true,
            self::LOAN_CLIENTE_INEXISTENTE => true,
            self::LOAN_PRINCIPAL_NO_POSITIVO => true,
            self::LOAN_INTERES_NO_NUMERO => true,
            self::LOAN_INTERES_NEGATIVO => true,
            self::LOAN_IMPORTE_NO_NUMERO => true,
            self::LOAN_SIN_CUOTAS => true,
            self::LOAN_YA_ACTIVO => true,
            self::LOAN_NO_ACTIVABLE => true,
            self::LOAN_SIN_CUENTA_ROL => true,
            self::LOAN_YA_PAGADO => true,
            self::LOAN_CANCELADO => true,
            self::LOAN_NO_COBRABLE => true,
            self::LOAN_PAGO_NO_POSITIVO => true,
            self::LOAN_PAGO_EXCEDE_EL_SALDO => true,
            self::LOAN_NO_CANCELABLE => true,
            self::LOAN_CANCELACION_SIN_MOTIVO => true,
            self::LOAN_DIAGNOSTICO_IMPORTE_NO_TEXTO => true,

            self::SMS_SIN_NUMERO => true,
            self::SMS_CLIENTE_INEXISTENTE => true,
            self::SMS_NUMERO_INVALIDO => true,
            self::SMS_TEXTO_VACIO => true,
            self::SMS_PROVEEDOR_INEXISTENTE => true,
            self::SMS_PROVEEDOR_INACTIVO => true,
            self::SMS_SIN_TRANSPORTE => true,
            self::SMS_SIN_PLANTILLA => true,
            self::SMS_PLANTILLA_SIN_DATO => true,
            self::SMS_MENSAJE_NO_REENVIABLE => true,
            self::SMS_DIAGNOSTICO_MENSAJE_INEXISTENTE => true,
            self::SMS_DIAGNOSTICO_TRANSPORTE_INEXISTENTE => true,
            self::SMS_DIAGNOSTICO_TRANSPORTE_INACTIVO => true,
            self::SMS_DIAGNOSTICO_TRANSPORTE_SIN_IMPLEMENTACION => true,

            self::GIFT_CARD_INEXISTENTE => true,
            self::GIFT_CARD_CANCELADA => true,
            self::GIFT_CARD_YA_CANCELADA => true,
            self::GIFT_CARD_CADUCADA => true,
            self::GIFT_CARD_SIN_SALDO => true,
            self::GIFT_CARD_IMPORTE_NO_POSITIVO => true,
            self::GIFT_CARD_PROMOCION_NEGATIVA => true,
            self::GIFT_CARD_CADUCIDAD_INVALIDA => true,
            self::GIFT_CARD_CANCELACION_SIN_MOTIVO => true,
            self::GIFT_CARD_SIN_CUENTA_ROL => true,
            self::GIFT_CARD_SIN_CUENTA_PROMOCION => true,
            self::GIFT_CARD_SIN_NUMERO => true,
            self::GIFT_CARD_CAMPANA_SIN_NOMBRE => true,
            self::GIFT_CARD_CAMPANA_SIN_TARJETAS => true,
            self::GIFT_CARD_CAMPANA_SALDO_NO_POSITIVO => true,
            self::GIFT_CARD_CAMPANA_CADUCIDAD_INVALIDA => true,
            self::GIFT_CARD_CAMPANA_CATEGORIA_INVALIDA => true,
            self::GIFT_CARD_CAMPANA_INEXISTENTE => true,
            self::GIFT_CARD_SIN_CAMPANA => true,
            self::GIFT_CARD_YA_VENDIDA => true,
            self::GIFT_CARD_NO_VENDIDA => true,

            self::CASH_DAY_YA_ABIERTA => true,
            self::CASH_DAY_SIN_CUENTA_CAPITAL => true,
            self::CASH_DAY_INEXISTENTE => true,
            self::CASH_DAY_YA_CERRADA => true,
            self::CASH_DAY_CIERRE_SIN_SALDO => true,
            self::CASH_DAY_DESCUADRE_UMBRAL => true,
            self::CASH_DAY_REAPERTURA_SIN_MOTIVO => true,
            self::CASH_DAY_NO_ESTA_CERRADA => true,
            self::CASH_DAY_SIN_Z_SELLADO => true,
            self::CASH_DAY_SIN_CAJA_PARA_FECHA => true,
            self::CASH_DAY_CAJA_CERRADA_EN_FECHA => true,
            self::CASH_DAY_SIN_CUENTA_EFECTIVO => true,

            self::CHART_PLAN_INCOMPLETO => true,
            self::CHART_CUENTA_INEXISTENTE => true,
            self::CHART_CUENTA_APAGADA => true,
            self::CHART_TIPO_INCORRECTO => true,
            self::CHART_ROL_YA_CUBIERTO => true,
            self::CHART_CODIGO_DUPLICADO => true,
            self::CHART_CON_MOVIMIENTOS => true,
            self::CHART_CUMPLE_ROL => true,
            self::CHART_CON_PLAN => true,

            self::CATALOG_TAXONOMY_UNKNOWN => true,
            self::CATALOG_CODE_EMPTY => true,
            self::CATALOG_CODE_TOO_LONG => true,
            self::CATALOG_CODE_DUPLICATED => true,
            self::CATALOG_NAME_EMPTY => true,
            self::CATALOG_NAME_TOO_LONG => true,
            self::CATALOG_MASTER_NOT_FOUND => true,
            self::CATALOG_PARENT_NOT_FOUND => true,
            self::CATALOG_PARENT_CYCLE => true,

            self::NUMERACION_TASA_INEXISTENTE => true,
            self::NUMERACION_TASA_SIN_FUENTE => true,
            self::NUMERACION_TASA_FUENTE_LARGA => true,
            self::NUMERACION_MEDIO_PAGO_INEXISTENTE => true,
            self::NUMERACION_MEDIO_PAGO_CODIGO_VACIO => true,
            self::NUMERACION_MEDIO_PAGO_CODIGO_LARGO => true,
            self::NUMERACION_MEDIO_PAGO_CODIGO_DUPLICADO => true,
            self::NUMERACION_MEDIO_PAGO_NOMBRE_VACIO => true,
            self::NUMERACION_MEDIO_PAGO_NOMBRE_LARGO => true,
            self::NUMERACION_MEDIO_PAGO_TIPO_DESCONOCIDO => true,
            self::NUMERACION_MONEDA_CODIGO_VACIO => true,
            self::NUMERACION_MONEDA_CODIGO_INVALIDO => true,
            self::NUMERACION_MONEDA_CODIGO_DUPLICADO => true,
            self::NUMERACION_MONEDA_NOMBRE_VACIO => true,
            self::NUMERACION_MONEDA_NOMBRE_LARGO => true,
            self::NUMERACION_MONEDA_DECIMALES_INVALIDAS => true,
            self::NUMERACION_MONEDA_SIMBOLO_LARGO => true,            self::NUMERACION_MONEDA_CODIGO_VACIO => true,

            self::CREDITO_SIN_CUENTA => true,
            self::CREDITO_LIMITE_SUPERADO => true,
            self::CREDITO_SIN_FICHA => true,

            self::CHECKOUT_SERIE_INEXISTENTE => true,
            self::CHECKOUT_PERFIL_SIN_MONEDA => true,
            self::CHECKOUT_CATEGORIA_SIN_TASA => true,
            self::CHECKOUT_PAGO_INSUFICIENTE => true,
            self::CHECKOUT_PERFIL_INEXISTENTE => true,
            self::CHECKOUT_PRODUCTO_SIN_CATEGORIA => true,
            self::CHECKOUT_SIN_CUENTA_ROL => true,
            self::CHECKOUT_TARJETA_EXCEDE_TOTAL => true,

            self::SALES_VOID_SIN_PASIVO => true,

            self::FISCAL_SERIE_INEXISTENTE => true,
            self::FISCAL_SERIE_SIN_PERFIL => true,
            self::FISCAL_PERFIL_INEXISTENTE => true,
            self::FISCAL_SERIE_SIN_TIENDA => true,
            self::FISCAL_TIENDA_INEXISTENTE => true,
            self::FISCAL_PAPEL_DESCONOCIDO => true,
            self::FISCAL_AUTORIDAD_DESCONOCIDA => true,
            self::FISCAL_SERIE_DUPLICADA => true,
            self::FISCAL_PROVEEDOR_INEXISTENTE => true,
            self::FISCAL_PROVEEDOR_DE_OTRO_PERFIL => true,
            self::FISCAL_RANGO_DESDE => true,
            self::FISCAL_RANGO_INVERTIDO => true,
            self::FISCAL_VIGENCIA_SERIE_INVERTIDA => true,
            self::FISCAL_VIGENCIA_PERFIL_INVERTIDA => true,
            self::FISCAL_PERFIL_SIN_PAIS => true,
            self::FISCAL_PAIS_INEXISTENTE => true,
            self::FISCAL_PERFIL_CODIGO_DUPLICADO => true,
            self::FISCAL_PERFIL_SIN_CODIGO => true,
            self::FISCAL_PERFIL_SIN_NOMBRE => true,
            self::FISCAL_PERFIL_SIN_MONEDA => true,
            self::FISCAL_MONEDA_INEXISTENTE => true,
            self::FISCAL_PROVEEDOR_SIN_PERFIL => true,
            self::FISCAL_PROVEEDOR_CODIGO_DUPLICADO => true,
            self::FISCAL_PROVEEDOR_SIN_CODIGO => true,
            self::FISCAL_PROVEEDOR_SIN_NOMBRE => true,
            self::FISCAL_CANAL_DESCONOCIDO => true,

            self::FISCAL_VENTA_INEXISTENTE => true,
            self::FISCAL_VENTA_SIN_RESERVA => true,
            self::FISCAL_VENTA_SIN_TOTALES => true,
            self::FISCAL_CLIENTE_INEXISTENTE => true,
            self::FISCAL_DOCUMENTO_INEXISTENTE => true,
            self::FISCAL_PERFIL_SIN_ENTORNO => true,
            self::FISCAL_ENTORNO_DESCONOCIDO => true,
            self::FISCAL_ENTORNO_SIN_PROVEEDOR => true,
            self::FISCAL_PROVEEDOR_INACTIVO => true,
            self::FISCAL_CANAL_SIN_IMPLEMENTACION => true,
            self::FISCAL_ENTREGA_NO_SOPORTADA => true,
            self::FISCAL_ACUSE_SIN_DOCUMENTO => true,
            self::FISCAL_PERFIL_SIN_SERIE_CONTROL => true,
            self::FISCAL_PERFIL_SIN_VOCABULARIO => true,
            self::FISCAL_CONTROL_AUSENTE => true,
            self::FISCAL_SERIE_CONTROL_INEXISTENTE => true,
            self::FISCAL_SECUENCIAL_EXCEDIDO => true,
            self::FISCAL_FALLO_INESPERADO => true,
            self::FISCAL_PERFIL_DECLARADO_INEXISTENTE => true,
            self::FISCAL_PERFIL_DE_OTRO_PAIS => true,
            self::FISCAL_PAIS_SIN_PERFIL_VIGENTE => true,

            self::FISCAL_CONTINGENCIA_YA_REGISTRADO => true,
            self::FISCAL_CONTINGENCIA_SIN_REGISTRAR => true,
            self::FISCAL_CONTINGENCIA_YA_REMITIDO => true,
            self::FISCAL_CONTINGENCIA_REMISION_MISMO_DIA => true,
            self::FISCAL_CONTINGENCIA_NO_EXISTE => true,
            self::FISCAL_CONTINGENCIA_RANGO_CONTROL_INVERTIDO => true,
            self::FISCAL_CONTINGENCIA_RANGO_DOCUMENTO_INVERTIDO => true,
            self::FISCAL_CONTINGENCIA_RANGO_SOLAPADO => true,
            self::FISCAL_CONTINGENCIA_DOCUMENTOS_FUERA => true,
            self::FISCAL_CONTINGENCIA_CONTROLES_FUERA => true,

            self::FISCAL_NOTA_TIPO_INEXISTENTE => true,
            self::FISCAL_NOTA_DOCUMENTO_INEXISTENTE => true,
            self::FISCAL_RETENCION_SERIE_INEXISTENTE => true,
            self::FISCAL_RETENCION_DOCUMENTO_INEXISTENTE => true,

            self::FISCAL_CONSUMIDOR_FINAL_SIN_DOCUMENTO => true,
            self::FISCAL_CONSUMIDOR_FINAL_DOCUMENTO_VACIO => true,
            self::FISCAL_CONSUMIDOR_FINAL_TIPO_VACIO => true,
            self::FISCAL_CONSUMIDOR_FINAL_TIPO_NO_ADMITIDO => true,

            self::FISCAL_BORRADOR_VENTA_INEXISTENTE => true,
            self::FISCAL_BORRADOR_RESERVA_INEXISTENTE => true,
            self::FISCAL_BORRADOR_SERIE_INEXISTENTE => true,
            self::FISCAL_BORRADOR_PERFIL_INEXISTENTE => true,
            self::FISCAL_BORRADOR_VENTA_SIN_TOTALES => true,

            self::FISCAL_SERIE_SIN_NUMEROS => true,
            self::FISCAL_SERIE_SIN_RESERVA => true,

            self::FISCAL_DIAGNOSTICO_TALONARIO_INEXISTENTE => true,
            self::FISCAL_DIAGNOSTICO_PERFIL_DEL_TALONARIO_INEXISTENTE => true,
            self::FISCAL_DIAGNOSTICO_PROVEEDOR_LOCAL => true,
            self::FISCAL_DIAGNOSTICO_PROVEEDOR_SIN_PREFIJO => true,
            self::FISCAL_DIAGNOSTICO_CREDENCIAL_AUSENTE => true,
            self::FISCAL_DIAGNOSTICO_DOCUMENTO_INEXISTENTE => true,
            self::FISCAL_DIAGNOSTICO_SIN_EMISION_EN_CURSO => true,

            self::PRINT_IMPRESORA_INEXISTENTE => true,
            self::PRINT_IMPRESORA_CODIGO_DUPLICADO => true,
            self::PRINT_DESTINO_INEXISTENTE => true,
            self::PRINT_DESTINO_SIN_IMPRESORA => true,
            self::PRINT_DESTINO_NOMBRE_DUPLICADO => true,
            self::PRINT_DESTINO_SIN_PERFIL => true,
            self::PRINT_DESTINO_SIN_ANCHO => true,
            self::PRINT_DESTINO_DE_OTRA_TIENDA => true,
            self::PRINT_AGENTE_INEXISTENTE => true,
            self::PRINT_AGENTE_YA_REVOCADO => true,
            self::PRINT_AGENTE_NO_REVOCADO => true,
            self::PRINT_TRABAJO_INEXISTENTE => true,
            self::PRINT_TRABAJO_NO_REIMPRIMIBLE => true,
            self::PRINT_TRABAJO_ES_Z => true,
            self::PRINT_TRABAJO_SIN_BYTES => true,
            self::PRINT_TRABAJO_NO_REENCOLABLE => true,
            self::PRINT_TRANSICION_INVALIDA => true,

            self::ACCOUNTING_IMPORTE_MOVIMIENTO_NO_POSITIVO => true,
            self::ACCOUNTING_MOVIMIENTO_MISMA_CUENTA => true,
            self::ACCOUNTING_DENOMINACION_FUERA_DE_CATALOGO => true,
            self::ACCOUNTING_IMPORTE_CAJA_NO_NUMERO => true,
            self::ACCOUNTING_CODIGO_CUENTA_VACIO => true,
            self::ACCOUNTING_CODIGO_CUENTA_LARGO => true,
            self::ACCOUNTING_NOMBRE_CUENTA_VACIO => true,
            self::ACCOUNTING_NOMBRE_CUENTA_LARGO => true,
            self::ACCOUNTING_IMPORTE_GASTO_NO_POSITIVO => true,
            self::ACCOUNTING_ANULACION_GASTO_SIN_MOTIVO => true,
            self::ACCOUNTING_GASTO_INEXISTENTE => true,
            self::ACCOUNTING_GASTO_YA_ANULADO => true,
            self::ACCOUNTING_GASTO_SIN_CATEGORIA => true,
            self::ACCOUNTING_CATEGORIA_GASTO_INEXISTENTE => true,
            self::ACCOUNTING_CATEGORIA_GASTO_SIN_CUENTA => true,
            self::ACCOUNTING_GASTO_SIN_ASIENTO => true,
            self::ACCOUNTING_GASTO_SIN_LINEAS => true,
            self::ACCOUNTING_IMPORTE_INGRESO_NO_POSITIVO => true,
            self::ACCOUNTING_ANULACION_INGRESO_SIN_MOTIVO => true,
            self::ACCOUNTING_INGRESO_INEXISTENTE => true,
            self::ACCOUNTING_INGRESO_YA_ANULADO => true,
            self::ACCOUNTING_INGRESO_SIN_ORIGEN => true,
            self::ACCOUNTING_ORIGEN_INGRESO_INEXISTENTE => true,
            self::ACCOUNTING_ORIGEN_INGRESO_SIN_CUENTA => true,
            self::ACCOUNTING_INGRESO_SIN_ASIENTO => true,
            self::ACCOUNTING_INGRESO_SIN_LINEAS => true,
            self::ACCOUNTING_TIENDA_SIN_CUENTA_EFECTIVO => true,
            self::ACCOUNTING_CUENTA_BANCARIA_DE_OTRA_TIENDA => true,
            self::ACCOUNTING_CUENTA_BANCARIA_APAGADA => true,
            self::ACCOUNTING_CUENTA_BANCARIA_SIN_CUENTA_CONTABLE => true,
            self::ACCOUNTING_PAGO_EFECTIVO_DESDE_BANCO => true,
            self::ACCOUNTING_PAGO_BANCO_SIN_CUENTA => true,
            self::ACCOUNTING_TIPO_PAGO_INEXISTENTE => true,

            self::ACCOUNTING_DIAGNOSTICO_TIPO_ASIENTO_INACTIVO => true,
            self::ACCOUNTING_DIAGNOSTICO_ASIENTO_SIN_LINEAS => true,
            self::ACCOUNTING_DIAGNOSTICO_LINEA_SIN_CUENTA => true,
            self::ACCOUNTING_DIAGNOSTICO_LINEA_IMPORTE_NEGATIVO => true,
            self::ACCOUNTING_DIAGNOSTICO_LINEA_DEBE_Y_HABER => true,
            self::ACCOUNTING_DIAGNOSTICO_LINEA_SIN_IMPORTE => true,
            self::ACCOUNTING_DIAGNOSTICO_ASIENTO_DESCUADRADO => true,
            self::ACCOUNTING_DIAGNOSTICO_IMPORTE_ASIENTO_NO_TEXTO => true,
            self::ACCOUNTING_DIAGNOSTICO_IMPORTE_ASIENTO_NO_NUMERO => true,
            self::ACCOUNTING_DIAGNOSTICO_IMPORTE_CAJA_NO_TEXTO => true,
            self::ACCOUNTING_DIAGNOSTICO_SALDO_STOCK_CERO_CON_VALOR => true,
            self::ACCOUNTING_DIAGNOSTICO_CUENTA_EFECTIVO_SIN_VINCULO => true,
            self::ACCOUNTING_DIAGNOSTICO_CORRECCION_SIN_MOTIVO => true,
            self::ACCOUNTING_DIAGNOSTICO_ASIENTO_ABIERTA_CONTRAPARTIDAS => true,
            self::ACCOUNTING_DIAGNOSTICO_ASIENTO_ABIERTA_SIN_FAMILIA => true,
            self::ACCOUNTING_DIAGNOSTICO_FAMILIA_SIN_HECHO => true,
            self::ACCOUNTING_DIAGNOSTICO_FAMILIA_SIN_AJUSTE => true,
            self::ACCOUNTING_DIAGNOSTICO_FECHA_SALDO_INVALIDA => true,
            self::ACCOUNTING_DIAGNOSTICO_ASIENTO_ABIERTA_SIN_CUENTA => true,
            self::ACCOUNTING_DIAGNOSTICO_TIENDA_SIN_CUENTA_DEL_ROL => true,
            self::ACCOUNTING_DIAGNOSTICO_FAMILIA_DE_APERTURA_DESCONOCIDA => true,

            self::CREDITO_IMPORTE_NO_NUMERO => true,
            self::CREDITO_IMPORTE_COBRO_NO_NUMERO => true,
            self::CREDITO_CUOTA_YA_COBRADA => true,
            self::CREDITO_PLAN_CANCELADO => true,
            self::CREDITO_CUOTA_SIN_IMPORTE_PENDIENTE => true,
            self::CREDITO_CUOTA_INEXISTENTE => true,
            self::CREDITO_VENTA_ANULADA => true,
            self::CREDITO_VENTA_SIN_CLIENTE => true,
            self::CREDITO_VENTA_SIN_IMPORTE_PENDIENTE => true,
            self::CREDITO_VENTA_CON_PLAN_YA => true,
            self::CREDITO_VENTA_INEXISTENTE => true,
            self::CREDITO_TIENDA_SIN_CUENTA_DE_INTERES => true,
            self::CREDITO_PLAN_SIN_CUOTAS => true,
            self::CREDITO_IMPORTE_CUOTA_NO_NUMERO => true,
            self::CREDITO_DIAGNOSTICO_IMPORTE_NO_TEXTO => true,
            self::CREDITO_DIAGNOSTICO_IMPORTE_COBRO_NO_TEXTO => true,
            self::CREDITO_DIAGNOSTICO_IMPORTE_CUOTA_NO_TEXTO => true,

            self::INVENTORY_STOCK_INSUFICIENTE => true,
            self::INVENTORY_LINEA_VENTA_SIN_TRAZA => true,
            self::INVENTORY_DIAGNOSTICO_LOTE_APERTURA_CANTIDAD_NO_POSITIVA => true,
            self::INVENTORY_DIAGNOSTICO_LOTE_APERTURA_VALOR_NEGATIVO => true,
            self::INVENTORY_TRANSFERENCIA_INEXISTENTE => true,
            self::INVENTORY_TRANSFERENCIA_MISMA_TIENDA => true,
            self::INVENTORY_TRANSFERENCIA_SIN_LINEAS => true,
            self::INVENTORY_TRANSFERENCIA_ESTADO_NO_VALIDO => true,
            self::INVENTORY_TRANSFERENCIA_LOTE_INEXISTENTE => true,
            self::INVENTORY_TRANSFERENCIA_LOTE_DE_OTRO_PRODUCTO => true,
            self::INVENTORY_TRANSFERENCIA_LOTE_DE_OTRA_TIENDA => true,
            self::INVENTORY_TRANSFERENCIA_LOTE_SIN_STOCK => true,
            self::INVENTORY_TRANSFERENCIA_PRODUCTO_FUERA_DE_ORIGEN => true,
            self::INVENTORY_TRANSFERENCIA_LINEA_CANTIDAD_NO_POSITIVA => true,
            self::INVENTORY_TRANSFERENCIA_LINEA_SIN_PRODUCTO => true,
            self::INVENTORY_TRANSFERENCIA_LINEA_SIN_LOTE => true,
            self::INVENTORY_TRANSFERENCIA_CANCELACION_SIN_MOTIVO => true,
            self::INVENTORY_TRANSFERENCIA_DEVOLUCION_SIN_MOTIVO => true,
            self::INVENTORY_TRANSFERENCIA_LINEA_SIN_TRAZA => true,

            self::PURCHASING_LINEA_DESCUENTO_MAYOR_QUE_IMPORTE => true,
            self::PURCHASING_IMPORTE_COMPRA_NO_POSITIVO => true,
            self::PURCHASING_ANULACION_COMPRA_SIN_MOTIVO => true,
            self::PURCHASING_COMPRA_INEXISTENTE => true,
            self::PURCHASING_COMPRA_YA_ANULADA => true,
            self::PURCHASING_COMPRA_ANULADA_SIN_MERCADERIA => true,
            self::PURCHASING_DEVOLUCION_SIN_LINEAS => true,
            self::PURCHASING_CANTIDAD_DEVUELTA_NO_POSITIVA => true,
            self::PURCHASING_LINEA_DE_OTRA_COMPRA => true,
            self::PURCHASING_LINEA_SIN_LOTE => true,
            self::PURCHASING_LINEA_FUERA_DE_ALMACEN => true,
            self::PURCHASING_COMPRA_SIN_LINEAS => true,
            self::PURCHASING_LINEA_SIN_PRODUCTO => true,
            self::PURCHASING_LINEA_CANTIDAD_NO_POSITIVA => true,
            self::PURCHASING_LINEA_PRECIO_NEGATIVO => true,
            self::PURCHASING_LINEA_DESCUENTO_NEGATIVO => true,
            self::PURCHASING_PRODUCTO_FUERA_DE_TIENDA => true,
            self::PURCHASING_LINEA_REVERSION_SIN_LOTE => true,
            self::PURCHASING_LINEA_YA_VENDIDA => true,
            self::PURCHASING_PROVEEDOR_SIN_NOMBRE => true,
            self::PURCHASING_PROVEEDOR_FUERA_DE_TIENDA => true,

            self::REPORTS_PERIODO_INVERTIDO => true,
            self::REPORTS_FECHA_INVALIDA => true,

            self::SALES_VENTA_SIN_TOTALES => true,
            self::SALES_DEVOLUCION_SIN_LINEAS => true,
            self::SALES_VENTA_INEXISTENTE => true,
            self::SALES_VENTA_DE_OTRA_TIENDA => true,
            self::SALES_VENTA_ANULADA => true,
            self::SALES_CANTIDAD_DEVUELTA_NO_POSITIVA => true,
            self::SALES_LINEA_DE_OTRA_VENTA => true,
            self::SALES_LINEA_SIN_DISPONIBLE => true,

            self::STORES_CODIGO_REPETIDO => true,
            self::STORES_CODIGO_DE_DEMOSTRACION => true,
            self::STORES_PAIS_SIN_PERFIL_VIGENTE => true,

            self::ENROLLMENT_NAME_EMPTY => true,
            self::ENROLLMENT_NAME_TOO_LONG => true,
            self::ENROLLMENT_EMAIL_INVALID => true,
            self::ENROLLMENT_EMAIL_TOO_LONG => true,
            self::ENROLLMENT_EMAIL_TAKEN => true,
            self::ENROLLMENT_REQUEST_NOT_FOUND => true,
            self::ENROLLMENT_ALREADY_DECIDED => true,
            self::ENROLLMENT_EXPIRED => true,
            self::ENROLLMENT_WITHOUT_ROLE => true,
            self::ENROLLMENT_WITHOUT_SCOPE => true,
            self::ENROLLMENT_REJECTION_WITHOUT_REASON => true,

            self::DELIVERY_DIAGNOSTICO_ACUSE_INEXISTENTE => true,
            self::DELIVERY_DIAGNOSTICO_ACUSE_NO_ESCRITO => true,

            self::PERSONAS_ROL_NO_EXISTE => true,
            self::PERSONAS_TIENDA_NO_DISPONIBLE => true,
            self::PERSONAS_TIENDA_FUERA_DEL_AMBITO => true,

            // Los DIAGNOSTICOS del CORTE con el legacy (F3-36): la carga del
            // catalogo la hace el mantenedor, desde la consola.
            self::CUTOVER_DIAGNOSTICO_CATALOGO_CODIGO_FALTANTE => true,
            self::CUTOVER_DIAGNOSTICO_CATALOGO_IMPORTE_INVALIDO => true,
            self::CUTOVER_DIAGNOSTICO_CATALOGO_CLASIFICACION_DESCONOCIDA => true,
        ];
    }
}
