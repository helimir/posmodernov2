<?php

namespace App\Console\Commands;

use App\Domain\Delivery\DocumentDelivery;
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
 * LOS CUATRO CASOS QUE SON TRABAJO PENDIENTE:
 *
 *  - NO HAY ACUSE: el proceso murio entre la emision y el envio. El
 *    comprobante salio, el cliente no recibio nada, y no habia nada que lo
 *    recordara: el correo se perdio en silencio;
 *  - el acuse esta PENDIENTE: la entrega se decidio y el trabajo no llego a
 *    enviarse (la cola estaba parada, o el proceso murio antes de encolarlo);
 *  - el acuse esta FALLIDO: el transporte no lo acepto. Se reintenta, mientras
 *    no se agoten los intentos;
 *  - el acuse esta EN CURSO con el LEASE CADUCADO: el proceso murio en pleno
 *    envio, y el lease es lo que evita que ese acuse sea un callejon sin
 *    salida.
 *
 * Y LO QUE NO ES TRABAJO PENDIENTE: un acuse `sent` (el comprobante ya se
 * entrego, y la segunda pasada NO vuelve a enviar) ni un acuse `dead` (se
 * agotaron los intentos: no se reintenta solo, y no se pierde en silencio).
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

        // Y LOS ACUSES MUERTOS SE DICEN: se agotaron los intentos, no se
        // reintentan, y el comprobante no llego al cliente. Callarse seria
        // perderlos en silencio.
        $this->diceLosMuertos($connection);

        if ($documentos === []) {
            $this->info('No hay comprobantes pendientes de entrega.');

            return self::SUCCESS;
        }

        $fallos = 0;

        foreach ($documentos as $id) {
            $outcome = $delivery->reproducir($id);

            if ($outcome->status === DeliveryOutcome::ENCOLADO) {
                // DICE LO QUE PASO: ENCOLADO, no entregado. El transporte
                // todavia no ha dicho nada, y un "entregado" aqui seria
                // mentira.
                $this->info(sprintf(
                    'Comprobante #%d: encolado para %s (el transporte lo acepta cuando lo tome el proceso de la cola).',
                    $id,
                    $outcome->address ?? '-'
                ));

                continue;
            }

            if (in_array($outcome->status, [DeliveryOutcome::YA_ENVIADO, DeliveryOutcome::EN_CURSO], true)) {
                $this->line(sprintf('Comprobante #%d: %s', $id, $outcome->message ?? 'nada que hacer.'));

                continue;
            }

            $fallos++;

            $this->warn(sprintf(
                'Comprobante #%d: no se encolo — %s',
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
     * LA CONSULTA de lo pendiente: UN solo criterio, para que los dos caminos
     * (en lote y de un comprobante) no puedan divergir.
     *
     * Y LOS CUATRO CASOS SON LOS MISMOS QUE EN EL DOCTORBLOCK: no hay acuse, el
     * acuse esta pendiente, el acuse fallo o el acuse esta en curso con el
     * lease caducado. Un acuse `sent` no se repite, y un acuse `dead` no se
     * toca (sus intentos se agotaron).
     *
     * Y EL TIPO DE MENSAJO NO FILTRA: el acuse del comprobante y el de sus
     * reenvios son mensajes del mismo documento por el mismo canal, y el que
     * quedo SIN ENVIAR es el que hay que repetir (sea el primero o el
     * ultimo).
     *
     * Y EL DESTINATARIO: sin correo no hay entrega, y un comprobante sin
     * destinatario no es trabajo pendiente de nadie.
     */
    private function consultaPendientes(Connection $connection): Builder
    {
        return $connection->table('fiscal_documents')
            ->join('customers', 'customers.id', '=', 'fiscal_documents.customer_id')
            ->leftJoin('document_deliveries', function ($consulta): void {
                $consulta->on('document_deliveries.document_id', '=', 'fiscal_documents.id')
                    ->where('document_deliveries.document_type', ReceiptDelivery::TIPO_DOCUMENTO)
                    ->where('document_deliveries.channel', DocumentDelivery::CANAL_CORREO);
            })
            ->where('fiscal_documents.status', 'issued')
            ->whereNotNull('customers.email')
            ->whereRaw("btrim(customers.email) <> ''")
            ->where(function (Builder $consulta): void {
                $consulta->whereNull('document_deliveries.id')
                    ->orWhereIn('document_deliveries.status', [
                        DocumentDelivery::ESTADO_PENDIENTE,
                        DocumentDelivery::ESTADO_FAILED,
                    ])
                    ->orWhere(function (Builder $consulta): void {
                        // El acuse EN CURSO cuyo LEASE CADUCO: el proceso
                        // murio en pleno envio.
                        $consulta->where('document_deliveries.status', DocumentDelivery::ESTADO_SENDING)
                            ->whereNotNull('document_deliveries.lease_expires_at')
                            ->where('document_deliveries.lease_expires_at', '<', now());
                    });
            })
            ->distinct();
    }

    /**
     * DICE los acuses MUERTOS: los que agotaron sus intentos.
     *
     * Y NO SE REINTENTAN: el tope de intentos es el tope, y pasarse de el
     * seria un bucle infinito contra un transporte caido. Pero NO SE PIERDEN
     * EN SILENCIO: el operador los ve, con su motivo.
     */
    private function diceLosMuertos(Connection $connection): void
    {
        $muertos = $connection->table('document_deliveries')
            ->where('document_type', ReceiptDelivery::TIPO_DOCUMENTO)
            ->where('channel', DocumentDelivery::CANAL_CORREO)
            ->where('status', DocumentDelivery::ESTADO_MUERTO)
            ->orderBy('id')
            ->get(['document_id', 'address', 'attempts', 'failure_reason']);

        if ($muertos->isEmpty()) {
            return;
        }

        $this->warn('LOS ACUSES MUERTOS (se agotaron los intentos y NO se reintentan):');

        foreach ($muertos as $muerto) {
            $this->warn(sprintf(
                '  Comprobante #%d a %s: %s',
                (int) $muerto->document_id,
                (string) $muerto->address,
                (string) $muerto->failure_reason
            ));
        }
    }
}
