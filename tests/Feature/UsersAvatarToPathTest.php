<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

// migrations are not autoloaded
require_once __DIR__ . '/../../database/migrations/2026_12_29_180000_users_avatar_to_path.php';

class UsersAvatarToPathTest extends TestCase
{
    private const string DATE = '2020-01-01 00:00:00';

    /** avatar before the migration => [after up(), after down()] */
    private const array AVATARS = [
        '/storage/images/avatars/a.jpg' => ['images/avatars/a.jpg', '/storage/images/avatars/a.jpg'],
        'https://social.local:8443/storage/images/avatars/b.png' => ['images/avatars/b.png', '/storage/images/avatars/b.png'],
        'images/avatars/c.jpg' => ['images/avatars/c.jpg', '/storage/images/avatars/c.jpg'],
        '/images/default_ava.png' => ['/images/default_ava.png', '/images/default_ava.png'],
        'https://picsum.photos/id/1/640' => ['https://picsum.photos/id/1/640', 'https://picsum.photos/id/1/640'],
    ];

    /** @var array<int, array{string, string}> */
    private array $expected = [];

    public function setUp(): void
    {
        parent::setUp();

        foreach (self::AVATARS as $avatar => $expected) {
            foreach ([null, self::DATE] as $deletedAt) {
                $user = User::factory()->create(['avatar' => $avatar, 'deleted_at' => $deletedAt, 'updated_at' => self::DATE]);
                $this->expected[$user->id] = $expected;
            }
        }
    }

    public function tearDown(): void
    {
        User::withTrashed()->whereIn('id', array_keys($this->expected))->forceDelete();

        parent::tearDown();
    }

    public function testUpAndDown(): void
    {
        $migration = new \UsersAvatarToPath();

        $migration->up();
        $this->assertAvatars(0);

        $migration->up();
        $this->assertAvatars(0);

        $migration->down();
        $this->assertAvatars(1);
    }

    private function assertAvatars(int $step): void
    {
        foreach ($this->expected as $id => $expected) {
            $this->assertSame($expected[$step], DB::table('users')->where('id', $id)->value('avatar'));
            $this->assertSame(self::DATE, DB::table('users')->where('id', $id)->value('updated_at'));
        }
    }
}
