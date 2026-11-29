<?php

namespace App\Support\Pos;

use Illuminate\Support\Facades\Session;

/**
 * La TIENDA ACTIVA de la SESION: la ranura donde vive la tienda donde se
 * esta operando.
 *
 * REGLA que fija esta clase: *la tienda activa se guarda en la SESION, y no
 * en el usuario*. La tienda activa es el DONDE se opera AHORA, no un dato de
 * la persona: el mismo usuario opera en una tienda o en otra segun donde esta
 * el mostrador, y dos personas en el mismo equipo pueden estar en tiendas
 * distintas. El legacy hacia lo mismo (`$_SESSION['store_id']`), y el ambito
 * es el de la sesion y no el del usuario global.
 *
 * Y LA SESION GUARDA UN ID, NO UNA TIENDA: la tienda es una fila que puede
 * desactivarse o desaparecer, y un id guardado en la sesion se comprueba
 * contra las tiendas donde el usuario puede operar ANTES de usado. Un id
 * guardado a pelo seria una tienda fantasma.
 *
 * Y ESTA CLASE NO SABE QUE TIENDA ES PERMITIDA: es la ranura, no la regla.
 * La regla la tiene el CONTEXTO (`PosContext`), que es quien sabe el ambito
 * del rol y los vinculos de la persona. Aqui solo se guarda y se se.
 */
final class ActiveStore
{
    /**
     * La CLAVE de la sesion donde vive la tienda activa.
     *
     * Y EL NOMBRE DICE LO QUE ES: `pos.active_store_id`. La tienda activa es
     * de la CAJA, y por eso el ambito de la clave es el de la caja y no el de
     * la tienda.
     */
    public const SESSION_KEY = 'pos.active_store_id';

    /**
     * El id de la tienda que la SESION tiene activa, o `null`.
     *
     * Y UN VALOR QUE NO ES UN ID NO ES UNA TIENDA: la sesion se puede
     * escribir a mano, y un id que no es un numero entero positivo es un
     * dato roto, no una tienda.
     */
    public function sessionStoreId(): ?int
    {
        $valor = Session::get(self::SESSION_KEY);

        if ($valor === null || ! is_numeric($valor)) {
            return null;
        }

        $id = (int) $valor;

        return $id > 0 ? $id : null;
    }

    /**
     * DEJA la tienda activa en la sesion.
     *
     * Y NO COMPRUEBA NADA: quien llama ya ha comprobado que la tienda es
     * una donde el usuario puede operar. Esta clase guarda; la regla es de
     * otro.
     */
    public function activate(int $storeId): void
    {
        Session::put(self::SESSION_KEY, $storeId);
    }

    /**
     * OLVIDA la tienda activa: la sesion vuelve a la primera donde el usuario
     * puede operar.
     */
    public function clear(): void
    {
        Session::forget(self::SESSION_KEY);
    }
}
