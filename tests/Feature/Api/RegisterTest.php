<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RegisterTest extends TestCase
{
    private const string URL = '/api/auth/register';
    private const string EMAIL = 'test_unique_338824@example.com';
    private const string PASSWORD = '000000';

    public function tearDown(): void
    {
        User::withTrashed()->where('email', self::EMAIL)->forceDelete();

        parent::tearDown();
    }

    public function testRegister(): void
    {
        $this->post(self::URL, $this->data())->assertCreated()->assertJsonPath('data.dayOfBirth', null);

        $this->assertNull(User::query()->where('email', self::EMAIL)->sole()->date_of_birth);
    }

    public function testRegisterWithDateOfBirth(): void
    {
        $this->withSession(['_token' => 'old'])
            ->post(self::URL, $this->data([
                'email' => 'Test_Unique_338824@example.com',
                'dayOfBirth' => 26,
                'monthOfBirth' => 10,
                'yearOfBirth' => 2000,
            ]))
            ->assertCreated()
            ->assertJsonPath('data.firstName', 'John')
            ->assertJsonPath('data.yearOfBirth', 2000)
            ->assertJsonPath('data.visibilityMode', 2)
            ->assertJsonPath('data.deletedAt', null);

        $user = User::query()->where('email', self::EMAIL)->sole();
        $this->assertSame('John', $user->first_name);
        $this->assertSame('Doe', $user->last_name);
        $this->assertSame('2000-10-26', $user->date_of_birth);
        $this->assertTrue(Hash::check(self::PASSWORD, $user->password));
        $this->assertAuthenticatedAs($user);
        $this->assertNotSame('old', session()->token(), 'The session must be regenerated.');
    }

    /**
     * @param array<string, mixed>        $data
     * @param array<string, list<string>> $errors
     */
    #[DataProvider('wrongData')]
    public function testWrongData(array $data, array $errors): void
    {
        $this->post(self::URL, $this->data($data))->assertUnprocessable()->assertJsonPath('errors', $errors);

        $this->assertGuest();
        $this->assertSame(0, User::query()->where('email', self::EMAIL)->count());
    }

    /**
     * @return array<string, array{array<string, mixed>, array<string, list<string>>}>
     */
    public static function wrongData(): array
    {
        return [
            'short first name' => [['firstName' => 'J'], ['firstName' => ['The first name must be at least 2 characters.']]],
            'no first name' => [['firstName' => null], ['firstName' => ['The first name field is required.']]],
            'no last name' => [['lastName' => null], ['lastName' => ['The last name field is required.']]],
            'wrong email' => [['email' => 'wrong_email'], ['email' => ['The email must be a valid email address.']]],
            'email is an array' => [['email' => ['array']], ['email' => ['The email must be a valid email address.']]],
            'password is not confirmed' => [
                ['password_confirmation' => '111111'],
                ['password' => ['The password confirmation does not match.']],
            ],
        ];
    }

    #[DataProvider('emailOwners')]
    public function testTakenEmail(?string $deletedAt): void
    {
        User::factory()->create(['email' => self::EMAIL, 'deleted_at' => $deletedAt]);

        $this->post(self::URL, $this->data(['email' => 'TEST_unique_338824@example.com']))
            ->assertUnprocessable()
            ->assertJsonPath('errors', ['email' => ['The email has already been taken.']]);
    }

    /**
     * @return array<string, array{string|null}>
     */
    public static function emailOwners(): array
    {
        return [
            'active owner' => [null],
            'deleted owner' => ['2026-01-05 12:00:00'],
        ];
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    private function data(array $data = []): array
    {
        return $data + [
            'email' => self::EMAIL,
            'password' => self::PASSWORD,
            'password_confirmation' => self::PASSWORD,
            'firstName' => 'John',
            'lastName' => 'Doe',
        ];
    }
}
