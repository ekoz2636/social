<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Events\MessageSent;
use App\Models\Dialog;
use App\Models\Message;
use App\Models\QueueMessage;
use App\Models\User;
use Illuminate\Broadcasting\BroadcastEvent;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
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
        QueueMessage::query()->delete();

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
        Queue::fake([BroadcastEvent::class]);

        $this->post('/api/messages/send', ['dialogId' => $this->dialog->id, 'text' => 'Hello'])->assertCreated();
        $partnerDialog = Dialog::query()->where('owner_id', $this->partner->id)->firstOrFail();
        $channel = "dialog.{$this->dialog->id}.{$partnerDialog->id}";

        $this->get("/api/dialogs/{$this->dialog->id}")->assertJsonPath('data.channel', $channel);
        // another user means another browser: the session is bound to the password hash of its user
        $this->flushSession();
        $this->actingAs($this->partner)->get("/api/dialogs/{$partnerDialog->id}")->assertJsonPath('data.channel', $channel);
        $this->post('/api/messages/send', ['dialogId' => $partnerDialog->id, 'text' => 'Hi'])->assertCreated();

        $sent = [];
        Queue::assertPushed(BroadcastEvent::class, function (BroadcastEvent $job) use ($channel, &$sent): bool {
            $event = $job->event;
            $this->assertInstanceOf(MessageSent::class, $event);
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
        $this->actingAs($this->partner)
            ->get("/api/dialogs/{$this->dialog->id}")
            ->assertNotFound()
            ->assertJsonPath('message', "No query results for model [App\\Models\\Dialog] {$this->dialog->id}");
    }

    public function testNotFound(): void
    {
        $this->get('/api/dialogs/999999999')->assertNotFound();
        $this->get('/api/dialogs/abc')->assertNotFound();

        $this->dialog->delete();
        $this->get("/api/dialogs/{$this->dialog->id}")->assertNotFound();
    }

    /**
     * @param \Closure(int): array<string, mixed> $data
     */
    #[DataProvider('wrongIds')]
    public function testDeleteAndRestoreRejectWrongId(string $action, \Closure $data): void
    {
        $isDeleted = $action === 'restore';
        if ($isDeleted) {
            $this->dialog->delete();
        }

        $this->post("/api/dialogs/{$action}", $data($this->dialog->id))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['id']);

        $this->assertSame($isDeleted, $this->dialog->refresh()->trashed());
    }

    /**
     * @return array<string, array{string, \Closure(int): array<string, mixed>}>
     */
    public static function wrongIds(): array
    {
        $sets = [];
        foreach (['delete', 'restore'] as $action) {
            $sets += [
                "{$action} without id" => [$action, static fn(int $id): array => []],
                "{$action} with null" => [$action, static fn(int $id): array => ['id' => null]],
                "{$action} with trailing letters" => [$action, static fn(int $id): array => ['id' => "{$id}abc"]],
                "{$action} with a fraction" => [$action, static fn(int $id): array => ['id' => "{$id}.5"]],
                "{$action} with an array" => [$action, static fn(int $id): array => ['id' => [$id]]],
            ];
        }

        return $sets;
    }

    public function testDeleteAndRestoreAcceptNumericString(): void
    {
        $this->post('/api/dialogs/delete', ['id' => (string) $this->dialog->id])->assertOk();
        $this->assertSoftDeleted($this->dialog);

        $this->post('/api/dialogs/restore', ['id' => (string) $this->dialog->id])->assertOk();
        $this->assertNotSoftDeleted($this->dialog);
    }

    public function testDeleteAndRestoreOfForeignDialog(): void
    {
        $this->actingAs($this->partner);

        $this->post('/api/dialogs/delete', ['id' => $this->dialog->id])
            ->assertNotFound()
            ->assertJsonPath('message', "No query results for model [App\\Models\\Dialog] {$this->dialog->id}");
        $this->assertNotSoftDeleted($this->dialog);
        $this->post('/api/dialogs/delete', ['id' => 999999999])
            ->assertNotFound()
            ->assertJsonPath('message', 'No query results for model [App\Models\Dialog] 999999999');

        $this->dialog->delete();
        $this->post('/api/dialogs/restore', ['id' => $this->dialog->id])
            ->assertNotFound()
            ->assertJsonPath('message', "No query results for model [App\\Models\\Dialog] {$this->dialog->id}");
        $this->assertSoftDeleted($this->dialog);
        $this->post('/api/dialogs/restore', ['id' => 999999999])
            ->assertNotFound()
            ->assertJsonPath('message', 'No query results for model [App\Models\Dialog] 999999999');
    }

    public function testDeletedPartner(): void
    {
        $this->partner->delete();

        $this->get("/api/dialogs/{$this->dialog->id}")->assertOk()->assertJsonPath('data.partner.avatar', '/images/deleted.png');
    }
}
