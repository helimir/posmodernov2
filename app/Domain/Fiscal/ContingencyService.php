<?php

namespace App\Domain\Fiscal;

use App\Domain\Exceptions\DomainErrorCode;
use App\Domain\Exceptions\DomainException;
use App\Domain\Fiscal\Enums\ContingencyCause;
use DateTimeImmutable;
use Illuminate\Database\Connection;
use Illuminate\Support\Carbon;

/**
 * Contingencia en papel: un mecanismo CONCILIADO, no un documento mas.
 *
 * El papel se usa SOLO por contingencia, ante una causa tasada, y se mantiene
 * en el establecimiento. NO compite con el documento digital: al abrir un
 * talonario no se emite ningun documento fiscal ni se consume ningun
 * correlativo (el papel no es un documento paralelo).
 *
 * Al cesar la contingencia, los documentos fisicos se REGISTRAN y se remiten
 * en PDF **al dia siguiente**. Ese plazo es la conciliacion: el papel queda
 * trazado y el sistema digital conserva la verdad.
 *
 * REGLA que fija esta clase: *la contingencia se abre POR UNA CAUSA, y el
 * papel se NUMERA DECLARANDO el rango que trae*.
 *
 *  - LA CAUSA es el conjunto CERRADO de las ocho causales tasadas
 *    (`ContingencyCause`): el papel esta reservado, unica y exclusivamente, a
 *    la contingencia, y la causa es lo que dice que la hubo.
 *  - EL RANGO NO SE RESERVA: se DECLARA. El talonario viene de la imprenta
 *    con sus numeros puestos (art. 27), y el sistema lo REGISTRA: el papel no
 *    se reescribe por cada venta, y el sistema no reparte sus numeros. Por eso
 *    aqui no hay ningun `UPDATE ... RETURNING`: lo que se declara no se
 *    consume.
 *  - LA CONCILIACION ES A D+1, y la remision es UN HECHO: un papel remitido
 *    dos veces es un papel remitido dos veces, y la segunda remision no se
 *    deshace.
 *
 * Y SUS FRASES SON COPY DE PANTALLA: las ve el ADMINISTRADOR en la pantalla
 * de la contingencia (abrir el talonario, registrar el papel usado, remitir
 * sus PDF), y por eso salen del CATALOGO y no del codigo. El CRITERIO es el
 * de QUIEN LEE EL TEXTO: una frase que una persona puede leer en una
 * pantalla es copy; una frase que solo ve el operador en la consola o en el
 * log es un diagnostico (y vive en el `detail` del codigo).
 *
 * @frases copy
 */
final class ContingencyService
{
    public function __construct(private readonly Connection $connection) {}

    /**
     * Abre un talonario de contingencia.
     *
     * @param  int  $controlFrom  Primer Numero de Control del talonario.
     * @param  int  $controlTo  Ultimo Numero de Control del talonario.
     * @param  int  $documentFrom  Primer correlativo del talonario.
     * @param  int  $documentTo  Ultimo correlativo del talonario.
     */
    public function open(
        int $storeId,
        int $fiscalProfileId,
        ContingencyCause $cause,
        int $controlFrom,
        int $controlTo,
        int $documentFrom,
        int $documentTo,
        DateTimeImmutable $issuedAt,
    ): int {
        $this->exigeRangoCoherente($controlFrom, $controlTo, $documentFrom, $documentTo);

        $this->exigeRangoLibre($storeId, $controlFrom, $controlTo, $documentFrom, $documentTo);

        return $this->connection->table('fiscal_contingency_forms')->insertGetId([
            'store_id' => $storeId,
            'fiscal_profile_id' => $fiscalProfileId,
            // LA CAUSA: por que se abre el talonario. El sistema no la
            // deduce: la declara quien esta en el mostrador, porque un corte
            // de luz no lo puede probar ningun programa.
            'cause' => $cause->value,
            'control_from' => $controlFrom,
            'control_to' => $controlTo,
            'document_from' => $documentFrom,
            'document_to' => $documentTo,
            // LA EVIDENCIA que el sistema VE: las ventas que el canal
            // electronico no pudo emitir. No es el veredicto (eso lo da el
            // auditor), es el hecho comprobable.
            'failed_issuances_at_open' => $this->failedIssuances($storeId),
            'issued_at' => $issuedAt,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * Registra los documentos fisicos usados durante la contingencia.
     *
     * @param  int  $documentFrom  Primer documento fisico usado.
     * @param  int  $documentTo  Ultimo documento fisico usado.
     * @param  int  $controlFrom  Primer Numero de Control usado.
     * @param  int  $controlTo  Ultimo Numero de Control usado.
     */
    public function register(
        int $formId,
        DateTimeImmutable $registeredAt,
        int $documentFrom,
        int $documentTo,
        int $controlFrom,
        int $controlTo,
    ): void {
        $form = $this->form($formId);

        if ($form->registered_at !== null) {
            throw new DomainException(DomainErrorCode::FISCAL_CONTINGENCIA_YA_REGISTRADO, ['form' => $formId]);
        }

        $this->exigeRangoUsadoDentroDelTalonario($form, $documentFrom, $documentTo, $controlFrom, $controlTo);

        $this->connection->table('fiscal_contingency_forms')->where('id', $formId)->update([
            'used_document_from' => $documentFrom,
            'used_document_to' => $documentTo,
            'used_control_from' => $controlFrom,
            'used_control_to' => $controlTo,
            'registered_at' => $registeredAt,
            'updated_at' => now(),
        ]);
    }

    /**
     * Remite los PDFs de los documentos fisicos: **al dia siguiente** al
     * registro, ni un dia antes.
     */
    public function remitPdfs(int $formId, DateTimeImmutable $remittedAt): void
    {
        $form = $this->form($formId);

        if ($form->registered_at === null) {
            throw new DomainException(DomainErrorCode::FISCAL_CONTINGENCIA_SIN_REGISTRAR, ['form' => $formId]);
        }

        if ($form->pdf_remitted_at !== null) {
            throw new DomainException(DomainErrorCode::FISCAL_CONTINGENCIA_YA_REMITIDO, ['form' => $formId]);
        }

        $registeredOn = Carbon::parse($form->registered_at)->toDateString();

        if ($remittedAt->format('Y-m-d') <= $registeredOn) {
            throw new DomainException(DomainErrorCode::FISCAL_CONTINGENCIA_REMISION_MISMO_DIA, [
                'form' => $formId,
                'date' => $registeredOn,
            ]);
        }

        $this->connection->table('fiscal_contingency_forms')->where('id', $formId)->update([
            'pdf_remitted_at' => $remittedAt,
            'updated_at' => now(),
        ]);
    }

    /**
     * @return object
     */
    private function form(int $formId)
    {
        $form = $this->connection->table('fiscal_contingency_forms')->where('id', $formId)->first();

        if ($form === null) {
            throw new DomainException(DomainErrorCode::FISCAL_CONTINGENCIA_NO_EXISTE, ['form' => $formId]);
        }

        return $form;
    }

    /**
     * El RANGO DECLARADO tiene que ser un rango: el final, despues del
     * principio.
     *
     * Un rango invertido no es un rango: es una contradiccion, y una
     * contradiccion que se escribe es una contradiccion que se concilia.
     */
    private function exigeRangoCoherente(
        int $controlFrom,
        int $controlTo,
        int $documentFrom,
        int $documentTo,
    ): void {
        if ($controlFrom > $controlTo) {
            throw new DomainException(DomainErrorCode::FISCAL_CONTINGENCIA_RANGO_CONTROL_INVERTIDO, [
                'from' => $controlFrom,
                'to' => $controlTo,
            ]);
        }

        if ($documentFrom > $documentTo) {
            throw new DomainException(DomainErrorCode::FISCAL_CONTINGENCIA_RANGO_DOCUMENTO_INVERTIDO, [
                'from' => $documentFrom,
                'to' => $documentTo,
            ]);
        }
    }

    /**
     * El RANGO DECLARADO no puede pisar el de otro talonario de la tienda.
     *
     * REGLA que fija este metodo: *un papel no se declara dos veces*. El
     * talonario es un documento fijo y numerado, y el mismo papel declarado en
     * dos talonarios se contaria dos veces en la conciliacion. Y el control
     * y el documento son DOS espacios de numeros: cada uno se compara con el
     * suyo.
     */
    private function exigeRangoLibre(
        int $storeId,
        int $controlFrom,
        int $controlTo,
        int $documentFrom,
        int $documentTo,
    ): void {
        $otro = $this->connection->table('fiscal_contingency_forms')
            ->where('store_id', $storeId)
            ->where(function ($consulta) use ($controlFrom, $controlTo, $documentFrom, $documentTo): void {
                $consulta
                    ->where(function ($documentos) use ($documentFrom, $documentTo): void {
                        $documentos
                            ->where('document_from', '<=', $documentTo)
                            ->where('document_to', '>=', $documentFrom);
                    })
                    ->orWhere(function ($controles) use ($controlFrom, $controlTo): void {
                        $controles
                            ->where('control_from', '<=', $controlTo)
                            ->where('control_to', '>=', $controlFrom);
                    });
            })
            ->orderBy('id')
            ->first();

        if ($otro === null) {
            return;
        }

        throw new DomainException(DomainErrorCode::FISCAL_CONTINGENCIA_RANGO_SOLAPADO, ['form' => (int) $otro->id]);
    }

    /**
     * Los DOCUMENTOS USADOS tienen que ser del talonario.
     *
     * REGLA que fija este metodo: *los documentos fisicos usados son los que
     * el talonario trae*. Un documento usado fuera del rango declarado es un
     * documento que no existe en este papel, y la conciliacion lo contaria
     * igual.
     */
    private function exigeRangoUsadoDentroDelTalonario(
        object $form,
        int $documentFrom,
        int $documentTo,
        int $controlFrom,
        int $controlTo,
    ): void {
        $this->exigeRangoCoherente($controlFrom, $controlTo, $documentFrom, $documentTo);

        if ($documentFrom < (int) $form->document_from || $documentTo > (int) $form->document_to) {
            throw new DomainException(DomainErrorCode::FISCAL_CONTINGENCIA_DOCUMENTOS_FUERA, [
                'from' => $documentFrom,
                'to' => $documentTo,
                'form_from' => (int) $form->document_from,
                'form_to' => (int) $form->document_to,
            ]);
        }

        if ($controlFrom < (int) $form->control_from || $controlTo > (int) $form->control_to) {
            throw new DomainException(DomainErrorCode::FISCAL_CONTINGENCIA_CONTROLES_FUERA, [
                'from' => $controlFrom,
                'to' => $controlTo,
                'form_from' => (int) $form->control_from,
                'form_to' => (int) $form->control_to,
            ]);
        }
    }

    /**
     * Las VENTAS que el canal electronico no pudo emitir.
     *
     * REGLA que fija este metodo: *el sistema anota lo que VE, y no lo que
     * supone*. Una venta en `fiscal_failed` es una emision que no salio, y
     * esa es la unica evidencia que el sistema tiene de que el canal
     * electronico fallo. No es el veredicto: el veredicto lo da el auditor.
     */
    private function failedIssuances(int $storeId): int
    {
        return (int) $this->connection->table('sales')
            ->where('store_id', $storeId)
            ->where('status', 'fiscal_failed')
            ->count();
    }
}
