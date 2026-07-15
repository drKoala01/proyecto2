<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Privilegio extends Model
{
    use HasFactory;

    public const ACCIONES = [
        'leer',
        'agregar',
        'modificar',
        'borrar',
    ];

    /**
     * Funcionalidades que tienen una ruta o módulo visible en el sistema.
     */
    public const FUNCIONALIDADES = [
        'Rol',
        'Usuario',
        'RegistroCliente',
        'MisCuotas',
        'Proveedor',
        'Producto',
        'Compra',
        'Inventario',
        'Pedido',
        'Entrega',
        'Pago',
        'PlanPago',
        'Cuota',
        'Reportes',
    ];

    protected $table = 'privilegios';

    protected $fillable = [
        'funcionalidad',
        'id_rol',
        'agregar',
        'borrar',
        'modificar',
        'leer',
        'state',
    ];

    protected $casts = [
        'agregar' => 'boolean',
        'borrar' => 'boolean',
        'modificar' => 'boolean',
        'leer' => 'boolean',
        'state' => 'string',
    ];

    public function rol(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'id_rol', 'id');
    }
}
