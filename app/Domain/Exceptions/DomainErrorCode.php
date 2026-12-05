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

    public const FISCAL_DIAGNOSTICO_ACUSE_INEXISTENTE = 'domain.fiscal.diagnostico.acuse_inexistente';

    public const FISCAL_DIAGNOSTICO_ACUSE_NO_ESCRITO = 'domain.fiscal.diagnostico.acuse_no_escrito';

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
            self::FISCAL_DIAGNOSTICO_ACUSE_INEXISTENTE => true,
            self::FISCAL_DIAGNOSTICO_ACUSE_NO_ESCRITO => true,
            self::FISCAL_DIAGNOSTICO_DOCUMENTO_INEXISTENTE => true,
            self::FISCAL_DIAGNOSTICO_SIN_EMISION_EN_CURSO => true,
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
            self::FISCAL_DIAGNOSTICO_ACUSE_INEXISTENTE => true,
            self::FISCAL_DIAGNOSTICO_ACUSE_NO_ESCRITO => true,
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
        ];
    }
}
