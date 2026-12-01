<?php

namespace App\Domain\Accounting;

/**
 * El RESULTADO de aplicar los saldos certificados de una tienda.
 *
 * Es un DTO, no un calculo: el comando lo imprime y el test lo comprueba. Y
 * sus cuatro listas son las cuatro COSAS que pasan en la aplicacion:
 *
 *  - `aplicados`: los saldos que esta corrida ha llevado al estado
 *    operativo (el lote de apertura, el movimiento del mini-libro);
 *  - `yaAplicados`: los que ya estaban (la aplicacion es IDEMPOTENTE, y el
 *    dia del corte se puede correr dos veces);
 *  - `sinCertificar`: los saldos que existen pero sin firma: la firma es de
 *    una persona, y un saldo sin firmar no se aplica;
 *  - `sinCamino`: los saldos CERTIFICADOS de las familias que no tienen
 *    camino al estado operativo. No se ignoran en silencio: se dicen.
 */
final readonly class OpeningBalanceApplication
{
    /**
     * @param  list<array{id: int, kind: string, entity_id: int, entity_name: string, quantity: string|null, amount: string, as_of: string}>  $aplicados
     * @param  list<array{id: int, kind: string, entity_id: int, entity_name: string, quantity: string|null, amount: string, as_of: string}>  $yaAplicados
     * @param  list<array{id: int, kind: string, entity_id: int, entity_name: string, quantity: string|null, amount: string, as_of: string}>  $sinCertificar
     * @param  list<array{id: int, kind: string, entity_id: int, entity_name: string, quantity: string|null, amount: string, as_of: string}>  $sinCamino
     * @param  list<array{familia: string, entry_id: int|null, amount: string, estado: string}>  $asientos
     */
    public function __construct(
        public array $aplicados,
        public array $yaAplicados,
        public array $sinCertificar,
        public array $sinCamino,
        public array $asientos,
    ) {}
}
