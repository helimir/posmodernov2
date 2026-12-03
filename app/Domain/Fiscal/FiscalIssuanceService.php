<?php

namespace App\Domain\Fiscal;

use App\Domain\Exceptions\DomainErrorCode;
use App\Domain\Exceptions\DomainException;
use App\Domain\Fiscal\Contracts\ElectronicInvoiceProvider;
use App\Domain\Fiscal\ValueObjects\ControlAssignment;
use App\Domain\Fiscal\ValueObjects\FiscalDocumentDraft;
use Illuminate\Database\Connection;

/**
 * Orquestación de la emisión fiscal (T2).
 *
 * El emisor NO emite solo: el actor intermedio separa el flujo en tres pasos
 * —`submit()` entrega la estructura, `assignControl()` recibe el número de
 * control e `issue()` consolida. Las **tres** llamadas al proveedor ocurren
 * FUERA de la transacción de base de datos: mantener un bloqueo de fila
 * durante I/O externo rompería la unidad atómica que el checkout comparte con
 * la emisión (design §B.1, decisión C5).
 *
 * La persistencia —documento, evento y asignación de control— es **una**
 * transacción: o entra todo, o no entra nada.
 *
 * La invariante del control se valida **antes** de consolidar: si el perfil
 * exige control, el documento tiene exactamente una asignación; si no lo
 * exige, tiene cero.
 */
final class FiscalIssuanceService
{
    public function __construct(
        private readonly Connection $connection,
        private readonly ElectronicInvoiceProvider $provider,
    ) {}

    /**
     * Emite el documento y devuelve su identificador.
     *
     * @param  bool  $requiresControlNumber  Lo declara el perfil fiscal.
     * @param  int|null  $actorId  Quién emite; queda en la auditoría.
     */
    public function issue(
        int $documentId,
        FiscalDocumentDraft $draft,
        bool $requiresControlNumber,
        ?int $actorId = null,
    ): int {
        // 1. El proveedor, FUERA de la transaccion.
        $receipt = $this->provider->submit($draft);
        $control = $this->provider->assignControl($receipt);

        // 2. La invariante del control, ANTES de pedir la consolidacion: si el
        //    perfil exige un control que no llega, no se pide emitir nada.
        $discrepancy = $this->controlDiscrepancy($requiresControlNumber, $control);

        if ($requiresControlNumber && $control === null) {
            throw new DomainException(DomainErrorCode::FISCAL_CONTROL_AUSENTE, ['document' => $documentId]);
        }

        $data = $this->provider->issue($draft, $control);

        // 3. La persistencia, en UNA transaccion.
        $this->connection->transaction(function () use ($documentId, $data, $control, $actorId, $receipt, &$discrepancy): void {
            $this->connection->table('fiscal_documents')->where('id', $documentId)->update([
                'status' => 'issued',
                'native_status_code' => $data->status,
                'authority_reference' => $data->authorityReference,
                'authority_reference_scheme' => $data->authorityReferenceScheme,
                // EL QR FISCAL es el del canal: el que compone con los tokens
                // que declara el perfil. Si el perfil no los declara, es NULO
                // (no una cadena vacia), y el documento no lleva QR.
                //
                // Y NO es la URL de la consulta publica: esa vive en
                // `qr_url`, y su contenido en el ticket lo decide el
                // DESTINO (un destino sin soporte de QR no puede llevar un QR
                // obligatorio, y el comprobante tiene que salir igual).
                'qr_content' => $data->qrContent,
                'issued_at' => now(),
                'updated_at' => now(),
            ]);

            // El control tiene una UNICA sede: la tabla de asignaciones, 1:1
            // con el documento. No se duplica en la cabecera.
            //
            // Y esa unicidad es la que obliga a leer ANTES de insertar: una
            // reemision sobre el mismo documento (el reintento de la
            // emision) encontraria la fila existente y la UNIQUE de
            // `fiscal_document_id` abortaria la sentencia. El control ya
            // PUBLICADO se conserva: no se devuelve ni se reasigna. Solo se
            // registra la DISCREPANCIA cuando el control devuelto es
            // DISTINTO del ya publicado.
            if ($control !== null && $discrepancy === null) {
                $existing = $this->connection->table('fiscal_document_control_assignments')
                    ->where('fiscal_document_id', $documentId)
                    ->first();

                if ($existing === null) {
                    $this->connection->table('fiscal_document_control_assignments')->insert([
                        'fiscal_document_id' => $documentId,
                        'control_number' => $control->controlNumber,
                        'control_range_from' => $this->asNumber($control->controlRangeFrom),
                        'control_range_to' => $this->asNumber($control->controlRangeTo),
                        'control_assigned_at' => $control->assignedAt,
                        'printer_tax_id' => $control->printerTaxId,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                } elseif ((string) $existing->control_number !== $control->controlNumber) {
                    $discrepancy = 'control_distinto_al_publicado';
                }
            }

            $this->connection->table('fiscal_document_events')->insert([
                'fiscal_document_id' => $documentId,
                'action' => 'issue',
                'actor' => $actorId,
                'occurred_at' => now(),
                'payload' => json_encode(array_filter([
                    'submission_id' => $receipt->submissionId,
                    'authority_reference' => $data->authorityReference,
                    'control_number' => $control?->controlNumber,
                    'discrepancy' => $discrepancy,
                ], static fn ($value): bool => $value !== null), JSON_UNESCAPED_UNICODE),
                'created_at' => now(),
            ]);
        });

        return $documentId;
    }

    /**
     * Anula el documento. El correlativo QUEDA CONSUMADO: el numero no se
     * libera jamas (SNAT/2026/00093 arts. 8.2, 21, 27; SNAT/2024/000102
     * art. 34). La correccion de una factura anulada se hace con NOTAS, no
     * devolviendo el numero.
     *
     * @param  string  $reason  Motivo de la anulacion; queda auditado.
     */
    public function void(int $documentId, string $reason, ?int $actorId = null): void
    {
        $this->connection->transaction(function () use ($documentId, $reason, $actorId): void {
            $document = $this->connection->table('fiscal_documents')->where('id', $documentId)->first();

            if ($document === null) {
                throw new DomainException(DomainErrorCode::FISCAL_DOCUMENTO_INEXISTENTE, ['document' => $documentId]);
            }

            $this->connection->table('fiscal_documents')->where('id', $documentId)->update([
                'status' => 'void',
                'voided_at' => now(),
                'updated_at' => now(),
            ]);

            // La reserva queda consumada: el numero NO vuelve a estar
            // disponible. El hueco es deliberado y queda auditable.
            if ($document->reservation_id !== null) {
                $this->connection->table('fiscal_document_reservations')
                    ->where('id', $document->reservation_id)
                    ->update([
                        'voided_at' => now(),
                        'updated_at' => now(),
                    ]);
            }

            // Toda anulacion queda auditada (append-only).
            $this->connection->table('fiscal_document_events')->insert([
                'fiscal_document_id' => $documentId,
                'action' => 'cancel',
                'actor' => $actorId,
                'occurred_at' => now(),
                'payload' => json_encode(['reason' => $reason], JSON_UNESCAPED_UNICODE),
                'created_at' => now(),
            ]);
        });
    }

    /**
     * La correspondencia entre el control recibido y el perfil.
     *
     * @return string|null La descripción de la discrepancia, o `null` si
     *                     el control corresponde al perfil.
     */
    private function controlDiscrepancy(bool $requiresControlNumber, ?ControlAssignment $control): ?string
    {
        if ($requiresControlNumber && $control === null) {
            return 'control_ausente';
        }

        if (! $requiresControlNumber && $control !== null) {
            return 'control_no_requerido';
        }

        return null;
    }

    /**
     * Los rangos llegan como texto (el proveedor los formatea); la columna
     * es numerica.
     */
    private function asNumber(string $value): ?int
    {
        return is_numeric($value) ? (int) $value : null;
    }
}
