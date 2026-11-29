<?php

namespace App\Domain\Fiscal;

use Illuminate\Database\Connection;

/**
 * El TOKEN PUBLICO del comprobante: la puerta por la que el cliente consulta
 * su comprobante.
 *
 * REGLA que fija esta clase: *la consulta publica se abre con un token opaco
 * POR DOCUMENTO*.
 *
 * Y POR QUE UN TOKEN Y NO UNA URL FIRMADA: el comprobante fiscal emitido no
 * caduca (arts. 18.9 y 18.10), asi que su consulta no puede caducar tampoco.
 * Una URL firmada caduca, y un comprobante que caduca es un comprobante que
 * el cliente no puede consultar el dia que lo necesita. Y el token es
 * REVOCABLE: basta con vaciar la columna, y el comprobante deja de
 * consultarse.
 *
 * Y POR QUE NO EL NUMERO DEL DOCUMENTO: el numero se adivina (es un
 * correlativo), y un comprobante que se consulta por un numero adivinable no
 * es una puerta. El token son 32 BYTES aleatorios codificados en base64 (43
 * caracteres): opaco, y distinto en cada documento.
 *
 * Y SE ACUNA AL CREAR EL BORRADOR, no al emitir: el QR va IMPRESO en el
 * papel, y el papel se encola DESPUES de la emision. Un token acuñado al
 * emitir podria cambiar entre el papel y la consulta, y el papel-impreso que
 * no lleva a ningun sitio es un papel que no sirve.
 *
 * Y LA URL ES ABSOLUTA, con `config('app.url')`: el QR del papel lleva una
 * direccion completa, y una direccion relativa no se puede escanear desde un
 * papel.
 */
final readonly class PublicReceiptToken
{
    /**
     * Los BYTES de entropia del token.
     *
     * 32 bytes son 43 caracteres en base64 (sin relleno), y caben de sobra en
     * la columna de 64 caracteres.
     */
    private const BYTES = 32;

    /**
     * La RUTA de la consulta publica.
     */
    public const RUTA = '/comprobante';

    public function __construct(private Connection $connection) {}

    /**
     * El token del documento, acuñado si no lo tiene.
     *
     * Es IDEMPOTENTE: un documento que ya tiene token conserva el suyo, y el
     * QR del papel no cambia. Y la acuñacion es ATOMICA: si dos procesos
     * compiten, gana el primero que escribe, y el segundo USA el token que
     * quedo (su URL habria sido una puerta muerta).
     */
    public function ensure(int $documentId): string
    {
        $token = $this->tokenDe($documentId);

        if ($token !== null) {
            return $token;
        }

        $nuevo = $this->nuevo();

        $escrito = $this->connection->table('fiscal_documents')
            ->where('id', $documentId)
            ->where(function ($consulta): void {
                $consulta->whereNull('public_token')
                    ->orWhere('public_token', '');
            })
            ->update([
                'public_token' => $nuevo,
                // La URL ABSOLUTA de la consulta, y lo que el QR codifica.
                'qr_url' => $this->url($nuevo),
                'qr_content' => $this->url($nuevo),
                'updated_at' => now(),
            ]);

        if ($escrito > 0) {
            return $nuevo;
        }

        // Otro proceso lo acuno antes: se usa el suyo.
        $token = $this->tokenDe($documentId);

        if ($token === null) {
            throw new \RuntimeException(
                "El documento fiscal {$documentId} no existe: no se puede acuñar su token publico."
            );
        }

        return $token;
    }

    /**
     * La URL PUBLICA de un token: la direccion completa de la consulta.
     */
    public function url(string $token): string
    {
        return rtrim((string) config('app.url'), '/').self::RUTA.'/'.$token;
    }

    /**
     * El DOCUMENTO con ese token, o `null` si no hay ninguno.
     *
     * Y NO FILTRA POR ESTADO: el filtro lo pone quien llama. Un documento que
     * no esta emitido no se consulta (es un 404), pero el token existe y se
     * revoca vaciandolo.
     */
    public function resolve(string $token): ?object
    {
        if (trim($token) === '') {
            return null;
        }

        return $this->connection->table('fiscal_documents')
            ->where('public_token', $token)
            ->first();
    }

    /**
     * El token que tiene el documento, si tiene alguno.
     */
    private function tokenDe(int $documentId): ?string
    {
        $token = $this->connection->table('fiscal_documents')
            ->where('id', $documentId)
            ->value('public_token');

        if (! is_string($token) || trim($token) === '') {
            return null;
        }

        return $token;
    }

    /**
     * Un token NUEVO: bytes aleatorios en base64 URL-safe, sin relleno.
     */
    private function nuevo(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(self::BYTES)), '+/', '-_'), '=');
    }
}
