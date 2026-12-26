<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Helpers\User\Avatar;
use App\Models\User;
use Carbon\Exceptions\InvalidDateException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProfileTest extends TestCase
{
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

    public function testProfile(): void
    {
        $userActing = $this->actingAs($this->user);
        $response = $userActing->get('/profile/view');
        $response->assertViewIs('profile.index');
    }

    public function testProfileNonNumericId(): void
    {
        $this->actingAs($this->user)->get('/profile/view?id=abc')->assertNotFound();
    }

    public function testProfileDeleted(): void
    {
        $this->user->delete();
        $userActing = $this->actingAs($this->user);
        $response = $userActing->get('/profile/view');
        $response->assertSee('Deleted account');
        $response->assertSee('The page was deleted.');
    }

    public function testDelete(): void
    {
        $this->user->delete();
        $this->assertNotNull($this->user->deleted_at);
    }

    /**
     * @depends testDelete
     */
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

    /**
     * @depends testEditSaveSimple
     */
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

    /**
     * @depends testEditSaveSimple
     */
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
        $this->assertInstanceOf(InvalidDateException::class, $response->exception);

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

    /**
     * @depends testEditSaveSimple
     */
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

    /**
     * @depends testEditSaveSimple
     */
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

    public function testSettingsSaveWithoutEmail(): void
    {
        $response = $this->actingAs($this->user)->post('api/profile/settings/save', ['visibilityMode' => 0]);
        $response->assertJsonValidationErrors(['email']);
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
}
