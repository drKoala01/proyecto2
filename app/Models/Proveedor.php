<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Proveedor extends Model
{
    protected $table = 'proveedores';

    protected $fillable = [
        'razon_social',
        'nombre_comercial',
        'nit',
        'nombre_contacto',
        'telefono',
        'email',
        'direccion',
        'observacion',
        'state',
    ];

    protected $casts = [
        'state' => 'string',
    ];

    public function compras(): HasMany
    {
        return $this->hasMany(Compra::class, 'id_proveedor');
    }

    public function productos(): BelongsToMany
    {
        return $this->belongsToMany(
            Producto::class,
            'proveedor_producto',
            'id_proveedor',
            'id_producto'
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
