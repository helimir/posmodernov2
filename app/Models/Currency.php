<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * La MONEDA: un hecho del catalogo.
 *
 * Y LA MONEDA NO TIENE ESTADO: a diferencia de un maestro (que se apaga, ADR
 * -0004), una moneda no se desactiva y no se borra: los precios ya escritos la
 * usan, y reescribirla o apagarla reescribiria lo ya cobrado. La tabla no
 * tiene `is_active` y no lo va a tener.
 *
 * Y SU CODIGO es su clave natural (ISO 4217: tres letras), y el simbolo, los
 * decimales y los separadores son DATOS: los declara el pais (M01) o los
 * declara el negocio al anadir una moneda de mas.
 *
 * Y LA MONEDA DE UNA TIENDA no sale de aqui: sale del PAIS y de su PERFIL
 * FISCAL, y nunca de un formulario (`App\Domain\Numeration\CurrencyCatalogue`).
 */
class Currency extends Model
{
    use HasFactory;

    protected $fillable = [
        'code', 'name', 'decimals', 'symbol', 'symbol_position',
        'thousand_separator', 'decimal_separator',
    ];

    protected function casts(): array
    {
        return [
            'decimals' => 'integer',
            'code' => 'string',
        ];
    }
}
