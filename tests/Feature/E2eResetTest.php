<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class E2eResetTest extends TestCase
{
    private const string AVATAR = 'images/avatars/a.jpg';

    private const array ALLOWED = [
        'app.env' => 'e2e',
        'database.connections.pgsql.database' => 'social_e2e',
        'elasticsearch.indices.messages' => 'messages_e2e',
        'cache.default' => 'redis',
        'database.redis.cache.database' => '11',
        'filesystems.default' => 's3',
        'filesystems.disks.s3.bucket' => 'social-avatars-e2e',
    ];

    /**
     * @return array<string, array{string, string}>
     */
    public static function wrongConfigs(): array
    {
        return [
            'environment' => ['app.env', 'local'],
            'database' => ['database.connections.pgsql.database', 'homestead'],
            'index' => ['elasticsearch.indices.messages', 'messages'],
            'cache store' => ['cache.default', 'array'],
            'Redis database' => ['database.redis.cache.database', '1'],
            'default disk' => ['filesystems.default', 'public'],
            'bucket' => ['filesystems.disks.s3.bucket', 'social-avatars'],
        ];
    }

    /**
     * If the check is broken, the command must not reach the data: the inner commands are replaced with a failure, the disks are fake.
     */
    #[DataProvider('wrongConfigs')]
    public function testRefusesOutsideOfE2eEnvironment(string $key, string $value): void
    {
        $user = User::factory()->create();
        Artisan::command('migrate:fresh {--force}', fn() => throw new \LogicException('The data would be destroyed'));
        // s3 is already faked in TestCase
        Storage::fake('public');
        foreach (['s3', 'public'] as $disk) {
            Storage::disk($disk)->put(self::AVATAR, 'content');
        }
        config([...self::ALLOWED, $key => $value]);

        try {
            $exitCode = Artisan::call('e2e:reset');

            $this->assertSame(1, $exitCode);
            $this->assertStringContainsString("Refused: {$key}", Artisan::output());
            $this->assertModelExists($user);
            Storage::disk('s3')->assertExists(self::AVATAR);
            Storage::disk('public')->assertExists(self::AVATAR);
        } finally {
            $user->forceDelete();
        }
    }
}
