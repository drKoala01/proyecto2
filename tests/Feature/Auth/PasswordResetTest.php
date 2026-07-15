<?php

namespace Tests\Feature\Auth;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_password_reset_request_screen_is_disabled(): void
    {
        $this->get('/forgot-password')->assertNotFound();
    }

    public function test_password_reset_request_endpoint_is_disabled(): void
    {
        $this->post('/forgot-password', [
            'email' => 'test@example.com',
        ])->assertNotFound();
    }

    public function test_password_reset_screen_is_disabled(): void
    {
        $this->get('/reset-password/token-de-prueba')->assertNotFound();
    }

    public function test_password_reset_endpoint_is_disabled(): void
    {
        $this->post('/reset-password', [
            'token' => 'token-de-prueba',
            'email' => 'test@example.com',
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ])->assertNotFound();
    }
}
