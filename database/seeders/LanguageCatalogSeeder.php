<?php

namespace Database\Seeders;

use App\Support\I18n\TranslationCatalog;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * El CATALOGO de la i18n: el copy de la aplicacion, como DATO.
 *
 * REGLA que fija este seeder: *el copy no vive en el codigo*. El ingles es
 * la FUENTE (es el texto que la aplicacion escribia a pelo antes de que el
 * catalogo existiera) y el espanol es la TRADUCCION: espanol natural, CON
 * acentos. El estilo en mayusculas sin acentos era el de la tabla del legacy,
 * y este repositorio escribe espanol natural.
 *
 * Y EL CATALOGO ESTA EN LA BASE, no en un directorio de ficheros: las tablas
 * `languages` y `language_translations` (M25) ya existen, y no se sembraban ni
 * se consultaban. Un `lang/` seria una SEGUNDA verdad del copy, y la verdad
 * del copy es la base.
 *
 * EL ESPACIO DE CLAVES es por area (`pos.*`, `sales.*`, `cash.*`, `common.*`)
 * y es COMPARTIDO con el frontend: `pos.cart.title` es la misma clave en PHP
 * y en TSX. Y una clave que no esta sembrada NO es un error: el motor la
 * resuelve contra el idioma de respaldo y, si tampoco esta, muestra la clave.
 *
 * LA ESCRITURA pasa por `TranslationCatalog::write()`, que es la UNICA via de
 * escritura del catalogo: asi la cache se invalida siempre. Un seeder que
 * escribiera a pelo dejaria la cache mintiendo, y la cache mintiendo es un
 * texto viejo en pantalla.
 */
class LanguageCatalogSeeder extends Seeder
{
    /**
     * Siembra los idiomas y sus traducciones.
     *
     * Es IDEMPOTENTE: el `upsert` se apoya en la restriccion unica, asi que
     * sembrar dos veces actualiza las mismas filas y no duplica ninguna.
     */
    public function run(): void
    {
        $catalogo = app(TranslationCatalog::class);
        $ahora = now();

        // 1. Los IDIOMAS: el ingles (la fuente) y el espanol (la traduccion).
        foreach ($this->idiomas() as $slug => $nombre) {
            DB::table('languages')->upsert(
                [
                    'slug' => $slug,
                    'name' => $nombre,
                    'code' => $slug,
                    'created_at' => $ahora,
                    'updated_at' => $ahora,
                ],
                ['slug'],
                ['name', 'code', 'updated_at']
            );
        }

        // 2. Las TRADUCCIONES, idioma por idioma. El catalogo se siembra en
        //    PARES (ingles, espanol) para que la traduccion se revise de un
        //    vistazo: una traduccion suelta en otro fichero es una traduccion
        //    que nadie revisa.
        $ingles = [];
        $espanol = [];

        foreach ($this->catalogo() as $clave => $par) {
            $ingles[$clave] = $par[0];
            $espanol[$clave] = $par[1];
        }

        $catalogo->write('en', $ingles);
        $catalogo->write('es', $espanol);
    }

    /**
     * Los IDIOMAS del catalogo: `slug => nombre`.
     *
     * Y EL ORDEN es el del PAR: el primer idioma es el INGLES (la fuente) y el
     * segundo es el ESPANOL (la traduccion), que es el orden de los pares de
     * `catalogo()`. Los dos son la MISMA verdad, y por eso el indice del
     * idioma sale de aqui y no de una lista aparte.
     *
     * @return array<string, string>
     */
    public function idiomas(): array
    {
        return [
            'en' => 'English',
            'es' => 'Español',
        ];
    }

    /**
     * EL CATALOGO DEL CODIGO, en un idioma: las claves y sus textos.
     *
     * REGLA que fija este metodo: *el catalogo del CODIGO es el de este
     * fichero*. El copy vive aqui, y lo que se SIEMBRA es lo que el codigo
     * DECLARA. Y ESTE METODO LO HACE LEGIBLE: el que vigila que la base de
     * una instalacion tenga el catalogo del codigo (la del E2E, la de un
     * despliegue) necesita saber QUE claves declara el codigo, y contarlas a
     * mano en el fichero no es una garantia.
     *
     * Y UN IDIOMA QUE NO ESTA DECLARADO DEVUELVE UN CATALOGO VACIO: un idioma
     * que el codigo no declara no tiene copy, y el que lo pida tiene que
     * enterarse.
     *
     * @return array<string, string>
     */
    public function catalogoDe(string $locale): array
    {
        $posiciones = array_flip(array_keys($this->idiomas()));

        $indice = $posiciones[$locale] ?? null;

        if ($indice === null) {
            return [];
        }

        $catalogo = [];

        foreach ($this->catalogo() as $clave => $par) {
            $catalogo[$clave] = $par[$indice];
        }

        return $catalogo;
    }

    /**
     * EL CATALOGO: `clave => [ingles, espanol]`.
     *
     * @return array<string, array{0: string, 1: string}>
     */
    private function catalogo(): array
    {
        return [
            // ---------------------------------------------------------------
            // `common.*`: lo que se repite en varias pantallas del mostrador.
            // ---------------------------------------------------------------
            'common.cancel' => ['Cancel', 'Cancelar'],
            'common.reason' => ['Reason', 'Motivo'],
            'common.quantity' => ['Quantity', 'Cantidad'],
            'common.total' => ['Total', 'Total'],
            'common.subtotal' => ['Subtotal', 'Subtotal'],
            'common.tax' => ['Tax', 'Impuesto'],
            'common.discount' => ['Discount', 'Descuento'],
            'common.rounding_adjustment' => ['Rounding adjustment', 'Ajuste de redondeo'],
            'common.status' => ['Status', 'Estado'],
            'common.date' => ['Date', 'Fecha'],
            'common.customer' => ['Customer', 'Cliente'],
            'common.product' => ['Product', 'Producto'],
            'common.sale' => ['Sale', 'Venta'],
            'common.payment_method' => ['Payment method', 'Medio de pago'],
            'common.type' => ['Type', 'Tipo'],
            'common.received' => ['Received', 'Recibido'],
            'common.applied' => ['Applied', 'Aplicado'],
            'common.change' => ['Change', 'Cambio'],
            'common.payment' => ['Payment', 'Pago'],
            'common.none' => ['None', 'Ninguna'],
            'common.pending' => ['Pending', 'Pendiente'],
            'common.rejected' => ['Rejected', 'Rechazada'],
            'common.cancelled' => ['Cancelled', 'Cancelada'],
            'common.voided' => ['Voided', 'Anulada'],
            'common.walk_in_customer' => ['Walk-in customer', 'Cliente de mostrador'],
            'common.searching' => ['Searching…', 'Buscando…'],
            'common.retrying' => ['Retrying…', 'Reintentando…'],
            'common.queueing' => ['Queueing…', 'Encolando…'],
            'common.sending' => ['Sending…', 'Enviando…'],
            'common.requesting' => ['Requesting…', 'Solicitando…'],
            'common.rejecting' => ['Rejecting…', 'Rechazando…'],
            'common.cancelling' => ['Cancelling…', 'Cancelando…'],
            'common.voiding' => ['Voiding…', 'Anulando…'],
            'common.opening' => ['Opening…', 'Abriendo…'],
            'common.closing' => ['Closing…', 'Cerrando…'],
            'common.reopening' => ['Reopening…', 'Reabriendo…'],
            'common.exit' => ['Exit', 'Salir'],
            'common.settings' => ['Settings', 'Ajustes'],
            'common.log_out' => ['Log out', 'Cerrar sesión'],
            'common.active_store' => ['Active store', 'Tienda activa'],
            'common.store_switch_error' => ['The store could not be changed.', 'No se pudo cambiar la tienda.'],
            'common.platform' => ['Platform', 'Plataforma'],
            'common.language' => ['Language', 'Idioma'],
            'common.language_error' => [
                'The language could not be changed.',
                'No se pudo cambiar el idioma.',
            ],
            'common.language_hint' => [
                'The language of the interface.',
                'El idioma de la interfaz.',
            ],

            // El VOCABULARIO fiscal: el estado del comprobante de la venta.
            'common.fiscal.issued' => ['Issued', 'Emitido'],
            'common.fiscal.failed' => ['Failed', 'Fallido'],
            'common.fiscal.not_emitted' => ['Not issued', 'No emitido'],

            // El VOCABULARIO de la impresion: el estado del papel y el motivo
            // de que no saliera.
            'common.print.queued' => ['Queued', 'Encolado'],
            'common.print.not_queued' => ['Not queued', 'No encolado'],
            'common.print.job.claimed' => ['Claimed', 'Reclamado'],
            'common.print.job.printing' => ['Printing', 'Imprimiendo'],
            'common.print.job.printed' => ['Printed', 'Impreso'],
            'common.print.job.failed' => ['Failed', 'Fallido'],
            'common.print.job.cancelled' => ['Cancelled', 'Cancelado'],
            'common.print.reason.auto_print_disabled' => [
                'This store does not print automatically',
                'Esta tienda no imprime automáticamente',
            ],
            'common.print.reason.no_destination' => [
                'This store has no active print destination',
                'Esta tienda no tiene destino de impresión activo',
            ],
            'common.print.reason.ambiguous_destination' => [
                'This store has more than one print destination',
                'Esta tienda tiene más de un destino de impresión',
            ],
            'common.print.reason.no_document' => [
                'The sale has no fiscal document',
                'La venta no tiene comprobante fiscal',
            ],
            'common.print.reason.document_not_issued' => [
                'The fiscal document was not issued',
                'El comprobante fiscal no fue emitido',
            ],
            'common.print.reason.dispatch_failed' => [
                'The print destination could not compose the ticket',
                'El destino de impresión no pudo componer el ticket',
            ],

            // ---------------------------------------------------------------
            // `dashboard.*`: el copy del PANEL del negocio.
            //
            // El area es el PREFIJO de la clave, y el panel declara las suyas
            // (`resources/js/lib/i18n-areas.json`). Lo que el panel REUTILIZA
            // del `common` (la tienda, la fecha de negocio, el total, el
            // impuesto, las existencias, la diferencia, la anulación) no se
            // repite aquí: lo que se dice una vez se dice una vez.
            //
            // Y POR QUE EL PANEL TIENE SU PROPIA AREA y no toma la del `cash`:
            // la del `cash` son 91 claves de la pantalla de la caja del día, y
            // el panel solo necesita tres palabras del estado. Pedir el área
            // entera para tres palabras es pagar el copy de otra pantalla.
            // ---------------------------------------------------------------
            'dashboard.sales_of_the_day' => ['Sales of the day', 'Ventas del día'],
            'dashboard.cash_of_the_day' => ['Cash of the day', 'Efectivo del día'],
            'dashboard.day_state_open' => ['Open', 'Abierta'],
            'dashboard.day_state_closed' => ['Closed', 'Cerrada'],
            'dashboard.day_state_not_opened' => ['Not opened', 'No abierta'],
            'dashboard.running_balance' => ['Running balance', 'Saldo en curso'],
            'dashboard.opening_balance' => ['Opening balance', 'Saldo de partida'],
            'dashboard.no_cash_account' => [
                'The chart of accounts of this store does not declare a cash account, so the panel cannot tell what the drawer holds.',
                'El plan de cuentas de esta tienda no declara una cuenta de efectivo, así que el panel no puede decir qué hay en la gaveta.',
            ],
            'dashboard.nothing_is_running_out' => [
                'Nothing is running out in this store.',
                'Nada se está agotando en esta tienda.',
            ],
            'dashboard.no_void_requests' => [
                'There is no pending void request in this store.',
                'No hay solicitudes de anulación pendientes en esta tienda.',
            ],
            'dashboard.below_threshold' => [
                'below the threshold of {threshold}',
                'por debajo del umbral de {threshold}',
            ],

            // ---------------------------------------------------------------
            // `auth.*`: los mensajes de la puerta de entrada.
            //
            // Antes estos textos salian del `__()` de Laravel, que no tiene
            // ficheros de los que partir: la pantalla mostraba la clave en
            // crudo (`auth.failed`). Ahora salen del catalogo.
            // ---------------------------------------------------------------
            'auth.failed' => [
                'These credentials do not match our records.',
                'Estas credenciales no coinciden con nuestros registros.',
            ],
            'auth.throttle' => [
                'Too many login attempts. Please try again in {seconds} seconds.',
                'Demasiados intentos de acceso. Inténtalo de nuevo en {seconds} segundos.',
            ],
            'auth.password' => [
                'The provided password is incorrect.',
                'La contraseña es incorrecta.',
            ],
            'auth.reset_link_sent' => [
                'A reset link will be sent if the account exists.',
                'Se enviará un enlace de restablecimiento si la cuenta existe.',
            ],
            'auth.password_reset' => [
                'Your password has been reset.',
                'Tu contraseña ha sido restablecida.',
            ],
            'auth.password_token' => [
                'This password reset token is invalid.',
                'El token de restablecimiento no es válido.',
            ],
            'auth.password_user' => [
                'We cannot find a user with that email address.',
                'No encontramos ningún usuario con ese correo.',
            ],
            'auth.password_throttled' => [
                'Please wait before retrying.',
                'Espera un momento antes de volver a intentarlo.',
            ],
            'auth.password_failed' => [
                'The password could not be reset.',
                'No se pudo restablecer la contraseña.',
            ],

            // ---------------------------------------------------------------
            // `pos.*`: la CAJA, la pantalla del mostrador.
            // ---------------------------------------------------------------
            'pos.title' => ['Point of sale', 'Punto de venta'],
            'pos.search_placeholder' => ['Search by name or code', 'Buscar por nombre o código'],
            'pos.no_products' => [
                'There are no products to sell here.',
                'No hay productos para vender aquí.',
            ],
            'pos.service' => ['Service', 'Servicio'],
            'pos.in_stock' => ['{amount} in stock', '{amount} en existencia'],
            'pos.cart.title' => ['Cart', 'Carrito'],
            'pos.cart.clear' => ['Clear', 'Vaciar'],
            'pos.cart.empty' => [
                'Tap a product to start the sale.',
                'Toca un producto para empezar la venta.',
            ],
            'pos.cart.remove' => ['Remove {name}', 'Quitar {name}'],
            'pos.cart.one_unit_less' => ['One unit less', 'Una unidad menos'],
            'pos.cart.one_unit_more' => ['One unit more', 'Una unidad más'],
            'pos.cart.quantity' => ['Quantity', 'Cantidad'],
            'pos.cart.discount_short' => ['Disc.', 'Desc.'],
            'pos.cart.discount' => ['Discount', 'Descuento'],
            'pos.totals.subtotal' => ['Subtotal', 'Subtotal'],
            'pos.totals.discount_applied' => ['Discount applied', 'Descuento aplicado'],
            'pos.totals.tax' => ['Tax', 'Impuesto'],
            'pos.totals.rounding_adjustment' => ['Rounding adjustment', 'Ajuste de redondeo'],
            'pos.totals.total' => ['Total', 'Total'],
            'pos.totals.error' => [
                'The total could not be calculated: {error}. The sale cannot be charged.',
                'No se pudo calcular el total: {error}. No se puede cobrar la venta.',
            ],
            'pos.customer.title' => ['Customer', 'Cliente'],
            'pos.customer.none' => [
                'This sale has no customer.',
                'Esta venta no tiene cliente.',
            ],
            'pos.customer.due' => ['Due: {amount}', 'Debe: {amount}'],
            'pos.customer.remove' => ['Remove', 'Quitar'],
            'pos.customer.button' => ['Customer', 'Cliente'],
            'pos.customer.description' => [
                'Search by name or document. Only the customers with a sheet in this store are offered: the credit of a customer is per store.',
                'Busca por nombre o documento. Solo se ofrecen los clientes con ficha en esta tienda: el crédito de un cliente es por tienda.',
            ],
            'pos.customer.search_placeholder' => [
                'Search by name or document',
                'Buscar por nombre o documento',
            ],
            'pos.customer.not_found' => [
                'There is no customer with that name or document.',
                'No hay ningún cliente con ese nombre o documento.',
            ],
            'pos.customer.choose' => ['Choose', 'Elegir'],
            'pos.payment.to_charge' => ['To charge', 'A cobrar'],
            'pos.payment.on_credit' => ['On credit', 'A crédito'],
            'pos.payment.received' => ['Received', 'Recibido'],
            'pos.payment.credit_note' => [
                'There is no money to count: the whole total goes to the account of the customer.',
                'No hay dinero que contar: el total entero va a la cuenta del cliente.',
            ],
            'pos.payment.change' => ['Change', 'Cambio'],
            'pos.payment.short' => [
                'The amount received is less than the total.',
                'El importe recibido es menor que el total.',
            ],
            'pos.payment.method_placeholder' => ['Payment method', 'Medio de pago'],
            'pos.payment.charge_on_credit' => ['Charge on credit', 'Cobrar a crédito'],
            'pos.payment.charge' => ['Charge', 'Cobrar'],
            'pos.charge.no_total' => [
                'There is no total to charge yet.',
                'Todavía no hay un total que cobrar.',
            ],
            'pos.charge.no_method' => ['Choose a payment method.', 'Elige un medio de pago.'],
            // La CAJA DEL DIA, desde el mostrador: el aviso que aparece
            // cuando la caja del dia NO esta abierta, y el texto del enlace
            // que la abre. Son DOS claves porque el aviso sale siempre y el
            // enlace solo cuando el usuario puede abrir la caja.
            //
            // Y EL AVISO TIENE TRES ESTADOS, y cada uno dice lo suyo: el dia
            // que NUNCA se abrio no es el dia que YA se cerro. El primero se
            // puede abrir (y el enlace lo abre); el segundo NO, y el aviso lo
            // dice, y dice que reabrirlo es `cash_day.reopen` (un permiso
            // distinto, del contador). Un aviso que promete una accion que no
            // se puede hacer es una trampa.
            'pos.register.not_opened_notice' => [
                'The register of the day is not open.',
                'La caja del día no está abierta.',
            ],
            'pos.register.open_link' => ['Open the register of the day', 'Abrir la caja del día'],
            'pos.register.closed_notice' => [
                'The register of the day is closed.',
                'La caja del día está cerrada.',
            ],
            'pos.register.closed_cannot_open' => [
                'It cannot be opened.',
                'No se puede abrir.',
            ],
            'pos.register.closed_reopen_permission' => [
                'Reopening it requires the permission cash_day.reopen.',
                'Reabrirla requiere el permiso cash_day.reopen.',
            ],
            'pos.register.reopen_link' => ['Reopen the register of the day', 'Reabrir la caja del día'],
            // El PEDIDO EN ESPERA: el carrito que el cliente deja a medias y el
            // cajero aparta para recuperar despues.
            'pos.holding.button' => ['Held orders', 'Pedidos en espera'],
            'pos.holding.hold_button' => ['Hold the cart', 'Apartar el carrito'],
            'pos.holding.list_title' => ['Held orders', 'Pedidos en espera'],
            'pos.holding.list_description' => [
                'The held orders of this store, waiting to be resumed.',
                'Los pedidos en espera de esta tienda, esperando a que se recuperen.',
            ],
            'pos.holding.empty' => [
                'There are no held orders right now.',
                'No hay pedidos en espera ahora mismo.',
            ],
            'pos.holding.resume' => ['Resume', 'Recuperar'],
            'pos.holding.discard' => ['Discard', 'Descartar'],
            'pos.holding.discard_confirm' => [
                'Discard this held order? The cart it holds is lost.',
                '¿Descartar este pedido en espera? Se pierde el carrito que guarda.',
            ],
            'pos.holding.hold_title' => ['Hold the cart', 'Apartar el carrito'],
            'pos.holding.hold_description' => [
                'The cart is saved with the prices of right now, and it can be resumed later.',
                'El carrito se guarda con los precios de ahora, y se puede recuperar más tarde.',
            ],
            'pos.holding.note_label' => ['Note', 'Nota'],
            'pos.holding.note_placeholder' => ['How should we call it?', '¿Cómo lo llamamos?'],
            'pos.holding.confirm_hold' => ['Hold', 'Apartar'],
            'pos.holding.held_notice' => [
                'The cart was held as {reference}.',
                'El carrito quedó apartado como {reference}.',
            ],
            'pos.holding.resumed_notice' => [
                'The held order {reference} was resumed: check the prices before charging.',
                'El pedido en espera {reference} se recuperó: revisa los precios antes de cobrar.',
            ],
            'pos.holding.discarded_notice' => [
                'The held order {reference} was discarded.',
                'El pedido en espera {reference} se descartó.',
            ],
            'pos.holding.price_changed_title' => ['The price changed', 'El precio cambió'],
            'pos.holding.price_changed_line' => [
                '{product}: it was {was} and now it is {now}.',
                '{product}: estaba a {was} y ahora está a {now}.',
            ],
            'pos.holding.price_not_sold_line' => [
                '{product}: it was {was}, and it is not sold in this store any more.',
                '{product}: estaba a {was} y ya no se vende en esta tienda.',
            ],
            'pos.holding.expires_on' => ['Expires on {date}', 'Caduca el {date}'],
            'pos.holding.no_customer' => ['No customer', 'Sin cliente'],
            'pos.holding.lines_count' => ['{count} lines', '{count} líneas'],
            'pos.holding.status_held' => ['Held', 'Apartado'],
            'pos.holding.status_resumed' => ['Resumed', 'Recuperado'],
            'pos.holding.reference' => ['Reference', 'Referencia'],
            'pos.holding.cliente_invalido' => [
                'The customer of the held order is not valid.',
                'El cliente del pedido en espera no es válido.',
            ],
            'pos.holding.pedido_invalido' => [
                'The held order that is resumed is not valid.',
                'El pedido en espera que se recupera no es válido.',
            ],
            'pos.holding.titulo_invalido' => [
                'The note of the held order is not valid.',
                'La nota del pedido en espera no es válida.',
            ],
            // LA COTIZACION: el documento que se le ofrece al cliente, con su
            // numero y su fecha de validez, y que se convierte en venta cuando
            // se acepta.
            //
            // Y EL AVISO DE SUS PRECIOS NO ES EL DEL PEDIDO EN ESPERA: aqui el
            // precio es el COMPROMETIDO, y por eso el aviso dice de que
            // cotizacion son, y no que "el precio cambio".
            'pos.quotation.button' => ['Quotations', 'Cotizaciones'],
            'pos.quotation.quote_button' => ['Quote the cart', 'Cotizar el carrito'],
            'pos.quotation.list_title' => ['Quotations', 'Cotizaciones'],
            'pos.quotation.list_description' => [
                'The quotations of this store, waiting to be charged.',
                'Las cotizaciones de esta tienda, esperando a que se cobren.',
            ],
            'pos.quotation.empty' => [
                'There are no quotations right now.',
                'No hay cotizaciones ahora mismo.',
            ],
            'pos.quotation.issue_title' => ['Quote the cart', 'Cotizar el carrito'],
            'pos.quotation.issue_description' => [
                'The quotation gets its own number and its own validity date.',
                'La cotización tiene su propio número y su propia fecha de validez.',
            ],
            'pos.quotation.valid_until_label' => ['Valid until', 'Válida hasta'],
            'pos.quotation.issue_confirm' => ['Quote', 'Cotizar'],
            'pos.quotation.issued_notice' => [
                'The quotation {reference} was issued, valid until {date}.',
                'La cotización {reference} quedó emitida, válida hasta {date}.',
            ],
            'pos.quotation.prices_notice' => [
                'These are the prices of the quotation {reference}: they are the committed ones.',
                'Estos son los precios de la cotización {reference}: son los comprometidos.',
            ],
            'pos.quotation.expired_notice' => [
                'The quotation {reference} expired on {date}: it can still be charged.',
                'La cotización {reference} caducó el {date}: todavía se puede cobrar.',
            ],
            'pos.quotation.reference' => ['Quotation', 'Cotización'],
            'pos.quotation.valid_until' => ['Valid until {date}', 'Válida hasta {date}'],
            'pos.quotation.lines_count' => ['{count} lines', '{count} líneas'],
            'pos.quotation.load' => ['Load', 'Cargar'],
            'pos.quotation.no_customer' => ['No customer', 'Sin cliente'],
            'pos.quotation.status_issued' => ['Issued', 'Emitida'],
            'pos.quotation.status_expired' => ['Expired', 'Caducada'],
            'pos.quotation.charged_from' => [
                'Charged from the quotation {reference}.',
                'Cobrada a nombre de la cotización {reference}.',
            ],
            'pos.quotation.needs_customer' => [
                'A quotation is a document for a customer: choose the customer first.',
                'Una cotización es un documento para un cliente: elige primero el cliente.',
            ],
            'pos.quotation.needs_cart' => [
                'There is nothing to quote.',
                'No hay nada que cotizar.',
            ],
            'pos.quotation.prices_locked' => [
                'The prices of a quotation are the committed ones: they cannot be changed here.',
                'Los precios de una cotización son los comprometidos: aquí no se pueden cambiar.',
            ],
            'pos.quotation.con_pedido' => [
                'A sale does not come from a held order and a quotation at the same time.',
                'Una venta no viene de un pedido en espera y de una cotización a la vez.',
            ],
            // LAS TARJETAS DE REGALO: el valor que la tienda tiene en la
            // gaveta y que NO es suyo hasta que la tarjeta se gaste.
            'pos.pago.tarjeta_sin_numero' => [
                'Write the number of the gift card.',
                'Escribe el número de la tarjeta de regalo.',
            ],
            'pos.payment.gift_card_covers' => ['The card covers', 'La tarjeta cubre'],
            'pos.payment.gift_card_no' => ['Card number', 'Número de tarjeta'],
            'pos.payment.gift_card_note' => [
                'The money of a gift card is already in the drawer: paying with it moves a liability of the store, not the cash.',
                'El dinero de una tarjeta de regalo ya está en la gaveta: pagar con ella mueve un pasivo de la tienda, no el efectivo.',
            ],
            'pos.payment.gift_card_missing' => [
                'Write the number of the gift card.',
                'Escribe el número de la tarjeta de regalo.',
            ],
            'pos.gift_card.button' => ['Gift cards', 'Tarjetas de regalo'],
            'pos.gift_card.list_title' => ['Gift cards', 'Tarjetas de regalo'],
            'pos.gift_card.list_description' => [
                'The gift cards of this store, with their balance and what they are worth.',
                'Las tarjetas de regalo de esta tienda, con su saldo y lo que valen.',
            ],
            'pos.gift_card.empty' => [
                'There are no gift cards right now.',
                'No hay tarjetas de regalo ahora mismo.',
            ],
            'pos.gift_card.balance' => ['Balance', 'Saldo'],
            'pos.gift_card.paid' => ['Paid', 'Pagado'],
            'pos.gift_card.expires_at' => ['Expires on {date}', 'Caduca el {date}'],
            'pos.gift_card.no_expiry' => ['No expiry', 'Sin caducidad'],
            'pos.gift_card.status_active' => ['Active', 'Activa'],
            'pos.gift_card.status_cancelled' => ['Cancelled', 'Cancelada'],
            'pos.gift_card.topup' => ['Top up', 'Recargar'],
            'pos.gift_card.cancel' => ['Cancel', 'Cancelar'],
            'pos.gift_card.print' => ['Print balance', 'Imprimir saldo'],
            'pos.gift_card.sell' => ['Sell a gift card', 'Vender una tarjeta'],
            'pos.gift_card.sell_title' => ['Sell a gift card', 'Vender una tarjeta de regalo'],
            'pos.gift_card.sell_description' => [
                'The customer pays the price and the card is granted the value. The difference is a promotion: a marketing expense of the store.',
                'El cliente paga el precio y a la tarjeta se le concede el valor. La diferencia es la promoción: un gasto de marketing de la tienda.',
            ],
            'pos.gift_card.paid_amount' => ['Amount paid', 'Importe pagado'],
            'pos.gift_card.granted_amount' => ['Value granted', 'Valor concedido'],
            'pos.gift_card.expires_label' => ['Expires on', 'Caduca el'],
            'pos.gift_card.sell_confirm' => ['Sell', 'Vender'],
            'pos.gift_card.sold_notice' => [
                'The gift card {card} was sold with a balance of {balance}.',
                'La tarjeta de regalo {card} se vendió con un saldo de {balance}.',
            ],
            'pos.gift_card.topup_title' => ['Top up a gift card', 'Recargar una tarjeta de regalo'],
            'pos.gift_card.topup_description' => [
                'The card {card} gets more value, and the money goes into the drawer.',
                'La tarjeta {card} vale más, y el dinero entra en la gaveta.',
            ],
            'pos.gift_card.topup_amount' => ['Amount to add', 'Importe a añadir'],
            'pos.gift_card.topup_confirm' => ['Top up', 'Recargar'],
            'pos.gift_card.topped_notice' => [
                'The gift card {card} was topped up: its balance is now {balance}.',
                'La tarjeta de regalo {card} se recargó: su saldo ahora es {balance}.',
            ],
            'pos.gift_card.cancel_title' => ['Cancel the gift card', 'Cancelar la tarjeta de regalo'],
            'pos.gift_card.cancel_description' => [
                'The card {card} is not deleted: it is cancelled, and the destination of its balance is written.',
                'La tarjeta {card} no se borra: se cancela, y el destino de su saldo queda escrito.',
            ],
            'pos.gift_card.cancel_reason' => ['Reason', 'Motivo'],
            'pos.gift_card.cancel_confirm' => ['Cancel the card', 'Cancelar la tarjeta'],
            'pos.gift_card.cancelled_notice' => [
                'The gift card {card} was cancelled.',
                'La tarjeta de regalo {card} se canceló.',
            ],
            'pos.summary.title' => ['Sale completed', 'Venta completada'],
            'pos.summary.description' => [
                'The sale was written and the numbers were reserved.',
                'La venta se escribió y los números quedaron reservados.',
            ],
            'pos.summary.document' => ['Document', 'Documento'],
            'pos.summary.control_number' => ['Control number', 'Número de control'],
            'pos.summary.total' => ['Total', 'Total'],
            'pos.summary.change' => ['Change', 'Cambio'],
            'pos.summary.status' => ['Status', 'Estado'],
            'pos.summary.fiscal_status' => ['Fiscal status', 'Estado fiscal'],
            'pos.summary.fiscal_message' => ['Fiscal message', 'Mensaje fiscal'],
            'pos.summary.ticket' => ['Ticket', 'Ticket'],
            'pos.summary.job' => ['job #{id}', 'trabajo n.º {id}'],
            'pos.summary.ticket_reason' => ['Ticket reason', 'Motivo del ticket'],
            'pos.summary.ticket_message' => ['Ticket message', 'Mensaje del ticket'],
            'pos.summary.see_your_tickets' => ['See your tickets', 'Ver tus tickets'],
            'pos.summary.see_print_queue' => ['See the print queue', 'Ver la cola de impresión'],
            'pos.summary.retry_issuance' => ['Retry issuance', 'Reintentar la emisión'],
            'pos.summary.close' => ['Close and continue', 'Cerrar y seguir'],

            // ---------------------------------------------------------------
            // `sales.*`: las ventas y sus detalles.
            // ---------------------------------------------------------------
            'sales.list.title' => ['Sales', 'Ventas'],
            'sales.list.empty' => ['There are no sales yet. Run', 'Todavía no hay ventas. Ejecuta'],
            'sales.list.empty_command' => ['to make one.', 'para hacer una.'],
            'sales.list.number' => ['Number', 'Número'],
            'sales.list.store' => ['Store', 'Tienda'],
            'sales.list.business_date' => ['Business date', 'Fecha de negocio'],
            'sales.list.customer' => ['Customer', 'Cliente'],
            'sales.list.status' => ['Status', 'Estado'],
            'sales.list.fiscal' => ['Fiscal', 'Fiscal'],
            'sales.list.lines' => ['Lines', 'Líneas'],
            'sales.list.total' => ['Total', 'Total'],
            'sales.list.applied' => ['Applied', 'Aplicado'],

            'sales.show.title' => ['Sale #{id}', 'Venta n.º {id}'],
            'sales.show.business_date' => ['Business date', 'Fecha de negocio'],
            'sales.show.customer' => ['Customer', 'Cliente'],
            'sales.show.store' => ['Store', 'Tienda'],
            'sales.show.created_at' => ['Created at', 'Creada el'],
            'sales.show.mismatch_title' => [
                'Payments do not match the sale total',
                'Los pagos no cuadran con el total de la venta',
            ],
            'sales.show.mismatch' => [
                'Applied {applied} against a sale total of {total}',
                'Aplicado {applied} frente a un total de venta de {total}',
            ],
            'sales.show.over_by' => ['over by', 'excedido en'],
            'sales.show.short_by' => ['short by', 'faltante en'],
            'sales.show.pending_requests' => [
                'Pending void requests',
                'Solicitudes de anulación pendientes',
            ],
            'sales.show.request_void' => ['Request the void', 'Solicitar la anulación'],
            'sales.show.reject_request' => ['Reject the request', 'Rechazar la solicitud'],
            'sales.show.cancel_request' => ['Cancel the request', 'Cancelar la solicitud'],
            'sales.show.void_requested' => ['Void the requested sale', 'Anular la venta solicitada'],
            'sales.show.void_sale' => ['Void this sale', 'Anular esta venta'],
            'sales.show.fiscal_document' => ['Fiscal document', 'Comprobante fiscal'],
            'sales.show.fiscal_status' => ['Fiscal status', 'Estado fiscal'],
            'sales.show.control_number' => ['Control number', 'Número de control'],
            'sales.show.document' => ['Document', 'Documento'],
            'sales.show.view_receipt' => ['View receipt', 'Ver el comprobante'],
            'sales.show.retry_issuance' => ['Retry issuance', 'Reintentar la emisión'],
            'sales.show.print_to' => ['Print to {name}', 'Imprimir en {name}'],
            'sales.show.send_receipt' => [
                'Send receipt to the customer',
                'Enviar el comprobante al cliente',
            ],
            'sales.show.voided_sale' => ['Voided sale', 'Venta anulada'],
            'sales.show.voided_at' => ['Voided at', 'Anulada el'],
            // `sales.show.day_closed_*`: la ficha de una venta de un dia
            // cerrado (F3-55). El servidor ya se niega a anularla sin reabrir
            // el dia; la pantalla ofrece el camino.
            'sales.show.day_closed_title' => ['This sale belongs to a CLOSED day', 'Esta venta es de un día CERRADO'],
            'sales.show.day_closed_body' => ['Its Z is the closing that was made: to correct this sale the day has to be reopened, with a reason.', 'Su Z es el cierre que se hizo: para corregir esta venta hay que reabrir el día, con su motivo.'],
            'sales.show.day_closed_link' => ['Open the day of the cash register', 'Abrir el día de la caja'],
            'sales.show.invoice' => ['Invoice', 'Factura'],
            'sales.show.credit_note' => ['Credit note', 'Nota de crédito'],
            'sales.show.credit_note_date' => ['Credit note date', 'Fecha de la nota de crédito'],
            'sales.show.goods_not_returned_title' => [
                'The goods were not returned to the stock',
                'Las mercaderías no volvieron al inventario',
            ],
            'sales.show.goods_not_returned_body' => [
                'This void is fiscal and accounting only: the merchandise stays out of the warehouse and the money stays in the drawer. Returning the merchandise to the exact lot it came from is a separate operation.',
                'Esta anulación es fiscal y contable: la mercadería sigue fuera del almacén y el dinero sigue en la gaveta. Devolver la mercadería al lote exacto del que salió es otra operación.',
            ],
            'sales.show.no_credit_note' => [
                'No credit note: this sale had no issued document, so there was nothing to annul before the authority.',
                'Sin nota de crédito: esta venta no tenía comprobante emitido, así que no había nada que anular ante la autoridad.',
            ],
            'sales.show.void_requested_title' => ['Void requested', 'Anulación solicitada'],
            'sales.show.requested_at' => ['Requested at', 'Solicitada el'],
            'sales.show.requested_by' => ['Requested by', 'Solicitada por'],
            'sales.show.not_voided_yet_title' => [
                'This sale is not voided yet',
                'Esta venta todavía no está anulada',
            ],
            'sales.show.not_voided_yet_body' => [
                'The request is waiting for whoever may void the sales. Its reason is the reason the void will carry.',
                'La solicitud espera a quien pueda anular las ventas. Su motivo es el motivo que llevará la anulación.',
            ],
            'sales.show.rejected_title' => [
                'Void request rejected',
                'Solicitud de anulación rechazada',
            ],
            'sales.show.rejected_at' => ['Rejected at', 'Rechazada el'],
            'sales.show.rejected_by' => ['Rejected by', 'Rechazada por'],
            'sales.show.reason_of_request' => ['Reason of the request', 'Motivo de la solicitud'],
            'sales.show.reason_of_rejection' => ['Reason of the rejection', 'Motivo del rechazo'],
            'sales.show.not_voided_title' => [
                'This sale is not voided',
                'Esta venta no está anulada',
            ],
            'sales.show.not_voided_body' => [
                'The request was rejected, so the sale stays in place. A new request can be made with a new reason, and this one stays in the history of the sale.',
                'La solicitud se rechazó, así que la venta sigue en su sitio. Se puede hacer una solicitud nueva con otro motivo, y esta queda en el historial de la venta.',
            ],
            'sales.show.cancelled_title' => [
                'Void request cancelled',
                'Solicitud de anulación cancelada',
            ],
            'sales.show.cancelled_at' => ['Cancelled at', 'Cancelada el'],
            'sales.show.cancelled_by' => ['Cancelled by', 'Cancelada por'],
            'sales.show.reason_of_cancellation' => [
                'Reason of the cancellation',
                'Motivo de la cancelación',
            ],
            'sales.show.history_title' => [
                'Void request history',
                'Historial de solicitudes de anulación',
            ],
            'sales.show.outcome' => ['Outcome', 'Resultado'],
            'sales.show.outcome_voided' => ['The sale was voided', 'La venta fue anulada'],
            'sales.show.outcome_waiting' => ['Waiting', 'En espera'],
            'sales.show.lines' => ['Lines', 'Líneas'],
            'sales.show.no_lines' => ['This sale has no lines.', 'Esta venta no tiene líneas.'],
            'sales.show.product' => ['Product', 'Producto'],
            'sales.show.unit_price' => ['Unit price', 'Precio unitario'],
            'sales.show.taxable_base' => ['Taxable base', 'Base imponible'],
            'sales.show.tax_rate' => ['Tax rate', 'Alícuota'],
            'sales.show.line_total' => ['Line total', 'Total de la línea'],
            'sales.show.totals' => ['Totals', 'Totales'],
            'sales.show.no_totals' => ['This sale has no totals.', 'Esta venta no tiene totales.'],
            'sales.show.applied_to_sale' => ['Applied to the sale', 'Aplicado a la venta'],
            'sales.show.evidence' => ['Evidence', 'Evidencia'],
            'sales.show.payments' => ['Payments', 'Pagos'],
            'sales.show.no_payments' => ['This sale has no payments.', 'Esta venta no tiene pagos.'],
            'sales.show.credit_is_not_money' => [
                'Credit is not money in the drawer',
                'El crédito no es dinero en la gaveta',
            ],
            'sales.show.ledger_entry' => ['Ledger entry', 'Asiento contable'],
            'sales.show.no_ledger_entry' => [
                'This sale has no ledger entry.',
                'Esta venta no tiene asiento contable.',
            ],
            'sales.show.account' => ['Account', 'Cuenta'],
            'sales.show.debit' => ['Debit', 'Debe'],
            'sales.show.credit' => ['Credit', 'Haber'],
            'sales.show.back' => ['Back to sales', 'Volver a las ventas'],
            'sales.show.request_dialog_title' => [
                'Request the void of this sale',
                'Solicitar la anulación de esta venta',
            ],
            'sales.show.request_dialog_body' => [
                'You are asking whoever may void the sales to undo this one. The reason is required, and it is written in the audit trail with your name: it is the reason the void will carry.',
                'Pides a quien pueda anular las ventas que deshaga esta. El motivo es obligatorio, y queda en la auditoría con tu nombre: es el motivo que llevará la anulación.',
            ],
            'sales.show.request_reason_placeholder' => [
                'Why is this sale being asked to be voided?',
                '¿Por qué se pide anular esta venta?',
            ],
            'sales.show.reject_dialog_title' => [
                'Reject the void request',
                'Rechazar la solicitud de anulación',
            ],
            'sales.show.reject_dialog_body' => [
                'The request is closed with your reason, and the cashier sees it in the sale with your name and the date. The sale is NOT voided: a rejection is "I will not do it", and the void is a different operation.',
                'La solicitud se cierra con tu motivo, y el cajero lo ve en la venta con tu nombre y la fecha. La venta NO está anulada: un rechazo es "no lo voy a hacer", y la anulación es otra operación.',
            ],
            'sales.show.reject_reason_placeholder' => [
                'Why is this void request rejected?',
                '¿Por qué se rechaza esta solicitud de anulación?',
            ],
            'sales.show.cancel_dialog_title' => [
                'Cancel the void request',
                'Cancelar la solicitud de anulación',
            ],
            'sales.show.cancel_dialog_body' => [
                'You take your own request back, with your reason. The sale is NOT voided, and the request stays in the history of the sale.',
                'Retiras tu propia solicitud, con tu motivo. La venta NO está anulada, y la solicitud queda en el historial de la venta.',
            ],
            'sales.show.cancel_reason_placeholder' => [
                'Why are you taking the request back?',
                '¿Por qué retiras la solicitud?',
            ],
            'sales.show.void_dialog_title' => ['Void this sale', 'Anular esta venta'],
            'sales.show.void_dialog_body' => [
                'The invoice is voided and a credit note is issued with its own number in the same series. The reason is required, and it is written in the audit trail with your name.',
                'La factura queda anulada y se emite una nota de crédito con su propio número en la misma serie. El motivo es obligatorio, y queda en la auditoría con tu nombre.',
            ],
            'sales.show.void_reason_placeholder' => [
                'Why is this sale being voided?',
                '¿Por qué se anula esta venta?',
            ],
            'sales.show.pending_reason_note' => [
                'This is the reason of the pending request, written by {name}. It is the reason the void carries.',
                'Este es el motivo de la solicitud pendiente, escrito por {name}. Es el motivo que lleva la anulación.',
            ],
            'sales.show.the_cashier' => ['the cashier', 'el cajero'],
            'sales.show.goods_not_returned_short_title' => [
                'The goods are not returned to the stock',
                'Las mercaderías no vuelven al inventario',
            ],
            'sales.show.goods_not_returned_short_body' => [
                'This void is fiscal and accounting only. The merchandise stays out of the warehouse and the money stays in the drawer.',
                'Esta anulación es fiscal y contable. La mercadería sigue fuera del almacén y el dinero sigue en la gaveta.',
            ],
            'sales.show.void_action' => ['Void the sale', 'Anular la venta'],

            // ---------------------------------------------------------------
            // `sales.returns.*`: la devolucion de mercaderia.
            // ---------------------------------------------------------------
            'sales.returns.title' => ['Returns', 'Devoluciones'],
            'sales.returns.read_error' => [
                'The sale could not be read.',
                'No se pudo leer la venta.',
            ],
            'sales.returns.create_error' => [
                'The return could not be created.',
                'No se pudo crear la devolución.',
            ],
            'sales.returns.count_one' => ['{count} return', '{count} devolución'],
            'sales.returns.count_many' => ['{count} returns', '{count} devoluciones'],
            'sales.returns.in_store' => ['in {store}', 'en {store}'],
            'sales.returns.description' => [
                'Business date {date}. This is NOT the void of a sale: the void leaves the goods where they are, and here the goods come back, to the very lot they came from. The customer book is compensated with a return of its own type.',
                'Fecha de negocio {date}. Esto NO es la anulación de una venta: la anulación deja las mercaderías donde están, y aquí las mercaderías vuelven, al mismo lote del que salieron. El libro del cliente se compensa con una devolución de su propio tipo.',
            ],
            'sales.returns.new' => ['New return', 'Nueva devolución'],
            'sales.returns.empty' => ['There is no return yet.', 'Todavía no hay devoluciones.'],
            'sales.returns.left' => ['{amount} left', 'quedan {amount}'],
            'sales.returns.quantity' => ['Quantity to return', 'Cantidad a devolver'],
            'sales.returns.register' => ['Register the return', 'Registrar la devolución'],
            'sales.returns.dialog_body' => [
                'The merchandise goes back to the lot it came from, and the customer book is compensated with a return of its own type. If the customer ends up with a credit, the store owes it: that credit is a liability.',
                'La mercadería vuelve al lote del que salió, y el libro del cliente se compensa con una devolución de su propio tipo. Si el cliente acaba con crédito, la tienda le debe: ese crédito es un pasivo.',
            ],
            'sales.returns.sale_placeholder' => ['Sale', 'Venta'],
            'sales.returns.sale_aria' => ['Sale of the return', 'Venta de la devolución'],

            // ---------------------------------------------------------------
            // `sales.void_requests.*`: la cola de solicitudes de anulacion.
            // ---------------------------------------------------------------
            'sales.void_requests.title' => ['Void requests', 'Solicitudes de anulación'],
            'sales.void_requests.pending_of' => [
                'Pending void requests of {store}',
                'Solicitudes de anulación pendientes de {store}',
            ],
            'sales.void_requests.description' => [
                'The sales that the cashier asked to void, with the reason they wrote. The void itself is done from the sale, with its credit note and its number in the series.',
                'Las ventas que el cajero pidió anular, con el motivo que escribió. La anulación se hace desde la venta, con su nota de crédito y su número en la serie.',
            ],
            'sales.void_requests.empty' => [
                'There is no pending void request in this store.',
                'No hay solicitudes de anulación pendientes en esta tienda.',
            ],
            'sales.void_requests.open' => ['Open', 'Abrir'],
            'sales.void_requests.what_title' => ['What a void does', 'Qué hace una anulación'],
            'sales.void_requests.what_invoice' => [
                'The invoice is voided and a credit note is issued with its own number in the same series.',
                'La factura queda anulada y se emite una nota de crédito con su propio número en la misma serie.',
            ],
            'sales.void_requests.what_goods' => [
                'The merchandise is NOT returned to the stock: that is another operation.',
                'La mercadería NO vuelve al inventario: eso es otra operación.',
            ],
            'sales.void_requests.what_money' => [
                'The money stays in the drawer: a voided sale is still cash of the day.',
                'El dinero sigue en la gaveta: una venta anulada sigue siendo efectivo del día.',
            ],
            'sales.void_requests.what_day' => [
                'A sale of a CLOSED business day cannot be voided: the day has to be reopened first, with its own reason.',
                'Una venta de un día de negocio CERRADO no se puede anular: hay que reabrir el día antes, con su propio motivo.',
            ],
            'sales.void_requests.badge' => [
                'The reason of the request is the reason of the void',
                'El motivo de la solicitud es el motivo de la anulación',
            ],

            // ---------------------------------------------------------------
            // `cash.*`: la caja del dia.
            // ---------------------------------------------------------------
            'cash.day.title' => ['Cash day', 'Caja del día'],
            'cash.day.open' => ['Open', 'Abierta'],
            'cash.day.closed' => ['Closed', 'Cerrada'],
            'cash.day.not_opened' => ['Not opened', 'No abierta'],
            'cash.day.not_opened_body' => [
                'There is no cash register for this business day. Count the money in the drawer and open it: without an open register nothing can be charged.',
                'No hay caja para este día de negocio. Cuenta el dinero de la gaveta y ábrela: sin caja abierta no se puede cobrar nada.',
            ],
            'cash.day.opening_balance' => ['Opening balance', 'Saldo inicial'],
            'cash.day.note_counted' => [
                'The money counted by hand in the drawer.',
                'El dinero contado a mano en la gaveta.',
            ],
            'cash.day.open_register' => ['Open cash register', 'Abrir la caja'],
            'cash.day.running_balance' => ['Running balance', 'Saldo en curso'],
            'cash.day.note_running' => [
                'The book: the entries of this business day, the opening one included.',
                'El libro: los asientos de este día de negocio, el de apertura incluido.',
            ],
            'cash.day.expected' => ['Expected', 'Esperado'],
            'cash.day.note_expected' => [
                'The running balance: the opening balance is already in the book.',
                'El saldo en curso: el saldo inicial ya está en el libro.',
            ],
            'cash.day.counted' => ['Counted', 'Contado'],
            'cash.day.difference' => ['Difference', 'Diferencia'],
            'cash.day.balanced' => ['Balanced', 'Cuadrada'],
            'cash.day.over_by' => ['Over by', 'Excedido en'],
            'cash.day.short_by' => ['Short by', 'Faltante en'],
            'cash.day.z_title' => ['Sealed closing (Z)', 'Cierre sellado (Z)'],
            'cash.day.sealed' => ['Sealed', 'Sellada'],
            'cash.day.signature_mismatch' => [
                'Signature does not match',
                'La firma no coincide',
            ],
            'cash.day.z_altered' => [
                'The signature of this Z does not match its content: somebody altered a sealed closing. Its figures cannot be trusted.',
                'La firma de esta Z no coincide con su contenido: alguien alteró un cierre sellado. Sus cifras no son fiables.',
            ],
            'cash.day.sales' => ['Sales', 'Ventas'],
            'cash.day.closed_by' => ['Closed by', 'Cerrada por'],
            'cash.day.closed_at' => ['Closed at', 'Cerrada el'],
            'cash.day.documents' => ['Documents', 'Documentos'],
            'cash.day.controls' => ['Controls', 'Controles'],
            'cash.day.signature' => ['Signature', 'Firma'],
            'cash.day.reopened_one' => [
                'This day was reopened {count} time: the closures below keep the reason.',
                'Este día se reabrió {count} vez: los cierres de abajo conservan el motivo.',
            ],
            'cash.day.reopened_many' => [
                'This day was reopened {count} times: the closures below keep the reason.',
                'Este día se reabrió {count} veces: los cierres de abajo conservan el motivo.',
            ],
            'cash.day.view_z' => ['View the Z', 'Ver la Z'],
            'cash.day.print_z' => ['Print the Z to {name}', 'Imprimir la Z en {name}'],
            'cash.day.print_count_one' => [
                'This Z has been printed {count} time. Printing it again needs a reason: the Z is the document of the closing.',
                'Esta Z se ha impreso {count} vez. Volver a imprimirla necesita un motivo: la Z es el documento del cierre.',
            ],
            'cash.day.print_count_many' => [
                'This Z has been printed {count} times. Printing it again needs a reason: the Z is the document of the closing.',
                'Esta Z se ha impreso {count} veces. Volver a imprimirla necesita un motivo: la Z es el documento del cierre.',
            ],
            'cash.day.reprint_reason' => [
                'Reason for the reprint',
                'Motivo de la reimpresión',
            ],
            'cash.day.job' => ['Job', 'Trabajo'],
            'cash.day.destination' => ['Destination', 'Destino'],
            'cash.day.attempts' => ['Attempts', 'Intentos'],
            'cash.day.failure' => ['Failure', 'Fallo'],
            'cash.day.closings_title' => ['Closings of this day', 'Cierres de este día'],
            'cash.day.closed_entry' => ['Closed by {name}', 'Cerrada por {name}'],
            'cash.day.in_force' => ['In force', 'En vigor'],
            'cash.day.reopened' => ['Reopened', 'Reabierta'],
            'cash.day.figures' => [
                'Expected {expected} - Counted {counted} - Difference {difference}',
                'Esperado {expected} - Contado {counted} - Diferencia {difference}',
            ],
            'cash.day.reopened_entry' => ['Reopened by {name}', 'Reabierta por {name}'],
            'cash.day.closing_altered' => [
                'The signature of this closing does not match its content: somebody altered it.',
                'La firma de este cierre no coincide con su contenido: alguien lo alteró.',
            ],
            'cash.day.entered_title' => [
                'What entered the register',
                'Lo que entró en la caja',
            ],
            'cash.day.entered_empty' => [
                'Nothing has entered the register yet.',
                'Todavía no ha entrado nada en la caja.',
            ],
            'cash.day.not_cash' => ['Not cash', 'No es efectivo'],
            'cash.day.cash_of_register' => ['Cash of the register', 'Efectivo de la caja'],
            'cash.day.count_title' => [
                'Cash count by denomination',
                'Conteo de caja por denominación',
            ],
            'cash.day.denominations' => ['{count} denominations', '{count} denominaciones'],
            'cash.day.denomination' => ['Denomination', 'Denominación'],
            'cash.day.kind' => ['Kind', 'Clase'],
            'cash.day.coin' => ['Coin', 'Moneda'],
            'cash.day.bill' => ['Bill', 'Billete'],
            'cash.day.kind_coin_one' => ['coin', 'moneda'],
            'cash.day.kind_coin_many' => ['coins', 'monedas'],
            'cash.day.kind_bill_one' => ['bill', 'billete'],
            'cash.day.kind_bill_many' => ['bills', 'billetes'],
            'cash.day.pieces' => ['{count} {kind} of {value}', '{count} {kind} de {value}'],
            'cash.day.pieces_extra' => ['{pieces} extra', '{pieces} de más'],
            'cash.day.pieces_missing' => ['{pieces} missing', '{pieces} faltantes'],
            'cash.day.counted_pieces' => [
                'Counted pieces of {value}',
                'Piezas contadas de {value}',
            ],
            'cash.day.total_amount' => ['Total amount', 'Importe total'],
            'cash.day.close_title' => ['Close the cash register', 'Cerrar la caja'],
            'cash.day.counted_total' => ['Counted total', 'Total contado'],
            'cash.day.counted_total_note' => [
                'The system adds up the pieces you counted. Expected: {amount}.',
                'El sistema suma las piezas que contaste. Esperado: {amount}.',
            ],
            'cash.day.counted_balance' => ['Counted balance', 'Saldo contado'],
            'cash.day.counted_balance_note' => [
                'The money counted by hand. Expected: {amount}.',
                'El dinero contado a mano. Esperado: {amount}.',
            ],
            'cash.day.close_reason_placeholder' => [
                'Why is the register off?',
                '¿Por qué no cuadra la caja?',
            ],
            'cash.day.close_reason_note' => [
                'The difference is {amount}: a difference over the threshold has to be explained.',
                'La diferencia es {amount}: una diferencia por encima del umbral hay que explicarla.',
            ],
            'cash.day.close_register' => ['Close cash register', 'Cerrar la caja'],
            'cash.day.responsible_title' => [
                'Who was responsible',
                'Quién fue el responsable',
            ],
            'cash.day.opened_by' => ['Opened by', 'Abierta por'],
            'cash.day.reopen_title' => ['Reopen the cash day', 'Reabrir la caja del día'],
            'cash.day.reopen_body' => [
                'Reopening undoes the sealed closing and needs a reason. The previous Z stays in the history, marked. Correcting a sale of a closed day requires reopening the day first.',
                'Reabrir deshace el cierre sellado y necesita un motivo. La Z anterior se queda en el historial, marcada. Corregir una venta de un día cerrado exige reabrir el día antes.',
            ],
            'cash.day.reopen_reason_placeholder' => [
                'Why is this day reopened?',
                '¿Por qué se reabre este día?',
            ],
            'cash.day.reopen_reason_note' => [
                'The reason is kept with the closing.',
                'El motivo se conserva con el cierre.',
            ],
            'cash.day.reopen_action' => ['Reopen cash day', 'Reabrir la caja del día'],

            // ---------------------------------------------------------------
            // EL BORDE: los mensajes que el SERVIDOR escribe al usuario.
            //
            // El `errorMsg` del contrato de la API es un TEXTO del catalogo:
            // el borde no lo escribe, lo pide. Y el espacio de claves es el
            // COMPARTIDO con el navegador: `sales.void.motivo_requerido` es
            // la misma clave en PHP y en TSX.
            //
            // Y LOS NOMBRES son por MODULO, en ingles y en snake: el modulo
            // primero (`sales`, `cash`, `print`...), y despues la accion y el
            // motivo del rechazo.
            // ---------------------------------------------------------------

            // La TIENDA ACTIVA.
            'store.activa.no_operable' => [
                'The store {store} is not a store where you can operate.',
                'La tienda {store} no es una tienda donde puedas operar.',
            ],
            'store.activa.no_existe' => [
                'The store {store} does not exist any more.',
                'La tienda {store} ya no existe.',
            ],

            // El Z SELLADO: el cierre impreso.
            'cash.z.sin_sellar' => [
                'This cash day has no sealed Z yet: there is no closing to print.',
                'Esta caja del día no tiene ningún Z sellado: todavía no hay un cierre que imprimir.',
            ],
            'cash.z.firma_no_cuadra' => [
                'The signature of the sealed Z does not match its content: somebody altered it and it is not printed.',
                'La firma del Z sellado no cuadra con su contenido: alguien lo alteró y no se imprime.',
            ],
            'cash.z.destino_de_otra_tienda' => [
                'The print destination does not belong to the store of the Z.',
                'El destino de impresión no pertenece a la tienda del Z.',
            ],
            'cash.z.destino_no_impresora' => [
                'The print destination does not write to a printer: the browser transport is served in the browser, not by bytes.',
                'El destino de impresión no escribe en una impresora: el transporte browser se sirve en el navegador, no por bytes.',
            ],
            'cash.z.destino_sin_ancho' => [
                'The print destination does not declare the line width: the Z cannot be composed.',
                'El destino de impresión no declara el ancho de línea: no se puede componer el Z.',
            ],
            'cash.z.reimpresion_motivo_requerido' => [
                'This Z has already been printed: printing it again needs a REASON, because the Z is the document of the closing and one has to know why it is taken out again.',
                'Este Z ya se ha impreso: reimprimirlo necesita un MOTIVO, porque el Z es el documento del cierre y hay que saber por qué se saca otra vez.',
            ],

            // La CAJA DEL DIA.
            'cash.day.cierre_dos_verdades' => [
                'The closing is made BY AMOUNT or BY COUNT OF PIECES, but not by both: they are two truths and the closing can only have one.',
                'El cierre se hace POR IMPORTE o POR CONTEO DE PIEZAS, pero no por los dos: son dos verdades y el cierre solo puede tener una.',
            ],
            'cash.day.sin_caja_para_cerrar' => [
                'The store {store} has no cash register for the business date {date}: there is nothing to close.',
                'La tienda {store} no tiene caja para la fecha de negocio {date}: no hay nada que cerrar.',
            ],
            'cash.day.z_no_sellado' => [
                'The register was closed, but its Z was not sealed: the closing of the store {store} for the business date {date} has no Z.',
                'La caja se cerró, pero su Z no se selló: el cierre de la tienda {store} para la fecha de negocio {date} no tiene Z.',
            ],
            'cash.day.sin_cuenta_de_efectivo' => [
                'The store {store} has no cash account in its chart of accounts: without it the running balance of the register cannot be derived.',
                'La tienda {store} no tiene cuenta de efectivo en su plan de cuentas: sin ella no se puede derivar el saldo en curso de la caja.',
            ],
            'cash.day.reapertura_motivo_requerido' => [
                'A closing can be undone, but only with a REASON: a day reopened without a reason is a day nobody knows why it was touched.',
                'Un cierre se puede deshacer, pero solo con un MOTIVO: un día reabierto sin motivo es un día que nadie sabe por qué se tocó.',
            ],
            'cash.day.sin_caja_para_reabrir' => [
                'The store {store} has no cash register for the business date {date}: there is nothing to reopen.',
                'La tienda {store} no tiene caja para la fecha de negocio {date}: no hay nada que reabrir.',
            ],

            // Los REPORTES.
            'reports.reporte_no_existe' => [
                'The report {reporte} does not exist.',
                'El reporte {reporte} no existe.',
            ],

            // El talonario de CONTINGENCIA.
            'fiscal.contingency.sin_regimen' => [
                'The store {store} declares no fiscal regime: without a regime there is no form to open.',
                'La tienda {store} no declara régimen fiscal: sin régimen no hay talonario que abrir.',
            ],
            'fiscal.contingency.de_otra_tienda' => [
                'This contingency form does not belong to the active store.',
                'Este talonario de contingencia no es de la tienda activa.',
            ],
            'fiscal.contingency.reimpresion_motivo_requerido' => [
                'This sheet has already been printed: printing it again needs a REASON, because the sheet of the form is the document of the reconciliation and one has to know why it is taken out again.',
                'Esta hoja ya se ha impreso: reimprimirla necesita un MOTIVO, porque la hoja del talonario es el documento de la conciliación y hay que saber por qué se saca otra vez.',
            ],

            // El CLIENTE y su credito.
            'customer.documento_duplicado' => [
                'There is already a customer with the document {document}.',
                'Ya existe un cliente con el documento {document}.',
            ],
            'customer.cobro_importe_no_decimal' => [
                'The amount of the payment is not a decimal number.',
                'El importe del cobro no es un número decimal.',
            ],
            'customer.cobro_importe_no_positivo' => [
                'The amount of the payment has to be greater than zero.',
                'El importe del cobro tiene que ser mayor que cero.',
            ],

            // El GASTO y el INGRESO y la COMPRA: las tres anulaciones.
            'expense.anulacion_motivo_requerido' => [
                'An expense is cancelled with a REASON: an expense cancelled without a reason is an expense nobody knows why it was touched.',
                'Un gasto se anula con un MOTIVO: un gasto anulado sin motivo es un gasto que nadie sabe por qué se tocó.',
            ],
            'income.anulacion_motivo_requerido' => [
                'An income is cancelled with a REASON: an income cancelled without a reason is an income nobody knows why it was touched.',
                'Un ingreso se anula con un MOTIVO: un ingreso anulado sin motivo es un ingreso que nadie sabe por qué se tocó.',
            ],
            'purchasing.compra_de_otra_tienda' => [
                'The purchase {purchase} does not exist in this store.',
                'La compra {purchase} no existe en esta tienda.',
            ],
            'purchasing.anulacion_motivo_requerido' => [
                'A purchase is cancelled with a REASON: a purchase cancelled without a reason is a purchase nobody knows why it was touched.',
                'Una compra se anula con un MOTIVO: una compra anulada sin motivo es una compra que nadie sabe por qué se tocó.',
            ],

            // La ADMINISTRACION FISCAL: las series, los perfiles y los canales.
            'fiscal.admin.tienda_fuera_de_ambito' => [
                'The store {store} is not in the store scope of the user: a series is only declared in a store where one can operate.',
                'La tienda {store} no está en el ámbito de tiendas del usuario: una serie solo se declara en una tienda donde se puede operar.',
            ],
            'fiscal.admin.secreto_en_la_base' => [
                'The secret of a fiscal provider is NEVER in the database: declare the PREFIX of the environment variable in «credential_env_prefix» and put the secret there. The key «{keys}» is not accepted.',
                'El secreto de un proveedor fiscal NUNCA está en la base de datos: declara el PREFIJO de la variable de entorno en «credential_env_prefix» y pon el secreto ahí. La clave «{keys}» no se acepta.',
            ],

            // La EMISION del comprobante.
            'fiscal.issuance.venta_anulada' => [
                'The sale {sale} is voided: there is no document to retry.',
                'La venta {sale} está anulada: no hay comprobante que reintentar.',
            ],

            // La IMPRESION del comprobante.
            'fiscal.receipt.no_emitido' => [
                'This fiscal document has not been issued yet: it cannot be printed.',
                'Este comprobante fiscal todavía no ha sido emitido: no se puede imprimir.',
            ],
            'fiscal.receipt.destino_de_otra_tienda' => [
                'The print destination does not belong to the store of the receipt.',
                'El destino de impresión no pertenece a la tienda del comprobante.',
            ],
            'fiscal.receipt.destino_no_es_impresora' => [
                'The print destination does not write to a printer: the browser transport is served in the browser, not by bytes.',
                'El destino de impresión no escribe en una impresora: el transporte browser se sirve en el navegador, no por bytes.',
            ],

            // La ENTREGA del comprobante al cliente.
            'fiscal.delivery.sin_comprobante' => [
                'The sale has no fiscal document: there is nothing to deliver.',
                'La venta no tiene comprobante fiscal: no hay nada que entregar.',
            ],
            'fiscal.delivery.no_entregado' => [
                'The receipt could not be delivered.',
                'No se pudo entregar el comprobante.',
            ],

            // La CAJA: el presupuesto, el cobro y sus lineas.
            'pos.cobro.caja_no_abierta' => [
                'The register of the day is not open: open it before charging. {detalle}',
                'La caja del día no está abierta: ábrela antes de cobrar. {detalle}',
            ],
            'pos.presupuesto.sin_serie' => [
                'The store {store} has no document series: without a series there is no currency nor tax rate to calculate the total.',
                'La tienda {store} no tiene serie de documento: sin serie no hay moneda ni tasa con que calcular el total.',
            ],
            'pos.cobro.sin_serie' => [
                'The store {store} has no document series: without a series there is no document number to reserve, and without a number there is no sale.',
                'La tienda {store} no tiene serie de documento: sin serie no hay número de documento que reservar, y sin número no hay venta.',
            ],
            'pos.pago.credito_necesita_cliente' => [
                'A credit payment needs a customer: a debt without a destination is not recorded.',
                'Un pago a crédito necesita un cliente: una deuda sin destino no se registra.',
            ],
            'pos.linea.cantidad_no_decimal' => [
                'The quantity of line {line} is not a decimal number.',
                'La cantidad de la línea {line} no es un número decimal.',
            ],
            'pos.linea.cantidad_no_positiva' => [
                'The quantity of line {line} has to be greater than zero.',
                'La cantidad de la línea {line} tiene que ser mayor que cero.',
            ],
            'pos.linea.precio_no_decimal' => [
                'The price of line {line} is not a decimal number.',
                'El precio de la línea {line} no es un número decimal.',
            ],
            'pos.linea.precio_negativo' => [
                'The price of line {line} cannot be negative.',
                'El precio de la línea {line} no puede ser negativo.',
            ],
            'pos.pago.importe_no_decimal' => [
                'The amount of payment {payment} is not a decimal number.',
                'El importe del pago {payment} no es un número decimal.',
            ],
            'pos.pago.importe_no_positivo' => [
                'The amount of payment {payment} has to be greater than zero.',
                'El importe del pago {payment} tiene que ser mayor que cero.',
            ],

            // La IMPRESION: los destinos y los trabajos.
            'print.trabajo_no_existe' => [
                'The print job does not exist.',
                'El trabajo de impresión no existe.',
            ],
            'print.tickets.sin_sesion' => [
                'The screen of the tickets needs a user in the session.',
                'La pantalla de los tickets necesita un usuario en la sesión.',
            ],
            'print.destino.de_otra_tienda' => [
                'The print destination does not belong to the active store.',
                'El destino de impresión no pertenece a la tienda activa.',
            ],

            // El AGENTE de impresion: su administracion y su canal.
            'print.agent.no_existe_en_tienda' => [
                'The agent does not exist in the active store.',
                'El agente no existe en la tienda activa.',
            ],
            'print.agent.no_existe' => [
                'The agent does not exist.',
                'El agente no existe.',
            ],
            'print.agent.registro.sin_nombre' => [
                'The agent must declare its name.',
                'El agente debe declarar su nombre.',
            ],
            'print.agent.registro.sin_tienda' => [
                'The agent must declare the store it belongs to.',
                'El agente debe declarar la tienda a la que pertenece.',
            ],
            'print.agent.registro.tienda_no_existe' => [
                'The store {store} does not exist.',
                'La tienda {store} no existe.',
            ],
            'print.agent.registro.sin_secreto' => [
                'The store {store} has no registration secret configured: run php artisan ops:print-agent-registration-secret {store}.',
                'La tienda {store} no tiene secreto de registro configurado: ejecuta php artisan ops:print-agent-registration-secret {store}.',
            ],
            'print.agent.registro.secreto_no_coincide' => [
                'The registration secret does not match the one of the store.',
                'El secreto de registro no coincide con el de la tienda.',
            ],
            'print.agent.registro.sin_instance_id' => [
                'The agent must declare its instance_id: it is what allows recognising a reinstalled terminal and killing the previous token instead of leaving two agents with the same name.',
                'El agente debe declarar su instance_id: es lo que permite reconocer un terminal reinstalado y matar el token anterior en vez de dejar dos agentes con el mismo nombre.',
            ],
            'print.agent.registro.no_existe_en_tienda' => [
                'The declared agent does not exist in this store: the registration has to start from scratch.',
                'El agente declarado no existe en esta tienda: el registro tiene que empezar de cero.',
            ],
            'print.agent.registro.otra_instalacion' => [
                'The declared installation is not the one of the agent {agent}: the server cannot decide which of the two tells the truth. Lift the revocation of the previous agent and register the agent from scratch.',
                'La instalación declarada no es la del agente {agent}: el servidor no puede decidir cuál de las dos dice la verdad. Levanta la revocación del agente anterior y registra el agente de cero.',
            ],
            'print.agent.revocado' => [
                'The agent is revoked: the revocation of the agent {agent} has to be lifted before registering it again.',
                'El agente está revocado: hay que levantar la revocación del agente {agent} antes de volver a registrarlo.',
            ],
            'print.agent.esta_revocado' => [
                'The agent is revoked.',
                'El agente está revocado.',
            ],
            'print.agent.estado_invalido' => [
                'The state «{state}» is not valid: the agent reports «printed» or «failed».',
                'El estado «{state}» no es válido: el agente informa «printed» o «failed».',
            ],
            'print.agent.trabajo_no_existe_en_tienda' => [
                'The print job {job} does not exist in this store.',
                'El trabajo de impresión {job} no existe en esta tienda.',
            ],
            'print.agent.trabajo_no_existe' => [
                'The print job {job} does not exist.',
                'El trabajo de impresión {job} no existe.',
            ],
            'print.agent.sin_hash' => [
                'The result has to declare the hash of the printed bytes (payload_sha256): it is what proves that the job was this agent’s.',
                'El resultado tiene que declarar el hash de los bytes impresos (payload_sha256): es lo que demuestra que el trabajo era de este agente.',
            ],
            'print.agent.bytes_distintos' => [
                'The reported bytes are not the ones of the job {job}.',
                'Los bytes informados no son los del trabajo {job}.',
            ],
            'print.agent.trabajo_de_otro_agente' => [
                'The print job {job} belongs to another agent.',
                'El trabajo de impresión {job} lo tiene otro agente.',
            ],
            'print.agent.trabajo_cambio' => [
                'The print job {job} changed while its result was being reported.',
                'El trabajo de impresión {job} cambió mientras se informaba el resultado.',
            ],
            'print.agent.token_no_coincide' => [
                'The current token does not match the token of the header.',
                'El token actual no coincide con el token de la cabecera.',
            ],
            'print.agent.canal_deshabilitado' => [
                'The LAN agent channel is disabled.',
                'El canal del agente LAN está deshabilitado.',
            ],
            'print.agent.sin_token' => [
                'The agent does not present its token.',
                'El agente no presenta su token.',
            ],
            'print.agent.cabecera_sin_identificar' => [
                'The X-Agent-Id header does not identify an agent.',
                'La cabecera X-Agent-Id no identifica a un agente.',
            ],
            'print.agent.token_invalido' => [
                'The token of the agent is not valid.',
                'El token del agente no es válido.',
            ],
            'print.agent.desactivado' => [
                'The agent is deactivated.',
                'El agente está desactivado.',
            ],
            'print.agent.agent_id_no_coincide' => [
                'The agent_id of the body does not match the authenticated agent.',
                'El agent_id del cuerpo no coincide con el agente autenticado.',
            ],
            'print.agent.instance_id_no_coincide' => [
                'The instance_id of the body does not match the authenticated agent.',
                'El instance_id del cuerpo no coincide con el agente autenticado.',
            ],
            'print.agent.tls_requerido' => [
                'The agent channel requires TLS: the token travels in the Authorization header and the job carries fiscal data. Publish the endpoint of the agent over HTTPS; if the TLS ends in a proxy, enable PRINT_TRUST_FORWARDED_PROTO=true. Only in a LAN that does not leave the store can PRINT_REQUIRE_TLS be lowered.',
                'El canal del agente exige TLS: el token viaja en la cabecera Authorization y el trabajo lleva datos fiscales. Publica el endpoint del agente por HTTPS; si el TLS termina en un proxy, activa PRINT_TRUST_FORWARDED_PROTO=true. Solo en una LAN que no sale de la tienda puedes bajar PRINT_REQUIRE_TLS=false.',
            ],

            // Los ROLES y sus permisos.
            'role.superusuario_matriz_no_editable' => [
                'The superuser role always has every permission: its matrix cannot be edited.',
                'El rol de superusuario siempre tiene todos los permisos: su matriz no se puede editar.',
            ],
            'role.ambito_global_no_reducible' => [
                'This role has a global scope: its scope is all the stores, and it cannot be narrowed.',
                'Este rol tiene un ámbito global: su ámbito son todas las tiendas, y no se puede reducir.',
            ],

            // La ANULACION de una venta.
            'sales.void.ya_anulada' => [
                'The sale {sale} is already voided: it is not voided twice.',
                'La venta {sale} ya está anulada: no se anula dos veces.',
            ],
            'sales.void.motivo_requerido' => [
                'A sale is voided with a REASON: a sale voided without a reason is a sale nobody knows why it was touched.',
                'Una venta se anula con un MOTIVO: una venta anulada sin motivo es una venta que nadie sabe por qué se tocó.',
            ],
            'sales.void.comprobante_sin_serie' => [
                'The document {document} has no series: it cannot be voided.',
                'El comprobante {document} no tiene serie: no se puede anular.',
            ],
            'sales.void.nota_no_existe' => [
                'The credit note {note} does not exist.',
                'La nota de crédito {note} no existe.',
            ],
            'sales.void.dia_cerrado' => [
                'The business date {date} of the store {store} is CLOSED: a sale of a closed day cannot be voided without reopening it. Reopen the day with its reason (the sealed Z stays in the history) and try again.',
                'El día de negocio {date} de la tienda {store} está CERRADO: una venta de un día cerrado no se anula sin reabrirlo. Reabre el día con su motivo (el Z sellado se queda en el historial) y vuelve a intentarlo.',
            ],

            // La SOLICITUD de anulacion.
            'sales.returns.venta_de_otra_tienda' => [
                'The sale {sale} does not exist in this store.',
                'La venta {sale} no existe en esta tienda.',
            ],
            'sales.void_request.motivo_requerido' => [
                'A sale is asked to be voided with a REASON: a request without a reason is a request nobody knows why it was made.',
                'Una venta se pide para anular con un MOTIVO: una solicitud sin motivo es una solicitud que nadie sabe por qué se hizo.',
            ],
            'sales.void_request.venta_anulada' => [
                'The sale {sale} is already voided: there is nothing to ask for.',
                'La venta {sale} ya está anulada: no hay nada que pedir.',
            ],
            'sales.void_request.ya_pendiente' => [
                'The sale {sale} already has a pending void request: it cannot be asked for twice.',
                'La venta {sale} ya tiene una solicitud de anulación pendiente: no se puede pedir dos veces.',
            ],
            'sales.void_request.rechazo_motivo_requerido' => [
                'A request is rejected with a REASON: a rejection without a reason tells whoever asked for nothing.',
                'Una solicitud se rechaza con un MOTIVO: un rechazo sin motivo no le dice nada a quien la pidió.',
            ],
            'sales.void_request.rechazo_venta_anulada' => [
                'The sale {sale} is already voided: there is nothing to reject.',
                'La venta {sale} ya está anulada: no hay nada que rechazar.',
            ],
            'sales.void_request.rechazo_sin_pendiente' => [
                'The sale {sale} has no pending void request: there is nothing to reject.',
                'La venta {sale} no tiene ninguna solicitud de anulación pendiente: no hay nada que rechazar.',
            ],
            'sales.void_request.rechazo_no_pendiente' => [
                'The void request of the sale {sale} is not pending any more: it is not rejected twice.',
                'La solicitud de anulación de la venta {sale} ya no está pendiente: no se rechaza dos veces.',
            ],
            'sales.void_request.cancelacion_motivo_requerido' => [
                'A request is cancelled with a REASON: a request that is withdrawn without an explanation does not say why it is withdrawn.',
                'Una solicitud se cancela con un MOTIVO: una petición que se retira sin explicación no dice por qué se retira.',
            ],
            'sales.void_request.cancelacion_sin_pendiente' => [
                'The sale {sale} has no pending void request: there is nothing to cancel.',
                'La venta {sale} no tiene ninguna solicitud de anulación pendiente: no hay nada que cancelar.',
            ],
            'sales.void_request.cancelacion_no_es_tuya' => [
                'The void request of the sale {sale} is not yours: only whoever asked for it can withdraw it.',
                'La solicitud de anulación de la venta {sale} no es tuya: solo quien la pidió puede retirar su petición.',
            ],
            'sales.void_request.cancelacion_no_pendiente' => [
                'The void request of the sale {sale} is not pending any more: it is not cancelled twice.',
                'La solicitud de anulación de la venta {sale} ya no está pendiente: no se cancela dos veces.',
            ],

            // Las PERSONAS y su rol.
            'user.no_te_quitas_tu_superusuario' => [
                'You cannot take away your own superuser role: without it nobody can assign it again or administer the users.',
                'No puedes quitarte tu propio rol de superusuario: sin él no se puede volver a asignar ni administrar a los usuarios.',
            ],

            // El ALTA de una persona: los motivos por los que se rechaza.
            //
            // Y SON DEL CATALOGO por el mismo motivo que el resto: el motivo
            // lo lee quien da de alta a un cajero, y un motivo en castellano
            // escrito en el controlador es un motivo que no se traduce.
            //
            // Y LOS QUE DICEN EL ROL Y LAS TIENDAS los dice el DOMINIO
            // (`domain.personas.*`): las reglas del alta son del dominio, y su
            // frase tambien.
            'user.alta_identidad_invalida' => [
                'The email or the username of the person is not valid: they have to be unique.',
                'El correo o el usuario de la persona no es válido: tienen que ser únicos.',
            ],
            'user.alta_datos_invalidos' => [
                'The data of the person is not valid: check the name, the role, the password and the stores.',
                'Los datos de la persona no son válidos: revisa el nombre, el rol, la contraseña y las tiendas.',
            ],

            // La PUERTA: la sesion y los permisos.
            'auth.sin_sesion' => [
                'There is no open session: this screen needs a user with permission.',
                'No hay sesión abierta: esta pantalla necesita un usuario con permiso.',
            ],
            'auth.sin_permiso' => [
                'Your role does not have the permission {permissions}.',
                'Tu rol no tiene el permiso {permissions}.',
            ],

            // ---------------------------------------------------------------
            // `accounting.*`: el copy de esta area.
            // ---------------------------------------------------------------
            'accounting.accounts.count_many' => ['accounts', 'cuentas'],
            'accounting.accounts.count_one' => ['account', 'cuenta'],
            'accounting.audit.count_many' => ['entries', 'registros'],
            'accounting.audit.count_one' => ['entry', 'registro'],
            'accounting.banking.count_many' => ['movements', 'movimientos'],
            'accounting.banking.count_one' => ['movement', 'movimiento'],
            'accounting.expenses.count_many' => ['expenses', 'gastos'],
            'accounting.expenses.count_one' => ['expense', 'gasto'],
            'accounting.incomes.count_many' => ['incomes', 'ingresos'],
            'accounting.incomes.count_one' => ['income', 'ingreso'],

            // ---------------------------------------------------------------
            // `catalog.*`: el copy de esta area.
            // ---------------------------------------------------------------
            'catalog.form.create' => ['Create product', 'Crear producto'],
            'catalog.form.new' => ['New product', 'Nuevo producto'],
            'catalog.index.count_many' => ['products', 'productos'],
            'catalog.index.count_one' => ['product', 'producto'],

            // ---------------------------------------------------------------
            // `common.*`: el copy de esta area.
            // ---------------------------------------------------------------
            'common.create' => ['Create', 'Crear'],
            'common.overdue' => ['overdue', 'vencida'],
            'common.recorded' => ['Recorded', 'Registrado'],
            'common.registering' => ['Registering…', 'Registrando…'],
            'common.revoking' => ['Revoking…', 'Revocando…'],
            'common.save_changes' => ['Save changes', 'Guardar cambios'],
            'common.saving_ellipsis' => ['Saving…', 'Guardando…'],

            // ---------------------------------------------------------------
            // `credit.*`: el copy de esta area.
            // ---------------------------------------------------------------
            'credit.installments.count_many' => ['plans', 'planes'],
            'credit.installments.count_one' => ['plan', 'plan'],

            // ---------------------------------------------------------------
            // `customers.*`: el copy de esta area.
            // ---------------------------------------------------------------
            'customers.form.new' => ['New customer', 'Nuevo cliente'],
            'customers.show.movement_adjustment' => ['Adjustment', 'Ajuste'],
            'customers.show.movement_payment' => ['Payment', 'Pago'],
            'customers.show.movement_return' => ['Return', 'Devolución'],
            'customers.show.movement_sale' => ['Sale', 'Venta'],
            'customers.show.register_payment' => ['Register the payment', 'Registrar el pago'],

            // ---------------------------------------------------------------
            // `fiscal.*`: el copy de esta area.
            // ---------------------------------------------------------------
            'fiscal.contingency.count_many' => ['forms', 'talonarios'],
            'fiscal.contingency.count_one' => ['form', 'talonario'],
            'fiscal.profiles.count_many' => ['profiles', 'perfiles'],
            'fiscal.profiles.count_one' => ['profile', 'perfil'],
            'fiscal.profiles.create' => ['Create profile', 'Crear perfil'],
            'fiscal.profiles.dialog_edit' => ['The regime is not mutated: the code, the country, the currency, the validity and the signing model stay as they are. What is corrected is how the standard is written down.', 'El régimen no se muta: el código, el país, la moneda, la validez y el modelo de firma se quedan como están. Lo que se corrige es cómo se escribe el estándar.'],
            'fiscal.profiles.dialog_new' => ['The profile declares the fiscal regime of a country: its code is its natural key, its currency is the currency of its documents and its validity says from when the regime is in force.', 'El perfil declara el régimen fiscal de un país: su código es su clave natural, su moneda es la moneda de sus documentos y su validez dice desde cuándo está en vigor el régimen.'],
            'fiscal.profiles.edit' => ['Edit fiscal profile', 'Editar perfil fiscal'],
            'fiscal.providers.count_many' => ['providers', 'proveedores'],
            'fiscal.providers.count_one' => ['provider', 'proveedor'],
            'fiscal.providers.create' => ['Create provider', 'Crear proveedor'],
            'fiscal.providers.dialog_edit' => ['The channel does not change: what changes is the address of the actor, its reference, the prefix of its credentials and its switch. A deactivated channel stops emitting; the numbering is not touched.', 'El canal no cambia: lo que cambia es la dirección del actor, su referencia, el prefijo de sus credenciales y su interruptor. Un canal desactivado deja de emitir; la numeración no se toca.'],
            'fiscal.providers.dialog_new' => ['The provider declares the channel of a regime. The secret of the channel is never written here: declare the prefix of the environment variable and put the secret there.', 'El proveedor declara el canal de un régimen. El secreto del canal nunca se escribe aquí: declara el prefijo de la variable de entorno y pon el secreto ahí.'],
            'fiscal.providers.edit' => ['Edit fiscal provider', 'Editar proveedor fiscal'],
            'fiscal.series.count_many' => ['series', 'series'],
            'fiscal.series.count_one' => ['series', 'serie'],
            'fiscal.series.create' => ['Create series', 'Crear serie'],
            'fiscal.series.dialog_edit' => ['A declared series is not renumbered: the profile, the store, the role, the authority, the prefix and the range stay as they are. What changes is the validity of the series and the reference to its authorization.', 'Una serie declarada no se renumera: el perfil, la tienda, el rol, la autoridad, el prefijo y el rango se quedan como están. Lo que cambia es la validez de la serie y la referencia a su autorización.'],
            'fiscal.series.dialog_new' => ['The series declares the numbering of a store. The counter starts at the beginning of the range: the series does not hand out any number when it is created.', 'La serie declara la numeración de una tienda. El contador empieza al principio del rango: la serie no reparte ningún número cuando se crea.'],
            'fiscal.series.edit' => ['Edit fiscal series', 'Editar serie fiscal'],

            // ---------------------------------------------------------------
            // `print.*`: el copy de esta area.
            // ---------------------------------------------------------------
            'print.agents.count_many' => ['print agents', 'agentes de impresión'],
            'print.agents.count_one' => ['print agent', 'agente de impresión'],
            'print.agents.revoke_action' => ['Revoke the agent', 'Revocar el agente'],
            'print.printers.add' => ['Add printer', 'Agregar impresora'],
            'print.printers.count_many' => ['printers', 'impresoras'],
            'print.printers.count_one' => ['printer', 'impresora'],
            'print.printers.edit' => ['Edit printer', 'Editar impresora'],
            'print.printers.new' => ['New printer', 'Nueva impresora'],
            'print.targets.add' => ['Add destination', 'Agregar destino'],
            'print.targets.answered' => ['the printer answered', 'la impresora respondió'],
            'print.targets.count_many' => ['destinations', 'destinos'],
            'print.targets.count_one' => ['destination', 'destino'],
            'print.targets.edit' => ['Edit print destination', 'Editar destino de impresión'],
            'print.targets.new' => ['New print destination', 'Nuevo destino de impresión'],

            // ---------------------------------------------------------------
            // `quotations.*`: el copy de esta area (el BACKOFFICE de las
            // cotizaciones).
            // ---------------------------------------------------------------
            'quotations.index.all_customers' => ['All customers', 'Todos los clientes'],
            'quotations.index.all_statuses' => ['All statuses', 'Todos los estados'],
            'quotations.index.count_many' => ['quotations', 'cotizaciones'],
            'quotations.index.count_one' => ['quotation', 'cotización'],
            'quotations.index.empty' => ['There are no quotations to show.', 'No hay cotizaciones que mostrar.'],
            'quotations.index.filter_customer' => ['Customer', 'Cliente'],
            'quotations.index.filter_status' => ['Status', 'Estado'],
            'quotations.index.number' => ['Number', 'Número'],
            'quotations.index.title' => ['Quotations', 'Cotizaciones'],
            'quotations.index.valid_until' => ['Valid until', 'Válida hasta'],
            // `quotations.mail.*`: la cotizacion por CORREO (F3-51). El aviso
            // lleva el enlace a su papel, y el enlace es una URL firmada.
            'quotations.mail.action' => ['Send by e-mail', 'Enviar por correo'],
            'quotations.mail.cancelada' => ['The quotation was CANCELLED: a closed offer is not delivered.', 'La cotización fue CANCELADA: una oferta cerrada no se entrega.'],
            // EL CORREO DE LA FICHA (F3-78c): lo que el TRANSPORTE dijo del
            // ultimo envio. Y EL ESTADO ES UN DATO (el acuse lo dice), no una
            // frase: la pantalla lo traduce con estas claves.
            'quotations.mail.delivery_address' => ['Sent to', 'Enviado a'],
            'quotations.mail.delivery_dead' => ['The e-mail did not go out: the attempts ran out.', 'El correo no salió: se agotaron los intentos.'],
            'quotations.mail.delivery_failed' => ['The transport did not accept the e-mail: {reason}', 'El transporte no aceptó el correo: {reason}'],
            'quotations.mail.delivery_none' => ['This quotation has not been sent by e-mail yet.', 'Esta cotización todavía no se ha enviado por correo.'],
            'quotations.mail.delivery_pending' => ['The e-mail is on its way: the transport has not answered yet.', 'El correo va camino: el transporte todavía no ha dicho nada.'],
            'quotations.mail.delivery_sent' => ['The transport accepted the e-mail.', 'El transporte aceptó el correo.'],
            'quotations.mail.delivery_title' => ['The e-mail', 'El correo'],
            'quotations.mail.error' => ['The quotation could not be sent by e-mail.', 'No se pudo enviar la cotización por correo.'],
            'quotations.mail.queued' => ['The quotation is on its way to {email}.', 'La cotización va camino de {email}.'],
            'quotations.mail.sin_correo' => ['The customer has no e-mail address: the quotation cannot be sent.', 'El cliente no tiene correo electrónico: no se puede enviar la cotización.'],
            'quotations.print.destino_de_otra_tienda' => ['That print destination belongs to another store.', 'Ese destino de impresión es de otra tienda.'],
            'quotations.print.destino_no_es_impresora' => ['That destination is not a printer: the paper is printed from the browser.', 'Ese destino no es una impresora: el papel se imprime desde el navegador.'],
            'quotations.show.cancel' => ['Cancel the quotation', 'Cancelar la cotización'],
            'quotations.show.cancel_confirm' => ['Cancel this quotation', 'Cancelar esta cotización'],
            'quotations.show.cancel_done' => ['The quotation was cancelled.', 'La cotización quedó cancelada.'],
            'quotations.show.cancel_explained' => ['An issued quotation is not modified: its number is already the promise of the business. To correct it, cancel it and issue another one.', 'Una cotización emitida no se modifica: su número ya es la promesa del negocio. Para corregirla, cancélela y emita otra.'],
            'quotations.show.cancel_reason' => ['Reason of the cancellation', 'Motivo de la cancelación'],
            'quotations.show.cancel_title' => ['Cancel the quotation {reference}', 'Cancelar la cotización {reference}'],
            'quotations.show.cancelled_at' => ['Cancelled at', 'Cancelada el'],
            'quotations.show.lines' => ['Lines', 'Líneas'],
            'quotations.show.notes' => ['Notes', 'Notas'],
            'quotations.show.not_sold' => ['Not sold', 'No vendida'],
            'quotations.show.paper' => ['Open the paper', 'Ver el papel'],
            'quotations.show.print' => ['Print', 'Imprimir'],
            'quotations.show.print_done' => ['The quotation went to the printer.', 'La cotización salió a la impresora.'],
            'quotations.show.sold' => ['Sold', 'Vendida'],
            'quotations.show.totals' => ['Totals', 'Totales'],
            'quotations.status.accepted' => ['Converted into a sale', 'Convertida en venta'],
            'quotations.status.cancelled' => ['Cancelled', 'Cancelada'],
            'quotations.status.expired' => ['Expired', 'Caducada'],
            'quotations.status.issued' => ['Issued', 'Emitida'],

            // ---------------------------------------------------------------
            // `giftcards.*`: el copy de esta area (las CAMPANAS de tarjetas de
            // regalo: el lote declarado, su seguimiento y la hoja de codigos).
            // ---------------------------------------------------------------
            'giftcards.index.category' => ['Promotion category', 'Categoría de la promoción'],
            'giftcards.index.cards' => ['Cards', 'Tarjetas'],
            'giftcards.index.count_many' => ['campaigns', 'campañas'],
            'giftcards.index.count_one' => ['campaign', 'campaña'],
            'giftcards.index.declare' => ['Declare a campaign', 'Declarar una campaña'],
            'giftcards.index.declare_explained' => ['The store declares the lot and the campaign issues its cards: one code each, on the sheet that gets printed and cut.', 'La tienda declara el lote y la campaña emite sus tarjetas: un código cada una, en la hoja que se imprime y se corta.'],
            'giftcards.index.declared' => ['The campaign {name} was declared: {cards} cards were issued.', 'La campaña {name} quedó declarada: se emitieron {cards} tarjetas.'],
            'giftcards.index.empty' => ['There are no campaigns to show.', 'No hay campañas que mostrar.'],
            'giftcards.index.expires_at' => ['Expires', 'Caduca'],
            'giftcards.index.explained' => ['A campaign is a batch of gift cards the business declares: how many cards, the balance each one grants, the expiry and the category where its promotion is charged.', 'Una campaña es un lote de tarjetas de regalo que declara el negocio: cuantas tarjetas, el saldo que concede cada una, la caducidad y la categoría donde se carga su promoción.'],
            'giftcards.index.form_card_count' => ['How many cards', 'Cuántas tarjetas'],
            'giftcards.index.form_category' => ['Category of the promotion', 'Categoría de la promoción'],
            'giftcards.index.form_expires' => ['Expiry', 'Caducidad'],
            'giftcards.index.form_granted' => ['Balance each card grants', 'Saldo que concede cada tarjeta'],
            'giftcards.index.form_name' => ['Name of the campaign', 'Nombre de la campaña'],
            'giftcards.index.form_submit' => ['Declare and issue', 'Declarar y emitir'],
            'giftcards.index.money_in' => ['Money in', 'Dinero'],
            'giftcards.index.name' => ['Name', 'Nombre'],
            'giftcards.index.no_expiry' => ['No expiry', 'Sin caducidad'],
            'giftcards.index.pending' => ['Pending', 'Pendientes'],
            'giftcards.index.promotion' => ['Promotion', 'Promoción'],
            'giftcards.index.sold' => ['Sold', 'Vendidas'],
            'giftcards.index.title' => ['Gift card campaigns', 'Campañas de tarjetas'],
            // `giftcards.cards.*`: el copy del BACKOFFICE de las tarjetas sueltas
            // (la lista con su saldo y su titular).
            'giftcards.cards.anonymous' => ['Anonymous', 'Anónima'],
            'giftcards.cards.empty' => ['There are no gift cards to show.', 'No hay tarjetas de regalo que mostrar.'],
            'giftcards.cards.explained' => [
                'The gift cards of the store: what each one grants and who it belongs to.',
                'Las tarjetas de regalo de la tienda: lo que concede cada una y de quién es.',
            ],
            'giftcards.cards.owner' => ['Holder', 'Titular'],
            'giftcards.cards.title' => ['Gift cards', 'Tarjetas de regalo'],
            'giftcards.show.card_balance' => ['Balance', 'Saldo'],
            'giftcards.show.card_code' => ['Code', 'Código'],
            'giftcards.show.card_paid' => ['Paid', 'Pagado'],
            'giftcards.show.card_promotion' => ['Promotion', 'Promoción'],
            'giftcards.show.card_status' => ['Status', 'Estado'],
            'giftcards.show.cards_title' => ['Its cards', 'Sus tarjetas'],
            'giftcards.show.granted' => ['Grants', 'Concede'],
            'giftcards.show.sell' => ['Sell a card', 'Vender una tarjeta'],
            'giftcards.show.sell_confirm' => ['Sell this card', 'Vender esta tarjeta'],
            'giftcards.show.sell_explained' => ['The card grants what the campaign declared; the customer pays what the till charges.', 'La tarjeta concede lo que declaró la campaña; el cliente paga lo que cobra el mostrador.'],
            'giftcards.show.sell_paid' => ['What the customer pays', 'Lo que paga el cliente'],
            'giftcards.show.sheet' => ['Open the codes sheet', 'Ver la hoja de códigos'],
            'giftcards.show.sold_notice' => ['The card {card} was sold: its balance is {balance}.', 'La tarjeta {card} quedó vendida: su saldo es {balance}.'],
            'giftcards.show.status_active' => ['Sold', 'Vendida'],
            'giftcards.show.status_cancelled' => ['Cancelled', 'Cancelada'],
            'giftcards.show.status_issued' => ['Not sold yet', 'Sin vender'],

            // ---------------------------------------------------------------
            // `purchasing.*`: el copy de esta area.
            // ---------------------------------------------------------------
            'purchasing.purchases.count_many' => ['purchases', 'compras'],
            'purchasing.purchases.count_one' => ['purchase', 'compra'],
            'purchasing.purchases.not_written' => ['Not written', 'No escrita'],
            'purchasing.purchases.written' => ['Written', 'Escrita'],
            'purchasing.suppliers.count_many' => ['suppliers', 'proveedores'],
            'purchasing.suppliers.count_one' => ['supplier', 'proveedor'],

            // ---------------------------------------------------------------
            // `reports.*`: el copy de esta area.
            // ---------------------------------------------------------------
            'reports.customer_aging.without_name' => ['Without name', 'Sin nombre'],
            'reports.sales_cashiers.without_cashier' => ['Without cashier', 'Sin cajero'],
            'reports.vat.transfer' => ['Transfer', 'Transferencia'],
            'reports.vat.withholding' => ['Withholding', 'Retención'],

            // ---------------------------------------------------------------
            // `roles.*`: el copy de esta area.
            // ---------------------------------------------------------------
            'roles.index.all_of_them' => ['All of them', 'Todos ellos'],
            'roles.index.every_store' => ['Every store', 'Todas las tiendas'],

            // ---------------------------------------------------------------
            // `accounting.*`: el copy de esta area.
            // ---------------------------------------------------------------
            'accounting.accounts.code_body' => ['The code is the natural key of the account: it is unique in the catalogue and it is stored without spaces and in upper case.', 'El código es la clave natural de la cuenta: es único en el plan y se guarda sin espacios y en mayúsculas.'],
            'accounting.accounts.role_body' => ['A role demands its own type of account: the cash and the receivables are assets, the tax payable is a liability and the revenue is an income. The plan of a store is its own, and a role has one account.', 'Un rol exige su propio tipo de cuenta: la caja y las cuentas por cobrar son activos, la impuesto por pagar es un pasivo y los ingresos son un ingreso. El plan de una tienda es suyo, y un rol tiene una cuenta.'],
            'accounting.banking.body' => ['The money moves from one account of the treasury to another: the till, or a bank account. A movement that touches the till needs an open cash day.', 'El dinero se mueve de una cuenta de la tesorería a otra: la caja, o una cuenta bancaria. Un movimiento que toca la caja necesita un día de caja abierto.'],
            'accounting.expenses.body' => ['The expense is born in the register of the store and its ledger entry is written from it. Paid in cash, it takes the money of the till; paid from the bank, the money never touched the drawer.', 'El gasto nace en la gaveta de la tienda y su asiento contable se escribe desde ahí. Pagado en efectivo, toma el dinero de la caja; pagado desde el banco, el dinero nunca tocó la gaveta.'],
            'accounting.expenses.cancel_body' => ['The expense will be MARKED, never deleted, and its ledger entry will be reversed. The reason is mandatory: an expense cancelled without a reason is an expense nobody knows why it was touched.', 'El gasto quedará MARCADO, nunca eliminado, y su asiento contable se revertirá. El motivo es obligatorio: un gasto cancelado sin motivo es un gasto que nadie sabe por qué se tocó.'],
            'accounting.incomes.cancel_body' => ['The income will be MARKED, never deleted, and its ledger entry will be reversed. The reason is mandatory.', 'El ingreso quedará MARCADO, nunca eliminado, y su asiento contable se revertirá. El motivo es obligatorio.'],

            // ---------------------------------------------------------------
            // `catalog.*`: el copy de esta area.
            // ---------------------------------------------------------------
            'catalog.form.no_tax_body' => ['This product has no fiscal treatment. The till will not charge a line without one: pick a tax category before selling it.', 'Este producto no tiene tratamiento fiscal. La caja no cobrará una línea sin él: elige una categoría de impuesto antes de venderlo.'],
            'catalog.form.store_price_body' => ['The sheet of the product is opened in every active store, with price zero. The price above is the one of {store}.', 'La ficha del producto se abre en cada tienda activa, con precio cero. El precio de arriba es el de {store}.'],

            // ---------------------------------------------------------------
            // `credit.*`: el copy de esta area.
            // ---------------------------------------------------------------
            'credit.installments.body' => ['The plan is the calendar of a credit sale. The interest is simple, it is calculated in the server, and the last quota absorbs the rounding difference. The interest is debt of the customer and income of the store.', 'El plan es el calendario de una venta a crédito. El interés es simple, lo calcula el servidor, y la última cuota absorbe la diferencia de redondeo. El interés es deuda del cliente e ingreso de la tienda.'],
            'credit.installments.collect_body' => ['The quota is collected in cash: the money enters the cash of the day and the balance of the customer goes down. The movement of the customer book and the ledger entry are written together, or neither is written.', 'La cuota se cobra en efectivo: el dinero entra en la caja del día y el saldo del cliente baja. El movimiento del libro del cliente y el asiento contable se escriben juntos, o no se escribe ninguno.'],

            // ---------------------------------------------------------------
            // `fiscal.*`: el copy de esta area.
            // ---------------------------------------------------------------
            'fiscal.contingency.documents_note' => ['The documents that were written on the paper are the ones the reconciliation counts. They have to be inside the range the form carries.', 'Los documentos que se escribieron en el papel son los que cuenta la conciliación. Tienen que estar dentro del rango que lleva el talonario.'],
            'fiscal.contingency.failed_issuances_body' => ['{count} {issuances} of this store could not go through the electronic channel.', '{count} {issuances} de esta tienda no pudieron pasar por el canal electrónico.'],
            'fiscal.contingency.issuance_many' => ['issuances', 'emisiones'],
            'fiscal.contingency.issuance_one' => ['issuance', 'emisión'],
            'fiscal.contingency.paper_body' => ['The paper of {store} is only for contingency, and the form is the paper that came from the printer: the system declares the range it carries and never renumbers it. The physical documents are registered when the contingency ends, and the PDFs are remitted the next day.', 'El papel de {store} es solo para contingencia, y el talonario es el papel que vino de la impresora: el sistema declara el rango que lleva y nunca lo renumera. Los documentos físicos se registran cuando termina la contingencia, y los PDF se remiten al día siguiente.'],
            'fiscal.contingency.paper_note' => ['The paper comes from the printer with its numbers already on it: declare the range it carries and the taxated cause it is opened for. Opening a form issues no receipt and burns no correlative.', 'El papel viene de la impresora con sus números ya puestos: declara el rango que lleva y la causa taxada por la que se abre. Abrir un talonario no emite ningún comprobante y no quema ningún correlativo.'],
            'fiscal.profiles.body' => ['A profile is the fiscal regime of a country: its code, its currency, who signs its documents and how the standard is written down. The regime is declared once; what is edited afterwards is the description of the standard. A profile without a currency cannot emit.', 'Un perfil es el régimen fiscal de un país: su código, su moneda, quién firma sus documentos y cómo se escribe el estándar. El régimen se declara una vez; después se edita la descripción del estándar. Un perfil sin moneda no puede emitir.'],
            'fiscal.providers.body' => ['A provider is the channel a regime emits through. The channel is data and it does not change: what changes is the address of the actor, its reference and its switch. The secret of a channel is never in the database: the row declares the prefix of the environment variable and the secret lives there. A channel without implementation is not emulated: it is declared, and the screen says that it cannot emit.', 'Un proveedor es el canal por el que emite un régimen. El canal es dato y no cambia: lo que cambia es la dirección del actor, su referencia y su interruptor. El secreto de un canal nunca está en la base de datos: la fila declara el prefijo de la variable de entorno y el secreto vive ahí. Un canal sin implementación no se emula: se declara, y la pantalla dice que no puede emitir.'],
            'fiscal.series.body' => ['A series declares the numbering of a store: the regime it belongs to, the role it plays, the authority that assigns the number, the prefix and the authorized range. The numbering is declared once: afterwards only its validity and its authorization change. The counter is moved by the system, never by hand.', 'Una serie declara la numeración de una tienda: el régimen al que pertenece, el rol que cumple, la autoridad que asigna el número, el prefijo y el rango autorizado. La numeración se declara una vez: después solo cambian su validez y su autorización. El contador lo mueve el sistema, nunca a mano.'],

            // ---------------------------------------------------------------
            // `print.*`: el copy de esta area.
            // ---------------------------------------------------------------
            'print.agents.body' => ['A print agent is the terminal that writes the tickets of the LAN destinations. It reports the printers it can reach in its heartbeat, and a destination that its inventory does not cover is a warning, not a rejection: a printer may be off at that moment.', 'Un agente de impresión es el terminal que escribe los tickets de los destinos LAN. Informa en su latido de las impresoras que alcanza, y un destino que su inventario no cubre es una advertencia, no un rechazo: una impresora puede estar apagada en ese momento.'],
            'print.jobs.body' => ['A failed job can be retried: it goes back to the queue with one more attempt and with the same frozen bytes. A job that already went out can be reprinted: the very same bytes, one more time, without issuing a new fiscal document.', 'Un trabajo fallido se puede reintentar: vuelve a la cola con un intento más y con los mismos bytes congelados. Un trabajo que ya salió se puede reimprimir: los mismos bytes, una vez más, sin emitir un comprobante fiscal nuevo.'],
            'print.own_jobs.body' => ['The print jobs you queued, and the ones of the system. This is where you see whether your paper came out, and why it did not when it did not.', 'Los trabajos de impresión que encolaste, y los del sistema. Aquí ves si tu papel salió, y por qué no salió cuando no salió.'],
            'print.printers.body' => ['The code is the key of the catalog: it is stored in upper case and without spaces around, and it cannot be repeated. Every change is written down in the audit log.', 'El código es la clave del catálogo: se guarda en mayúsculas y sin espacios alrededor, y no se puede repetir. Cada cambio queda en la auditoría.'],
            'print.targets.agent_note' => ['The agent declares the printers it can reach in its heartbeat. A destination that its inventory does not cover is a warning, not a rejection: a printer may be off at that moment.', 'El agente declara en su latido las impresoras que alcanza. Un destino que su inventario no cubre es una advertencia, no un rechazo: una impresora puede estar apagada en ese momento.'],
            'print.targets.body' => ['The destination declares what its printer can do: how the bytes are written, where, how wide the paper is, which code page it uses and whether it can print a QR code. The system does not guess any of it. The browser transport has no endpoint: the browser is the destination.', 'El destino declara lo que su impresora puede hacer: cómo se escriben los bytes, dónde, de qué ancho es el papel, qué página de códigos usa y si puede imprimir un QR. El sistema no adivina nada de eso. El transporte del navegador no tiene punto de conexión: el navegador es el destino.'],

            // ---------------------------------------------------------------
            // `purchasing.*`: el copy de esta area.
            // ---------------------------------------------------------------
            'purchasing.purchases.body' => ['The purchase is born in the server: its lines, its lots, the stock that comes in and the debt with the supplier. The stock enters through the lots, so the till never writes it by hand.', 'La compra nace en el servidor: sus líneas, sus lotes, las existencias que entran y la deuda con el proveedor. Las existencias entran por los lotes, así que la caja nunca las escribe a mano.'],
            'purchasing.purchases.cancel_body' => ['The purchase will be MARKED, never deleted, and the stock of ALL its lines will go back to its own lot. The reason is mandatory: a purchase cancelled without a reason is a purchase nobody knows why it was touched.', 'La compra quedará MARCADA, nunca eliminada, y las existencias de TODAS sus líneas volverán a su lote. El motivo es obligatorio: una compra cancelada sin motivo es una compra que nadie sabe por qué se tocó.'],
            'purchasing.suppliers.body' => ['The supplier is born in the catalog and gets its sheet in this store. Its balance is derived from the purchases and the returns: nobody writes it by hand.', 'El proveedor nace en el catálogo y recibe su ficha en esta tienda. Su saldo se deriva de las compras y las devoluciones: nadie lo escribe a mano.'],

            // ---------------------------------------------------------------
            // `roles.*`: el copy de esta area.
            // ---------------------------------------------------------------
            'roles.index.body' => ['A role is a contract: the permissions it has are the ones the screen of the role shows, and the superuser has every one of them without needing a matrix.', 'Un rol es un contrato: los permisos que tiene son los que enseña la pantalla del rol, y el superusuario los tiene todos sin necesitar una matriz.'],

            // ---------------------------------------------------------------
            // `settings.*`: el copy de esta area.
            // ---------------------------------------------------------------
            'settings.delete_account.confirm_body' => ['Once your account is deleted, all of its resources and data will also be permanently deleted. Please enter your password to confirm you would like to permanently delete your account.', 'Cuando se elimine tu cuenta, todos sus recursos y sus datos también se eliminarán de forma permanente. Escribe tu contraseña para confirmar que quieres eliminar tu cuenta definitivamente.'],
            'settings.store.automatic_printing_note' => ['Queue the ticket of every sale as soon as it is charged. With it off, the ticket waits until somebody asks for it.', 'Encola el ticket de cada venta en cuanto se cobra. Con esto apagado, el ticket espera a que alguien lo pida.'],
            'settings.store.cash_threshold_note' => ['A cash difference above this amount needs a reason to close the cash day. Leave it empty to use the global threshold ({global}). The threshold that applies to this store right now is {effective}.', 'Una diferencia de caja por encima de este importe necesita un motivo para cerrar la caja del día. Déjalo vacío para usar el umbral global ({global}). El umbral que se aplica a esta tienda ahora mismo es {effective}.'],
            'settings.store.consumer_threshold_note' => ['A sale without a customer above this amount cannot be charged without the document of the final consumer. Leave it empty to never ask for it.', 'Una venta sin cliente por encima de este importe no se puede cobrar sin el comprobante de consumidor final. Déjalo vacío para no pedirlo nunca.'],
            'settings.store.timezone_note' => ['The clock of this store: the day of the business belongs to the store, not to the server. Leave it on the default to use the timezone of the application.', 'El reloj de esta tienda: el día de negocio es de la tienda, no del servidor. Déjalo en el valor por defecto para usar la zona horaria de la aplicación.'],

            // ---------------------------------------------------------------
            // `users.*`: el copy de esta area.
            // ---------------------------------------------------------------
            'users.index.body' => ['A person without a role cannot do anything: the permissions come from the role. Every change is written down in the audit log with its author and its address.', 'Una persona sin rol no puede hacer nada: los permisos vienen del rol. Cada cambio queda en la auditoría con su autor y su dirección.'],

            // ---------------------------------------------------------------
            // `accounting.*`: el copy de esta area.
            // ---------------------------------------------------------------
            'accounting.accounts.empty' => ['There is no account in the catalogue yet. Create one.', 'Todavía no hay ninguna cuenta en el plan. Crea una.'],

            // ---------------------------------------------------------------
            // `catalog.*`: el copy de esta area.
            // ---------------------------------------------------------------
            'catalog.form.stock_note' => ['The stock is derived from the lots (purchases and adjustments). It cannot be edited here.', 'Las existencias se derivan de los lotes (compras y ajustes). Aquí no se pueden editar.'],
            'catalog.index.empty' => ['There is no product here yet. Create one, or change the filters.', 'Todavía no hay ningún producto aquí. Crea uno, o cambia los filtros.'],

            // ---------------------------------------------------------------
            // `customers.*`: el copy de esta area.
            // ---------------------------------------------------------------
            'customers.index.empty' => ['There is no customer here yet. Create one, or change the search.', 'Todavía no hay ningún cliente aquí. Crea uno, o cambia la búsqueda.'],

            // ---------------------------------------------------------------
            // `fiscal.*`: el copy de esta area.
            // ---------------------------------------------------------------
            'fiscal.contingency.empty' => ['There is no contingency form yet. Open one only when the electronic system cannot issue.', 'Todavía no hay ningún talonario de contingencia. Abre uno solo cuando el sistema electrónico no pueda emitir.'],
            'fiscal.profiles.empty' => ['There is no fiscal profile yet. Declare one: without a regime a store has no numbering.', 'Todavía no hay ningún perfil fiscal. Declara uno: sin régimen una tienda no tiene numeración.'],
            'fiscal.providers.empty' => ['There is no fiscal provider yet. Declare one: without a channel a regime has no way to emit.', 'Todavía no hay ningún proveedor fiscal. Declara uno: sin canal un régimen no tiene cómo emitir.'],
            'fiscal.series.empty' => ['There is no fiscal series yet. Declare one: without a series the till cannot number a document.', 'Todavía no hay ninguna serie fiscal. Declara una: sin serie la caja no puede numerar un documento.'],

            // ---------------------------------------------------------------
            // `print.*`: el copy de esta area.
            // ---------------------------------------------------------------
            'print.agents.empty' => ['There is no print agent in this store yet. An agent registers itself with the store registration secret.', 'Todavía no hay ningún agente de impresión en esta tienda. Un agente se registra con el secreto de registro de la tienda.'],
            'print.printers.empty' => ['There is no printer in the catalog yet. Add one: a print destination always points at a printer.', 'Todavía no hay ninguna impresora en el catálogo. Agrega una: un destino de impresión siempre apunta a una impresora.'],
            'print.targets.empty' => ['There is no print destination in this store yet. Add one: without a destination the till does not print anything.', 'Todavía no hay ningún destino de impresión en esta tienda. Agrega uno: sin destino la caja no imprime nada.'],

            // ---------------------------------------------------------------
            // `roles.*`: el copy de esta area.
            // ---------------------------------------------------------------
            'roles.show.stores_body' => ['The stores where this role operates. With no store marked, the role reaches every store.', 'Las tiendas donde opera este rol. Sin ninguna tienda marcada, el rol alcanza todas las tiendas.'],

            // ---------------------------------------------------------------
            // `accounting.*`: el copy de esta area.
            // ---------------------------------------------------------------
            'accounting.accounts.activate' => ['Activate', 'Activar'],
            'accounting.accounts.activate_description' => ['It will be active again, but it will play NO role: it left the plan when it was deactivated. You have to assign the role again to put it back in the plan.', 'Volverá a estar activa, pero SIN rol: salió del plan cuando se desactivó. Hay que asignarle el rol otra vez para devolverla al plan.'],
            'accounting.accounts.activate_title' => ['Activate the account {code}?', '¿Activar la cuenta {code}?'],
            'accounting.accounts.can_still_charge' => ['The till can still charge, but a collected sale cannot be voided without them: assign them before voiding a sale.', 'La caja todavía puede cobrar, pero una venta cobrada no se puede anular sin ellos: asígnalos antes de anular una venta.'],
            'accounting.accounts.cannot_charge_roles' => ['The till cannot charge without {roles}: assign them before the next sale.', 'La caja no puede cobrar sin {roles}: asígnalos antes de la próxima venta.'],
            'accounting.accounts.changed_title' => ['The plan of a store changed', 'El plan de una tienda cambió'],
            'accounting.accounts.code_example' => ['550000', '550000'],
            'accounting.accounts.create' => ['Create account', 'Crear cuenta'],
            'accounting.accounts.create_error' => ['The account could not be created.', 'No se pudo crear la cuenta.'],
            'accounting.accounts.deactivate' => ['Deactivate', 'Desactivar'],
            'accounting.accounts.deactivate_description' => ['It will leave the plan: it stops fulfilling its role, and the plan of the store may become incomplete. The till cannot charge without every role. Assign the role to another account to complete it.', 'Saldrá del plan: deja de cumplir su rol, y el plan de la tienda puede quedar incompleto. La caja no puede cobrar sin todos los roles. Asigna el rol a otra cuenta para completarlo.'],
            'accounting.accounts.deactivate_title' => ['Deactivate the account {code}?', '¿Desactivar la cuenta {code}?'],
            'accounting.accounts.delete_description' => ['An account can only be deleted when it was never used: no movements, no role and no plan in any store. An account with history is deactivated, not deleted.', 'Una cuenta solo se puede eliminar cuando nunca se usó: sin movimientos, sin rol y sin plan en ninguna tienda. Una cuenta con historial se desactiva, no se elimina.'],
            'accounting.accounts.delete_error' => ['The account could not be deleted.', 'No se pudo eliminar la cuenta.'],
            'accounting.accounts.delete_title' => ['Delete the account {code}?', '¿Eliminar la cuenta {code}?'],
            'accounting.accounts.inactive_role_title' => ['An inactive account cannot play a role.', 'Una cuenta inactiva no puede cumplir un rol.'],
            'accounting.accounts.incomplete_title' => ['The plan of this store is incomplete', 'El plan de esta tienda está incompleto'],
            'accounting.accounts.missing_roles' => ['Missing roles:', 'Roles faltantes:'],
            'accounting.accounts.new' => ['New account', 'Nueva cuenta'],
            'accounting.accounts.role_error' => ['The role could not be saved.', 'No se pudo guardar el rol.'],
            'accounting.accounts.role_in_store' => ['Role in this store', 'Rol en esta tienda'],
            'accounting.accounts.role_of' => ['Role of account {code}', 'Rol de la cuenta {code}'],
            'accounting.accounts.save_error' => ['The account could not be saved.', 'No se pudo guardar la cuenta.'],
            'accounting.accounts.title' => ['Chart of accounts', 'Plan de cuentas'],
            // `accounting.accounts.transit_split_*`: la CADENA DE TRANSITO
            // partida (F3-52). Es configuracion, no un defecto: se avisa.
            'accounting.accounts.transit_split_title' => ['The chain of the stock in transit is SPLIT', 'La cadena de la mercadería en tránsito está PARTIDA'],
            'accounting.accounts.transit_split_body' => ['Two stores do not use the same account for the stock in transit: each local ledger is right, but the "on the road" of the chain stays split and does not net to zero. It is a configuration, not a defect, and it is not blocked.', 'Dos tiendas no usan la misma cuenta para la mercadería en tránsito: cada libro local está bien, pero el "en camino" de la cadena queda partido y no netea a cero. Es configuración, no un defecto, y no se bloquea.'],
            'accounting.accounts.type_hint' => ['Type of the account', 'Tipo de la cuenta'],
            'accounting.accounts.withheld_tax' => ['Withheld tax', 'Impuesto retenido'],
            'accounting.audit.empty' => ['Nothing has been written in the audit trail yet.', 'Todavía no se ha escrito nada en la auditoría.'],
            'accounting.audit.in_the_trail' => ['in the audit trail', 'en la auditoría'],
            'accounting.audit.system' => ['System', 'Sistema'],
            'accounting.audit.title' => ['Audit trail', 'Auditoría'],
            'accounting.banking.amount_example' => ['60.00', '60.00'],
            'accounting.banking.bank_that_gives' => ['Bank account that gives the money', 'Cuenta bancaria que da el dinero'],
            'accounting.banking.bank_that_receives' => ['Bank account that receives the money', 'Cuenta bancaria que recibe el dinero'],
            'accounting.banking.deposit_example' => ['Deposit to the bank', 'Depósito al banco'],
            'accounting.banking.empty' => ['There is no bank movement yet.', 'Todavía no hay movimientos bancarios.'],
            'accounting.banking.new' => ['New movement', 'Nuevo movimiento'],
            'accounting.banking.new_title' => ['New bank movement', 'Nuevo movimiento bancario'],
            'accounting.banking.reference_example' => ['DEP-0001', 'DEP-0001'],
            'accounting.banking.register' => ['Register movement', 'Registrar movimiento'],
            'accounting.banking.register_error' => ['The bank movement could not be registered.', 'No se pudo registrar el movimiento bancario.'],
            'accounting.banking.where_from' => ['Where the money comes from', 'De dónde viene el dinero'],
            'accounting.banking.where_to' => ['Where the money goes', 'A dónde va el dinero'],
            'accounting.expenses.amount_example' => ['25.00', '25.00'],
            'accounting.expenses.bank_of_expense' => ['Bank account of the expense', 'Cuenta bancaria del gasto'],
            'accounting.expenses.cancel_action' => ['Cancel the expense', 'Cancelar el gasto'],
            'accounting.expenses.cancel_error' => ['The expense could not be cancelled.', 'No se pudo cancelar el gasto.'],
            'accounting.expenses.cancel_title' => ['Cancel the expense?', '¿Cancelar el gasto?'],
            'accounting.expenses.category_hint' => ['Category of the expense', 'Categoría del gasto'],
            'accounting.expenses.create' => ['Create expense', 'Crear gasto'],
            'accounting.expenses.create_error' => ['The expense could not be created.', 'No se pudo crear el gasto.'],
            'accounting.expenses.description_example' => ['Stationery of the store', 'Papelería de la tienda'],
            'accounting.expenses.empty' => ['There is no expense yet.', 'Todavía no hay gastos.'],
            'accounting.expenses.new' => ['New expense', 'Nuevo gasto'],
            'accounting.expenses.paid_from_hint' => ['Where the expense is paid from', 'De dónde se paga el gasto'],
            'accounting.expenses.reason_example' => ['Registered twice', 'Registrado dos veces'],
            'accounting.expenses.reference_example' => ['INV-0001', 'INV-0001'],
            'accounting.incomes.amount_example' => ['80.00', '80.00'],
            'accounting.incomes.bank_of_income' => ['Bank account of the income', 'Cuenta bancaria del ingreso'],
            'accounting.incomes.born_in_register' => ['The income is born in the register of the store and its ledger entry is written from it.', 'El ingreso nace en la gaveta de la tienda y su asiento contable se escribe desde ahí.'],
            'accounting.incomes.cancel_action' => ['Cancel the income', 'Cancelar el ingreso'],
            'accounting.incomes.cancel_error' => ['The income could not be cancelled.', 'No se pudo cancelar el ingreso.'],
            'accounting.incomes.cancel_title' => ['Cancel the income?', '¿Cancelar el ingreso?'],
            'accounting.incomes.create' => ['Create income', 'Crear ingreso'],
            'accounting.incomes.create_error' => ['The income could not be created.', 'No se pudo crear el ingreso.'],
            'accounting.incomes.description_example' => ['Rent collected', 'Renta cobrada'],
            'accounting.incomes.empty' => ['There is no income yet.', 'Todavía no hay ingresos.'],
            'accounting.incomes.new' => ['New income', 'Nuevo ingreso'],
            'accounting.incomes.origin_hint' => ['Origin of the income', 'Origen del ingreso'],
            'accounting.incomes.where_enters' => ['Where the money enters', 'Por dónde entra el dinero'],

            // ---------------------------------------------------------------
            // `auth.*`: el copy de esta area.
            // ---------------------------------------------------------------
            'auth.confirm.hint' => ['This is a secure area of the application. Please confirm your password before continuing.', 'Esta es una zona segura de la aplicación. Confirma tu contraseña para continuar.'],
            'auth.confirm.title' => ['Confirm your password', 'Confirma tu contraseña'],
            'auth.forgot.action' => ['Email password reset link', 'Enviar el enlace de restablecimiento'],
            'auth.forgot.hint' => ['Enter your email to receive a password reset link', 'Escribe tu correo para recibir un enlace de restablecimiento'],
            'auth.forgot.log_in' => ['log in', 'iniciar sesión'],
            'auth.forgot.or_return' => ['Or, return to', 'O vuelve a'],
            'auth.forgot.title' => ['Forgot password', 'Olvidé la contraseña'],
            'auth.login.email_placeholder' => ['email@example.com', 'email@example.com'],
            'auth.login.forgot' => ['Forgot password?', '¿Olvidaste la contraseña?'],
            'auth.login.hint' => ['Enter your email and password below to log in', 'Escribe tu correo y tu contraseña para iniciar sesión'],
            'auth.login.remember' => ['Remember me', 'Recuérdame'],
            'auth.login.title' => ['Log in to your account', 'Inicia sesión en tu cuenta'],
            'auth.register.action' => ['Register', 'Registrarse'],
            'auth.register.have_account' => ['Already have an account?', '¿Ya tienes una cuenta?'],
            'auth.register.hint' => ['Enter your details below to create your account', 'Escribe tus datos para crear tu cuenta'],
            'auth.register.no_account' => ['Don\'t have an account?', '¿No tienes una cuenta?'],
            'auth.register.sign_up' => ['Sign up', 'Registrarse'],
            'auth.register.title' => ['Create an account', 'Crea una cuenta'],
            'auth.reset.hint' => ['Please enter your new password below', 'Escribe tu contraseña nueva'],
            'auth.reset.title' => ['Reset password', 'Restablecer contraseña'],
            'auth.verify.email_verification' => ['Email verification', 'Verificación de correo'],
            'auth.verify.hint' => ['Please verify your email address by clicking on the link we just emailed to you.', 'Verifica tu correo electrónico haciendo clic en el enlace que te acabamos de enviar.'],
            'auth.verify.resend' => ['Resend verification email', 'Reenviar el correo de verificación'],
            'auth.verify.sent' => ['A new verification link has been sent to the email address you provided during registration.', 'Se envió un nuevo enlace de verificación al correo electrónico que diste al registrarte.'],
            'auth.verify.title' => ['Verify email', 'Verifica tu correo'],

            // ---------------------------------------------------------------
            // `catalog.*`: el copy de esta area.
            // ---------------------------------------------------------------
            'catalog.form.back' => ['Back to the catalog', 'Volver al catálogo'],
            'catalog.form.category_applies' => ['The category of the product applies in this store. The price endpoint can set an override for a store.', 'La categoría del producto aplica en esta tienda. El destino de impresión puede fijar una sustitución por tienda.'],
            'catalog.form.default_supplier' => ['Default supplier', 'Proveedor por defecto'],
            'catalog.form.default_supplier_note' => ['The supplier that replenishes this product. The line of a sale keeps the supplier of the moment.', 'El proveedor que repone este producto. La línea de una venta guarda el proveedor del momento.'],
            'catalog.form.price_of_store' => ['The price of a store is set in that store: this sheet edits the price of', 'El precio de una tienda se fija en esa tienda: esta hoja edita el precio de'],
            'catalog.form.prices' => ['Prices', 'Precios'],
            'catalog.form.prices_by_store' => ['Prices by store', 'Precios por tienda'],
            'catalog.form.product_prefix' => ['Product:', 'Producto:'],
            'catalog.form.purchase_price_in' => ['Purchase price in', 'Precio de compra en'],
            'catalog.form.sell_price_in' => ['Sell price in', 'Precio de venta en'],
            'catalog.form.service_note' => ['A service does not create a lot and does not consume stock.', 'Un servicio no crea lote ni consume existencias.'],
            'catalog.form.shows_in_till' => ['It shows up in the till of', 'Aparece en la caja de'],
            'catalog.form.standard' => ['Document standard', 'Estándar de documento'],
            'catalog.form.standard_example' => ['seniat_means', 'seniat_means'],
            'catalog.form.stock_in' => ['Stock in', 'Existencias en'],
            'catalog.form.store_override' => ['This store overrides the category of the product: the override of {store} is the one that applies here.', 'Esta tienda sustituye la categoría del producto: la sustitución de {store} es la que aplica aquí.'],
            'catalog.form.this_store' => ['This store', 'Esta tienda'],
            'catalog.form.without_box' => ['Without box', 'Sin caja'],
            'catalog.form.without_brand' => ['Without brand', 'Sin marca'],
            'catalog.form.without_category' => ['Without category', 'Sin categoría'],
            'catalog.form.without_supplier' => ['Without supplier', 'Sin proveedor'],
            'catalog.form.without_tax_category' => ['Without tax category', 'Sin categoría de impuesto'],
            'catalog.form.without_unit' => ['Without unit', 'Sin unidad'],
            'catalog.index.inactive' => ['Inactive', 'Inactivo'],
            'catalog.index.new' => ['New product', 'Nuevo producto'],
            'catalog.index.search_placeholder' => ['Search by code or name', 'Buscar por código o nombre'],

            // ---------------------------------------------------------------
            // `common.*`: el copy de esta area.
            // ---------------------------------------------------------------
            'common.account' => ['Account', 'Cuenta'],
            'common.action' => ['Action', 'Acción'],
            'common.actions' => ['Actions', 'Acciones'],
            'common.active' => ['Active', 'Activo'],
            'common.add_line' => ['Add a line', 'Agregar una línea'],
            'common.address' => ['Address', 'Dirección'],
            'common.amount' => ['Amount', 'Importe'],
            'common.amount_example' => ['0.0000', '0.0000'],
            'common.appearance' => ['Appearance', 'Apariencia'],
            'common.appearance_dark' => ['Dark', 'Oscuro'],
            'common.appearance_light' => ['Light', 'Claro'],
            'common.appearance_system' => ['System', 'Sistema'],
            'common.apply' => ['Apply', 'Aplicar'],
            'common.attempts' => ['Attempts', 'Intentos'],
            'common.balance' => ['Balance', 'Saldo'],
            'common.bank_account' => ['Bank account', 'Cuenta bancaria'],
            'common.bank_movements' => ['Bank movements', 'Movimientos bancarios'],
            'common.base' => ['Base', 'Base'],
            'common.box' => ['Box', 'Caja'],
            'common.brand' => ['Brand', 'Marca'],
            'common.breadcrumb' => ['breadcrumb', 'ruta de navegación'],
            'common.business_date' => ['Business date', 'Fecha de negocio'],
            'common.cash' => ['Cash', 'Efectivo'],
            'common.cash_book' => ['Cash book', 'Libro de caja'],
            'common.cash_count' => ['Cash count', 'Conteo de caja'],
            'common.cash_day' => ['Cash day', 'Caja del día'],
            'common.cashier' => ['Cashier', 'Cajero'],
            'common.catalog' => ['Catalog', 'Catálogo'],
            // EL CATALOGO MAESTRO: los cuatro selectores que el negocio
            // administra (categorias, marcas, unidades y cajas). No es el
            // catalogo de PRODUCTOS (`common.catalog`): son dos puertas.
            'common.catalog_masters' => ['Catalogue masters', 'Maestros del catálogo'],
            'common.category' => ['Category', 'Categoría'],
            'common.channel' => ['Channel', 'Canal'],
            'common.characters_per_line' => ['Characters per line', 'Caracteres por línea'],
            'common.close' => ['Close', 'Cerrar'],
            'common.closed_by' => ['Closed by', 'Cerrada por'],
            'common.code' => ['Code', 'Código'],
            'common.code_page' => ['Code page', 'Página de códigos'],
            'common.collect' => ['Collect', 'Cobrar'],
            'common.collected' => ['Collected', 'Cobrado'],
            'common.counted' => ['Counted', 'Contado'],
            'common.country' => ['Country', 'País'],
            'common.credit' => ['Credit', 'Haber'],
            'common.credit_limit' => ['Credit limit', 'Límite de crédito'],
            'common.currency' => ['Currency', 'Moneda'],
            'common.customer_aging' => ['Customer aging', 'Antigüedad de clientes'],
            'common.customers' => ['Customers', 'Clientes'],
            'common.dashboard' => ['Dashboard', 'Panel'],
            'common.debit' => ['Debit', 'Debe'],
            'common.delete' => ['Delete', 'Eliminar'],
            'common.description' => ['Description', 'Descripción'],
            'common.destination' => ['Destination', 'Destino'],
            'common.destinations' => ['Destinations', 'Destinos'],
            'common.detail' => ['Detail', 'Detalle'],
            'common.difference' => ['Difference', 'Diferencia'],
            'common.document' => ['Document', 'Documento'],
            'common.documentation' => ['Documentation', 'Documentación'],
            'common.documents' => ['Documents', 'Documentos'],
            'common.due' => ['Due', 'Debe'],
            'common.due_date' => ['Due date', 'Fecha de vencimiento'],
            'common.edit' => ['Edit', 'Editar'],
            'common.email' => ['Email', 'Correo'],
            'common.email_address' => ['Email address', 'Correo electrónico'],
            'common.endpoint' => ['Endpoint', 'Punto de conexión'],
            'common.entered_in' => ['Entered in', 'Ingresado en'],
            'common.entity' => ['Entity', 'Entidad'],
            'common.every_action' => ['Every action', 'Cada acción'],
            'common.every_category' => ['Every category', 'Cada categoría'],
            'common.every_entity' => ['Every entity', 'Cada entidad'],
            'common.every_status' => ['Every status', 'Cada estado'],
            'common.everyone' => ['Everyone', 'Todos'],
            'common.expected' => ['Expected', 'Esperado'],
            'common.expenses' => ['Expenses', 'Gastos'],
            'common.export_csv' => ['Export CSV', 'Exportar CSV'],
            'common.failure' => ['Failure', 'Fallo'],
            'common.filter' => ['Filter', 'Filtrar'],
            'common.fiscal_profiles' => ['Fiscal profiles', 'Perfiles fiscales'],
            'common.fiscal_providers' => ['Fiscal providers', 'Proveedores fiscales'],
            'common.fiscal_series' => ['Fiscal series', 'Series fiscales'],
            'common.from' => ['From', 'Desde'],
            'common.gift_card_campaigns' => ['Gift card campaigns', 'Campañas de tarjetas'],
            'common.gift_cards' => ['Gift cards', 'Tarjetas de regalo'],
            'common.inactive' => ['Inactive', 'Inactivo'],
            'common.incomes' => ['Incomes', 'Ingresos'],
            'common.installation' => ['Installation', 'Instalación'],
            'common.installments' => ['Installments', 'Cuotas'],
            'common.inventory' => ['Inventory', 'Inventario'],
            'common.invoice' => ['Invoice', 'Factura'],
            'common.job' => ['Job', 'Trabajo'],
            'common.kind' => ['Kind', 'Clase'],
            'common.last_heartbeat' => ['Last heartbeat', 'Último latido'],
            'common.ledger' => ['Ledger', 'Libro mayor'],
            'common.log_in' => ['Log in', 'Iniciar sesión'],
            'common.low_stock' => ['Low stock', 'Existencias bajas'],
            'common.mobile' => ['Mobile', 'Móvil'],
            'common.more' => ['More', 'Más'],
            'common.my_tickets' => ['My tickets', 'Mis tickets'],
            'common.name' => ['Name', 'Nombre'],
            'common.navigation_menu' => ['Navigation Menu', 'Menú de navegación'],
            'common.net' => ['Net', 'Neto'],
            'common.never' => ['Never', 'Nunca'],
            'common.next' => ['Next', 'Siguiente'],
            'common.no_printer' => ['No printer', 'Sin impresora'],
            'common.no_role' => ['No role', 'Sin rol'],
            'common.not_declared' => ['Not declared', 'No declarado'],
            'common.number_of_quotas' => ['Number of quotas', 'Número de cuotas'],
            'common.numeration' => ['Numbering', 'Numeración'],
            'common.optional' => ['Optional', 'Opcional'],
            'common.origin' => ['Origin', 'Origen'],
            'common.page' => ['Page', 'Página'],
            'common.paid_from' => ['Paid from', 'Pagado desde'],
            'common.paper_contingency' => ['Paper contingency', 'Contingencia de papel'],
            'common.password' => ['Password', 'Contraseña'],
            'common.password_confirmation' => ['Repeat the password', 'Repite la contraseña'],
            'common.people' => ['People', 'Personas'],
            'common.permissions' => ['Permissions', 'Permisos'],
            'common.phone' => ['Phone', 'Teléfono'],
            'common.previous' => ['Previous', 'Anterior'],
            'common.price' => ['Price', 'Precio'],
            'common.principal' => ['Principal', 'Capital'],
            'common.print_action' => ['Print', 'Imprimir'],
            'common.print_agents' => ['Print agents', 'Agentes de impresión'],
            'common.print_destinations' => ['Print destinations', 'Destinos de impresión'],
            'common.print_queue' => ['Print queue', 'Cola de impresión'],
            'common.printer' => ['Printer', 'Impresora'],
            'common.printer_code_example' => ['EPI-80MM', 'EPI-80MM'],
            'common.printers' => ['Printers', 'Impresoras'],
            'common.profile' => ['Profile', 'Perfil'],
            'common.profit_and_loss' => ['Profit and loss', 'Pérdidas y ganancias'],
            'common.purchase_price' => ['Purchase price', 'Precio de compra'],
            'common.purchases' => ['Purchases', 'Compras'],
            'common.qr' => ['QR', 'QR'],
            'common.quota' => ['Quota', 'Cuota'],
            'common.quotations' => ['Quotations', 'Cotizaciones'],
            'common.range' => ['Range', 'Rango'],
            'common.rate' => ['Rate', 'Alícuota'],
            'common.reference' => ['Reference', 'Referencia'],
            'common.repository' => ['Repository', 'Repositorio'],
            'common.result' => ['Result', 'Resultado'],
            'common.retry' => ['Retry', 'Reintentar'],
            'common.returns' => ['Returns', 'Devoluciones'],
            'common.revoked' => ['Revoked', 'Revocado'],
            'common.role' => ['Role', 'Rol'],
            'common.roles' => ['Roles', 'Roles'],
            'common.sales' => ['Sales', 'Ventas'],
            'common.sales_by_cashier' => ['Sales by cashier', 'Ventas por cajero'],
            'common.sales_by_period' => ['Sales by period', 'Ventas por período'],
            'common.sales_by_product' => ['Sales by product', 'Ventas por producto'],
            'common.sales_by_category' => ['Sales by category', 'Ventas por categoría'],
            'common.purchases_by_product' => ['Purchases by product', 'Compras por producto'],
            'common.sale_payments' => ['Sale payments', 'Pagos de venta'],
            'common.supplier_payments' => ['Supplier payments', 'Pagos a proveedores'],
            'common.payments' => ['Payments', 'Pagos'],
            'reports.sale_payments.empty' => ['No payments in this period', 'No hay pagos en este periodo'],
            'reports.supplier_payments.empty' => ['No payments in this period', 'No hay pagos en este periodo'],
            'common.supplier_aging' => ['Supplier aging', 'Deuda con proveedores'],
            'common.supplier' => ['Supplier', 'Proveedor'],
            'reports.supplier_aging.oldest_charge' => ['Oldest charge', 'Carga más antigua'],
            'reports.supplier_aging.age_days_label' => ['Age (days)', 'Antigüedad (días)'],
            'reports.supplier_aging.open_charges' => ['Open charges', 'Cargas abiertas'],
            'reports.supplier_aging.age_days' => ['{days} days', '{days} días'],
            'reports.supplier_aging.without_name' => ['Without a name', 'Sin nombre'],
            'reports.supplier_aging.empty' => ['No debt with the suppliers', 'No hay deuda con los proveedores'],
            'common.save' => ['Save', 'Guardar'],
            'common.saved' => ['Saved', 'Guardado'],
            'common.search' => ['Search', 'Buscar'],
            'common.sell_price' => ['Sell price', 'Precio de venta'],
            'common.service' => ['Service', 'Servicio'],
            'common.sidebar_navigation' => ['Sidebar Navigation', 'Navegación de la barra lateral'],
            'common.signature' => ['Signature', 'Firma'],
            'common.slug' => ['Slug', 'Slug'],
            'common.state' => ['State', 'Estado'],
            'common.stock' => ['Stock', 'Existencias'],
            'common.store' => ['Store', 'Tienda'],
            'common.stores' => ['Stores', 'Tiendas'],
            'common.supplier' => ['Supplier', 'Proveedor'],
            'common.suppliers' => ['Suppliers', 'Proveedores'],
            'common.tax_amount' => ['Tax amount', 'Importe del impuesto'],
            'common.tax_category' => ['Tax category', 'Categoría de impuesto'],
            'common.tax_id' => ['Tax id', 'Identificación fiscal'],
            'common.test' => ['Test', 'Probar'],
            'common.timezone' => ['Timezone', 'Zona horaria'],
            'common.to' => ['To', 'Hasta'],
            'common.toggle_sidebar' => ['Toggle Sidebar', 'Mostrar u ocultar la barra lateral'],
            'common.toggle_theme' => ['Toggle theme', 'Cambiar el tema'],
            'common.transfers' => ['Transfers', 'Transferencias'],
            'common.transport' => ['Transport', 'Transporte'],
            'common.unit' => ['Unit', 'Unidad'],
            'common.unit_price' => ['Unit price', 'Precio unitario'],
            'common.username' => ['Username', 'Usuario'],
            'common.users' => ['Users', 'Usuarios'],
            'common.value' => ['Value', 'Valor'],
            'common.valued_inventory' => ['Valued inventory', 'Inventario valuado'],
            'common.stock_in_transit' => ['Stock in transit', 'Mercadería en tránsito'],
            'common.vat_by_rate' => ['VAT by rate', 'IVA por alícuota'],
            'common.void_requests' => ['Void requests', 'Solicitudes de anulación'],
            'common.when' => ['When', 'Cuándo'],
            'common.who' => ['Who', 'Quién'],
            'common.width' => ['Width', 'Ancho'],
            'common.z_by_period' => ['Z by period', 'Z por período'],
            'common.zip_code' => ['Zip code', 'Código postal'],

            // ---------------------------------------------------------------
            // `credit.*`: el copy de esta area.
            // ---------------------------------------------------------------
            'credit.customer_installments.age_days' => ['{days} days', '{days} días'],
            'credit.customer_installments.credit_in_favour' => ['Credit in favour', 'Crédito a favor'],
            'credit.customer_installments.no_plan' => ['This customer has no installment plan.', 'Este cliente no tiene plan de cuotas.'],
            'credit.customer_installments.oldest_debt' => ['Oldest debt', 'Deuda más antigua'],
            'credit.installments.agree' => ['Agree the plan', 'Aceptar el plan'],
            'credit.installments.collect_error' => ['The quota could not be collected.', 'No se pudo cobrar la cuota.'],
            'credit.installments.collect_title' => ['Collect the quota', 'Cobrar la cuota'],
            'credit.installments.create_error' => ['The plan could not be created.', 'No se pudo crear el plan.'],
            'credit.installments.credit_sale' => ['Credit sale', 'Venta a crédito'],
            'credit.installments.credit_sale_hint' => ['Credit sale of the plan', 'Venta a crédito del plan'],
            'credit.installments.date_example' => ['2026-12-01', '2026-12-01'],
            'credit.installments.due_on' => ['Due on', 'Vence el'],
            'credit.installments.empty' => ['There is no installment plan yet.', 'Todavía no hay planes de cuotas.'],
            'credit.installments.first_due_date' => ['First due date', 'Primera fecha de vencimiento'],
            'credit.installments.interest' => ['Interest percentage', 'Porcentaje de interés'],
            'credit.installments.new' => ['New plan', 'Nuevo plan'],
            'credit.installments.new_title' => ['New installment plan', 'Nuevo plan de cuotas'],
            'credit.installments.number_example' => ['3', '3'],
            'credit.installments.quotas_from' => ['quotas from', 'cuotas desde'],
            'credit.installments.sale' => ['Sale', 'Venta'],

            // ---------------------------------------------------------------
            // `customers.*`: el copy de esta area.
            // ---------------------------------------------------------------
            'customers.form.back' => ['Back to the customers', 'Volver a los clientes'],
            'customers.form.city' => ['City', 'Ciudad'],
            'customers.form.document_hint' => ['The document identifies the customer, and it is unique.', 'El documento identifica al cliente, y es único.'],
            'customers.form.limit_label' => ['Limit: {amount}', 'Límite: {amount}'],
            'customers.form.without_country' => ['Without country', 'Sin país'],
            'customers.form.without_limit' => ['Without a limit. The sheet warns when the debt goes over it.', 'Sin límite. La ficha avisa cuando la deuda lo supera.'],
            'customers.index.new' => ['New customer', 'Nuevo cliente'],
            'customers.index.over_limit' => ['Over the limit', 'Sobre el límite'],
            'customers.index.search_placeholder' => ['Search by name or document', 'Buscar por nombre o documento'],
            'customers.index.within_limit' => ['Within the limit', 'Dentro del límite'],
            'customers.show.address_label' => ['Address:', 'Dirección:'],
            'customers.show.balance_after' => ['Balance after', 'Saldo después'],
            'customers.show.book' => ['Book of the customer', 'Libro del cliente'],
            'customers.show.cached_mismatch' => ['The cached balance does not match', 'El saldo en caché no coincide'],
            'customers.show.cached_mismatch_body' => ['The cached balance ({cached}) does not match the derived balance ({derived}). The cache can go stale; the derived balance is the truth.', 'El saldo en caché ({cached}) no coincide con el saldo derivado ({derived}). La caché puede quedarse vieja; el saldo derivado es la verdad.'],
            'customers.show.cannot_pay' => ['Your role cannot register the payments of a customer.', 'Tu rol no puede registrar los pagos de un cliente.'],
            'customers.show.city_label' => ['City:', 'Ciudad:'],
            'customers.show.email_label' => ['Email:', 'Correo:'],
            'customers.show.is_used' => ['is used.', 'se usa.'],
            'customers.show.mobile_label' => ['Mobile:', 'Móvil:'],
            'customers.show.no_movement' => ['There is no movement yet: this customer does not owe anything and has not paid anything.', 'Todavía no hay movimientos: este cliente no debe nada y no ha pagado nada.'],
            'customers.show.no_sheet' => ['No sheet in this store', 'Sin ficha en esta tienda'],
            'customers.show.no_sheet_in' => ['This customer has no sheet in', 'Este cliente no tiene ficha en'],
            'customers.show.over_limit' => ['Over the credit limit', 'Sobre el límite de crédito'],
            'customers.show.over_limit_body' => ['The debt of this customer ({due}) is over their credit limit ({limit}).', 'La deuda de este cliente ({due}) supera su límite de crédito ({limit}).'],
            'customers.show.phone_label' => ['Phone:', 'Teléfono:'],
            'customers.show.status_label' => ['Status:', 'Estado:'],
            'customers.show.without_date' => ['Without a date, the business date of', 'Sin fecha, se usa la fecha de negocio de'],
            'customers.show.without_document' => ['Without document', 'Sin documento'],

            // ---------------------------------------------------------------
            // `fiscal.*`: el copy de esta area.
            // ---------------------------------------------------------------
            'fiscal.contingency.about' => ['About the paper contingency', 'Sobre la contingencia de papel'],
            'fiscal.contingency.cause' => ['Cause', 'Causa'],
            'fiscal.contingency.cause_hint' => ['Cause of the contingency', 'Causa de la contingencia'],
            'fiscal.contingency.cause_placeholder' => ['Choose a cause', 'Elige una causa'],
            'fiscal.contingency.control_range' => ['Control range', 'Rango de control'],
            'fiscal.contingency.document_range' => ['Document range', 'Rango de documentos'],
            'fiscal.contingency.documents_used' => ['Documents used', 'Documentos usados'],
            'fiscal.contingency.first_control' => ['First control number', 'Primer número de control'],
            'fiscal.contingency.first_control_used' => ['First control number used', 'Primer número de control usado'],
            'fiscal.contingency.first_document' => ['First document number', 'Primer número de documento'],
            'fiscal.contingency.first_document_used' => ['First document used', 'Primer documento usado'],
            'fiscal.contingency.last_control' => ['Last control number', 'Último número de control'],
            'fiscal.contingency.last_control_used' => ['Last control number used', 'Último número de control usado'],
            'fiscal.contingency.last_document' => ['Last document number', 'Último número de documento'],
            'fiscal.contingency.last_document_used' => ['Last document used', 'Último documento usado'],
            'fiscal.contingency.open_form' => ['Open a form', 'Abrir un talonario'],
            'fiscal.contingency.open_the_form' => ['Open the form', 'Abrir el talonario'],
            'fiscal.contingency.open_title' => ['Open a contingency form', 'Abrir un talonario de contingencia'],
            'fiscal.contingency.print_sheet' => ['Print the sheet', 'Imprimir la hoja'],
            'fiscal.contingency.register' => ['Register', 'Registrar'],
            'fiscal.contingency.register_used' => ['Register the physical documents used', 'Registrar los documentos físicos usados'],
            'fiscal.contingency.remit' => ['Remit', 'Remitir'],
            'fiscal.contingency.reprint_hint' => ['Why the sheet goes out again', 'Por qué sale otra vez la hoja'],
            'fiscal.contingency.reprint_reason' => ['Reason of the reprint', 'Motivo de la reimpresión'],
            'fiscal.profiles.about' => ['About this profile', 'Sobre este perfil'],
            'fiscal.profiles.allows_holes' => ['Allows holes', 'Permite huecos'],
            'fiscal.profiles.code_example' => ['VE_MEDIOS_DIGITALES', 'VE_MEDIOS_DIGITALES'],
            'fiscal.profiles.country_placeholder' => ['Choose a country', 'Elige un país'],
            'fiscal.profiles.currency_hint' => ['Currency of the regime', 'Moneda del régimen'],
            'fiscal.profiles.currency_placeholder' => ['Choose a currency', 'Elige una moneda'],
            'fiscal.profiles.digital_media' => ['Digital media (SENIAT)', 'Medios digitales (SENIAT)'],
            'fiscal.profiles.fiscal_id_hint' => ['The official pattern of the fiscal id', 'El patrón oficial de la identificación fiscal'],
            'fiscal.profiles.fiscal_id_pattern' => ['Fiscal id pattern', 'Patrón de la identificación fiscal'],
            'fiscal.profiles.new' => ['New profile', 'Nuevo perfil'],
            'fiscal.profiles.numbering_scheme' => ['Numbering scheme', 'Esquema de numeración'],
            'fiscal.profiles.numbering_scheme_example' => ['serie_emisor+control', 'serie_emisor+control'],
            'fiscal.profiles.requires_control' => ['Requires a control number', 'Exige número de control'],
            'fiscal.profiles.requires_range' => ['Requires an authorized range', 'Exige rango autorizado'],
            'fiscal.profiles.rounding' => ['Rounding', 'Redondeo'],
            'fiscal.profiles.rounding_placeholder' => ['Choose a rounding rule', 'Elige una regla de redondeo'],
            'fiscal.profiles.rounding_rule' => ['Rounding rule', 'Regla de redondeo'],
            'fiscal.profiles.save_error' => ['The fiscal profile could not be saved.', 'No se pudo guardar el perfil fiscal.'],
            'fiscal.profiles.schema_reference' => ['Schema reference', 'Referencia del esquema'],
            'fiscal.profiles.schema_reference_example' => ['https://...', 'https://...'],
            'fiscal.profiles.schema_version' => ['Schema version', 'Versión del esquema'],
            'fiscal.profiles.schema_version_example' => ['1.0', '1.0'],
            'fiscal.profiles.signer' => ['Signer', 'Firmante'],
            'fiscal.profiles.signer_hint' => ['Model that signs the documents', 'Modelo que firma los documentos'],
            'fiscal.profiles.signer_placeholder' => ['Choose a signer', 'Elige un firmante'],
            'fiscal.profiles.standard' => ['Standard', 'Estándar'],
            'fiscal.profiles.tax_included' => ['Tax included by default', 'Impuesto incluido por defecto'],
            'fiscal.profiles.valid_from' => ['Valid from', 'Válido desde'],
            'fiscal.profiles.valid_until' => ['Valid until', 'Válido hasta'],
            'fiscal.profiles.xml_namespace' => ['XML namespace', 'Espacio de nombres XML'],
            'fiscal.profiles.xml_namespace_example' => ['http://...', 'http://...'],
            'fiscal.profiles.xsd' => ['XSD', 'XSD'],
            'fiscal.profiles.xsd_example' => ['https://.../schema.xsd', 'https://.../schema.xsd'],
            'fiscal.providers.about' => ['About this channel', 'Sobre este canal'],
            'fiscal.providers.authentication' => ['Authentication', 'Autenticación'],
            'fiscal.providers.authentication_example' => ['token', 'token'],
            'fiscal.providers.cannot_emit' => ['Cannot emit', 'No puede emitir'],
            'fiscal.providers.cannot_emit_yet' => ['cannot emit yet', 'todavía no puede emitir'],
            'fiscal.providers.channel_hint' => ['Channel of the provider', 'Canal del proveedor'],
            'fiscal.providers.channel_placeholder' => ['Choose a channel', 'Elige un canal'],
            'fiscal.providers.code_example' => ['local_printer', 'local_printer'],
            'fiscal.providers.credential_prefix' => ['Credential prefix', 'Prefijo de credenciales'],
            'fiscal.providers.credential_prefix_example' => ['MY_PROVIDER', 'MY_PROVIDER'],
            'fiscal.providers.credentials_hint' => ['A reference to the agreement, never the secret', 'Una referencia al acuerdo, nunca el secreto'],
            'fiscal.providers.credentials_reference' => ['Credentials reference', 'Referencia de credenciales'],
            'fiscal.providers.environments' => ['Environments', 'Entornos'],
            'fiscal.providers.local_printer' => ['The local printer of the system', 'La impresora local del sistema'],
            'fiscal.providers.new' => ['New provider', 'Nuevo proveedor'],
            'fiscal.providers.profile_placeholder' => ['Choose a profile', 'Elige un perfil'],
            'fiscal.providers.save_error' => ['The fiscal provider could not be saved.', 'No se pudo guardar el proveedor fiscal.'],
            'fiscal.series.about' => ['About this series', 'Sobre esta serie'],
            'fiscal.series.authority' => ['Authority', 'Autoridad'],
            'fiscal.series.authority_hint' => ['Authority that assigns the number', 'Autoridad que asigna el número'],
            'fiscal.series.authority_placeholder' => ['Choose an authority', 'Elige una autoridad'],
            'fiscal.series.authorization_hint' => ['The document the authority granted the range with', 'El documento con el que la autoridad concedió el rango'],
            'fiscal.series.authorization_reference' => ['Authorization reference', 'Referencia de autorización'],
            'fiscal.series.control_identifier' => ['Control identifier', 'Identificador de control'],
            'fiscal.series.control_identifier_example' => ['00', '00'],
            'fiscal.series.control_length' => ['Control sequence length', 'Longitud de la secuencia de control'],
            'fiscal.series.control_length_example' => ['8', '8'],
            'fiscal.series.first_number' => ['First number', 'Primer número'],
            'fiscal.series.last_number' => ['Last number', 'Último número'],
            'fiscal.series.new' => ['New series', 'Nueva serie'],
            'fiscal.series.prefix' => ['Prefix', 'Prefijo'],
            'fiscal.series.prefix_example' => ['serie-001', 'serie-001'],
            'fiscal.series.printer_hint' => ['Printer that backs the range', 'Impresora que respalda el rango'],
            'fiscal.series.role_hint' => ['Role of the series', 'Rol de la serie'],
            'fiscal.series.role_placeholder' => ['Choose a role', 'Elige un rol'],
            'fiscal.series.save_error' => ['The fiscal series could not be saved.', 'No se pudo guardar la serie fiscal.'],
            'fiscal.series.store_placeholder' => ['Choose a store', 'Elige una tienda'],

            // ---------------------------------------------------------------
            // `print.*`: el copy de esta area.
            // ---------------------------------------------------------------
            'print.agents.command' => ['php artisan ops:print-agent-revocation', 'php artisan ops:print-agent-revocation'],
            'print.agents.every_destination' => ['Every LAN destination is in the inventory', 'Todo destino LAN está en el inventario'],
            'print.agents.lift_error' => ['The revocation could not be lifted.', 'No se pudo levantar la revocación.'],
            'print.agents.lift_revocation' => ['Lift the revocation', 'Levantar la revocación'],
            'print.agents.revoke' => ['Revoke', 'Revocar'],
            'print.agents.revoke_body' => ['If you cannot lift it from here, an operator with console access can run:', 'Si no puedes levantarlo desde aquí, un operador con acceso a la consola puede ejecutar:'],
            'print.agents.revoke_error' => ['The print agent could not be revoked.', 'No se pudo revocar el agente de impresión.'],
            'print.agents.revoke_title' => ['Revoke the print agent', 'Revocar el agente de impresión'],
            'print.jobs.empty' => ['There is no print job in this store yet.', 'Todavía no hay trabajos de impresión en esta tienda.'],
            'print.jobs.of_store' => ['Print queue of', 'Cola de impresión de'],
            'print.jobs.reprint' => ['Reprint', 'Reimprimir'],
            'print.jobs.reprint_error' => ['The ticket could not be reprinted.', 'No se pudo reimprimir el ticket.'],
            'print.jobs.reprint_of' => ['Reprint of job #{id}', 'Reimpresión del trabajo n.º {id}'],
            'print.jobs.retry_error' => ['The print job could not be retried.', 'No se pudo reintentar el trabajo de impresión.'],
            'print.own_jobs.empty' => ['You have no print job in this store yet.', 'Todavía no tienes trabajos de impresión en esta tienda.'],
            'print.own_jobs.of_store' => ['My tickets of', 'Mis tickets de'],
            'print.printers.name_hint' => ['Thermal printer of the counter', 'Impresora térmica del mostrador'],
            'print.printers.save_error' => ['The printer could not be saved.', 'No se pudo guardar la impresora.'],
            'print.targets.agent_writes' => ['The LAN agent writes the bytes', 'El agente LAN escribe los bytes'],
            'print.targets.browser_is' => ['The browser is the destination', 'El navegador es el destino'],
            'print.targets.bytes' => ['{amount} bytes', '{amount} bytes'],
            'print.targets.code_page_placeholder' => ['Choose a code page', 'Elige una página de códigos'],
            'print.targets.connection_test' => ['Connection test:', 'Prueba de conexión:'],
            'print.targets.counter' => ['Counter', 'Mostrador'],
            'print.targets.endpoint_example' => ['tcp://192.168.1.50:9100', 'tcp://192.168.1.50:9100'],
            'print.targets.every_destination' => ['Every LAN destination of this store is in the agent inventory.', 'Todo destino LAN de esta tienda está en el inventario del agente.'],
            'print.targets.manage_agents' => ['Manage the print agents', 'Administrar los agentes de impresión'],
            'print.targets.printer_placeholder' => ['Choose a printer', 'Elige una impresora'],
            'print.targets.prints_qr' => ['Prints QR codes', 'Imprime códigos QR'],
            'print.targets.qr_limit' => ['QR payload limit (bytes)', 'Límite del QR (bytes)'],
            'print.targets.qr_limit_hint' => ['QR payload limit', 'Límite del QR'],
            'print.targets.save_error' => ['The print destination could not be saved.', 'No se pudo guardar el destino de impresión.'],
            'print.targets.server_writes' => ['The server writes the bytes', 'El servidor escribe los bytes'],
            'print.targets.test_error' => ['The connection could not be tested.', 'No se pudo probar la conexión.'],
            'print.targets.transport_placeholder' => ['Choose a transport', 'Elige un transporte'],

            // ---------------------------------------------------------------
            // `purchasing.*`: el copy de esta area.
            // ---------------------------------------------------------------
            'purchasing.purchases.cancel_action' => ['Cancel the purchase', 'Cancelar la compra'],
            'purchasing.purchases.cancel_error' => ['The purchase could not be cancelled.', 'No se pudo cancelar la compra.'],
            'purchasing.purchases.cancel_title' => ['Cancel the purchase?', '¿Cancelar la compra?'],
            'purchasing.purchases.create' => ['Create purchase', 'Crear compra'],
            'purchasing.purchases.create_error' => ['The purchase could not be created.', 'No se pudo crear la compra.'],
            'purchasing.purchases.discount_example' => ['0.00', '0.00'],
            'purchasing.purchases.empty' => ['There is no purchase yet.', 'Todavía no hay compras.'],
            'purchasing.purchases.invoice' => ['Invoice of the supplier', 'Factura del proveedor'],
            'purchasing.purchases.invoice_example' => ['FAC-0001', 'FAC-0001'],
            'purchasing.purchases.new' => ['New purchase', 'Nueva compra'],
            'purchasing.purchases.product_hint' => ['Product of the line', 'Producto de la línea'],
            'purchasing.purchases.quantity_example' => ['10', '10'],
            'purchasing.purchases.remove_line' => ['Remove the line', 'Quitar la línea'],
            'purchasing.purchases.supplier_hint' => ['Supplier of the purchase', 'Proveedor de la compra'],
            'purchasing.purchases.unit_price_example' => ['10.00', '10.00'],
            'purchasing.suppliers.create' => ['Create supplier', 'Crear proveedor'],
            'purchasing.suppliers.create_error' => ['The supplier could not be created.', 'No se pudo crear el proveedor.'],
            'purchasing.suppliers.email_example' => ['ventas@distribuidora.com', 'ventas@distribuidora.com'],
            'purchasing.suppliers.empty' => ['There is no supplier yet.', 'Todavía no hay proveedores.'],
            'purchasing.suppliers.name_example' => ['Distribuidora del centro', 'Distribuidora del centro'],
            'purchasing.suppliers.new' => ['New supplier', 'Nuevo proveedor'],
            'purchasing.suppliers.phone_example' => ['0412-1234567', '0412-1234567'],
            'purchasing.suppliers.tax_id_example' => ['J-40123456-7', 'J-40123456-7'],

            // ---------------------------------------------------------------
            // `transfers.*`: el copy de esta area (F3-39, F3-46).
            //
            // Y SON CUATRO COSAS EN UN AREA: la LISTA (con el alta), la FICHA,
            // la ANULACION (que tienen las dos pantallas) y los ESTADOS del
            // traslado (borrador, en transito, recibida, cancelada). El estado
            // es lo que dice donde esta el stock: en el origen, en el camino
            // o en el destino.
            //
            // Y LA FICHA DICE DONDE ESTA EL STOCK (F3-46): un traslado en
            // transito es un stock que no esta en ningun sitio, y su valor
            // falta del inventario valorado. La ficha lo dice, porque un
            // traslado en transito sin explicar parece un stock perdido.
            // ---------------------------------------------------------------
            // `transfers.cancel.*`: la ANULACION (F3-46).
            //
            // Y NO ESTA EN `index` NI EN `show`: la anulacion la tienen las
            // DOS pantallas (la lista y la ficha), y es la MISMA anulacion: un
            // texto de copy repetido en dos sitios son dos verdades.
            'transfers.cancel.action' => ['Cancel the transfer', 'Cancelar la transferencia'],
            'transfers.cancel.body' => ['The transfer will be MARKED, never deleted. Only a draft can be cancelled: with the stock on the road it has to be received.', 'La transferencia quedará MARCADA, nunca eliminada. Solo se puede cancelar un borrador: con el stock en camino hay que recibirlo.'],
            'transfers.cancel.error' => ['The transfer could not be cancelled.', 'No se pudo cancelar la transferencia.'],
            'transfers.cancel.title' => ['Cancel the transfer?', '¿Cancelar la transferencia?'],
            'transfers.index.body' => ['A transfer moves the stock from one store to another: it is the same inventory in another place, so it is NOT a purchase, NOT an expense and NOT an income. The stock leaves from a CONCRETE lot, and it moves in two times: when it is dispatched the stock is on the road (it is neither in the origin nor in the destination), and when it is received it arrives with its new lot.', 'Una transferencia mueve el stock de un almacén a otro: es el mismo inventario en otro sitio, así que NO es una compra, NO es un gasto y NO es un ingreso. El stock sale de un lote CONCRETO y se mueve en dos tiempos: al despacharlo el stock está en el camino (no está ni en el origen ni en el destino), y al recibirlo llega con su lote nuevo.'],
            'transfers.index.confirm_action' => ['Dispatch', 'Despachar'],
            'transfers.index.confirm_error' => ['The transfer could not be dispatched.', 'No se pudo despachar la transferencia.'],
            'transfers.index.count_many' => ['transfers', 'transferencias'],
            'transfers.index.count_one' => ['transfer', 'transferencia'],
            'transfers.index.create' => ['Declare the transfer', 'Declarar la transferencia'],
            'transfers.index.create_error' => ['The transfer could not be declared.', 'No se pudo declarar la transferencia.'],
            'transfers.index.destination_hint' => ['Destination store', 'Almacén destino'],
            'transfers.index.empty' => ['There is no transfer yet.', 'Todavía no hay transferencias.'],
            'transfers.index.in_store' => ['in {store}', 'en {store}'],
            'transfers.index.lines' => ['Lines', 'Líneas'],
            'transfers.index.lot' => ['Exit lot', 'Lote de salida'],
            'transfers.index.lot_hint' => ['The lot the stock leaves from', 'El lote del que sale el stock'],
            'transfers.index.new' => ['New transfer', 'Nueva transferencia'],
            'transfers.index.number' => ['Number', 'Número'],
            'transfers.index.product_hint' => ['Product of the line', 'Producto de la línea'],
            'transfers.index.quantity_example' => ['10', '10'],
            'transfers.index.receive_action' => ['Receive', 'Recibir'],
            'transfers.index.receive_error' => ['The transfer could not be received.', 'No se pudo recibir la transferencia.'],
            'transfers.index.remove_line' => ['Remove the line', 'Quitar la línea'],
            'transfers.index.source_hint' => ['Origin store', 'Almacén origen'],
            'transfers.index.value' => ['Value of the goods', 'Valor de la mercadería'],

            // `transfers.return.*`: la DEVOLUCION al origen (F3-49). Y NO ESTA
            // EN `index`: la devolucion la tiene la FICHA (es la que sabe que el
            // stock esta en camino), y un texto repetido en dos sitios son dos
            // verdades.
            'transfers.return.action' => ['Return the goods to the origin', 'Devolver la mercadería al origen'],
            'transfers.return.body' => ['The goods ON THE ROAD go back to the origin store and to the SAME lot they left from. The transfer will be MARKED as returned, never deleted, and its entry is reversed with a NEW one.', 'La mercadería QUE VA DE CAMINO vuelve al almacén origen y al MISMO lote del que salió. La transferencia quedará MARCADA como devuelta, nunca eliminada, y su asiento se revierte con uno NUEVO.'],
            'transfers.return.error' => ['The goods could not be returned to the origin.', 'No se pudo devolver la mercadería al origen.'],
            'transfers.return.title' => ['Return the goods to the origin?', '¿Devolver la mercadería al origen?'],
            'transfers.show.body' => ['A transfer moves the stock from one store to another: it is the same inventory in another place, so it is NOT a purchase and it is not an expense. The cost travels with the lot, and the sheet says where the stock is right now.', 'Una transferencia mueve el stock de un almacén a otro: es el mismo inventario en otro sitio, así que NO es una compra y no es un gasto. El coste viaja con el lote, y la ficha dice dónde está el stock ahora mismo.'],
            'transfers.show.cost' => ['Cost', 'Coste'],
            'transfers.show.in_transit_value' => ['Value on the road', 'Valor en camino'],
            'transfers.show.lines' => ['Lines of the transfer', 'Líneas de la transferencia'],
            'transfers.show.lot' => ['Exit lot', 'Lote de salida'],
            'transfers.show.notes' => ['Notes', 'Notas'],
            'transfers.show.stock_cancelled' => ['The transfer was CANCELLED and no stock moved: the goods never left the origin store.', 'La transferencia fue ANULADA y no se movió stock: la mercadería nunca salió del almacén origen.'],
            'transfers.show.stock_draft' => ['The stock has NOT left the origin store yet: the transfer is declared, not dispatched.', 'El stock todavía NO ha salido del almacén origen: la transferencia está declarada, no despachada.'],
            'transfers.show.stock_in_transit' => ['The stock is ON THE ROAD: it is neither in the origin nor in the destination, and its value is not in the valued inventory until the transfer is received.', 'El stock VA DE CAMINO: no está ni en el origen ni en el destino, y su valor no está en el inventario valorado hasta que se recibe la transferencia.'],
            'transfers.show.stock_received' => ['The stock ARRIVED at the destination store, with its new lot and the same cost.', 'El stock LLEGÓ al almacén destino, con su lote nuevo y el mismo coste.'],
            'transfers.show.stock_returned' => ['The goods went BACK to the origin store and to the same lot they left from: the transfer is RETURNED, not cancelled.', 'La mercadería VOLVIÓ al almacén origen y al mismo lote del que salió: la transferencia está DEVUELTA, no anulada.'],
            'transfers.show.stock_title' => ['Where the stock is', 'Dónde está el stock'],
            'transfers.show.title' => ['The transfer', 'La transferencia'],
            'transfers.show.total' => ['Value of the goods', 'Valor de la mercadería'],
            'transfers.show.value' => ['Value', 'Valor'],
            'transfers.status.cancelled' => ['Cancelled', 'Cancelada'],
            'transfers.status.draft' => ['Draft', 'Borrador'],
            'transfers.status.in_transit' => ['In transit', 'En tránsito'],
            'transfers.status.received' => ['Received', 'Recibida'],
            'transfers.status.returned' => ['Returned', 'Devuelta'],
            'transfers.title' => ['Transfers between stores', 'Transferencias entre almacenes'],
            'transfers.cancelacion_motivo_requerido' => ['The cancellation of a transfer needs a reason.', 'La cancelación de una transferencia necesita un motivo.'],
            'transfers.devolucion_motivo_requerido' => ['The return of the goods to the origin needs a reason.', 'La devolución de la mercadería al origen necesita un motivo.'],
            'transfers.contabilidad_cuentas_faltantes' => ['The store has no account for the stock in transit (or for its inventory): the transfer moved the stock, but its entry was NOT written. Assign the role to an account of its type in the chart of accounts.', 'La tienda no tiene cuenta de la mercadería en tránsito (ni de su inventario): la transferencia movió el stock, pero su asiento NO se ha escrito. Asigna el rol a una cuenta de su tipo en el plan de cuentas.'],
            'transfers.tienda_fuera_de_ambito' => ['The store {store} is not in your scope: you cannot move stock to a store you do not reach.', 'La tienda {store} no está en tu ámbito: no puedes mover stock a una tienda a la que no llegas.'],
            'transfers.transferencia_no_existe' => ['The transfer does not exist.', 'La transferencia no existe.'],

            // ---------------------------------------------------------------
            // `reports.*`: el copy de esta area.
            // ---------------------------------------------------------------
            'reports.cash_book.closing' => ['Closing', 'Cierre'],
            'reports.cash_book.empty' => ['The cash did not move in this period.', 'La caja no se movió en este período.'],
            'reports.cash_book.note' => ['The days of this period with no movement in the cash are not days of zero sales: they are days that did not move.', 'Los días de este período sin movimiento en la caja no son días de cero ventas: son días que no se movieron.'],
            'reports.cash_book.opening' => ['Opening', 'Apertura'],
            'reports.cash_book.till_open' => [' (till open)', ' (caja abierta)'],
            'reports.cash_count.empty' => ['No day was closed in this period.', 'No se cerró ningún día en este período.'],
            'reports.cash_count.note' => ['These days had the till open and were never closed: they are not days of zero sales.', 'Estos días tuvieron la caja abierta y nunca se cerraron: no son días de cero ventas.'],
            'reports.customer_aging.age_days' => ['{days} days', '{days} días'],
            'reports.customer_aging.age_days_label' => ['Age (days)', 'Antigüedad (días)'],
            'reports.customer_aging.empty' => ['No customer owes anything in this scope.', 'Ningún cliente debe nada en este ámbito.'],
            'reports.customer_aging.oldest_charge' => ['Oldest charge', 'Cargo más antiguo'],
            'reports.in_transit.account' => ['Account', 'Cuenta'],
            'reports.in_transit.account_closed' => ['closed', 'cerrada'],
            'reports.in_transit.account_open' => ['open', 'abierta'],
            'reports.in_transit.balance' => ['Balance', 'Saldo'],
            'reports.in_transit.credit' => ['Credit', 'Haber'],
            'reports.in_transit.debit' => ['Debit', 'Debe'],
            'reports.in_transit.empty' => ['No store of this scope has an account for the stock in transit.', 'Ninguna tienda de este ámbito tiene cuenta para la mercadería en tránsito.'],
            'reports.in_transit.net' => ['Net of the chain', 'Neto de la cadena'],
            'reports.in_transit.not_netted' => ['The chain does NOT net to zero. This is why:', 'La cadena NO netea a cero. Estos son los motivos:'],
            'reports.in_transit.netted' => ['The chain nets to zero: every transit account is closed.', 'La cadena netea a cero: todas las cuentas de tránsito están cerradas.'],
            'reports.in_transit.reason_different_accounts' => ['The stores of the chain use different transit accounts ({accounts}): the stock on its way is split between them and none of the two closes.', 'Las tiendas de la cadena usan cuentas de tránsito distintas ({accounts}): la mercadería en camino queda partida entre ellas y ninguna de las dos cierra.'],
            'reports.in_transit.reason_partial_scope' => ['Your scope does not reach every store: this report shows only the side you can read.', 'Tu ámbito no llega a todas las tiendas: este informe enseña solo el lado que puedes leer.'],
            'reports.in_transit.reason_stock_on_the_road' => ['The account is open because there is merchandise on its way worth {value}.', 'La cuenta está abierta porque hay mercadería en camino por {value}.'],
            'reports.in_transit.reason_store_without_account' => ['These stores have no transit account, so their side was never written: {stores}.', 'Estas tiendas no tienen cuenta de tránsito, y su parte nunca se asentó: {stores}.'],
            'reports.in_transit.transit_value' => ['What the domain says is on its way', 'Lo que el dominio dice que está en camino'],
            'reports.valued_inventory.stock_value' => ['Value of the stock in the warehouses', 'Valor de las existencias en los almacenes'],
            'reports.valued_inventory.total_with_transit' => ['Total including the stock on its way', 'Total incluida la mercadería en camino'],
            'reports.valued_inventory.transit_value' => ['Value of the stock on its way', 'Valor de la mercadería en camino'],
            'reports.customer_aging.open_charges' => ['Open charges', 'Cargos abiertos'],
            'reports.period_z.note' => ['These days had the till open and were never closed: they are not in this report.', 'Estos días tuvieron la caja abierta y nunca se cerraron: no están en este reporte.'],
            'reports.profit_and_loss.empty' => ['There are no movements in this period.', 'No hay movimientos en este período.'],
            'reports.profit_and_loss.expense' => ['Expense', 'Gasto'],
            'reports.profit_and_loss.income' => ['Income', 'Ingreso'],
            'reports.sales_cashiers.empty' => ['There are no sales in this period.', 'No hay ventas en este período.'],
            'reports.purchases_by_product.empty' => ['Nothing was bought in this period.', 'No se compró nada en este período.'],
            'reports.sales_categories.empty' => ['Nothing was sold in this period.', 'No se vendió nada en este período.'],
            'reports.sales_products.empty' => ['Nothing was sold in this period.', 'No se vendió nada en este período.'],
            'reports.shell.scope_every_store' => ['every store ({stores})', 'todas las tiendas ({stores})'],
            'reports.shell.scope_many' => ['{stores} stores', '{stores} tiendas'],
            'reports.shell.scope_one' => ['{stores} store', '{stores} tienda'],
            'reports.stock.below_threshold' => ['below the threshold', 'por debajo del umbral'],
            'reports.stock.empty' => ['Nothing is running out: every product of this store is above the threshold.', 'Nada se está agotando: todos los productos de esta tienda están por encima del umbral.'],
            'reports.stock.units_in' => ['units in', 'unidades en'],
            'reports.valued_inventory.empty' => ['There is no stock in this scope.', 'No hay existencias en este ámbito.'],
            'reports.valued_inventory.layers' => ['Layers (FIFO)', 'Capas (FIFO)'],
            'reports.vat.empty' => ['No receipt was issued in this period.', 'No se emitió ningún comprobante en este período.'],
            'reports.vat.without_document_many' => ['{count} sales of this period have no issued receipt, and they are not in this report: {amount}.', '{count} ventas de este período no tienen comprobante emitido, y no están en este reporte: {amount}.'],
            'reports.vat.without_document_one' => ['1 sale of this period has no issued receipt, and it is not in this report: {amount}.', '1 venta de este período no tiene comprobante emitido, y no está en este reporte: {amount}.'],

            // ---------------------------------------------------------------
            // `roles.*`: el copy de esta area.
            // ---------------------------------------------------------------
            'roles.show.save_permissions' => ['Save permissions', 'Guardar permisos'],
            'roles.show.save_permissions_error' => ['The permissions could not be saved.', 'No se pudieron guardar los permisos.'],
            'roles.show.save_stores' => ['Save stores', 'Guardar tiendas'],
            'roles.show.save_stores_error' => ['The stores could not be saved.', 'No se pudieron guardar las tiendas.'],

            // ---------------------------------------------------------------
            // `settings.*`: el copy de esta area.
            // ---------------------------------------------------------------
            // ------------------------------------------------------------------
            // `sms.*`: el SMS (F3-79-g). El catalogo de transportes y el
            // interruptor de cada uno.
            // ------------------------------------------------------------------
            'sms.transports.title' => ['SMS transports', 'Transportes del SMS'],
            'sms.transports.description' => [
                'The channels through which a message leaves the store. The credentials live in the environment, not here: this screen says which variables each transport needs and whether they are set.',
                'Los canales por los que un mensaje sale de la tienda. Las credenciales viven en el entorno, no aquí: esta pantalla dice qué variables necesita cada transporte y si están puestas.',
            ],
            'sms.transports.code' => ['Transport', 'Transporte'],
            'sms.transports.name' => ['Name', 'Nombre'],
            'sms.transports.prefix' => ['Credential prefix', 'Prefijo de las credenciales'],
            'sms.transports.credentials' => ['Credentials', 'Credenciales'],
            'sms.transports.state' => ['State', 'Estado'],
            'sms.transports.actions' => ['Actions', 'Acciones'],
            'sms.transports.no_prefix' => ['It does not need credentials', 'No necesita credenciales'],
            'sms.transports.no_credentials' => ['It does not need credentials', 'No necesita credenciales'],
            'sms.transports.credential_set' => ['Set', 'Puesta'],
            'sms.transports.credential_missing' => ['Missing', 'Falta'],
            'sms.transports.on' => ['On', 'Encendido'],
            'sms.transports.off' => ['Off', 'Apagado'],
            'sms.transports.cannot_send' => ['It cannot send yet', 'Todavía no puede enviar'],
            'sms.transports.turn_on' => ['Turn on', 'Encender'],
            'sms.transports.turn_off' => ['Turn off', 'Apagar'],
            'sms.transports.error' => ['The transport could not be changed', 'No se pudo cambiar el transporte'],
            'sms.send.title' => ['Send an SMS', 'Enviar un SMS'],
            'sms.send.description' => [
                'The message is queued and the transport sends it in the background: this screen does not wait for it.',
                'El mensaje se encola y el transporte lo manda en segundo plano: esta pantalla no espera.',
            ],
            'sms.send.customer' => ['Customer', 'Cliente'],
            'sms.send.customer_placeholder' => ['Choose the customer', 'Elige el cliente'],
            'sms.send.template' => ['Template', 'Plantilla'],
            'sms.send.template_placeholder' => ['Choose the template', 'Elige la plantilla'],
            'sms.send.preview' => ['This is what will be sent:', 'Esto es lo que se va a mandar:'],
            'sms.send.transport' => ['Transport', 'Transporte'],
            'sms.send.transport_placeholder' => ['The one that is turned on', 'El que esté encendido'],
            'sms.send.scheduled_at' => ['Send it later (optional)', 'Enviarlo más tarde (opcional)'],
            'sms.send.submit' => ['Queue the message', 'Encolar el mensaje'],
            'sms.send.queued_title' => ['The message is queued', 'El mensaje está encolado'],
            'sms.send.queued' => ['Message #{id} is queued: the transport will send it.', 'El mensaje #{id} está encolado: lo mandará el transporte.'],
            'sms.send.error' => ['The message could not be queued', 'No se pudo encolar el mensaje'],
            'sms.messages.title' => ['SMS report', 'Informe de SMS'],
            'sms.messages.description' => [
                'Every message of the store, with its state, its attempts and what the transport answered. A message that went out is a fact, and one that failed without being seen is a message lost in silence.',
                'Todos los mensajes de la tienda, con su estado, sus intentos y lo que respondió el transporte. Un mensaje que salió es un hecho, y uno que falló sin verse es un mensaje perdido en silencio.',
            ],
            'sms.messages.all_statuses' => ['Every state', 'Todos los estados'],
            'sms.messages.recipient' => ['Recipient', 'Destinatario'],
            'sms.messages.body' => ['Text', 'Texto'],
            'sms.messages.state' => ['State', 'Estado'],
            'sms.messages.attempts' => ['Attempts', 'Intentos'],
            'sms.messages.answer' => ['What the transport answered', 'Lo que respondió el transporte'],
            'sms.messages.actions' => ['Actions', 'Acciones'],
            'sms.messages.pending' => ['Pending', 'En espera'],
            'sms.messages.sending' => ['Sending', 'En curso'],
            'sms.messages.sent' => ['Sent', 'Enviado'],
            'sms.messages.failed' => ['Failed', 'Fallido'],
            'sms.messages.dead' => ['It ran out of attempts', 'Agotó los intentos'],
            'sms.messages.resend' => ['Send it again', 'Mandarlo otra vez'],
            'sms.messages.error' => ['The message could not be sent again', 'No se pudo mandar otra vez'],
            'payments.collections.title' => ['Ledger of the collections', 'Bitácora de cobros'],
            'payments.collections.description' => [
                'What the store collected, to whom, with which method and how much. The payments are also seen inside each sale, but a payment without the sale that carries it is not an answer.',
                'Lo que cobró la tienda, a quién, con qué medio y cuánto. Los pagos también se ven dentro de cada venta, pero un pago sin la venta que lo trae no es una respuesta.',
            ],
            'payments.collections.all_methods' => ['Every method', 'Todos los medios'],
            'payments.collections.date' => ['Date', 'Fecha'],
            'payments.collections.customer' => ['Customer', 'Cliente'],
            'payments.collections.invoice' => ['Invoice', 'Factura'],
            'payments.collections.method' => ['Method', 'Medio'],
            'payments.collections.amount' => ['Amount', 'Importe'],
            'payments.suppliers.title' => ['Ledger of the payments to suppliers', 'Bitácora de pagos a proveedores'],
            'payments.suppliers.description' => [
                'What the store paid, to whom, with which method and how much. It is the sister of the ledger of the collections: what comes in and what goes out are the same question.',
                'Lo que pagó la tienda, a quién, con qué medio y cuánto. Es la hermana de la bitácora de cobros: lo que entra y lo que sale son la misma pregunta.',
            ],
            'payments.suppliers.all_methods' => ['Every method', 'Todos los medios'],
            'payments.suppliers.date' => ['Date', 'Fecha'],
            'payments.suppliers.supplier' => ['Supplier', 'Proveedor'],
            'payments.suppliers.invoice' => ['Invoice', 'Factura'],
            'payments.suppliers.method' => ['Method', 'Medio'],
            'payments.suppliers.amount' => ['Amount', 'Importe'],
            'common.sms_transports' => ['SMS transports', 'Transportes del SMS'],
            'settings.appearance.title' => ['Appearance settings', 'Ajustes de apariencia'],
            'settings.delete_account.action' => ['Delete account', 'Eliminar la cuenta'],
            'settings.delete_account.caution' => ['Please proceed with caution, this cannot be undone.', 'Procede con cuidado: esto no se puede deshacer.'],
            'settings.delete_account.confirm_title' => ['Are you sure you want to delete your account?', '¿Seguro que quieres eliminar tu cuenta?'],
            'settings.delete_account.description' => ['Delete your account and all of its resources', 'Elimina tu cuenta y todos sus recursos'],
            'settings.delete_account.warning' => ['Warning', 'Advertencia'],
            'settings.layout.description' => ['Manage your profile and account settings', 'Administra tu perfil y los ajustes de tu cuenta'],
            'settings.password.confirm' => ['Confirm password', 'Confirmar contraseña'],
            'settings.password.current' => ['Current password', 'Contraseña actual'],
            'settings.password.hint' => ['Ensure your account is using a long, random password to stay secure', 'Asegúrate de que tu cuenta use una contraseña larga y aleatoria para estar seguro'],
            'settings.password.new' => ['New password', 'Contraseña nueva'],
            'settings.password.save' => ['Save password', 'Guardar contraseña'],
            'settings.password.title' => ['Password settings', 'Ajustes de contraseña'],
            'settings.password.update' => ['Update password', 'Actualizar contraseña'],
            'settings.profile.full_name' => ['Full name', 'Nombre completo'],
            'settings.profile.information' => ['Profile information', 'Información del perfil'],
            'settings.profile.information_hint' => ['Update your name and email address', 'Actualiza tu nombre y tu correo electrónico'],
            'settings.profile.resend' => ['Click here to re-send the verification email.', 'Haz clic aquí para reenviar el correo de verificación.'],
            'settings.profile.resent' => ['A new verification link has been sent to your email address.', 'Se envió un nuevo enlace de verificación a tu correo electrónico.'],
            'settings.profile.title' => ['Profile settings', 'Ajustes del perfil'],
            'settings.profile.unverified' => ['Your email address is unverified.', 'Tu correo electrónico no está verificado.'],
            'settings.store.automatic_printing' => ['Automatic printing', 'Impresión automática'],
            'settings.store.body' => ['Settings of the store {name}', 'Ajustes de la tienda {name}'],
            'settings.store.cash_threshold' => ['Cash difference threshold', 'Umbral de diferencia de caja'],
            'settings.store.consumer_threshold' => ['Final consumer document threshold', 'Umbral del comprobante de consumidor final'],
            'settings.store.timezone_hint' => ['The timezone of the application', 'La zona horaria de la aplicación'],
            'settings.store.title' => ['Store settings', 'Ajustes de la tienda'],

            // ---------------------------------------------------------------
            // `users.*`: el copy de esta area.
            // ---------------------------------------------------------------
            'users.index.role_error' => ['The role could not be assigned.', 'No se pudo asignar el rol.'],
            'users.index.role_of' => ['Role of {name}', 'Rol de {name}'],

            // El ALTA de una persona (F3-71).
            'users.index.new_person' => ['New person', 'Nueva persona'],
            'users.index.new_person_body' => [
                'The role brings the permissions and the frontier of the stores; the stores below are where the person operates.',
                'El rol trae los permisos y la frontera de las tiendas; las tiendas de abajo son donde opera la persona.',
            ],
            'users.index.stores_hint' => [
                'At least one store: a person without a store cannot charge.',
                'Al menos una tienda: una persona sin tienda no puede cobrar.',
            ],
            'users.index.create_error' => ['The person could not be created.', 'No se pudo crear la persona.'],
            'users.index.created' => ['The person has been created.', 'La persona se ha creado.'],

            // La COLA de las solicitudes de alta (F3-72-c): las que esperan
            // una DECISION.
            'users.index.queue_title' => ['Pending requests', 'Solicitudes pendientes'],
            'users.index.queue_body' => [
                'The requests that are waiting for a decision. Approving one installs the person with the role, the stores and the credentials you write; rejecting one leaves its reason.',
                'Las solicitudes que esperan una decisión. Aprobar una instala a la persona con el rol, las tiendas y las credenciales que escribas; rechazarla deja su motivo.',
            ],
            'users.index.queue_empty' => ['There are no pending requests.', 'No hay solicitudes pendientes.'],
            'users.index.requested_at' => ['Requested on', 'Pedida el'],
            'users.index.expires_at' => ['Expires on', 'Caduca el'],
            'users.index.approve' => ['Approve', 'Aprobar'],
            'users.index.reject' => ['Reject', 'Rechazar'],
            'users.index.approve_title' => ['Approve the request', 'Aprobar la solicitud'],
            'users.index.approve_body' => [
                'The person is installed with the role, the stores and the password you write here: the request only brought a name and an email.',
                'La persona se instala con el rol, las tiendas y la contraseña que escribas: la solicitud solo trajo un nombre y un correo.',
            ],
            'users.index.approve_stores_hint' => [
                'At least one store: a person without a store cannot charge.',
                'Al menos una tienda: una persona sin tienda no puede cobrar.',
            ],
            'users.index.approve_error' => ['The request could not be approved.', 'No se pudo aprobar la solicitud.'],
            'users.index.approved' => ['The request has been approved.', 'La solicitud se ha aprobado.'],
            'users.index.reject_title' => ['Reject the request', 'Rechazar la solicitud'],
            'users.index.reject_body' => [
                'A rejection without a reason says nothing to whoever asked for the access.',
                'Un rechazo sin motivo no le dice nada a quien pidió el acceso.',
            ],
            'users.index.reject_error' => ['The request could not be rejected.', 'No se pudo rechazar la solicitud.'],
            'users.index.rejected' => ['The request has been rejected.', 'La solicitud se ha rechazado.'],

            // ---------------------------------------------------------------
            // `stores.*`: el copy de esta area (F3-71-b3).
            // ---------------------------------------------------------------
            'stores.index.body' => [
                'The stores of the business. The demonstration store is not one of them: it is not a store of the business, and its balances are never certified.',
                'Las tiendas del negocio. La tienda de demostración no es una de ellas: no es una tienda del negocio, y sus saldos no se certifican nunca.',
            ],
            'stores.index.new_store' => ['New store', 'Nueva tienda'],
            'stores.index.new_store_body' => [
                'The store is born with its clock, its fiscal registration, its chart of accounts and its cash payment method: the name, the code, the country and the tax id are what a person declares.',
                'La tienda nace con su reloj, su inscripción fiscal, su plan de cuentas y su medio de pago en efectivo: el nombre, el código, el país y la identificación fiscal es lo que declara una persona.',
            ],
            'stores.index.code_hint' => [
                'The natural key of the store: it is written in capitals and without spaces.',
                'La clave natural de la tienda: se escribe en mayúsculas y sin espacios.',
            ],
            'stores.index.empty' => ['There is no store of the business yet.', 'Todavía no hay ninguna tienda del negocio.'],
            'stores.index.create_error' => ['The store could not be created.', 'No se pudo crear la tienda.'],
            'stores.index.created' => ['The store has been created.', 'La tienda se ha creado.'],
            'stores.index.invalid_data' => ['The data of the store is not valid.', 'Los datos de la tienda no son válidos.'],

            // ---------------------------------------------------------------
            // `taxonomies.*`: el copy de esta area (F3-65-b).
            //
            // Y EL COPY DE LOS MAESTROS del catalogo vive aqui, y no en el
            // `catalog.*`: el catalogo maestro y el catalogo de productos son
            // dos puertas distintas, y su copy tambien.
            // ---------------------------------------------------------------
            'taxonomies.datos_invalidos' => ['The data of the master is not valid.', 'Los datos del maestro no son válidos.'],
            // Y EL COPY DE LA PANTALLA (F3-65-c): las cuatro taxonomias en una
            // sola, con sus pestanas.
            'taxonomies.index.body' => [
                'The masters of the catalogue: the categories, the brands, the units and the boxes. They are shared by every store, and a master that is switched off is not offered any more.',
                'Los maestros del catálogo: las categorías, las marcas, las unidades y las cajas. Los comparten todas las tiendas, y un maestro apagado deja de ofrecerse.',
            ],
            'taxonomies.index.new_master' => ['New master', 'Maestro nuevo'],
            'taxonomies.index.new_master_body' => [
                'The code is the natural key: it is written once, when the master is created, and it is never changed.',
                'El código es la clave natural: se escribe una vez, al crear el maestro, y no se cambia nunca.',
            ],
            'taxonomies.index.edit_master' => ['Edit master', 'Editar maestro'],
            'taxonomies.index.edit_hint' => ['Choose a master of the list to edit it.', 'Elige un maestro de la lista para editarlo.'],
            'taxonomies.index.parent' => ['Parent', 'Padre'],
            'taxonomies.index.empty' => ['There is no master here yet.', 'Todavía no hay ningún maestro aquí.'],
            'taxonomies.index.deactivate' => ['Switch off', 'Apagar'],
            'taxonomies.index.activate' => ['Switch on', 'Encender'],
            'taxonomies.index.created' => ['The master has been created.', 'El maestro se ha creado.'],
            'taxonomies.index.renamed' => ['The master has been saved.', 'El maestro se ha guardado.'],
            'taxonomies.index.deactivated' => ['The master has been switched off.', 'El maestro se ha apagado.'],
            'taxonomies.index.activated' => ['The master has been switched on.', 'El maestro se ha encendido.'],
            'taxonomies.index.create_error' => ['The master could not be created.', 'No se pudo crear el maestro.'],
            'taxonomies.index.save_error' => ['The master could not be saved.', 'No se pudo guardar el maestro.'],

            // ---------------------------------------------------------------
            // `numeration.*`: el copy de la PANTALLA de la numeracion
            // (F3-65-f): las alicuotas, las formas de pago y las monedas, en
            // una sola pantalla.
            //
            // Y LA MONEDA NO TIENE ESTADO: no se borra ni se apaga, y su copy
            // lo dice (apagarla reescribiria lo ya cobrado).
            // ---------------------------------------------------------------
            'numeration.datos_invalidos' => ['The data of the numbering is not valid.', 'Los datos de la numeración no son válidos.'],
            'numeration.index.body' => [
                'The numbering of the business: the tax rates that are confirmed with their source, the payment methods of this store and the currencies.',
                'La numeración del negocio: las alícuotas que se confirman con su fuente, las formas de pago de esta tienda y las monedas.',
            ],
            'numeration.index.tab_rates' => ['Tax rates', 'Alícuotas'],
            'numeration.index.tab_payment_methods' => ['Payment methods', 'Formas de pago'],
            'numeration.index.tab_currencies' => ['Currencies', 'Monedas'],
            'numeration.index.rates_body' => [
                'The percentage is data of the norm: a rate is not edited, it is confirmed. Confirming it certifies an accounting fact: it needs the source that backs the figure.',
                'El porcentaje es un dato de la norma: una tasa no se edita, se confirma. Confirmarla certifica un hecho contable: necesita la fuente que respalda la cifra.',
            ],
            'numeration.index.percentage' => ['Percentage', 'Porcentaje'],
            'numeration.index.pending_evidence' => ['Pending confirmation', 'Pendiente de confirmar'],
            'numeration.index.confirmed_evidence' => ['Confirmed', 'Confirmada'],
            'numeration.index.source' => ['Source', 'Fuente'],
            'numeration.index.validity' => ['Validity', 'Vigencia'],
            'numeration.index.confirm' => ['Confirm', 'Confirmar'],
            'numeration.index.confirm_title' => ['Confirm the tax rate', 'Confirmar la alícuota'],
            'numeration.index.confirm_body' => [
                'Confirming a tax rate certifies an accounting fact: who confirms is the person of the session, and the source that backs the figure is written down.',
                'Confirmar una alícuota certifica un hecho contable: quien confirma es la persona de la sesión, y la fuente que respalda la cifra queda escrita.',
            ],
            'numeration.index.source_label' => ['Source of the confirmation', 'Fuente de la confirmación'],
            'numeration.index.source_hint' => [
                'The decree, the invoice of the supplier, whatever backs the figure: without a source, a figure cannot be defended.',
                'El decreto, la factura del proveedor, lo que respalde la cifra: sin una fuente, una cifra no se puede defender.',
            ],
            'numeration.index.confirm_error' => ['The tax rate could not be confirmed.', 'No se pudo confirmar la alícuota.'],
            'numeration.index.confirmed' => ['The tax rate has been confirmed.', 'La alícuota se ha confirmado.'],
            'numeration.index.payment_methods_body' => [
                'The master is shared by every store, but the state is the one of this store: it is the state that the till reads. Switching off is an act, and the row stays.',
                'El maestro lo comparten todas las tiendas, pero el estado es el de esta tienda: es el estado que lee la caja. Apagar es un acto, y la fila se queda.',
            ],
            'numeration.index.enable' => ['Offer it in this store', 'Ofrecerlo en esta tienda'],
            'numeration.index.disable' => ['Stop offering it in this store', 'Dejar de ofrecerlo en esta tienda'],
            'numeration.index.enabled' => ['The payment method is now offered in this store.', 'El medio de pago ya se ofrece en esta tienda.'],
            'numeration.index.disabled' => ['The payment method is no longer offered in this store.', 'El medio de pago ya no se ofrece en esta tienda.'],
            'numeration.index.state_error' => ['The state of the payment method could not be changed.', 'No se pudo cambiar el estado del medio de pago.'],
            'numeration.index.currencies_body' => [
                'The currency of the country is read-only: it comes from the country and from its fiscal profile. The extra ones are added with their code, and a currency is never deleted nor switched off: it has no state.',
                'La moneda del país es de lectura: sale del país y de su perfil fiscal. Las de más se añaden con su código, y una moneda no se borra ni se apaga: no tiene estado.',
            ],
            'numeration.index.new_currency' => ['New currency', 'Moneda nueva'],
            'numeration.index.new_currency_body' => [
                'The code is the natural key: three letters (ISO 4217). The decimals and the symbol are data of the currency.',
                'El código es la clave natural: tres letras (ISO 4217). Los decimales y el símbolo son datos de la moneda.',
            ],
            'numeration.index.decimals' => ['Decimals', 'Decimales'],
            'numeration.index.symbol' => ['Symbol', 'Símbolo'],
            'numeration.index.country_currency' => ['Currency of the country', 'Moneda del país'],
            'numeration.index.created' => ['The currency has been added.', 'La moneda se ha añadido.'],
            'numeration.index.create_error' => ['The currency could not be added.', 'No se pudo añadir la moneda.'],
            'numeration.index.empty' => ['There is nothing here yet.', 'Todavía no hay nada aquí.'],

            // ---------------------------------------------------------------
            // `welcome.*`: el copy de esta area.
            // ---------------------------------------------------------------
            'welcome.deploy_now' => ['Deploy now', 'Despliega ahora'],
            'welcome.ecosystem' => ['Laravel has an incredibly rich ecosystem.', 'Laravel tiene un ecosistema increíblemente rico.'],
            'welcome.get_started' => ['Let\'s get started', 'Empecemos'],
            'welcome.read_the' => ['Read the', 'Lee la'],
            'welcome.suggestion' => ['We suggest you start with the following.', 'Te sugerimos empezar por lo siguiente.'],
            'welcome.title' => ['Welcome', 'Bienvenido'],
            'welcome.watch_tutorials' => ['Watch video tutorials at', 'Mira tutoriales en video en'],

            // ---------------------------------------------------------------
            // `domain.*`: el COPY de los CODIGOS que lanza el DOMINIO.
            //
            // Y ESTA SECCION ES LA FRASE QUE VER LA PERSONA: el dominio
            // lanza un codigo (`domain.cash_day.ya_abierta`) y el BORDE lo
            // resuelve contra estas filas. El codigo no se translates: se
            // busca, se revisa y se traduce aqui, en los dos idiomas.
            //
            // Y EL PARAMETRO es el que la FRASE usa: `{store}`, `{date}`,
            // `{job}`. Un parametro que la frase no usa se ve a la vista
            // (mejor que un texto mudo), y una frase con un parametro que el
            // dominio no manda deja el marcador a la vista tambien.
            // ---------------------------------------------------------------
            'domain.pos.sin_tienda_activa' => [
                'There is no active store: the point of sale cannot open. Create a store and activate it before selling.',
                'No hay ninguna tienda activa: la caja no puede abrirse. Crea una tienda y actívala antes de cobrar.',
            ],
            'domain.pos.sin_serie_documento' => [
                'The store {store} has no document series: without a series there is no fiscal channel to resolve.',
                'La tienda {store} no tiene serie de documento: sin serie no hay canal fiscal que resolver.',
            ],
            'domain.pos.sin_moneda' => [
                'The store {store} has no currency: without a currency the sale cannot be charged.',
                'La tienda {store} no tiene moneda: sin moneda no se puede cobrar.',
            ],
            'domain.pos.moneda_inexistente' => [
                'The currency {currency} of the store {store} does not exist in the catalogue.',
                'La moneda {currency} de la tienda {store} no existe en el catálogo.',
            ],
            'domain.pos.perfil_sin_moneda' => [
                'The fiscal profile {profile} has no currency: the tax of the quote cannot be calculated.',
                'El perfil fiscal {profile} no tiene moneda: no se puede calcular el impuesto del presupuesto.',
            ],
            'domain.pos.categoria_sin_tasa' => [
                'The tax category {category} has no rate in force on {date}: a line is never charged without tax.',
                'La categoría fiscal {category} no tiene ninguna tasa vigente el {date}: no se cobra en silencio una línea sin impuesto.',
            ],
            'domain.pos.serie_inexistente' => [
                'The document series {series} does not exist.',
                'La serie de documento {series} no existe.',
            ],
            'domain.pos.perfil_de_serie_inexistente' => [
                'The fiscal profile of the series {series} does not exist.',
                'El perfil fiscal de la serie {series} no existe.',
            ],
            'domain.pos.producto_sin_categoria' => [
                'The product {product} has no tax category in the store {store}: a line is never charged without tax treatment.',
                'El producto {product} no tiene categoría fiscal en la tienda {store}: no se cobra en silencio una línea sin tratamiento fiscal.',
            ],
            'domain.pos.holding.inexistente' => [
                'The held order {holding} does not exist in this store.',
                'El pedido en espera {holding} no existe en esta tienda.',
            ],
            'domain.pos.holding.caducado' => [
                'The held order {holding} expired on {expires_on}: it is no longer recoverable.',
                'El pedido en espera {holding} caducó el {expires_on}: ya no se puede recuperar.',
            ],
            'domain.pos.holding.ya_cobrado' => [
                'The held order {holding} was already charged.',
                'El pedido en espera {holding} ya se cobró.',
            ],
            'domain.pos.holding.ya_descartado' => [
                'The held order {holding} was already discarded.',
                'El pedido en espera {holding} ya se descartó.',
            ],
            'domain.pos.holding.sin_lineas' => [
                'A held order without lines is not an order: nothing was saved.',
                'Un pedido en espera sin líneas no es un pedido: no se guardó nada.',
            ],
            'domain.pos.holding.producto_inexistente' => [
                'The product {product} does not exist, or it is not sold in this store.',
                'El producto {product} no existe, o no se vende en esta tienda.',
            ],
            'domain.pos.holding.cliente_inexistente' => [
                'The customer {customer} of the held order does not exist.',
                'El cliente {customer} del pedido en espera no existe.',
            ],
            'domain.quotation.inexistente' => [
                'The quotation {quotation} does not exist in this store.',
                'La cotización {quotation} no existe en esta tienda.',
            ],
            'domain.quotation.sin_lineas' => [
                'A quotation without lines is not a quotation: nothing was issued.',
                'Una cotización sin líneas no es una cotización: no se emitió nada.',
            ],
            'domain.quotation.sin_cliente' => [
                'A quotation is a document for a customer: it needs one.',
                'Una cotización es un documento para un cliente: necesita uno.',
            ],
            'domain.quotation.cliente_inexistente' => [
                'The customer {customer} of the quotation does not exist, or is not of this store.',
                'El cliente {customer} de la cotización no existe, o no es de esta tienda.',
            ],
            'domain.quotation.producto_inexistente' => [
                'The product {product} does not exist, or it is not sold in this store.',
                'El producto {product} no existe, o no se vende en esta tienda.',
            ],
            'domain.quotation.sin_serie' => [
                'The store {store} has no series of quotations: a quotation needs its own number.',
                'La tienda {store} no tiene serie de cotizaciones: una cotización necesita su propio número.',
            ],
            'domain.quotation.validez_invalida' => [
                'The validity date {valid_until} of the quotation is not a valid date, or it is already past.',
                'La fecha de validez {valid_until} de la cotización no es una fecha válida, o ya pasó.',
            ],
            'domain.quotation.ya_aceptada' => [
                'The quotation {quotation} was already accepted: it is already a sale.',
                'La cotización {quotation} ya se aceptó: ya es una venta.',
            ],
            'domain.quotation.cancelada' => [
                'The quotation {quotation} is cancelled: a closed offer cannot be charged.',
                'La cotización {quotation} está cancelada: una oferta cerrada no se cobra.',
            ],
            'domain.quotation.cancelacion_sin_motivo' => [
                'Cancelling a quotation needs a reason: nobody would know why it was closed.',
                'Cancelar una cotización exige un motivo: nadie sabría por qué se cerró.',
            ],
            'domain.quotation.no_cancelable' => [
                'The quotation {quotation} cannot be cancelled: it is already a sale, or it is already cancelled.',
                'La cotización {quotation} no se puede cancelar: ya es una venta, o ya está cancelada.',
            ],
            'domain.order.inexistente' => [
                'The order {order} does not exist in this store.',
                'El pedido {order} no existe en esta tienda.',
            ],
            'domain.order.sin_lineas' => [
                'An order without lines is not an order: nothing was recorded.',
                'Un pedido sin líneas no es un pedido: no se registró nada.',
            ],
            'domain.order.sin_cliente' => [
                'The order has no customer: a commitment without a recipient is not a commitment.',
                'El pedido no tiene cliente: un compromiso sin destinatario no es un compromiso.',
            ],
            'domain.order.cliente_inexistente' => [
                'The customer {customer} of the order does not exist in this store.',
                'El cliente {customer} del pedido no existe en esta tienda.',
            ],
            'domain.order.producto_inexistente' => [
                'The product {product} does not exist, or it is not sold in this store.',
                'El producto {product} no existe, o no se vende en esta tienda.',
            ],
            'domain.order.sin_serie' => [
                'The store has no series for orders: without a series there is no number.',
                'La tienda no tiene serie de pedidos: sin serie no hay número.',
            ],
            'domain.order.ya_confirmado' => [
                'The order {order} was already confirmed.',
                'El pedido {order} ya estaba confirmado.',
            ],
            'domain.order.no_confirmable' => [
                'The order {order} cannot be confirmed: it is {status}.',
                'El pedido {order} no se puede confirmar: está {status}.',
            ],
            'domain.order.cancelada' => [
                'The order {order} is cancelled: a closed commitment cannot be charged.',
                'El pedido {order} está cancelado: un compromiso cerrado no se cobra.',
            ],
            'domain.order.cancelacion_sin_motivo' => [
                'Cancelling an order needs a reason: nobody would know why the commitment was closed.',
                'Cancelar un pedido exige un motivo: nadie sabría por qué se cerró el compromiso.',
            ],
            'domain.order.no_cancelable' => [
                'The order {order} cannot be cancelled: it is {status}.',
                'El pedido {order} no se puede cancelar: está {status}.',
            ],
            'domain.order.ya_convertido' => [
                'The order {order} was already charged.',
                'El pedido {order} ya se cobró.',
            ],
            'domain.order.no_convertible' => [
                'The order {order} cannot be charged: it is {status}.',
                'El pedido {order} no se puede cobrar: está {status}.',
            ],
            // ------------------------------------------------------------------
            // `domain.loan.*`: el PRESTAMO (F3-68). El credito que la tienda
            // concede a un cliente: el dinero sale de la caja al activarlo y
            // entra al cobrarlo.
            // ------------------------------------------------------------------
            'domain.loan.inexistente' => [
                'The loan {loan} does not exist in this store.',
                'El préstamo {loan} no existe en esta tienda.',
            ],
            'domain.loan.sin_cliente' => [
                'A loan is a credit for a customer: it needs one.',
                'Un préstamo es un crédito para un cliente: necesita uno.',
            ],
            'domain.loan.cliente_inexistente' => [
                'The customer {customer} of the loan does not exist in this store.',
                'El cliente {customer} del préstamo no existe en esta tienda.',
            ],
            'domain.loan.principal_no_positivo' => [
                'The principal of a loan has to be a positive amount.',
                'El principal de un préstamo tiene que ser un importe positivo.',
            ],
            'domain.loan.interes_no_numero' => [
                'The interest {interest} of the loan is not a number.',
                'El interés {interest} del préstamo no es un número.',
            ],
            'domain.loan.interes_negativo' => [
                'The interest of a loan cannot be negative: a discount is another thing.',
                'El interés de un préstamo no puede ser negativo: un descuento es otra cosa.',
            ],
            'domain.loan.importe_no_numero' => [
                'The amount {amount} is not a decimal number.',
                'El importe {amount} no es un número decimal.',
            ],
            'domain.loan.sin_cuotas' => [
                'A loan without quotas is not a loan: {count} is not a number of quotas.',
                'Un préstamo sin cuotas no es un préstamo: {count} no es un número de cuotas.',
            ],
            'domain.loan.ya_activo' => [
                'The loan {loan} was already active: the money already left the till.',
                'El préstamo {loan} ya estaba activo: el dinero ya salió de la caja.',
            ],
            'domain.loan.no_activable' => [
                'The loan {loan} cannot be activated: it is {status}.',
                'El préstamo {loan} no se puede activar: está {status}.',
            ],
            'domain.loan.sin_cuenta_rol' => [
                'The chart of accounts of the store {store} does not declare the {role} account that the loan needs.',
                'El plan de cuentas de la tienda {store} no declara la cuenta {role} que el préstamo necesita.',
            ],
            'domain.loan.ya_pagado' => [
                'The loan {loan} was already paid.',
                'El préstamo {loan} ya estaba pagado.',
            ],
            'domain.loan.cancelado' => [
                'The loan {loan} is cancelled: it was closed before the money left the till.',
                'El préstamo {loan} está cancelado: se cerró antes de que el dinero saliera de la caja.',
            ],
            'domain.loan.no_cobrable' => [
                'The loan {loan} cannot be collected: it is {status}.',
                'El préstamo {loan} no se puede cobrar: está {status}.',
            ],
            'domain.loan.pago_no_positivo' => [
                'The payment of a loan has to be a positive amount.',
                'El pago de un préstamo tiene que ser un importe positivo.',
            ],
            'domain.loan.pago_excede_el_saldo' => [
                'The payment {amount} is more than the {due} that the loan {loan} still owes.',
                'El pago {amount} es más que lo que el préstamo {loan} todavía debe ({due}).',
            ],
            'domain.loan.no_cancelable' => [
                'The loan {loan} cannot be cancelled: it is {status}.',
                'El préstamo {loan} no se puede cancelar: está {status}.',
            ],
            'domain.loan.cancelacion_sin_motivo' => [
                'Cancelling a loan needs a reason: nobody would know why it was closed.',
                'Cancelar un préstamo exige un motivo: nadie sabría por qué se cerró.',
            ],
            'domain.loan.diagnostico.importe_no_texto' => [
                'The amount of the loan must be a decimal text, never a float.',
                'El importe del préstamo debe ser un texto decimal, nunca un float.',
            ],
            // ------------------------------------------------------------------
            // `domain.sms.*`: el SMS (F3-79-c). Los fallos del modulo del
            // mensaje: los ve la persona que lo manda, en la pantalla.
            // ------------------------------------------------------------------
            'domain.sms.sin_numero' => [
                'The SMS has no number: a message without a destination is not a message.',
                'El SMS no tiene número: un mensaje sin destino no es un mensaje.',
            ],
            'domain.sms.cliente_inexistente' => [
                'The customer {customer} does not exist in this store.',
                'El cliente {customer} no existe en esta tienda.',
            ],
            'domain.sms.numero_invalido' => [
                'The number {number} is not a phone number.',
                'El número {number} no es un número de teléfono.',
            ],
            'domain.sms.texto_vacio' => [
                'The SMS has no text: a message without text is not a message.',
                'El SMS no tiene texto: un mensaje sin texto no es un mensaje.',
            ],
            'domain.sms.proveedor_inexistente' => [
                'The transport {provider} does not exist.',
                'El transporte {provider} no existe.',
            ],
            'domain.sms.proveedor_inactivo' => [
                'The transport {provider} is turned off.',
                'El transporte {provider} está apagado.',
            ],
            'domain.sms.sin_transporte' => [
                'There is no SMS transport turned on: nothing can be queued.',
                'No hay ningún transporte de SMS encendido: no se puede encolar nada.',
            ],
            'domain.sms.sin_plantilla' => [
                'The template {template} does not exist.',
                'La plantilla {template} no existe.',
            ],
            'domain.sms.plantilla_sin_dato' => [
                'The template needs the data of {template} and it does not have it.',
                'La plantilla necesita el dato de {template} y no lo tiene.',
            ],
            'domain.sms.mensaje_no_reenviable' => [
                'The message {message} cannot be sent again: it is {status}.',
                'El mensaje {message} no se puede mandar otra vez: está {status}.',
            ],
            'domain.sms.diagnostico.mensaje_inexistente' => [
                'The SMS message {message} does not exist.',
                'El mensaje de SMS {message} no existe.',
            ],
            'domain.sms.diagnostico.transporte_inexistente' => [
                'The SMS transport does not exist.',
                'El transporte de SMS no existe.',
            ],
            'domain.sms.diagnostico.transporte_inactivo' => [
                'The SMS transport {provider} is turned off.',
                'El transporte de SMS {provider} está apagado.',
            ],
            'domain.sms.diagnostico.transporte_sin_implementacion' => [
                'The SMS transport {provider} has no implementation in this version: it cannot send.',
                'El transporte de SMS {provider} no tiene implementación en esta versión: no puede enviar.',
            ],
            // ------------------------------------------------------------------
            // `orders.*`: la PANTALLA del pedido (F3-67-e). El backoffice del
            // compromiso comercial del cliente.
            // ------------------------------------------------------------------
            'orders.index.title' => ['Orders', 'Pedidos'],
            'orders.index.count_one' => ['order', 'pedido'],
            'orders.index.count_many' => ['orders', 'pedidos'],
            'orders.index.empty' => ['There are no orders to show.', 'No hay pedidos que mostrar.'],
            'orders.index.filter_status' => ['Status', 'Estado'],
            'orders.index.all_statuses' => ['All statuses', 'Todos los estados'],
            'orders.status.placed' => ['Received', 'Recibido'],
            'orders.status.confirmed' => ['Confirmed', 'Confirmado'],
            'orders.status.converted' => ['Charged', 'Cobrado'],
            'orders.status.cancelled' => ['Cancelled', 'Cancelado'],
            'orders.show.title' => ['Order {reference}', 'Pedido {reference}'],
            'orders.show.customer' => ['Customer', 'Cliente'],
            'orders.show.lines' => ['Lines', 'Líneas'],
            'orders.show.totals' => ['Totals', 'Totales'],
            'orders.show.confirm' => ['Confirm the order', 'Confirmar el pedido'],
            'orders.show.confirm_done' => ['The order was confirmed.', 'El pedido quedó confirmado.'],
            'orders.show.cancel' => ['Cancel the order', 'Cancelar el pedido'],
            'orders.show.cancel_reason' => ['Reason of the cancellation', 'Motivo de la cancelación'],
            'orders.show.cancel_done' => ['The order was cancelled.', 'El pedido quedó cancelado.'],
            'orders.show.cancelled_at' => ['Cancelled at', 'Cancelado el'],
            'orders.show.converted_at' => ['Charged at', 'Cobrado el'],
            // ------------------------------------------------------------------
            // `loans.*`: la PANTALLA del prestamo (F3-68-h). El backoffice
            // del credito que la tienda concede y lo que queda de el.
            // ------------------------------------------------------------------
            'loans.index.title' => ['Loans', 'Préstamos'],
            'loans.index.count_one' => ['loan', 'préstamo'],
            'loans.index.count_many' => ['loans', 'préstamos'],
            'loans.index.empty' => ['There are no loans to show.', 'No hay préstamos que mostrar.'],
            'loans.index.filter_status' => ['Status', 'Estado'],
            'loans.index.all_statuses' => ['All statuses', 'Todos los estados'],
            'loans.status.draft' => ['Draft', 'Borrador'],
            'loans.status.active' => ['Active', 'Activo'],
            'loans.status.paid' => ['Paid', 'Pagado'],
            'loans.status.cancelled' => ['Cancelled', 'Cancelado'],
            'loans.show.title' => ['Loan {reference}', 'Préstamo {reference}'],
            'loans.show.customer' => ['Customer', 'Cliente'],
            'loans.show.figures' => ['Figures', 'Cifras'],
            'loans.show.principal' => ['Principal', 'Principal'],
            'loans.show.interest' => ['Interest', 'Interés'],
            'loans.show.total' => ['Total', 'Total'],
            'loans.show.paid' => ['Paid', 'Cobrado'],
            'loans.show.due' => ['Owed', 'Debe'],
            'loans.show.quotas' => ['Quotas', 'Cuotas'],
            'loans.show.payments' => ['Payments', 'Pagos'],
            'loans.show.activate' => ['Give the money', 'Dar el dinero'],
            'loans.show.activated_done' => ['The money left the till.', 'El dinero salió de la caja.'],
            'loans.show.collect' => ['Collect', 'Cobrar'],
            'loans.show.collect_amount' => ['Amount of the payment', 'Importe del pago'],
            'loans.show.collected_done' => ['The payment was collected.', 'El pago quedó cobrado.'],
            'loans.show.cancel' => ['Cancel the loan', 'Cancelar el préstamo'],
            'loans.show.cancel_reason' => ['Reason of the cancellation', 'Motivo de la cancelación'],
            'loans.show.cancel_done' => ['The loan was cancelled.', 'El préstamo quedó cancelado.'],
            'domain.gift_card.inexistente' => [
                'The gift card {card} does not exist in this store.',
                'La tarjeta de regalo {card} no existe en esta tienda.',
            ],
            'domain.gift_card.cancelada' => [
                'The gift card {card} was cancelled: it cannot be used.',
                'La tarjeta de regalo {card} está cancelada: no se puede usar.',
            ],
            'domain.gift_card.ya_cancelada' => [
                'The gift card {card} was already cancelled.',
                'La tarjeta de regalo {card} ya estaba cancelada.',
            ],
            'domain.gift_card.caducada' => [
                'The gift card {card} expired on {expires_at}: it cannot be used.',
                'La tarjeta de regalo {card} caducó el {expires_at}: no se puede usar.',
            ],
            'domain.gift_card.sin_saldo' => [
                'The gift card {card} has a balance of {balance} and it cannot cover {amount}.',
                'La tarjeta de regalo {card} tiene un saldo de {balance} y no puede cubrir {amount}.',
            ],
            'domain.gift_card.importe_no_positivo' => [
                'The amount of the gift card ({amount}) is not positive.',
                'El importe de la tarjeta de regalo ({amount}) no es positivo.',
            ],
            'domain.gift_card.promocion_negativa' => [
                'A gift card cannot grant less than it is paid for: {granted} granted against {paid} paid.',
                'Una tarjeta de regalo no puede conceder menos de lo que se paga: {granted} concedido contra {paid} pagado.',
            ],
            'domain.gift_card.caducidad_invalida' => [
                'The expiry date {expires_at} of the gift card is not a valid date, or it is already past.',
                'La fecha de caducidad {expires_at} de la tarjeta de regalo no es una fecha válida, o ya pasó.',
            ],
            'domain.gift_card.cancelacion_sin_motivo' => [
                'The cancellation of a gift card needs a reason.',
                'La cancelación de una tarjeta de regalo necesita un motivo.',
            ],
            'domain.gift_card.sin_cuenta_rol' => [
                'The store has no account for the role {role}: the gift cards cannot be posted.',
                'La tienda no tiene cuenta para el rol {role}: no se pueden asentar las tarjetas de regalo.',
            ],
            'domain.gift_card.sin_cuenta_promocion' => [
                'The expense category {category} does not exist, or it does not say where the promotion is charged.',
                'La categoría de gasto {category} no existe, o no dice dónde se carga la promoción.',
            ],
            'domain.gift_card.sin_numero' => [
                'A free number for the gift card could not be found.',
                'No se encontró un número libre para la tarjeta de regalo.',
            ],
            'domain.gift_card.campana_sin_nombre' => [
                'The campaign needs a name: a batch without a name cannot be followed.',
                'La campaña necesita un nombre: un lote sin nombre no se puede seguir.',
            ],
            'domain.gift_card.campana_sin_tarjetas' => [
                'The campaign needs at least one card: a batch without cards is not a batch.',
                'La campaña necesita al menos una tarjeta: un lote sin tarjetas no es un lote.',
            ],
            'domain.gift_card.campana_saldo_no_positivo' => [
                'The amount the campaign grants ({amount}) is not positive: a gift card is not worth zero.',
                'El importe que concede la campaña ({amount}) no es positivo: una tarjeta de regalo no vale cero.',
            ],
            'domain.gift_card.campana_caducidad_invalida' => [
                'The expiry date {expires_at} of the campaign is not a valid date, or it is already past.',
                'La fecha de caducidad {expires_at} de la campaña no es una fecha válida, o ya pasó.',
            ],
            'domain.gift_card.campana_categoria_invalida' => [
                'The expense category {category} does not exist, or it does not say where the promotion is charged.',
                'La categoría de gasto {category} no existe, o no dice dónde se carga la promoción.',
            ],
            'domain.gift_card.campana_inexistente' => [
                'The campaign {campaign} does not exist in this store.',
                'La campaña {campaign} no existe en esta tienda.',
            ],
            'domain.gift_card.sin_campana' => [
                'The gift card {card} does not belong to any campaign: it was not issued by one.',
                'La tarjeta de regalo {card} no pertenece a ninguna campaña: no la emitió ninguna.',
            ],
            'domain.gift_card.ya_vendida' => [
                'The gift card {card} was already sold: it does not get sold twice.',
                'La tarjeta de regalo {card} ya se vendió: no se vende dos veces.',
            ],
            'domain.gift_card.no_vendida' => [
                'The gift card {card} has not been sold yet: it cannot be used to pay.',
                'La tarjeta de regalo {card} todavía no se ha vendido: no se puede usar para pagar.',
            ],
            'domain.checkout.tarjeta_excede_total' => [
                'The gift card payment of {amount} is more than the {remaining} that is left to charge: a gift card does not give change.',
                'El pago con tarjeta de regalo de {amount} es más que lo que queda por cobrar ({remaining}): una tarjeta de regalo no da cambio.',
            ],
            'domain.cash_day.ya_abierta' => [
                'The store {store} already has a cash register open for the business date {date}.',
                'La tienda {store} ya tiene una caja abierta para la fecha de negocio {date}.',
            ],
            'domain.cash_day.sin_cuenta_capital' => [
                'To post the opening balance the store needs an equity account: assign the equity role to an account of type equity.',
                'Para asentar la partida hace falta una cuenta de capital: asigne el rol equity a una cuenta de tipo equity.',
            ],
            'domain.cash_day.inexistente' => [
                'The cash register {register} does not exist.',
                'La caja {register} no existe.',
            ],
            'domain.cash_day.ya_cerrada' => [
                'The cash register {register} is already closed.',
                'La caja {register} ya está cerrada.',
            ],
            'domain.cash_day.cierre_sin_saldo' => [
                'The closing of the cash register {register} needs a counted balance: either an amount or a count of pieces.',
                'El cierre de la caja {register} necesita un saldo contado: o un importe, o un conteo de piezas.',
            ],
            'domain.cash_day.descuadre_umbral' => [
                'The difference of the cash register is {difference} and it is above the threshold of {threshold}: a difference above the threshold is not closed without a REASON.',
                'El descuadre de la caja es de {difference} y supera el umbral de {threshold}: un descuadre por encima del umbral no se cierra sin un MOTIVO.',
            ],
            'domain.cash_day.reapertura_sin_motivo' => [
                'A closing can be undone, but only with a REASON: a day reopened without a reason is a day nobody knows why it was touched.',
                'Un cierre se puede deshacer, pero solo con un MOTIVO: un día reabierto sin motivo es un día que nadie sabe por qué se tocó.',
            ],
            'domain.cash_day.no_esta_cerrada' => [
                'The cash register {register} is not closed: there is no closing to undo.',
                'La caja {register} no está cerrada: no hay un cierre que deshacer.',
            ],
            'domain.cash_day.sin_z_sellado' => [
                'The cash register {register} has no sealed Z to reopen.',
                'La caja {register} no tiene un Z sellado que reabrir.',
            ],
            'domain.cash_day.sin_caja_para_fecha' => [
                'The store {store} has no cash register for the business date {date}.',
                'La tienda {store} no tiene caja para la fecha de negocio {date}.',
            ],
            'domain.cash_day.caja_cerrada_en_fecha' => [
                'The cash register of the store {store} for the business date {date} is already closed.',
                'La caja de la tienda {store} para la fecha de negocio {date} ya está cerrada.',
            ],
            'domain.cash_day.sin_cuenta_efectivo' => [
                'The store {store} has no cash account in its chart of accounts: a register with no account to post to is not a register.',
                'La tienda {store} no tiene cuenta de efectivo en su plan de cuentas: una caja sin cuenta donde asentar no es una caja.',
            ],
            'domain.chart.plan_incompleto' => [
                'The store {store} has no complete chart of accounts: the roles {roles} are missing. Without those accounts the sale cannot be charged.',
                'La tienda {store} no tiene un plan de cuentas completo: faltan los roles {roles}. Sin esas cuentas no se puede cobrar.',
            ],
            'domain.chart.cuenta_inexistente' => [
                'The account {account} does not exist in the chart of accounts.',
                'La cuenta {account} no existe en el catálogo de cuentas.',
            ],
            'domain.chart.cuenta_apagada' => [
                'The account {code} is switched off: a switched off account cannot take a role.',
                'La cuenta {code} está apagada: una cuenta apagada no puede cumplir un rol.',
            ],
            'domain.chart.tipo_incorrecto' => [
                'The role {role} requires an account of type {expected} and the account {code} is of type {type}: it cannot be assigned.',
                'El rol {role} exige una cuenta de tipo {expected} y la cuenta {code} es de tipo {type}: no se puede asignar.',
            ],
            'domain.chart.rol_ya_cubierto' => [
                'The role {role} is already taken by the account {code} in the store {store}: a role has one account per store.',
                'El rol {role} ya lo cumple la cuenta {code} en la tienda {store}: un rol tiene una sola cuenta por tienda.',
            ],
            'domain.chart.codigo_duplicado' => [
                'There is already an account with the code {code}: the code is the natural key of the account.',
                'Ya existe una cuenta con el código {code}: el código es la clave natural de la cuenta.',
            ],
            'domain.chart.con_movimientos' => [
                'The account {code} has accounting entries: it cannot be deleted, only switched off.',
                'La cuenta {code} tiene movimientos contables: no se puede eliminar, solo se puede desactivar.',
            ],
            'domain.chart.cumple_rol' => [
                'The account {code} plays the role {role} in the store {store}: take the role away before deleting it.',
                'La cuenta {code} cumple el rol {role} en la tienda {store}: quítale el rol antes de eliminarla.',
            ],
            'domain.chart.con_plan' => [
                'The account {code} has a plan in the store {store}: take the role away before deleting it.',
                'La cuenta {code} tiene un plan en la tienda {store}: quítale el rol antes de eliminarla.',
            ],
            'domain.catalog.taxonomia_desconocida' => [
                'The catalogue {taxonomy} does not exist: the masters are the categories, the brands, the units and the boxes.',
                'El catálogo {taxonomy} no existe: los maestros son las categorías, las marcas, las unidades y las cajas.',
            ],
            'domain.catalog.codigo_vacio' => [
                'The code of the catalogue master is empty: the code is its natural key.',
                'El código del maestro del catálogo está vacío: el código es su clave natural.',
            ],
            'domain.catalog.codigo_largo' => [
                'The code of the catalogue master is longer than {max} characters.',
                'El código del maestro del catálogo es más largo que {max} caracteres.',
            ],
            'domain.catalog.codigo_duplicado' => [
                'There is already a catalogue master with the code {code}: the code is its natural key.',
                'Ya existe un maestro del catálogo con el código {code}: el código es su clave natural.',
            ],
            'domain.catalog.nombre_vacio' => [
                'The name of the catalogue master is empty: two masters without a name cannot be told apart.',
                'El nombre del maestro del catálogo está vacío: dos maestros sin nombre no se distinguen.',
            ],
            'domain.catalog.nombre_largo' => [
                'The name of the catalogue master is longer than {max} characters.',
                'El nombre del maestro del catálogo es más largo que {max} caracteres.',
            ],
            'domain.catalog.maestro_inexistente' => [
                'The catalogue master {id} does not exist.',
                'El maestro del catálogo {id} no existe.',
            ],
            'domain.catalog.padre_inexistente' => [
                'The parent category {parent} does not exist.',
                'La categoría padre {parent} no existe.',
            ],
            'domain.catalog.padre_ciclo' => [
                'The category {parent} is a descendant of the category being edited: the tree would have a cycle.',
                'La categoría {parent} es descendiente de la categoría que se edita: el árbol tendría un ciclo.',
            ],

            // `domain.numeracion.*`: el copy de la NUMERACION (F3-65-d). Son COPY DE
            // PANTALLA: los ve quien administra la numeracion, y le dicen que hacer.
            'domain.numeracion.tasa_inexistente' => ['The tax rate {id} does not exist.', 'La alícuota {id} no existe.'],
            'domain.numeracion.tasa_sin_fuente' => ['The tax rate {id} cannot be confirmed without a source: a figure that nobody backs up cannot be defended.', 'La alícuota {id} no se puede confirmar sin una fuente: una cifra que nadie respalda no se puede defender.'],
            'domain.numeracion.tasa_fuente_larga' => ['The source of the tax rate {id} is longer than {max} characters.', 'La fuente de la alícuota {id} es más larga que {max} caracteres.'],

            'domain.credito.sin_cuenta' => [
                'The store {store} has no accounting account for {role} in its chart of accounts: without it the payment cannot be recorded.',
                'La tienda {store} no tiene cuenta contable de {role} en su plan de cuentas: sin ella el cobro no se puede registrar.',
            ],
            'domain.numeracion.medio_pago_inexistente' => ['The payment method {id} does not exist.', 'La forma de pago {id} no existe.'],
            'domain.numeracion.medio_pago_codigo_vacio' => ['The code of the payment method is empty: the code is its natural key.', 'El código de la forma de pago está vacío: el código es su clave natural.'],
            'domain.numeracion.medio_pago_codigo_largo' => ['The code of the payment method is longer than {max} characters.', 'El código de la forma de pago es más largo que {max} caracteres.'],
            'domain.numeracion.medio_pago_codigo_duplicado' => ['There is already a payment method with the code {code}: the code is its natural key.', 'Ya existe una forma de pago con el código {code}: el código es su clave natural.'],
            'domain.numeracion.medio_pago_nombre_vacio' => ['The name of the payment method is empty: two payment methods without a name cannot be told apart.', 'El nombre de la forma de pago está vacío: dos formas de pago sin nombre no se distinguen.'],
            'domain.numeracion.medio_pago_nombre_largo' => ['The name of the payment method is longer than {max} characters.', 'El nombre de la forma de pago es más largo que {max} caracteres.'],
            'domain.numeracion.medio_pago_tipo_desconocido' => ['The payment method type {type} is not one of the declared ones: the type says whether a payment is a collection or a debt.', 'El tipo {type} de la forma de pago no es uno de los declarados: el tipo dice si un pago es un cobro o una deuda.'],
            'domain.numeracion.moneda_codigo_vacio' => ['The currency has no code: the code is its natural key.', 'La moneda no tiene código: el código es su clave natural.'],
            'domain.numeracion.moneda_codigo_invalido' => ['The currency code {code} is not three letters.', 'El código de la moneda {code} no son tres letras.'],
            'domain.numeracion.moneda_codigo_duplicado' => ['There is already a currency with the code {code}: the code is its natural key.', 'Ya existe una moneda con el código {code}: el código es su clave natural.'],
            'domain.numeracion.moneda_nombre_vacio' => ['The currency has no name.', 'La moneda no tiene nombre.'],
            'domain.numeracion.moneda_nombre_largo' => ['The name of the currency is longer than {max} characters.', 'El nombre de la moneda es más largo que {max} caracteres.'],
            'domain.numeracion.moneda_decimales_invalidas' => ['A currency has between 0 and {max} decimals.', 'Una moneda tiene entre 0 y {max} decimales.'],
            'domain.numeracion.moneda_simbolo_largo' => ['The symbol of the currency is longer than {max} characters.', 'El símbolo de la moneda es más largo que {max} caracteres.'],

            'domain.credito.sin_cuenta' => [
                'The store {store} has no accounting account for {role} in its chart of accounts: without it the payment cannot be recorded.',
                'La tienda {store} no tiene cuenta contable de {role} en su plan de cuentas: sin ella el cobro no se puede registrar.',
            ],

            'domain.credito.sin_cuenta' => [
                'The store {store} has no accounting account for {role} in its chart of accounts: without it the payment cannot be recorded.',
                'La tienda {store} no tiene cuenta contable de {role} en su plan de cuentas: sin ella el cobro no se puede registrar.',
            ],

            'domain.credito.sin_cuenta' => [
                'The store {store} has no accounting account for {role} in its chart of accounts: without it the payment cannot be recorded.',
                'La tienda {store} no tiene cuenta contable de {role} en su plan de cuentas: sin ella el cobro no se puede registrar.',
            ],

            'domain.credito.sin_cuenta' => [
                'The store {store} has no accounting account for {role} in its chart of accounts: without it the payment cannot be recorded.',
                'La tienda {store} no tiene cuenta contable de {role} en su plan de cuentas: sin ella el cobro no se puede registrar.',
            ],

            'domain.credito.sin_cuenta' => [
                'The store {store} has no accounting account for {role} in its chart of accounts: without it the payment cannot be recorded.',
                'La tienda {store} no tiene cuenta contable de {role} en su plan de cuentas: sin ella el cobro no se puede registrar.',
            ],

            'domain.credito.sin_cuenta' => [
                'The store {store} has no accounting account for {role} in its chart of accounts: without it the payment cannot be recorded.',
                'La tienda {store} no tiene cuenta contable de {role} en su plan de cuentas: sin ella el cobro no se puede registrar.',
            ],

            'domain.credito.sin_cuenta' => [
                'The store {store} has no accounting account for {role} in its chart of accounts: without it the payment cannot be recorded.',
                'La tienda {store} no tiene cuenta contable de {role} en su plan de cuentas: sin ella el cobro no se puede registrar.',
            ],
            'domain.credito.limite_superado' => [
                'The customer owes {current} and the limit is {limit}: this sale would leave the customer at {balance}.',
                'El cliente debe {current} y su límite es {limit}: esta venta lo dejaría en {balance}.',
            ],
            'domain.credito.sin_ficha' => [
                'The customer {customer} has no record in the store {store}: their credit in that store does not exist.',
                'El cliente {customer} no tiene ficha en la tienda {store}: su crédito en esa tienda no existe.',
            ],
            'domain.checkout.serie_inexistente' => [
                'The document series {series} does not exist.',
                'La serie de documento {series} no existe.',
            ],
            'domain.checkout.perfil_sin_moneda' => [
                'The fiscal profile {profile} has no currency: the tax of the sale cannot be calculated.',
                'El perfil fiscal {profile} no tiene moneda: no se puede calcular el impuesto de la venta.',
            ],
            'domain.checkout.categoria_sin_tasa' => [
                'The tax category {category} has no rate in force on {date}: a line is never charged without tax.',
                'La categoría fiscal {category} no tiene ninguna tasa vigente el {date}: no se cobra en silencio una línea sin impuesto.',
            ],
            'domain.checkout.pago_insuficiente' => [
                'The sale is not paid: {amount} is missing. Without a customer, a sale is charged in full.',
                'La venta no está cobrada: faltan {amount}. Sin cliente, una venta se cobra completa.',
            ],
            'domain.checkout.perfil_inexistente' => [
                'The fiscal profile {profile} does not exist.',
                'El perfil fiscal {profile} no existe.',
            ],
            'domain.checkout.producto_sin_categoria' => [
                'The product {product} has no tax category in the store {store}: a line is never charged without tax treatment.',
                'El producto {product} no tiene categoría fiscal en la tienda {store}: no se cobra en silencio una línea sin tratamiento fiscal.',
            ],
            'domain.checkout.sin_cuenta_rol' => [
                'The operation needs the accounting account of the role {role} and the entry does not carry it.',
                'La operación necesita la cuenta contable del rol {role} y la entrada no la trae.',
            ],
            'domain.sales.void.sin_pasivo' => [
                'The store {store} has no liability account and this sale cannot be voided: the reversal needs it, because the customer delivered money and the store owes it back as a credit. Assign the role liability to an account of type liability in the chart of accounts and try again.',
                'La tienda {store} no tiene cuenta de pasivo y esta venta no se puede anular: la reversa la necesita, porque el cliente entregó dinero y la tienda lo debe devolver como crédito. Asigne el rol liability a una cuenta de tipo liability en el plan de cuentas y vuelva a intentarlo.',
            ],
            'domain.fiscal.serie_inexistente' => [
                'The fiscal series {series} does not exist.',
                'La serie fiscal {series} no existe.',
            ],
            'domain.fiscal.serie_sin_perfil' => [
                'The fiscal series needs its profile: a series declares the regime that issues it.',
                'La serie fiscal necesita su perfil: una serie declara el régimen que la reparte.',
            ],
            'domain.fiscal.perfil_inexistente' => [
                'The fiscal profile {profile} does not exist.',
                'El perfil fiscal {profile} no existe.',
            ],
            'domain.fiscal.serie_sin_tienda' => [
                'The fiscal series needs its store: a series is the numbering of a store.',
                'La serie fiscal necesita su tienda: una serie es la numeración de una tienda.',
            ],
            'domain.fiscal.tienda_inexistente' => [
                'The store {store} does not exist: a series is the numbering of a store.',
                'La tienda {store} no existe: una serie es la numeración de una tienda.',
            ],
            'domain.fiscal.papel_desconocido' => [
                'The paper of the series {paper} does not exist: only {allowed} are admitted.',
                'El papel de serie {paper} no existe: solo se admiten {allowed}.',
            ],
            'domain.fiscal.autoridad_desconocida' => [
                'The authority {authority} does not exist: only {allowed} are admitted.',
                'La autoridad {authority} no existe: solo se admiten {allowed}.',
            ],
            'domain.fiscal.serie_duplicada' => [
                'The store {store} already has a {paper} series for the profile {profile}: a store has ONE series of each paper within a profile.',
                'La tienda {store} ya tiene una serie de papel {paper} para el perfil {profile}: una tienda tiene UNA serie de cada papel dentro de un perfil.',
            ],
            'domain.fiscal.proveedor_inexistente' => [
                'The fiscal provider {provider} does not exist.',
                'El proveedor fiscal {provider} no existe.',
            ],
            'domain.fiscal.proveedor_de_otro_perfil' => [
                'The fiscal provider {provider} belongs to the profile {provider_profile} and the series belongs to the profile {profile}: the printer that backs a range is of the SAME regime as the series.',
                'El proveedor fiscal {provider} es del perfil {provider_profile} y la serie es del perfil {profile}: la imprenta que respalda un rango es del MISMO régimen que la serie.',
            ],
            'domain.fiscal.rango_desde' => [
                'The authorised range starts at {from} and a range starts at {first} or later.',
                'El rango autorizado empieza en {from} y un rango empieza en {first} o más.',
            ],
            'domain.fiscal.rango_invertido' => [
                'The authorised range goes from {from} to {to} and the last number cannot be before the first.',
                'El rango autorizado va de {from} a {to} y el último número no puede ser anterior al primero.',
            ],
            'domain.fiscal.vigencia_serie_invertida' => [
                'The validity of the series goes from {from} to {to} and it cannot end before it starts.',
                'La vigencia de la serie va de {from} a {to} y no puede terminar antes de empezar.',
            ],
            'domain.fiscal.vigencia_perfil_invertida' => [
                'The validity of the profile goes from {from} to {to} and it cannot end before it starts.',
                'La vigencia del perfil va de {from} a {to} y no puede terminar antes de empezar.',
            ],
            'domain.fiscal.perfil_sin_pais' => [
                'The fiscal profile needs its country: a fiscal profile is the regime of a country.',
                'El perfil fiscal necesita su país: un perfil fiscal es el régimen de un país.',
            ],
            'domain.fiscal.pais_inexistente' => [
                'The country {country} does not exist: a fiscal profile is the regime of a country.',
                'El país {country} no existe: un perfil fiscal es el régimen de un país.',
            ],
            'domain.fiscal.perfil_codigo_duplicado' => [
                'The country {country} already has a profile with the code {code}: the code is the natural key of the profile.',
                'El país {country} ya tiene un perfil con el código {code}: el código es la clave natural del perfil.',
            ],
            'domain.fiscal.perfil_sin_codigo' => [
                'The fiscal profile needs a code: it is its natural key.',
                'El perfil fiscal necesita un código: es su clave natural.',
            ],
            'domain.fiscal.perfil_sin_nombre' => [
                'The fiscal profile needs a name.',
                'El perfil fiscal necesita un nombre.',
            ],
            'domain.fiscal.perfil_sin_moneda' => [
                'The fiscal profile needs its currency: the issuer takes it from the profile, and a profile without a currency cannot issue.',
                'El perfil fiscal necesita su moneda: el emisor la toma del perfil, y un perfil sin moneda no puede emitir.',
            ],
            'domain.fiscal.moneda_inexistente' => [
                'The currency {currency} does not exist in the catalogue.',
                'La moneda {currency} no existe en el catálogo.',
            ],
            'domain.fiscal.proveedor_sin_perfil' => [
                'The fiscal provider needs its profile: a fiscal provider belongs to a regime.',
                'El proveedor fiscal necesita su perfil: un proveedor fiscal pertenece a un régimen.',
            ],
            'domain.fiscal.proveedor_codigo_duplicado' => [
                'The profile {profile} already has a provider with the code {code}: the code is the natural key of the provider.',
                'El perfil {profile} ya tiene un proveedor con el código {code}: el código es la clave natural del proveedor.',
            ],
            'domain.fiscal.proveedor_sin_codigo' => [
                'The fiscal provider needs a code: it is its natural key.',
                'El proveedor fiscal necesita un código: es su clave natural.',
            ],
            'domain.fiscal.proveedor_sin_nombre' => [
                'The fiscal provider needs a name.',
                'El proveedor fiscal necesita un nombre.',
            ],
            'domain.fiscal.canal_desconocido' => [
                'The channel {kind} does not exist: only {allowed} are admitted.',
                'El canal {kind} no existe: solo se admiten {allowed}.',
            ],

            // La EMISION: el camino del corredor, del resolutor del canal y
            // del proveedor local. Aqui es donde el cajero lee POR QUE un
            // comprobante no salio, asi que estas frases son las que ve la
            // persona delante de la pantalla.
            'domain.fiscal.venta_inexistente' => [
                'The sale {sale} does not exist.',
                'La venta {sale} no existe.',
            ],
            'domain.fiscal.venta_sin_reserva' => [
                'The sale {sale} has no document reservation: a receipt is always issued with the number that was reserved for it, and that number is never burned to be replaced by another one.',
                'La venta {sale} no tiene reserva de documento: un comprobante siempre se emite con el número que se reservó para ella, y ese número nunca se quema para sustituirlo por otro.',
            ],
            'domain.fiscal.venta_sin_totales' => [
                'The sale {sale} has no totals: a receipt without totals is not a receipt.',
                'La venta {sale} no tiene totales: un comprobante sin totales no es un comprobante.',
            ],
            'domain.fiscal.cliente_inexistente' => [
                'The customer {customer} of the sale does not exist: a receipt needs its receiver.',
                'El cliente {customer} de la venta no existe: un comprobante necesita a su receptor.',
            ],
            'domain.fiscal.documento_inexistente' => [
                'The fiscal document {document} does not exist.',
                'El comprobante fiscal {document} no existe.',
            ],
            'domain.fiscal.perfil_sin_entorno' => [
                'The fiscal profile {profile} has no issuance environment for «{environment}»: there is no channel to issue through.',
                'El perfil fiscal {profile} no tiene ningún entorno de emisión para «{environment}»: no hay canal por el que emitir.',
            ],
            'domain.fiscal.entorno_desconocido' => [
                'The fiscal environment «{environment}» does not exist: only {allowed} are admitted.',
                'El entorno fiscal «{environment}» no existe: solo se admiten {allowed}.',
            ],
            'domain.fiscal.entorno_sin_proveedor' => [
                'The environment «{environment}» of the fiscal profile {profile} declares no provider: the fiscal channel cannot be resolved.',
                'El entorno «{environment}» del perfil fiscal {profile} no declara proveedor: no se puede resolver el canal fiscal.',
            ],
            'domain.fiscal.proveedor_inactivo' => [
                'The fiscal provider «{provider}» of the profile {profile} is inactive: nothing is issued through a channel that was turned off.',
                'El proveedor fiscal «{provider}» del perfil {profile} está inactivo: por un canal desactivado no se emite.',
            ],
            'domain.fiscal.canal_sin_implementacion' => [
                'The fiscal provider «{provider}» of the profile {profile} is of the «{kind}» kind and that channel has no implementation in this version: an external actor is not emulated.',
                'El proveedor fiscal «{provider}» del perfil {profile} es de tipo «{kind}» y ese canal no tiene implementación en esta versión: no se emula a un actor externo.',
            ],
            'domain.fiscal.entrega_no_soportada' => [
                'The «{channel}» fiscal channel does not deliver the receipt: the issuer does the delivery.',
                'El canal fiscal «{channel}» no entrega el comprobante: la entrega la hace el emisor.',
            ],
            'domain.fiscal.acuse_sin_documento' => [
                'The receipt of the local channel does not identify any document: the control number cannot be assigned.',
                'El acuse del canal local no identifica a ningún documento: no se puede asignar el número de control.',
            ],
            'domain.fiscal.perfil_sin_serie_control' => [
                'The fiscal profile {profile} has no control series in the store {store}: the control number cannot be assigned.',
                'El perfil fiscal {profile} no tiene serie de control en la tienda {store}: no se puede asignar el número de control.',
            ],
            'domain.fiscal.perfil_sin_vocabulario' => [
                'The fiscal profile {profile} does not declare the native code of the «{status}» status in its vocabulary: the document cannot be consolidated.',
                'El perfil fiscal {profile} no declara el código nativo del estado «{status}» en su vocabulario: no se puede consolidar el documento.',
            ],
            'domain.fiscal.control_ausente' => [
                'The fiscal document {document} requires a control number and the channel returned none.',
                'El comprobante fiscal {document} exige un número de control y el canal no devolvió ninguno.',
            ],
            'domain.fiscal.serie_control_inexistente' => [
                'The control series {series} does not exist.',
                'La serie de control {series} no existe.',
            ],
            'domain.fiscal.secuencial_excedido' => [
                'The sequence {number} exceeds the length {length} of the control series.',
                'El secuencial {number} excede la longitud {length} de la serie de control.',
            ],
            'domain.fiscal.fallo_inesperado' => [
                'The fiscal issuance failed for a reason the system does not know. The sale is saved and its receipt is pending: retry the issuance or call the person in charge.',
                'La emisión fiscal falló por una razón que el sistema no conoce. La venta está guardada y su comprobante está pendiente: reintenta la emisión o avisa al responsable.',
            ],
            'domain.fiscal.perfil_declarado_inexistente' => [
                'The store {store} declares the fiscal profile {profile}, which does not exist.',
                'La tienda {store} declara el perfil fiscal {profile}, que no existe.',
            ],
            'domain.fiscal.perfil_de_otro_pais' => [
                'The store {store} declares the fiscal profile {profile}, which belongs to the country {profile_country}, and the store belongs to the country {store_country}: a profile of another country is a data error, not a silent failure.',
                'La tienda {store} declara el perfil fiscal {profile}, que es del país {profile_country}, y la tienda es del país {store_country}: un perfil de otro país es un error de datos, no un fallo silencioso.',
            ],
            'domain.fiscal.pais_sin_perfil_vigente' => [
                'The store {store} has no fiscal profile in force on {date}: the country {country} declares none. Without a profile there is no document series, and a series of another country is not a series.',
                'La tienda {store} no tiene perfil fiscal vigente el {date}: el país {country} no declara ninguno. Sin perfil no hay serie de documento, y una serie de otro país no es una serie.',
            ],
            // ---------------------------------------------------------------
            // `domain.fiscal.contingencia.*`: la CONTINGENCIA EN PAPEL. La
            // ve el administrador en la pantalla de la contingencia.
            // ---------------------------------------------------------------
            'domain.fiscal.contingencia.ya_registrado' => [
                'The contingency form {form} already has its physical documents registered.',
                'El talonario de contingencia {form} ya tiene los documentos físicos registrados.',
            ],
            'domain.fiscal.contingencia.sin_registrar' => [
                'The contingency form {form} has no physical documents registered: it cannot be remitted.',
                'El talonario de contingencia {form} no tiene los documentos físicos registrados: no se puede remitir.',
            ],
            'domain.fiscal.contingencia.ya_remitido' => [
                'The contingency form {form} already remitted its PDFs: a repeated remittance is a duplicated remittance.',
                'El talonario de contingencia {form} ya remitió sus PDF: una remisión repetida es una remisión duplicada.',
            ],
            'domain.fiscal.contingencia.remision_mismo_dia' => [
                'The PDF remittance of the contingency form {form} cannot be on the registration day {date}: it goes on the next day.',
                'La remisión en PDF del talonario de contingencia {form} no puede ser el día del registro {date}: va al día siguiente.',
            ],
            'domain.fiscal.contingencia.no_existe' => [
                'The contingency form {form} does not exist.',
                'El talonario de contingencia {form} no existe.',
            ],
            'domain.fiscal.contingencia.rango_control_invertido' => [
                'The control range of the contingency form is inverted: {from} cannot be greater than {to}.',
                'El rango de control del talonario de contingencia está invertido: {from} no puede ser mayor que {to}.',
            ],
            'domain.fiscal.contingencia.rango_documento_invertido' => [
                'The document range of the contingency form is inverted: {from} cannot be greater than {to}.',
                'El rango de documentos del talonario de contingencia está invertido: {from} no puede ser mayor que {to}.',
            ],
            'domain.fiscal.contingencia.rango_solapado' => [
                'The contingency form {form} of the store already declares a range that overlaps with this one: a paper is not declared twice.',
                'El talonario de contingencia {form} de la tienda ya declara un rango que se solapa con este: un papel no se declara dos veces.',
            ],
            'domain.fiscal.contingencia.documentos_fuera' => [
                'The documents used ({from} to {to}) are outside the contingency form ({form_from} to {form_to}): a document the paper does not carry cannot be used.',
                'Los documentos usados ({from} a {to}) están fuera del talonario de contingencia ({form_from} a {form_to}): no se puede usar un documento que el papel no trae.',
            ],
            'domain.fiscal.contingencia.controles_fuera' => [
                'The control numbers used ({from} to {to}) are outside the contingency form ({form_from} to {form_to}): a control the paper does not carry cannot be used.',
                'Los números de control usados ({from} a {to}) están fuera del talonario de contingencia ({form_from} a {form_to}): no se puede usar un control que el papel no trae.',
            ],
            // ---------------------------------------------------------------
            // `domain.fiscal.nota.*` y `domain.fiscal.retencion.*`: los
            // DOCUMENTOS DERIVADOS. La ve el administrador en la pantalla de
            // la anulacion.
            // ---------------------------------------------------------------
            'domain.fiscal.nota.tipo_inexistente' => [
                'The note type {type} does not exist.',
                'El tipo de nota {type} no existe.',
            ],
            'domain.fiscal.nota.documento_inexistente' => [
                'The fiscal document {document} does not exist.',
                'El documento fiscal {document} no existe.',
            ],
            'domain.fiscal.retencion.serie_inexistente' => [
                'The retention series {series} does not exist.',
                'La serie de retención {series} no existe.',
            ],
            'domain.fiscal.retencion.documento_inexistente' => [
                'The fiscal document {document} does not exist.',
                'El documento fiscal {document} no existe.',
            ],
            // ---------------------------------------------------------------
            // `domain.fiscal.consumidor_final.*`: el DOCUMENTO de quien
            // compra, sin cliente. Lo ve el cajero en el mostrador.
            // ---------------------------------------------------------------
            'domain.fiscal.consumidor_final.sin_documento' => [
                'The sale of {total} exceeds the threshold of {threshold} of the store {store}: without a customer, the final consumer document is required (the identity card or the passport).',
                'La venta de {total} supera el umbral de {threshold} de la tienda {store}: sin cliente, hace falta el documento del consumidor final (la cédula o el pasaporte).',
            ],
            'domain.fiscal.consumidor_final.documento_vacio' => [
                'The final consumer document comes without the document: the document and its kind are declared together.',
                'El documento del consumidor final viene sin el documento: el documento y su tipo se declaran juntos.',
            ],
            'domain.fiscal.consumidor_final.tipo_vacio' => [
                'The final consumer document comes without its kind: the kind is declared by whoever charges, and it is not deduced from the format.',
                'El documento del consumidor final viene sin su tipo: el tipo lo declara quien cobra, y no se deduce del formato.',
            ],
            'domain.fiscal.consumidor_final.tipo_no_admitido' => [
                'The kind {kind} of the final consumer document is not one of the ones the schema admits: the admitted ones are {admitted}.',
                'El tipo {kind} del documento del consumidor final no es uno de los que admite el esquema: los admitidos son {admitted}.',
            ],
            // ---------------------------------------------------------------
            // `domain.fiscal.borrador.*`: el OUTBOX. Lo ve el cajero en el
            // mostrador.
            // ---------------------------------------------------------------
            'domain.fiscal.borrador.venta_inexistente' => [
                'The sale {sale} does not exist: there is no receipt to open.',
                'La venta {sale} no existe: no hay comprobante que abrir.',
            ],
            'domain.fiscal.borrador.reserva_inexistente' => [
                'The reservation {reservation} does not exist: the receipt cannot carry a number that was not reserved.',
                'La reserva {reservation} no existe: el comprobante no puede llevar un número que no se reservó.',
            ],
            'domain.fiscal.borrador.serie_inexistente' => [
                'The series {series} of the reservation does not exist: the receipt cannot be opened.',
                'La serie {series} de la reserva no existe: no se puede abrir el comprobante.',
            ],
            'domain.fiscal.borrador.perfil_inexistente' => [
                'The fiscal profile {profile} of the series does not exist: the receipt cannot be opened.',
                'El perfil fiscal {profile} de la serie no existe: no se puede abrir el comprobante.',
            ],
            'domain.fiscal.borrador.venta_sin_totales' => [
                'The sale {sale} has no totals: its receipt cannot be opened.',
                'La venta {sale} no tiene totales: no se puede abrir su comprobante.',
            ],
            // ---------------------------------------------------------------
            // `domain.fiscal.serie.*`: la SERIE y su numeracion. Lo ve el
            // cajero en el mostrador.
            // ---------------------------------------------------------------
            'domain.fiscal.serie.sin_numeros' => [
                'The fiscal series {series} has no numbers left: the authorized range is exhausted.',
                'La serie fiscal {series} no tiene números: el rango autorizado está agotado.',
            ],
            'domain.fiscal.serie.sin_reserva' => [
                'The fiscal series {series} has no reservation for the number {number}: the reservation cannot be linked.',
                'La serie fiscal {series} no tiene reserva del número {number}: la reserva no se puede enlazar.',
            ],
            // ---------------------------------------------------------------
            // `domain.fiscal.diagnostico.*`: los DIAGNOSTICOS. Su frase NO la
            // ve ninguna pantalla: viaja en el `detail` del codigo, y la lee
            // el operador en la consola o en el log. Por eso la fila no lleva
            // marcadores: el dato va en el `detail`, que es texto libre.
            // ---------------------------------------------------------------
            'domain.fiscal.diagnostico.talonario_inexistente' => [
                'The contingency form of the receipt does not exist.',
                'El talonario de contingencia del comprobante no existe.',
            ],
            'domain.fiscal.diagnostico.perfil_del_talonario_inexistente' => [
                'The fiscal profile of the contingency form does not exist.',
                'El perfil fiscal del talonario de contingencia no existe.',
            ],
            'domain.fiscal.diagnostico.proveedor_local' => [
                'The provider is the local channel: it needs no credentials.',
                'El proveedor es el canal local: no necesita credenciales.',
            ],
            'domain.fiscal.diagnostico.proveedor_sin_prefijo' => [
                'The provider does not declare the prefix of its credentials.',
                'El proveedor no declara el prefijo de sus credenciales.',
            ],
            'domain.fiscal.diagnostico.credencial_ausente' => [
                'The provider lacks the credential it needs.',
                'Al proveedor le falta la credencial que necesita.',
            ],
            'domain.fiscal.diagnostico.documento_inexistente' => [
                'The fiscal document does not exist.',
                'El documento fiscal no existe.',
            ],
            'domain.fiscal.diagnostico.sin_emision_en_curso' => [
                'There is no fiscal issuance in progress: the fiscal channel cannot be resolved.',
                'No hay ninguna emisión fiscal en curso: el canal fiscal no se puede resolver.',
            ],

            // ---------------------------------------------------------------
            // `domain.accounting.*`, `domain.credito.*`, `domain.inventory.*`,
            // `domain.purchasing.*`, `domain.reports.*` y `domain.sales.*`:
            // las 114 FRASES que quedaban en el dominio (F3-29). Las de COPY
            // las ve una persona en una pantalla; las de DIAGNOSTICO las ve
            // el operador en la consola o en el log (y su dato va en el
            // `detail` del codigo, que es texto libre).
            // ---------------------------------------------------------------
            'domain.accounting.importe_movimiento_no_positivo' => [
                'The amount of a bank movement has to be greater than zero: a movement of zero is not a movement.',
                'El importe de un movimiento tiene que ser mayor que cero: un movimiento de cero no es un movimiento.',
            ],
            'domain.accounting.movimiento_misma_cuenta' => [
                'The movement goes from the account {account} to that same account: moving money from an account to itself is not a movement.',
                'El movimiento va de la cuenta {account} a la misma cuenta: mover dinero de una cuenta a sí misma no es un movimiento.',
            ],
            'domain.accounting.denominacion_fuera_de_catalogo' => [
                'The denomination {denomination} is not in the catalogue of this store: the count of the register cannot bring pieces the store does not have.',
                'La denominación {denomination} no es del catálogo de esta tienda: el conteo de la caja no puede traer piezas que la tienda no tiene.',
            ],
            'domain.accounting.importe_caja_no_numero' => [
                'The amount of the register "{amount}" is not a decimal number.',
                'El importe de la caja "{amount}" no es un número decimal.',
            ],
            'domain.accounting.codigo_cuenta_vacio' => [
                'The code of the account cannot be empty: it is the natural key of the account.',
                'El código de la cuenta no puede estar vacío: es la clave natural de la cuenta.',
            ],
            'domain.accounting.codigo_cuenta_largo' => [
                'The code of the account cannot be longer than {max} characters: it is what the catalogue admits.',
                'El código de la cuenta no puede tener más de {max} characters: es lo que admite el catálogo.',
            ],
            'domain.accounting.nombre_cuenta_vacio' => [
                'The name of the account cannot be empty.',
                'El nombre de la cuenta no puede estar vacío.',
            ],
            'domain.accounting.nombre_cuenta_largo' => [
                'The name of the account cannot be longer than {max} characters: it is what the catalogue admits.',
                'El nombre de la cuenta no puede tener más de {max} caracteres: es lo que admite el catálogo.',
            ],
            'domain.accounting.importe_gasto_no_positivo' => [
                'The amount of an expense has to be greater than zero: an expense of zero is not an expense.',
                'El importe de un gasto tiene que ser mayor que cero: un gasto de cero no es un gasto.',
            ],
            'domain.accounting.anulacion_gasto_sin_motivo' => [
                'An expense is cancelled with a REASON: a cancelled expense with no reason is an expense nobody knows why it was touched.',
                'Un gasto se anula con un MOTIVO: un gasto anulado sin motivo es un gasto que nadie sabe por qué se tocó.',
            ],
            'domain.accounting.gasto_inexistente' => [
                'The expense {expense} does not exist.',
                'El gasto {expense} no existe.',
            ],
            'domain.accounting.gasto_ya_anulado' => [
                'The expense {expense} is already cancelled: it is not cancelled twice.',
                'El gasto {expense} ya está anulado: no se anula dos veces.',
            ],
            'domain.accounting.gasto_sin_categoria' => [
                'An expense needs a category: without it there is no account to charge it to.',
                'Un gasto necesita una categoría: sin ella no hay qué cuenta cargarlo.',
            ],
            'domain.accounting.categoria_gasto_inexistente' => [
                'The expense category {category} does not exist.',
                'La categoría de gasto {category} no existe.',
            ],
            'domain.accounting.categoria_gasto_sin_cuenta' => [
                'The expense category "{category}" has no accounting account: without it the expense has nowhere to be charged.',
                'La categoría de gasto "{category}" no tiene cuenta contable: sin ella el gasto no tiene dónde cargarse.',
            ],
            'domain.accounting.gasto_sin_asiento' => [
                'The expense {expense} has no entry: what is not in the book cannot be cancelled.',
                'El gasto {expense} no tiene asiento: no se puede anular lo que no está en el libro.',
            ],
            'domain.accounting.gasto_sin_lineas' => [
                'The expense {expense} has no accounting lines: it cannot be cancelled.',
                'El gasto {expense} no tiene líneas contables: no se puede anular.',
            ],
            'domain.accounting.importe_ingreso_no_positivo' => [
                'The amount of an income has to be greater than zero: an income of zero is not an income.',
                'El importe de un ingreso tiene que ser mayor que cero: un ingreso de cero no es un ingreso.',
            ],
            'domain.accounting.anulacion_ingreso_sin_motivo' => [
                'An income is cancelled with a REASON: a cancelled income with no reason is an income nobody knows why it was touched.',
                'Un ingreso se anula con un MOTIVO: un ingreso anulado sin motivo es un ingreso que nadie sabe por qué se tocó.',
            ],
            'domain.accounting.ingreso_inexistente' => [
                'The income {income} does not exist.',
                'El ingreso {income} no existe.',
            ],
            'domain.accounting.ingreso_ya_anulado' => [
                'The income {income} is already cancelled: it is not cancelled twice.',
                'El ingreso {income} ya está anulado: no se anula dos veces.',
            ],
            'domain.accounting.ingreso_sin_origen' => [
                'An income needs a source: without it there is no account to credit it to.',
                'Un ingreso necesita un origen: sin él no hay qué cuenta abonarlo.',
            ],
            'domain.accounting.origen_ingreso_inexistente' => [
                'The income source {source} does not exist.',
                'El origen de ingreso {source} no existe.',
            ],
            'domain.accounting.origen_ingreso_sin_cuenta' => [
                'The income source "{source}" has no accounting account: without it the income has nowhere to be credited.',
                'El origen de ingreso "{source}" no tiene cuenta contable: sin ella el ingreso no tiene dónde abonarse.',
            ],
            'domain.accounting.ingreso_sin_asiento' => [
                'The income {income} has no entry: what is not in the book cannot be cancelled.',
                'El ingreso {income} no tiene asiento: no se puede anular lo que no está en el libro.',
            ],
            'domain.accounting.ingreso_sin_lineas' => [
                'The income {income} has no accounting lines: it cannot be cancelled.',
                'El ingreso {income} no tiene líneas contables: no se puede anular.',
            ],
            'domain.accounting.tienda_sin_cuenta_efectivo' => [
                'The store {store} has no cash account in its chart of accounts: a register with no account to post to is not a register.',
                'La tienda {store} no tiene cuenta de efectivo en su plan de cuentas: una caja sin cuenta donde asentar no es una caja.',
            ],
            'domain.accounting.cuenta_bancaria_de_otra_tienda' => [
                'The bank account {account} does not belong to the store {store}.',
                'La cuenta bancaria {account} no es de la tienda {store}.',
            ],
            'domain.accounting.cuenta_bancaria_apagada' => [
                'The bank account "{account}" is switched off in the store {store}: a switched off account does not take new movements.',
                'La cuenta bancaria "{account}" está apagada en la tienda {store}: una cuenta apagada no admite movimientos nuevos.',
            ],
            'domain.accounting.cuenta_bancaria_sin_cuenta_contable' => [
                'The bank account "{account}" has no accounting account in the store {store}: without it the movement has nowhere to be posted.',
                'La cuenta bancaria "{account}" no tiene cuenta contable en la tienda {store}: sin ella el movimiento no tiene dónde asentar.',
            ],
            'domain.accounting.pago_efectivo_desde_banco' => [
                'A cash payment does not come from a bank account {account}: the money paid in cash comes from the register.',
                'Un pago en efectivo no viene de una cuenta bancaria {account}: el dinero que se paga en efectivo sale de la caja.',
            ],
            'domain.accounting.pago_banco_sin_cuenta' => [
                'A payment from the bank says WHICH bank account pays it: a payment with no source account has nowhere to be discounted.',
                'Un pago desde el banco dice QUÉ cuenta bancaria lo paga: un pago sin cuenta de origen no tiene dónde descontarse.',
            ],
            'domain.accounting.tipo_pago_inexistente' => [
                'The payment type "{payment_type}" does not exist: a payment comes from the register or from a bank account.',
                'El tipo de pago "{payment_type}" no existe: un pago sale de la caja o de una cuenta bancaria.',
            ],
            'domain.accounting.diagnostico.tipo_asiento_inactivo' => [
                'The ledger entry type is not an active type of the catalogue.',
                'El tipo de asiento no es un tipo activo del catálogo.',
            ],
            'domain.accounting.diagnostico.asiento_sin_lineas' => [
                'A ledger entry needs at least one line.',
                'Un asiento necesita al menos una línea.',
            ],
            'domain.accounting.diagnostico.linea_sin_cuenta' => [
                'A ledger line has no account code.',
                'Una línea del asiento no tiene código de cuenta.',
            ],
            'domain.accounting.diagnostico.linea_importe_negativo' => [
                'A ledger line has a negative amount.',
                'Una línea del asiento tiene un importe negativo.',
            ],
            'domain.accounting.diagnostico.linea_debe_y_haber' => [
                'A ledger line is debit and credit at the same time.',
                'Una línea del asiento es debe y haber a la vez.',
            ],
            'domain.accounting.diagnostico.linea_sin_importe' => [
                'A ledger line has no amount.',
                'Una línea del asiento no tiene importe.',
            ],
            'domain.accounting.diagnostico.asiento_descuadrado' => [
                'The ledger entry does not balance: the debits are not equal to the credits.',
                'El asiento no cuadra: los debe no son iguales a los haber.',
            ],
            'domain.accounting.diagnostico.importe_asiento_no_texto' => [
                'A ledger amount must be a decimal string, never a float.',
                'Un importe del asiento debe ser un texto decimal, nunca un float.',
            ],
            'domain.accounting.diagnostico.importe_asiento_no_numero' => [
                'The ledger amount is not a decimal number.',
                'El importe del asiento no es un número decimal.',
            ],
            'domain.accounting.diagnostico.importe_caja_no_texto' => [
                'The amount of the register must be a decimal string, never a float.',
                'El importe de la caja debe ser un texto decimal, nunca un float.',
            ],
            'domain.accounting.diagnostico.saldo_stock_cero_con_valor' => [
                'The opening stock balance has zero units and a value other than zero: the value of the inventory is spread among the units, and there are no units.',
                'El saldo de stock de apertura tiene cero unidades y un valor distinto de cero: el valor del inventario se reparte entre las unidades, y no hay unidades.',
            ],
            'domain.accounting.diagnostico.cuenta_efectivo_sin_vinculo' => [
                'The cash account has no link with the store: its certified balance has nowhere to be posted.',
                'La cuenta de efectivo no tiene vínculo con la tienda: su saldo certificado no tiene dónde asentar.',
            ],
            'domain.accounting.diagnostico.correccion_sin_motivo' => [
                'The correction of an entry needs a REASON: a change of fact with no explanation cannot be defended later.',
                'La corrección de un asiento necesita un MOTIVO: un cambio de hecho sin explicación no se puede defender después.',
            ],
            'domain.accounting.diagnostico.asiento_abierta_contrapartidas' => [
                'The opening entry has more than one counterpart: an opening entry has the account of the family and its counterpart, and nothing else.',
                'El asiento de apertura tiene más de una contrapartida: un asiento de apertura tiene la cuenta de la familia y su contrapartida, y nada más.',
            ],
            'domain.accounting.diagnostico.asiento_abierta_sin_familia' => [
                'The opening entry has no line of the account of the family: an opening entry without its account cannot be corrected.',
                'El asiento de apertura no tiene la línea de la cuenta de la familia: un asiento de apertura sin su cuenta no se puede corregir.',
            ],
            'domain.accounting.diagnostico.familia_sin_hecho' => [
                'The family has no fact in the operational state: its path is the entry.',
                'La familia no tiene hecho en el estado operativo: su camino es el asiento.',
            ],
            'domain.accounting.diagnostico.familia_sin_ajuste' => [
                'The family has no adjustment in the operational state: its operational state is a lot, and a lot can only add.',
                'La familia no tiene ajuste en el estado operativo: su estado operativo es un lote, y un lote solo puede sumar.',
            ],
            'domain.accounting.diagnostico.fecha_saldo_invalida' => [
                'The date of the balance is not a valid date.',
                'La fecha del saldo no es una fecha válida.',
            ],
            'domain.accounting.diagnostico.asiento_abierta_sin_cuenta' => [
                'The opening entry of the store has no account to post to: an opening balance with no account to post to is not a balance.',
                'El asiento de apertura de la tienda no tiene cuenta donde asentar: un saldo de apertura sin cuenta donde asentar no es un saldo.',
            ],
            'domain.accounting.diagnostico.tienda_sin_cuenta_del_rol' => [
                'The store has no account for the role in its chart of accounts: an opening balance with no account to post to is not a balance.',
                'La tienda no tiene cuenta para el rol en su plan de cuentas: un saldo de apertura sin cuenta donde asentar no es un saldo.',
            ],
            'domain.accounting.diagnostico.familia_de_apertura_desconocida' => [
                'The opening balance kind is not one of the four families.',
                'La familia del saldo de apertura no es una de las cuatro.',
            ],
            'domain.credito.importe_no_numero' => [
                'The credit amount "{amount}" is not a decimal number.',
                'El importe del crédito "{amount}" no es un número decimal.',
            ],
            'domain.credito.importe_cobro_no_numero' => [
                'The payment amount "{amount}" is not a decimal number.',
                'El importe del cobro "{amount}" no es un número decimal.',
            ],
            'domain.credito.cuota_ya_cobrada' => [
                'The installment {installment} is already paid: an installment is not paid twice.',
                'La cuota {installment} ya está cobrada: una cuota no se cobra dos veces.',
            ],
            'domain.credito.plan_cancelado' => [
                'The installment plan {plan} is cancelled: an installment of a cancelled plan is not collected.',
                'El plan de cuotas {plan} está cancelado: no se cobra una cuota de un plan cancelado.',
            ],
            'domain.credito.cuota_sin_importe_pendiente' => [
                'The installment {installment} has no pending amount: there is nothing to collect.',
                'La cuota {installment} no tiene importe pendiente: no hay nada que cobrar.',
            ],
            'domain.credito.cuota_inexistente' => [
                'The installment {installment} does not exist in the store {store}.',
                'La cuota {installment} no existe en la tienda {store}.',
            ],
            'domain.credito.venta_anulada' => [
                'The sale {sale} is voided: there is nothing to finance.',
                'La venta {sale} está anulada: no hay nada que financiar.',
            ],
            'domain.credito.venta_sin_cliente' => [
                'The sale {sale} has no customer: a debt without a destination is not financed.',
                'La venta {sale} no tiene cliente: una deuda sin destino no se financia.',
            ],
            'domain.credito.venta_sin_importe_pendiente' => [
                'The sale {sale} has no pending amount: there is nothing to finance.',
                'La venta {sale} no tiene importe pendiente: no hay nada que financiar.',
            ],
            'domain.credito.venta_con_plan_ya' => [
                'The sale {sale} already has an installment plan: a sale has one plan only.',
                'La venta {sale} ya tiene un plan de cuotas: una venta tiene un solo plan.',
            ],
            'domain.credito.venta_inexistente' => [
                'The sale {sale} does not exist in the store {store}.',
                'La venta {sale} no existe en la tienda {store}.',
            ],
            'domain.credito.tienda_sin_cuenta_de_interes' => [
                'The store {store} has no accounting account for {role} in its chart of accounts: without it the interest of the installment plan cannot be posted.',
                'La tienda {store} no tiene cuenta contable de {role} en su plan de cuentas: sin ella el interés del plan de cuotas no se puede asentar.',
            ],
            'domain.credito.plan_sin_cuotas' => [
                'An installment plan needs at least one installment: the number of installments is {count}.',
                'Un plan de cuotas necesita al menos una cuota: el número de cuotas es {count}.',
            ],
            'domain.credito.importe_cuota_no_numero' => [
                'The installment amount "{amount}" is not a decimal number.',
                'El importe de la cuota "{amount}" no es un número decimal.',
            ],
            'domain.credito.diagnostico.importe_no_texto' => [
                'The credit amount must be a decimal string, never a float.',
                'El importe del crédito debe ser un texto decimal, nunca un float.',
            ],
            'domain.credito.diagnostico.importe_cobro_no_texto' => [
                'The payment amount must be a decimal string, never a float.',
                'El importe del cobro debe ser un texto decimal, nunca un float.',
            ],
            'domain.credito.diagnostico.importe_cuota_no_texto' => [
                'The installment amount must be a decimal string, never a float.',
                'El importe de la cuota debe ser un texto decimal, nunca un float.',
            ],
            'domain.inventory.stock_insuficiente' => [
                'Not enough stock: there are no lots available for the requested quantity.',
                'Stock insuficiente: no hay lotes disponibles para la cantidad solicitada.',
            ],
            'domain.inventory.linea_venta_sin_traza' => [
                'The sale line {line} has no consumption trace: there is no lot to replenish.',
                'La línea de venta {line} no tiene traza de consumo: no hay lote que reponer.',
            ],
            'domain.inventory.diagnostico.lote_apertura_cantidad_no_positiva' => [
                'The opening lot needs a quantity greater than zero: a lot of nothing is not a lot.',
                'El lote de apertura necesita una cantidad mayor que cero: un lote de nada no es un lote.',
            ],
            'domain.inventory.diagnostico.lote_apertura_valor_negativo' => [
                'The certified value of the opening lot is negative: the inventory is not worth what it is not worth.',
                'El valor certificado del lote de apertura es negativo: el inventario no vale lo que no vale.',
            ],
            'domain.inventory.transferencia_inexistente' => [
                'The transfer {transfer} does not exist.',
                'La transferencia {transfer} no existe.',
            ],
            'domain.inventory.transferencia_misma_tienda' => [
                'A transfer cannot go to the same store ({store}).',
                'Una transferencia no puede ir a la misma tienda ({store}).',
            ],
            'domain.inventory.transferencia_sin_lineas' => [
                'A transfer without lines is not a transfer.',
                'Una transferencia sin líneas no es una transferencia.',
            ],
            'domain.inventory.transferencia_estado_no_valido' => [
                'The transfer {transfer} is in the state {status}: this operation does not apply to it.',
                'La transferencia {transfer} está en el estado {status}: esta operación no le aplica.',
            ],
            'domain.inventory.transferencia_lote_inexistente' => [
                'The exit lot {lot} does not exist.',
                'El lote de salida {lot} no existe.',
            ],
            'domain.inventory.transferencia_lote_de_otro_producto' => [
                'The exit lot {lot} is not of the product {product}.',
                'El lote de salida {lot} no es del producto {product}.',
            ],
            'domain.inventory.transferencia_lote_de_otra_tienda' => [
                'The exit lot {lot} is not in the origin store {store}.',
                'El lote de salida {lot} no está en el almacén origen {store}.',
            ],
            'domain.inventory.transferencia_lote_sin_stock' => [
                'The exit lot {lot} only has {available} available.',
                'El lote de salida {lot} solo tiene {available} disponibles.',
            ],
            'domain.inventory.transferencia_producto_fuera_de_origen' => [
                'The product {product} has no record in the origin store {store}: there is no stock to move.',
                'El producto {product} no tiene ficha en el almacén origen {store}: no hay stock que mover.',
            ],
            'domain.inventory.transferencia_linea_cantidad_no_positiva' => [
                'The line of the product {product} asks for a quantity that is not positive.',
                'La línea del producto {product} pide una cantidad que no es positiva.',
            ],
            'domain.inventory.transferencia_linea_sin_producto' => [
                'A line without a product is not a line.',
                'Una línea sin producto no es una línea.',
            ],
            'domain.inventory.transferencia_linea_sin_lote' => [
                'A line without an exit lot is not a line.',
                'Una línea sin lote de salida no es una línea.',
            ],
            'domain.inventory.transferencia_cancelacion_sin_motivo' => [
                'The cancellation of a transfer needs a reason.',
                'La cancelación de una transferencia necesita un motivo.',
            ],
            'domain.inventory.transferencia_devolucion_sin_motivo' => [
                'The return of the goods to the origin needs a reason.',
                'La devolución de la mercadería al origen necesita un motivo.',
            ],
            'domain.inventory.transferencia_linea_sin_traza' => [
                'The line {line} of the transfer {transfer} has no trace of the lot it left from: there is no lot to put the stock back into.',
                'La línea {line} de la transferencia {transfer} no tiene traza del lote del que salió: no hay a qué lote reponer el stock.',
            ],
            'domain.cutover.diagnostico.catalogo_codigo_faltante' => [
                'A line of the legacy catalogue has no code: the v2 identifies by code, and a code is not invented.',
                'Una linea del catalogo del legacy no tiene codigo: el v2 lo identifica por codigo, y un codigo no se inventa.',
            ],
            'domain.cutover.diagnostico.catalogo_importe_invalido' => [
                'An amount of the legacy catalogue is not a decimal: the file is rejected as a whole.',
                'Un importe del catalogo del legacy no es un decimal: el fichero se rechaza entero.',
            ],
            'domain.cutover.diagnostico.catalogo_clasificacion_desconocida' => [
                'A product of the legacy catalogue declares a classification that the catalogue does not have.',
                'Un producto del catalogo del legacy declara una clasificacion que el catalogo no tiene.',
            ],
            'domain.purchasing.linea_descuento_mayor_que_importe' => [
                'The line of the product {product} has a discount GREATER than its amount: a purchase cannot cost less than zero.',
                'La línea del producto {product} tiene un descuento MAYOR que su importe: una compra no puede costar menos que cero.',
            ],
            'domain.purchasing.importe_compra_no_positivo' => [
                'The amount of a purchase has to be greater than zero: a purchase of zero is not a purchase.',
                'El importe de una compra tiene que ser mayor que cero: una compra de cero no es una compra.',
            ],
            'domain.purchasing.anulacion_compra_sin_motivo' => [
                'A purchase is cancelled with a REASON: a cancelled purchase with no reason is a purchase nobody knows why it was touched.',
                'Una compra se anula con un MOTIVO: una compra anulada sin motivo es una compra que nadie sabe por qué se tocó.',
            ],
            'domain.purchasing.compra_inexistente' => [
                'The purchase {purchase} does not exist.',
                'La compra {purchase} no existe.',
            ],
            'domain.purchasing.compra_ya_anulada' => [
                'The purchase {purchase} is already cancelled: it is not cancelled twice.',
                'La compra {purchase} ya está anulada: no se anula dos veces.',
            ],
            'domain.purchasing.compra_anulada_sin_mercaderia' => [
                'The purchase {purchase} is cancelled: there is no merchandise to return.',
                'La compra {purchase} está anulada: no hay mercadería que devolver.',
            ],
            'domain.purchasing.devolucion_sin_lineas' => [
                'A return to the supplier needs at least one line: there is nothing to return.',
                'Una devolución al proveedor necesita al menos una línea: no hay nada que devolver.',
            ],
            'domain.purchasing.cantidad_devuelta_no_positiva' => [
                'The returned quantity has to be greater than zero: a return of nothing is not a return.',
                'La cantidad devuelta tiene que ser mayor que cero: una devolución de nada no es una devolución.',
            ],
            'domain.purchasing.linea_de_otra_compra' => [
                'The line {line} is not of the purchase {purchase}: merchandise of someone else cannot be returned.',
                'La línea {line} no es de la compra {purchase}: no se puede devolver mercadería ajena.',
            ],
            'domain.purchasing.linea_sin_lote' => [
                'The line {line} has no lot: there is nowhere to take the merchandise that is returned.',
                'La línea {line} no tiene lote: no hay de dónde sacar la mercadería que se devuelve.',
            ],
            'domain.purchasing.linea_fuera_de_almacen' => [
                'The merchandise of the line {line} is no longer in the warehouse ({available} left): there is nothing to return to the supplier.',
                'La mercadería de la línea {line} ya no está en el almacén (quedan {available}): no hay nada que devolver al proveedor.',
            ],
            'domain.purchasing.compra_sin_lineas' => [
                'A purchase needs at least one line: a purchase without merchandise is not a purchase.',
                'Una compra necesita al menos una línea: una compra sin mercadería no es una compra.',
            ],
            'domain.purchasing.linea_sin_producto' => [
                'Every line of a purchase needs a PRODUCT.',
                'Toda línea de compra necesita un PRODUCTO.',
            ],
            'domain.purchasing.linea_cantidad_no_positiva' => [
                'The line of the product {product} asks for a quantity that is not positive: there is no merchandise to buy.',
                'La línea del producto {product} pide una cantidad no positiva: no hay mercadería que comprar.',
            ],
            'domain.purchasing.linea_precio_negativo' => [
                'The line of the product {product} has a NEGATIVE price: nothing is bought for less than zero.',
                'La línea del producto {product} tiene un precio NEGATIVO: no se compra por menos de cero.',
            ],
            'domain.purchasing.linea_descuento_negativo' => [
                'The line of the product {product} has a NEGATIVE discount: a discount never adds up.',
                'La línea del producto {product} tiene un descuento NEGATIVO: un descuento no suma.',
            ],
            'domain.purchasing.producto_fuera_de_tienda' => [
                'The product {product} has no record in the store {store}: its stock would have nowhere to live.',
                'El producto {product} no tiene ficha en la tienda {store}: su stock no tendría dónde vivir.',
            ],
            'domain.purchasing.linea_reversion_sin_lote' => [
                'The line {line} has no lot: there is no stock to reverse.',
                'La línea {line} no tiene lote: no hay stock que revertir.',
            ],
            'domain.purchasing.linea_ya_vendida' => [
                'The merchandise of the line {line} was already sold ({available} left of {received}): a purchase whose merchandise was sold is not cancelled, it is RETURNED to the supplier.',
                'La mercadería de la línea {line} ya se vendió (quedan {available} de {received}): una compra con mercadería vendida no se anula, se DEVUELVE al proveedor.',
            ],
            'domain.purchasing.proveedor_sin_nombre' => [
                'A supplier needs a NAME: a supplier with no name cannot be told apart from another.',
                'Un proveedor necesita un NOMBRE: un proveedor sin nombre no se puede distinguir de otro.',
            ],
            'domain.purchasing.proveedor_fuera_de_tienda' => [
                'The supplier {supplier} has no record in the store {store}: its purchase in that store has nowhere to leave the debt.',
                'El proveedor {supplier} no tiene ficha en la tienda {store}: su compra en esa tienda no tiene dónde dejar la deuda.',
            ],
            'domain.reports.periodo_invertido' => [
                'The period of the report is upside down: it starts on {from} and ends on {to}.',
                'El periodo del reporte va al revés: empieza el {from} y termina el {to}.',
            ],
            'domain.reports.fecha_invalida' => [
                'The date "{date}" of the report ({report}) is not a valid date in Y-m-d format.',
                'La fecha "{date}" del reporte ({report}) no es una fecha válida en formato Y-m-d.',
            ],
            'domain.sales.venta_sin_totales' => [
                'The sale {sale} has no totals: its payment status cannot be calculated.',
                'La venta {sale} no tiene totales: no se puede calcular su estado de pago.',
            ],
            'domain.sales.devolucion_sin_lineas' => [
                'A return needs at least one line: there is no merchandise to return.',
                'Una devolución necesita al menos una línea: no hay mercadería que devolver.',
            ],
            'domain.sales.venta_inexistente' => [
                'The sale {sale} does not exist.',
                'La venta {sale} no existe.',
            ],
            'domain.sales.venta_de_otra_tienda' => [
                'The sale {sale} is not of the store {store}.',
                'La venta {sale} no es de la tienda {store}.',
            ],
            'domain.sales.venta_anulada' => [
                'The sale {sale} is voided: there is no merchandise to return.',
                'La venta {sale} está anulada: no hay mercadería que devolver.',
            ],
            'domain.sales.cantidad_devuelta_no_positiva' => [
                'The returned quantity has to be greater than zero: a return of nothing is not a return.',
                'La cantidad devuelta tiene que ser mayor que cero: una devolución de nada no es una devolución.',
            ],
            'domain.sales.linea_de_otra_venta' => [
                'The line {line} is not of the sale {sale}: merchandise of someone else cannot be returned.',
                'La línea {line} no es de la venta {sale}: no se puede devolver mercadería ajena.',
            ],
            'domain.sales.linea_sin_disponible' => [
                'From the line {line} only {available} can be returned (of {sold}): merchandise that did not leave is not replenished.',
                'De la línea {line} solo se pueden devolver {available} (de {sold}): no se repone mercadería que no salió.',
            ],
            // El ALTA de una TIENDA: los motivos por los que se rechaza.
            'domain.stores.codigo_repetido' => [
                'There is already a store with the code {code}: the code is the natural key of a store.',
                'Ya existe una tienda con el código {code}: el código es la clave natural de una tienda.',
            ],
            'domain.stores.codigo_de_demostracion' => [
                'The code {code} belongs to the demonstration store: another store cannot take it.',
                'El código {code} es de la tienda de demostración: otra tienda no puede tomarlo.',
            ],
            'domain.stores.pais_sin_perfil_vigente' => [
                'The country {country} has no fiscal profile in force on {date}: the store would have no regime to charge with.',
                'El país {country} no tiene perfil fiscal vigente el {date}: la tienda no tendría con qué régimen cobrar.',
            ],
            // La SOLICITUD DE ALTA: los motivos por los que se rechaza o no se
            // puede decidir.
            'domain.enrollment.nombre_vacio' => [
                'The request has no name: a request without a name is not a request.',
                'La solicitud no tiene nombre: una solicitud sin nombre no es una solicitud.',
            ],
            'domain.enrollment.nombre_largo' => [
                'The name of the request is longer than {max} characters.',
                'El nombre de la solicitud es más largo que {max} caracteres.',
            ],
            'domain.enrollment.correo_invalido' => [
                'The address {email} is not an email address.',
                'La dirección {email} no es un correo electrónico.',
            ],
            'domain.enrollment.correo_largo' => [
                'The email address is longer than {max} characters.',
                'El correo electrónico es más largo que {max} caracteres.',
            ],
            'domain.enrollment.correo_ya_usado' => [
                'The address {email} is already in use.',
                'La dirección {email} ya está en uso.',
            ],
            'domain.enrollment.solicitud_inexistente' => [
                'The request {id} does not exist.',
                'La solicitud {id} no existe.',
            ],
            'domain.enrollment.ya_decidida' => [
                'The request {id} has already been decided.',
                'La solicitud {id} ya fue decidida.',
            ],
            'domain.enrollment.caducada' => [
                'The request {id} has expired: it no longer waits for anyone.',
                'La solicitud {id} caducó: ya no espera a nadie.',
            ],
            'domain.enrollment.sin_rol' => [
                'The request {id} cannot be approved without a role.',
                'La solicitud {id} no se puede aprobar sin rol.',
            ],
            'domain.enrollment.sin_ambito' => [
                'The request {id} cannot be approved without a scope.',
                'La solicitud {id} no se puede aprobar sin ámbito.',
            ],
            'domain.enrollment.rechazo_sin_motivo' => [
                'The rejection of the request {id} needs a reason.',
                'El rechazo de la solicitud {id} necesita un motivo.',
            ],
            // EL ACUSE de la entrega: sus fallos son de OPERADOR (la entrega
            // ocurre en segundo plano y no la ve ninguna pantalla).
            'domain.delivery.diagnostico.acuse_inexistente' => [
                'The delivery acknowledgement {delivery} does not exist.',
                'El acuse de entrega {delivery} no existe.',
            ],
            'domain.delivery.diagnostico.acuse_no_escrito' => [
                'The delivery acknowledgement of the document {document} could not be written.',
                'El acuse de entrega del documento {document} no se pudo escribir.',
            ],
            // El ALTA de una PERSONA: los motivos por los que se rechaza.
            'domain.personas.rol_no_existe' => [
                'The role {role} does not exist.',
                'El rol {role} no existe.',
            ],
            'domain.personas.tienda_no_disponible' => [
                'That store is not available to enrol a person: the stores of the business are the ones that count.',
                'Esa tienda no está disponible para dar de alta a una persona: las que cuentan son las tiendas del negocio.',
            ],
            'domain.personas.tienda_fuera_del_ambito' => [
                'The role {role} does not reach the store {store}: widen its scope in the roles screen.',
                'El rol {role} no alcanza la tienda {store}: amplía su ámbito en la pantalla de roles.',
            ],
            'domain.print.impresora_inexistente' => [
                'The printer {printer} does not exist in the catalogue.',
                'La impresora {printer} no existe en el catálogo.',
            ],
            'domain.print.impresora_codigo_duplicado' => [
                'There is already a printer with the code {code}: the code is the natural key of the printer catalogue.',
                'Ya existe una impresora con el código {code}: el código es la clave natural del catálogo de impresoras.',
            ],
            'domain.print.destino_inexistente' => [
                'The print target {target} does not exist.',
                'El destino de impresión {target} no existe.',
            ],
            'domain.print.destino_sin_impresora' => [
                'The printer {printer} does not exist in the catalogue: a target declares the printer it uses.',
                'La impresora {printer} no existe en el catálogo: un destino declara la impresora que usa.',
            ],
            'domain.print.destino_nombre_duplicado' => [
                'There is already a print target named {name} in the store {store}: the name of a target is unique per store.',
                'Ya existe un destino de impresión con el nombre {name} en la tienda {store}: el nombre del destino es único por tienda.',
            ],
            'domain.print.destino_sin_perfil' => [
                'The print target has to declare the ESC/POS profile of its printer.',
                'El destino de impresión tiene que declarar el perfil ESC/POS de su impresora.',
            ],
            'domain.print.destino_sin_ancho' => [
                'The print target has to declare the line width: without a declared width a ticket cannot be composed.',
                'El destino de impresión tiene que declarar el ancho de línea: sin ancho declarado no se puede componer un ticket.',
            ],
            'domain.print.destino_de_otra_tienda' => [
                'The print target {target} does not belong to the store {store}.',
                'El destino de impresión {target} no pertenece a la tienda {store}.',
            ],
            'domain.print.agente_inexistente' => [
                'The agent {agent} does not exist in the store {store}.',
                'El agente {agent} no existe en la tienda {store}.',
            ],
            'domain.print.agente_ya_revocado' => [
                'The agent {agent} is already revoked.',
                'El agente {agent} ya está revocado.',
            ],
            'domain.print.agente_no_revocado' => [
                'The agent {agent} is not revoked.',
                'El agente {agent} no está revocado.',
            ],
            'domain.print.trabajo_inexistente' => [
                'The print job {job} does not exist.',
                'El trabajo de impresión {job} no existe.',
            ],
            'domain.print.trabajo_no_reimprimible' => [
                'The print job {job} cannot be reprinted from {state}: only a job that already went out, printed or failed, can be reprinted.',
                'El trabajo de impresión {job} no se puede reimprimir desde {state}: solo se reimprime un trabajo ya IMPRESO o FALLIDO.',
            ],
            'domain.print.trabajo_es_z' => [
                'The print job {job} is the Z of a cash closing: a Z is reprinted from the cash day screen, and with a REASON.',
                'El trabajo de impresión {job} es el Z de un cierre de caja: un Z se reimprime desde la pantalla de la caja del día, y con un MOTIVO.',
            ],
            'domain.print.trabajo_sin_bytes' => [
                'The print job {job} has no frozen bytes: it cannot be reprinted.',
                'El trabajo de impresión {job} no tiene bytes congelados: no se puede reimprimir.',
            ],
            'domain.print.trabajo_no_reencolable' => [
                'The print job {job} cannot be requeued from {state}: only a failed job or one with an expired lease can be requeued.',
                'El trabajo de impresión {job} no se puede reencolar desde {state}: solo se reencola un trabajo fallido o con el lease caducado.',
            ],
            'domain.print.transicion_invalida' => [
                'The print job {job} cannot go from {state} to {target}: the source state must be one of {allowed}.',
                'El trabajo de impresión {job} no puede pasar de {state} a {target}: el estado de origen debe ser {allowed}.',
            ],
            'auth.register.datos_invalidos' => [
                'The data of the request is not valid: check the name and the email.',
                'Los datos de la solicitud no son validos: revisa el nombre y el correo.',
            ],
            'auth.register.enviar_solicitud' => [
                'Send the request',
                'Enviar la solicitud',
            ],
            'auth.register.pendiente_titulo' => [
                'Your request is waiting',
                'Tu solicitud esta esperando',
            ],
            'auth.register.pendiente_texto' => [
                'An administrator has to give you a role, the stores where you work and your credentials. You will be able to enter when that is done.',
                'Un administrador tiene que darte un rol, las tiendas donde trabajas y tus credenciales. Podras entrar cuando eso este hecho.',
            ],
            // ---------------------------------------------------------------
            // `mail.*`: el CORREO TRANSACCIONAL. El copy de los correos que
            // MANDA el servidor, que no lo ve ninguna pantalla y por eso
            // viaja en su propia area (el navegador no lo pide nunca).
            //
            // Y EL AVISO DEL ALTA: le dice a quien pidio el alta que su
            // solicitud esta registrada y ESPERA. No dice que la persona ya
            // puede entrar (el que aprueba es el administrador) ni lleva
            // ninguna contrasena (la pone el administrador al aprobar).
            // ---------------------------------------------------------------
            'mail.enrollment.asunto' => [
                'Your enrollment request is registered',
                'Tu solicitud de alta está registrada',
            ],
            'mail.enrollment.saludo' => [
                'Hello {name}:',
                'Hola {name}:',
            ],
            'mail.enrollment.cuerpo' => [
                'We have registered your enrollment request. It is waiting for an administrator to approve it. When it is approved, that administrator will give you your role, the stores where you will work and your credentials; until then you cannot sign in.',
                'Hemos registrado tu solicitud de alta. Está esperando a que un administrador la apruebe. Cuando la apruebe, ese administrador te dará tu rol, las tiendas donde vas a trabajar y tus credenciales; hasta entonces no puedes entrar.',
            ],
            'mail.enrollment.firma' => [
                'The team',
                'El equipo',
            ],
            // ---------------------------------------------------------------
            // `mail.enrollment_expiry.*`: el AVISO DE LA CADUCIDAD. Le dice a
            // quien pidio el alta que su solicitud CADUCO.
            //
            // Y LA CADUCIDAD NO ES UN RECHAZO: lo dice asi, sin la palabra
            // "rechazo" en ninguna parte. La cerro el TIEMPO, no una persona,
            // y el aviso lo cuenta.
            //
            // Y DICE QUE PUEDE VOLVER A PEDIRLO: porque el dominio libera el
            // correo cuando la solicitud se decide, y sin esa regla el aviso
            // prometeria algo que no podria cumplir.
            //
            // Y NO REVELA NADA: no dice si ese correo ya existia en el
            // sistema. El aviso habla de la solicitud, no del sistema.
            // ---------------------------------------------------------------
            'mail.enrollment_expiry.asunto' => [
                'Your enrollment request has expired',
                'Tu solicitud de alta ha caducado',
            ],
            'mail.enrollment_expiry.saludo' => [
                'Hello {name}:',
                'Hola {name}:',
            ],
            'mail.enrollment_expiry.cuerpo' => [
                'Your enrollment request has expired: it waited thirty days for an administrator to decide it and nobody attended it, so the time closed it and it was nobody\'s decision. If you still want to enter the system, you can send the request again.',
                'Tu solicitud de alta ha caducado: esperaba treinta días a que un administrador la decidiera y nadie la atendió, así que la cerró el tiempo y no fue decisión de nadie. Si todavía quieres entrar en el sistema, puedes volver a enviar la solicitud.',
            ],
            'mail.enrollment_expiry.firma' => [
                'The team',
                'El equipo',
            ],
        ];
    }
}
