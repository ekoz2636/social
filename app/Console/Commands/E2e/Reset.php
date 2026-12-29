<?php

declare(strict_types=1);

namespace App\Console\Commands\E2e;

use App\Helpers\User\Avatar;
use Database\Seeders\E2eSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class Reset extends Command
{
    /**
     * The command destroys all data, so every storage it touches must belong to the e2e environment.
     */
    private const array REQUIRED_CONFIG = [
        'app.env' => 'e2e',
        'database.default' => 'pgsql',
        'database.connections.pgsql.database' => 'social_e2e',
        'elasticsearch.indices.messages' => 'messages_e2e',
        'cache.default' => 'redis',
        'database.redis.cache.database' => '11',
        'filesystems.default' => 's3',
        'filesystems.disks.s3.bucket' => 'social-avatars-e2e',
    ];

    protected $signature = 'e2e:reset';

    protected $description = 'Recreate the data of the e2e environment (container app-e2e only).';

    public function handle(): int
    {
        foreach (self::REQUIRED_CONFIG as $key => $expected) {
            $actual = config($key);
            if (!\is_scalar($actual) || (string) $actual !== $expected) {
                $this->error("Refused: {$key} must be \"{$expected}\". Run the command in the container app-e2e.");

                return self::FAILURE;
            }
        }

        $this->deleteUploadedAvatars();
        Cache::flush();
        $this->call('migrate:fresh', ['--force' => true]);
        $this->startIdsFromMillion();
        $this->call('db:seed', ['--class' => E2eSeeder::class, '--force' => true]);
        $this->call('elasticsearch:createIndex');

        return self::SUCCESS;
    }

    /**
     * The bucket belongs to the e2e environment, and the seeder does not create files.
     */
    private function deleteUploadedAvatars(): void
    {
        Storage::delete(Storage::files(Avatar::getAvatarRelativePath()));
    }

    /**
     * Reverb is shared with the working environment, different ids give different channel names.
     */
    private function startIdsFromMillion(): void
    {
        foreach (['users', 'dialogs', 'messages'] as $table) {
            DB::statement("ALTER SEQUENCE {$table}_id_seq RESTART WITH 1000000");
        }
    }
}
