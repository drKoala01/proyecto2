<?php

namespace Database\Seeders;

use App\Models\Privilegio;
use App\Models\Role;
use Illuminate\Database\Seeder;

class PrivilegioSeeder extends Seeder
{
    public function run(): void
    {
        $funcionalidades = [
            'Administracion',
            'Rol',
            'Usuario',
            'Privilegio',
            'RegistroCliente',
            'MisCuotas',
            'Proveedor',
            'Producto',
            'Compra',
            'DetalleCompra',
            'Inventario',
            'Pedido',
            'DetallePedido',
            'Entrega',
            'Pago',
            'PlanPago',
            'Cuota',
            'Reportes',
        ];

        $todos = [
            'leer' => true,
            'agregar' => true,
            'modificar' => true,
            'borrar' => true,
        ];

        $permisosAdministrador = array_fill_keys(
            $funcionalidades,
            $todos
        );

        $permisosAdministrador['MisCuotas'] = [];

        $perfiles = [
            'Administrador' => $permisosAdministrador,
            'Vendedor' => [
                'Producto' => ['leer' => true],
                'Pedido' => [
                    'leer' => true,
                    'agregar' => true,
                    'modificar' => true,
                ],
                'DetallePedido' => [
                    'leer' => true,
                    'agregar' => true,
                    'modificar' => true,
                ],
                'Pago' => [
                    'leer' => true,
                    'agregar' => true,
                ],
                'PlanPago' => [
                    'leer' => true,
                    'agregar' => true,
                ],
                'Cuota' => [
                    'leer' => true,
                    'modificar' => true,
                ],
                'Reportes' => ['leer' => true],
            ],
            'Almacenero' => [
                'Proveedor' => $todos,
                'Producto' => [
                    'leer' => true,
                    'agregar' => true,
                    'modificar' => true,
                ],
                'Compra' => [
                    'leer' => true,
                    'agregar' => true,
                    'modificar' => true,
                ],
                'DetalleCompra' => [
                    'leer' => true,
                    'agregar' => true,
                    'modificar' => true,
                ],
                'Inventario' => [
                    'leer' => true,
                    'agregar' => true,
                    'modificar' => true,
                ],
                'Reportes' => ['leer' => true],
            ],
            'Repartidor' => [
                'Pedido' => ['leer' => true],
                'Entrega' => [
                    'leer' => true,
                    'modificar' => true,
                ],
            ],
            'Promotor' => [
                'RegistroCliente' => [
                    'leer' => true,
                    'agregar' => true,
                    'modificar' => true,
                    'borrar' => true,
                ],
            ],
            'Cliente' => [
                'MisCuotas' => [
                    'leer' => true,
                    'agregar' => true,
                ],
                'Producto' => ['leer' => true],
                'Pedido' => [
                    'leer' => true,
                    'agregar' => true,
                ],
                'Pago' => ['leer' => true],
            ],
        ];

        foreach ($perfiles as $nombreRol => $permisosRol) {
            $rol = Role::query()
                ->where('nombre', $nombreRol)
                ->where('state', 'a')
                ->first();

            if ($rol === null) {
                continue;
            }

            foreach ($funcionalidades as $funcionalidad) {
                $operaciones =
                    $permisosRol[$funcionalidad] ?? [];

                Privilegio::query()->updateOrCreate(
                    [
                        'id_rol' => $rol->id,
                        'funcionalidad' => $funcionalidad,
                    ],
                    [
                        'leer' => (bool) (
                            $operaciones['leer'] ?? false
                        ),
                        'agregar' => (bool) (
                            $operaciones['agregar'] ?? false
                        ),
                        'modificar' => (bool) (
                            $operaciones['modificar'] ?? false
                        ),
                        'borrar' => (bool) (
                            $operaciones['borrar'] ?? false
                        ),
                        'state' => 'a',
                    ]
                );
            }
        }

        /*
         * Los privilegios del antiguo rol Proveedor quedan inactivos.
         * El proveedor ahora es una entidad comercial sin autenticación.
         */
        $rolProveedorId = Role::query()
            ->whereRaw('LOWER(nombre) = ?', ['proveedor'])
            ->value('id');

        if ($rolProveedorId !== null) {
            Privilegio::query()
                ->where('id_rol', $rolProveedorId)
                ->update(['state' => 'i']);
        }
    }
}
