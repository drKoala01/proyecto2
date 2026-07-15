<?php

namespace Database\Factories;

use App\Models\Role;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\User>
 */
class UserFactory extends Factory
{
    protected static ?string $password;

    public function definition(): array
    {
        return [
            'nombre' => fake()->firstName(),
            'apellido' => fake()->lastName(),
            'ci' => fake()->unique()->numerify('#######'),
            'telefono' => fake()->numerify('7#######'),
            'email' => fake()->unique()->safeEmail(),
            'direccion' => fake()->address(),
            'username' => fake()->unique()->userName(),
            'id_rol' => fn (): int => Role::query()->firstOrCreate(
                ['nombre' => 'Cliente'],
                [
                    'descripcion' => 'Rol base para pruebas automatizadas',
                    'state' => 'a',
                ]
            )->id,
            'state' => 'a',
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
        ];
    }

    public function unverified(): static
    {
        return $this->state(fn (array $attributes): array => [
            'email_verified_at' => null,
        ]);
    }
}
