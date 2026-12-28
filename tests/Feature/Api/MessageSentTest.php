<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Events\MessageSent;
use App\Models\Dialog;
use App\Models\Message;
use App\Models\User;
use Illuminate\Database\Events\TransactionCommitted;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * The body of the event is not in OpenAPI, the frontend reads it as is.
 */
class MessageSentTest extends TestCase
{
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

        Event::fake([MessageSent::class]);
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

    public function testEventCarriesTheSentMessageWhenNewerOneExists(): void
    {
        // another request puts its message into the partner dialog right after this one has committed
        $newer = null;
        Event::listen(TransactionCommitted::class, function () use (&$newer): void {
            $newer ??= Message::factory()->create([
                'dialog_id' => $this->partnerDialog->id,
                'owner_id' => $this->partner->id,
                'partner_id' => $this->user->id,
                'text' => 'Newer',
                'deleted_at' => null,
            ]);
        });

        $messageId = $this->post('/api/messages/send', ['dialogId' => $this->dialog->id, 'text' => 'Sent'])
            ->assertCreated()
            ->assertJsonPath('data.text', 'Sent')
            ->json('data.id');

        $this->assertInstanceOf(Message::class, $newer);
        $copy = Message::query()->where('dialog_id', $this->partnerDialog->id)->where('text', 'Sent')->sole();
        $this->assertGreaterThan($copy->id, $newer->id);
        $this->assertNotSame($messageId, $copy->id);

        $payload = $this->sentEvent()->receiverMessage->resolve();
        $this->assertSame('Sent', $payload['text']);
        $this->assertSame($copy->id, $payload['id']);
    }

    public function testPayloadContract(): void
    {
        $this->post('/api/messages/send', ['dialogId' => $this->dialog->id, 'text' => 'Contract'])->assertCreated();
        $copy = Message::query()->where('dialog_id', $this->partnerDialog->id)->sole();

        $event = $this->sentEvent();
        $this->assertSame('message-sent', $event->broadcastAs());
        $this->assertSame("private-dialog.{$this->dialog->id}.{$this->partnerDialog->id}", $event->broadcastOn()->name);
        // public properties are the body of the broadcast
        $this->assertSame(['receiverMessage', 'socket'], \array_keys(\get_object_vars($event)));

        $this->assertSame(
            [
                'id' => $copy->id,
                'dialogId' => $this->partnerDialog->id,
                'ownerId' => $this->partner->id,
                'text' => 'Contract',
                'createdAt' => $copy->created_at->toJSON(),
            ],
            \json_decode(\json_encode($event->receiverMessage, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR)
        );
    }

    private function sentEvent(): MessageSent
    {
        $events = [];
        Event::assertDispatched(MessageSent::class, function (MessageSent $event) use (&$events): bool {
            $events[] = $event;

            return true;
        });
        $this->assertCount(1, $events);

        return $events[0];
    }
}
