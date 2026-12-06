<?php

namespace Tests\Concerns;

use Tests\Support\SuiteState;

/**
 * Los tests de concurrencia fiscal NO pueden envolver el test en una
 * transacción que se revierte al terminar.
 *
 * `RefreshDatabase` abre una transacción en las conexiones listadas y la
 * revierte al final del test. La segunda sesión PostgreSQL (`pgsql_b`) es
 * independiente y NO ve las filas no commiteadas: con esa transacción el
 * `SELECT … FOR UPDATE` de la conexión A no bloquearía a la conexión B, el
 * `SQLSTATE 55P03` no se reproduciría y el test pasaría sin probar nada
 * (design §E.1, `numeracion-fiscal` §"T1–T3 verifican la reserva sin
 * `RefreshDatabase`").
 *
 * Con la lista de conexiones vacía no se abre ninguna transacción; el
 * aislamiento lo da el `TRUNCATE … RESTART IDENTITY CASCADE` del `afterEach`.
 *
 * Y LA BASE SE DEVUELVE AL FINAL: una prueba que escribe FUERA de la
 * transacción deja lo que escribe CONFIRMADO, y la siguiente prueba lo
 * encuentra. Eso no es una garantia, es una loteria: en `main` los tests de
 * saldos de apertura morian con `accounts_code_unique` cuando el catalogo de
 * cuentas ya estaba sembrado, y los tests del catalogo contaban los
 * productos que la semilla habia dejado. **El que escribe fuera de la
 * transaccion devuelve la base** (`SuiteState`).
 */
trait WithoutWrappingTransaction
{
    /**
     * @var array<int, string>
     */
    protected array $connectionsToTransact = [];

    /**
     * DEVUELVE la base de la suite al estado que tiene al empezar.
     *
     * Lo llama Laravel solo: el nombre del metodo es el del trait
     * (`tearDown` + el nombre del trait), y `setUpTraits()` lo engancha a la
     * destruccion de la aplicacion (antes de que la conexion se cierre).
     */
    protected function tearDownWithoutWrappingTransaction(): void
    {
        SuiteState::restaurar();
    }
}
