<?php

namespace Tests\Feature\Api;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The React client (a "stateful" origin) signs in with a session cookie instead of a bearer token. */
class SpaSessionAuthTest extends TestCase
{
    use RefreshDatabase;

    private const ORIGIN = 'http://localhost:5180';

    private function spa(): static
    {
        return $this->withHeaders(['Origin' => self::ORIGIN, 'Referer' => self::ORIGIN.'/', 'Accept' => 'application/json']);
    }

    public function test_csrf_cookie_endpoint_sets_the_xsrf_cookie(): void
    {
        $this->spa()->get('/sanctum/csrf-cookie')->assertNoContent()->assertCookie('XSRF-TOKEN');
    }

    public function test_login_from_the_spa_starts_a_session_and_returns_no_token(): void
    {
        $user = User::factory()->create(['password' => 'secret-pass']);

        $this->spa()->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'secret-pass'])
            ->assertOk()
            ->assertJsonPath('user.id', $user->id)
            ->assertJsonMissingPath('token');

        $this->assertAuthenticatedAs($user, 'web');
        $this->spa()->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('user.email', $user->email);
        $this->spa()->getJson('/api/v1/notes')->assertOk();
    }

    public function test_register_from_the_spa_signs_in(): void
    {
        $this->spa()->postJson('/api/v1/auth/register', [
            'name' => 'Ada', 'email' => 'ada@example.com', 'password' => 'secret-pass', 'password_confirmation' => 'secret-pass',
        ])->assertCreated()->assertJsonPath('user.email', 'ada@example.com')->assertJsonMissingPath('token');

        $this->assertAuthenticated('web');
    }

    public function test_logout_ends_the_session(): void
    {
        $user = User::factory()->create(['password' => 'secret-pass']);
        $this->spa()->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'secret-pass'])->assertOk();

        $this->spa()->postJson('/api/v1/auth/logout')->assertNoContent();

        $this->assertGuest('web');
    }

    public function test_guests_get_a_json_401_not_a_redirect(): void
    {
        $this->get('/api/v1/notes')->assertUnauthorized()->assertJsonPath('message', 'Unauthenticated.');
    }

    public function test_cors_allows_the_spa_origin_with_credentials(): void
    {
        $this->withHeaders(['Origin' => self::ORIGIN, 'Access-Control-Request-Method' => 'POST'])
            ->options('/api/v1/auth/login')
            ->assertHeader('Access-Control-Allow-Origin', self::ORIGIN)
            ->assertHeader('Access-Control-Allow-Credentials', 'true');
    }

    public function test_root_describes_the_api(): void
    {
        $this->get('/')->assertOk()->assertJsonStructure(['name', 'api', 'health']);
    }
}
