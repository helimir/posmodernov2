<?php

namespace App\Domain\Inventory;

/**
 * Los AVISOS DE CONTABILIDAD de una transferencia.
 *
 * REGLA que fija esta clase: *el aviso es un CODIGO, y el texto sale del
 * catalogo*. El dominio sabe QUE pasa; el borde sabe COMO se lee. Un aviso
 * con la frase dentro del dominio seria copy a pelo (y el copy no vive en el
 * codigo).
 *
 * Y EL AVISO NO BLOQUEA EL HECHO: una transferencia mueve stock, y el stock
 * se mueve. Lo que no se puede asentar es la CONTABILIDAD, y eso se avisa
 * (el mismo criterio que una compra sin cuentas en el plan: el hecho se
 * escribe y lo que se avisa es la contabilidad).
 */
final class TransferNotice
{
    /**
     * LAS DOS TIENDAS TIENEN CUENTAS DE INVENTARIO DISTINTAS.
     *
     * Y POR QUE ES UN AVISO Y NO UN ASIENTO: el libro guarda UNA tienda por
     * asiento (`ledger_entries.store_id`) y los reportes lo acotan por esa
     * misma columna. Un movimiento entre dos cuentas de dos tiendas distintas
     * no cabe en un asiento de una sola tienda: el que se escribiera dejaria
     * mal el libro de una de las dos.
     *
     * Y EL HECHO NO SE BLOQUEA: el stock se mueve igual, y lo que se avisa es
     * que el traslado no queda en el libro.
     */
    public const CUENTAS_DE_INVENTARIO_DISTINTAS = 'transfers.contabilidad_cuentas_distintas';

    /**
     * Los codigos de los avisos, para que el BORDE los pueda resolver sin
     * escribir el texto a mano.
     *
     * @return list<string>
     */
    public static function codigos(): array
    {
        return [
            self::CUENTAS_DE_INVENTARIO_DISTINTAS,
        ];
    }
}
