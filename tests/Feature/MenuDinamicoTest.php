<?php

namespace Tests\Feature;

use App\Models\MenuItem;
use App\Models\User;
use App\Services\MenuDinamicoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MenuDinamicoTest extends TestCase
{
    use RefreshDatabase;

    public function test_menu_se_construye_desde_bd_y_filtra_por_permiso(): void
    {
        MenuItem::query()->delete();

        $rolId = DB::table('roles')->insertGetId([
            'nombre' => 'Rol de prueba',
            'descripcion' => 'Prueba de menú dinámico',
            'state' => 'a',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $usuarioId = DB::table('users')->insertGetId([
            'nombre' => 'Usuario',
            'apellido' => 'Prueba',
            'email' => 'menu@example.test',
            'username' => 'menu_test',
            'password' => bcrypt('password'),
            'id_rol' => $rolId,
            'state' => 'a',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('privilegios')->insert([
            [
                'funcionalidad' => 'Producto',
                'id_rol' => $rolId,
                'leer' => true,
                'agregar' => false,
                'modificar' => false,
                'borrar' => false,
                'state' => 'a',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'funcionalidad' => 'Usuario',
                'id_rol' => $rolId,
                'leer' => false,
                'agregar' => false,
                'modificar' => false,
                'borrar' => false,
                'state' => 'a',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $grupo = MenuItem::query()->create([
            'clave' => 'grupo-prueba',
            'nombre' => 'Grupo inicial',
            'icono' => 'fas fa-boxes',
            'orden' => 10,
            'state' => 'a',
        ]);

        MenuItem::query()->create([
            'clave' => 'producto-prueba',
            'parent_id' => $grupo->id,
            'nombre' => 'Producto desde BD',
            'funcionalidad' => 'Producto',
            'route_name' => 'producto.index',
            'active_path' => '/producto',
            'icono' => 'far fa-circle',
            'orden' => 10,
            'state' => 'a',
        ]);

        MenuItem::query()->create([
            'clave' => 'usuario-prueba',
            'parent_id' => $grupo->id,
            'nombre' => 'Usuarios ocultos',
            'funcionalidad' => 'Usuario',
            'route_name' => 'usuario.index',
            'active_path' => '/usuario',
            'icono' => 'far fa-circle',
            'orden' => 20,
            'state' => 'a',
        ]);

        $usuario = User::query()->findOrFail($usuarioId);
        $servicio = app(MenuDinamicoService::class);

        $menu = $servicio->paraUsuario($usuario);

        $this->assertCount(1, $menu);
        $this->assertSame('Grupo inicial', $menu[0]['nombre']);
        $this->assertCount(1, $menu[0]['children']);
        $this->assertSame(
            'Producto desde BD',
            $menu[0]['children'][0]['nombre']
        );
        $this->assertSame(
            '/producto',
            $menu[0]['children'][0]['ruta']
        );

        $grupo->update(['nombre' => 'Grupo renombrado en BD']);

        $menuActualizado = $servicio->paraUsuario($usuario);

        $this->assertSame(
            'Grupo renombrado en BD',
            $menuActualizado[0]['nombre']
        );
    }
}
