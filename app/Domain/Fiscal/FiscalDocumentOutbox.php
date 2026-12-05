<?php

namespace App\Domain\Fiscal;

use App\Domain\Exceptions\DomainErrorCode;
use App\Domain\Exceptions\DomainException;
use Illuminate\Database\Connection;

/**
 * El OUTBOX de la emision fiscal: el BORRADOR del comprobante.
 *
 * REGLA que fija esta clase: *una venta cobrada NO puede quedarse sin
 * comprobante y sin trabajo pendiente*.
 *
 * EL HUECO QUE CIERRA (F3-09): la emision fiscal (T2) ocurre FUERA de la
 * transaccion de la venta (T1), porque la llamada al actor intermedio es I/O
 * externo y no puede vivir dentro de un bloqueo de fila. Si el proceso MUERE
 * entre el commit de T1 y la emision, la venta queda cobrada, sin documento
 * emitido y sin nada que recuerde que hay que emitirla: el reintento era
 * MANUAL, y un reintento manual no ocurre el dia que se cierra el mes.
 *
 * Y EL OUTBOX NO ES UNA TABLA NUEVA: es el PROPIO documento fiscal en
 * borrador (`fiscal_documents.status = 'draft'`). Un documento en borrador
 * es exactamente "una venta que espera su comprobante", y su cabecera ya
 * lleva el identificador de la RESERVA (`reservation_id`): el reproductor
 * REUTILIZA esa reserva y no reserva un numero nuevo. Una segunda tabla para
 * lo mismo seria una segunda verdad, y las dos truths divergen.
 *
 * EL MENSAJE SE ESCRIBE DENTRO DE LA TRANSACCION DE LA VENTA: si la venta se
 * revierte, el mensaje se va con ella. Y se escribe CON la reserva ya hecha:
 * el mensaje lleva su identificador, y el numero del documento es el que se
 * reservo, no uno nuevo.
 *
 * Y EL BORRADOR LO COMPLETA T2: el emisor le anade el desglose de impuestos
 * y las partes (emisor y receptor), y lo consolida. El reintento vuelve a
 * empezar por ahi, y las dos escrituras son idempotentes.
 *
 * Y CON EL INTERRUPTOR APAGADO NO HAY BORRADOR: una emision que no ocurre no
 * deja trabajo pendiente, y una venta que no espera ningun comprobante no
 * ensucia el libro de documentos con borradores que nadie va a emitir.
 *
 * Y SUS FRASES SON COPY DE PANTALLA: las ve el CAJERO en el mostrador (el
 * cobro abre el borrador del comprobante), y por eso salen del CATALOGO y no
 * del codigo. El CRITERIO es el de QUIEN LEE EL TEXTO: una frase que una
 * persona puede leer en una pantalla es copy; una frase que solo ve el
 * operador en la consola o en el log es un diagnostico (y vive en el `detail`
 * del codigo).
 *
 * @frases copy
 */
final readonly class FiscalDocumentOutbox
{
    public function __construct(
        private Connection $connection,
        private PublicReceiptToken $tokens,
    ) {}

    /**
     * Abre el BORRADOR del comprobante de la venta: el MENSAJE del outbox.
     *
     * Y ENLAZA la venta con su documento: los dos en la misma transaccion de
     * la venta, porque el mensaje y la venta son un solo hecho.
     *
     * @param  int  $saleId  La venta que espera su comprobante.
     * @param  int  $reservationId  La reserva del numero de DOCUMENTO.
     * @return int El identificador del documento en borrador.
     *
     * @throws DomainException Cuando la venta, la reserva, la serie, el
     *                         perfil o los totales no existen.
     */
    public function open(int $saleId, int $reservationId): int
    {
        $sale = $this->connection->table('sales')->where('id', $saleId)->first();

        if ($sale === null) {
            throw new DomainException(DomainErrorCode::FISCAL_BORRADOR_VENTA_INEXISTENTE, ['sale' => $saleId]);
        }

        $reservation = $this->connection->table('fiscal_document_reservations')
            ->where('id', $reservationId)
            ->first();

        if ($reservation === null) {
            throw new DomainException(DomainErrorCode::FISCAL_BORRADOR_RESERVA_INEXISTENTE, ['reservation' => $reservationId]);
        }

        $series = $this->connection->table('fiscal_series')
            ->where('id', $reservation->series_id)
            ->first();

        if ($series === null) {
            throw new DomainException(DomainErrorCode::FISCAL_BORRADOR_SERIE_INEXISTENTE, ['series' => (int) $reservation->series_id]);
        }

        $profile = $this->connection->table('fiscal_profiles')
            ->where('id', $series->fiscal_profile_id)
            ->first();

        if ($profile === null) {
            throw new DomainException(DomainErrorCode::FISCAL_BORRADOR_PERFIL_INEXISTENTE, ['profile' => (int) $series->fiscal_profile_id]);
        }

        // Los TOTALES del comprobante son los de la VENTA, leidos de donde
        // los escribe T1: una segunda aritmetica seria una segunda verdad.
        $totals = $this->connection->table('sale_totals')->where('sale_id', $saleId)->first();

        if ($totals === null) {
            throw new DomainException(DomainErrorCode::FISCAL_BORRADOR_VENTA_SIN_TOTALES, ['sale' => $saleId]);
        }

        $documentId = (int) $this->connection->table('fiscal_documents')->insertGetId([
            'fiscal_profile_id' => (int) $series->fiscal_profile_id,
            'store_id' => (int) $sale->store_id,
            // El CANAL lo resuelve T2, cuando ya se sabe que venta se emite:
            // aqui no se fija ninguno.
            'provider_id' => null,
            'series_id' => (int) $reservation->series_id,
            // El numero RESERVADO, no uno nuevo: el reintento no quema
            // numeros.
            'number' => (int) $reservation->number,
            // El mensaje LLEVA la reserva: el reproductor la reutiliza.
            'reservation_id' => (int) $reservation->id,
            'document_type' => 'invoice',
            'status' => 'draft',
            'customer_id' => $sale->customer_id === null ? null : (int) $sale->customer_id,
            'currency_id' => $profile->default_currency_id === null ? null : (int) $profile->default_currency_id,
            'subtotal' => (string) $totals->sub_total,
            'tax_total' => (string) $totals->tax_total,
            'total_amount' => (string) $totals->grand_total,
            'issue_date' => (string) $sale->sale_date,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Y la venta apunta a su comprobante: el enlace y el mensaje van
        // juntos, o no va ninguno.
        $this->connection->table('sales')->where('id', $saleId)->update([
            'fiscal_document_id' => $documentId,
            'updated_at' => now(),
        ]);

        // Y EL TOKEN PUBLICO se acuña CON el borrador, en la misma
        // transaccion: es la puerta por la que el cliente consulta su
        // comprobante y lo que codifica el QR del papel. El papel se encola
        // DESPUES de la emision, asi que el token tiene que existir desde que
        // el borrador existe: un token acuñado al final podria no coincidir
        // con el que va impreso.
        $this->tokens->ensure($documentId);

        return $documentId;
    }
}
