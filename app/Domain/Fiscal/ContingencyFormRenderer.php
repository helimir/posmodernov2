<?php

namespace App\Domain\Fiscal;

/**
 * Render del talonario de contingencia a HTML.
 *
 * Consume el MISMO modelo de plantilla que el comprobante y el Z: el dominio
 * decide QUE se imprime (los datos del talonario y los tokens del perfil) y
 * el renderer decide COMO.
 *
 * Y LO QUE ESTE PAPEL ES, Y POR QUE:
 *
 *  - NO es el comprobante fiscal: el comprobante es el documento digital, y
 *    el papel de contingencia NO lo sustituye. Este papel es la DECLARACION
 *    del talonario: que talonario es, por que se abrio, que rango traia y
 *    que documentos fisicos se emitieron en el.
 *  - NO lleva importes: el talonario es un papel en blanco que la imprenta
 *    entrega numerado, y los importes van escritos a mano en cada documento
 *    fisico. Por eso aqui no hay un solo decimal.
 *  - LLEVA LA DESIGNACION del documento cuando el perfil la declara: la
 *    palabra que precede al numero en el papel, y el numero completo es el
 *    que el talonario trae.
 */
final class ContingencyFormRenderer
{
    public function render(ContingencyFormTemplate $template): string
    {
        $html = '<section class="contingency-form">';

        $html .= '<h1 class="contingency-form__denomination">Contingency form</h1>';

        // La TIENDA y el REGIMEN: de quien es el papel y bajo que regimen.
        $html .= '<p class="contingency-form__store">'.$this->escape($template->storeName).'</p>';
        $html .= '<p class="contingency-form__profile">'
            .$this->escape($template->profileCode).' &middot; '.$this->escape($template->profileName)
            .'</p>';

        // LA CAUSA: por que se abrio el talonario.
        $html .= '<p class="contingency-form__cause">'
            .'<span class="contingency-form__label">Cause</span> '
            .$this->escape($template->causeLabel)
            .'</p>';

        // EL RANGO QUE TRAE el talonario: el control y el documento.
        $html .= '<p class="contingency-form__range">'
            .'<span class="contingency-form__label">Control range</span> '
            .$this->escape((string) $template->controlFrom)
            .' &ndash; '.$this->escape((string) $template->controlTo)
            .'</p>';

        $html .= '<p class="contingency-form__range">'
            .'<span class="contingency-form__label">Document range</span> '
            .$this->escape($this->designatedRange(
                $template->documentDesignation,
                $template->documentFrom,
                $template->documentTo,
            ))
            .'</p>';

        // LA FECHA en que se abrio el talonario, con el formato que DECLARA
        // el pais de la tienda.
        $html .= '<p class="contingency-form__issued">'
            .'<span class="contingency-form__label">Opened</span> '
            .$this->escape($template->formats->date($template->issuedAt))
            .'</p>';

        // EL ESTADO del talonario: donde esta en su ciclo.
        $html .= '<p class="contingency-form__status">'
            .'<span class="contingency-form__label">State</span> '
            .$this->escape($template->status())
            .'</p>';

        // LOS DOCUMENTOS FISICOS USADOS: el contenido de la conciliacion.
        $html .= $this->usedRange($template);

        // Y LAS FECHAS del ciclo: el registro y la remision.
        if ($template->registeredAt !== null) {
            $html .= '<p class="contingency-form__registered">'
                .'<span class="contingency-form__label">Physical documents registered</span> '
                .$this->escape($template->formats->date($template->registeredAt))
                .'</p>';
        }

        if ($template->pdfRemittedAt !== null) {
            $html .= '<p class="contingency-form__remitted">'
                .'<span class="contingency-form__label">PDFs remitted</span> '
                .$this->escape($template->formats->date($template->pdfRemittedAt))
                .'</p>';
        }

        // LA EVIDENCIA que el sistema vio al abrirlo: las emisiones que el
        // canal electronico no pudo hacer. No es el veredicto (eso lo da el
        // auditor), es el hecho comprobable.
        if ($template->failedIssuancesAtOpen !== null) {
            $html .= '<p class="contingency-form__evidence">'
                .'<span class="contingency-form__label">Failed issuances seen when it was opened</span> '
                .$this->escape((string) $template->failedIssuancesAtOpen)
                .'</p>';
        }

        return $html.'</section>';
    }

    /**
     * EL RANGO USADO: los documentos fisicos que se emitieron en el talonario.
     *
     * Y SI NO HAY RANGO USADO, no se escribe la fila: un papel sin registro
     * no dice que se uso nada, y decir "0" seria inventar un dato.
     */
    private function usedRange(ContingencyFormTemplate $template): string
    {
        if ($template->usedDocumentFrom === null || $template->usedDocumentTo === null) {
            return '';
        }

        $html = '<p class="contingency-form__used">'
            .'<span class="contingency-form__label">Documents used</span> '
            .$this->escape($this->designatedRange(
                $template->documentDesignation,
                $template->usedDocumentFrom,
                $template->usedDocumentTo,
            ))
            .'</p>';

        if ($template->usedControlFrom !== null && $template->usedControlTo !== null) {
            $html .= '<p class="contingency-form__used">'
                .'<span class="contingency-form__label">Control numbers used</span> '
                .$this->escape((string) $template->usedControlFrom)
                .' &ndash; '.$this->escape((string) $template->usedControlTo)
                .'</p>';
        }

        return $html;
    }

    /**
     * El rango de documentos CON su designacion.
     *
     * La designacion la DECLARA el perfil: es un literal de la providencia, y
     * un literal en el codigo seria un fork por pais. Sin designacion
     * declarada, el rango va solo con sus numeros.
     */
    private function designatedRange(?string $designation, int $from, int $to): string
    {
        $rango = (string) $from.' &ndash; '.(string) $to;

        if ($designation === null || trim($designation) === '') {
            return $rango;
        }

        return $this->escape(trim($designation)).' '.$rango;
    }

    private function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
