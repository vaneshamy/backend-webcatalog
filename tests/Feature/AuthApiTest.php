<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Laravel\Sanctum\PersonalAccessToken;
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

    public function test_remember_device_issues_long_lived_token(): void
    {
        User::factory()->create(['email' => 'admin@kencana.test', 'password' => 'password123']);
        $credentials = ['email' => 'admin@kencana.test', 'password' => 'password123'];

        $this->postJson('/api/auth/login', $credentials)->assertOk();
        $this->postJson('/api/auth/login', [...$credentials, 'remember' => true])->assertOk();

        [$session, $remembered] = PersonalAccessToken::query()->orderBy('id')->get()->all();
        $this->assertTrue($session->expires_at->lessThanOrEqualTo(now()->addHours(12)));
        $this->assertTrue($remembered->expires_at->greaterThan(now()->addDays(29)));
    }

    public function test_forgot_password_sends_reset_link_without_revealing_unknown_email(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'admin@kencana.test']);

        $known = $this->postJson('/api/auth/forgot-password', ['email' => 'admin@kencana.test'])->assertOk();
        $unknown = $this->postJson('/api/auth/forgot-password', ['email' => 'lain@kencana.test'])->assertOk();

        $this->assertSame($known->json('message'), $unknown->json('message'));
        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use ($user): bool {
            $url = $notification->toMail($user)->actionUrl;

            return str_starts_with($url, config('app.frontend_url').'/reset-password?token=');
        });
    }

    public function test_password_can_be_reset_and_old_tokens_are_revoked(): void
    {
        $user = User::factory()->create(['email' => 'admin@kencana.test']);
        $user->createToken('lama');
        $token = Password::createToken($user);

        $this->postJson('/api/auth/reset-password', [
            'token' => $token,
            'email' => 'admin@kencana.test',
            'password' => 'katasandibaru',
            'password_confirmation' => 'katasandibaru',
        ])->assertOk();

        $this->assertTrue(Hash::check('katasandibaru', $user->fresh()->password));
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_invalid_reset_token_is_rejected(): void
    {
        User::factory()->create(['email' => 'admin@kencana.test']);

        $this->postJson('/api/auth/reset-password', [
            'token' => 'token-palsu',
            'email' => 'admin@kencana.test',
            'password' => 'katasandibaru',
            'password_confirmation' => 'katasandibaru',
        ])->assertUnprocessable()->assertJsonValidationErrors('token');

        $this->postJson('/api/auth/reset-password', [
            'token' => 'token-palsu',
            'email' => 'admin@kencana.test',
            'password' => 'pendek',
            'password_confirmation' => 'beda',
        ])->assertUnprocessable()->assertJsonPath('errors.password.0', 'Kata sandi minimal 8 karakter.');
    }
}
