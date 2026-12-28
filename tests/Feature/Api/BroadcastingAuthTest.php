<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Models\Dialog;
use App\Models\User;
use Tests\TestCase;

class BroadcastingAuthTest extends TestCase
{
    private const string URL = '/broadcasting/auth';
    private const string SOCKET_ID = '1234.5678';

    private User $user;

    private User $partner;

    private Dialog $dialog;

    private Dialog $partnerDialog;

    public function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create(['deleted_at' => null]);
        $this->partner = User::factory()->create(['deleted_at' => null]);
        $this->dialog = Dialog::factory()->create([
            'owner_id' => $this->user->id,
            'partner_id' => $this->partner->id,
            'deleted_at' => null,
        ]);
        $this->partnerDialog = Dialog::factory()->create([
            'owner_id' => $this->partner->id,
            'partner_id' => $this->user->id,
            'partner_dialog_id' => $this->dialog->id,
            'deleted_at' => null,
        ]);
        $this->dialog->partner_dialog_id = $this->partnerDialog->id;
        $this->dialog->save();
    }

    public function tearDown(): void
    {
        Dialog::withTrashed()->whereIn('owner_id', [$this->user->id, $this->partner->id])->forceDelete();
        $this->user->forceDelete();
        $this->partner->forceDelete();

        parent::tearDown();
    }

    public function testGuest(): void
    {
        $this->post(self::URL, $this->data($this->dialog->getChannelName()))
            ->assertUnauthorized()
            ->assertExactJson(['message' => 'Unauthenticated.']);
    }

    public function testDeletedProfile(): void
    {
        $this->user->delete();

        $this->actingAs($this->user)->post(self::URL, $this->data($this->dialog->getChannelName()))
            ->assertForbidden()
            ->assertExactJson(['message' => 'The account is deleted.', 'code' => 'account_deleted']);
    }

    public function testActiveProfile(): void
    {
        $this->actingAs($this->user)->post(self::URL, $this->data($this->dialog->getChannelName()))->assertOk();
    }

    /**
     * @return array<string, string>
     */
    private function data(?string $channel): array
    {
        return ['channel_name' => "private-{$channel}", 'socket_id' => self::SOCKET_ID];
    }
}
