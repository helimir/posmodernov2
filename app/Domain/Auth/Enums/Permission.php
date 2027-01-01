<?php

namespace App\Domain\Auth\Enums;

/**
 * El CATALOGO de permisos: el conjunto CERRADO de lo que la aplicacion
 * protege.
 *
 * REGLA que fija este enum: *un permiso que no esta aqui no existe, y un
 * permiso que esta aqui existe para todos*. El catalogo es la UNICA fuente:
 * el sembrador siembra desde aqui, la UI pregunta aqui y el middleware exige
 * aqui. Ningun slug se escribe a mano en dos sitios.
 *
 * DE DONDE SALE EL CATALOGO: de las RUTAS QUE EXISTEN. Cada pantalla y cada
 * escritura real del v2 tiene su permiso, y nada mas. No es la matriz del
 * legacy (unos 190 slugs, con typos y con huerfanos): es la de este sistema,
 * que tiene menos pantallas y mas exactas.
 *
 * LA FORMA del slug es `{modulo}.{accion}`: el modulo dice DE QUE va el
 * permiso y la accion dice QUE se puede hacer con el. Las dos columnas de la
 * tabla `permissions` (`module` y `action`) salen de aqui, y no se escriben a
 * mano en el sembrador.
 *
 * Y LOS NOMBRES SIGUEN LA CONVENCION DEL LEGACY donde se puede, para que el
 * negocio los reconozca: se leen, se crean, se actualizan y se borran. Los
 * typos del legacy (`crate_category`, `updadte_pmethod_status`) y sus
 * huerfanos (`read_banner`, `sms_setting`, `read_holding_order`) NO se
 * copian: un permiso que el sistema no tiene no se inventa.
 */
enum Permission: string
{
    /** Ver el panel de inicio. */
    case DashboardRead = 'dashboard.read';

    /** Abrir la pantalla de la caja y buscar en ella. */
    case PosAccess = 'pos.access';

    /** Pedir el presupuesto de una venta sin cobrarla. */
    case PosBudget = 'pos.budget';

    /**
     * APARTAR un pedido en espera: guardar el carrito para recuperarlo depois.
     *
     * Y ESTE PERMISO ES DISTINTO DE `sales.create` A PROPOSITO: *apartar no
     * es cobrar*. Apartar no escribe una venta, no consume stock y no mueve
     * la caja: es un ACTO DEL MOSTRADOR (el cliente se va un momento y el
     * carrito se queda guardado), y cobra es un ACTO DE LA VENTA. El mismo
     * criterio con el que la F3-03 separo `sales.void_request` de
     * `sales.void`.
     *
     * Y QUIEN PUEDE COBRAR PUEDE APARTAR: el cajero tiene los dos, en la
     * matriz de roles por defecto.
     */
    case PosHolding = 'pos.holding';

    /**
     * VER las cotizaciones: el documento que se le ofrece al cliente.
     *
     * Y LA COTIZACION NO ES UN PEDIDO EN ESPERA: el pedido en espera es el
     * CARRITO del cajero (sin numero y con cliente opcional), y la cotizacion
     * es un DOCUMENTO para el cliente (con numero, con cliente y con fecha de
     * validez). Son dos cosas, y por eso dos permisos.
     */
    case QuotationRead = 'quotation.read';

    /**
     * CREAR una cotizacion: la oferta que se le lleva el cliente.
     *
     * Y ESTE PERMISO ES DISTINTO DE `sales.create` A PROPOSITO: *cotizar no
     * es vender*. Una cotizacion no escribe una venta, no consume stock y no
     * mueve la caja: es un ACTO DEL MOSTRADOR (el cliente se lleva una
     * oferta), y cobrar es un ACTO DE LA VENTA. El mismo criterio con el que
     * se separo `pos.holding` de `sales.create`.
     *
     * Y CONVERTIR una cotizacion NO ES ESTE PERMISO: convertila es COBRAR,
     * y por eso exige `sales.create` (una cotizacion convertida ES una
     * venta).
     */
    case QuotationCreate = 'quotation.create';

    /**
     * CANCELAR una cotizacion: cerrar la oferta, con su motivo.
     *
     * Y ESTE PERMISO ES DISTINTO DE `quotation.create` A PROPOSITO: *cotizar
     * no es cancelar*. Una cotizacion es un COMPROMISO con el cliente (su
     * numero, su precio y su fecha de validez), y cerrarla es una
     * CORRECCION de supervision: el mismo criterio con el que la F3-03 separo
     * `sales.void_request` de `sales.void`, y con el que el modulo de
     * contabilidad separa `expense.create` de `expense.cancel`.
     *
     * Y UNA COTIZACION EMITIDA NO SE CAMBIA: se cancela y se emite otra. Un
     * hecho corregido es OTRO hecho.
     */
    case QuotationCancel = 'quotation.cancel';

    /**
     * IMPRIMIR una cotizacion: sacarla en papel, para el cliente.
     *
     * Y ESTE PERMISO ES DISTINTO DE `quotation.read` A PROPOSITO: *ver la
     * cotizacion no es sacarla de la tienda*. Mirar una pantalla es mirar una
     * pantalla; imprimir es un ACTO, y lo que sale de la tienda lo lleva
     * alguien.
     */
    case QuotationPrint = 'quotation.print';

    /**
     * VER los PEDIDOS: el compromiso comercial del cliente.
     *
     * Y EL PEDIDO NO ES UNA COTIZACION ni un pedido en espera: el pedido es un
     * DOCUMENTO con su numero y su maquina de estados (ADR-0007), y por eso
     * tiene su propio permiso.
     */
    case OrderRead = 'order.read';

    /**
     * RECIBIR un pedido: registrar lo que el cliente pidio.
     *
     * Y ESTE PERMISO ES DISTINTO DE `sales.create` A PROPOSITO: *pedir no es
     * cobrar*. Un pedido no escribe una venta, no consume stock y no mueve la
     * caja: es un ACTO DEL MOSTRADOR (el cliente pide esto, a este precio), y
     * cobrar es un ACTO DE LA VENTA. El mismo criterio con el que se separo
     * `pos.holding` de `sales.create`, y con el que se separo `quotation.create`
     * de `sales.create`.
     */
    case OrderCreate = 'order.create';

    /**
     * CONFIRMAR un pedido: el negocio se compra el compromiso.
     *
     * Y ESTE PERMISO ES DISTINTO DE `order.create` A PROPOSITO: *recibir no es
     * confirmar*. Quien recibe el pedido en el mostrador no es quien decide si
     * el negocio se lo compra, y un compromiso sin confirmar es una intencion
     * que no se cobra. Es el mismo criterio con el que la F3-71-a separo
     * `user.create` de `user.update`.
     */
    case OrderConfirm = 'order.confirm';

    /**
     * CANCELAR un pedido: cerrar el compromiso, con su motivo.
     *
     * Y ESTE PERMISO ES DISTINTO DE `order.create` A PROPOSITO: *quien recibe
     * el pedido NO lo cancela*. El pedido se marca, no se borra, y cancelar sin
     * motivo de quien lo recibio seria una cancelacion que nadie puede
     * defender despues. Es el mismo criterio con el que se separo
     * `purchase.create` de `purchase.cancel`.
     */
    case OrderCancel = 'order.cancel';

    /**
     * VER los PRESTAMOS: el credito que la tienda concede y lo que queda de el.
     *
     * Y EL BACKOFFICE DEL PRESTAMO es una pantalla de GESTION, y por eso
     * tiene SU permiso (`loan.read`) y no el de la caja: ver los prestamos no
     * es dar el dinero ni cobrarlo.
     */
    case LoanRead = 'loan.read';

    /**
     * CONCEDER un prestamo: el credito que la tienda le concede al cliente.
     *
     * Y ESTE PERMISO ES DISTINTO DE `loan.activate` A PROPOSITO: *acordar no
     * es dar el dinero*. Acordar el prestamo es un ACTO DEL MOSTRADOR (quien
     * lo habla con el cliente), y dar el dinero es un ACTO DE LA CAJA (quien
     * entrega el efectivo). Y DISTINTO DE `loan.collect`: cobrar es otra
     * operacion del dia, y quien cobra no es quien lo concedio.
     */
    case LoanCreate = 'loan.create';

    /**
     * DAR EL DINERO de un prestamo: el efectivo sale de la caja.
     *
     * Y ES UN ACTO APARTE: el prestamo se acuerda en un momento y el dinero se
     * entrega en otro, y el dinero que sale de la caja es un hecho que la
     * tienda tiene que poder defender (quien lo dio, cuando y a quien).
     */
    case LoanActivate = 'loan.activate';

    /**
     * COBRAR un prestamo: el dinero entra en la caja.
     *
     * Y ES UN ACTO APARTE: cobrar es RECOGER el dinero, y es una operacion
     * del dia a dia (como el cobro del credito del cliente y el de una cuota).
     */
    case LoanCollect = 'loan.collect';

    /**
     * CANCELAR un prestamo: cerrar el papel antes de que el dinero salga.
     *
     * Y ES UN ACTO APARTE: quien concede el prestamo NO lo cancela, y el
     * mismo criterio que con `order.cancel`, `expense.cancel` y
     * `purchase.cancel`.
     */
    case LoanCancel = 'loan.cancel';

    // -----------------------------------------------------------------------
    // `sms.*`: el SMS.
    //
    // Y LA REGLA DE ESTE BLOQUE: el modulo del SMS tiene su propia puerta, y
    // la de la TIENDA no la sustituye (un SMS no es una venta). Y VER el
    // catalogo de transportes no es ENCENDER uno: quien mira, mira.
    // -----------------------------------------------------------------------

    /**
     * VER el catalogo de TRANSPORTES del SMS: los que hay, los que estan
     * encendidos y si sus credenciales estan puestas.
     *
     * Y NO ES ENCENDER UNO: el interruptor de un transporte es una decision
     * del que administra el canal, y no del que mira.
     */
    case SmsRead = 'sms.read';

    /**
     * ENCENDER O APAGAR un transporte del SMS: el interruptor del canal.
     *
     * Y DISTINTO DE `sms.send` A PROPOSITO: mandar un SMS es una operacion
     * del dia, y encender el canal que la manda es una decision del canal.
     */
    case SmsUpdate = 'sms.update';

    /**
     * MANDAR un SMS a un cliente: componer el texto y encolarlo.
     *
     * Y DISTINTO DE `sms.update` A PROPOSITO: encender el canal que manda es
     * una decision del canal, y mandar un mensaje es una operacion del dia.
     * Y DISTINTO DE `sales.create`: un SMS no es una venta (no hay factura, ni
     * documento fiscal, ni stock, ni se toca la caja).
     */
    case SmsSend = 'sms.send';

    /**
     * VER la BITACORA de los pagos: lo que la tienda cobro y lo que pago.
     *
     * Y ES UNA CONSULTA, no una escritura: la bitacora es un hecho ✗, y nadie
     * la cambia ✗.
     */
    case PaymentRead = 'payments.read';

    /** Ver las ventas y el detalle de una venta. */
    case SalesRead = 'sales.read';

    /** Cobrar: crear una venta. */
    case SalesCreate = 'sales.create';

    /** Reintentar la emision fiscal de una venta. */
    case SalesFiscalRetry = 'sales.fiscal_retry';

    /** Anular una venta: la deja sin efecto con una nota de credito. */
    case SalesVoid = 'sales.void';

    /**
     * PEDIR la anulacion de una venta.
     *
     * Y ESTE PERMISO ES DISTINTO DE `sales.void` A PROPOSITO: quien pide la
     * anulacion NO la ejecuta. El cajero hizo la venta y no la deshace:
     * deja la peticion con su motivo, y quien tiene `sales.void` la lleva a
     * cabo. Anular sin motivo de quien pidio seria una anulacion que nadie
     * puede defender despues.
     */
    case SalesVoidRequest = 'sales.void_request';

    /** Ver el comprobante fiscal de una venta. */
    case ReceiptRead = 'receipt.read';

    /** Encolar el comprobante para imprimirlo. */
    case ReceiptPrint = 'receipt.print';

    /**
     * ENTREGAR el comprobante al cliente: el correo o su reenvio.
     *
     * Y ESTE PERMISO ES DISTINTO DE `receipt.read` A PROPOSITO: *ver el
     * comprobante no es enviarlo*. Quien puede abrir el comprobante no puede,
     * por el hecho de abrirlo, mandarlo por correo a un cliente: entregar es
     * un ACTO (sale del sistema hacia el cliente), y verlo es mirar una
     * pantalla.
     */
    case ReceiptDeliver = 'receipt.deliver';

    /** Ver la caja del dia. */
    case CashDayRead = 'cash_day.read';

    /** Abrir la caja del dia. */
    case CashDayOpen = 'cash_day.open';

    /** Cerrar la caja del dia. */
    case CashDayClose = 'cash_day.close';

    /** Reabrir un dia cerrado: deshacer un cierre sellado. */
    case CashDayReopen = 'cash_day.reopen';

    /** Imprimir el Z: el cierre de caja, en papel y en la impresora. */
    case CashDayPrint = 'cash_day.print';

    /** Ver los clientes y su credito. */
    case CustomerRead = 'customer.read';

    /** Dar de alta un cliente. */
    case CustomerCreate = 'customer.create';

    /** Editar un cliente. */
    case CustomerUpdate = 'customer.update';

    /** Cobrar el credito de un cliente. */
    case CustomerPayment = 'customer.payment';

    /** Ver el catalogo de productos y el precio de la tienda. */
    case CatalogRead = 'catalog.read';

    /** Dar de alta un producto. */
    case CatalogCreate = 'catalog.create';

    /** Editar un producto. */
    case CatalogUpdate = 'catalog.update';

    /** Poner el precio de un producto en una tienda. */
    case CatalogPrice = 'catalog.price';

    /**
     * VER el CATALOGO MAESTRO: las categorias, las marcas, las unidades y las
     * cajas, con su estado.
     *
     * Y ESTE PERMISO ES PROPIO, Y NO `catalog.read` A PROPOSITO: *el catalogo
     * maestro y el catalogo de productos son dos COSAS*. El `catalog.read` es
     * el CRUD de productos (su ficha, su precio y su categoria), y el catalogo
     * maestro son los cuatro selectores que el negocio tiene que administrar.
     * Ver los productos NO da los maestros, y ver los maestros NO da los
     * productos: son dos puertas, y por eso dos permisos.
     */
    case TaxonomyRead = 'taxonomy.read';

    /**
     * DAR DE ALTA un maestro del catalogo: su codigo y su nombre.
     *
     * Y ESTE PERMISO ES DISTINTO DE `taxonomy.update` A PROPOSITO: *instalar
     * un maestro no es supervisarlo*. Instalar es poner en el negocio una
     * categoria, una marca, una unidad o una caja; supervisar es cambiarle el
     * nombre o apagarlo. Son dos actos distintos, con dos firmas distintas, y
     * el mismo criterio con el que la F3-71-a separo `user.create` de
     * `user.update` y la F3-71-b separo `store.create` de `store.update`.
     */
    case TaxonomyCreate = 'taxonomy.create';

    /**
     * CAMBIAR un maestro que ya existe: su nombre, su padre y su estado
     * (apagarlo y encenderlo).
     *
     * Y EL CODIGO NO SE EDITA: es la clave natural (lo declara el dominio),
     * y un codigo que se mueve deja la historia apuntando a otra cosa.
     */
    case TaxonomyUpdate = 'taxonomy.update';

    /** VER la numeracion: las alicuotas, las formas de pago y las monedas. */
    case NumerationRead = 'numeration.read';

    /** ANADIR una moneda de mas (un maestro nuevo). */
    case NumerationCreate = 'numeration.create';

    /** CAMBIAR el estado de un medio de pago EN UNA TIENDA (supervisar). */
    case NumerationUpdate = 'numeration.update';

    /**
     * CONFIRMAR una tasa: CERTIFICAR UN HECHO CONTABLE (quien la confirma,
     * cuando y con que fuente).
     *
     * Y ESTE PERMISO ES APARTE A PROPOSITO: confirmar una tasa no es instalar
     * ni supervisar, y el mismo criterio con el que la F3-71-a separo
     * `user.create` de `user.update`.
     */
    case NumerationConfirm = 'numeration.confirm';    /** Ver el plan de cuentas de la tienda. */
    case AccountingRead = 'accounting.read';

    /** Dar de alta una cuenta del catalogo. */
    case AccountingCreate = 'accounting.create';

    /** Cambiar el estado o el rol de una cuenta. */
    case AccountingUpdate = 'accounting.update';

    /** Borrar una cuenta del catalogo. */
    case AccountingDelete = 'accounting.delete';

    /** Ver los gastos de la tienda y sus asientos. */
    case ExpenseRead = 'expense.read';

    /** Registrar un gasto: el gasto nace en `expenses` y su asiento se deriva. */
    case ExpenseCreate = 'expense.create';

    /**
     * Anular un gasto.
     *
     * Y ESTE PERMISO ES DISTINTO DE `expense.create` A PROPOSITO: quien
     * registra el gasto NO lo anula. El gasto se marca, no se borra, y anular
     * sin motivo de quien lo registro seria una anulacion que nadie puede
     * defender despues. Anula quien puede deshacer: el contador.
     */
    case ExpenseCancel = 'expense.cancel';

    /** Ver los ingresos de la tienda y sus asientos. */
    case IncomeRead = 'income.read';

    /** Registrar un ingreso que no viene de una venta. */
    case IncomeCreate = 'income.create';

    /** Anular un ingreso: marcarlo, con su motivo. */
    case IncomeCancel = 'income.cancel';

    /** Ver los movimientos bancarios de la tienda. */
    case BankingRead = 'banking.read';

    /** Registrar un movimiento bancario: el dinero que se reparte la treasury. */
    case BankingCreate = 'banking.create';

    /** Ver los reportes. */
    case ReportRead = 'report.read';

    /**
     * EXPORTAR los reportes: sacar los datos del sistema en un fichero.
     *
     * Y ESTE PERMISO ES DISTINTO DE `report.read` A PROPOSITO: *leer un
     * reporte es mirar una pantalla; exportarlo es SACAR los datos*. El
     * archivo se queda en el equipo de quien lo pide, y ahi un nombre de
     * cliente o un importe travelling no vuelve. Quien puede ver el reporte
     * puede mirar la pantalla; quien puede sacarlo es quien responde de
     * ese fichero.
     */
    case ReportExport = 'report.export';

    /** Ver la auditoria de negocio: quien hizo que, y desde donde. */
    case AuditRead = 'audit.read';

    /** Ver los usuarios y sus roles. */
    case UserRead = 'user.read';

    /**
     * DAR DE ALTA a una persona: su nombre, su correo, su clave, su rol y su
     * ambito de tiendas.
     *
     * Y ESTE PERMISO ES DISTINTO DE `user.update` A PROPOSITO: *asignar un rol
     * a quien ya esta es supervisar; dar de alta a una persona es
     * INSTALARLA*. Quien cambia un rol no puede por eso crear personas: son
     * dos actos distintos, con dos firmas distintas. Y el que INSTALA es el
     * superusuario, el mismo criterio con el que la F3-01 dejo la
     * instalacion fiscal (`fiscal.create`) en sus manos.
     */
    case UserCreate = 'user.create';

    /** Cambiar el rol de un usuario. */
    case UserUpdate = 'user.update';

    /** Ver los roles y sus permisos. */
    case RoleRead = 'role.read';

    /** Ver el catalogo de impresoras y los destinos de impresion. */
    case PrintingRead = 'printing.read';

    /** Dar de alta una impresora o un destino de impresion. */
    case PrintingCreate = 'printing.create';

    /** Editar una impresora o un destino de impresion. */
    case PrintingUpdate = 'printing.update';

    /** Probar la conexion de un destino de impresion. */
    case PrintingTest = 'printing.test';

    /** Reimprimir un comprobante que ya salio. */
    case PrintingReprint = 'printing.reprint';

    /** Reintentar un trabajo de impresion que fallo. */
    case PrintingRetry = 'printing.retry';

    /**
     * Ver SUS PROPIOS trabajos de impresion.
     *
     * Y ESTE PERMISO ES DISTINTO DE `printing.read` A PROPOSITO: el cajero
     * tiene que poder mirar SI SU PAPEL SALIO, y eso no le da la configuracion
     * de las impresoras ni la cola de sus compañeros. Es el permiso de SU
     * pantalla, y solo de SU pantalla.
     */
    case PrintingOwn = 'printing.own';

    /** Cambiar los permisos o el ambito de tiendas de un rol. */
    case RoleUpdate = 'role.update';

    /** Ver la configuracion de la tienda. */
    case StoreRead = 'store.read';

    /** Cambiar la configuracion de la tienda. */
    case StoreUpdate = 'store.update';

    /**
     * DAR DE ALTA una tienda: su nombre, su codigo natural, su pais y su
     * inscripcion fiscal.
     *
     * Y ESTE PERMISO ES DISTINTO DE `store.update` A PROPOSITO: *cambiar la
     * configuracion de la tienda ACTIVA es supervisar; INSTALAR una tienda es
     * otra cosa*. Una tienda nueva viene con su reloj, su inscripcion fiscal,
     * su plan de cuentas y su medio de pago en efectivo, y eso lo decide quien
     * administra, no quien esta en el mostrador. Y el que INSTALA es el
     * superusuario, el mismo criterio con el que la F3-71-a dejo `user.create`
     * en sus manos.
     */
    case StoreCreate = 'store.create';

    /**
     * ELEGIR la TIENDA ACTIVA: la tienda donde se opera.
     *
     * Y ESTE PERMISO ES DISTINTO DE `store.update` A PROPOSITO: cambiar la
     * CONFIGURACION de una tienda es de quien administra, y elegir la tienda
     * donde se esta cobrando es de quien esta en el mostrador. Un cajero con
     * dos tiendas tiene que poder cambiar de tienda sin poder cambiarle el
     * reloj ni sus umbrales a ninguna de las dos.
     */
    case StoreSelect = 'store.select';

    /** Ver la administracion fiscal: las series, los perfiles y los proveedores. */
    case FiscalRead = 'fiscal.read';

    /** Dar de alta una serie, un perfil o un proveedor fiscal. */
    case FiscalCreate = 'fiscal.create';

    /** Editar una serie, un perfil o un proveedor fiscal. */
    case FiscalUpdate = 'fiscal.update';

    /**
     * Ver la CONTINGENCIA EN PAPEL: los talonarios de la tienda y su estado.
     */
    case ContingencyRead = 'contingency.read';

    /**
     * ABRIR un talonario de contingencia.
     *
     * Y ESTE PERMISO ES DISTINTO DE `contingency.register` A PROPOSITO: abrir
     * el talonario es EMPEZAR el papel, y registrar los documentos fisicos
     * usados es DECIR QUE SE USO. Son dos momentos distintos, con dos
     * firmas distintas, y quien abre el papel no es quien declara al final
     * cuanto se gasto.
     */
    case ContingencyOpen = 'contingency.open';

    /**
     * REGISTRAR los documentos fisicos usados en el talonario.
     */
    case ContingencyRegister = 'contingency.register';

    /**
     * REMITIR los PDF del talonario: al dia siguiente, y una sola vez.
     *
     * Y ESTE PERMISO ES DISTINTO DE `contingency.register` A PROPOSITO: quien
     * declara lo que se uso NO es quien responde de la remision. La remision
     * es el ACTO FISCAL (sale del sistema hacia la imprenta o la autoridad),
     * y de eso responde el contador.
     */
    case ContingencyRemit = 'contingency.remit';

    /**
     * Imprimir la hoja del talonario: y reimprimirla deja constancia.
     */
    case ContingencyPrint = 'contingency.print';

    /** Ver las compras de la tienda, sus lotes y su asiento. */
    case PurchaseRead = 'purchase.read';

    /**
     * Registrar una compra: la mercaderia entra con sus lotes.
     *
     * Y ESTE PERMISO ES DISTINTO DE `purchase.cancel` A PROPOSITO: quien
     * registra la compra NO la anula. La compra se marca, no se borra, y
     * anular sin motivo de quien la registro seria una anulacion que nadie
     * puede defender despues.
     */
    case PurchaseCreate = 'purchase.create';

    /** Anular una compra: marcarla, con su motivo. */
    case PurchaseCancel = 'purchase.cancel';

    /** Devolver mercaderia al proveedor: la compra que vuelve. */
    case PurchaseReturn = 'purchase.return';

    /** Ver los proveedores de la tienda y su saldo. */
    case SupplierRead = 'supplier.read';

    /** Dar de alta un proveedor. */
    case SupplierCreate = 'supplier.create';

    /** Ver las devoluciones de mercaderia a los clientes. */
    case SaleReturnRead = 'sale_return.read';

    /** Registrar una devolucion de mercaderia: la que repone el lote exacto. */
    case SaleReturnCreate = 'sale_return.create';

    /** Ver los planes de cuotas y el estado de cada cuota. */
    case InstallmentRead = 'installment.read';

    /**
     * Acordar el plan de cuotas de una venta a credito.
     *
     * Y ESTE PERMISO ES DISTINTO DE `installment.collect` A PROPOSITO: acordar
     * el plan es DECIDIR como se paga, y cobrar la cuota es RECOGER el dinero.
     */
    case InstallmentCreate = 'installment.create';

    /**
     * Cobrar una cuota: el dinero entra a la caja y la cuota se marca.
     *
     * Y ESTE PERMISO ES DISTINTO DE `customer.payment` A PROPOSITO: el cobro de
     * una cuota es un cobro MAS (ademas del cobro suelto del cliente), y el
     * que cobra una cuota toca el PLAN y el CALENDARIO, que son cosas que el
     * cobro suelto no toca.
     */
    case InstallmentCollect = 'installment.collect';

    /**
     * VER las tarjetas de regalo de la tienda: su numero, su saldo y su
     * libro.
     */
    case GiftCardRead = 'gift_card.read';

    /**
     * VENDER una tarjeta de regalo y RECARGARLA.
     *
     * Y LAS DOS COSAS EN UN MISMO PERMISO, y el motivo es que las dos son la
     * MISMA cosa: *poner valor en una tarjeta*. Venderla es emitirla con un
     * valor concedido, y recargarla es emitirle mas valor. Las dos meten
     * dinero en la caja y las dos suben el pasivo de la tienda.
     */
    case GiftCardSell = 'gift_card.sell';

    /**
     * PAGAR con una tarjeta de regalo.
     *
     * Y ESTE PERMISO ES DISTINTO DE `gift_card.sell` A PROPOSITO: *vender una
     * tarjeta es poner valor en el pasivo de la tienda; pagar con ella es
     * extinguir ese pasivo*. Quien vende el valor no tiene por que poder
     * gastarlo, y quien lo gasta no tiene por que poder crear valores.
     */
    case GiftCardUse = 'gift_card.use';

    /**
     * VER las CAMPANAS de tarjetas: el lote declarado, su seguimiento y la
     * hoja de codigos que se imprime.
     *
     * Y ESTE PERMISO ESTA PARTIDO, y el motivo es el que la F3-38 dejo
     * escrito: *con un permiso solo, el contador no ve las campanas*. Quien
     * declara un lote es quien lo sigue, y quien lo supervisa solo necesita
     * VERLO: son dos actos distintos, con dos firmas distintas, y el mismo
     * criterio con el que la F3-37 partio el de las cotizaciones (`read`,
     * `create`, `cancel`, `print`).
     */
    case GiftCardCampaignRead = 'gift_card.campaign.read';

    /**
     * DECLARAR una campana: decidir el lote (cuantas tarjetas, el saldo que
     * concede, la caducidad y la categoria donde se carga su promocion).
     *
     * Y ESTE PERMISO ES DISTINTO DE `gift_card.sell` A PROPOSITO: *vender una
     * tarjeta es un ACTO del mostrador (poner valor en una tarjeta concreta);
     * declarar una campana es DECIDIR un lote*. Una campana es una decision de
     * negocio con un coste (la promocion que se carga en la contabilidad), y
     * ese coste lo declara quien administra, no quien esta en el mostrador.
     *
     * Y LA VENTA DE UNA TARJETA DE CAMPANA NO ES ESTE PERMISO: es la venta de
     * la tarjeta, y por eso sigue siendo `gift_card.sell`.
     */
    case GiftCardCampaignDeclare = 'gift_card.campaign.declare';

    /**
     * VER las transferencias entre almacenes: la lista y la ficha.
     *
     * Y ES UN PERMISO PROPIO, y no el de las compras: una transferencia NO es
     * una compra (no genera deuda ni compra mercaderia: mueve el mismo
     * inventario de un almacen a otro), asi que el permiso de las compras no
     * puede abrir su puerta.
     */
    case TransferRead = 'transfer.read';

    /**
     * MOVER el stock entre almacenes: declarar la transferencia, confirmar
     * el despacho y recibir la mercaderia.
     *
     * Y SON LAS TRES COSAS porque son UN MOVIMIENTO en tres momentos: lo que
     * se declara, lo que sale y lo que llega. Declarar sin confirmar no
     * mueve nada, y confirmar sin recibir deja el stock en el camino.
     */
    case TransferCreate = 'transfer.create';

    /**
     * El MODULO del permiso: la parte del slug antes del punto.
     *
     * Es la columna `permissions.module`, y sale del propio slug: el modulo
     * no se escribe en dos sitios.
     */
    public function module(): string
    {
        $partes = explode('.', $this->value, 2);

        return $partes[0];
    }

    /**
     * La ACCION del permiso: la parte del slug despues del punto.
     *
     * Es la columna `permissions.action`, y sale del propio slug.
     */
    public function action(): string
    {
        $partes = explode('.', $this->value, 2);

        return $partes[1] ?? '';
    }

    /**
     * La ETIQUETA del permiso: el texto que ve la persona.
     *
     * Es el `permissions.label`, y esta en ingles porque es texto de la
     * interfaz.
     */
    public function label(): string
    {
        return match ($this) {
            self::DashboardRead => 'View the dashboard',
            self::PosAccess => 'Use the till',
            self::PosBudget => 'Quote a sale',
            self::PosHolding => 'Hold an order at the counter',
            self::QuotationRead => 'View the quotations',
            self::QuotationCreate => 'Quote a sale to the customer',
            self::QuotationCancel => 'Cancel a quotation',
            self::QuotationPrint => 'Print quotations',
            self::OrderRead => 'View the orders',
            self::OrderCreate => 'Record the orders of the customers',
            self::OrderConfirm => 'Confirm the orders',
            self::OrderCancel => 'Cancel the orders',
            self::LoanRead => 'View the loans',
            self::LoanCreate => 'Grant a loan to a customer',
            self::LoanActivate => 'Give the money of a loan',
            self::LoanCollect => 'Collect a loan',
            self::LoanCancel => 'Cancel a loan',
            self::SmsRead => 'View the SMS transports',
            self::SmsUpdate => 'Turn an SMS transport on or off',
            self::SmsSend => 'Send an SMS to a customer',
            self::PaymentRead => 'View the ledger of the payments',
            self::SalesRead => 'View sales',
            self::SalesCreate => 'Charge a sale',
            self::SalesFiscalRetry => 'Retry the fiscal issuance',
            self::SalesVoid => 'Void a sale',
            self::SalesVoidRequest => 'Request the void of a sale',
            self::ReceiptRead => 'View receipts',
            self::ReceiptPrint => 'Print receipts',
            self::ReceiptDeliver => 'Deliver the receipt to the customer',
            self::CashDayRead => 'View the cash day',
            self::CashDayOpen => 'Open the cash day',
            self::CashDayClose => 'Close the cash day',
            self::CashDayReopen => 'Reopen a closed cash day',
            self::CashDayPrint => 'Print the closing report (Z)',
            self::CustomerRead => 'View customers',
            self::CustomerCreate => 'Create customers',
            self::CustomerUpdate => 'Update customers',
            self::CustomerPayment => 'Collect customer credit',
            self::CatalogRead => 'View the catalog',
            self::CatalogCreate => 'Create products',
            self::CatalogUpdate => 'Update products',
            self::CatalogPrice => 'Set product prices',
            self::TaxonomyRead => 'View the catalogue masters',
            self::TaxonomyCreate => 'Create catalogue masters',
            self::TaxonomyUpdate => 'Update catalogue masters',
            self::NumerationRead => 'View the numbering',
            self::NumerationCreate => 'Create currencies',
            self::NumerationUpdate => 'Update payment methods',
            self::NumerationConfirm => 'Confirm tax rates',            self::AccountingRead => 'View the chart of accounts',
            self::AccountingCreate => 'Create accounts',
            self::AccountingUpdate => 'Update accounts',
            self::AccountingDelete => 'Delete accounts',
            self::ExpenseRead => 'View expenses',
            self::ExpenseCreate => 'Create expenses',
            self::ExpenseCancel => 'Cancel expenses',
            self::IncomeRead => 'View incomes',
            self::IncomeCreate => 'Create incomes',
            self::IncomeCancel => 'Cancel incomes',
            self::BankingRead => 'View the bank movements',
            self::BankingCreate => 'Register bank movements',
            self::ReportRead => 'View reports',
            self::ReportExport => 'Export the reports',
            self::AuditRead => 'View the business audit trail',
            self::UserRead => 'View users',
            self::UserCreate => 'Create people',
            self::UserUpdate => 'Assign user roles',
            self::RoleRead => 'View roles',
            self::RoleUpdate => 'Update role permissions',
            self::PrintingRead => 'View the printers and the print destinations',
            self::PrintingCreate => 'Create printers and print destinations',
            self::PrintingUpdate => 'Update printers and print destinations',
            self::PrintingTest => 'Test the connection of a print destination',
            self::PrintingReprint => 'Reprint a ticket that already went out',
            self::PrintingRetry => 'Retry a print job that failed',
            self::PrintingOwn => 'View your own print jobs',
            self::StoreRead => 'View the store settings',
            self::StoreUpdate => 'Change the store settings',
            self::StoreCreate => 'Create stores',
            self::StoreSelect => 'Select the active store',
            self::FiscalRead => 'View the fiscal administration',
            self::FiscalCreate => 'Create fiscal series, profiles and providers',
            self::FiscalUpdate => 'Update fiscal series, profiles and providers',
            self::ContingencyRead => 'View the paper contingency',
            self::ContingencyOpen => 'Open a paper contingency form',
            self::ContingencyRegister => 'Register the physical documents used on a contingency form',
            self::ContingencyRemit => 'Remit the PDFs of a contingency form',
            self::ContingencyPrint => 'Print the sheet of a contingency form',
            self::PurchaseRead => 'View the purchases',
            self::PurchaseCreate => 'Register purchases',
            self::PurchaseCancel => 'Cancel purchases',
            self::PurchaseReturn => 'Return merchandise to the supplier',
            self::SupplierRead => 'View the suppliers and their balance',
            self::SupplierCreate => 'Create suppliers',
            self::SaleReturnRead => 'View the merchandise returns',
            self::SaleReturnCreate => 'Register a merchandise return',
            self::InstallmentRead => 'View the installment plans and their quotas',
            self::InstallmentCreate => 'Agree the installment plan of a credit sale',
            self::InstallmentCollect => 'Collect an installment',
            self::GiftCardRead => 'View the gift cards',
            self::GiftCardSell => 'Sell and top up gift cards',
            self::GiftCardUse => 'Charge a sale with a gift card',
            self::GiftCardCampaignRead => 'View the gift card campaigns',
            self::GiftCardCampaignDeclare => 'Declare the gift card campaigns',
            self::TransferRead => 'View the transfers between stores',
            self::TransferCreate => 'Move stock between stores',
        };
    }

    /**
     * TODOS los slugs del catalogo, en orden.
     *
     * @return list<string>
     */
    public static function slugs(): array
    {
        return array_map(
            static fn (self $permiso): string => $permiso->value,
            self::cases(),
        );
    }

    /**
     * Los permisos de un MODULO: los que el modulo agrupa.
     *
     * La pantalla de un rol agrupa los permisos por modulo, y el modulo sale
     * del slug: no hay una lista de modulos escrita a mano.
     *
     * @return list<self>
     */
    public static function delModulo(string $modulo): array
    {
        return array_values(array_filter(
            self::cases(),
            static fn (self $permiso): bool => $permiso->module() === $modulo,
        ));
    }

    /**
     * Los MODULOS del catalogo, en orden y sin repetir.
     *
     * @return list<string>
     */
    public static function modulos(): array
    {
        $modulos = [];

        foreach (self::cases() as $permiso) {
            $modulos[$permiso->module()] = true;
        }

        return array_keys($modulos);
    }
}
