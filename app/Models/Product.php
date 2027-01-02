<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Product extends Model
{
    use HasFactory;

    protected $fillable = [
        'code',
        'name',
        'category_id',
        'brand_id',
        'unit_id',
        'box_id',
        'tax_category_id',
        // El PROVEEDOR POR DEFECTO del producto: de quien se repone.
        'supplier_id',
        'type',
        'description',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'category_id' => 'integer',
            'brand_id' => 'integer',
            'unit_id' => 'integer',
            'box_id' => 'integer',
            'tax_category_id' => 'integer',
            'supplier_id' => 'integer',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'category_id');
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class, 'brand_id');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'unit_id');
    }

    public function box(): BelongsTo
    {
        return $this->belongsTo(Box::class, 'box_id');
    }

    public function taxCategory(): BelongsTo
    {
        return $this->belongsTo(TaxCategory::class, 'tax_category_id');
    }

    /**
     * El PROVEEDOR POR DEFECTO del producto: de quien se repone.
     *
     * Y ES DEL MAESTRO, y no de la ficha por tienda: el producto es del
     * maestro, y su proveedor por defecto tambien. La linea de venta guarda
     * la INSTANTANEA (el proveedor del momento), y esa es la que no se
     * reescribe.
     */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function images(): HasMany
    {
        return $this->hasMany(ProductImage::class, 'product_id');
    }

    public function stores(): HasMany
    {
        return $this->hasMany(ProductStore::class, 'product_id');
    }
}
