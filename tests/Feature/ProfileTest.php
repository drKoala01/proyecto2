<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_page_is_displayed(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/profile')
            ->assertOk();
    }

    public function test_profile_information_can_be_updated(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->patch('/profile', $this->profilePayload($user, [
                'nombre' => 'María',
                'apellido' => 'Pérez',
                'email' => 'perfil.actualizado@example.com',
                'username' => 'maria.perez',
            ]));

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $user->refresh();

        $this->assertSame('María', $user->nombre);
        $this->assertSame('Pérez', $user->apellido);
        $this->assertSame(
            'perfil.actualizado@example.com',
            $user->email
        );
        $this->assertSame('mariaperez', $user->username);
        $this->assertNull($user->email_verified_at);
    }

    public function test_email_verification_status_is_unchanged_when_email_does_not_change(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->patch('/profile', $this->profilePayload($user, [
                'nombre' => 'Nombre Actualizado',
            ]));

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $this->assertNotNull($user->refresh()->email_verified_at);
    }

    public function test_user_can_deactivate_their_account(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->delete('/profile', [
                'password' => 'password',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/');

        $this->assertGuest();
        $this->assertSame('i', $user->fresh()->state);
    }

    public function test_correct_password_is_required_to_deactivate_account(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->from('/profile')
            ->delete('/profile', [
                'password' => 'wrong-password',
            ]);

        $response
            ->assertSessionHasErrorsIn('userDeletion', 'password')
            ->assertRedirect('/profile');

        $this->assertSame('a', $user->fresh()->state);
    }

    private function profilePayload(User $user, array $overrides = []): array
    {
        return array_replace([
            'nombre' => $user->nombre,
            'apellido' => $user->apellido,
            'ci' => $user->ci,
            'telefono' => $user->telefono,
            'email' => $user->email,
            'direccion' => $user->direccion,
            'username' => $user->username,
            'current_password' => null,
            'password' => null,
            'password_confirmation' => null,
        ], $overrides);
    }
}
