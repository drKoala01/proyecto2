<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProveedorProducto extends Model
{
    protected $table = 'proveedor_producto';

    protected $fillable = [
        'id_proveedor',
        'id_producto',
        'codigo_proveedor',
        'precio_referencia',
        'plazo_entrega_dias',
        'state',
    ];

    protected $casts = [
        'precio_referencia' => 'decimal:2',
        'plazo_entrega_dias' => 'integer',
        'state' => 'string',
    ];

    public function proveedor(): BelongsTo
    {
        return $this->belongsTo(Proveedor::class, 'id_proveedor');
    }

    public function producto(): BelongsTo
    {
        return $this->belongsTo(Producto::class, 'id_producto');
    }
}
