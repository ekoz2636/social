<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;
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

    public function testValidation(): void
    {
        $this->actingAs($this->user)->get('/api/messages/chunk')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['dialogId' => 'The dialog id field is required.']);
    }

    #[DataProvider('unknownRoutes')]
    public function testUnknownRoute(string $url): void
    {
        $this->get($url)->assertNotFound()->assertJsonStructure(['message']);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function unknownRoutes(): array
    {
        return [
            'inside the api' => ['/api/unknown'],
            'outside the api' => ['/'],
        ];
    }

    public function testRateLimitIsCountedPerUser(): void
    {
        $this->actingAs($this->user)->get('/api/dialogs/chunk')
            ->assertHeader('X-RateLimit-Limit', '300')
            ->assertHeader('X-RateLimit-Remaining', '299');
        $this->actingAs($this->user)->get('/api/dialogs/chunk')->assertHeader('X-RateLimit-Remaining', '298');
        // another user means another browser: the session is bound to the password hash of its user
        $this->flushSession();
        $this->actingAs($this->deletedUser)->get('/api/dialogs/chunk')->assertHeader('X-RateLimit-Remaining', '299');
    }
}
