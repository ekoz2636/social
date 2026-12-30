<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Events\MessageSent;
use App\Models\Dialog;
use App\Models\Message;
use App\Models\QueueMessage;
use App\Models\User;
use Illuminate\Broadcasting\BroadcastEvent;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Two processes cannot be raced here, so a second connection plays the parallel request
 * at the exact statement where the first one used to be vulnerable.
 */
class DialogLockTest extends TestCase
{
    private const string SECOND_CONNECTION = 'second';
    private const string LOCK_NOT_AVAILABLE = '55P03';

    private User $user;

    private User $partner;

    private Dialog $dialog;

    private Connection $second;

    public function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create(['deleted_at' => null]);
        $this->partner = User::factory()->create(['deleted_at' => null]);
        $this->dialog = Dialog::factory()->create([
            'owner_id' => $this->user->id,
            'partner_id' => $this->partner->id,
            'partner_dialog_id' => null,
            'deleted_at' => null,
        ]);

        // the same database as the default connection, so the guard of TestCase covers it too
        $default = config()->string('database.default');
        config(['database.connections.' . self::SECOND_CONNECTION => config()->array("database.connections.{$default}")]);
        $this->second = DB::connection(self::SECOND_CONNECTION);

        Queue::fake([BroadcastEvent::class]);
    }

    public function tearDown(): void
    {
        DB::purge(self::SECOND_CONNECTION);

        $userIds = [$this->user->id, $this->partner->id];
        Message::withTrashed()->whereIn('owner_id', $userIds)->forceDelete();
        Dialog::withTrashed()->whereIn('owner_id', $userIds)->forceDelete();
        $this->user->forceDelete();
        $this->partner->forceDelete();
        QueueMessage::query()->delete();

        parent::tearDown();
    }

    /**
     * Opposite sends write the two rows in opposite order; one lock statement in id order rules the deadlock out.
     */
    #[DataProvider('senders')]
    public function testBothDialogsAreLockedBeforeMessagesAreWritten(bool $isSentByOwner, bool $isPartnerCopyDeleted): void
    {
        $partnerDialog = $this->createPartnerDialog();
        $senderDialog = $isSentByOwner ? $this->dialog : $partnerDialog;
        $receiverDialog = $isSentByOwner ? $partnerDialog : $this->dialog;
        if ($isPartnerCopyDeleted) {
            $receiverDialog->delete();
        }

        $lockStatements = [];
        $isLocked = null;
        DB::connection()->beforeExecuting(function (string $query, array $bindings) use (&$lockStatements, &$isLocked, $partnerDialog): void {
            if (\str_contains($query, 'for update')) {
                $lockStatements[] = [$query, $bindings];
            }
            if (\str_starts_with($query, 'insert into "messages"')) {
                $isLocked ??= [$this->isLocked($this->dialog->id), $this->isLocked($partnerDialog->id)];
            }
        });

        $this->actingAs($isSentByOwner ? $this->user : $this->partner)
            ->post('/api/messages/send', ['dialogId' => $senderDialog->id, 'text' => 'Hello'])
            ->assertCreated();

        $this->assertSame([true, true], $isLocked);
        $this->assertCount(1, $lockStatements);
        [$query, $bindings] = $lockStatements[0];
        $this->assertStringContainsString('where "id" in (?, ?)', $query);
        $this->assertStringEndsWith('order by "id" asc for update', $query);
        $this->assertEqualsCanonicalizing([$this->dialog->id, $partnerDialog->id], $bindings);
        // nothing stays locked after the request
        $this->assertFalse($this->isLocked($this->dialog->id));
        $this->assertFalse($this->isLocked($partnerDialog->id));
    }

    /**
     * @return array<string, array{bool, bool}>
     */
    public static function senders(): array
    {
        return [
            'owner sends' => [true, false],
            'partner sends' => [false, false],
            'receiver has deleted the dialog' => [true, true],
        ];
    }

    public function testDialogIsLockedBeforePartnerCopyIsCreated(): void
    {
        $isLocked = null;
        DB::connection()->beforeExecuting(function (string $query) use (&$isLocked): void {
            if (\str_starts_with($query, 'insert into "dialogs"')) {
                $isLocked ??= $this->isLocked($this->dialog->id);
            }
        });

        $this->actingAs($this->user)
            ->post('/api/messages/send', ['dialogId' => $this->dialog->id, 'text' => 'Hello'])
            ->assertCreated();

        $this->assertTrue($isLocked, 'A parallel first send could create the partner dialog too.');
        $this->assertSame(1, Dialog::query()->where('owner_id', $this->partner->id)->count());
    }

    /**
     * A parallel first send commits after this request has read the dialog and before it could lock it.
     */
    public function testPartnerCopyCreatedByParallelSendIsReused(): void
    {
        $partnerDialogId = null;
        DB::connection()->beforeExecuting(function (string $query) use (&$partnerDialogId): void {
            // the first statement after the dialog has been read without a lock
            if (\str_contains($query, 'for update') || \str_starts_with($query, 'insert into "dialogs"')) {
                $partnerDialogId ??= $this->createPartnerDialog()->id;
            }
        });

        $response = $this->actingAs($this->user)->post('/api/messages/send', ['dialogId' => $this->dialog->id, 'text' => 'Hello']);

        $this->assertNotNull($partnerDialogId);
        $response->assertCreated();
        $this->assertSame([$partnerDialogId], Dialog::query()->where('owner_id', $this->partner->id)->pluck('id')->all());
        $this->assertSame($partnerDialogId, $this->dialog->refresh()->partner_dialog_id);
        $copy = Message::query()->where('owner_id', $this->partner->id)->sole();
        $this->assertSame($partnerDialogId, $copy->dialog_id);
        $this->assertSame('Hello', $copy->text);
        Queue::assertPushed(
            BroadcastEvent::class,
            fn(BroadcastEvent $job): bool => $job->event instanceof MessageSent
                && $job->event->broadcastOn()->name === "private-dialog.{$this->dialog->id}.{$partnerDialogId}"
        );
    }

    /**
     * A message sent between the delete and the recount of updated_at would lose its updated_at.
     */
    public function testDialogIsLockedBeforeMessagesAreDeleted(): void
    {
        $message = Message::factory()->create([
            'dialog_id' => $this->dialog->id,
            'owner_id' => $this->user->id,
            'partner_id' => $this->partner->id,
            'deleted_at' => null,
        ]);
        $isLocked = null;
        DB::connection()->beforeExecuting(function (string $query) use (&$isLocked): void {
            if (\str_starts_with($query, 'update "messages"')) {
                $isLocked ??= $this->isLocked($this->dialog->id);
            }
        });

        $this->actingAs($this->user)->post('/api/messages/delete', ['ids' => [$message->id]])->assertOk();

        $this->assertTrue($isLocked);
        $this->assertSoftDeleted($message);
        $this->assertFalse($this->isLocked($this->dialog->id));
    }

    /**
     * Written through the second connection: this is what a parallel request commits on its own.
     */
    private function createPartnerDialog(): Dialog
    {
        $partnerDialog = Dialog::factory()->make([
            'owner_id' => $this->partner->id,
            'partner_id' => $this->user->id,
            'partner_dialog_id' => $this->dialog->id,
            'deleted_at' => null,
        ]);
        $partnerDialog->setConnection(self::SECOND_CONNECTION)->save();
        $this->second->table('dialogs')->where('id', $this->dialog->id)->update(['partner_dialog_id' => $partnerDialog->id]);
        $this->dialog->partner_dialog_id = $partnerDialog->id;
        $this->dialog->syncOriginal();

        return $partnerDialog->setConnection(null);
    }

    /**
     * Whether another sender would have to wait for the row right now.
     */
    private function isLocked(int $dialogId): bool
    {
        $this->second->beginTransaction();
        try {
            $this->second->select('select id from dialogs where id = ? for update nowait', [$dialogId]);

            return false;
        } catch (QueryException $exception) {
            $this->assertSame(self::LOCK_NOT_AVAILABLE, $exception->getCode());

            return true;
        } finally {
            $this->second->rollBack();
        }
    }
}
