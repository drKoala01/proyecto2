<?php

namespace Database\Seeders;

use App\Models\Proveedor;
use Illuminate\Database\Seeder;

class ProveedorSeeder extends Seeder
{
    public function run(): void
    {
        Proveedor::query()->updateOrCreate(
            ['nit' => 'NIT-002'],
            [
                'razon_social' => 'Proveedor Mayorista SRL',
                'nombre_comercial' => 'Mayorista SRL',
                'nombre_contacto' => 'Encargado comercial',
                'telefono' => '70000006',
                'email' => 'proveedor@carla.com',
                'direccion' => 'Parque industrial',
                'observacion' =>
                    'Proveedor comercial independiente del módulo de usuarios.',
                'state' => 'a',
            ]
        );
    }
}
