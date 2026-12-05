<?php

namespace App\Support\Pos;

use App\Support\I18n\TranslationCatalog;
use Illuminate\Support\Facades\Validator;
use RuntimeException;

/**
 * Las REGLAS del carrito de la caja: las lineas de una compra.
 *
 * REGLA que fija esta clase: *el carrito tiene UN contrato, y lo comparten el
 * cobro y el pedido en espera*. Las dos cosas son el MISMO carrito: uno se
 * cobra y el otro se aparta, y un carrito que el cobro acepta y el pedido en
 * espera rechaza es un carrito con dos reglas, y de dos reglas sale la que
 * se escriba dos veces.
 *
 * Y POR QUE ESTA EN `Support` Y NO EN EL DOMINIO: esto no decide nada de
 * negocio. Es la FRONTERA: lee el texto que llega del navegador, lo valida y
 * lo devuelve como texto decimal. Las reglas de negocio (que un pedido en
 * espera no reserve stock, que el precio se congele) son del dominio.
 */
final class PosCartValidator
{
    /**
     * Las LINEAS del carrito, validadas.
     *
     * REGLA que fija este metodo: *una linea sin producto, con una cantidad
     * que no es positiva o con un precio que no es un decimal no es una
     * linea*. Se responde 422 y el dominio no se toca: un cobro invalido no
     * llega al motor de impuestos ni al libro contable.
     *
     * @param  array<string, mixed>  $datos
     * @param  bool  $exigeAlMenosUna  Si el carrito tiene que traer lineas. Un
     *                                 COBRO las exige (una venta sin lineas no
     *                                 es una venta); un pedido en espera no,
     *                                 porque "un pedido sin lineas no es un
     *                                 pedido" es una regla del DOMINIO, y su
     *                                 mensaje sale de su codigo.
     * @return string|null El mensaje del error, o `null` si todo esta bien.
     */
    public static function lines(array $datos, bool $exigeAlMenosUna = true): ?string
    {
        $reglas = [
            'lines' => $exigeAlMenosUna ? ['required', 'array', 'min:1'] : ['required', 'array'],
            'lines.*.product_id' => ['required', 'integer', 'min:1'],
            'lines.*.quantity' => ['required'],
            'lines.*.unit_price' => ['required'],
            'lines.*.discount' => ['nullable'],
        ];

        $validador = Validator::make($datos, $reglas);

        if ($validador->fails()) {
            return (string) $validador->errors()->first();
        }

        foreach ($datos['lines'] as $indice => $linea) {
            try {
                $cantidad = PosAmount::decimal($linea['quantity'] ?? null);
            } catch (RuntimeException) {
                return app(TranslationCatalog::class)->trans('pos.linea.cantidad_no_decimal', [
                    'line' => $indice + 1,
                ]);
            }

            if ($cantidad->isZero() || $cantidad->isNegative()) {
                return app(TranslationCatalog::class)->trans('pos.linea.cantidad_no_positiva', [
                    'line' => $indice + 1,
                ]);
            }

            try {
                $precio = PosAmount::decimal($linea['unit_price'] ?? null);
            } catch (RuntimeException) {
                return app(TranslationCatalog::class)->trans('pos.linea.precio_no_decimal', [
                    'line' => $indice + 1,
                ]);
            }

            if ($precio->isNegative()) {
                return app(TranslationCatalog::class)->trans('pos.linea.precio_negativo', [
                    'line' => $indice + 1,
                ]);
            }
        }

        return null;
    }
}
