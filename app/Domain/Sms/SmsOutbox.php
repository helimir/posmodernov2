<?php

namespace App\Domain\Sms;

use App\Domain\Exceptions\DomainErrorCode;
use App\Domain\Exceptions\DomainException;
use DateTimeInterface;
use Illuminate\Database\Connection;

/**
 * EL OUTBOX del SMS: la fila que se encola y el trabajo que la reclama.
 *
 * REGLA que fija esta clase: *el SMS se ESCRIBE primero y se ENVIA despues*.
 * Y el envio es de SEGUNDO PLANO: lo hace el trabajador de la cola, y un
 * comando (`ops:deliver-sms`) lo reintenta.
 *
 * Y POR QUE ES UN OUTBOX y no un envio en la peticion: un mostrador que
 * espera a Twilio es un mostrador que se cuelga cuando Twilio se cae; y un
 * envio que se pierde porque el proceso murio a mitad es un envio que NADIE
 * sabe que fallo (ADR-0009).
 *
 * Y EL RECLAMO ES ATOMICO: el estado pasa a `sending` en una sola sentencia, y
 * solo la que lo cambia envia. Dos trabajos del mismo mensaje no pueden
 * mandar el mismo SMS dos veces.
 *
 * Y LOS INTENTOS TIENEN TOPE: al tope el mensaje queda `dead`, con su motivo
 * escrito y a la vista. Un envio que se reintenta para siempre golpea un
 * transporte caido cada cinco minutos, y uno que se pierde en silencio es un
 * envio que nadie sabe que fallo. Reenviarlo es un ACTO HUMANO.
 *
 * Y LAS CREDENCIALES NO SE RESUELVEN AQUI: se resuelven cuando el mensaje se
 * ENVIA, que es cuando hacen falta. Un secreto ausente no es un error de
 * arranque (el canal fiscal local tampoco los tiene), y el que las necesita
 * lo dice cuando las pide.
 *
 * @frases copy, diagnostico
 */
final readonly class SmsOutbox
{
    /**
     * El TOPE de intentos AUTOMATICOS de un envio.
     *
     * Y ES UN TOPE, NO UN INFINITO: sin el, un transporte caido reintentaria
     * cada cinco minutos, para siempre. Al tope el mensaje queda `dead`, con su
     * motivo, y el reenvio es un acto humano.
     */
    public const MAX_INTENTOS = 5;

    /**
     * El PLAZO del lease: mientras expira, un trabajo tiene el mensaje.
     *
     * Y SON CINCO MINUTOS: es lo que tarda un envio, y es lo que tarda el
     * reproductor en volver a mirar. Un lease mas corto haria que un envio
     * lento se duplicara; uno mas largo dejaria un mensaje `sending` mas tiempo
     * sin poder reintentarse.
     */
    public const LEASE_SEGUNDOS = 300;

    public function __construct(private Connection $connection) {}

    /**
     * ENCOLA un SMS: escribe la fila y la deja EN ESPERA.
     *
     * Y EL NUMERO SE VALIDA AQUI, y no en el transporte: un SMS sin numero no
     * es un SMS, y un numero con letras no va a llegar a ningun telefono. La
     * validacion del DOMINIO es la que evita que el outbox se llene de
     * mensajes que no van a salir.
     *
     * Y EL TEXTO LLEVA YA COMPUESTO: el texto de una plantilla se compone
     * antes de encolar (con sus datos del cliente), y lo que se guarda en la
     * fila es el texto que se va a mandar. Un SMS que compone su texto al
     * enviarlo mandaria los datos de HOY, no los del dia en que se encolo.
     *
     * Y EL TRANSPORTE POR DEFECTO es el PRIMERO ACTIVO del catalogo (el
     * local, que no sale a la red), y el que se pide tiene que existir y estar
     * encendido.
     *
     * @throws DomainException Cuando el numero, el texto, el transporte o la
     *                         plantilla no sirven.
     */
    public function encolar(
        string $numero,
        string $cuerpo,
        ?string $nombre = null,
        ?string $transporte = null,
        ?int $plantillaId = null,
        ?int $tiendaId = null,
        ?DateTimeInterface $programadoPara = null,
    ): int {
        $numero = trim($numero);

        if ($numero === '') {
            throw new DomainException(DomainErrorCode::SMS_SIN_NUMERO);
        }

        if (! self::esNumeroDeTelefono($numero)) {
            throw new DomainException(DomainErrorCode::SMS_NUMERO_INVALIDO, [
                'number' => $numero,
            ]);
        }

        $cuerpo = trim($cuerpo);

        if ($cuerpo === '') {
            throw new DomainException(DomainErrorCode::SMS_TEXTO_VACIO);
        }

        $proveedorId = $this->proveedor($transporte);

        if ($plantillaId !== null) {
            $this->plantilla($plantillaId);
        }

        return (int) $this->connection->table('sms_messages')->insertGetId([
            'store_id' => $tiendaId,
            'sms_provider_id' => $proveedorId,
            'message_template_id' => $plantillaId,
            'mobile_number' => $numero,
            'recipient_name' => $nombre !== null ? trim($nombre) : null,
            'body' => $cuerpo,
            'status' => SmsStatus::Pending->value,
            'scheduled_at' => $programadoPara,
            'sent_at' => null,
            'attempts' => 0,
            'response' => null,
            'lease_expires_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * RECLAMA un mensaje para enviarlo.
     *
     * Y EL RECLAMO ES ATOMICO: el estado pasa a `sending` en una sola
     * sentencia, y solo la que lo cambia envia.
     *
     * Y RECLAMA TAMBIEN EL FALLIDO, y no hace falta rearmarlo antes: el
     * reproductor no tiene que hacer dos pasos, y ningun reproductor que se
     * olvide del primero deja los mensajes sin salir.
     *
     * Y DEVUELVE `null` cuando el mensaje no se puede reclamar: ya se envio, o
     * ya lo tiene otro trabajo con su lease en vigor.
     *
     * Y EL EN CURSO CON EL LEASE CADUCADO SI SE RECLAMA: el proceso murio en
     * pleno envio, y sin este reclamo seria un callejon sin salida.
     */
    public function reclamar(int $mensajeId): ?object
    {
        $reclamado = $this->connection->table('sms_messages')
            ->where('id', $mensajeId)
            ->where(function ($consulta): void {
                $consulta->whereIn('status', [SmsStatus::Pending->value, SmsStatus::Failed->value])
                    ->orWhere(function ($consulta): void {
                        $consulta->where('status', SmsStatus::Sending->value)
                            ->whereNotNull('lease_expires_at')
                            ->where('lease_expires_at', '<', now());
                    });
            })
            ->update([
                'status' => SmsStatus::Sending->value,
                'attempts' => $this->connection->raw('attempts + 1'),
                // El lease: mientras expira, este trabajo tiene el mensaje.
                'lease_expires_at' => now()->addSeconds(self::LEASE_SEGUNDOS),
                // Y LO QUE RESPONDIO EL TRANSPORTE SE CAE: el mensaje vuelve
                // a estar EN CURSO, sin resultado.
                'sent_at' => null,
                'response' => null,
                'updated_at' => now(),
            ]);

        if ($reclamado === 0) {
            return null;
        }

        return $this->connection->table('sms_messages')->where('id', $mensajeId)->first();
    }

    /**
     * El mensaje ENVIADO: el transporte lo acepto.
     *
     * Y LO QUE RESPONDIO EL TRANSPORTE SE ESCRIBE SIEMPRE: sin el, el envio no
     * se puede auditar (su identificador es lo que dice que salio).
     *
     * @throws DomainException Cuando el mensaje no existe.
     */
    public function marcarEnviado(int $mensajeId, string $respuesta): void
    {
        $mensaje = $this->mensaje($mensajeId);

        if (in_array((string) $mensaje->status, [SmsStatus::Sent->value, SmsStatus::Dead->value], true)) {
            // UN MENSAJE RESUELTO ES UN HECHO: no se toca.
            return;
        }

        $this->connection->table('sms_messages')
            ->where('id', $mensajeId)
            ->update([
                'status' => SmsStatus::Sent->value,
                'sent_at' => now(),
                'response' => $respuesta,
                'lease_expires_at' => null,
                'updated_at' => now(),
            ]);
    }

    /**
     * El mensaje FALLIDO: el transporte no lo acepto, y el motivo queda.
     *
     * Y AL TOPE DE INTENTOS EL MENSAJE QUEDA MUERTO: no se reintenta mas (el
     * reproductor lo saltaria) y no se pierde en silencio, queda escrito con su
     * motivo. El reenvio a mano es la unica salida, y es un acto de quien esta
     * en el mostrador.
     *
     * @throws DomainException Cuando el mensaje no existe.
     */
    public function marcarFallido(int $mensajeId, string $motivo): void
    {
        $mensaje = $this->mensaje($mensajeId);

        if (in_array((string) $mensaje->status, [SmsStatus::Sent->value, SmsStatus::Dead->value], true)) {
            // UN MENSAJE RESUELTO ES UN HECHO: no se toca.
            return;
        }

        $agotados = ((int) $mensaje->attempts) >= self::MAX_INTENTOS;

        $this->connection->table('sms_messages')
            ->where('id', $mensajeId)
            ->update([
                'status' => $agotados ? SmsStatus::Dead->value : SmsStatus::Failed->value,
                'response' => $motivo,
                'lease_expires_at' => null,
                'updated_at' => now(),
            ]);
    }

    /**
     * Los mensajes PENDIENTES de envio: los que el reproductor reclama.
     *
     * Y SON LOS QUE NO HAN SALIDO todavia: los `pending` (nunca salieron) y los
     * `failed` (el transporte los rechazo). Y NO son los `sending` con el lease
     * en vigor (los tiene un trabajo) ni los resueltos (`sent` y `dead`: un
     * envio que salio no se vuelve a mandar, y uno que agoto sus intentos no se
     * reintenta solo).
     *
     * Y EL PROGRAMADO se respeta: un mensaje con hora no sale antes de ella.
     *
     * @return list<int>
     */
    public function pendientes(): array
    {
        return $this->connection->table('sms_messages')
            ->whereIn('status', [SmsStatus::Pending->value, SmsStatus::Failed->value])
            ->where(function ($consulta): void {
                $consulta->whereNull('scheduled_at')
                    ->orWhere('scheduled_at', '<=', now());
            })
            ->orderBy('id')
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->all();
    }

    /**
     * Los mensajes MUERTOS: los que AGOTARON sus intentos.
     *
     * Y NO SON TRABAJO PENDIENTE: no se reintentan solos. Se dicen, porque un
     * envio que se agota y no se ve es un envio que se pierde en silencio, y
     * el reenvio es un ACTO HUMANO.
     *
     * @return list<int>
     */
    public function muertos(): array
    {
        return $this->connection->table('sms_messages')
            ->where('status', SmsStatus::Dead->value)
            ->orderBy('id')
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->all();
    }

    /**
     * REENVIA un mensaje: lo devuelve a la cola.
     *
     * Y SOLO SE REENVIA LO QUE FALLO O SE AGOTO: un mensaje `sent` es un HECHO
     * (el transporte lo acepto) y reenviarlo seria mandar dos veces el mismo
     * mensaje sin que nadie lo pidiera ✗.
     *
     * Y LOS INTENTOS NO SE BORRAN: el numero de intentos es parte de la
     * traza ✗, y un reenvio del hombre es UN intento mas ✗ (no un comienzo
     * desde cero ✗). El tope sigue mandando ✗: si vuelve a fallar, el mensaje
     * muere otra vez ✗ ✗.
     *
     * @throws DomainException Cuando el mensaje no existe o ya se envio.
     */
    public function reenviar(int $mensajeId): void
    {
        $mensaje = $this->mensaje($mensajeId);

        if (! SmsStatus::from((string) $mensaje->status)->esReenviable()) {
            throw new DomainException(DomainErrorCode::SMS_MENSAJE_NO_REENVIABLE, [
                'message' => $mensajeId,
                'status' => (string) $mensaje->status,
            ]);
        }

        $this->connection->table('sms_messages')
            ->where('id', $mensajeId)
            ->update([
                'status' => SmsStatus::Pending->value,
                'response' => null,
                'sent_at' => null,
                'lease_expires_at' => null,
                'updated_at' => now(),
            ]);
    }

    /**
     * El mensaje, o un ERROR.
     *
     * @throws DomainException Cuando el mensaje no existe.
     */
    private function mensaje(int $mensajeId): object
    {
        $mensaje = $this->connection->table('sms_messages')->where('id', $mensajeId)->first();

        if ($mensaje === null) {
            throw new DomainException(DomainErrorCode::SMS_DIAGNOSTICO_MENSAJE_INEXISTENTE, [
                'message' => $mensajeId,
                'detail' => "El mensaje de SMS {$mensajeId} no existe.",
            ]);
        }

        return $mensaje;
    }

    /**
     * El TRANSPORTE del mensaje: el que se pide, o el primero encendido.
     *
     * @throws DomainException Cuando el transporte no existe o esta apagado.
     */
    private function proveedor(?string $codigo): int
    {
        if ($codigo === null || trim($codigo) === '') {
            $porDefecto = $this->connection->table('sms_providers')
                ->where('status', true)
                ->orderBy('sort_order')
                ->orderBy('id')
                ->first();

            if ($porDefecto === null) {
                throw new DomainException(DomainErrorCode::SMS_SIN_TRANSPORTE);
            }

            return (int) $porDefecto->id;
        }

        $codigo = trim($codigo);

        $fila = $this->connection->table('sms_providers')->where('code', $codigo)->first();

        if ($fila === null) {
            throw new DomainException(DomainErrorCode::SMS_PROVEEDOR_INEXISTENTE, [
                'provider' => $codigo,
            ]);
        }

        if (! (bool) $fila->status) {
            throw new DomainException(DomainErrorCode::SMS_PROVEEDOR_INACTIVO, [
                'provider' => $codigo,
            ]);
        }

        return (int) $fila->id;
    }

    /**
     * La PLANTILLA del mensaje, si la hay.
     *
     * @throws DomainException Cuando la plantilla no existe.
     */
    private function plantilla(int $plantillaId): void
    {
        $existe = $this->connection->table('message_templates')->where('id', $plantillaId)->exists();

        if (! $existe) {
            throw new DomainException(DomainErrorCode::SMS_SIN_PLANTILLA, [
                'template' => $plantillaId,
            ]);
        }
    }

    /**
     * ¿Es un NUMERO DE TELEFONO?
     *
     * Y SE PERMITE lo que se escribe: el prefijo internacional, los espacios,
     * los guiones y los parentesis. Y NO se permite nada mas: un numero con
     * letras no va a llegar a ningun telefono, y un outbox lleno de mensajes
     * imposibles es un outbox que no dice nada.
     */
    private static function esNumeroDeTelefono(string $numero): bool
    {
        if (strlen($numero) > 20) {
            return false;
        }

        $limpio = preg_replace('/[\s\-().]/', '', $numero) ?? '';

        return preg_match('/^\+?\d{7,15}$/', $limpio) === 1;
    }
}
