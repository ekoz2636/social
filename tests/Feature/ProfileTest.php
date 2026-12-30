<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Helpers\User\Avatar;
use App\Helpers\User\Visibility;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    private const string OLD_AVATAR = 'images/avatars/old.jpg';

    private User $user;

    public function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create(['deleted_at' => null]);
    }

    public function tearDown(): void
    {
        $this->user->forceDelete();

        parent::tearDown();
    }

    /**
     * The profile form sends FormData, so all values come as strings.
     */
    public function testEditSave(): void
    {
        $this->actingAs($this->user)->post('api/profile/edit/save', [
            'firstName' => 'John',
            'lastName' => 'Doe',
            'dayOfBirth' => '22',
            'monthOfBirth' => '3',
            'yearOfBirth' => '2000',
            'about' => 'About me',
        ])->assertOk()->assertJson(['data' => [
            'firstName' => 'John',
            'lastName' => 'Doe',
            'dayOfBirth' => 22,
            'monthOfBirth' => 3,
            'yearOfBirth' => 2000,
            'about' => 'About me',
        ]], true);

        $this->user->refresh();
        $this->assertSame('John', $this->user->first_name);
        $this->assertSame('Doe', $this->user->last_name);
        $this->assertSame('2000-03-22', $this->user->date_of_birth);
        $this->assertSame('About me', $this->user->about);
    }

    /**
     * @param array<string, string>       $data
     * @param array<string, list<string>> $errors
     */
    #[DataProvider('wrongNames')]
    public function testEditSaveWrongNames(array $data, array $errors): void
    {
        $this->actingAs($this->user)->post('api/profile/edit/save', $data)
            ->assertUnprocessable()
            ->assertJsonPath('errors', $errors);
    }

    /**
     * @return array<string, array{array<string, string>, array<string, list<string>>}>
     */
    public static function wrongNames(): array
    {
        return [
            'short first name' => [
                ['firstName' => 'J', 'lastName' => 'Doe'],
                ['firstName' => ['The first name must be at least 2 characters.']],
            ],
            'no last name' => [
                ['firstName' => 'John'],
                ['lastName' => ['The last name field is required.']],
            ],
        ];
    }

    public function testEditSaveEmptyDateOfBirth(): void
    {
        $userActing = $this->actingAs($this->user);
        $response = $userActing->post('api/profile/edit/save', [
            'firstName' => 'John',
            'lastName' => 'Doe',
            'dayOfBirth' => '',
            'monthOfBirth' => '',
            'yearOfBirth' => '',
            'about' => '',
        ]);

        $response->assertOk();
        $this->user->refresh();
        $this->assertNull($this->user->date_of_birth);
        $this->assertNull($this->user->about);
    }

    public function testEditSaveAvatar(): void
    {
        $userActing = $this->actingAs($this->user);
        $file = UploadedFile::fake()->image('test-avatar.jpg');

        $data = [
            'firstName' => 'John',
            'lastName' => 'Doe',
            'avatar' => $file,
        ];
        $userActing->post('api/profile/edit/save', $data);
        Storage::assertExists(Avatar::getAvatarRelativePath($file->hashName()));
        Storage::delete(Avatar::getAvatarRelativePath($file->hashName()));
    }

    public function testSaveWithoutAvatarKeepsTheFile(): void
    {
        $this->useOldAvatar();

        $this->saveAvatar(null)->assertOk()->assertJsonPath('data.avatar', '/storage/' . self::OLD_AVATAR);

        $this->assertOldAvatarIsKept();
    }

    public function testFailedSaveKeepsTheOldAvatar(): void
    {
        $this->useOldAvatar();
        User::saved(fn() => throw new \RuntimeException('The row is not saved'));

        $this->saveAvatar(UploadedFile::fake()->image('new.jpg'))->assertInternalServerError();

        $this->assertOldAvatarIsKept();
    }

    public function testRollbackKeepsTheOldAvatar(): void
    {
        $this->useOldAvatar();

        DB::beginTransaction();
        try {
            $this->saveAvatar(UploadedFile::fake()->image('new.jpg'))->assertOk();
            Storage::assertExists(self::OLD_AVATAR);
        } finally {
            DB::rollBack();
        }

        $this->assertOldAvatarIsKept();
    }

    public function testFailedDeletionOfTheOldAvatarIsNotAnError(): void
    {
        $this->user->update(['avatar' => self::OLD_AVATAR]);
        // a directory cannot be deleted as a file
        Storage::makeDirectory(self::OLD_AVATAR);
        $file = UploadedFile::fake()->image('new.jpg');

        $this->saveAvatar($file)->assertOk();

        $this->assertTrue(Storage::directoryExists(self::OLD_AVATAR));
        $this->assertSame(Avatar::getAvatarRelativePath($file->hashName()), $this->user->refresh()->avatar);
    }

    public function testEditSaveAvatarValidationError(): void
    {
        $userActing = $this->actingAs($this->user);
        $file = UploadedFile::fake()->create('test-avatar.pdf');

        $notImageData = [
            'firstName' => 'John',
            'lastName' => 'Doe',
            'avatar' => $file,
        ];
        $avatarMimes = \implode(', ', Avatar::MIME_TYPES);
        $response = $userActing->post('api/profile/edit/save', $notImageData);
        $response->assertJsonValidationErrors(['avatar' => 'The avatar must be an image.']);
        $response->assertJsonValidationErrors(['avatar' => "The avatar must be a file of type: $avatarMimes."]);
        Storage::delete(Avatar::getAvatarRelativePath($file->hashName()));
    }

    public function testSettingsSave(): void
    {
        $this->user->update(['visibility_mode' => Visibility::VISIBILITY_VISIBLE]);

        $this->actingAs($this->user)->post('api/profile/settings/save', [
            'email' => 'test_unique_0124@example.com',
            'visibilityMode' => Visibility::VISIBILITY_INVISIBLE,
        ])->assertOk();

        $this->user->refresh();
        $this->assertSame('test_unique_0124@example.com', $this->user->email);
        $this->assertSame(Visibility::VISIBILITY_INVISIBLE, $this->user->visibility_mode);
    }

    public function testSettingsSaveValidationError(): void
    {
        $userActing = $this->actingAs($this->user);
        $invalidData = [
            'email' => 'not_an_enmail',
            'visibilityMode' => 30,
        ];
        $response = $userActing->post('api/profile/settings/save', $invalidData);
        $response->assertJsonValidationErrors([
            'visibilityMode' => 'The selected visibility mode is invalid.',
            'email' => 'The email must be a valid email address.',
        ]);
    }

    private function useOldAvatar(): void
    {
        $this->user->update(['avatar' => self::OLD_AVATAR]);
        Storage::put(self::OLD_AVATAR, 'content');
    }

    /**
     * @return TestResponse<\Symfony\Component\HttpFoundation\Response>
     */
    private function saveAvatar(?UploadedFile $avatar): TestResponse
    {
        return $this->actingAs($this->user)->post('/api/profile/edit/save', ['firstName' => 'John', 'lastName' => 'Doe', 'avatar' => $avatar]);
    }

    private function assertOldAvatarIsKept(): void
    {
        $this->assertSame(self::OLD_AVATAR, $this->user->refresh()->avatar);
        Storage::assertExists(self::OLD_AVATAR);
    }
}
