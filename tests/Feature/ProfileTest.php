<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Helpers\User\Avatar;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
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

    public function testDelete(): void
    {
        $this->user->delete();
        $this->assertNotNull($this->user->deleted_at);
    }

    public function testRestore(): void
    {
        $this->user->delete();
        $this->assertNotNull($this->user->deleted_at);
        $this->user->restore();
        $this->assertNull($this->user->deleted_at);
    }

    public function testEditSaveSimple(): void
    {
        $userActing = $this->actingAs($this->user);
        $data = [
            'firstName' => 'John',
            'lastName' => 'Doe',
        ];
        $response = $userActing->post('api/profile/edit/save', $data);

        $response->assertJsonFragment($data);
        $this->assertEquals($data['firstName'], $this->user->first_name);
        $this->assertEquals($data['lastName'], $this->user->last_name);
    }

    public function testEditSaveSimpleValidationError(): void
    {
        $userActing = $this->actingAs($this->user);
        $shortFirstname = [
            'firstName' => 'J',
            'lastName' => 'Doe',
        ];
        $response = $userActing->post('api/profile/edit/save', $shortFirstname);
        $response->assertJsonValidationErrors(['firstName' => 'The first name must be at least 2 characters.']);

        $noLastname = [
            'firstName' => 'John',
        ];
        $response = $userActing->post('api/profile/edit/save', $noLastname);
        $response->assertJsonValidationErrors(['lastName' => 'The last name field is required.']);
    }

    public function testEditSaveDateOfBirth(): void
    {
        $userActing = $this->actingAs($this->user);
        $data = [
            'firstName' => 'John',
            'lastName' => 'Doe',
            'dayOfBirth' => 22,
            'monthOfBirth' => 3,
            'yearOfBirth' => 2000,
        ];
        $response = $userActing->post('api/profile/edit/save', $data);

        $response->assertJsonFragment($data);
        $dateOfBirth = Carbon::createFromFormat('Y-m-d', (string) $this->user->date_of_birth);
        $this->assertNotNull($dateOfBirth);
        $this->assertEquals($data['dayOfBirth'], $dateOfBirth->day);
        $this->assertEquals($data['monthOfBirth'], $dateOfBirth->month);
        $this->assertEquals($data['yearOfBirth'], $dateOfBirth->year);
    }

    /**
     * The profile form sends FormData, so all values come as strings.
     */
    public function testEditSaveDateOfBirthAsStrings(): void
    {
        $userActing = $this->actingAs($this->user);
        $response = $userActing->post('api/profile/edit/save', [
            'firstName' => 'John',
            'lastName' => 'Doe',
            'dayOfBirth' => '22',
            'monthOfBirth' => '3',
            'yearOfBirth' => '2000',
        ]);

        $response->assertOk();
        $this->assertEquals('2000-03-22', $this->user->date_of_birth);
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
        $this->assertNull($this->user->date_of_birth);
        $this->assertNull($this->user->about);
    }

    public function testEditSaveDateOfBirthValidationError(): void
    {
        $userActing = $this->actingAs($this->user);
        $februaryTooMuch = [
            'firstName' => 'John',
            'lastName' => 'Doe',
            'dayOfBirth' => 29,
            'monthOfBirth' => 2,
            'yearOfBirth' => 2001,
        ];
        $response = $userActing->post('api/profile/edit/save', $februaryTooMuch);
        $response->assertJsonValidationErrors(['date' => 'Date of birth is invalid.']);

        $tomorrow = Carbon::tomorrow();
        $dateLaterThanNow = [
            'firstName' => 'John',
            'lastName' => 'Doe',
            'dayOfBirth' => $tomorrow->day,
            'monthOfBirth' => $tomorrow->month,
            'yearOfBirth' => $tomorrow->year,
        ];
        $response = $userActing->post('api/profile/edit/save', $dateLaterThanNow);
        $response->assertJsonValidationErrors(['date' => 'Date of birth is greater than the current date.']);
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

    public function testNewAvatarReplacesTheOldFile(): void
    {
        $this->useOldAvatar();
        $file = UploadedFile::fake()->image('new.jpg');

        $path = Avatar::getAvatarRelativePath($file->hashName());
        $this->saveAvatar($file)->assertOk()->assertJsonPath('data.avatar', "/storage/{$path}");

        $this->assertSame($path, $this->user->refresh()->avatar);
        $this->assertSame([$path], Storage::allFiles());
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

    public function testOldAvatarIsDeletedOnlyAfterTheCommit(): void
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

        DB::transaction(fn() => $this->saveAvatar(UploadedFile::fake()->image('new.jpg'))->assertOk());
        Storage::assertMissing(self::OLD_AVATAR);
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

    /**
     * @return array<string, array{string, string}>
     */
    public static function notUploadedAvatars(): array
    {
        return [
            'default picture' => ['/images/default_ava.png', 'images/avatars/default_ava.png'],
            'URL from before the migration' => ['/storage/images/avatars/old.jpg', self::OLD_AVATAR],
        ];
    }

    #[DataProvider('notUploadedAvatars')]
    public function testOnlyStoragePathsAreDeleted(string $avatar, string $fileWithTheSameName): void
    {
        $this->user->update(['avatar' => $avatar]);
        Storage::put($fileWithTheSameName, 'content');

        $this->saveAvatar(UploadedFile::fake()->image('new.jpg'))->assertOk();

        Storage::assertExists($fileWithTheSameName);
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

    public function testChangePassword(): void
    {
        $currentPassword = '623483qwer';
        $newPassword = 'eroitu3945867q!';
        $this->user->password = Hash::make($currentPassword);
        $this->user->save();
        $userActing = $this->actingAs($this->user);
        $data = [
            'password' => $currentPassword,
            'new_password' => $newPassword,
            'new_password_confirmation' => $newPassword,
        ];
        $userActing->post('api/profile/settings/change-password', $data);
        $this->assertTrue(Hash::check($newPassword, $this->user->password));
    }

    public function testChangePasswordValidationError(): void
    {
        $currentPassword = '623483qwer';
        $this->user->password = Hash::make($currentPassword);
        $this->user->save();
        $userActing = $this->actingAs($this->user);
        $falseConfirmedData = [
            'password' => $currentPassword,
            'new_password' => 'eroitu3945867q!',
            'new_password_confirmation' => 'wrong_confirm',
        ];
        $response = $userActing->post('api/profile/settings/change-password', $falseConfirmedData);
        $response->assertJsonValidationErrors(['new_password_confirmation' => 'The new password confirmation and new password must match.']);

        $samePasswordData = [
            'password' => $currentPassword,
            'new_password' => $currentPassword,
            'new_password_confirmation' => $currentPassword,
        ];
        $response = $userActing->post('api/profile/settings/change-password', $samePasswordData);
        $response->assertJsonValidationErrors(['new_password' => 'Current password is the same as new password.']);

        $wrongCurrentPasswordData = [
            'password' => 'wrong_current_123',
            'new_password' => 'pass123',
            'new_password_confirmation' => 'pass123',
        ];
        $response = $userActing->post('api/profile/settings/change-password', $wrongCurrentPasswordData);
        $response->assertJsonValidationErrors(['password' => 'Current password is incorrect.']);
    }

    public function testChangePasswordNonStringValues(): void
    {
        $response = $this->actingAs($this->user)->postJson('api/profile/settings/change-password', [
            'password' => 123456,
            'new_password' => 1234567,
            'new_password_confirmation' => 1234567,
        ]);
        $response->assertJsonValidationErrors(['password', 'new_password']);
    }

    public function testSettingsSave(): void
    {
        $email = 'test_unique_0124@example.com';
        $visibilityMode = 0;
        $userActing = $this->actingAs($this->user);
        $data = [
            'email' => $email,
            'visibilityMode' => $visibilityMode,
        ];
        $userActing->post('api/profile/settings/save', $data);
        $this->assertEquals($email, $this->user->email);
        $this->assertEquals($visibilityMode, $this->user->visibility_mode);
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
