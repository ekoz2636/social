<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\VerifyCsrfToken;
use App\Models\User;
use Tests\TestCase;

class AuthTest extends TestCase
{
    public function testHomepage(): void
    {
        // not logged in
        $response = $this->get('/');
        $response->assertOk();

        // logged in
        /** @var User $user */
        $user = User::factory()->make();
        $userActing = $this->actingAs($user);
        $response = $userActing->get('/');
        $response->assertRedirect(url('/profile/view'));
    }

    public function testLogin(): void
    {
        $this->withoutMiddleware(VerifyCsrfToken::class);
        $password = '000000';

        /** @var User $user */
        $user = User::factory()->create([
            'password' => bcrypt($password),
        ]);

        $response = $this->post('/auth/authenticate', [
            'email' => $user->email,
            'password' => $password,
        ]);

        $response->assertRedirect('/profile/view');
        $this->assertAuthenticatedAs($user);

        $user->forceDelete();
    }

    public function testLoginEmailIsCaseInsensitive(): void
    {
        $this->withoutMiddleware(VerifyCsrfToken::class);

        /** @var User $user */
        $user = User::factory()->create([
            'email' => 'Test_Case_338823@Example.com',
            'password' => bcrypt('000000'),
        ]);

        try {
            $this->assertEquals('test_case_338823@example.com', $user->email);

            $response = $this->post('/auth/authenticate', [
                'email' => 'TEST_case_338823@example.COM',
                'password' => '000000',
            ]);

            $response->assertRedirect('/profile/view');
            $this->assertAuthenticatedAs($user);
        } finally {
            $user->forceDelete();
        }
    }

    public function testLogout(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $this->actingAs($user);
        $response = $this->withSession(['secret' => 'value'])->get('/auth/logout');
        $response->assertRedirect('/');
        $response->assertSessionMissing('secret');
        $this->assertGuest();
        $user->forceDelete();
    }
}
