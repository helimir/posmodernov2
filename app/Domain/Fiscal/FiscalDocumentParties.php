<?php

namespace App\Domain\Fiscal;

use App\Domain\Exceptions\DomainErrorCode;
use App\Domain\Exceptions\DomainException;
use Illuminate\Database\Connection;

/**
 * Las PARTES del comprobante fiscal: quien emite y quien recibe.
 *
 * REGLA que fija esta clase: *un comprobante fiscal sin emisor, sin receptor
 * y sin lineas NO es un comprobante*.
 *
 * La tabla `fiscal_document_parties` existe desde M22, pero NADIE la
 * escribia: el documento se emitia sin saber quien emitia ni quien
 * recibia, y el comprobante no se podia construir. Esta clase la escribe.
 *
 * LAS PARTES SON UN DATO, NO UN CALCULO: el emisor es la TIENDA (su nombre,
 * su domicilio y su inscripcion fiscal primaria) y el receptor es el CLIENTE
 * (su nombre, su documento y su domicilio). Si la venta no tiene cliente, el
 * receptor es el CONSUMIDOR FINAL: su nombre es un TOKEN DEL PERFIL, y su
 * IDENTIFICATIVO (la cedula o el pasaporte) es el que DECLARO quien cobro. Si
 * el perfil no declara el token, no hay receptor, porque un nombre inventado
 * es peor que un hueco.
 *
 * Y EL HUECO SE VE: una tienda sin inscripcion fiscal emite un comprobante
 * sin identificativo fiscal, y eso es un dato que falta, no un dato que se
 * pueda rellenar con un literal.
 *
 * LA ESCRITURA ES IDEMPOTENTE: `fiscal_document_parties` tiene UNIQUE en
 * `(fiscal_document_id, role)`, asi que un reintento de emision NO puede
 * duplicar las partes. Se resuelve con el `ON CONFLICT` de PostgreSQL, que
 * actualiza la fila existente en vez de insertar una segunda.
 *
 * LIMITACION CONOCIDA â€” EL TIPO DEL IDENTIFICATIVO DEL RECEPTOR: el POS NO
 * distingue un RIF de una cedula, porque el cliente tiene un unico campo
 * `tax_id` (su documento). Por eso el tipo del receptor es el que DECLARA EL
 * PERFIL para el identificativo del PAIS, y no uno que se adivine. Distinguir
 * RIF de cedula en el cliente es un CAMPO MAS del cliente, no una regla que se
 * pueda adivinar: adivinarla seria afirmar un dato que nadie ha verificado.
 *
 * EL VOCABULARIO DE LOS TIPOS ES DEL ESQUEMA, Y NO DEL CODIGO: los tipos
 * admitidos estan en la restriccion de la columna, y el codigo los PREGUNTA
 * a la base de datos en vez de repetirlos. Repetirlos seria un literal de
 * pais en el dominio, y el nombre de un tipo de identificativo fiscal ES un
 * nombre de pais (el mismo identificativo se llama de una manera y de otra en
 * cada pais).
 */
final readonly class FiscalDocumentParties
{
    /**
     * La clave del token del perfil que declara el nombre del CONSUMIDOR
     * FINAL: el receptor de una venta sin cliente.
     */
    public const TOKEN_CONSUMIDOR_FINAL = 'final_consumer_name';

    /**
     * El tipo que significa "un identificativo de un tipo que no se
     * reconoce". No es un tipo de pais: es el comodin del esquema.
     */
    private const TIPO_DESCONOCIDO = 'other';

    public function __construct(private Connection $connection) {}

    /**
     * Escribe las PARTES del documento, de forma IDEMPOTENTE.
     *
     * @param  int  $documentId  El documento fiscal.
     * @param  int  $saleId  La venta que lo origino.
     *
     * @throws DomainException Cuando el documento o la venta no existen.
     */
    public function write(int $documentId, int $saleId): void
    {
        $document = $this->connection->table('fiscal_documents')->where('id', $documentId)->first();

        if ($document === null) {
            throw new DomainException(DomainErrorCode::FISCAL_DOCUMENTO_INEXISTENTE, ['document' => $documentId]);
        }

        $sale = $this->connection->table('sales')->where('id', $saleId)->first();

        if ($sale === null) {
            throw new DomainException(DomainErrorCode::FISCAL_VENTA_INEXISTENTE, ['sale' => $saleId]);
        }

        // 1. El EMISOR: la tienda y su inscripcion fiscal primaria.
        $this->escribe($documentId, 'issuer', $this->emisor($document));

        // 2. El RECEPTOR: el cliente, o el consumidor final si la venta no
        //    tiene cliente. Sin nombre no hay receptor: el hueco se ve.
        $receptor = $this->receptor($document, $sale);

        if ($receptor !== null) {
            $this->escribe($documentId, 'receiver', $receptor);
        }
    }

    /**
     * El EMISOR: la tienda, con su identificativo fiscal y su domicilio.
     *
     * @return array{name: string, fiscal_id: string|null, fiscal_id_kind: string|null, address: string|null}
     */
    private function emisor(object $document): array
    {
        $storeId = (int) $document->store_id;

        $store = $this->connection->table('stores')->where('id', $storeId)->first();

        if ($store === null) {
            throw new DomainException(DomainErrorCode::FISCAL_TIENDA_INEXISTENTE, ['store' => $storeId]);
        }

        $inscripcion = $this->connection->table('store_fiscal_registrations')
            ->where('store_id', $storeId)
            ->where('is_primary', true)
            ->orderBy('id')
            ->first();

        return [
            'name' => (string) $store->name,
            // Sin inscripcion NO hay identificativo fiscal: el hueco se ve.
            'fiscal_id' => $inscripcion === null || $inscripcion->tax_id === null
                ? null
                : (string) $inscripcion->tax_id,
            'fiscal_id_kind' => $inscripcion === null
                ? null
                : $this->tipoDeIdentificativo($inscripcion->tax_id_scheme),
            'address' => $store->address === null ? null : (string) $store->address,
        ];
    }

    /**
     * El RECEPTOR: el cliente de la venta, o el consumidor final.
     *
     * @return array{name: string, fiscal_id: string|null, fiscal_id_kind: string|null, address: string|null}|null
     */
    private function receptor(object $document, object $sale): ?array
    {
        if ($sale->customer_id !== null) {
            $customer = $this->connection->table('customers')->where('id', $sale->customer_id)->first();

            if ($customer === null) {
                throw new DomainException(DomainErrorCode::FISCAL_CLIENTE_INEXISTENTE, ['customer' => (int) $sale->customer_id]);
            }

            $documento = $customer->tax_id === null ? null : (string) $customer->tax_id;

            return [
                'name' => (string) $customer->name,
                'fiscal_id' => $documento,
                // El POS NO distingue un RIF de una cedula: el cliente tiene
                // un unico campo de documento. Es una LIMITACION, y se dice
                // aqui para que no se lea como una regla del pais. El tipo
                // que se declara es el que declara el PERFIL para el
                // identificativo del pais: se dice lo que el sistema sabe,
                // y no lo que no sabe.
                'fiscal_id_kind' => $documento === null
                    ? null
                    : $this->tipoDeIdentificativo($this->esquemaDelPerfil($document)),
                'address' => $customer->address === null ? null : (string) $customer->address,
            ];
        }

        // Sin cliente, el receptor es el CONSUMIDOR FINAL: su NOMBRE es un
        // token del perfil, y su IDENTIFICATIVO (la cedula o el pasaporte) es
        // el que DECLARO quien cobro. El tipo NO se deduce del formato del
        // documento: deducirlo seria adivinar.
        $documento = $this->documentoDelConsumidorFinal($sale);

        $nombre = $this->token($document, self::TOKEN_CONSUMIDOR_FINAL);

        // Sin token, el nombre del consumidor final NO se inventa: si hay
        // documento, el propio documento es lo que se sabe de el, y se usa
        // como nombre. Sin token y sin documento, no hay receptor: un nombre
        // inventado es peor que un hueco.
        if ($nombre === null) {
            $nombre = $documento === null ? null : $documento['document'];
        }

        if ($nombre === null) {
            return null;
        }

        return [
            'name' => $nombre,
            'fiscal_id' => $documento === null ? null : $documento['document'],
            'fiscal_id_kind' => $documento === null ? null : $documento['kind'],
            'address' => null,
        ];
    }

    /**
     * El DOCUMENTO del consumidor final de la venta, tal como lo declaro
     * quien cobro.
     *
     * Y EL TIPO LO DECLARA EL LLAMANTE: el documento y su tipo viajan en la
     * cabecera de la venta (`final_consumer_document` y
     * `final_consumer_document_kind`), y aqui se leen tal cual. El sistema no
     * deduce el tipo del formato del documento, porque adivinar seria
     * afirmar un dato que nadie ha verificado.
     *
     * @return array{document: string, kind: string}|null
     */
    private function documentoDelConsumidorFinal(object $sale): ?array
    {
        $documento = $sale->final_consumer_document ?? null;

        if ($documento === null) {
            return null;
        }

        $texto = trim((string) $documento);

        if ($texto === '') {
            return null;
        }

        $tipo = trim((string) ($sale->final_consumer_document_kind ?? ''));

        if ($tipo === '') {
            return null;
        }

        return ['document' => $texto, 'kind' => $tipo];
    }

    /**
     * El TIPO del identificativo fiscal, tal como lo declara el ESQUEMA de
     * la inscripcion.
     *
     * El esquema es un DATO de la tienda (`tax_id_scheme`), y puede venir
     * como el tipo pelado o como un esquema con prefijo. Se comparan las
     * PARTES del esquema, no el esquema entero, contra el VOCABULARIO que
     * admite la columna, y lo que no se reconoce es el tipo DESCONOCIDO: un
     * tipo desconocido se declara como desconocido, no se adivina.
     */
    private function tipoDeIdentificativo(mixed $esquema): ?string
    {
        if (! is_string($esquema) || trim($esquema) === '') {
            return null;
        }

        $vocabulario = (new FiscalIdKinds($this->connection))->admitidos();

        if ($vocabulario === []) {
            return null;
        }

        $normalizado = mb_strtolower(trim($esquema));

        foreach ($vocabulario as $tipo) {
            if ($tipo !== self::TIPO_DESCONOCIDO && str_contains($normalizado, mb_strtolower($tipo))) {
                return $tipo;
            }
        }

        return in_array(self::TIPO_DESCONOCIDO, $vocabulario, true)
            ? self::TIPO_DESCONOCIDO
            : null;
    }

    /**
     * El ESQUEMA del identificativo fiscal que declara el PERFIL.
     *
     * Es el dato del perfil que dice de que tipo de identificador es el del
     * pais, y es la unica fuente admisible para el tipo del receptor: el
     * cliente tiene un unico campo de documento, y el sistema no puede
     * distinguir un tipo de otro.
     */
    private function esquemaDelPerfil(object $document): ?string
    {
        $esquema = $this->connection->table('fiscal_profiles')
            ->where('id', (int) $document->fiscal_profile_id)
            ->value('id_scheme_code');

        return $esquema === null ? null : (string) $esquema;
    }

    /**
     * Un TOKEN del perfil fiscal.
     *
     * Un token declarado y VACIO es lo mismo que un token que NO EXISTE: los
     * dos significan "el perfil no lo declara". Un nombre vacio no es un
     * nombre, y un receptor con el nombre vacio es un hueco que PARECE un
     * nombre: el hueco se ve o no se ve, pero nunca finge.
     */
    private function token(object $document, string $clave): ?string
    {
        $valor = $this->connection->table('fiscal_profile_fields')
            ->where('fiscal_profile_id', (int) $document->fiscal_profile_id)
            ->where('key', $clave)
            ->value('value');

        if ($valor === null) {
            return null;
        }

        $texto = trim((string) $valor);

        return $texto === '' ? null : $texto;
    }

    /**
     * Escribe UNA parte, de forma IDEMPOTENTE.
     *
     * El `ON CONFLICT` es lo que hace idempotente la escritura: la UNIQUE
     * `(fiscal_document_id, role)` no deja insertar una segunda parte del
     * mismo rol, y el conflicto actualiza la que ya hay. Un reintento de
     * emision NO puede dejar dos emisores.
     *
     * @param  array{name: string, fiscal_id: string|null, fiscal_id_kind: string|null, address: string|null}  $parte
     */
    private function escribe(int $documentId, string $rol, array $parte): void
    {
        $this->connection->statement(
            <<<'SQL'
                INSERT INTO fiscal_document_parties
                    (fiscal_document_id, role, name, fiscal_id, fiscal_id_kind, address, created_at, updated_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                ON CONFLICT (fiscal_document_id, role) DO UPDATE SET
                    name = EXCLUDED.name,
                    fiscal_id = EXCLUDED.fiscal_id,
                    fiscal_id_kind = EXCLUDED.fiscal_id_kind,
                    address = EXCLUDED.address,
                    updated_at = EXCLUDED.updated_at
            SQL,
            [
                $documentId,
                $rol,
                $parte['name'],
                $parte['fiscal_id'],
                $parte['fiscal_id_kind'],
                $parte['address'],
                now(),
                now(),
            ]
        );
    }
}
