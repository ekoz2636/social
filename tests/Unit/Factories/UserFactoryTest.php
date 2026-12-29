<?php

declare(strict_types=1);

namespace Tests\Unit\Factories;

use App\Helpers\User\Avatar;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class UserFactoryTest extends TestCase
{
    public function testDefaultAvatarIsNotDownloaded(): void
    {
        $user = User::factory()->make();

        $this->assertSame(Avatar::getDefaultAvatar(), $user->getAttributes()['avatar']);
    }

    public function testDefaultAvatarIfTheDownloadFails(): void
    {
        // nothing listens on this port, so curl does not reach the network
        \putenv('https_proxy=http://127.0.0.1:1');
        try {
            $user = User::factory()->withAvatar()->make();
        } finally {
            \putenv('https_proxy');
        }

        $this->assertSame(Avatar::getDefaultAvatar(), $user->avatar);
        $this->assertSame([], Storage::allFiles());
    }
}
