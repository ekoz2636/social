<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Events\MessageSent;
use App\Models\Dialog;
use App\Models\Message;
use App\Models\User;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class DialogTest extends TestCase
{
    private User $user;

    private User $partner;

    private Dialog $dialog;

    public function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create(['deleted_at' => null]);
        $this->partner = User::factory()->create(['deleted_at' => null, 'visibility_mode' => 0]);
        $this->dialog = Dialog::factory()->create([
            'owner_id' => $this->user->id,
            'partner_id' => $this->partner->id,
            'partner_dialog_id' => null,
            'deleted_at' => null,
        ]);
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

    public function testDialogWithoutPartnerCopy(): void
    {
        $this->get("/api/dialogs/{$this->dialog->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $this->dialog->id)
            ->assertJsonPath('data.channel', null)
            ->assertJsonPath('data.partner.id', $this->partner->id)
            ->assertJsonPath('data.partner.firstName', $this->partner->first_name)
            ->assertJsonPath('data.partner.avatar', '/images/hidden.gif');
    }

    public function testBothSidesGetTheSameChannelAfterTheFirstMessage(): void
    {
        Event::fake([MessageSent::class]);

        $this->post('/api/messages/send', ['dialogId' => $this->dialog->id, 'text' => 'Hello'])->assertCreated();
        $partnerDialog = Dialog::query()->where('owner_id', $this->partner->id)->firstOrFail();
        $channel = "dialog.{$this->dialog->id}.{$partnerDialog->id}";

        $this->get("/api/dialogs/{$this->dialog->id}")->assertJsonPath('data.channel', $channel);
        // another user means another browser: the session is bound to the password hash of its user
        $this->flushSession();
        $this->actingAs($this->partner)->get("/api/dialogs/{$partnerDialog->id}")->assertJsonPath('data.channel', $channel);
        $this->post('/api/messages/send', ['dialogId' => $partnerDialog->id, 'text' => 'Hi'])->assertCreated();

        $sent = [];
        Event::assertDispatched(MessageSent::class, function (MessageSent $event) use ($channel, &$sent): bool {
            $this->assertSame("private-{$channel}", $event->broadcastOn()->name);
            $message = $event->receiverMessage->resolve();
            $sent[] = [$message['dialogId'], $message['text']];

            return true;
        });
        $this->assertSame([[$partnerDialog->id, 'Hello'], [$this->dialog->id, 'Hi']], $sent);
    }

    public function testChannelNameIsSortedAsNumbers(): void
    {
        foreach ([[9, 10], [10, 9]] as [$id, $partnerDialogId]) {
            $dialog = new Dialog(['partner_dialog_id' => $partnerDialogId]);
            $dialog->id = $id;
            $this->assertSame('dialog.9.10', $dialog->getChannelName());
        }
    }

    public function testForeignDialog(): void
    {
        $this->actingAs($this->partner)->get("/api/dialogs/{$this->dialog->id}")->assertForbidden();
    }

    public function testNotFound(): void
    {
        $this->get('/api/dialogs/999999999')->assertNotFound();
        $this->get('/api/dialogs/abc')->assertNotFound();

        $this->dialog->delete();
        $this->get("/api/dialogs/{$this->dialog->id}")->assertNotFound();
    }

    public function testDeletedPartner(): void
    {
        $this->partner->delete();

        $this->get("/api/dialogs/{$this->dialog->id}")->assertOk()->assertJsonPath('data.partner.avatar', '/images/deleted.png');
    }
}
