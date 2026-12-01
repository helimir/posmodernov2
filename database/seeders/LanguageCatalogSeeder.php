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
     * @return array<string, string>
     */
    private function idiomas(): array
    {
        return [
            'en' => 'English',
            'es' => 'Español',
        ];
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
            'user.rol_no_existe' => [
                'The role {role} does not exist.',
                'El rol {role} no existe.',
            ],
            'user.no_te_quitas_tu_superusuario' => [
                'You cannot take away your own superuser role: without it nobody can assign it again or administer the users.',
                'No puedes quitarte tu propio rol de superusuario: sin él no se puede volver a asignar ni administrar a los usuarios.',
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
            'common.optional' => ['Optional', 'Opcional'],
            'common.origin' => ['Origin', 'Origen'],
            'common.page' => ['Page', 'Página'],
            'common.paid_from' => ['Paid from', 'Pagado desde'],
            'common.paper_contingency' => ['Paper contingency', 'Contingencia de papel'],
            'common.password' => ['Password', 'Contraseña'],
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
            'common.transport' => ['Transport', 'Transporte'],
            'common.unit' => ['Unit', 'Unidad'],
            'common.unit_price' => ['Unit price', 'Precio unitario'],
            'common.users' => ['Users', 'Usuarios'],
            'common.value' => ['Value', 'Valor'],
            'common.valued_inventory' => ['Valued inventory', 'Inventario valuado'],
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
            'fiscal.contingency.paper_of' => ['The paper of', 'El papel de'],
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
            'reports.customer_aging.open_charges' => ['Open charges', 'Cargos abiertos'],
            'reports.period_z.note' => ['These days had the till open and were never closed: they are not in this report.', 'Estos días tuvieron la caja abierta y nunca se cerraron: no están en este reporte.'],
            'reports.profit_and_loss.empty' => ['There are no movements in this period.', 'No hay movimientos en este período.'],
            'reports.profit_and_loss.expense' => ['Expense', 'Gasto'],
            'reports.profit_and_loss.income' => ['Income', 'Ingreso'],
            'reports.sales_cashiers.empty' => ['There are no sales in this period.', 'No hay ventas en este período.'],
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
        ];
    }
}
