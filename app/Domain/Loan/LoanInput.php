<?php

namespace App\Domain\Loan;

use DateTimeImmutable;

/**
 * El prestamo completo, tal como lo pide quien lo concede.
 *
 * `principal` e `interestPercentage` son TEXTO decimal (`'1000.0000'`), nunca
 * un `float`: un flotante no es un dinero.
 *
 * Y `installmentCount` es el NUMERO DE CUOTAS PACADAS: el prestamo se cobra en
 * cuotas, y ese numero es el que reparte el total.
 *
 * Y `businessDate` es el dia de NEGOCIO de la tienda (el dia del pacto), y
 * `grantedAt` el instante en que se concedio: son DATOS, no calculos. El
 * dominio no pide la hora al reloj.
 *
 * Y `loanFrom` es QUIEN CONCEDE el prestamo (una persona del equipo, no el
 * texto libre del legacy), y `actorId` QUIEN LO REGISTRA en el sistema: son
 * dos hechos distintos, y el segundo es la traza de la escritura.
 */
final readonly class LoanInput
{
    public function __construct(
        public int $storeId,
        /** El cliente que recibe el dinero: un credito sin destinatario no es un credito. */
        public int $customerId,
        /** El importe que se presta, como texto decimal. */
        public string $principal,
        /** El porcentaje de interes pactado, como texto decimal. */
        public string $interestPercentage,
        /** El numero de cuotas pactadas. */
        public int $installmentCount,
        /** El dia de NEGOCIO del pacto, como texto `Y-m-d`. */
        public string $businessDate,
        /** El instante en que se concedio el prestamo. */
        public DateTimeImmutable $grantedAt,
        /** Quien CONCEDE el prestamo. */
        public ?int $loanFrom = null,
        /** El comprobante del prestamo. */
        public ?string $referenceNo = null,
        /** La nota que escribe quien lo concede. */
        public ?string $notes = null,
        /** Quien REGISTRA el prestamo en el sistema. */
        public ?int $actorId = null,
    ) {}
}
