<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Una LINEA de la cotizacion: lo que se ofrecio, con el PRECIO COTIZADO.
 *
 * Y EL PRECIO ES EL COMPROMISO: el del momento de cotizar, no el de catalogo.
 * Si el precio de la tienda cambia despues, a la cotizacion se le cobra lo
 * cotizado.
 *
 * Y LOS IMPORTES son `decimal:4`: las columnas son `numeric(25,4)` y un `float`
 * no es un dinero.
 */
class QuotationItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'quotation_id',
        'product_id',
        'quantity',
        'unit_price',
        'discount',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:4',
            'unit_price' => 'decimal:4',
            'discount' => 'decimal:4',
            'quotation_id' => 'integer',
            'product_id' => 'integer',
        ];
    }

    public function quotation(): BelongsTo
    {
        return $this->belongsTo(Quotation::class, 'quotation_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }
}
