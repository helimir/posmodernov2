<?php

namespace App\Domain\Quotation;

/**
 * La COTIZACION en HTML: el PAPEL que sale de la tienda.
 *
 * REGLA que fija esta clase: *el papel dice lo mismo que la pantalla*. Cada
 * fila sale del MODELO (`QuotationTemplate`), que a su vez sale de la
 * cotizacion y del desglose del motor: no hay una segunda aritmetica.
 *
 * CADA FILA lleva su `data-field`: el nombre del dato que enseña. No es
 * decoracion: es el contrato que permite comprobar que el papel dice su
 * numero, su cliente, su fecha de validez, sus lineas y sus totales, sin
 * tener que leer el papel entero.
 *
 * Y LA TIPOGRAFIA la pone la vista (el CSS de la impresora termica), no el
 * render: aqui solo se compone el contenido.
 */
final class QuotationRenderer
{
    public function render(QuotationTemplate $cotizacion): string
    {
        $html = '<section class="quotation">';

        $html .= '<h1 class="quotation__denomination">Quotation</h1>';

        $html .= '<table class="quotation__rows"><tbody>';

        // La IDENTIDAD del documento: su numero (el que ve el cliente) y su
        // fecha.
        $html .= $this->seccion('Quotation');
        $html .= $this->fila('reference_no', 'Number', $cotizacion->referenceNo);
        $html .= $this->fila('business_date', 'Date', $cotizacion->businessDate);
        $html .= $this->fila('valid_until', 'Valid until', $cotizacion->validUntil);

        // El ESTADO: una oferta cerrada se dice, y una caducada tambien.
        $html .= $this->fila('status', 'Status', $this->estado($cotizacion));

        // El DESTINATARIO: la cotizacion es un documento PARA el cliente.
        $html .= $this->seccion('Customer');
        $html .= $this->fila('customer', 'Customer', $cotizacion->customerName);

        if ($cotizacion->customerTaxId !== null && $cotizacion->customerTaxId !== '') {
            $html .= $this->fila('customer_tax_id', 'Tax id', $cotizacion->customerTaxId);
        }

        $html .= $this->fila('store', 'Store', $cotizacion->storeName);

        // LAS LINEAS: lo que se ofrecio, con su PRECIO COTIZADO.
        if ($cotizacion->lines !== []) {
            $html .= $this->seccion('Lines');

            foreach ($cotizacion->lines as $indice => $linea) {
                $html .= '<tr class="quotation__row quotation__row--line" data-field="line_'.$indice.'">'
                    .'<td class="quotation__cell quotation__cell--name">'.$this->escape($linea['name']).'</td>'
                    .'<td class="quotation__cell quotation__cell--number">'.$this->escape($linea['quantity']).'</td>'
                    .'<td class="quotation__cell quotation__cell--number">'.$this->escape($linea['unit_price']).'</td>'
                    .'<td class="quotation__cell quotation__cell--number">'.$this->escape($linea['line_total']).'</td>'
                    .'</tr>';
            }
        }

        // LOS TOTALES: los del motor.
        $html .= $this->seccion('Totals');
        $html .= $this->fila('subtotal', 'Subtotal', $cotizacion->subtotal);
        $html .= $this->fila('tax_total', 'Tax', $cotizacion->taxTotal);
        $html .= $this->fila('grand_total', 'Total', $cotizacion->grandTotal.' '.$cotizacion->currencyCode, true);

        // Y LA NOTA del cajero, si la hay.
        if ($cotizacion->notes !== null && $cotizacion->notes !== '') {
            $html .= $this->seccion('Notes');
            $html .= $this->fila('notes', 'Note', $cotizacion->notes);
        }

        $html .= '</tbody></table>';

        // Y EL AVISO DE LA CADUCIDAD: el cliente tiene que saber que la
        // oferta ya no vale, y el papel es donde lo lee.
        if ($cotizacion->expired) {
            $html .= '<p class="quotation__warning" data-field="expired">'
                .'This quotation expired on '.$this->escape($cotizacion->validUntil).'.'
                .'</p>';
        }

        // Y LA CANCELACION, con su motivo: una oferta cerrada se dice por que.
        if ($cotizacion->cancelReason !== null) {
            $html .= '<p class="quotation__warning" data-field="cancel_reason">'
                .'Cancelled: '.$this->escape($cotizacion->cancelReason)
                .'</p>';
        }

        return $html.'</section>';
    }

    /**
     * El ESTADO del documento, en el papel.
     *
     * Y LA CADUCIDAD SE DICE CON EL ESTADO: una oferta caducada no esta
     * cancelada, y un papel que las mezclara seria un papel que miente.
     */
    private function estado(QuotationTemplate $cotizacion): string
    {
        $estado = match ($cotizacion->status) {
            QuotationStatus::Accepted->value => 'Accepted',
            QuotationStatus::Cancelled->value => 'Cancelled',
            default => 'Issued',
        };

        if ($cotizacion->expired && $cotizacion->status === QuotationStatus::Issued->value) {
            return 'Expired';
        }

        return $estado;
    }

    /**
     * El CABECERO de una seccion del documento.
     */
    private function seccion(string $titulo): string
    {
        return '<tr class="quotation__section"><td class="quotation__cell" colspan="4">'.$this->escape($titulo).'</td></tr>';
    }

    /**
     * Una FILA del documento: la etiqueta y el dato.
     *
     * @param  bool  $destacado  La fila se destaca (el total).
     */
    private function fila(string $campo, string $etiqueta, string $valor, bool $destacado = false): string
    {
        $clase = $destacado ? 'quotation__row quotation__row--strong' : 'quotation__row';

        return '<tr class="'.$clase.'" data-field="'.$this->escape($campo).'">'
            .'<td class="quotation__cell quotation__cell--label">'.$this->escape($etiqueta).'</td>'
            .'<td class="quotation__cell quotation__cell--value" colspan="3">'.$this->escape($valor).'</td>'
            .'</tr>';
    }

    private function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
