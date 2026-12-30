<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Helpers\User\Visibility;
use App\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    private User $user;

    private User $other;

    public function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create(['deleted_at' => null, 'visibility_mode' => Visibility::VISIBILITY_INVISIBLE]);
        $this->other = User::factory()->create([
            'deleted_at' => null,
            'date_of_birth' => '1990-05-06',
            'about' => 'About me',
            'avatar' => '/storage/images/avatars/other.jpg',
            'visibility_mode' => Visibility::VISIBILITY_VISIBLE,
        ]);
        $this->actingAs($this->user);
    }

    public function tearDown(): void
    {
        $this->user->forceDelete();
        $this->other->forceDelete();

        parent::tearDown();
    }

    public function testOwnProfileIsNotHidden(): void
    {
        $this->get("/api/profiles/{$this->user->id}")
            ->assertOk()
            ->assertJsonPath('isCurrentUser', true)
            ->assertJsonPath('data.id', $this->user->id)
            ->assertJsonPath('data.about', $this->user->about);
    }

    /**
     * @param array<string, mixed> $expected
     */
    #[DataProvider('visibilityModes')]
    public function testVisibilityOfOtherProfile(int $visibilityMode, array $expected): void
    {
        $this->other->update(['visibility_mode' => $visibilityMode]);

        $this->assertOtherProfile(['visibilityMode' => $visibilityMode, 'deletedAt' => null] + $expected);
    }

    /**
     * @return array<string, array{int, array<string, mixed>}>
     */
    public static function visibilityModes(): array
    {
        $avatar = '/storage/images/avatars/other.jpg';

        return [
            'visible' => [Visibility::VISIBILITY_VISIBLE, ['dayOfBirth' => 6, 'about' => 'About me', 'avatar' => $avatar]],
            'private' => [Visibility::VISIBILITY_PRIVATE, ['dayOfBirth' => null, 'about' => null, 'avatar' => $avatar]],
            'invisible' => [Visibility::VISIBILITY_INVISIBLE, ['dayOfBirth' => null, 'about' => null, 'avatar' => '/images/hidden.gif']],
        ];
    }

    public function testDeletedProfile(): void
    {
        $this->other->delete();

        $this->assertNotNull($this->other->deleted_at);
        $this->assertOtherProfile([
            'dayOfBirth' => null,
            'about' => null,
            'avatar' => '/images/deleted.png',
            'deletedAt' => $this->other->deleted_at->toJSON(),
        ]);
        $this->assertSame(
            Visibility::VISIBILITY_VISIBLE,
            User::withTrashed()->findOrFail($this->other->id)->visibility_mode,
            'Hiding the fields must not be saved.'
        );
    }

    #[DataProvider('unknownIds')]
    public function testNotFound(string $id): void
    {
        $this->get("/api/profiles/{$id}")->assertNotFound();
    }

    /**
     * @return array<string, array{string}>
     */
    public static function unknownIds(): array
    {
        return [
            'unknown id' => ['999999999'],
            'longer than bigint' => ['99999999999999999999999'],
        ];
    }

    public function testDeleteAndRestore(): void
    {
        $response = $this->post('/api/profile/delete')->assertOk()->assertJsonPath('data.avatar', '/images/deleted.png');
        $this->assertNotNull($response->json('data.deletedAt'));
        $this->assertSoftDeleted($this->user);
        $this->actingAs($this->user->refresh());

        $this->get('/api/dialogs/chunk')->assertForbidden()->assertJsonPath('code', 'account_deleted');

        $this->post('/api/profile/restore')
            ->assertOk()
            ->assertJsonPath('data.deletedAt', null)
            ->assertJsonPath('data.avatar', $this->user->avatar);
        $this->assertNotSoftDeleted($this->user);
        $this->actingAs($this->user->refresh());
        $this->get('/api/dialogs/chunk')->assertOk();
    }

    /**
     * @param array<string, mixed> $expected
     */
    private function assertOtherProfile(array $expected): void
    {
        $response = $this->get("/api/profiles/{$this->other->id}")
            ->assertOk()
            ->assertJsonPath('isCurrentUser', false)
            ->assertJsonPath('data.firstName', $this->other->first_name);
        foreach ($expected as $field => $value) {
            $response->assertJsonPath("data.{$field}", $value);
        }
    }
}
