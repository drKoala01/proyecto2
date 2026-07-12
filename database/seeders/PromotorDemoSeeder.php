<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\Usuario;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class PromotorDemoSeeder extends Seeder
{
    public function run(): void
    {
        $rol = Role::query()
            ->where('state', 'a')
            ->whereRaw('LOWER(nombre) = ?', ['promotor'])
            ->first();

        if ($rol === null) {
            throw new RuntimeException(
                'No existe el rol Promotor. Ejecute primero RegistroClienteSeeder.'
            );
        }

        Usuario::query()->updateOrCreate(
            ['email' => 'promotor@carla.com'],
            [
                'nombre' => 'Paola',
                'apellido' => 'Mendoza',
                'ci' => 'PROM-0001',
                'telefono' => '70000007',
                'direccion' => 'Sucursal comercial',
                'username' => 'promotor',
                'password' => Hash::make('promotor123'),
                'id_rol' => $rol->id,
                'state' => 'a',
            ]
        );
    }
}
