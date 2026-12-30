<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Both checks run before the body is validated, so the requests are empty.
 */
class AccessTest extends TestCase
{
    private const array FOR_DELETED_PROFILE_TOO = [
        ['POST', '/api/auth/logout'],
        ['GET', '/api/me'],
        ['POST', '/api/profile/restore'],
    ];
    private const array FOR_ACTIVE_PROFILE = [
        ['GET', '/api/profiles/1'],
        ['POST', '/api/profile/delete'],
        ['POST', '/api/profile/edit/save'],
        ['POST', '/api/profile/settings/save'],
        ['POST', '/api/profile/settings/change-password'],
        ['GET', '/api/dialogs/chunk'],
        ['GET', '/api/dialogs/1'],
        ['POST', '/api/dialogs/delete'],
        ['POST', '/api/dialogs/restore'],
        ['GET', '/api/messages/search'],
        ['GET', '/api/messages/chunk'],
        ['POST', '/api/messages/delete'],
        ['POST', '/api/messages/send'],
    ];

    #[DataProvider('authRoutes')]
    public function testGuest(string $method, string $url): void
    {
        $this->call($method, $url)
            ->assertUnauthorized()
            ->assertExactJson(['message' => 'Unauthenticated.']);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function authRoutes(): array
    {
        return \array_column([...self::FOR_DELETED_PROFILE_TOO, ...self::FOR_ACTIVE_PROFILE], null, 1);
    }

    #[DataProvider('activeProfileRoutes')]
    public function testDeletedProfile(string $method, string $url): void
    {
        $user = User::factory()->create(['deleted_at' => now()]);

        try {
            $this->actingAs($user)->call($method, $url)
                ->assertForbidden()
                ->assertExactJson(['message' => 'The account is deleted.', 'code' => 'account_deleted']);
        } finally {
            $user->forceDelete();
        }
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function activeProfileRoutes(): array
    {
        return \array_column(self::FOR_ACTIVE_PROFILE, null, 1);
    }
}
