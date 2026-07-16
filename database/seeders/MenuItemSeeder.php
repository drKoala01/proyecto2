<?php

namespace Database\Seeders;

use App\Models\MenuItem;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class MenuItemSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function (): void {
            $grupos = [
                [
                    'clave' => 'administracion',
                    'nombre' => 'Administración',
                    'icono' => 'fas fa-cogs',
                    'orden' => 10,
                ],
                [
                    'clave' => 'abastecimiento',
                    'nombre' => 'Abastecimiento',
                    'icono' => 'fas fa-warehouse',
                    'orden' => 20,
                ],
                [
                    'clave' => 'operaciones',
                    'nombre' => 'Operaciones',
                    'icono' => 'fas fa-truck-loading',
                    'orden' => 30,
                ],
                [
                    'clave' => 'reportes',
                    'nombre' => 'Reportes',
                    'icono' => 'fas fa-chart-bar',
                    'orden' => 40,
                ],
            ];

            $padres = [];

            foreach ($grupos as $grupo) {
                $padres[$grupo['clave']] = MenuItem::query()
                    ->updateOrCreate(
                        ['clave' => $grupo['clave']],
                        [
                            'parent_id' => null,
                            'nombre' => $grupo['nombre'],
                            'funcionalidad' => null,
                            'route_name' => null,
                            'active_path' => null,
                            'icono' => $grupo['icono'],
                            'orden' => $grupo['orden'],
                            'state' => 'a',
                        ]
                    );
            }

            $items = [
                [
                    'clave' => 'usuarios',
                    'parent' => 'administracion',
                    'nombre' => 'Usuarios',
                    'funcionalidad' => 'Usuario',
                    'route_name' => 'usuario.index',
                    'active_path' => '/usuario',
                    'icono' => 'far fa-circle',
                    'orden' => 10,
                ],
                [
                    'clave' => 'roles',
                    'parent' => 'administracion',
                    'nombre' => 'Roles y permisos',
                    'funcionalidad' => 'Rol',
                    'route_name' => 'rol.index',
                    'active_path' => '/rol',
                    'icono' => 'far fa-circle',
                    'orden' => 20,
                ],
                [
                    'clave' => 'proveedores',
                    'parent' => 'abastecimiento',
                    'nombre' => 'Proveedores',
                    'funcionalidad' => 'Proveedor',
                    'route_name' => 'proveedor.index',
                    'active_path' => '/proveedor',
                    'icono' => 'far fa-circle',
                    'orden' => 10,
                ],
                [
                    'clave' => 'productos',
                    'parent' => 'abastecimiento',
                    'nombre' => 'Productos',
                    'funcionalidad' => 'Producto',
                    'route_name' => 'producto.index',
                    'active_path' => '/producto',
                    'icono' => 'far fa-circle',
                    'orden' => 20,
                ],
                [
                    'clave' => 'compras',
                    'parent' => 'abastecimiento',
                    'nombre' => 'Compras',
                    'funcionalidad' => 'Compra',
                    'route_name' => 'compra.index',
                    'active_path' => '/compra',
                    'icono' => 'far fa-circle',
                    'orden' => 30,
                ],
                [
                    'clave' => 'inventario',
                    'parent' => 'abastecimiento',
                    'nombre' => 'Inventario',
                    'funcionalidad' => 'Inventario',
                    'route_name' => 'inventario.index',
                    'active_path' => '/inventario',
                    'icono' => 'far fa-circle',
                    'orden' => 40,
                ],
                [
                    'clave' => 'clientes',
                    'parent' => 'operaciones',
                    'nombre' => 'Clientes',
                    'funcionalidad' => 'RegistroCliente',
                    'route_name' => 'cliente.index',
                    'active_path' => '/clientes',
                    'icono' => 'far fa-circle',
                    'orden' => 10,
                ],
                [
                    'clave' => 'pedidos',
                    'parent' => 'operaciones',
                    'nombre' => 'Pedidos',
                    'funcionalidad' => 'Pedido',
                    'route_name' => 'pedido.index',
                    'active_path' => '/pedido',
                    'icono' => 'far fa-circle',
                    'orden' => 20,
                ],
                [
                    'clave' => 'mis-cuotas',
                    'parent' => 'operaciones',
                    'nombre' => 'Mis cuotas',
                    'funcionalidad' => 'MisCuotas',
                    'route_name' => 'mis-cuotas.index',
                    'active_path' => '/mis-cuotas',
                    'icono' => 'fas fa-file-invoice-dollar',
                    'orden' => 30,
                ],
                [
                    'clave' => 'entregas',
                    'parent' => 'operaciones',
                    'nombre' => 'Entregas',
                    'funcionalidad' => 'Entrega',
                    'route_name' => 'entrega.index',
                    'active_path' => '/entrega',
                    'icono' => 'far fa-circle',
                    'orden' => 40,
                ],
                [
                    'clave' => 'pagos',
                    'parent' => 'operaciones',
                    'nombre' => 'Pagos',
                    'funcionalidad' => 'Pago',
                    'route_name' => 'pago.index',
                    'active_path' => '/pago',
                    'icono' => 'far fa-circle',
                    'orden' => 50,
                ],
                [
                    'clave' => 'planes-pago',
                    'parent' => 'operaciones',
                    'nombre' => 'Planes de pago',
                    'funcionalidad' => 'PlanPago',
                    'route_name' => 'planes.index',
                    'active_path' => '/planes',
                    'icono' => 'far fa-circle',
                    'orden' => 60,
                ],
                [
                    'clave' => 'cuotas',
                    'parent' => 'operaciones',
                    'nombre' => 'Cuotas',
                    'funcionalidad' => 'Cuota',
                    'route_name' => 'cuota.index',
                    'active_path' => '/cuota',
                    'icono' => 'far fa-circle',
                    'orden' => 70,
                ],
                [
                    'clave' => 'resumen-general',
                    'parent' => 'reportes',
                    'nombre' => 'Resumen general',
                    'funcionalidad' => 'Reportes',
                    'route_name' => 'reportes.index',
                    'active_path' => '/reportes',
                    'icono' => 'far fa-circle',
                    'orden' => 10,
                ],
                [
                    'clave' => 'estadisticas-acceso',
                    'parent' => 'reportes',
                    'nombre' => 'Estadísticas de acceso',
                    'funcionalidad' => 'Reportes',
                    'route_name' => 'estadisticas.index',
                    'active_path' => '/estadisticas',
                    'icono' => 'far fa-circle',
                    'orden' => 20,
                ],
            ];

            foreach ($items as $item) {
                MenuItem::query()->updateOrCreate(
                    ['clave' => $item['clave']],
                    [
                        'parent_id' => $padres[$item['parent']]->id,
                        'nombre' => $item['nombre'],
                        'funcionalidad' => $item['funcionalidad'],
                        'route_name' => $item['route_name'],
                        'active_path' => $item['active_path'],
                        'icono' => $item['icono'],
                        'orden' => $item['orden'],
                        'state' => 'a',
                    ]
                );
            }
        });
    }
}
