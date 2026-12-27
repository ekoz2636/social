<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Http\Middleware\VerifyCsrfToken;
use App\Models\User;
use Illuminate\Contracts\Encryption\Encrypter;
use Tests\TestCase;

/**
 * The requests have an invalid body: 422 means that the CSRF check has passed, and nothing is changed.
 */
class CsrfTest extends TestCase
{
    private const string URL = '/api/messages/send';

    private User $user;

    public function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create(['deleted_at' => null]);
        $this->actingAs($this->user);

        // the framework skips the check in tests
        $this->app->instance(VerifyCsrfToken::class, new class ($this->app, $this->app->make(Encrypter::class)) extends VerifyCsrfToken {
            protected function runningUnitTests(): bool
            {
                return false;
            }
        });
    }

    public function tearDown(): void
    {
        $this->user->forceDelete();

        parent::tearDown();
    }

    public function testWithoutToken(): void
    {
        $this->post(self::URL)->assertStatus(419)->assertJsonStructure(['message']);
    }

    public function testCrossSiteRequest(): void
    {
        $this->post(self::URL, [], ['Sec-Fetch-Site' => 'cross-site'])->assertStatus(419);
        $this->post(self::URL, [], ['Sec-Fetch-Site' => 'same-site'])->assertStatus(419);
    }

    public function testWrongToken(): void
    {
        $this->withSession(['_token' => 'right'])->post(self::URL, [], ['X-CSRF-TOKEN' => 'wrong'])->assertStatus(419);
    }

    public function testSameOriginRequest(): void
    {
        $this->post(self::URL, [], ['Sec-Fetch-Site' => 'same-origin'])->assertUnprocessable();
    }

    public function testTokenFromCookie(): void
    {
        $response = $this->get('/api/csrf-cookie')->assertNoContent();
        $cookie = $response->getCookie('XSRF-TOKEN', false);
        $this->assertNotNull($cookie);
        $this->assertFalse($cookie->isHttpOnly(), 'The client must be able to read the token.');
        $this->assertSame('lax', $cookie->getSameSite());

        $this->post(self::URL, [], ['X-XSRF-TOKEN' => (string) $cookie->getValue()])->assertUnprocessable();
    }

    public function testCookieIsAvailableToGuest(): void
    {
        $this->app->make('auth')->forgetGuards();

        $this->get('/api/csrf-cookie')->assertNoContent()->assertCookie('XSRF-TOKEN');
    }

    public function testReadingIsNotChecked(): void
    {
        $this->get('/api/dialogs/chunk')->assertOk();
    }
}
