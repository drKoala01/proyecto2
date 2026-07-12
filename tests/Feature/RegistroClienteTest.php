<?php

namespace Tests\Feature;

use App\Models\Privilegio;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RegistroClienteTest extends TestCase
{
    use RefreshDatabase;

    public function test_promotor_crea_solo_clientes_y_el_servidor_ignora_el_rol_enviado(): void
    {
        [$promotor, $rolCliente, $otroRol] = $this->prepararEscenario();

        $response = $this->actingAs($promotor)->post('/clientes', [
            'nombre' => 'Cliente Uno',
            'apellido' => 'Prueba',
            'ci' => 'CLI-001',
            'telefono' => '70001001',
            'email' => 'cliente.uno@example.test',
            'direccion' => 'Zona central',
            'username' => 'cliente_uno',
            'password' => 'Password123',
            'password_confirmation' => 'Password123',
            'id_rol' => $otroRol->id,
            'created_by' => null,
        ]);

        $response->assertRedirect(route('cliente.index'));

        $this->assertDatabaseHas('users', [
            'email' => 'cliente.uno@example.test',
            'id_rol' => $rolCliente->id,
            'created_by' => $promotor->id,
            'state' => 'a',
        ]);
    }

    public function test_promotor_no_puede_modificar_cliente_de_otro_promotor(): void
    {
        [$promotor, $rolCliente] = $this->prepararEscenario();

        $otroPromotor = User::factory()->create([
            'id_rol' => $promotor->id_rol,
            'state' => 'a',
        ]);

        $clienteAjeno = User::factory()->create([
            'id_rol' => $rolCliente->id,
            'created_by' => $otroPromotor->id,
            'state' => 'a',
        ]);

        $response = $this->actingAs($promotor)->put(
            "/clientes/{$clienteAjeno->id}",
            [
                'nombre' => 'Cambio no autorizado',
                'email' => $clienteAjeno->email,
                'username' => $clienteAjeno->username,
                'password' => null,
                'password_confirmation' => null,
            ]
        );

        $response->assertForbidden();
    }

    private function prepararEscenario(): array
    {
        $rolPromotor = Role::query()->create([
            'nombre' => 'Promotor',
            'descripcion' => 'Promotor de prueba',
            'state' => 'a',
        ]);

        $rolCliente = Role::query()->create([
            'nombre' => 'Cliente',
            'descripcion' => 'Cliente de prueba',
            'state' => 'a',
        ]);

        $otroRol = Role::query()->create([
            'nombre' => 'Administrador',
            'descripcion' => 'Otro rol',
            'state' => 'a',
        ]);

        Privilegio::query()->create([
            'funcionalidad' => 'RegistroCliente',
            'id_rol' => $rolPromotor->id,
            'leer' => true,
            'agregar' => true,
            'modificar' => true,
            'borrar' => true,
            'state' => 'a',
        ]);

        $promotor = User::factory()->create([
            'id_rol' => $rolPromotor->id,
            'state' => 'a',
        ]);

        return [$promotor, $rolCliente, $otroRol];
    }
}
