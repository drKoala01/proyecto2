<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PasswordUpdateTest extends TestCase
{
    use RefreshDatabase;

    public function test_password_can_be_updated_from_profile(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->from('/profile')
            ->patch('/profile', $this->profilePayload($user, [
                'current_password' => 'password',
                'password' => 'new-password',
                'password_confirmation' => 'new-password',
            ]));

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $this->assertTrue(
            Hash::check('new-password', $user->refresh()->password)
        );
    }

    public function test_current_password_is_required_to_update_password(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->from('/profile')
            ->patch('/profile', $this->profilePayload($user, [
                'current_password' => 'wrong-password',
                'password' => 'new-password',
                'password_confirmation' => 'new-password',
            ]));

        $response
            ->assertSessionHasErrors('current_password')
            ->assertRedirect('/profile');

        $this->assertTrue(
            Hash::check('password', $user->refresh()->password)
        );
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
