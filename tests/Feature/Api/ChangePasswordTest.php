<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ChangePasswordTest extends TestCase
{
    private const string URL = '/api/profile/settings/change-password';
    private const string PASSWORD = 'current-338830';

    private User $user;

    public function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create([
            'password' => bcrypt(self::PASSWORD),
            'deleted_at' => null,
        ]);
    }

    public function tearDown(): void
    {
        $this->user->forceDelete();

        parent::tearDown();
    }

    public function testEdgeWhitespaceOfTheNewPasswordIsKept(): void
    {
        $newPassword = ' secret123 ';

        $this->actingAs($this->user)->post(self::URL, $this->data($newPassword))
            ->assertOk()
            ->assertJsonPath('data.id', $this->user->id);

        $hash = $this->user->refresh()->password;
        $this->assertTrue(Hash::check($newPassword, $hash));
        $this->assertFalse(Hash::check('secret123', $hash));

        // the login form sends the password as it was typed, so only the untrimmed one may fit
        $this->becomeGuest();
        $this->post('/api/auth/login', ['email' => $this->user->email, 'password' => 'secret123'])->assertUnprocessable();
        $this->assertGuest();
        $this->post('/api/auth/login', ['email' => $this->user->email, 'password' => $newPassword])
            ->assertOk()
            ->assertJsonPath('data.id', $this->user->id);
    }

    public function testConfirmationIsComparedWithTheUntrimmedNewPassword(): void
    {
        $this->actingAs($this->user)->post(self::URL, $this->data('secret123 ', 'secret123'))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['new_password_confirmation']);

        $this->assertTrue(Hash::check(self::PASSWORD, $this->user->refresh()->password));
    }

    public function testConfirmationIsRequired(): void
    {
        $this->actingAs($this->user)->post(self::URL, ['password' => self::PASSWORD, 'new_password' => 'secret123'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.new_password_confirmation', ['The new password confirmation field is required.']);

        $this->assertTrue(Hash::check(self::PASSWORD, $this->user->refresh()->password));
    }

    public function testEmptyConfirmationIsRejected(): void
    {
        $this->actingAs($this->user)->post(self::URL, $this->data('secret123', ''))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['new_password_confirmation']);

        $this->assertTrue(Hash::check(self::PASSWORD, $this->user->refresh()->password));
    }

    /**
     * @param array<string, string> $data
     */
    #[DataProvider('routeGroups')]
    public function testOtherSessionsAreEnded(string $method, string $url, array $data): void
    {
        $this->login();
        // the session remembers the password hash on the first request after the login
        $this->get('/api/me')->assertOk();
        $firstBrowser = session()->all();

        $this->becomeGuest();
        $this->login();
        $this->post(self::URL, $this->data('secret123'))->assertOk();

        $this->becomeGuest();
        $this->withSession($firstBrowser)->call($method, $url, $data)
            ->assertUnauthorized()
            ->assertExactJson(['message' => 'Unauthenticated.']);
        $this->assertGuest();
    }

    /**
     * @return array<string, array{string, string, array<string, string>}>
     */
    public static function routeGroups(): array
    {
        return [
            'api' => ['GET', '/api/me', []],
            'web' => ['POST', '/broadcasting/auth', ['channel_name' => 'private-dialog.1.2', 'socket_id' => '1234.5678']],
        ];
    }

    public function testSessionThatChangedThePasswordStaysLoggedIn(): void
    {
        $this->login();
        $this->get('/api/me')->assertOk();
        $this->post(self::URL, $this->data('secret123'))->assertOk();

        // the next request reads the user from the session again
        $this->app->make('auth')->forgetGuards();
        $this->get('/api/me')->assertOk()->assertJsonPath('data.id', $this->user->id);
        $this->assertAuthenticatedAs($this->user);
    }

    private function login(): void
    {
        $this->post('/api/auth/login', ['email' => $this->user->email, 'password' => self::PASSWORD])->assertOk();
    }

    /**
     * @return array<string, string>
     */
    private function data(string $newPassword, ?string $confirmation = null): array
    {
        return [
            'password' => self::PASSWORD,
            'new_password' => $newPassword,
            'new_password_confirmation' => $confirmation ?? $newPassword,
        ];
    }

    /**
     * A new browser: no session and no user kept by the guard from the previous request.
     */
    private function becomeGuest(): void
    {
        $this->flushSession();
        $this->app->make('auth')->forgetGuards();
    }
}
