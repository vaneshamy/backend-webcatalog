<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_login_and_receive_token(): void
    {
        $user = User::factory()->create(['email' => 'admin@kencana.test', 'password' => 'password123']);

        $this->postJson('/api/auth/login', ['email' => 'admin@kencana.test', 'password' => 'password123'])
            ->assertOk()
            ->assertJsonPath('user.id', $user->id)
            ->assertJsonStructure(['token', 'user' => ['id', 'name', 'email']]);
    }

    public function test_wrong_password_is_rejected_with_field_error(): void
    {
        User::factory()->create(['email' => 'admin@kencana.test', 'password' => 'password123']);

        $this->postJson('/api/auth/login', ['email' => 'admin@kencana.test', 'password' => 'salah'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.email.0', 'Email atau password salah.');
    }

    public function test_empty_login_fields_are_rejected(): void
    {
        $this->postJson('/api/auth/login', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email', 'password']);
    }

    public function test_login_is_rate_limited(): void
    {
        foreach (range(1, 5) as $attempt) {
            $this->postJson('/api/auth/login', ['email' => 'x@kencana.test', 'password' => 'salah']);
        }

        $this->postJson('/api/auth/login', ['email' => 'x@kencana.test', 'password' => 'salah'])
            ->assertTooManyRequests();
    }

    public function test_admin_endpoints_require_token(): void
    {
        $this->getJson('/api/auth/me')->assertUnauthorized();
        $this->getJson('/api/admin/dashboard')->assertUnauthorized();
        $this->getJson('/api/admin/products')->assertUnauthorized();
    }

    public function test_logout_revokes_the_token(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('test')->plainTextToken;

        $this->withToken($token)->getJson('/api/auth/me')->assertOk()->assertJsonPath('data.email', $user->email);
        $this->withToken($token)->postJson('/api/auth/logout')->assertOk();

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }
}
