<?php

namespace App\Print;

use App\Domain\Quotation\QuotationTemplate;

/**
 * El PUENTE entre el modelo de la cotizacion y el modelo del ticket.
 *
 * REGLA que fija esta clase: *la cotizacion de la impresora lleva el MISMO
 * contenido que la cotizacion de la pantalla*. Es el mismo puente que
 * `ReceiptPrintPayload` es para el comprobante fiscal y que
 * `CashClosePrintPayload` es para el Z: un MODELO (`QuotationTemplate`) y dos
 * renderizadores (el HTML del papel y el ESC/POS de la impresora).
 *
 * Y NO HAY QR: la cotizacion no es un comprobante fiscal, no tiene consulta
 * publica y no lleva codigo. Lo que lleva es su NUMERO, que es lo que el
 * cliente usa para pedirla.
 */
final class QuotationPrintPayload
{
    /**
     * La DENOMINACION del documento, en el papel y en la impresora.
     */
    public const DENOMINACION = 'QUOTATION';

    /**
     * El TICKET de la cotizacion.
     */
    public static function fromTemplate(QuotationTemplate $cotizacion): PrintPayload
    {
        $lineas = [];

        // 1. La IDENTIDAD: el numero que ve el cliente, y la fecha.
        $lineas[] = ['text' => self::DENOMINACION, 'style' => 'bold'];
        $lineas[] = ['text' => 'Nº '.$cotizacion->referenceNo, 'style' => 'bold'];
        $lineas[] = ['text' => 'Date: '.$cotizacion->businessDate];
        $lineas[] = ['text' => 'Valid until: '.$cotizacion->validUntil];

        // 2. EL ESTADO: una oferta cerrada se dice.
        $lineas[] = ['text' => 'Status: '.self::estado($cotizacion)];

        // 3. El DESTINATARIO: la cotizacion es un documento PARA el cliente.
        $lineas[] = ['text' => 'Customer: '.$cotizacion->customerName];

        if ($cotizacion->customerTaxId !== null && $cotizacion->customerTaxId !== '') {
            $lineas[] = ['text' => 'Tax id: '.$cotizacion->customerTaxId];
        }

        $lineas[] = ['text' => 'Store: '.$cotizacion->storeName];

        // 4. LAS LINEAS, con el precio COTIZADO.
        foreach ($cotizacion->lines as $linea) {
            $lineas[] = ['text' => $linea['name']
                .' x '.$linea['quantity']
                .' '.$linea['unit_price']
                .' = '.$linea['line_total']];
        }

        // 5. LOS TOTALES: los del motor.
        $lineas[] = ['text' => ''];
        $lineas[] = ['text' => 'Subtotal: '.$cotizacion->subtotal];
        $lineas[] = ['text' => 'Tax: '.$cotizacion->taxTotal];
        $lineas[] = ['text' => 'Total: '.$cotizacion->grandTotal.' '.$cotizacion->currencyCode, 'style' => 'bold'];

        // 6. Y LA NOTA del cajero, si la hay.
        if ($cotizacion->notes !== null && $cotizacion->notes !== '') {
            $lineas[] = ['text' => 'Note: '.$cotizacion->notes];
        }

        // 7. Y EL AVISO de la caducidad o de la cancelacion: el papel va a
        //    LEERSE, y un papel que no dice que la oferta ya no vale es un
        //    papel que engaña.
        if ($cotizacion->expired) {
            $lineas[] = ['text' => 'This quotation expired on '.$cotizacion->validUntil.'.'];
        }

        if ($cotizacion->cancelReason !== null) {
            $lineas[] = ['text' => 'Cancelled: '.$cotizacion->cancelReason];
        }

        return new PrintPayload(
            lines: $lineas,
            // La cotizacion NO lleva QR: no es un comprobante fiscal y no
            // tiene consulta publica.
            qrContent: null,
            title: self::DENOMINACION,
        );
    }

    /**
     * El ESTADO del documento, en el ticket.
     */
    private static function estado(QuotationTemplate $cotizacion): string
    {
        if ($cotizacion->expired && $cotizacion->status === 'issued') {
            return 'Expired';
        }

        return match ($cotizacion->status) {
            'accepted' => 'Accepted',
            'cancelled' => 'Cancelled',
            default => 'Issued',
        };
    }
}
