<?php

namespace App\Domain\Loan;

/**
 * El CONJUNTO CERRADO de los estados de un prestamo.
 *
 * REGLA que fija este enum: *un prestamo esta EN BORRADOR, ACTIVO, PAGADO o
 * CANCELADO*. Y son cuatro, ni uno mas: un estado que no esta aqui no existe.
 *
 * Y LA MAQUINA DE ESTADOS ES DEL PRESTAMO:
 *
 * ```
 *   draft ──dar el dinero──► active ──cobrarlo──► paid
 *      │
 *      └──cancelar──────────► cancelled
 * ```
 *
 * Y EL ESTADO DICE QUE SE PUEDE HACER:
 *
 *  - solo el `draft` se ACTIVA: el dinero sale de la caja, y el prestamo
 *    acordado todavia no ha movido un peso;
 *  - solo el `active` se COBRA: el dinero entra en la caja, y un prestamo al
 *    que no se le ha dado el dinero no se cobra;
 *  - solo el `draft` se CANCELA: cerrar el papel antes de que el dinero salga
 *    no cuesta nada, y un prestamo ACTIVO no se cancela, se cobra;
 *  - el `paid` y el `cancelled` son TERMINALES: un prestamo saldado es un
 *    hecho cerrado, y un prestamo cancelado tambien.
 *
 * Y POR QUE EL PRESTAMO TIENE UN BORRADOR: el dinero que sale de la caja es
 * un hecho que la tienda tiene que poder DEFENDER (quien lo dio, cuando y a
 * quien). Un prestamo se acuerda primero y se da despues, y el borrador es el
 * acuerdo: el papel todavia no ha salido de la gaveta.
 *
 * Y POR QUE UN PRESTAMO ACTIVO NO SE CANCELA: el dinero ya salio de la caja,
 * y un prestamo que ya salio no se cierra, se COBRA. Si el cliente devuelve
 * el dinero, eso es un PAGO (y la deuda baja); y si la tienda condona la
 * deuda, eso es OTRO hecho (la condonacion), que no es este modulo.
 *
 * Y NO HAY ESTADO "MORA": un prestamo activo con una cuota vencida no es un
 * estado del PRESTAMO, es un HECHO de la cuota (su vencimiento ya paso), y se
 * deriva al leerla, como la cuota vencida del plan de una venta.
 */
enum LoanStatus: string
{
    /** EN BORRADOR: el prestamo esta acordado y el dinero AUN NO ha salido. */
    case Draft = 'draft';

    /** ACTIVO: el dinero salio de la caja y la deuda del cliente subio. */
    case Active = 'active';

    /** PAGADO: la deuda esta saldada. Terminal. */
    case Paid = 'paid';

    /** CANCELADO: el papel se cerro antes de que el dinero saliera. Terminal. */
    case Cancelled = 'cancelled';

    /**
     * ¿Se puede ACTIVAR en este estado (dar el dinero)?
     *
     * REGLA que fija este metodo: *solo el borrador*. El activo ya tiene el
     * dinero fuera, el pagado ya esta saldado y el cancelado ya esta cerrado.
     */
    public function esActivable(): bool
    {
        return $this === self::Draft;
    }

    /**
     * ¿Se puede COBRAR en este estado (recoger el dinero)?
     *
     * REGLA que fija este metodo: *solo el activo*. Un borrador no ha dado el
     * dinero (cobrarse seria inventarse una deuda), y un pagado o un
     * cancelado ya no deben nada.
     */
    public function esCobrable(): bool
    {
        return $this === self::Active;
    }

    /**
     * ¿Se puede CANCELAR en este estado?
     *
     * REGLA que fija este metodo: *solo el borrador*. Cancelar un prestamo
     * activo seria cerrar un hecho que ya ocurrio (el dinero salio).
     */
    public function esCancelable(): bool
    {
        return $this === self::Draft;
    }

    /**
     * ¿Este estado es TERMINAL?
     *
     * REGLA que fija este metodo: *el pagado y el cancelado*. Un hecho cerrado
     * no se vuelve a mover.
     */
    public function esTerminal(): bool
    {
        return $this === self::Paid || $this === self::Cancelled;
    }

    /**
     * Los ESTADOS que la pantalla puede filtrar.
     *
     * @return list<string>
     */
    public static function filtros(): array
    {
        return [
            self::Draft->value,
            self::Active->value,
            self::Paid->value,
            self::Cancelled->value,
        ];
    }
}
