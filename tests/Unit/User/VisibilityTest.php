<?php

declare(strict_types=1);

namespace Tests\Unit\User;

use App\Helpers\User\Avatar;
use App\Helpers\User\Visibility;
use App\Models\User;
use Carbon\Carbon;
use Tests\TestCase;

class VisibilityTest extends TestCase
{
    private User $user;

    public function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->make([
            'deleted_at' => null,
        ]);
    }

    public function testGetCurrentUser(): void
    {
        $this->actingAs($this->user);

        $visibility = new Visibility($this->user);
        $user = $visibility->getUser();
        $this->assertNotEmpty($user->about);
        $this->assertNotEmpty($user->date_of_birth);
    }

    public function testGetPublicUser(): void
    {
        $this->user->visibility_mode = Visibility::VISIBILITY_VISIBLE;

        $visibility = new Visibility($this->user);
        $user = $visibility->getUser();
        $this->assertNotEmpty($user->about);
        $this->assertNotEmpty($user->date_of_birth);
    }

    public function testGetPrivateUser(): void
    {
        $this->user->visibility_mode = Visibility::VISIBILITY_PRIVATE;

        $visibility = new Visibility($this->user);
        $user = $visibility->getUser();
        $hiddenAvatarVal = '/storage' . Avatar::getHiddenAvatar();
        $this->assertNotEquals($hiddenAvatarVal, $user->avatar);
        $this->assertEmpty($user->date_of_birth);
        $this->assertEmpty($user->about);
    }

    public function testGetInvisibleUser(): void
    {
        $this->user->visibility_mode = Visibility::VISIBILITY_INVISIBLE;

        $visibility = new Visibility($this->user);
        $user = $visibility->getUser();
        $hiddenAvatarVal = Avatar::getHiddenAvatar();
        $this->assertEquals($hiddenAvatarVal, $user->avatar);
        $this->assertEmpty($user->date_of_birth);
        $this->assertEmpty($user->about);
    }

    public function testGetDeletedUser(): void
    {
        $this->user->deleted_at = Carbon::now()->format(Carbon::DEFAULT_TO_STRING_FORMAT);

        $visibility = new Visibility($this->user);
        $user = $visibility->getUser();
        $hiddenAvatarVal = Avatar::getDeletedAvatar();
        $this->assertEquals($hiddenAvatarVal, $user->avatar);
        $this->assertEmpty($user->date_of_birth);
        $this->assertEmpty($user->about);
    }
}
