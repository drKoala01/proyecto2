<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    protected $fillable = [
        'nombre',
        'apellido',
        'ci',
        'telefono',
        'email',
        'direccion',
        'foto',
        'username',
        'password',
        'estilo',
        'id_rol',
        'created_by',
        'state',
        'email_verified_at',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function rol(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'id_rol', 'id');
    }

    /**
     * Usuario que registró esta cuenta como cliente.
     */
    public function creador(): BelongsTo
    {
        return $this->belongsTo(self::class, 'created_by', 'id');
    }

    /**
     * Clientes registrados por este usuario.
     */
    public function clientesRegistrados(): HasMany
    {
        return $this->hasMany(self::class, 'created_by', 'id');
    }

    public function comprasComoProveedor()
    {
        return $this->hasMany(Compra::class, 'id_proveedor', 'id');
    }

    public function pedidosComoCliente()
    {
        return $this->hasMany(Pedido::class, 'id_cliente', 'id');
    }

    public function entregasComoRepartidor()
    {
        return $this->hasMany(Entrega::class, 'id_repartidor', 'id');
    }

    /**
     * Comprueba el permiso directamente en servidor.
     * Ocultar botones en Vue nunca sustituye esta validación.
     */
    public function tienePermiso(
        string $funcionalidad,
        string $accion = 'leer'
    ): bool {
        if (
            $this->state !== 'a'
            || ! in_array($accion, Privilegio::ACCIONES, true)
        ) {
            return false;
        }

        return $this->rol()
            ->where('roles.state', 'a')
            ->whereHas('privilegios', function ($query) use (
                $funcionalidad,
                $accion
            ): void {
                $query
                    ->where('funcionalidad', $funcionalidad)
                    ->where('state', 'a')
                    ->where($accion, true);
            })
            ->exists();
    }

    public function getNameAttribute(): string
    {
        return trim(
            ($this->nombre ?? '') . ' ' . ($this->apellido ?? '')
        ) ?: $this->email;
    }
}
