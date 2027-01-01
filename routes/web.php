<?php

use App\Http\Controllers\ActiveStoreController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\BankMovementController;
use App\Http\Controllers\CashCloseController;
use App\Http\Controllers\CashDayController;
use App\Http\Controllers\CatalogController;
use App\Http\Controllers\ChartOfAccountsController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\FiscalIssuanceController;
use App\Http\Controllers\GiftCardCampaignController;
use App\Http\Controllers\GiftCardController;
use App\Http\Controllers\I18nBundleController;
use App\Http\Controllers\IncomeController;
use App\Http\Controllers\LoanController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\PosController;
use App\Http\Controllers\PosHoldingController;
use App\Http\Controllers\PosQuotationController;
use App\Http\Controllers\PublicReceiptController;
use App\Http\Controllers\QuotationController;
use App\Http\Controllers\QuotationDocumentController;
use App\Http\Controllers\ReceiptController;
use App\Http\Controllers\ReceiptDeliveryController;
use App\Http\Controllers\Reports\AccountingReportController;
use App\Http\Controllers\Reports\BalanceReportController;
use App\Http\Controllers\Reports\PurchaseReportController;
use App\Http\Controllers\Reports\ReportExportController;
use App\Http\Controllers\Reports\SalesReportController;
use App\Http\Controllers\SalesController;
use App\Http\Controllers\SaleVoidController;
use App\Http\Controllers\SaleVoidRequestController;
use App\Http\Controllers\SmsController;
use App\Http\Controllers\StockReportController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

/*
|--------------------------------------------------------------------------
| Las rutas de la aplicacion
|--------------------------------------------------------------------------
|
| REGLA que fija este fichero: *el PERMISO de una ruta se declara JUNTO a la
| ruta, no dentro del controlador*. El inventario de "que protege cada ruta"
| se lee de un vistazo, aqui, y no hay que abrir veintidos controladores para
| saberlo.
|
| Y LA COMPROBACION ESTA EN EL SERVIDOR: el boton que se oculta en la
| interfaz es una cortesia, y el permiso es la ley. El defecto del legacy no
| se hereda (alli el boton se ocultaba y el formatter no comprobaba nada).
|
| LAS RUTAS SIN PERMISO, Y POR QUE:
|
|  - las de AJUSTES y las de AUTENTICACION: son del propio usuario (su
|    perfil, su clave, su sesion). Un permiso de negocio no protege el
|    propio perfil, y un usuario sin rol puede cambiar su clave.
|  - las del AGENTE DE IMPRESION y las del SYNC: tienen su propia
|    autenticacion (token) y viven en `routes/api.php`.
|
*/

Route::get('/', function () {
    return Inertia::render('welcome');
})->name('home');

// La CONSULTA PUBLICA del comprobante fiscal: la puerta del CLIENTE.
//
// SIN SESION Y SIN PERMISO: el papel lleva un QR, y el QR lleva aqui. El
// comprobante se resuelve POR TOKEN (un token opaco, distinto en cada
// documento), y el token es la unica credencial: un cliente no tiene usuario,
// ni rol, ni ambito de tienda.
//
// Y NO ES LA PUERTA DE LA TIENDA: ahi el comprobante se abre con sesion, con
// `receipt.read` y con el ambito de la tienda. Aqui lo que decide es el
// token, y un token que no existe o un comprobante que no esta emitido son
// el MISMO 404.
//
// Y CON LIMITES: es una puerta publica, y una puerta publica sin limites es
// una puerta abierta.
Route::get('comprobante/{token}', [PublicReceiptController::class, 'show'])
    ->where('token', '[A-Za-z0-9_-]+')
    ->middleware('throttle:60,1')
    ->name('comprobante.publico');
// LA CONSULTA PUBLICA DE LA COTIZACION: la puerta del CLIENTE, por URL
// FIRMADA y temporal. No hay sesion ni permiso: la firma es la credencial, y
// caduca. Y con limite: una puerta publica sin limites es una puerta abierta.
Route::get('cotizaciones/{quotation}/publico', [QuotationDocumentController::class, 'publico'])
    ->whereNumber('quotation')
    ->middleware(['signed', 'throttle:60,1'])
    ->name('cotizaciones.publico');

// El PAQUETE del catalogo de un AREA: el recurso que el navegador pide una
// vez y reutiliza.
//
// ES UNA PUERTA PUBLICA, y no por descuido: el copy es COPY, no un dato de
// negocio. La pantalla del acceso lo necesita (y ahi no hay sesion todavia),
// y el mismo texto ya viaja en la prop compartida de la pagina del acceso.
//
// Y EL IDIOMA VA EN LA URL: el paquete se cachea en el navegador, y la cache
// se tiene que distinguir por idioma (si no, un cambio de idioma serviria el
// texto viejo). El area tambien: el paquete es de un area, y un area que no
// existe es un 404, no un paquete vacio.
Route::get('i18n/{locale}/{area}', [I18nBundleController::class, 'show'])
    ->where('locale', '[a-z]{2}')
    ->where('area', '[a-z]+')
    ->middleware('throttle:120,1')
    ->name('i18n.area');

Route::middleware(['auth'])->group(function () {
    // EL PANEL del negocio: la primera pantalla de la aplicacion, y la que
    // estaba vacia (era el esqueleto del starter de Laravel).
    //
    // Es de SOLO LECTURA: informa, y no escribe. Y habla de UNA tienda: la
    // ACTIVA, la donde se opera (F3-11), y su dia de NEGOCIO.
    Route::get('dashboard', [DashboardController::class, 'index'])
        ->middleware('permission:dashboard.read')
        ->name('dashboard');

    // Las ventas: la costura en el navegador. La lista y el detalle.
    Route::get('ventas', [SalesController::class, 'index'])
        ->middleware('permission:sales.read')
        ->name('ventas.index');

    // Las SOLICITUDES de anulacion PENDIENTES: la mesa de trabajo de quien
    // puede anular.
    //
    // ES LA LISTA DE QUIEN ANULA, y por eso lleva SU permiso (`sales.void`)
    // y no el de quien pide: el cajero deja su peticion en la ficha de la
    // venta, y la cola de las peticiones ajenas es del que las ejecuta.
    Route::get('ventas/solicitudes-anulacion', [SaleVoidRequestController::class, 'index'])
        ->middleware('permission:sales.void')
        ->name('ventas.solicitudes-anulacion');

    Route::get('ventas/{sale}', [SalesController::class, 'show'])
        ->whereNumber('sale')
        ->middleware('permission:sales.read')
        ->name('ventas.show');

    // La SOLICITUD de anulacion del cajero: pide que le anulen la venta, con
    // su motivo.
    //
    // ES UNA ESCRITURA, y por eso tiene su propio permiso (`sales.void_request`):
    // pedir la anulacion NO es anular. Quien pide deja la peticion con su
    // motivo, y quien tiene `sales.void` la ejecuta con el endpoint de la
    // anulacion.
    Route::post('ventas/{sale}/solicitud-anulacion', [SaleVoidRequestController::class, 'solicitar'])
        ->whereNumber('sale')
        ->middleware('permission:sales.void_request')
        ->name('ventas.solicitud-anulacion');

    // El RECHAZO de una solicitud de anulacion, con su motivo.
    //
    // ES UNA SUPERVISION, y por eso lleva el permiso de quien ANULA
    // (`sales.void`): rechazar es el "no lo hago", y es la misma persona
    // que puede hacer el "lo hago".
    //
    // Y EL RECHAZO NO ANULA: la venta sigue en pie, sin nota de credito y sin
    // tocar su estado. Son hechos distintos, con estados distintos.
    Route::post('ventas/{sale}/solicitud-anulacion/rechazo', [SaleVoidRequestController::class, 'rechazar'])
        ->whereNumber('sale')
        ->middleware('permission:sales.void')
        ->name('ventas.solicitud-anulacion.rechazar');

    // La CANCELACION de una solicitud de anulacion, con su motivo.
    //
    // ES DE QUIEN PIDIO, y por eso lleva el permiso de PEDIR
    // (`sales.void_request`): retirar la peticion es parte de pedirla. Y
    // ADEMAS el servidor comprueba que la peticion es SUYA: el permiso
    // abre la puerta, la fila dice de quien es.
    Route::post('ventas/{sale}/solicitud-anulacion/cancelacion', [SaleVoidRequestController::class, 'cancelar'])
        ->whereNumber('sale')
        ->middleware('permission:sales.void_request')
        ->name('ventas.solicitud-anulacion.cancelar');

    // El REINTENTO de la emision fiscal de una venta.
    //
    // ES UNA ESCRITURA, y por eso no vive en el controlador de las ventas
    // (que es de SOLO LECTURA). Responde 200 con `{ fiscal }`: el estado
    // fiscal de la venta DESPUES del reintento.
    //
    // Y UN FALLO NO PIERDE LA VENTA: si el canal vuelve a fallar, la venta
    // sigue existiendo y la respuesta dice por que.
    Route::post('ventas/{sale}/emision', [FiscalIssuanceController::class, 'reintentar'])
        ->whereNumber('sale')
        ->middleware('permission:sales.fiscal_retry')
        ->name('ventas.emision.reintentar');

    // La ANULACION de una venta: la deja sin efecto y emite la NOTA DE
    // CREDITO.
    //
    // ES UNA ESCRITURA, y por eso tiene su propio controlador (el de las
    // ventas es de SOLO LECTURA). Responde 200 con el estado de la venta y
    // su nota: `{ sale_id, status, reason, voided_at, note }`.
    //
    // Y LA ANULACION ES FISCAL Y CONTABLE, NO FISICA: la mercaderia NO
    // vuelve al almacen (esa es la devolucion, otra unidad) y la caja del
    // dia NO se toca (el dinero entro y sigue ahi). La pantalla lo dice.
    Route::post('ventas/{sale}/anulacion', [SaleVoidController::class, 'anular'])
        ->whereNumber('sale')
        ->middleware('permission:sales.void')
        ->name('ventas.anulacion');

    // El COMPROBANTE FISCAL: el HTML que se ve y se imprime.
    //
    // Es el TRANSPORTE `browser`: no hay bytes ESC/POS, hay HTML con el CSS
    // de la impresora termica. El contenido es el MISMO que el del ticket.
    //
    // Y EL BORRADOR NO SE SIRVE: un documento en `draft` no es un
    // comprobante.
    Route::get('comprobantes/{documento}', [ReceiptController::class, 'show'])
        ->whereNumber('documento')
        ->middleware('permission:receipt.read')
        ->name('comprobantes.show');
    Route::post('comprobantes/{documento}/imprimir', [ReceiptController::class, 'imprimir'])
        ->whereNumber('documento')
        ->middleware('permission:receipt.print')
        ->name('comprobantes.imprimir');

    // El REENVIO del comprobante al cliente: el correo, otra vez.
    //
    // ES UNA ESCRITURA, y por eso tiene su propio permiso (`receipt.deliver`):
    // *ver el comprobante no es enviarlo*. El que abre el comprobante no
    // puede, por el hecho de abrirlo, mandarlo por correo a un cliente.
    //
    // Y VA EN LA FICHA DE LA VENTA: el reenvio es un acto del mostrador, y el
    // mostrador esta delante del cliente cuando le dice que no le llego.
    Route::post('ventas/{sale}/comprobante/entrega', [ReceiptDeliveryController::class, 'reenviar'])
        ->whereNumber('sale')
        ->middleware('permission:receipt.deliver')
        ->name('ventas.comprobante.entrega');

    // La CAJA: el punto de venta. La pantalla, la busqueda de productos, el
    // presupuesto y el cobro. El cobro POSTea: el numero de documento y el de
    // control se reservan al cobrar, y una reserva que se quema por un doble
    // envio es un numero perdido (ADR-0001).
    //
    // El PRESUPUESTO tambien POSTea y NO cobra: devuelve el total que
    // calcula el motor de impuestos, para que la pantalla lo enseñe sin
    // replicar la aritmetica fiscal en el navegador.
    Route::get('caja', [PosController::class, 'index'])
        ->middleware('permission:pos.access')
        ->name('caja.index');
    Route::get('caja/productos', [PosController::class, 'products'])
        ->middleware('permission:pos.access')
        ->name('caja.productos');
    Route::post('caja/presupuesto', [PosController::class, 'budget'])
        ->middleware('permission:pos.budget')
        ->name('caja.presupuesto');
    Route::post('caja/cobrar', [PosController::class, 'checkout'])
        ->middleware('permission:sales.create')
        ->name('caja.cobrar');

    // El PEDIDO EN ESPERA: el carrito que el cliente deja a medias y el cajero
    // aparta para recuperar despues.
    //
    // ES UN ACTO DEL MOSTRADOR, DISTINTO de cobrar: por eso tiene su propio
    // permiso (`pos.holding`) y no el de la venta (`sales.create`). Apartar no
    // escribe una venta, no consume stock y no mueve la caja.
    //
    // Y LO QUE SE ESCRIBE es un POST: recuperar y descartar son HECHOS (el
    // pedido pasa a `resumed` o a `discarded`), y un GET que cambia el estado
    // es un GET que se puede repetir por accidente.
    Route::get('caja/apartados', [PosHoldingController::class, 'index'])
        ->middleware('permission:pos.holding')
        ->name('caja.apartados');
    Route::post('caja/apartados', [PosHoldingController::class, 'store'])
        ->middleware('permission:pos.holding')
        ->name('caja.apartados.apartar');
    Route::post('caja/apartados/{holding}/recuperar', [PosHoldingController::class, 'resume'])
        ->whereNumber('holding')
        ->middleware('permission:pos.holding')
        ->name('caja.apartados.recuperar');
    Route::post('caja/apartados/{holding}/descartar', [PosHoldingController::class, 'discard'])
        ->whereNumber('holding')
        ->middleware('permission:pos.holding')
        ->name('caja.apartados.descartar');

    // LA COTIZACION: el documento que se le ofrece al cliente, con su numero
    // y su fecha de validez, y que se convierte en venta cuando se acepta.
    //
    // ES DISTINTA DEL PEDIDO EN ESPERA: el pedido en espera es el CARRITO del
    // cajero (sin numero y con cliente opcional), y la cotizacion es un
    // DOCUMENTO para el cliente (con numero, con cliente y con fecha de
    // validez). Por eso tiene sus propios permisos: `quotation.read` (ver) y
    // `quotation.create` (crear).
    //
    // Y CONVERTIRLA NO ES ESTE PERMISO: convertir una cotizacion es COBRAR, y
    // por eso lo hace el camino del cobro (`caja/cobrar`), que exige
    // `sales.create`. Una cotizacion convertida ES una venta.
    Route::get('caja/cotizaciones', [PosQuotationController::class, 'index'])
        ->middleware('permission:quotation.read')
        ->name('caja.cotizaciones');
    Route::post('caja/cotizaciones', [PosQuotationController::class, 'store'])
        ->middleware('permission:quotation.create')
        ->name('caja.cotizaciones.emitir');
    Route::get('caja/cotizaciones/{quotation}', [PosQuotationController::class, 'show'])
        ->whereNumber('quotation')
        ->middleware('permission:quotation.read')
        ->name('caja.cotizaciones.ver');

    // EL BACKOFFICE DE LAS COTIZACIONES: la lista y la ficha.
    //
    // ES UNA PANTALLA DE GESTION, y por eso tiene SU permiso (`quotation.read`)
    // y no el de la caja. Y LA UNICA ESCRITURA es la CANCELACION: una
    // cotizacion emitida NO SE CAMBIA (sus numeros ya son la promesa del
    // negocio), asi que si hay que corregirla se cancela y se emite otra.
    //
    // Y EL ALCANCE lo pone el propio modelo (`StoreScope`): una cotizacion de
    // otra tienda es un 404, no se le dice que existe.
    Route::get('cotizaciones', [QuotationController::class, 'index'])
        ->middleware('permission:quotation.read')
        ->name('cotizaciones.index');
    Route::get('cotizaciones/{quotation}', [QuotationController::class, 'show'])
        ->whereNumber('quotation')
        ->middleware('permission:quotation.read')
        ->name('cotizaciones.show');

    // LA CANCELACION de una cotizacion: cerrar la oferta, con su motivo.
    //
    // ES UNA SUPERVISION, y por eso lleva SU propio permiso
    // (`quotation.cancel`): quien emitio la oferta no es quien la cierra. Es
    // el mismo criterio que con `sales.void` y con `expense.cancel`.
    Route::post('cotizaciones/{quotation}/cancelacion', [QuotationController::class, 'cancelar'])
        ->whereNumber('quotation')
        ->middleware('permission:quotation.cancel')
        ->name('cotizaciones.cancelar');

    // EL PEDIDO: el compromiso COMERCIAL del cliente (ADR-0007).
    //
    // Y CADA ESCRITURA TIENE SU PERMISO, porque cada una es un ACTO
    // distinto: RECEBNIRLO (quien esta en el mostrador), CONFIRMARLO (quien
    // compra el compromiso del negocio) y CANCELARLO (quien cierra el
    // compromiso, con su motivo). Quien recibe el pedido no es quien lo
    // confirma, ni quien lo cancela.
    //
    // Y FACTURARLO NO ES UN PERMISO DEL PEDIDO: es COBRAR, y por eso exige
    // `sales.create` (la caja, `caja/cobrar` con `order_id`).
    // LA LISTA DEL PEDIDO: el backoffice del compromiso comercial.
    //
    // ES UNA PANTALLA DE GESTION, y por eso tiene SU permiso (`order.read`).
    // Y EL ALCANCE lo pone el propio modelo (`StoreScope`): un pedido de otra
    // tienda es un 404, no se le dice que existe.
    Route::get('pedidos', [OrderController::class, 'index'])
        ->middleware('permission:order.read')
        ->name('pedidos.index');
    Route::get('pedidos/{order}', [OrderController::class, 'show'])
        ->whereNumber('order')
        ->middleware('permission:order.read')
        ->name('pedidos.show');
    Route::post('pedidos', [OrderController::class, 'store'])
        ->middleware('permission:order.create')
        ->name('pedidos.store');
    Route::post('pedidos/{order}/confirmacion', [OrderController::class, 'confirmar'])
        ->whereNumber('order')
        ->middleware('permission:order.confirm')
        ->name('pedidos.confirmar');
    Route::post('pedidos/{order}/cancelacion', [OrderController::class, 'cancelar'])
        ->whereNumber('order')
        ->middleware('permission:order.cancel')
        ->name('pedidos.cancelar');

    // EL PRESTAMO: el CREDITO que la tienda concede a un cliente (ADR-0008).
    //
    // Y CADA ESCRITURA TIENE SU PERMISO, porque cada una es un ACTO
    // distinto: CONCEDERLO (quien lo acuerda con el cliente), DAR EL DINERO
    // (quien lo entrega de la caja), COBRARLO (quien recoge el dinero del
    // cliente) y CANCELARLO (quien no lo concedio). Quien concede el
    // prestamo no es quien lo cobra, ni quien lo cancela.
    //
    // Y EL PRESTAMO TIENE SU PROPIA PUERTA, y no la de la caja
    // (`caja/cobrar`): un cobro de prestamo NO es una venta (no hay
    // factura, ni documento fiscal, ni stock).
    Route::post('prestamos', [LoanController::class, 'store'])
        ->middleware('permission:loan.create')
        ->name('prestamos.store');
    Route::post('prestamos/{loan}/activacion', [LoanController::class, 'activar'])
        ->whereNumber('loan')
        ->middleware('permission:loan.activate')
        ->name('prestamos.activar');
    Route::post('prestamos/{loan}/pago', [LoanController::class, 'cobro'])
        ->whereNumber('loan')
        ->middleware('permission:loan.collect')
        ->name('prestamos.cobro');
    Route::post('prestamos/{loan}/cancelacion', [LoanController::class, 'cancelar'])
        ->whereNumber('loan')
        ->middleware('permission:loan.cancel')
        ->name('prestamos.cancelar');

    // EL BACKOFFICE DEL PRESTAMO: la lista y la ficha.
    //
    // ES UNA PANTALLA DE GESTION, y por eso tiene SU permiso (`loan.read`) y
    // no el de la caja. Y LA LISTA trae TODOS los prestamos, tambien los
    // cancelados: un prestamo cancelado es un hecho, y un hecho que no se
    // puede consultar no se puede defender. Lo que acota es el filtro por
    // estado.
    Route::get('prestamos', [LoanController::class, 'index'])
        ->middleware('permission:loan.read')
        ->name('prestamos.index');
    Route::get('prestamos/{loan}', [LoanController::class, 'show'])
        ->whereNumber('loan')
        ->middleware('permission:loan.read')
        ->name('prestamos.show');

    // EL SMS: el catalogo de TRANSPORTES y su interruptor.
    //
    // ES UNA PANTALLA DE GESTION, y por eso tiene SU permiso (`sms.read`) y
    // no el de la caja: un SMS no es una venta (no hay factura, ni documento
    // fiscal, ni stock).
    //
    // Y EL INTERRUPTOR DE UN TRANSPORTE ES OTRO PERMISO (`sms.update`):
    // quien mira el catalogo no enciende el canal, y el que lo enciende no
    // necesita ver la lista para hacerlo.
    Route::get('sms/transportes', [SmsController::class, 'transportes'])
        ->middleware('permission:sms.read')
        ->name('sms.transportes');
    Route::put('api/sms/transportes/{transport}', [SmsController::class, 'actualizar'])
        ->whereNumber('transport')
        ->middleware('permission:sms.update')
        ->name('api.sms.transportes.actualizar');

    // EL ENVIO DE UN SMS: componer el texto y encolarlo.
    //
    // ES UNA ESCRITURA con su propio permiso (`sms.send`), y NO el de la
    // caja: un SMS no es una venta (no hay factura, ni documento fiscal, ni
    // stock, ni se toca la caja). Y ENCOLAR NO ES ENVIAR: la fila queda en
    // espera y la manda el trabajo de la cola.
    Route::post('api/sms/envios', [SmsController::class, 'enviar'])
        ->middleware('permission:sms.send')
        ->name('api.sms.envios');

    // LA PANTALLA DEL ENVIO: a quien, con que plantilla y cuando.
    //
    // ES UNA PANTALLA DE GESTION con su propio permiso (`sms.send`), y la
    // puerta de arriba es la que encola.
    Route::get('sms/enviar', [SmsController::class, 'formulario'])
        ->middleware('permission:sms.send')
        ->name('sms.enviar');

    // LA BITACORA DE LOS PAGOS: lo que la tienda cobro y lo que pago.
    //
    // ES UNA CONSULTA con su propio permiso (`payments.read`): la bitacora es un
    // hecho, y nadie la cambia.
    Route::get('cobros', [PaymentController::class, 'cobros'])
        ->middleware('permission:payments.read')
        ->name('cobros');

    // Y LA DE PAGOS A PROVEEDOR, que es la misma bitacora del otro lado: lo que
    // entra y lo que sale son la misma pregunta.
    Route::get('pagos-proveedor', [PaymentController::class, 'pagosProveedor'])
        ->middleware('permission:payments.read')
        ->name('pagos-proveedor');

    // EL INFORME DE LAS ENTREGAS: los mensajes, con su estado y su motivo.
    //
    // Y EL REENVIO TIENE SU PROPIA PUERTA (`sms.send` ✗): ver el informe es
    // una consulta (✗ `sms.read` ✗) ✗, y reenviar es mandar ✗ ✗.
    Route::get('sms/mensajes', [SmsController::class, 'mensajes'])
        ->middleware('permission:sms.read')
        ->name('sms.mensajes');
    Route::post('api/sms/mensajes/{mensaje}/reenvio', [SmsController::class, 'reenviar'])
        ->whereNumber('mensaje')
        ->middleware('permission:sms.send')
        ->name('api.sms.mensajes.reenvio');

    // LA COTIZACION QUE SALE DE LA TIENDA: el papel y la impresora.
    //
    // EL PAPEL es el transporte `browser` (el navegador imprime, o guarda el
    // PDF), y la IMPRESORA es la MISMA cola de trabajos que el comprobante
    // fiscal y el Z: no hay un segundo sistema de impresion.
    //
    // Y EL DESTINO DEBE SER FISICO: el navegador ya es el destino del papel.
    Route::get('cotizaciones/{quotation}/documento', [QuotationDocumentController::class, 'documento'])
        ->whereNumber('quotation')
        ->middleware('permission:quotation.read')
        ->name('cotizaciones.documento');
    Route::post('cotizaciones/{quotation}/imprimir', [QuotationDocumentController::class, 'imprimir'])
        ->whereNumber('quotation')
        ->middleware('permission:quotation.print')
        ->name('cotizaciones.imprimir');
    // LA COTIZACION POR CORREO: el aviso con el enlace a su papel. Y lleva el
    // MISMO permiso que imprimir: las dos sacan la cotizacion de la tienda, y
    // no se inventa un permiso nuevo.
    Route::post('cotizaciones/{quotation}/correo', [QuotationDocumentController::class, 'enviarPorCorreo'])
        ->whereNumber('quotation')
        ->middleware('permission:quotation.print')
        ->name('cotizaciones.correo');

    // LAS TARJETAS DE REGALO: el valor que la tienda tiene en la gaveta y que
    // NO es suyo hasta que la tarjeta se gaste.
    //
    // Y LOS TRES PERMISOS DICEN LAS TRES COSAS: `gift_card.read` (verlas),
    // `gift_card.sell` (venderlas y recargarlas: las dos cosas son PONER
    // VALOR en una tarjeta) y `gift_card.use` (pagar con ellas).
    //
    // Y PAGAR CON UNA TARJETA NO ES UN ESTE PERMISO: es el camino del COBRO
    // (`caja/cobrar`), que exige `sales.create` Y `gift_card.use`.
    //
    // Y LA CANCELACION va con el de vender: cancelar una tarjeta es un acto
    // del mostrador sobre el VALOR de la tarjeta, como venderla o recargarla.
    Route::get('caja/tarjetas', [GiftCardController::class, 'index'])
        ->middleware('permission:gift_card.read')
        ->name('caja.tarjetas');
    Route::post('caja/tarjetas', [GiftCardController::class, 'store'])
        ->middleware('permission:gift_card.sell')
        ->name('caja.tarjetas.emitir');
    Route::post('caja/tarjetas/{card}/recargar', [GiftCardController::class, 'topUp'])
        ->where('card', '[A-Za-z0-9-]+')
        ->middleware('permission:gift_card.sell')
        ->name('caja.tarjetas.recargar');
    // Y LA VENTA DE UNA TARJETA QUE YA ESTA EMITIDA: la de una campana. Es
    // un acto del MOSTRADOR (poner valor en una tarjeta concreta), asi que
    // lleva el permiso de vender, no el de las campanas.
    Route::post('caja/tarjetas/{card}/vender', [GiftCardController::class, 'vender'])
        ->where('card', '[A-Za-z0-9-]+')
        ->middleware('permission:gift_card.sell')
        ->name('caja.tarjetas.vender');
    Route::post('caja/tarjetas/{card}/cancelar', [GiftCardController::class, 'cancel'])
        ->where('card', '[A-Za-z0-9-]+')
        ->middleware('permission:gift_card.sell')
        ->name('caja.tarjetas.cancelar');

    // EL PAPEL DEL SALDO: el documento que el cliente se lleva, con el saldo
    // de la tarjeta en la fecha del dia de la TIENDA.
    //
    // Y EL PERMISO es el de VER (`gift_card.read`): el papel es una foto de la
    // tarjeta, y quien puede ver la tarjeta puede ver cuanto vale. No hace
    // falta un permiso nuevo.
    //
    // Y NO ES UN COMPROBANTE FISCAL: la venta de una tarjeta no emite
    // comprobante, y el papel no lleva serie, ni numero de control, ni QR
    // fiscal, ni entra en la bandeja de impresion.
    Route::get('caja/tarjetas/{card}/papel', [GiftCardController::class, 'papel'])
        ->where('card', '[A-Za-z0-9-]+')
        ->middleware('permission:gift_card.read')
        ->name('caja.tarjetas.papel');

    // EL BACKOFFICE DE LAS TARJETAS SUELTAS: la lista de las tarjetas de la
    // tienda, con su saldo y su titular.
    //
    // Y ES UNA PANTALLA (Inertia), y no el RECURSO JSON que consume la caja
    // (`caja/tarjetas`): una entrada del menu tiene que abrir una pantalla, y
    // un recurso JSON no lo es (quien pincha veria un volcado crudo).
    //
    // Y EL PERMISO es el de VER (`gift_card.read`), el mismo que el del
    // mostrador: mirar una tarjeta no es venderla ni recargarla.
    Route::get('tarjetas', [GiftCardController::class, 'listado'])
        ->middleware('permission:gift_card.read')
        ->name('tarjetas.index');

    // LAS CAMPANAS DE TARJETAS: el lote declarado, el que se sigue y la hoja
    // de codigos que se imprime.
    //
    // Y EL PERMISO ESTA PARTIDO (la F3-38 lo dejo escrito: *con uno solo, el
    // contador no ve las campanas*): `gift_card.campaign.read` para VERLAS
    // (la lista, la ficha y la hoja de codigos) y
    // `gift_card.campaign.declare` para DECLARARLAS. Es el mismo criterio con
    // el que la F3-37 partio el de las cotizaciones.
    //
    // Y LA RUTA ACEPTA LAS DOS MITADES: quien declara el lote lo ve, y quien
    // solo lo supervisa tambien. Un permiso que no abre la puerta de la
    // pantalla que protege es un permiso que no protege nada.
    //
    // Y LA VENTA de una tarjeta de campana NO es de aqui: es la venta de la
    // tarjeta (`gift_card.sell`), en el mostrador.
    Route::get('campanas', [GiftCardCampaignController::class, 'index'])
        ->middleware('permission:gift_card.campaign.read,gift_card.campaign.declare')
        ->name('campanas.index');
    Route::get('campanas/{campaign}', [GiftCardCampaignController::class, 'show'])
        ->whereNumber('campaign')
        ->middleware('permission:gift_card.campaign.read,gift_card.campaign.declare')
        ->name('campanas.show');
    Route::post('campanas', [GiftCardCampaignController::class, 'store'])
        ->middleware('permission:gift_card.campaign.declare')
        ->name('campanas.declarar');
    // LA HOJA DE CODIGOS: el papel que se imprime y se corta.
    Route::get('campanas/{campaign}/codigos', [GiftCardCampaignController::class, 'codigos'])
        ->whereNumber('campaign')
        ->middleware('permission:gift_card.campaign.read,gift_card.campaign.declare')
        ->name('campanas.codigos');

    // La CAJA DEL DIA: la pantalla con sus tres estados (no hay caja, esta
    // abierta, esta cerrada), la apertura y el cierre.
    //
    // LA PAGINA es Inertia y las ESCRITURAS son JSON, como en el resto del
    // repositorio: la pantalla se pide con un GET y lo que se escribe viaja
    // por la API, con el mismo contrato de siempre (422 con `{"errorMsg"}`).
    //
    // NO SE COBRA SIN CAJA ABIERTA: el cobro de la caja lo exige, y por eso
    // la apertura y el cierre son hechos, no un numero que se puede repetir.
    Route::get('caja/dia', [CashDayController::class, 'index'])
        ->middleware('permission:cash_day.read')
        ->name('caja.dia');
    Route::post('caja/dia/abrir', [CashDayController::class, 'abrir'])
        ->middleware('permission:cash_day.open')
        ->name('caja.dia.abrir');
    Route::post('caja/dia/cerrar', [CashDayController::class, 'cerrar'])
        ->middleware('permission:cash_day.close')
        ->name('caja.dia.cerrar');
    // REABRIR un dia cerrado: deshacer un cierre exige un MOTIVO, y deja el
    // Z anterior en el historial, marcado. No es lo mismo que cerrar: por
    // eso tiene su propio permiso.
    Route::post('caja/dia/reabrir', [CashDayController::class, 'reabrir'])
        ->middleware('permission:cash_day.reopen')
        ->name('caja.dia.reabrir');

    // El Z IMPRIMIBLE: el cierre de caja en papel y en la impresora.
    //
    // UN DIA ABIERTO NO TIENE Z: la ruta no lo sirve, porque un dia abierto no
    // es un hecho cerrado. Y lo que se imprime es el Z SELLADO: su contenido
    // EXACTO, no un recalculo.
    //
    // Y REIMPRIMIR UN Z DEJA CONSTANCIA: a partir de la segunda impresion, el
    // motivo es OBLIGATORIO.
    Route::get('caja/dia/z', [CashCloseController::class, 'show'])
        ->middleware('permission:cash_day.print')
        ->name('caja.dia.z');
    Route::post('caja/dia/z/imprimir', [CashCloseController::class, 'imprimir'])
        ->middleware('permission:cash_day.print')
        ->name('caja.dia.z.imprimir');

    // El REPORTE DE STOCK BAJO: los productos de la tienda que se estan
    // acabando, con su stock REAL.
    Route::get('reportes/stock', [StockReportController::class, 'index'])
        ->middleware('permission:report.read')
        ->name('reportes.stock');

    // El MOTOR DE REPORTES: las pantallas de lectura.
    //
    // LAS PANTALLAS son Inertia y son de SOLO LECTURA: ningun reporte escribe
    // nada, y el que necesita un dato que no existe lo dice en vez de
    // inventarlo.
    //
    // Y EL PERIODO viaja en la peticion (`from` y `to`, en `Y-m-d`), y el
    // que no lo pide ve el mes de la tienda. Los reportes de la CONTABILIDAD
    // (el IVA, el PyG, el libro de caja) y los de los SALDOS (el aging, el
    // inventario, el arqueo, el Z) se acotan al AMBITO DEL ROL, que es el
    // mismo criterio que el alcance global de las ventas.
    Route::get('reportes/ventas', [SalesReportController::class, 'period'])
        ->middleware('permission:report.read')
        ->name('reportes.ventas');

    Route::get('reportes/ventas/productos', [SalesReportController::class, 'products'])
        ->middleware('permission:report.read')
        ->name('reportes.ventas.productos');

    // Y LAS VENTAS POR CATEGORIA: la misma pregunta del informe por producto,
    // con otra unidad ("¿qué vendimos de esta categoría?").
    Route::get('reportes/ventas/categorias', [SalesReportController::class, 'categories'])
        ->middleware('permission:report.read')
        ->name('reportes.ventas.categorias');

    // Y LOS PAGOS DE VENTA: una SUMA, no una lista. La bitacora (`/cobros`)
    // trae cada pago; este informe trae cuanto se cobro, por tienda y por medio.
    Route::get('reportes/ventas/pagos', [SalesReportController::class, 'payments'])
        ->middleware('permission:report.read')
        ->name('reportes.ventas.pagos');

    // Y LOS PAGOS A PROVEEDOR: la hermana del de ventas, del otro lado de la
    // caja. Lo que entra y lo que sale se suman igual.
    // Y LA DEUDA CON LOS PROVEEDORES: la hermana del aging de clientes, del otro
    // lado de la caja.
    Route::get('reportes/proveedores', [PurchaseReportController::class, 'aging'])
        ->middleware('permission:report.read')
        ->name('reportes.proveedores');

    Route::get('reportes/proveedores/pagos', [PurchaseReportController::class, 'payments'])
        ->middleware('permission:report.read')
        ->name('reportes.proveedores.pagos');

    // Y LAS COMPRAS POR PRODUCTO: la misma pregunta del informe de ventas por
    // producto, del otro lado de la caja.
    Route::get('reportes/compras/productos', [PurchaseReportController::class, 'byProduct'])
        ->middleware('permission:report.read')
        ->name('reportes.compras.productos');

    Route::get('reportes/ventas/cajeros', [SalesReportController::class, 'cashiers'])
        ->middleware('permission:report.read')
        ->name('reportes.ventas.cajeros');

    Route::get('reportes/iva', [AccountingReportController::class, 'vat'])
        ->middleware('permission:report.read')
        ->name('reportes.iva');

    Route::get('reportes/resultados', [AccountingReportController::class, 'profitAndLoss'])
        ->middleware('permission:report.read')
        ->name('reportes.resultados');

    Route::get('reportes/libro-caja', [AccountingReportController::class, 'cashBook'])
        ->middleware('permission:report.read')
        ->name('reportes.libro-caja');

    Route::get('reportes/clientes', [BalanceReportController::class, 'aging'])
        ->middleware('permission:report.read')
        ->name('reportes.clientes');

    Route::get('reportes/inventario', [BalanceReportController::class, 'inventory'])
        ->middleware('permission:report.read')
        ->name('reportes.inventario');

    Route::get('reportes/transito', [BalanceReportController::class, 'transit'])
        ->middleware('permission:report.read')
        ->name('reportes.transito');

    Route::get('reportes/arqueo', [BalanceReportController::class, 'cashCount'])
        ->middleware('permission:report.read')
        ->name('reportes.arqueo');

    Route::get('reportes/z', [BalanceReportController::class, 'periodZ'])
        ->middleware('permission:report.read')
        ->name('reportes.z');

    // La EXPORTACION de los reportes: el fichero CSV que sale del sistema.
    //
    // Y EL CONJUNTO DE REPORTES ES CERRADO: la ruta declara los nombres que
    // existen, y un nombre que no esta en la lista es un 404. La peticion
    // nunca llega a una consulta.
    Route::get('reportes/exportar/{reporte}', [ReportExportController::class, 'exportar'])
        ->whereIn('reporte', array_keys(ReportExportController::reportes()))
        ->middleware('permission:report.export')
        ->name('reportes.exportar');

    // Los CLIENTES y su CREDITO: las PAGINAS y la API.
    //
    // LA REGLA que separa las dos: *las PAGINAS son Inertia y las
    // ESCRITURAS son JSON*. La pantalla se pide con un GET y se dibuja en el
    // navegador; lo que se escribe (el alta, la edicion, el cobro) viaja por
    // la API, y la UI ESCRIBE con `fetch` y REDIRIGE con `router.visit`.
    //
    // Por eso las dos cosas NO pueden vivir en la misma ruta: `GET
    // /clientes/{id}` es la PANTALLA de la ficha y `GET /api/clientes/{id}` es
    // su JSON. Una ruta que sirve las dos no decide nunca que responder.
    //
    // El ALTA y el COBRO van por POST, y la EDICION por PUT: escriben el
    // cliente y su ficha de tienda, y el cobro escribe un movimiento en el
    // libro del cliente. Un cobro que se repitiera por un doble envio
    // cobraria dos veces, asi que el movimiento es un hecho, no una pantalla.
    Route::get('clientes', [CustomerController::class, 'listado'])
        ->middleware('permission:customer.read')
        ->name('clientes.index');
    Route::get('clientes/nuevo', [CustomerController::class, 'alta'])
        ->middleware('permission:customer.create')
        ->name('clientes.create');
    Route::get('clientes/{customer}/editar', [CustomerController::class, 'edicion'])
        ->whereNumber('customer')
        ->middleware('permission:customer.update')
        ->name('clientes.edit');
    Route::get('clientes/{customer}', [CustomerController::class, 'ficha'])
        ->whereNumber('customer')
        ->middleware('permission:customer.read')
        ->name('clientes.show');

    // La API de clientes: la lista, la ficha, el alta, la edicion y el cobro.
    // Vive en `/api` y conserva su contrato: los mismos campos y los mismos
    // 422 con `{"errorMsg": "..."}`.
    Route::prefix('api')->group(function () {
        Route::get('clientes', [CustomerController::class, 'index'])
            ->middleware('permission:customer.read')
            ->name('api.clientes.index');
        Route::post('clientes', [CustomerController::class, 'store'])
            ->middleware('permission:customer.create')
            ->name('api.clientes.store');
        Route::get('clientes/{customer}', [CustomerController::class, 'show'])
            ->whereNumber('customer')
            ->middleware('permission:customer.read')
            ->name('api.clientes.show');
        Route::put('clientes/{customer}', [CustomerController::class, 'update'])
            ->whereNumber('customer')
            ->middleware('permission:customer.update')
            ->name('api.clientes.update');
        Route::post('clientes/{customer}/cobros', [CustomerController::class, 'cobro'])
            ->whereNumber('customer')
            ->middleware('permission:customer.payment')
            ->name('api.clientes.cobros.store');

        // El SELECTOR DE TIENDA: cambiar la TIENDA ACTIVA de la sesion.
        //
        // ES UNA ESCRITURA, y por eso tiene su propio permiso (`store.select`):
        // elegir donde se opera no es lo mismo que administrar la tienda, y
        // el mostrador que trabaja en dos tiendas tiene que poder cambiar de
        // tienda sin poder tocarle la configuracion a ninguna de las dos.
        Route::put('tienda-activa', [ActiveStoreController::class, 'activate'])
            ->middleware('permission:store.select')
            ->name('api.tienda-activa');

        // El SELECTOR DE CLIENTES de la caja: los clientes con ficha en la
        // tienda activa, con su saldo derivado.
        Route::get('caja/clientes', [PosController::class, 'clientes'])
            ->middleware('permission:pos.access')
            ->name('api.caja.clientes');
    });

    // El PLAN DE CUENTAS de la tienda: el catalogo de cuentas con el rol que
    // cada una cumple, y la edicion de ese rol.
    //
    // LA REGLA que separa las dos cosas: *las PAGINAS son Inertia y las
    // ESCRITURAS son JSON*. La pantalla se pide con un GET y se dibuja en el
    // navegador; la edicion del rol viaja por la API, con el mismo contrato
    // de siempre (422 con `{"errorMsg": "..."}`).
    //
    // Y EL PLAN ES POR TIENDA: la pantalla enseña el plan de la tienda
    // activa, y editarlo no toca el de las demas.
    Route::get('contabilidad/cuentas', [ChartOfAccountsController::class, 'index'])
        ->middleware('permission:accounting.read')
        ->name('contabilidad.cuentas.index');

    // La AUDITORIA DE NEGOCIO: quien hizo que, sobre que y desde donde.
    //
    // Y SOLO SE LEE: las filas son append-only, asi que esta pantalla no
    // tiene ni edicion ni borrado. Solo filtra, pagina y muestra.
    Route::get('contabilidad/auditoria', [AuditLogController::class, 'index'])
        ->middleware('permission:audit.read')
        ->name('contabilidad.auditoria.index');

    // EL MODULO DE GASTOS, INGRESOS Y BANCA: las tres pantallas y sus
    // escrituras.
    //
    // LA REGLA que separa las dos cosas: *las PAGINAS son Inertia y las
    // ESCRITURAS son JSON*. La pantalla se pide con un GET y se dibuja en el
    // navegador; lo que se escribe (el alta y la anulacion) viaja por la API,
    // con el mismo contrato de siempre (422 con `{"errorMsg": "..."}`).
    //
    // Y CADA ESCRITURA TIENE SU PERMISO, y no son los mismos: quien registra
    // el gasto NO lo anula (anular es una correccion de supervision), y quien
    // registra un movimiento bancario no lo deshace (un movimiento se
    // compensa con el movimiento contrario).
    Route::get('contabilidad/gastos', [ExpenseController::class, 'index'])
        ->middleware('permission:expense.read')
        ->name('contabilidad.gastos.index');
    Route::get('contabilidad/ingresos', [IncomeController::class, 'index'])
        ->middleware('permission:income.read')
        ->name('contabilidad.ingresos.index');
    Route::get('contabilidad/banca', [BankMovementController::class, 'index'])
        ->middleware('permission:banking.read')
        ->name('contabilidad.banca.index');

    Route::prefix('api')->group(function () {
        // El ROL de una cuenta en la tienda activa: se asigna o se quita. Un
        // rol `null` quita el rol de la cuenta.
        Route::put('contabilidad/cuentas/{account}/rol', [ChartOfAccountsController::class, 'updateRole'])
            ->whereNumber('account')
            ->middleware('permission:accounting.update')
            ->name('api.contabilidad.cuentas.rol.update');

        // El CATALOGO de cuentas se mantiene desde la aplicacion: la cuenta
        // entra (POST), se apaga (POST /desactivar), se enciende (POST
        // /encender) y sale (DELETE) si nunca se ha usado.
        //
        // UNA CUENTA CON HISTORIA NO SE BORRA: se apaga. Y el rechazo dice
        // QUE hacer, con el 422 de siempre (`{"errorMsg": "..."}`).
        Route::post('contabilidad/cuentas', [ChartOfAccountsController::class, 'store'])
            ->middleware('permission:accounting.create')
            ->name('api.contabilidad.cuentas.store');
        Route::post('contabilidad/cuentas/{account}/desactivar', [ChartOfAccountsController::class, 'deactivate'])
            ->whereNumber('account')
            ->middleware('permission:accounting.update')
            ->name('api.contabilidad.cuentas.desactivar');
        Route::post('contabilidad/cuentas/{account}/encender', [ChartOfAccountsController::class, 'activate'])
            ->whereNumber('account')
            ->middleware('permission:accounting.update')
            ->name('api.contabilidad.cuentas.encender');
        Route::delete('contabilidad/cuentas/{account}', [ChartOfAccountsController::class, 'destroy'])
            ->whereNumber('account')
            ->middleware('permission:accounting.delete')
            ->name('api.contabilidad.cuentas.destroy');

        // EL GASTO: el alta y la anulacion.
        //
        // EL ALTA escribe el gasto Y su asiento (el gasto NACE en `expenses`
        // y el asiento es la consecuencia), y la ANULACION lo MARCA con su
        // motivo y escribe el ajuste.
        Route::post('contabilidad/gastos', [ExpenseController::class, 'store'])
            ->middleware('permission:expense.create')
            ->name('api.contabilidad.gastos.store');
        Route::post('contabilidad/gastos/{expense}/anular', [ExpenseController::class, 'cancel'])
            ->whereNumber('expense')
            ->middleware('permission:expense.cancel')
            ->name('api.contabilidad.gastos.cancel');

        // EL INGRESO: el alta y la anulacion, con las mismas reglas que el
        // gasto.
        Route::post('contabilidad/ingresos', [IncomeController::class, 'store'])
            ->middleware('permission:income.create')
            ->name('api.contabilidad.ingresos.store');
        Route::post('contabilidad/ingresos/{income}/anular', [IncomeController::class, 'cancel'])
            ->whereNumber('income')
            ->middleware('permission:income.cancel')
            ->name('api.contabilidad.ingresos.cancel');

        // EL MOVIMIENTO BANCARIO: el alta. Un movimiento no se "anula": se
        // compensa con el movimiento contrario, que es un hecho nuevo.
        Route::post('contabilidad/banca', [BankMovementController::class, 'store'])
            ->middleware('permission:banking.create')
            ->name('api.contabilidad.banca.store');
    });

    // El CATALOGO: el maestro de productos y su precio por tienda. El
    // listado, el alta, la ficha y la API de precios.
    //
    // El ALTA y la EDICION van por POST y PUT: escriben el maestro y la
    // ficha de la tienda activa con Eloquent y con validacion, como
    // cualquier CRUD de Laravel.
    Route::get('catalogo', [CatalogController::class, 'index'])
        ->middleware('permission:catalog.read')
        ->name('catalogo.index');
    Route::get('catalogo/nuevo', [CatalogController::class, 'create'])
        ->middleware('permission:catalog.create')
        ->name('catalogo.create');
    Route::post('catalogo', [CatalogController::class, 'store'])
        ->middleware('permission:catalog.create')
        ->name('catalogo.store');
    Route::get('catalogo/{product}', [CatalogController::class, 'show'])
        ->whereNumber('product')
        ->middleware('permission:catalog.read')
        ->name('catalogo.show');
    Route::put('catalogo/{product}', [CatalogController::class, 'update'])
        ->whereNumber('product')
        ->middleware('permission:catalog.update')
        ->name('catalogo.update');

    // El PRECIO POR TIENDA: la API que usa la caja y que edita el precio de
    // una tienda concreta.
    Route::get('catalogo/{product}/precios', [CatalogController::class, 'prices'])
        ->whereNumber('product')
        ->middleware('permission:catalog.read')
        ->name('catalogo.precios');
    Route::put('catalogo/{product}/precios', [CatalogController::class, 'updatePrices'])
        ->whereNumber('product')
        ->middleware('permission:catalog.price')
        ->name('catalogo.precios.update');
});

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';
require __DIR__.'/administration.php';
require __DIR__.'/printing.php';
require __DIR__.'/fiscal.php';
require __DIR__.'/purchasing.php';
require __DIR__.'/inventory.php';
require __DIR__.'/installments.php';
require __DIR__.'/taxonomies.php';
require __DIR__.'/numeration.php';
