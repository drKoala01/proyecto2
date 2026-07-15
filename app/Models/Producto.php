<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Producto extends Model
{
    protected $table = 'productos';

    protected $fillable = [
        'nombre',
        'descripcion',
        'categoria',
        'marca',
        'unidad_medida',
        'precio_compra',
        'precio_venta',
        'codigo_qr',
        'stock_minimo',
        'stock_actual',
        'state',
    ];

    public function inventarios(): HasMany
    {
        return $this->hasMany(Inventario::class, 'id_producto');
    }

    public function detalleCompras(): HasMany
    {
        return $this->hasMany(DetalleCompra::class, 'id_producto');
    }

    public function detallePedidos(): HasMany
    {
        return $this->hasMany(DetallePedido::class, 'id_producto');
    }

    public function proveedores(): BelongsToMany
    {
        return $this->belongsToMany(
            Proveedor::class,
            'proveedor_producto',
            'id_producto',
            'id_proveedor'
        )
            ->withPivot([
                'id',
                'codigo_proveedor',
                'precio_referencia',
                'plazo_entrega_dias',
                'state',
            ])
            ->withTimestamps()
            ->wherePivot('state', 'a');
    }
}
