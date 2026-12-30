<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AuthTest extends TestCase
{
    private const string EMAIL = 'test_api_338823@example.com';
    private const string PASSWORD = '000000';

    private User $user;

    public function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create([
            'email' => self::EMAIL,
            'password' => bcrypt(self::PASSWORD),
            'date_of_birth' => '1990-05-06',
            'deleted_at' => null,
        ]);
    }

    public function tearDown(): void
    {
        $this->user->forceDelete();

        parent::tearDown();
    }

    public function testLogin(): void
    {
        $this->withSession(['_token' => 'old'])
            ->post('/api/auth/login', ['email' => 'TEST_api_338823@Example.com', 'password' => self::PASSWORD])
            ->assertOk()
            ->assertJsonPath('data.id', $this->user->id)
            ->assertJsonPath('data.firstName', $this->user->first_name)
            ->assertJsonPath('data.email', 'test_ap********@exa****.com')
            ->assertJsonPath('data.dayOfBirth', 6)
            ->assertJsonPath('data.deletedAt', null)
            ->assertJsonMissingPath('data.password')
            ->assertSessionMissing('errors');

        $this->assertAuthenticatedAs($this->user);
        $this->assertNotSame('old', session()->token(), 'The session must be regenerated.');
    }

    public function testLoginOfDeletedUser(): void
    {
        $this->user->delete();

        $response = $this->post('/api/auth/login', ['email' => $this->user->email, 'password' => self::PASSWORD]);
        $response->assertOk()->assertJsonPath('data.avatar', '/images/deleted.png');
        $this->assertNotNull($response->json('data.deletedAt'));

        $this->get('/api/me')->assertOk()->assertJsonPath('data.id', $this->user->id);
    }

    #[DataProvider('wrongCredentials')]
    public function testWrongCredentials(string $email, string $password): void
    {
        $this->post('/api/auth/login', ['email' => $email, 'password' => $password])
            ->assertUnprocessable()
            ->assertJsonPath('errors', ['email' => ['Incorrect login or password.']]);

        $this->assertGuest();
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function wrongCredentials(): array
    {
        return [
            'wrong password' => [self::EMAIL, 'wrong'],
            'unknown email' => ['nobody_338823@example.com', self::PASSWORD],
        ];
    }

    public function testLoginValidation(): void
    {
        $this->post('/api/auth/login')->assertUnprocessable()->assertJsonValidationErrors(['email', 'password']);
    }

    public function testLoginRateLimit(): void
    {
        $wrong = ['email' => $this->user->email, 'password' => 'wrong'];
        for ($i = 0; $i < 10; ++$i) {
            $this->post('/api/auth/login', $wrong)->assertUnprocessable();
        }

        $this->post('/api/auth/login', $wrong)
            ->assertTooManyRequests()
            ->assertHeader('Retry-After')
            ->assertJsonStructure(['message']);
        $this->post('/api/auth/login', ['email' => 'nobody_338823@example.com', 'password' => 'wrong'])->assertUnprocessable();
    }

    public function testLogout(): void
    {
        $this->actingAs($this->user)->withSession(['_token' => 'old', 'secret' => 'value'])
            ->post('/api/auth/logout')
            ->assertNoContent()
            ->assertSessionMissing('secret');

        $this->assertGuest();
        $this->assertNotSame('old', session()->token(), 'The session must be regenerated.');
    }

    public function testMe(): void
    {
        $this->actingAs($this->user)->get('/api/me')
            ->assertOk()
            ->assertJsonPath('data.id', $this->user->id)
            ->assertJsonPath('data.avatar', $this->user->avatar);
    }
}
