import { type Translate } from '@/lib/i18n';

/**
 * The vocabulary of the PRINTING, as the screens see it.
 *
 * The CONTRACT is the same in every screen that talks about printing (the
 * till, the cash day and the print queue): the state of a ticket, the state
 * of a print job and the reasons why a ticket was not queued.
 *
 * The vocabulary is the DOMAIN's, not the interface's: the screen does not
 * invent a state of its own, it translates the one it receives.
 *
 * Y EL TEXTO sale del CATALOGO: los estados son codigos del dominio, y el
 * texto que se ensena es DATO (la tabla `language_translations`).
 */

/**
 * The STATE of a TICKET: the answer of the checkout.
 *
 *  - `queued`: the ticket was queued. It carries the job id.
 *  - `not_queued`: the ticket was not queued. It carries the reason.
 */
export interface PrintQueueStatus {
    status: 'queued' | 'not_queued';
    job_id: number | null;
    reason: string | null;
    message: string | null;
}

/**
 * The REASONS why a ticket was not queued.
 *
 * The set is CLOSED: the domain declares it, and the screen translates
 * exactly these. A reason the screen does not know is a raw code in the
 * face of the cashier.
 *
 * Y EL CONJUNTO DE LA PANTALLA ES EL DEL DOMINIO: los seis motivos de
 * `PrintQueueOutcome` (`auto_print_disabled`, `no_destination`,
 * `ambiguous_destination`, `no_document`, `document_not_issued`,
 * `dispatch_failed`) y ni uno mas. Un motivo mas aqui seria un motivo que
 * el dominio no emite: codigo muerto que ensena un texto que no puede
 * ocurrir (`not_issued` es de la ENTREGA del comprobante, no de la
 * impresion).
 */
export type PrintNotQueuedReason =
    | 'auto_print_disabled'
    | 'no_destination'
    | 'ambiguous_destination'
    | 'no_document'
    | 'document_not_issued'
    | 'dispatch_failed';

/**
 * The LABEL of a state of ticket, in the language of the interface.
 */
export function printLabel(status: string, t: Translate): string {
    switch (status) {
        case 'queued':
            return t('common.print.queued');
        case 'not_queued':
            return t('common.print.not_queued');
        default:
            return status;
    }
}

/**
 * The COLOR of a state of ticket: a ticket that did not go out is red.
 */
export function printVariant(status: string): 'default' | 'secondary' | 'destructive' | 'outline' {
    switch (status) {
        case 'queued':
            return 'default';
        case 'not_queued':
            return 'destructive';
        default:
            return 'outline';
    }
}

/**
 * The LABEL of a reason, in the language of the interface.
 *
 * The reason says WHY the ticket did not go out, and the cashier needs to
 * know it before the client walks away.
 */
export function printReasonLabel(reason: string | null, t: Translate): string | null {
    switch (reason) {
        case 'auto_print_disabled':
            return t('common.print.reason.auto_print_disabled');
        case 'no_destination':
            return t('common.print.reason.no_destination');
        case 'ambiguous_destination':
            return t('common.print.reason.ambiguous_destination');
        case 'no_document':
            return t('common.print.reason.no_document');
        case 'document_not_issued':
            return t('common.print.reason.document_not_issued');
        case 'dispatch_failed':
            return t('common.print.reason.dispatch_failed');
        default:
            return null;
    }
}

/**
 * The STATE of a PRINT JOB, as the state machine writes it.
 */
export type PrintJobStatus = 'queued' | 'claimed' | 'printing' | 'printed' | 'failed' | 'cancelled';

/**
 * The LABEL of the state of a print job.
 */
export function printJobLabel(status: string, t: Translate): string {
    switch (status) {
        case 'queued':
            return t('common.print.queued');
        case 'claimed':
            return t('common.print.job.claimed');
        case 'printing':
            return t('common.print.job.printing');
        case 'printed':
            return t('common.print.job.printed');
        case 'failed':
            return t('common.print.job.failed');
        case 'cancelled':
            return t('common.print.job.cancelled');
        default:
            return status;
    }
}

/**
 * The COLOR of the state of a print job: a failure is red, the rest is
 * quiet.
 */
export function printJobVariant(status: string): 'default' | 'secondary' | 'destructive' | 'outline' {
    if (status === 'failed') {
        return 'destructive';
    }

    if (status === 'printed') {
        return 'default';
    }

    return 'secondary';
}
