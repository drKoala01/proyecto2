<?php

namespace Tests\Feature;

use App\Models\Pedido;
use App\Models\PlanPago;
use App\Models\Privilegio;
use App\Models\Role;
use App\Models\User;
use App\Services\NotificacionSistemaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NotificacionesSistemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_pedidos_de_cliente_y_promotor_notifican_al_vendedor_sin_duplicados(): void
    {
        $rolCliente = $this->crearRol('Cliente');
        $rolPromotor = $this->crearRol('Promotor');
        $rolVendedor = $this->crearRol('Vendedor');

        Privilegio::query()->create([
            'funcionalidad' => 'PlanPago',
            'id_rol' => $rolVendedor->id,
            'leer' => true,
            'agregar' => true,
            'modificar' => true,
            'borrar' => false,
            'state' => 'a',
        ]);

        Privilegio::query()->create([
            'funcionalidad' => 'Pedido',
            'id_rol' => $rolVendedor->id,
            'leer' => true,
            'agregar' => false,
            'modificar' => false,
            'borrar' => false,
            'state' => 'a',
        ]);

        $cliente = $this->crearUsuario($rolCliente, 'cliente@test.local');
        $promotor = $this->crearUsuario($rolPromotor, 'promotor@test.local');
        $vendedor = $this->crearUsuario($rolVendedor, 'vendedor@test.local');

        $pedidoCliente = $this->crearPedido($cliente, 150.00);
        $pedidoPromotor = $this->crearPedido($cliente, 240.00);
        $service = app(NotificacionSistemaService::class);

        $service->notificarPedidoCreado($pedidoCliente, $cliente);
        $service->notificarPedidoCreado($pedidoCliente, $cliente);
        $service->notificarPedidoCreado($pedidoPromotor, $promotor);

        $notificaciones = $vendedor->notifications()
            ->latest('created_at')
            ->get();

        $this->assertCount(2, $notificaciones);
        $this->assertSame(
            ['promotor', 'cliente'],
            $notificaciones
                ->pluck('data.origen')
                ->sortDesc()
                ->values()
                ->all()
        );
        $this->assertSame(2, $vendedor->unreadNotifications()->count());
    }

    public function test_pedido_creado_por_usuario_interno_no_notifica_a_vendedores(): void
    {
        $rolCliente = $this->crearRol('Cliente');
        $rolVendedor = $this->crearRol('Vendedor');

        Privilegio::query()->create([
            'funcionalidad' => 'PlanPago',
            'id_rol' => $rolVendedor->id,
            'leer' => true,
            'agregar' => true,
            'modificar' => true,
            'borrar' => false,
            'state' => 'a',
        ]);

        Privilegio::query()->create([
            'funcionalidad' => 'Pedido',
            'id_rol' => $rolVendedor->id,
            'leer' => true,
            'agregar' => false,
            'modificar' => false,
            'borrar' => false,
            'state' => 'a',
        ]);

        $cliente = $this->crearUsuario($rolCliente, 'cliente2@test.local');
        $vendedor = $this->crearUsuario($rolVendedor, 'vendedor2@test.local');
        $pedido = $this->crearPedido($cliente, 80.00);

        app(NotificacionSistemaService::class)
            ->notificarPedidoCreado($pedido, $vendedor);

        $this->assertSame(0, $vendedor->notifications()->count());
    }

    public function test_plan_habilitado_notifica_solo_al_cliente_propietario(): void
    {
        $rolCliente = $this->crearRol('Cliente');
        $rolVendedor = $this->crearRol('Vendedor');

        $cliente = $this->crearUsuario($rolCliente, 'cliente3@test.local');
        $otroCliente = $this->crearUsuario(
            $rolCliente,
            'otro.cliente@test.local'
        );
        $vendedor = $this->crearUsuario(
            $rolVendedor,
            'vendedor3@test.local'
        );
        $pedido = $this->crearPedido($cliente, 300.00);

        $plan = PlanPago::query()->create([
            'id_pedido' => $pedido->id,
            'cantidad_cuotas' => 3,
            'monto_cuota' => 100.00,
            'total_deuda' => 300.00,
            'saldo_pendiente' => 300.00,
            'fecha_inicio' => now()->toDateString(),
            'estado_plan' => 'pendiente',
            'state' => 'a',
        ]);

        $service = app(NotificacionSistemaService::class);
        $service->notificarPlanHabilitado($plan, $vendedor);
        $service->notificarPlanHabilitado($plan, $vendedor);

        $this->assertSame(1, $cliente->notifications()->count());
        $this->assertSame(0, $otroCliente->notifications()->count());
        $this->assertSame(
            'plan_pago_habilitado',
            $cliente->notifications()->first()->data['tipo']
        );
    }

    public function test_usuario_no_puede_marcar_notificacion_ajena_como_leida(): void
    {
        $rolCliente = $this->crearRol('Cliente');
        $rolVendedor = $this->crearRol('Vendedor');
        $cliente = $this->crearUsuario($rolCliente, 'cliente4@test.local');
        $otroUsuario = $this->crearUsuario(
            $rolCliente,
            'otro.usuario@test.local'
        );
        $vendedor = $this->crearUsuario(
            $rolVendedor,
            'vendedor4@test.local'
        );
        $pedido = $this->crearPedido($cliente, 120.00);

        $plan = PlanPago::query()->create([
            'id_pedido' => $pedido->id,
            'cantidad_cuotas' => 2,
            'monto_cuota' => 60.00,
            'total_deuda' => 120.00,
            'saldo_pendiente' => 120.00,
            'fecha_inicio' => now()->toDateString(),
            'estado_plan' => 'pendiente',
            'state' => 'a',
        ]);

        app(NotificacionSistemaService::class)
            ->notificarPlanHabilitado($plan, $vendedor);

        $notificacion = $cliente->notifications()->firstOrFail();

        $this->actingAs($otroUsuario)
            ->post(route('notificaciones.leer', $notificacion->id))
            ->assertNotFound();

        $this->assertNull($notificacion->fresh()->read_at);

        $this->actingAs($cliente)
            ->post(route('notificaciones.leer', $notificacion->id))
            ->assertRedirect();

        $this->assertNotNull($notificacion->fresh()->read_at);
    }

    private function crearRol(string $nombre): Role
    {
        return Role::query()->create([
            'nombre' => $nombre,
            'descripcion' => "Rol {$nombre} de prueba",
            'state' => 'a',
        ]);
    }

    private function crearUsuario(Role $rol, string $email): User
    {
        return User::factory()->create([
            'nombre' => ucfirst(strtok($email, '@')),
            'apellido' => 'Prueba',
            'email' => $email,
            'username' => str_replace(
                ['@', '.'],
                '_',
                $email
            ),
            'id_rol' => $rol->id,
            'state' => 'a',
        ]);
    }

    private function crearPedido(User $cliente, float $total): Pedido
    {
        return Pedido::query()->create([
            'fecha_pedido' => now()->toDateString(),
            'id_cliente' => $cliente->id,
            'total' => $total,
            'estado_pedido' => 'pendiente',
            'observacion' => 'Pedido de prueba de notificaciones',
            'state' => 'a',
        ]);
    }
}
