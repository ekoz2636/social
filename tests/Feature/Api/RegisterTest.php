<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Models\User;
use Tests\TestCase;

class RegisterTest extends TestCase
{
    public function testRegister(): void
    {
        $post = [
            'email' => 'test_unique_338822@example.com',
            'password' => '000000',
            'password_confirmation' => '000000',
            'firstName' => 'John',
            'lastName' => 'Doe',
        ];

        $response = $this->post('/api/auth/register', $post);
        $response->assertCreated();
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

        $response = $this->post('/api/auth/register', $post);
        $response->assertCreated();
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

        $response = $this->post('/api/auth/register', $postShortFirstname);
        $response->assertJsonValidationErrors(['firstName' => 'The first name must be at least 2 characters.']);

        $postNoFirstname = [
            'email' => 'test@example.com',
            'password' => '000000',
            'password_confirmation' => '000000',
            'lastName' => 'Doe',
        ];
        $response = $this->post('/api/auth/register', $postNoFirstname);
        $response->assertJsonValidationErrors(['firstName' => 'The first name field is required.']);
    }

    public function testRegisterFailLastname(): void
    {
        $postNoLastname = [
            'email' => 'test@example.com',
            'password' => '000000',
            'password_confirmation' => '000000',
            'firstName' => 'J',
        ];

        $response = $this->post('/api/auth/register', $postNoLastname);
        $response->assertJsonValidationErrors(['lastName' => 'The last name field is required.']);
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

        $response = $this->post('/api/auth/register', $postWrongEmail);
        $response->assertJsonValidationErrors(['email' => 'The email must be a valid email address.']);
    }

    public function testRegisterFailTakenEmail(): void
    {
        $user = User::factory()->create(['email' => 'test_unique_338822@example.com']);

        $response = $this->post('/api/auth/register', [
            'email' => 'Test_Unique_338822@example.com',
            'password' => '000000',
            'password_confirmation' => '000000',
            'firstName' => 'John',
            'lastName' => 'Doe',
        ]);
        $user->forceDelete();
        $response->assertJsonValidationErrors(['email' => 'The email has already been taken.']);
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

        $response = $this->post('/api/auth/register', $postPasswordNotConfirmed);
        $response->assertJsonValidationErrors(['password' => 'The password confirmation does not match.']);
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

        $response = $this->post('/api/auth/register', $postWrongDate);
        $response->assertJsonValidationErrors(['date' => 'Date of birth is invalid.']);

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

        $response = $this->post('/api/auth/register', $postFutureDate);
        $response->assertJsonValidationErrors(['date' => 'Date of birth is greater than the current date.']);
    }
}
