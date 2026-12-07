<?php

namespace App\Print;

use App\Domain\Exceptions\DomainErrorCode;
use App\Domain\Exceptions\DomainException;
use App\Models\PrintJob;
use App\Models\PrintTarget;
use Illuminate\Database\Connection;
use JsonException;
use RuntimeException;

/**
 * El CONGELAMIENTO de un trabajo de impresión.
 *
 * Los bytes se generan ANTES de escribir el trabajo: si la generación falla,
 * no queda NINGÚN trabajo a medias. Un trabajo sin bytes es un ticket que el
 * agente no puede imprimir; un trabajo con bytes y sin hash es un ticket que
 * nadie puede verificar.
 *
 * El trabajo nace `queued`: lo toma el agente, no el servidor (design D5).
 */
final readonly class PrintJobDispatcher
{
    public function __construct(
        private EscposRenderer $renderer,
        private Connection $connection,
    ) {}

    /**
     * Genera los bytes y encola el trabajo.
     *
     * @param  string|null  $reason  POR QUE existe el trabajo: `reprint` para
     *                               una reimpresion. Es DATO, no codigo.
     * @param  int|null  $reprintOfJobId  El trabajo ORIGINAL, cuando este
     *                                    trabajo es una reimpresion.
     * @param  string|null  $documentKind  QUE documento imprime: un
     *                                     comprobante, el Z de un cierre o una
     *                                     cotizacion.
     * @param  int|null  $cashCloseId  El Z que imprime, cuando imprime un Z.
     * @param  int|null  $quotationId  La cotizacion que imprime, cuando
     *                                 imprime una cotizacion.
     *
     * @throws RuntimeException Si el ticket no es representable en el destino.
     */
    public function dispatch(
        int $storeId,
        int $printTargetId,
        PrintPayload $payload,
        ?int $actorId = null,
        ?string $reason = null,
        ?int $reprintOfJobId = null,
        ?string $documentKind = null,
        ?int $cashCloseId = null,
        ?int $quotationId = null,
    ): int {
        $target = PrintTarget::find($printTargetId);

        if ($target === null) {
            throw new DomainException(DomainErrorCode::PRINT_DESTINO_INEXISTENTE, ['target' => (int) $printTargetId]);
        }

        if ((int) $target->store_id !== $storeId) {
            throw new DomainException(DomainErrorCode::PRINT_DESTINO_DE_OTRA_TIENDA, ['target' => (int) $printTargetId, 'store' => (int) $storeId]);
        }

        // Los bytes PRIMERO. Si la generacion falla, no se crea el trabajo.
        $renderizado = $this->renderer->render($target, $payload);

        // El `payload_bytes` es un `bytea`: se escribe en hexadecimal con
        // `decode(..., 'hex')` porque el constructor de consultas convierte
        // cualquier cadena con un byte nulo en un flujo, y el flujo se
        // inserta como su descripcion textual: los bytes se truncan.
        $trabajo = $this->connection->selectOne(
            <<<'SQL'
                INSERT INTO print_jobs
                    (store_id, print_target_id, agent_id, status, document_kind, payload, payload_bytes, payload_sha256,
                     reason, reprint_of_job_id, cash_close_id, quotation_id, attempts, created_by, created_at, updated_at)
                VALUES (?, ?, NULL, 'queued', ?, CAST(? AS jsonb), decode(?, 'hex'), ?, ?, ?, ?, ?, 0, ?, ?, ?)
                RETURNING id
            SQL,
            [
                $storeId,
                $printTargetId,
                // QUE documento imprime el trabajo: el comprobante, el Z del
                // cierre o la cotizacion.
                $documentKind ?? PrintJob::KIND_RECEIPT,
                $this->modelo($payload),
                bin2hex($renderizado->bytes),
                $renderizado->sha256,
                $reason,
                $reprintOfJobId,
                $cashCloseId,
                $quotationId,
                $actorId,
                now(),
                now(),
            ]
        );

        return (int) $trabajo->id;
    }

    /**
     * El modelo del ticket, serializado para el `jsonb`.
     *
     * @throws JsonException Si el modelo no se puede serializar.
     */
    private function modelo(PrintPayload $payload): string
    {
        return json_encode($payload->toArray(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }
}
