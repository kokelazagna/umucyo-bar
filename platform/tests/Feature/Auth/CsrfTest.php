<?php

namespace Tests\Feature\Auth;

use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * Laravel skips CSRF checks while unit tests run. This binds a variant that
 * does not, so the real Sanctum stateful pipeline is tested (B1.1 gap).
 */
class CsrfTest extends TestCase
{
    use AuthFixtures, DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->bind(ValidateCsrfToken::class, fn ($app) => new class($app, $app['encrypter']) extends ValidateCsrfToken
        {
            protected function runningUnitTests()
            {
                return false;
            }
        });
    }

    public function test_a_state_changing_request_without_a_token_is_rejected(): void
    {
        [$user] = $this->member();

        $this->login($user->username)->assertStatus(419);
    }

    public function test_the_same_request_with_the_session_token_succeeds(): void
    {
        [$user] = $this->member();
        $this->spa()->get('/sanctum/csrf-cookie')->assertNoContent();

        $this->spa()->withHeader('X-CSRF-TOKEN', session()->token())
            ->postJson('/api/v1/auth/login', ['login' => $user->username, 'password' => self::PASSWORD])
            ->assertOk();
    }

    public function test_logout_requires_a_token_too(): void
    {
        [$user] = $this->member();
        $this->spa()->get('/sanctum/csrf-cookie');
        $this->spa()->withHeader('X-CSRF-TOKEN', session()->token())
            ->postJson('/api/v1/auth/login', ['login' => $user->username, 'password' => self::PASSWORD])->assertOk();

        $this->spa()->postJson('/api/v1/auth/logout')->assertStatus(419);
    }
}
