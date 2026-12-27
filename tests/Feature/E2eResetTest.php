<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class E2eResetTest extends TestCase
{
    private const array ALLOWED = [
        'app.env' => 'e2e',
        'database.connections.pgsql.database' => 'social_e2e',
        'elasticsearch.indices.messages' => 'messages_e2e',
        'cache.default' => 'redis',
        'database.redis.cache.database' => '11',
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
        ];
    }

    /**
     * If the check is broken, the command must not reach the data: the inner commands are replaced with a failure.
     */
    #[DataProvider('wrongConfigs')]
    public function testRefusesOutsideOfE2eEnvironment(string $key, string $value): void
    {
        $user = User::factory()->create();
        Artisan::command('migrate:fresh {--force}', fn() => throw new \LogicException('The data would be destroyed'));
        config([...self::ALLOWED, $key => $value]);

        $exitCode = Artisan::call('e2e:reset');

        $this->assertSame(1, $exitCode);
        $this->assertStringContainsString("Refused: {$key}", Artisan::output());
        $this->assertModelExists($user);
        $user->forceDelete();
    }
}
