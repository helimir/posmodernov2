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
     * A LA TIENDA LE FALTAN LAS CUENTAS PARA ASENTAR EL TRASLADO.
     *
     * Y POR QUE ES UN AVISO Y NO UN ASIENTO: el plan de cuentas es un DATO
     * del negocio, y cada tienda declara en que cuenta asienta su stock. Si
     * a una tienda le falta la cuenta del inventario o la de la mercaderia en
     * transito, su parte del traslado NO SE ESCRIBE: inventar una cuenta
     * seria escribir en el libro de una tienda lo que la tienda no ha
     * declarado.
     *
     * Y EL HECHO NO SE BLOQUEA: el stock se mueve igual, y lo que se avisa es
     * la contabilidad (el criterio de la F3-07).
     */
    public const CUENTAS_FALTANTES = 'transfers.contabilidad_cuentas_faltantes';

    /**
     * Los codigos de los avisos, para que el BORDE los pueda resolver sin
     * escribir el texto a mano.
     *
     * @return list<string>
     */
    public static function codigos(): array
    {
        return [
            self::CUENTAS_FALTANTES,
        ];
    }
}
