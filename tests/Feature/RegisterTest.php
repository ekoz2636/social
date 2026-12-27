<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Carbon\Exceptions\InvalidDateException;
use Illuminate\Foundation\Testing\WithoutMiddleware;
use Tests\TestCase;

class RegisterTest extends TestCase
{
    use WithoutMiddleware;

    public function testRegister(): void
    {
        $post = [
            'email' => 'test_unique_338822@example.com',
            'password' => '000000',
            'password_confirmation' => '000000',
            'firstName' => 'John',
            'lastName' => 'Doe',
        ];

        $response = $this->post('auth/register', $post);
        $response->assertSessionHasNoErrors();
        $response->assertRedirect('/profile/view');
        $user = User::query()->where(['email' => $post['email']])->firstOrFail();
        $user->forceDelete();
    }

    /**
     * @depends testRegister
     */
    public function testRegisterFull(): void
    {
        $post = [
            'email' => 'test_unique_338822@example.com',
            'password' => '000000',
            'password_confirmation' => '000000',
            'firstName' => 'John',
            'lastName' => 'Doe',
            'dayOfBirth' => 26,
            'monthOfBirth' => 10,
            'yearOfBirth' => 2000,
        ];

        $response = $this->post('auth/register', $post);
        $response->assertSessionHasNoErrors();
        $response->assertRedirect('/profile/view');
        $user = User::query()->where(['email' => $post['email']])->firstOrFail();
        $user->forceDelete();
    }

    public function testRegisterFailFirstname(): void
    {
        $postShortFirstname = [
            'email' => 'test@example.com',
            'password' => '000000',
            'password_confirmation' => '000000',
            'firstName' => 'J',
            'lastName' => 'Doe',
        ];

        $response = $this->post('auth/register', $postShortFirstname);
        $response->assertSessionHasErrors(['firstName' => 'The first name must be at least 2 characters.']);

        $postNoFirstname = [
            'email' => 'test@example.com',
            'password' => '000000',
            'password_confirmation' => '000000',
            'lastName' => 'Doe',
        ];
        $response = $this->post('auth/register', $postNoFirstname);
        $response->assertSessionHasErrors(['firstName' => 'The first name field is required.']);
    }

    public function testRegisterFailLastname(): void
    {
        $postNoLastname = [
            'email' => 'test@example.com',
            'password' => '000000',
            'password_confirmation' => '000000',
            'firstName' => 'J',
        ];

        $response = $this->post('auth/register', $postNoLastname);
        $response->assertSessionHasErrors(['lastName' => 'The last name field is required.']);
    }

    public function testRegisterFailEmail(): void
    {
        $postWrongEmail = [
            'email' => 'wrong_email',
            'password' => '000000',
            'password_confirmation' => '000000',
            'firstName' => 'John',
            'lastName' => 'Doe',
        ];

        $response = $this->post('auth/register', $postWrongEmail);
        $response->assertSessionHasErrors(['email' => 'The email must be a valid email address.']);
    }

    public function testRegisterFailTakenEmail(): void
    {
        $user = User::factory()->create(['email' => 'test_unique_338822@example.com']);

        $response = $this->post('auth/register', [
            'email' => 'Test_Unique_338822@example.com',
            'password' => '000000',
            'password_confirmation' => '000000',
            'firstName' => 'John',
            'lastName' => 'Doe',
        ]);
        $user->forceDelete();
        $response->assertSessionHasErrors(['email' => 'The email has already been taken.']);
    }

    public function testRegisterFailPassword(): void
    {
        $postPasswordNotConfirmed = [
            'email' => 'test@example.com',
            'password' => '000000',
            'password_confirmation' => '111111',
            'firstName' => 'John',
            'lastName' => 'Doe',
        ];

        $response = $this->post('auth/register', $postPasswordNotConfirmed);
        $response->assertSessionHasErrors(['password' => 'The password confirmation does not match.']);
    }

    public function testRegisterFailDateOfBirth(): void
    {
        $postWrongDate = [
            'email' => 'test@example.com',
            'password' => '000000',
            'password_confirmation' => '000000',
            'firstName' => 'John',
            'lastName' => 'Doe',
            'dayOfBirth' => 30,
            'monthOfBirth' => 2,
            'yearOfBirth' => 2020,
        ];

        $response = $this->post('auth/register', $postWrongDate);
        $this->assertInstanceOf(InvalidDateException::class, $response->exception);

        $postFutureDate = [
            'email' => 'test@example.com',
            'password' => '000000',
            'password_confirmation' => '000000',
            'firstName' => 'John',
            'lastName' => 'Doe',
            'dayOfBirth' => 1,
            'monthOfBirth' => 1,
            'yearOfBirth' => 2120,
        ];

        $response = $this->post('auth/register', $postFutureDate);
        $response->assertSessionHasErrors(['date' => 'Date of birth is greater than the current date.']);
    }
}
