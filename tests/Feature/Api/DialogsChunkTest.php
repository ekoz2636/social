<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Helpers\User\Visibility;
use App\Models\Dialog;
use App\Models\Message;
use App\Models\User;
use Tests\TestCase;

class DialogsChunkTest extends TestCase
{
    private const string URL = '/api/dialogs/chunk';

    private User $user;

    private User $partner;

    private Dialog $dialog;

    public function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create([
            'date_of_birth' => '1990-05-06',
            'visibility_mode' => Visibility::VISIBILITY_INVISIBLE,
            'deleted_at' => null,
        ]);
        $this->partner = User::factory()->create([
            'avatar' => '/storage/images/avatars/partner.jpg',
            'visibility_mode' => Visibility::VISIBILITY_VISIBLE,
            'deleted_at' => null,
        ]);
        $this->dialog = $this->createDialog($this->user, $this->partner, '2026-01-02 10:00:00');
        // the partner's copy must not get into the answer
        $this->createDialog($this->partner, $this->user, '2026-01-03 10:00:00');

        $this->actingAs($this->user);
    }

    public function tearDown(): void
    {
        $userIds = [$this->user->id, $this->partner->id];
        Message::withTrashed()->whereIn('owner_id', $userIds)->forceDelete();
        Dialog::withTrashed()->whereIn('owner_id', $userIds)->forceDelete();
        $this->user->forceDelete();
        $this->partner->forceDelete();

        parent::tearDown();
    }

    public function testChunk(): void
    {
        $latest = $this->createMessage('Latest', '2026-01-02 10:00:00');
        $this->createMessage('Older', '2026-01-01 10:00:00');

        $this->get(self::URL)
            ->assertOk()
            ->assertJsonPath('data.*.id', [$this->dialog->id])
            ->assertJsonPath('data.0.deletedAt', null)
            ->assertJsonPath('data.0.updatedAt', $this->dialog->updated_at->toJSON())
            ->assertJsonPath('data.0.partner', [
                'id' => $this->partner->id,
                'firstName' => $this->partner->first_name,
                'lastName' => $this->partner->last_name,
                'avatar' => '/storage/images/avatars/partner.jpg',
                'visibilityMode' => Visibility::VISIBILITY_VISIBLE,
            ])
            ->assertJsonPath('data.0.message.id', $latest->id)
            ->assertJsonPath('data.0.message.text', 'Latest')
            ->assertJsonPath('data.0.message.type', Message::OUTGOING)
            ->assertJsonPath('data.0.message.createdAt', $latest->created_at->toJSON())
            ->assertJsonPath('owner.id', $this->user->id)
            ->assertJsonPath('owner.firstName', $this->user->first_name)
            ->assertJsonPath('owner.yearOfBirth', 1990)
            ->assertJsonPath('owner.about', $this->user->about)
            ->assertJsonPath('owner.avatar', $this->user->avatar);
    }

    public function testChunkOffset(): void
    {
        $secondPartner = User::factory()->create(['deleted_at' => null]);

        try {
            $olderDialog = $this->createDialog($this->user, $secondPartner, '2026-01-01 10:00:00');

            $this->get(self::URL . '?offset=1')->assertOk()->assertJsonPath('data.*.id', [$olderDialog->id]);
        } finally {
            Dialog::query()->where('partner_id', $secondPartner->id)->forceDelete();
            $secondPartner->forceDelete();
        }
    }

    public function testEmptyChunk(): void
    {
        $this->get(self::URL . '?offset=20')
            ->assertOk()
            ->assertJsonPath('data', [])
            ->assertJsonPath('owner.firstName', $this->user->first_name);
    }

    public function testDeletedPartner(): void
    {
        $this->createMessage('Hello', '2026-01-01 10:00:00');
        $this->partner->delete();

        $this->get(self::URL)
            ->assertOk()
            ->assertJsonPath('data.*.id', [$this->dialog->id])
            ->assertJsonPath('data.0.partner.id', $this->partner->id)
            ->assertJsonPath('data.0.partner.avatar', '/images/deleted.png');
    }

    private function createDialog(User $owner, User $partner, string $updatedAt): Dialog
    {
        return Dialog::factory()->create([
            'owner_id' => $owner->id,
            'partner_id' => $partner->id,
            'updated_at' => $updatedAt,
            'deleted_at' => null,
        ]);
    }

    private function createMessage(string $text, string $createdAt): Message
    {
        return Message::factory()->create([
            'dialog_id' => $this->dialog->id,
            'owner_id' => $this->user->id,
            'partner_id' => $this->partner->id,
            'text' => $text,
            'type' => Message::OUTGOING,
            'created_at' => $createdAt,
            'deleted_at' => null,
        ]);
    }
}
