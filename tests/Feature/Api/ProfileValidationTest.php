<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ProfileValidationTest extends TestCase
{
    private const string EMAIL = 'test_api_338825@mail.co.uk';

    private User $user;

    private User $other;

    public function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create(['email' => self::EMAIL, 'visibility_mode' => 2, 'deleted_at' => null]);
        $this->other = User::factory()->create(['email' => 'test_api_338826@example.com', 'deleted_at' => null]);
        $this->actingAs($this->user);
    }

    public function tearDown(): void
    {
        $this->user->forceDelete();
        $this->other->forceDelete();

        parent::tearDown();
    }

    /**
     * @return array<string, array{int|string, int|string, int|string}>
     */
    public static function wrongDates(): array
    {
        return [
            'February 31' => [31, 2, 2000],
            'not numbers' => ['a', 'b', 'c'],
        ];
    }

    #[DataProvider('wrongDates')]
    public function testDateDoesNotExist(int | string $day, int | string $month, int | string $year): void
    {
        $this->post('/api/profile/edit/save', [
            'firstName' => 'John',
            'lastName' => 'Doe',
            'dayOfBirth' => $day,
            'monthOfBirth' => $month,
            'yearOfBirth' => $year,
        ])->assertUnprocessable()->assertJsonPath('errors', ['date' => ['Date of birth is invalid.']]);
    }

    public function testDateInTheFuture(): void
    {
        $this->travelTo('2026-01-05 12:00:00');

        $this->post('/api/profile/edit/save', [
            'firstName' => 'John',
            'lastName' => 'Doe',
            'dayOfBirth' => 6,
            'monthOfBirth' => 1,
            'yearOfBirth' => 2026,
        ])->assertUnprocessable()->assertJsonPath('errors', ['date' => ['Date of birth is greater than the current date.']]);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function wrongAvatars(): array
    {
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="1" height="1"><script>alert(1)</script></svg>';

        return [
            'svg' => ['avatar.svg', $svg],
            'svg with the extension of an allowed image' => ['avatar.jpg', $svg],
            'webp' => ['avatar.webp', (string) base64_decode('UklGRiQAAABXRUJQVlA4IBgAAAAwAQCdASoBAAEAAwA0JaQAA3AA/vuUAAA=', true)],
        ];
    }

    #[DataProvider('wrongAvatars')]
    public function testAvatarOfWrongTypeIsRejected(string $name, string $content): void
    {
        // a real file, because the type of a fake one is guessed by its name, not by its content
        $path = (string) tempnam(sys_get_temp_dir(), 'avatar');
        file_put_contents($path, $content);

        try {
            $this->post('/api/profile/edit/save', [
                'firstName' => 'John',
                'lastName' => 'Doe',
                'avatar' => new UploadedFile($path, $name, 'image/jpeg', null, true),
            ])->assertUnprocessable()->assertJsonValidationErrors(['avatar']);
        } finally {
            unlink($path);
        }
    }

    /**
     * @param array<string, string> $data
     */
    #[DataProvider('unchangedEmails')]
    public function testEmailIsNotChangedWithoutNewValue(array $data): void
    {
        $this->post('/api/profile/settings/save', $data + ['visibilityMode' => 1])
            ->assertOk()
            ->assertJsonPath('data.visibilityMode', 1);

        $this->assertSame(self::EMAIL, $this->user->refresh()->email);
    }

    /**
     * @return array<string, array{array<string, string>}>
     */
    public static function unchangedEmails(): array
    {
        return [
            'no field' => [[]],
            'empty' => [['email' => '']],
            'own email' => [['email' => self::EMAIL]],
        ];
    }

    public function testTakenEmail(): void
    {
        $this->post('/api/profile/settings/save', ['email' => 'TEST_api_338826@example.com', 'visibilityMode' => 1])
            ->assertUnprocessable()
            ->assertJsonPath('errors', ['email' => ['The email has already been taken.']]);
    }

    public function testVisibilityModeIsRequired(): void
    {
        $this->post('/api/profile/settings/save')->assertUnprocessable()->assertJsonValidationErrors(['visibilityMode']);
        $this->assertSame(2, $this->user->refresh()->visibility_mode);
    }
}
