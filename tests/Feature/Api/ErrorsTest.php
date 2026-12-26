<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Models\User;
use Tests\TestCase;

/**
 * The requests are sent without the "Accept" header on purpose: API errors must be JSON regardless of it.
 */
class ErrorsTest extends TestCase
{
    private User $user;

    private User $deletedUser;

    public function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create(['deleted_at' => null]);
        $this->deletedUser = User::factory()->create(['deleted_at' => now()]);
    }

    public function tearDown(): void
    {
        $this->user->forceDelete();
        $this->deletedUser->forceDelete();

        parent::tearDown();
    }

    public function testGuest(): void
    {
        $this->get('/api/dialogs/chunk')
            ->assertUnauthorized()
            ->assertExactJson(['message' => 'Unauthenticated.']);
    }

    public function testDeletedUser(): void
    {
        $this->actingAs($this->deletedUser)->get('/api/dialogs/chunk?offset=0')
            ->assertForbidden()
            ->assertExactJson(['message' => 'The account is deleted.', 'code' => 'account_deleted']);
    }

    public function testDeletedUserIsStillRedirectedOnPages(): void
    {
        $this->actingAs($this->deletedUser)->get('/dialogs')->assertRedirect('/profile/view');
    }

    public function testGuestIsStillRedirectedOnPages(): void
    {
        $this->get('/dialogs')->assertRedirect(route('login'));
    }

    public function testValidation(): void
    {
        $this->actingAs($this->user)->get('/api/messages/chunk')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['dialogId' => 'The dialog id field is required.']);
    }

    public function testUnknownRoute(): void
    {
        $this->get('/api/unknown')->assertNotFound()->assertJsonStructure(['message']);
    }

    public function testRateLimitIsCountedPerUser(): void
    {
        $this->actingAs($this->user)->get('/api/dialogs/chunk')
            ->assertHeader('X-RateLimit-Limit', '300')
            ->assertHeader('X-RateLimit-Remaining', '299');
        $this->actingAs($this->user)->get('/api/dialogs/chunk')->assertHeader('X-RateLimit-Remaining', '298');
        $this->actingAs($this->deletedUser)->get('/api/dialogs/chunk')->assertHeader('X-RateLimit-Remaining', '299');
    }
}
