<?php

namespace App\Domain\Fiscal;

use App\Domain\Fiscal\ValueObjects\DeliveryOutcome;
use App\Domain\Fiscal\ValueObjects\DeliveryReceipt;
use App\Domain\Fiscal\ValueObjects\DeliveryRecipient;
use App\Domain\Fiscal\ValueObjects\ProviderStatus;
use App\Jobs\DeliverReceipt;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Database\Connection;
use RuntimeException;

/**
 * La ENTREGA del comprobante al cliente.
 *
 * REGLA que fija esta clase: *la entrega la hace el EMISOR, no el canal
 * fiscal*. El canal fiscal (el Portal, la imprenta) emite y consolida; la
 * entrega al cliente es otro acto, con otro destinatario y otro acuse. Por
 * eso `LocalPrinterProvider::deliver()` sigue lanzando: un acuse de entrega
 * de ese canal mentiria sobre lo que hizo.
 *
 * Y EL DESTINATARIO ES EL CLIENTE, con su correo. El CONSUMIDOR FINAL no
 * tiene correo (lo que declara es su documento), y un cliente sin correo no
 * tiene donde recibir el comprobante: en ese caso NO se intenta la entrega y
 * NO se escribe acuse, porque un acuse que no describe ninguna entrega es
 * peor que un error.
 *
 * Y EL ACUSE ES UNA FILA POR DOCUMENTO Y CANAL: el estado de la entrega de
 * ese comprobante por ese canal, con sus intentos dentro. El reenvio es un
 * intento MAS del mismo acuse, no un acuse nuevo.
 *
 * Y LA ENTREGA SE DECIDE CUANDO EL DOCUMENTO SE EMITE, no en el cobro: un
 * borrador no es un comprobante, y un borrador no se entrega. La costura es
 * la emision (`FiscalIssuanceCoordinator`).
 *
 * Y EL ESTADO DEL ACUSE DICE SOLO LO QUE EL TRANSPORTE SABE: `sent` (lo
 * acepto) y NUNCA `delivered`, porque no hay confirmacion de entrega. La
 * columna `delivered_at` queda en `null` siempre, y el `CHECK` del esquema lo
 * prohibe.
 */
final readonly class ReceiptDelivery
{
    /**
     * El CANAL de la entrega: el correo.
     *
     * Y ES GENERICO POR DISEÑO: el acuse lo dice, y asi el sistema no tiene
     * que adivinar por donde se entrego. Hoy solo hay un canal (el correo);
     * el SMS y el Whatsapp son otra cosa, y no se inventan aqui.
     */
    public const CANAL_CORREO = 'email';

    /**
     * La entrega esta DECIDIDA y todavia no se ha enviado.
     */
    public const ESTADO_PENDIENTE = 'pending';

    /**
     * Un trabajo ha RECLAMADO el acuse y esta enviando.
     */
    public const ESTADO_SENDING = 'sending';

    /**
     * El TRANSPORTE acepto el envio.
     */
    public const ESTADO_SENT = 'sent';

    /**
     * El TRANSPORTE rechazo el envio, y el motivo quedo escrito.
     */
    public const ESTADO_FAILED = 'failed';

    public function __construct(
        private Connection $connection,
        private Dispatcher $bus,
    ) {}

    /**
     * La ENTREGA AUTOMATICA: la que se dispara al emitir el comprobante.
     *
     * Y NO REPITE UNA ENTREGA YA HECHA: el reproductor se puede pasar cada
     * cinco minutos, y reenviar sin que nadie lo pida es mandar el correo dos
     * veces.
     */
    public function schedule(int $documentId): DeliveryOutcome
    {
        if (! $this->habilitada()) {
            return DeliveryOutcome::sinEntrega(
                DeliveryOutcome::APAGADO,
                'La entrega del comprobante esta apagada: no se envia ningun correo.'
            );
        }

        $documento = $this->documentoEmitido($documentId);

        if ($documento === null) {
            return DeliveryOutcome::sinEntrega(
                DeliveryOutcome::NO_EMITIDO,
                'El comprobante todavia no esta emitido: no se entrega.'
            );
        }

        $recipient = $this->recipient($documento);

        if ($recipient === null) {
            return DeliveryOutcome::sinEntrega(
                DeliveryOutcome::SIN_DESTINATARIO,
                'El comprobante no tiene destinatario: el cliente no tiene correo.'
            );
        }

        $acuse = $this->acuse($documento, $recipient);

        if ((string) $acuse->status === self::ESTADO_SENT) {
            return DeliveryOutcome::yaEnviado(
                $recipient->channel,
                $recipient->address,
                (int) $acuse->id
            );
        }

        if ((string) $acuse->status === self::ESTADO_SENDING) {
            return DeliveryOutcome::enCurso(
                $recipient->channel,
                $recipient->address,
                (int) $acuse->id
            );
        }

        return $this->encola($acuse, $recipient);
    }

    /**
     * El REENVIO: el ACTO EXPLICITO de quien lo pide.
     *
     * Y ES DISTINTO DE LA ENTREGA AUTOMATICA: el reenvio vuelve a mandar un
     * comprobante que YA se entrego, porque el cliente dice que no le
     * llego. Es una decision de quien esta en el mostrador, y queda en el
     * acuse como un intento mas.
     */
    public function resend(int $documentId): DeliveryOutcome
    {
        if (! $this->habilitada()) {
            return DeliveryOutcome::sinEntrega(
                DeliveryOutcome::APAGADO,
                'La entrega del comprobante esta apagada: no se envia ningun correo.'
            );
        }

        $documento = $this->documentoEmitido($documentId);

        if ($documento === null) {
            return DeliveryOutcome::sinEntrega(
                DeliveryOutcome::NO_EMITIDO,
                'El comprobante todavia no esta emitido: no se entrega.'
            );
        }

        $recipient = $this->recipient($documento);

        if ($recipient === null) {
            return DeliveryOutcome::sinEntrega(
                DeliveryOutcome::SIN_DESTINATARIO,
                'El comprobante no tiene destinatario: el cliente no tiene correo.'
            );
        }

        $acuse = $this->acuse($documento, $recipient);

        // Una entrega EN CURSO no se vuelve a encolar: el trabajo que la tiene
        // esta enviando, y encolarlo otra vez seria mandar el mismo correo
        // dos veces.
        if ((string) $acuse->status === self::ESTADO_SENDING) {
            return DeliveryOutcome::enCurso(
                $recipient->channel,
                $recipient->address,
                (int) $acuse->id
            );
        }

        return $this->encola($acuse, $recipient);
    }

    /**
     * RECLAMA el acuse para enviarlo.
     *
     * Y EL RECLAMO ES ATOMICO: el estado pasa de `pending` a `sending` en una
     * sola sentencia, y solo la que lo cambia envia. Dos trabajos del mismo
     * acuse (el automatico y el reenvio, o dos pasadas del reproductor) no
     * pueden mandar el mismo correo dos veces.
     *
     * Y DEVUELVE `null` cuando el acuse no se puede reclamar: ya se envio,
     * o ya lo tiene otro trabajo.
     */
    public function claim(int $deliveryId): ?object
    {
        $reclamado = $this->connection->table('fiscal_document_deliveries')
            ->where('id', $deliveryId)
            ->where('status', self::ESTADO_PENDIENTE)
            ->update([
                'status' => self::ESTADO_SENDING,
                'attempts' => $this->connection->raw('attempts + 1'),
                'updated_at' => now(),
            ]);

        if ($reclamado === 0) {
            return null;
        }

        return $this->connection->table('fiscal_document_deliveries')
            ->where('id', $deliveryId)
            ->first();
    }

    /**
     * El ACUSE del envio: el transporte lo acepto.
     *
     * Y EL ESTADO ES `sent`, NUNCA `delivered`: no hay confirmacion de
     * entrega, asi que `delivered_at` queda en `null` y el `CHECK` del esquema
     * lo prohibe.
     */
    public function markSent(int $deliveryId): DeliveryReceipt
    {
        $acuse = $this->connection->table('fiscal_document_deliveries')
            ->where('id', $deliveryId)
            ->first();

        if ($acuse === null) {
            throw new RuntimeException("El acuse de entrega {$deliveryId} no existe.");
        }

        $instante = now()->toDateTimeImmutable();

        $this->connection->table('fiscal_document_deliveries')
            ->where('id', $deliveryId)
            ->update([
                'status' => self::ESTADO_SENT,
                'sent_at' => $instante,
                'failed_at' => null,
                'failure_reason' => null,
                'updated_at' => now(),
            ]);

        return new DeliveryReceipt(
            channel: (string) $acuse->channel,
            address: (string) $acuse->address,
            status: new ProviderStatus(self::ESTADO_SENT, null, false),
            deliveredAt: $instante,
        );
    }

    /**
     * El ACUSE del fallo: el transporte no lo acepto, y el motivo queda.
     */
    public function markFailed(int $deliveryId, string $reason): void
    {
        $this->connection->table('fiscal_document_deliveries')
            ->where('id', $deliveryId)
            ->update([
                'status' => self::ESTADO_FAILED,
                'failed_at' => now(),
                'failure_reason' => $reason === ''
                    ? 'El transporte no acepto el envio y no dijo por que.'
                    : $reason,
                'updated_at' => now(),
            ]);
    }

    /**
     * El RECIPIENTE: el cliente del comprobante, con su correo.
     *
     * Y SIN CORREO NO HAY RECIPIENTE: el consumidor final no lo tiene (lo que
     * declara es su documento), y un cliente sin correo no tiene donde
     * recibir el comprobante.
     */
    public function recipient(object $documento): ?DeliveryRecipient
    {
        if ($documento->customer_id === null) {
            return null;
        }

        $correo = $this->connection->table('customers')
            ->where('id', (int) $documento->customer_id)
            ->value('email');

        if (! is_string($correo) || trim($correo) === '') {
            return null;
        }

        return new DeliveryRecipient(
            channel: self::CANAL_CORREO,
            address: trim($correo),
        );
    }

    /**
     * El DOCUMENTO EMITIDO, o `null` si no lo esta.
     */
    private function documentoEmitido(int $documentId): ?object
    {
        $documento = $this->connection->table('fiscal_documents')
            ->where('id', $documentId)
            ->first();

        if ($documento === null || (string) $documento->status !== 'issued') {
            return null;
        }

        return $documento;
    }

    /**
     * El ACUSE del documento y el canal, CREANDO el que no existe.
     *
     * Y LA CREACION ES ATOMICA: el `ON CONFLICT` de PostgreSQL no deja dos
     * acuses del mismo documento y canal, que seria una segunda verdad sobre
     * la misma entrega.
     */
    private function acuse(object $documento, DeliveryRecipient $recipient): object
    {
        $this->connection->statement(
            <<<'SQL'
                INSERT INTO fiscal_document_deliveries
                    (fiscal_document_id, channel, address, status, attempts, created_at, updated_at)
                VALUES (?, ?, ?, ?, 0, ?, ?)
                ON CONFLICT (fiscal_document_id, channel) DO NOTHING
            SQL,
            [
                (int) $documento->id,
                $recipient->channel,
                $recipient->address,
                self::ESTADO_PENDIENTE,
                now(),
                now(),
            ]
        );

        $acuse = $this->connection->table('fiscal_document_deliveries')
            ->where('fiscal_document_id', (int) $documento->id)
            ->where('channel', $recipient->channel)
            ->first();

        if ($acuse === null) {
            throw new RuntimeException(
                "El acuse de entrega del comprobante {$documento->id} no se pudo escribir."
            );
        }

        return $acuse;
    }

    /**
     * Pone el acuse EN ESPERA y encola el trabajo que lo envia.
     *
     * Y EL ACUSE VUELVE A `pending` incluso si ya estaba enviado: el reenvio
     * es un intento mas del mismo acuse, y el `sent_at` anterior se limpia
     * para que el estado del acuse sea el del intento que esta en curso.
     */
    private function encola(object $acuse, DeliveryRecipient $recipient): DeliveryOutcome
    {
        $this->connection->table('fiscal_document_deliveries')
            ->where('id', (int) $acuse->id)
            ->update([
                'status' => self::ESTADO_PENDIENTE,
                'address' => $recipient->address,
                'sent_at' => null,
                'failed_at' => null,
                'failure_reason' => null,
                'updated_at' => now(),
            ]);

        $this->bus->dispatch(new DeliverReceipt((int) $acuse->id));

        return DeliveryOutcome::encolado(
            $recipient->channel,
            $recipient->address,
            (int) $acuse->id
        );
    }

    /**
     * ¿La entrega esta HABILITADA?
     *
     * Y EL INTERRUPTOR NO ES EL DE LA EMISION: apagar la emision no apaga
     * la entrega de un comprobante que YA esta emitido. Un documento emitido
     * es un hecho, y su entrega no depende de que se emitan mas.
     */
    private function habilitada(): bool
    {
        return (bool) config('fiscal.delivery_enabled', true);
    }
}
