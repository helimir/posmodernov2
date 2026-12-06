<?php

namespace App\Domain\Cutover;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * El CSV de los saldos: las cifras del legacy TRADUCIDAS al idioma del v2.
 *
 * REGLA que fija esta clase: *el fichero que sale de la extraccion es el
 * que el import del v2 espera*. Ni uno parecido ni uno con las mismas cifras
 * en otro orden: el mismo esquema (`kind,entity_code,quantity,amount,as_of`),
 * las mismas reglas de signo y el mismo formato decimal.
 *
 * Y LAS REGLAS DE SIGNO, que son el CORAZON de la traduccion (guia §4.4):
 *
 *  - el CLIENTE: `v2 = due - balance`. El legacy guarda las dos columnas SIN
 *    SIGNO (`balance` es el credito que el cliente tiene, `due` es lo que
 *    debe), y el v2 guarda UNA cantidad con signo donde positivo es que el
 *    cliente DEBE. El signo se INVIERTE, y la resta se hace aqui, con
 *    `BigDecimal`: las columnas del legacy son `UNSIGNED` y en el motor del
 *    legacy una resta negativa se recorta a cero.
 *  - el PROVEEDOR: `v2 = max(0, balance)`. El legacy lo guarda CON signo
 *    (positivo = lo que la tienda debe), y el v2 no representa el anticipo: su
 *    saldo es una deuda, y una deuda no es negativa. Lo que el legacy haya
 *    pagado de mas NO se traslada.
 *  - la CUENTA BANCARIA: `v2 = (deposit + transfer_from_other) - (withdraw +
 *    transfer_to_other)`, que es como lo deriva el legacy. La tabla del legacy
 *    NO tiene columna de saldo: son cuatro contadores.
 *  - el STOCK: la CANTIDAD es la del CONTADOR del legacy, TAL CUAL (es un
 *    contador que puede descuadrar, y el que lo certifica es la direccion
 *    financiera del cliente), y el VALOR lo certifica la direccion financiera
 *    del cliente: el legacy NO lo tiene. Sin valor, el saldo de stock NO sale:
 *    un valor de cero seria CERTIFICAR UN CERO, que es justo las dos verdades
 *    que el corte evita.
 */
final class LegacyOpeningBalancesCsv
{
    /**
     * La ESCALA del dinero: la de las columnas del v2.
     */
    private const ESCALA = 4;

    /**
     * Las LINEAS del CSV, con las reglas de signo del v2.
     *
     * @param  array<string, list<array<string, string>>>  $cifras  Las cifras del legacy, por familia.
     * @param  array<string, string>  $valoresDelStock  El VALOR certificado del stock, por codigo de producto.
     * @return array{lineas: list<array{kind: string, entity_code: string, quantity: string, amount: string, as_of: string}>, valoresQueFaltan: list<array{entity_code: string, quantity: string}>, anticipos: list<array{entity_code: string, amount: string}>}
     */
    public static function lineas(array $cifras, array $valoresDelStock, string $asOf): array
    {
        $lineas = [];
        $valoresQueFaltan = [];
        $anticipos = [];

        foreach ($cifras['stock'] ?? [] as $fila) {
            $codigo = $fila['entity_code'];
            $valor = $valoresDelStock[$codigo] ?? null;

            if ($valor === null) {
                $valoresQueFaltan[] = [
                    'entity_code' => $codigo,
                    'quantity' => self::decimal($fila['quantity'] ?? '0'),
                ];
            }

            $lineas[] = [
                'kind' => 'stock',
                'entity_code' => $codigo,
                'quantity' => self::decimal($fila['quantity'] ?? '0'),
                // Sin valor certificado el importe va VACIO: un importe de cero
                // seria CERTIFICAR UN CERO, y un fichero con un importe vacio no
                // lo carga el import (que es atomico). La linea se escribe
                // igual, para que las CANTIDADES (que el legacy si tiene) no se
                // pierdan.
                'amount' => $valor === null ? '' : self::decimal($valor),
                'as_of' => $asOf,
            ];
        }

        foreach ($cifras['customer_balance'] ?? [] as $fila) {
            $lineas[] = [
                'kind' => 'customer_balance',
                'entity_code' => $fila['entity_code'],
                'quantity' => '',
                'amount' => self::decimal(
                    BigDecimal::of($fila['due'] ?? '0')->minus(BigDecimal::of($fila['balance'] ?? '0'))
                ),
                'as_of' => $asOf,
            ];
        }

        foreach ($cifras['supplier_balance'] ?? [] as $fila) {
            $saldo = BigDecimal::of($fila['balance'] ?? '0');

            // EL ANTICIPO: un proveedor al que se le pago de mas. El v2 no lo
            // representa (su saldo es una deuda, y una deuda no es negativa),
            // asi que se carga con CERO... y se DICE en voz alta, porque lo que
            // el legacy pago de mas no se traslada y eso lo tiene que saber
            // alguien (guia §4.4).
            if ($saldo->isNegative()) {
                $anticipos[] = [
                    'entity_code' => $fila['entity_code'],
                    'amount' => self::decimal($saldo->abs()),
                ];
            }

            $lineas[] = [
                'kind' => 'supplier_balance',
                'entity_code' => $fila['entity_code'],
                'quantity' => '',
                'amount' => self::decimal($saldo->isNegative() ? BigDecimal::zero() : $saldo),
                'as_of' => $asOf,
            ];
        }

        foreach ($cifras['cash'] ?? [] as $fila) {
            $entrada = BigDecimal::of($fila['deposit'] ?? '0')
                ->plus(BigDecimal::of($fila['transfer_from_other'] ?? '0'));
            $salida = BigDecimal::of($fila['withdraw'] ?? '0')
                ->plus(BigDecimal::of($fila['transfer_to_other'] ?? '0'));

            $lineas[] = [
                'kind' => 'cash',
                'entity_code' => $fila['entity_code'],
                'quantity' => '',
                'amount' => self::decimal($entrada->minus($salida)),
                'as_of' => $asOf,
            ];
        }

        return ['lineas' => $lineas, 'valoresQueFaltan' => $valoresQueFaltan, 'anticipos' => $anticipos];
    }

    /**
     * Un DECIMAL con la escala del dinero, como texto.
     */
    private static function decimal(BigDecimal|string $valor): string
    {
        $decimal = $valor instanceof BigDecimal
            ? $valor
            : BigDecimal::of($valor);

        return (string) $decimal->toScale(self::ESCALA, RoundingMode::HALF_UP);
    }
}
