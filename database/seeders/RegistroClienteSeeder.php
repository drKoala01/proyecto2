<?php

namespace Database\Seeders;

use App\Models\Privilegio;
use App\Models\Role;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class RegistroClienteSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function (): void {
            $promotor = Role::query()->updateOrCreate(
                ['nombre' => 'Promotor'],
                [
                    'descripcion' =>
                        'Registra y administra únicamente sus propios clientes',
                    'state' => 'a',
                ]
            );

            $administrador = Role::query()
                ->whereRaw('LOWER(nombre) = ?', ['administrador'])
                ->first();

            /*
             * Se crea únicamente la nueva funcionalidad. No se alteran
             * los permisos existentes de los demás módulos.
             */
            Role::query()
                ->where('state', 'a')
                ->orderBy('id')
                ->each(function (Role $rol): void {
                    Privilegio::query()->updateOrCreate(
                        [
                            'id_rol' => $rol->id,
                            'funcionalidad' => 'RegistroCliente',
                        ],
                        [
                            'leer' => false,
                            'agregar' => false,
                            'modificar' => false,
                            'borrar' => false,
                            'state' => 'a',
                        ]
                    );
                });

            foreach (array_filter([$administrador, $promotor]) as $rol) {
                Privilegio::query()->updateOrCreate(
                    [
                        'id_rol' => $rol->id,
                        'funcionalidad' => 'RegistroCliente',
                    ],
                    [
                        'leer' => true,
                        'agregar' => true,
                        'modificar' => true,
                        'borrar' => true,
                        'state' => 'a',
                    ]
                );
            }
        }, 3);
    }
}
