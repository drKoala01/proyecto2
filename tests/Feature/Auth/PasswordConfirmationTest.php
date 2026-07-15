<?php

namespace Tests\Feature\Auth;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class PasswordConfirmationTest extends TestCase
{
    public function test_password_confirmation_routes_are_disabled(): void
    {
        $this->assertFalse(Route::has('password.confirm'));
        $this->assertFalse(Route::has('password.confirmation'));

        $this->get('/confirm-password')->assertNotFound();
        $this->post('/confirm-password', [
            'password' => 'password',
        ])->assertNotFound();
    }
}
