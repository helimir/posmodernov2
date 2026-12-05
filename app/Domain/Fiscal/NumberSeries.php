<?php

namespace App\Domain\Fiscal;

use App\Domain\Exceptions\DomainErrorCode;
use App\Domain\Exceptions\DomainException;
use Illuminate\Database\ConnectionInterface;

/**
 * Reserva atómica del siguiente número de una serie fiscal.
 *
 * El número se obtiene en la MISMA sentencia que toma el bloqueo de fila
 * (`UPDATE … RETURNING`): nunca se deriva de `rowCount()` ni de la lectura
 * del "último registro", que es el defecto del legacy
 * (`_inc/helper/invoice.php:95-109`) — con dos cajas simultáneas, dos
 * documentos recibían el mismo correlativo.
 *
 * Y EL NUMERO Y SU TRAZA SON LA MISMA UNIDAD (F3-09): la sentencia que toma
 * el numero es la MISMA que deja la traza (`fiscal_document_reservations`),
 * con un `WITH` de PostgreSQL. No hay ningun instante en el que el numero
 * este tomado y la traza no exista: un numero quemado SIN traza es un hueco
 * DEFINITIVO en el libro de la numeracion (SNAT/2026/00093 arts. 8.2, 21, 27),
 * porque no se sabe quien lo tomo ni de que venta era.
 *
 * EL PRECIO DE LA ATOMICIDAD: una reserva que se hace FUERA de la
 * transaccion del llamante (el camino fiscal: `ControlNumberGenerator` y
 * `DerivedDocumentService` reservan asi) se AUTOCOMMITTEA, y entonces su
 * numero se quema CON su traza. Eso es lo unico que se puede garantizar, y
 * es preferible a un numero quemado sin traza. DENTRO de la transaccion del
 * llamante NO se autocommittea: la sentencia forma parte de ella, y un
 * rollback devuelve el numero.
 *
 * La reserva NO usa `SKIP LOCKED` (a diferencia del FIFO de stock): aquí se
 * ESPERA y se falla con timeout, porque saltarse la fila repartiría el
 * correlativo al azar.
 *
 * La transacción es la del llamante: un rollback devuelve el número y una
 * anulación lo deja consumido (`voided_at`).
 *
 * Y SUS FRASES SON COPY DE PANTALLA: las ve el CAJERO en el mostrador (el
 * correlativo se reserva al cobrar, y el rango autorizado agotado se ve
 * AHORA), y por eso salen del CATALOGO y no del codigo. El CRITERIO es el de
 * QUIEN LEE EL TEXTO: una frase que una persona puede leer en una pantalla es
 * copy; una frase que solo ve el operador en la consola o en el log es un
 * diagnostico (y vive en el `detail` del codigo).
 *
 * @frases copy
 */
final class NumberSeries
{
    public function __construct(private readonly ConnectionInterface $connection) {}

    /**
     * Reserva el siguiente número de la serie y deja la traza de la reserva.
     *
     * @throws DomainException cuando el rango autorizado está agotado.
     */
    public function reserve(int $seriesId, ?int $reservedBy = null): int
    {
        // UNA SENTENCIA: la que avanza la serie Y la que deja la traza.
        //
        // El `WITH` de PostgreSQL encadena las dos: el `UPDATE` toma el
        // bloqueo de fila y devuelve el numero reservado, y el `INSERT`
        // escribe la traza con lo que el `UPDATE` devolvio. Si la traza no se
        // puede escribir (una clave foranea que no se cumple, por ejemplo),
        // la sentencia ENTERA falla y el numero NO se quema.
        //
        // El rol se copia de la fila que la sentencia bloqueo, no de un
        // literal del codigo.
        $reserved = $this->connection->selectOne(
            'WITH reservado AS (
                UPDATE fiscal_series
                    SET next_number = next_number + 1
                  WHERE id = ?
                    AND next_number <= to_number
                RETURNING next_number - 1 AS reserved_number, id, series_role
             )
             INSERT INTO fiscal_document_reservations
                (series_id, number, series_role, reserved_by, reserved_at)
             SELECT id, reserved_number, series_role, ?, now()
               FROM reservado
             RETURNING number',
            [$seriesId, $reservedBy],
        );

        if ($reserved === null) {
            throw new DomainException(DomainErrorCode::FISCAL_SERIE_SIN_NUMEROS, ['series' => $seriesId]);
        }

        return (int) $reserved->number;
    }

    /**
     * Enlaza la reserva con el hecho que la origino.
     *
     * La reserva sabe a que venta (o a que compra, o a que nota) pertenece:
     * sin ese enlace, el reintento de la emision fiscal no puede ENCONTRAR la
     * reserva que ya tiene, y tendria que reservar un numero NUEVO y
     * quemarlo.
     *
     * La reserva se localiza por (`series_id`, `number`), que es UNIQUE: un
     * numero no se repite dentro de una serie.
     *
     * Y DEVUELVE EL IDENTIFICADOR de la reserva: es lo que lleva el mensaje
     * del outbox (F3-09), para que el reproductor sepa QUE reserva tiene que
     * REUTILIZAR en vez de reservar otra.
     *
     * @param  string  $referenceType  Que hecho origina la reserva (`sale`).
     * @param  int  $referenceId  El id de ese hecho.
     * @return int El identificador de la reserva enlazada.
     *
     * @throws DomainException Cuando la reserva no existe.
     */
    public function link(int $seriesId, int $number, string $referenceType, int $referenceId): int
    {
        $linked = $this->connection->selectOne(
            'UPDATE fiscal_document_reservations
                SET reference_type = ?, reference_id = ?, updated_at = now()
              WHERE series_id = ? AND number = ?
            RETURNING id',
            [$referenceType, $referenceId, $seriesId, $number]
        );

        if ($linked === null) {
            throw new DomainException(DomainErrorCode::FISCAL_SERIE_SIN_RESERVA, [
                'series' => $seriesId,
                'number' => $number,
            ]);
        }

        return (int) $linked->id;
    }
}
