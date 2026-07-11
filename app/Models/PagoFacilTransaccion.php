<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class PagoFacilTransaccion extends Model
{
    protected $table = 'pagofacil_transacciones';

    protected $fillable = [
        'id_pedido',
        'id_cuota',
        'payment_number',
        'transaction_id',
        'monto_objetivo',
        'monto_solicitado',
        'monto_reportado',
        'moneda',
        'modo',
        'estado',
        'qr_generado_at',
        'confirmado_at',
        'callback_payload',
        'state',
    ];

    protected $casts = [
        'monto_objetivo' => 'decimal:2',
        'monto_solicitado' => 'decimal:2',
        'monto_reportado' => 'decimal:2',
        'qr_generado_at' => 'datetime',
        'confirmado_at' => 'datetime',
        'callback_payload' => 'array',
    ];

    public function pedido(): BelongsTo
    {
        return $this->belongsTo(Pedido::class, 'id_pedido');
    }

    public function cuota(): BelongsTo
    {
        return $this->belongsTo(Cuota::class, 'id_cuota');
    }

    public function pago(): HasOne
    {
        return $this->hasOne(Pago::class, 'id_pagofacil_transaccion');
    }
}
