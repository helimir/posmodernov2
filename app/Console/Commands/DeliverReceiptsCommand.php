<?php

namespace App\Console\Commands;

use App\Domain\Fiscal\ReceiptDelivery;
use App\Domain\Fiscal\ValueObjects\DeliveryOutcome;
use Illuminate\Console\Command;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;

/**
 * El comando que REPRODUCE la entrega de los comprobantes.
 *
 * REGLA que fija este comando: *la entrega se dispara cuando el documento se
 * EMITE, y el hueco del proceso muerto se cierra con UN SOLO reproductor*.
 *
 * Y POR QUE UN SOLO: dos reproductores del mismo trabajo son el mismo trabajo
 * hecho dos veces (F3-09). Este comando es el de la entrega, y su criterio es
 * UNO: los comprobantes EMITIDOS cuya entrega no esta ACUSADA, y con un
 * destinatario al que escribir.
 *
 * LOS TRES CASOS QUE SON TRABAJO PENDIENTE:
 *
 *  - NO HAY ACUSE: el proceso murio entre la emision y el envio. El
 *    comprobante salio, el cliente no recibio nada, y no habia nada que lo
 *    recordara: el correo se perdio en silencio;
 *  - el acuse esta PENDIENTE: la entrega se decidio y el trabajo no llego a
 *    enviarse (la cola estaba parada, o el proceso murio antes de encolarlo);
 *  - el acuse esta FALLIDO: el transporte no lo acepto.
 *
 * Y LO QUE NO ES TRABAJO PENDIENTE: un acuse `sent` (el comprobante ya se
 * entrego, y la segunda pasada NO vuelve a enviar) ni un acuse `sending` (un
 * trabajo lo tiene y esta enviando).
 *
 * Y EL INTERRUPTOR: con el interruptor apagado no se entrega nada. El
 * interruptor de la ENTREGA es propio, y NO es el de la emision: apagar la
 * emision no apaga la entrega de un comprobante que ya esta emitido.
 */
class DeliverReceiptsCommand extends Command
{
    /**
     * La firma del comando.
     *
     * La opcion es OPCIONAL: sin ella, el comando reproduce todo lo
     * pendiente; con ella, solo ese comprobante.
     */
    protected $signature = 'ops:deliver-receipts
                            {--document= : El identificador de un comprobante concreto (sin el, todos los pendientes)}';

    /**
     * La descripcion del comando.
     */
    protected $description = 'Entrega los comprobantes emitidos cuya entrega no esta acusada: los que no tienen acuse y los que quedaron sin enviar.';

    /**
     * Reproduce la entrega pendiente y dice que paso con cada comprobante.
     */
    public function handle(ReceiptDelivery $delivery, Connection $connection): int
    {
        // EL INTERRUPTOR PRIMERO: con el interruptor apagado no se entrega
        // nada, ni lo que quedo pendiente de antes.
        if (! config('fiscal.delivery_enabled', true)) {
            $this->info('El interruptor de entrega esta apagado: no se entrega nada.');

            return self::SUCCESS;
        }

        $documentId = $this->option('document');

        $documentos = $documentId === null
            ? $this->pendientes($connection)
            : $this->unDocumento($connection, (int) $documentId);

        if ($documentos === []) {
            $this->info('No hay comprobantes pendientes de entrega.');

            return self::SUCCESS;
        }

        $fallos = 0;

        foreach ($documentos as $id) {
            $outcome = $delivery->schedule($id);

            if ($outcome->status === DeliveryOutcome::ENCOLADO) {
                $this->info(sprintf(
                    'Comprobante #%d: entregado a %s.',
                    $id,
                    $outcome->address ?? '-'
                ));

                continue;
            }

            if (in_array($outcome->status, [DeliveryOutcome::YA_ENVIADO, DeliveryOutcome::EN_CURSO], true)) {
                continue;
            }

            $fallos++;

            $this->warn(sprintf(
                'Comprobante #%d: no se entrego — %s',
                $id,
                $outcome->message ?? 'motivo desconocido.'
            ));
        }

        return $fallos === 0 ? self::SUCCESS : self::FAILURE;
    }

    /**
     * Los comprobantes PENDIENTES de entrega.
     *
     * @return list<int>
     */
    private function pendientes(Connection $connection): array
    {
        return $this->consultaPendientes($connection)
            ->orderBy('fiscal_documents.id')
            ->pluck('fiscal_documents.id')
            ->map(static fn ($id): int => (int) $id)
            ->all();
    }

    /**
     * UN comprobante concreto, si esta pendiente.
     *
     * @return list<int>
     */
    private function unDocumento(Connection $connection, int $documentId): array
    {
        $estado = $connection->table('fiscal_documents')->where('id', $documentId)->value('status');

        if ($estado === null) {
            $this->warn("El comprobante {$documentId} no existe.");

            return [];
        }

        if (! $this->consultaPendientes($connection)->where('fiscal_documents.id', $documentId)->exists()) {
            $this->warn("El comprobante {$documentId} no esta pendiente de entrega: no se reintenta.");

            return [];
        }

        return [$documentId];
    }

    /**
     * La CONSULTA de lo pendiente: UN solo criterio, para que los dos caminos
     * (en lote y de un comprobante) no puedan divergir.
     *
     * Y LOS TRES CASOS SON LOS MISMOS QUE EN EL DOCTORBLOCK: no hay acuse, el
     * acuse esta pendiente o el acuse fallo. Un acuse `sent` no se repite, y
     * un acuse `sending` no se toca (un trabajo lo tiene).
     *
     * Y EL DESTINATARIO: sin correo no hay entrega, y un comprobante sin
     * destinatario no es trabajo pendiente de nadie.
     */
    private function consultaPendientes(Connection $connection): Builder
    {
        return $connection->table('fiscal_documents')
            ->join('customers', 'customers.id', '=', 'fiscal_documents.customer_id')
            ->leftJoin('fiscal_document_deliveries', function ($consulta): void {
                $consulta->on('fiscal_document_deliveries.fiscal_document_id', '=', 'fiscal_documents.id')
                    ->where('fiscal_document_deliveries.channel', ReceiptDelivery::CANAL_CORREO);
            })
            ->where('fiscal_documents.status', 'issued')
            ->whereNotNull('customers.email')
            ->whereRaw("btrim(customers.email) <> ''")
            ->where(function (Builder $consulta): void {
                $consulta->whereNull('fiscal_document_deliveries.id')
                    ->orWhereIn('fiscal_document_deliveries.status', [
                        ReceiptDelivery::ESTADO_PENDIENTE,
                        ReceiptDelivery::ESTADO_FAILED,
                    ]);
            });
    }
}
