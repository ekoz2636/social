<?php

declare(strict_types=1);

namespace Tests\Unit\User;

use App\Helpers\User\Deleted;
use App\Models\User;
use Tests\TestCase;

class DeletedTest extends TestCase
{
    private User $user;

    public function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->user->delete();
    }

    public function tearDown(): void
    {
        $this->user->forceDelete();

        parent::tearDown();
    }

    public function testGetDeletedProfilePage(): void
    {
        $pageContent = Deleted::getDeletedProfilePage($this->user, true);
        $this->assertStringContainsString(Deleted::getDeletedText(true), $pageContent);

        $pageContent = Deleted::getDeletedProfilePage($this->user, false);
        $this->assertStringContainsString(Deleted::getDeletedText(false), $pageContent);
    }
}
