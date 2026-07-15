<?php

namespace Database\Seeders;

use App\Models\Role;
use Illuminate\Database\Seeder;

class RoleSeeder extends Seeder
{
    public function run(): void
    {
        $roles = [
            [
                'nombre' => 'Administrador',
                'descripcion' => 'Acceso completo al sistema',
            ],
            [
                'nombre' => 'Vendedor',
                'descripcion' => 'Registra pedidos y pagos',
            ],
            [
                'nombre' => 'Almacenero',
                'descripcion' =>
                    'Gestiona compras, productos e inventario',
            ],
            [
                'nombre' => 'Repartidor',
                'descripcion' => 'Gestiona entregas de pedidos',
            ],
            [
                'nombre' => 'Promotor',
                'descripcion' =>
                    'Registra y administra sus propios clientes',
            ],
            [
                'nombre' => 'Cliente',
                'descripcion' => 'Cliente de la distribuidora',
            ],
        ];

        foreach ($roles as $rol) {
            Role::query()->updateOrCreate(
                ['nombre' => $rol['nombre']],
                $rol + ['state' => 'a']
            );
        }

        /*
         * Se conserva el registro histórico para no romper users
         * ni privilegios, pero deja de ser un rol seleccionable.
         */
        Role::query()
            ->whereRaw('LOWER(nombre) = ?', ['proveedor'])
            ->update(['state' => 'i']);
    }
}
