<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Helpers\User\Avatar;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Works with the real bucket social-avatars-test, the other tests use a fake disk.
 */
class S3AvatarTest extends TestCase
{
    private const string CONTENT = 'old avatar';

    private User $user;

    private UploadedFile $file;

    private string $oldPath;

    private string $newPath;

    private string $endpoint;

    public function setUp(): void
    {
        parent::setUp();

        Storage::forgetDisk('s3');
        $this->endpoint = config()->string('filesystems.disks.s3.endpoint');
        $this->file = UploadedFile::fake()->image('avatar.jpg');
        $this->newPath = Avatar::getAvatarRelativePath($this->file->hashName());
        $this->oldPath = Avatar::getAvatarRelativePath(uniqid('old-') . '.jpg');
        $this->user = User::factory()->create(['deleted_at' => null, 'avatar' => $this->oldPath]);
        $this->assertTrue(Storage::put($this->oldPath, self::CONTENT));
        $this->actingAs($this->user);
    }

    public function tearDown(): void
    {
        $this->useEndpoint($this->endpoint);
        Storage::delete([$this->oldPath, $this->newPath]);
        $this->user->forceDelete();

        parent::tearDown();
    }

    public function testUploadReplacesTheOldObject(): void
    {
        $this->upload()->assertOk()->assertJsonPath('data.avatar', "/storage/{$this->newPath}");

        $this->assertSame($this->newPath, $this->user->refresh()->avatar);
        $this->assertFalse(Storage::exists($this->oldPath));
        $response = Http::get($this->objectUrl($this->newPath));
        $this->assertSame(200, $response->status());
        $this->assertSame($this->file->getContent(), $response->body());
        $this->assertSame('image/jpeg', $response->header('Content-Type'));
        $this->assertSame('public, max-age=2592000', $response->header('Cache-Control'));
    }

    public function testAnonymousCanOnlyRead(): void
    {
        $this->assertSame(200, Http::get($this->objectUrl($this->oldPath))->status());

        $this->assertSame(403, Http::withBody('changed', 'image/jpeg')->put($this->objectUrl($this->oldPath))->status());
        $this->assertSame(403, Http::withBody('new', 'image/jpeg')->put($this->objectUrl($this->newPath))->status());
        $this->assertSame(403, Http::delete($this->objectUrl($this->oldPath))->status());
        $this->assertSame(403, Http::get($this->objectUrl(''), ['list-type' => 2])->status());
        $this->assertSame(self::CONTENT, Storage::get($this->oldPath));
        $this->assertFalse(Storage::exists($this->newPath));
    }

    public function testUnavailableStorageKeepsTheOldAvatar(): void
    {
        $this->useEndpoint('http://127.0.0.1:1');

        $this->upload()->assertInternalServerError();

        $this->useEndpoint($this->endpoint);
        $this->assertSame($this->oldPath, $this->user->refresh()->avatar);
        $this->assertSame(self::CONTENT, Storage::get($this->oldPath));
    }

    /**
     * @return TestResponse<\Symfony\Component\HttpFoundation\Response>
     */
    private function upload(): TestResponse
    {
        return $this->post('/api/profile/edit/save', ['firstName' => 'John', 'lastName' => 'Doe', 'avatar' => $this->file]);
    }

    private function useEndpoint(string $endpoint): void
    {
        config(['filesystems.disks.s3.endpoint' => $endpoint]);
        Storage::forgetDisk('s3');
    }

    private function objectUrl(string $path): string
    {
        return "{$this->endpoint}/" . config()->string('filesystems.disks.s3.bucket') . "/{$path}";
    }
}
