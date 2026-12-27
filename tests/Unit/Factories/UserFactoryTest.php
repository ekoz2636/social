<?php

declare(strict_types=1);

namespace Tests\Unit\Factories;

use App\Helpers\User\Avatar;
use App\Models\User;
use Tests\TestCase;

class UserFactoryTest extends TestCase
{
    public function testDefaultAvatarIsNotDownloaded(): void
    {
        $user = User::factory()->make();

        $this->assertSame(Avatar::getDefaultAvatar(), $user->getAttributes()['avatar']);
    }
}
