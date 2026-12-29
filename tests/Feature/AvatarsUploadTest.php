<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AvatarsUploadTest extends TestCase
{
    /** @var list<int> */
    private array $userIds = [];

    private FilesystemAdapter $local;

    private FilesystemAdapter $bucket;

    public function setUp(): void
    {
        parent::setUp();

        $this->local = Storage::fake('public');
        $this->bucket = Storage::fake('s3');
    }

    public function tearDown(): void
    {
        User::withTrashed()->whereIn('id', $this->userIds)->forceDelete();

        parent::tearDown();
    }

    public function testCopiesUsedAvatars(): void
    {
        $this->createUser('/storage/images/avatars/relative.jpg');
        $this->createUser('https://social.local/storage/images/avatars/absolute.jpg');
        $this->createUser('images/avatars/path.jpg');
        $this->createUser('/storage/images/avatars/deleted.jpg', now()->toDateTimeString());
        $this->createUser('/images/default_ava.png');
        $names = ['relative.jpg', 'absolute.jpg', 'path.jpg', 'deleted.jpg'];
        foreach ([...$names, 'unused.jpg'] as $name) {
            $this->local->put("images/avatars/{$name}", "content of {$name}");
        }

        $this->assertUpload(0, 'Copied: 4, already in the bucket: 0, missing: 0.');

        $this->assertCount(4, $this->bucket->allFiles());
        foreach ($names as $name) {
            $this->assertSame("content of {$name}", $this->bucket->get("images/avatars/{$name}"));
            $this->assertTrue($this->local->exists("images/avatars/{$name}"), 'The local file must stay.');
        }

        $this->assertUpload(0, 'Copied: 0, already in the bucket: 4, missing: 0.');
    }

    public function testMissingFileDoesNotStopTheOthers(): void
    {
        $this->createUser('/storage/images/avatars/missing.jpg');
        $this->createUser('/storage/images/avatars/present.jpg');
        $this->local->put('images/avatars/present.jpg', 'content');

        $output = $this->assertUpload(1, 'Copied: 1, already in the bucket: 0, missing: 1.');

        $this->assertStringContainsString('Missing: images/avatars/missing.jpg', $output);
        $this->assertSame(['images/avatars/present.jpg'], $this->bucket->allFiles());
    }

    public function testFailedWriteStopsTheCommand(): void
    {
        $this->createUser('/storage/images/avatars/a.jpg');
        $this->local->put('images/avatars/a.jpg', 'content');
        // the write fails: the link leads to a directory that does not exist
        $this->bucket->makeDirectory('images/avatars');
        \symlink('/nonexistent/a.jpg', $this->bucket->path('images/avatars/a.jpg'));

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Failed to upload images/avatars/a.jpg');

        Artisan::call('avatars:upload');
    }

    private function createUser(string $avatar, ?string $deletedAt = null): void
    {
        $this->userIds[] = User::factory()->create(['avatar' => $avatar, 'deleted_at' => $deletedAt])->id;
    }

    private function assertUpload(int $exitCode, string $summary): string
    {
        $this->assertSame($exitCode, Artisan::call('avatars:upload'));
        $output = Artisan::output();
        $this->assertStringContainsString($summary, $output);

        return $output;
    }
}
