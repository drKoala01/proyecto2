<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Pago extends Model
{
    protected $table = 'pagos';

    protected $fillable = [
        'id_pedido',
        'id_cuota',
        'id_pagofacil_transaccion',
        'fecha_pago',
        'monto',
        'tipo_pago',
        'estado_pago',
        'observacion',
        'state',
    ];

    protected $casts = [
        'fecha_pago' => 'date:Y-m-d',
        'monto' => 'decimal:2',
    ];

    public function pedido(): BelongsTo
    {
        return $this->belongsTo(Pedido::class, 'id_pedido');
    }

    public function cuota(): BelongsTo
    {
        return $this->belongsTo(Cuota::class, 'id_cuota');
    }

    public function pagoFacilTransaccion(): BelongsTo
    {
        return $this->belongsTo(
            PagoFacilTransaccion::class,
            'id_pagofacil_transaccion'
        );
    }
}
