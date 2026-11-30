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
        ];
    }
}
