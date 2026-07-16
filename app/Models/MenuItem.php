<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MenuItem extends Model
{
    use HasFactory;

    protected $table = 'menu_items';

    protected $fillable = [
        'clave',
        'parent_id',
        'nombre',
        'funcionalidad',
        'route_name',
        'active_path',
        'icono',
        'orden',
        'state',
    ];

    protected $casts = [
        'parent_id' => 'integer',
        'orden' => 'integer',
        'state' => 'string',
    ];

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')
            ->orderBy('orden')
            ->orderBy('id');
    }
}
