<?php

namespace App\Domain\Inventory;

use Illuminate\Database\Connection;

/**
 * El NUMERO de la transferencia: su IDENTIFICADOR.
 *
 * REGLA que fija esta clase: *el numero de una transferencia es del v2 y no
 * se repite*. No viene del legacy (alli el identificador era la referencia
 * que tecleaba el usuario, y una compra por articulo), y no es un contador
 * de la tabla: se reparte con la SECUENCIA de PostgreSQL (`nextval`), que es
 * atomica. Dos Transfers simultaneos no se pueden llevar el mismo numero, y
 * el indice unico de la columna es la ultima red.
 *
 * Y EL FORMATO es `TR-` y seis digitos: el prefijo dice que es una
 * transferencia (a primera vista, sin leer la pantalla) y los digitos la
 * ordenan. El numero se escribe con ceros a la izquierda para que el orden
 * lexicografico sea el orden real, que es lo que hace legible una lista.
 *
 * Y LOS HUECOS NO SON UN PROBLEMA: la secuencia no se devuelve (un `nextval`
 * dentro de una transaccion que se revierte deja un hueco). Un numero de
 * transferencia no es un correlativo FISCAL: no lo publica una imprenta ni
 * una autoridad, y el hueco no quema nada. Los correlativos fiscales si son
 * irrecuperables (ADR-0001), y por eso viven en otro sitio.
 *
 * @frases copy
 */
final readonly class TransferNumber
{
    /**
     * El PREFIJO del numero de la transferencia.
     */
    public const PREFIJO = 'TR-';

    /**
     * Los DIGITOS del numero, despues del prefijo.
     */
    private const DIGITOS = 6;

    /**
     * La SECUENCIA que reparte los numeros.
     *
     * Y EL NOMBRE va en la consulta y no como parametro: `nextval` espera un
     * `regclass`, y un parametro llega como texto. El nombre es de ESTA
     * clase (no lo escribe nadie) y la migracion que la crea es la que la
     * nombra.
     */
    private const SECUENCIA = 'transfer_number_seq';

    public function __construct(private Connection $connection) {}

    /**
     * Un NUMERO LIBRE: el siguiente de la secuencia.
     */
    public function generate(): string
    {
        $valor = $this->connection->selectOne("SELECT nextval('".self::SECUENCIA."') AS valor");

        $numero = (int) ($valor->valor ?? 0);

        return self::PREFIJO.str_pad((string) $numero, self::DIGITOS, '0', STR_PAD_LEFT);
    }
}
