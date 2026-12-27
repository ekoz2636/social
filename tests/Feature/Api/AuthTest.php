<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Models\User;
use Tests\TestCase;

class AuthTest extends TestCase
{
    private const string PASSWORD = '000000';
    private const string NEW_EMAIL = 'test_unique_338824@example.com';

    private User $user;

    public function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create([
            'email' => 'test_api_338823@example.com',
            'password' => bcrypt(self::PASSWORD),
            'date_of_birth' => '1990-05-06',
            'deleted_at' => null,
        ]);
    }

    public function tearDown(): void
    {
        $this->user->forceDelete();
        User::query()->where('email', self::NEW_EMAIL)->forceDelete();

        parent::tearDown();
    }

    public function testLogin(): void
    {
        $this->withSession(['_token' => 'old'])
            ->post('/api/auth/login', ['email' => 'TEST_api_338823@Example.com', 'password' => self::PASSWORD])
            ->assertOk()
            ->assertJsonPath('data.id', $this->user->id)
            ->assertJsonPath('data.firstName', $this->user->first_name)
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

    public function testLoginWithWrongCredentials(): void
    {
        foreach ([[$this->user->email, 'wrong'], ['nobody_338823@example.com', self::PASSWORD]] as [$email, $password]) {
            $this->post('/api/auth/login', ['email' => $email, 'password' => $password])
                ->assertUnprocessable()
                ->assertJsonPath('errors', ['email' => ['Incorrect login or password.']]);
        }

        $this->post('/api/auth/login')->assertUnprocessable()->assertJsonValidationErrors(['email', 'password']);
        $this->assertGuest();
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

    public function testRegister(): void
    {
        $this->withSession(['_token' => 'old'])
            ->post('/api/auth/register', $this->registerData(['email' => 'Test_Unique_338824@example.com', 'dayOfBirth' => 26, 'monthOfBirth' => 10, 'yearOfBirth' => 2000]))
            ->assertCreated()
            ->assertJsonPath('data.firstName', 'John')
            ->assertJsonPath('data.yearOfBirth', 2000)
            ->assertJsonPath('data.visibilityMode', 2)
            ->assertJsonPath('data.deletedAt', null);

        $user = User::query()->where('email', self::NEW_EMAIL)->firstOrFail();
        $this->assertAuthenticatedAs($user);
        $this->assertNotSame('old', session()->token(), 'The session must be regenerated.');
    }

    public function testRegisterValidation(): void
    {
        $this->post('/api/auth/register', $this->registerData(['password_confirmation' => 'other', 'firstName' => 'J']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['password', 'firstName']);
        $this->post('/api/auth/register', $this->registerData(['email' => ['array']]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email']);
        $this->assertGuest();
    }

    public function testRegisterWithTakenEmail(): void
    {
        $taken = ['email' => 'TEST_api_338823@example.com'];
        $this->post('/api/auth/register', $this->registerData($taken))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email' => 'The email has already been taken.']);

        $this->user->delete();
        $this->post('/api/auth/register', $this->registerData($taken))->assertUnprocessable()->assertJsonValidationErrors(['email']);
    }

    public function testLogout(): void
    {
        $this->actingAs($this->user)->withSession(['_token' => 'old', 'secret' => 'value'])
            ->post('/api/auth/logout')
            ->assertNoContent()
            ->assertSessionMissing('secret');

        $this->assertGuest();
        $this->assertNotSame('old', session()->token(), 'The session must be regenerated.');
        $this->post('/api/auth/logout')->assertUnauthorized();
    }

    public function testMe(): void
    {
        $this->get('/api/me')->assertUnauthorized();

        $this->actingAs($this->user)->get('/api/me')
            ->assertOk()
            ->assertJsonPath('data.id', $this->user->id)
            ->assertJsonPath('data.avatar', $this->user->avatar);
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    private function registerData(array $data = []): array
    {
        return $data + [
            'email' => self::NEW_EMAIL,
            'password' => self::PASSWORD,
            'password_confirmation' => self::PASSWORD,
            'firstName' => 'John',
            'lastName' => 'Doe',
        ];
    }
}
