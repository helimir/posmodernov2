<?php

namespace App\Domain\Delivery;

use App\Domain\Exceptions\DomainErrorCode;
use App\Domain\Exceptions\DomainException;
use Illuminate\Database\Connection;

/**
 * EL ACUSE de la entrega de un documento por un canal.
 *
 * REGLA que fija esta clase: *el ACUSE es una fila por (documento, canal,
 * mensaje), y dice SI LLEGO y con que resultado*.
 *
 * Y POR QUE HACE FALTA: la DEUDA con nombre ("EL CORREO DE LA COTIZACION NO
 * TIENE ACUSE") no es que el correo no se envie: es que nadie sabe si llego.
 * Sin una fila que lo diga, un correo que se perdio se pierde en silencio, y
 * un correo que llego no se puede distinguir de uno que no.
 *
 * Y LA MAQUINARIA ES GENERAL: el acuse habla de un `document_type` y un
 * `document_id`, no de una tabla concreta. Hoy lo usa el aviso del alta; manana
 * lo adoptara el correo de la cotizacion, sin cambiar una sola linea.
 *
 * Y EL MENSAJE ENTRA EN LA CLAVE: un documento puede tener VARIOS mensajes
 * por el mismo canal (el aviso del alta y el aviso de su caducidad), y cada
 * uno necesita su fila: si compartieran la fila, el segundo mensaje no
 * tendria donde escribir si llego, y el primero perderia su resultado. Por
 * eso la clave es (documento, canal, mensaje), y el CANAL NO SE INVENTA: el
 * canal es el TRANSPORTE, y los dos mensajes van por el correo.
 *
 * Y EL ESTADO DEL ACUSE DICE SOLO LO QUE EL TRANSPORTE SABE: `sent` (lo
 * acepto) y NUNCA `delivered`, porque no hay confirmacion de entrega. La
 * columna `delivered_at` queda en `null` siempre, y el `CHECK` del esquema lo
 * prohibe.
 *
 * Y EL RECLAMO ES ATOMICO: el estado pasa a `sending` en una sola sentencia,
 * y solo la que lo cambia envia. Dos trabajos del mismo acuse no pueden
 * mandar el mismo correo dos veces. Y EL RECLAMO TAMBIEN RECLAMA EL ACUSE
 * CUYO LEASE CADUCO: si el proceso murio en pleno envio, el acuse se queda en
 * `sending` con el lease vencido, y sin este reclamo seria un callejon sin
 * salida.
 *
 * Y LOS INTENTOS TIENEN TOPE: un acuse que falla una y otra vez no se
 * reintenta PARA SIEMPRE. Al tope, el acuse queda `dead`: no se reintenta y
 * no se pierde en silencio, queda escrito y a la vista.
 *
 * Y UN ACUSE RESUELTO NO SE TOCA: lo prohibe la base de datos (un trigger),
 * como el de `audit_logs`. Un acuse `sent` o `dead` es un HECHO.
 *
 * Y SUS FRASES SON DIAGNOSTICOS DE OPERADOR: la entrega ocurre EN SEGUNDO
 * PLANO (el trabajador de la cola, y el comando que la reprise), y su fallo
 * NO lo ve ninguna persona: lo ve el operador en la consola o en el log. Por
 * eso su frase viaja en el `detail` del codigo, que es texto libre, y no en
 * el catalogo.
 *
 * @frases diagnostico
 */
final readonly class DocumentDelivery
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

    /**
     * Se AGOTARON los intentos: el acuse no se reintenta y no se pierde en
     * silencio.
     */
    public const ESTADO_MUERTO = 'dead';

    /**
     * El TOPE de intentos AUTOMATICOS de una entrega.
     *
     * Y ES UN TOPE, NO UN INFINITO: sin el, un transporte caido reintentaria
     * cada cinco minutos, para siempre. Al tope el acuse queda `dead`, con su
     * motivo, y el reenvio es un ACTO HUMANO.
     */
    public const MAX_INTENTOS = 5;

    /**
     * El PLAZO del lease: mientras expira, un trabajo tiene el acuse.
     *
     * Y SON CINCO MINUTOS: es lo que tarda un envio de correo, y es lo que
     * tarda el reproductor en volver a mirar. Un lease mas corto haria que un
     * envio lento se duplicara; uno mas largo dejaria un acuse `sending` mas
     * tiempo sin poder reintentarse.
     */
    public const LEASE_SEGUNDOS = 300;

    public function __construct(private Connection $connection) {}

    /**
     * ABRE el acuse de un documento, un canal y un mensaje, y lo deja EN
     * ESPERA.
     *
     * Y NO HACE OTRO ACUSE DEL MISMO PAR: el `ON CONFLICT` de PostgreSQL no
     * deja dos acuses del mismo documento, canal y mensaje, que seria una
     * segunda verdad sobre la misma entrega. Y OTRO MENSAJE SI ES OTRO
     * ACUSE: el aviso del alta y el aviso de la caducidad son dos mensajes
     * del mismo documento por el mismo canal, y cada uno tiene su fila.
     *
     * Y UN ACUSE FALLIDO VUELVE A LA COLA: es lo que hace el reproductor
     * con lo que el transporte no acepto. Uno YA ENTREGADO (`sent`) NO se
     * re-arma (reenviar sin que nadie lo pida es mandar el correo dos veces)
     * y uno MUERTO tampoco (sus intentos se agotaron).
     *
     * @throws DomainException Cuando el acuse no se puede escribir.
     */
    public function abrir(string $documentType, int $documentId, string $channel, string $messageType, string $address): object
    {
        $this->connection->statement(
            <<<'SQL'
                INSERT INTO document_deliveries
                    (document_type, document_id, channel, message_type, address, status, attempts, created_at, updated_at)
                VALUES (?, ?, ?, ?, ?, ?, 0, ?, ?)
                ON CONFLICT (document_type, document_id, channel, message_type) DO NOTHING
            SQL,
            [
                $documentType,
                $documentId,
                $channel,
                $messageType,
                $address,
                self::ESTADO_PENDIENTE,
                now(),
                now(),
            ]
        );

        $acuse = $this->acuseDelDocumento($documentType, $documentId, $channel, $messageType);

        if ($acuse === null) {
            throw new DomainException(DomainErrorCode::DELIVERY_DIAGNOSTICO_ACUSE_NO_ESCRITO, [
                'document' => $documentId,
                'detail' => "El acuse de entrega del documento {$documentId} no se pudo escribir.",
            ]);
        }

        // EL RE-ARMO: lo que FALLO (y lo que esta en curso con el lease
        // caducado) vuelve a la cola. Lo demas se queda como esta.
        $this->rearmar((int) $acuse->id, $address);

        return $this->acuseDelDocumento($documentType, $documentId, $channel, $messageType) ?? $acuse;
    }

    /**
     * RE-ARMA un acuse para otro intento, y DICE SI LO HIZO.
     *
     * Y SOLO LO QUE NO ESTA RESUELTO: un acuse `sent` o `dead` es un HECHO, y
     * la base de datos prohibe editarlo (su trigger). Por eso el re-arma no
     * lo toca: un `sent` que se re-arma seria un correo enviado dos veces.
     *
     * Y LO QUE ESTA EN CURSO CON EL LEASE CADUCADO SI se re-arma: el proceso
     * murio en pleno envio, y sin esto ese acuse seria un callejon sin
     * salida. En cambio, el que lo tiene CON SU LEASE EN VIGOR no se toca:
     * ese trabajo lo tiene.
     *
     * @return bool `true` cuando el acuse quedo en espera otra vez.
     */
    public function rearmar(int $deliveryId, string $address): bool
    {
        $actualizadas = $this->connection->table('document_deliveries')
            ->where('id', $deliveryId)
            ->where(function ($consulta): void {
                $consulta->whereIn('status', [self::ESTADO_PENDIENTE, self::ESTADO_FAILED])
                    ->orWhere(function ($consulta): void {
                        // El acuse EN CURSO cuyo LEASE CADUCO: el proceso
                        // murio en pleno envio.
                        $consulta->where('status', self::ESTADO_SENDING)
                            ->whereNotNull('lease_expires_at')
                            ->where('lease_expires_at', '<', now());
                    });
            })
            ->update([
                'status' => self::ESTADO_PENDIENTE,
                'address' => $address,
                'sent_at' => null,
                'failed_at' => null,
                'failure_reason' => null,
                'lease_expires_at' => null,
                'updated_at' => now(),
            ]);

        return $actualizadas > 0;
    }

    /**
     * EL ACUSE PENDIENTE de un documento y un canal: el que no ha salido.
     *
     * Y EL QUE sea, de cualquier mensaje: el del primer envio o el de un
     * reenvio. El reproductor tiene que encontrar el que esta SIN ENVIAR, no
     * el primero que se abrio: si el reenvio quedo a medias y el primero ya
     * salio, el que hay que repetir es el reenvio.
     *
     * Y `null` cuando no hay nada pendiente: el acuse no existe (el proceso
     * murio antes de abrirlo) o el que hay ya esta resuelto.
     */
    public function acusePendiente(string $documentType, int $documentId, string $channel): ?object
    {
        return $this->connection->table('document_deliveries')
            ->where('document_type', $documentType)
            ->where('document_id', $documentId)
            ->where('channel', $channel)
            ->where(function ($consulta): void {
                $consulta->whereIn('status', [self::ESTADO_PENDIENTE, self::ESTADO_FAILED])
                    ->orWhere(function ($consulta): void {
                        $consulta->where('status', self::ESTADO_SENDING)
                            ->whereNotNull('lease_expires_at')
                            ->where('lease_expires_at', '<', now());
                    });
            })
            ->orderBy('id')
            ->first();
    }

    /**
     * RECLAMA el acuse para enviarlo.
     *
     * Y EL RECLAMO ES ATOMICO: el estado pasa a `sending` en una sola
     * sentencia, y solo la que lo cambia envia.
     *
     * Y DEVUELVE `null` cuando el acuse no se puede reclamar: ya se envio, o
     * ya lo tiene otro trabajo con su lease en vigor.
     */
    public function reclamar(int $deliveryId): ?object
    {
        $reclamado = $this->connection->table('document_deliveries')
            ->where('id', $deliveryId)
            ->where(function ($consulta): void {
                $consulta->where('status', self::ESTADO_PENDIENTE)
                    ->orWhere(function ($consulta): void {
                        // El acuse EN CURSO cuyo LEASE CADUCO: el proceso
                        // murio en pleno envio.
                        $consulta->where('status', self::ESTADO_SENDING)
                            ->whereNotNull('lease_expires_at')
                            ->where('lease_expires_at', '<', now());
                    });
            })
            ->update([
                'status' => self::ESTADO_SENDING,
                'attempts' => $this->connection->raw('attempts + 1'),
                // El LEASE: mientras expira, este trabajo tiene el acuse.
                'lease_expires_at' => now()->addSeconds(self::LEASE_SEGUNDOS),
                'updated_at' => now(),
            ]);

        if ($reclamado === 0) {
            return null;
        }

        return $this->connection->table('document_deliveries')->where('id', $deliveryId)->first();
    }

    /**
     * El ACUSE del envio: el transporte lo acepto.
     *
     * Y EL ESTADO ES `sent`, NUNCA `delivered`: no hay confirmacion de
     * entrega, asi que `delivered_at` queda en `null` y el `CHECK` del
     * esquema lo prohibe.
     *
     * @throws DomainException Cuando el acuse no existe.
     */
    public function marcarEnviado(int $deliveryId): void
    {
        $acuse = $this->acuseDe($deliveryId);

        if ($acuse === null) {
            throw new DomainException(DomainErrorCode::DELIVERY_DIAGNOSTICO_ACUSE_INEXISTENTE, [
                'delivery' => $deliveryId,
                'detail' => "El acuse de entrega {$deliveryId} no existe.",
            ]);
        }

        if (in_array((string) $acuse->status, [self::ESTADO_SENT, self::ESTADO_MUERTO], true)) {
            // UN ACUSE RESUELTO ES UN HECHO: no se toca. Y aqui no lo puede
            // tocar ni la base de datos (su trigger lo prohibe).
            return;
        }

        $this->connection->table('document_deliveries')
            ->where('id', $deliveryId)
            ->update([
                'status' => self::ESTADO_SENT,
                'sent_at' => now(),
                'failed_at' => null,
                'failure_reason' => null,
                // El lease se cae: el acuse ya no lo tiene nadie.
                'lease_expires_at' => null,
                'updated_at' => now(),
            ]);
    }

    /**
     * El ACUSE del fallo: el transporte no lo acepto, y el motivo queda.
     *
     * Y AL TOPE DE INTENTOS EL ACUSE QUEDA MUERTO: no se reintenta mas (el
     * reproductor lo saltaria) y no se pierde en silencio, queda escrito con
     * su motivo. El reenvio a mano es la unica salida, y es un acto de quien
     * esta en el mostrador.
     *
     * @throws DomainException Cuando el acuse no existe.
     */
    public function marcarFallido(int $deliveryId, string $reason): void
    {
        $acuse = $this->acuseDe($deliveryId);

        if ($acuse === null) {
            throw new DomainException(DomainErrorCode::DELIVERY_DIAGNOSTICO_ACUSE_INEXISTENTE, [
                'delivery' => $deliveryId,
                'detail' => "El acuse de entrega {$deliveryId} no existe.",
            ]);
        }

        if (in_array((string) $acuse->status, [self::ESTADO_SENT, self::ESTADO_MUERTO], true)) {
            // UN ACUSE RESUELTO ES UN HECHO: no se toca.
            return;
        }

        $motivo = $reason === ''
            ? 'El transporte no acepto el envio y no dijo por que.'
            : $reason;

        $intentos = (int) $acuse->attempts;

        if ($intentos >= self::MAX_INTENTOS) {
            $this->connection->table('document_deliveries')
                ->where('id', $deliveryId)
                ->update([
                    'status' => self::ESTADO_MUERTO,
                    'failed_at' => now(),
                    'failure_reason' => 'Se agotaron los '.$intentos.' intentos de entrega. '
                        .'Ultimo motivo: '.rtrim($motivo, '.')
                        .'. La entrega no llego: enviala a mano.',
                    'lease_expires_at' => null,
                    'updated_at' => now(),
                ]);

            return;
        }

        $this->connection->table('document_deliveries')
            ->where('id', $deliveryId)
            ->update([
                'status' => self::ESTADO_FAILED,
                'failed_at' => now(),
                'failure_reason' => $motivo,
                'lease_expires_at' => null,
                'updated_at' => now(),
            ]);
    }

    /**
     * ¿LLEGO la entrega de ese mensaje por ese canal?
     *
     * Y SOLO EL TRANSPORTE LO DICE: `sent` es lo unico que se sabe. No hay
     * confirmacion de entrega, asi que la pregunta es "lo acepto el
     * transporte", no "llego a destino".
     *
     * Y EL MENSAJE ENTRA EN LA PREGUNTA: el aviso del alta y el aviso de la
     * caducidad son dos mensajes del mismo documento, y la pregunta es de
     * CUAL de ellos.
     */
    public function llego(string $documentType, int $documentId, string $channel, string $messageType): bool
    {
        return $this->connection->table('document_deliveries')
            ->where('document_type', $documentType)
            ->where('document_id', $documentId)
            ->where('channel', $channel)
            ->where('message_type', $messageType)
            ->where('status', self::ESTADO_SENT)
            ->exists();
    }

    /**
     * El ACUSE por su identificador.
     */
    public function acuseDe(int $deliveryId): ?object
    {
        return $this->connection->table('document_deliveries')->where('id', $deliveryId)->first();
    }

    /**
     * El ACUSE de un documento, un canal y un mensaje.
     */
    public function acuseDelDocumento(string $documentType, int $documentId, string $channel, string $messageType): ?object
    {
        return $this->connection->table('document_deliveries')
            ->where('document_type', $documentType)
            ->where('document_id', $documentId)
            ->where('channel', $channel)
            ->where('message_type', $messageType)
            ->first();
    }
}
