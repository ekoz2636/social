<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Helpers\User\Visibility;
use App\Models\User;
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

    public function testPublicProfile(): void
    {
        $this->assertOtherProfile([
            'dayOfBirth' => 6,
            'about' => 'About me',
            'avatar' => '/storage/images/avatars/other.jpg',
            'visibilityMode' => Visibility::VISIBILITY_VISIBLE,
            'deletedAt' => null,
        ]);
    }

    public function testPrivateProfile(): void
    {
        $this->other->update(['visibility_mode' => Visibility::VISIBILITY_PRIVATE]);

        $this->assertOtherProfile(['dayOfBirth' => null, 'about' => null, 'avatar' => '/storage/images/avatars/other.jpg']);
    }

    public function testInvisibleProfile(): void
    {
        $this->other->update(['visibility_mode' => Visibility::VISIBILITY_INVISIBLE]);

        $this->assertOtherProfile(['dayOfBirth' => null, 'about' => null, 'avatar' => '/images/hidden.gif']);
    }

    public function testDeletedProfile(): void
    {
        $this->other->delete();

        $this->assertOtherProfile(['dayOfBirth' => null, 'about' => null, 'avatar' => '/images/deleted.png']);
        $this->assertNotNull($this->get("/api/profiles/{$this->other->id}")->json('data.deletedAt'));
        $this->assertSame(
            Visibility::VISIBILITY_VISIBLE,
            User::withTrashed()->findOrFail($this->other->id)->visibility_mode,
            'Hiding the fields must not be saved.'
        );
    }

    public function testNotFound(): void
    {
        foreach (['999999999', 'abc', '99999999999999999999999'] as $id) {
            $this->get("/api/profiles/{$id}")->assertNotFound();
        }
    }

    public function testDeleteAndRestore(): void
    {
        $response = $this->post('/api/profile/delete')->assertOk()->assertJsonPath('data.avatar', '/images/deleted.png');
        $this->assertNotNull($response->json('data.deletedAt'));
        $this->assertSoftDeleted($this->user);
        $this->actingAs($this->user->refresh());

        $this->get('/api/dialogs/chunk')->assertForbidden()->assertJsonPath('code', 'account_deleted');
        $this->get("/api/profiles/{$this->other->id}")->assertForbidden();
        $this->post('/api/profile/delete')->assertForbidden();
        $this->get('/api/me')->assertOk();

        $this->post('/api/profile/restore')
            ->assertOk()
            ->assertJsonPath('data.deletedAt', null)
            ->assertJsonPath('data.avatar', $this->user->avatar);
        $this->assertNotSoftDeleted($this->user);
        $this->actingAs($this->user->refresh());
        $this->get('/api/dialogs/chunk')->assertOk();
    }

    public function testGuest(): void
    {
        $this->app->make('auth')->forgetGuards();

        $this->get("/api/profiles/{$this->other->id}")->assertUnauthorized();
        $this->post('/api/profile/delete')->assertUnauthorized();
        $this->post('/api/profile/restore')->assertUnauthorized();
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
