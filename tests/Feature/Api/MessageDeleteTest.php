<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Models\Dialog;
use App\Models\Message;
use App\Models\QueueMessage;
use App\Models\User;
use App\Services\Elasticsearch\MessageIndex;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MessageDeleteTest extends TestCase
{
    private const string URL = '/api/messages/delete';
    private const string DELETED_AT = '2020-01-02 03:04:05';
    private const string CREATED_AT = '2020-01-01 10:00:00';
    private const string WORD = 'regression338831';

    private User $user;

    private User $partner;

    private Dialog $dialog;

    private Dialog $partnerDialog;

    private Message $message;

    /** @var int[] */
    private array $indexedIds = [];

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
        $this->message = $this->createMessage($this->dialog);

        $this->actingAs($this->user);
    }

    public function tearDown(): void
    {
        $this->app->make(MessageIndex::class)->delete($this->indexedIds);

        $userIds = [$this->user->id, $this->partner->id];
        Message::withTrashed()->whereIn('owner_id', $userIds)->forceDelete();
        Dialog::withTrashed()->whereIn('owner_id', $userIds)->forceDelete();
        $this->user->forceDelete();
        $this->partner->forceDelete();
        QueueMessage::query()->delete();

        parent::tearDown();
    }

    public function testOwnMessagesAreDeleted(): void
    {
        $second = $this->createMessage($this->dialog);
        $partnerCopy = $this->createMessage($this->partnerDialog);
        $this->addToIndex($this->message, $second, $partnerCopy);

        $this->post(self::URL, ['ids' => [$this->message->id, (string) $second->id]])->assertOk();

        $this->assertSoftDeleted($this->message);
        $this->assertSoftDeleted($second);
        $this->assertNotSoftDeleted($partnerCopy);
        $this->assertSame([], $this->search($this->dialog));
        $this->assertSame([$partnerCopy->id], $this->search($this->partnerDialog));
        // no messages are left
        $this->dialog->refresh();
        $this->assertSame($this->dialog->created_at->toJSON(), $this->dialog->updated_at->toJSON());
    }

    public function testDialogMovesBackToTheLatestRemainingMessage(): void
    {
        $newest = $this->createMessage($this->dialog, ['created_at' => '2020-01-02 10:00:00']);

        $this->post(self::URL, ['ids' => [$newest->id]])->assertOk();

        $this->assertSame(self::CREATED_AT, $this->dialog->refresh()->updated_at->format('Y-m-d H:i:s'));
    }

    public function testMessagesOfTwoDialogs(): void
    {
        $secondPartner = User::factory()->create(['deleted_at' => null]);
        $secondDialog = Dialog::factory()->create([
            'owner_id' => $this->user->id,
            'partner_id' => $secondPartner->id,
            'deleted_at' => null,
        ]);
        $second = $this->createMessage($secondDialog);

        try {
            $this->post(self::URL, ['ids' => [$this->message->id, $second->id]])
                ->assertBadRequest()
                ->assertJsonPath('message', 'It is not allowed to delete messages from several dialogs per one request');

            $this->assertNotSoftDeleted($this->message);
            $this->assertNotSoftDeleted($second);
        } finally {
            $second->forceDelete();
            $secondDialog->forceDelete();
            $secondPartner->forceDelete();
        }
    }

    public function testForeignMessageIsSkippedNextToOwn(): void
    {
        $foreign = $this->createMessage($this->partnerDialog);
        $this->addToIndex($this->message, $foreign);

        $this->post(self::URL, ['ids' => [$this->message->id, $foreign->id]])->assertOk();

        $this->assertSoftDeleted($this->message);
        $this->assertNotSoftDeleted($foreign);
        $this->assertSame([], $this->search($this->dialog));
        $this->assertSame([$foreign->id], $this->search($this->partnerDialog));
    }

    public function testForeignDeletedMessageKeepsItsDeletedAt(): void
    {
        $foreign = $this->createMessage($this->partnerDialog, ['deleted_at' => self::DELETED_AT]);

        $this->post(self::URL, ['ids' => [$this->message->id, $foreign->id]])->assertOk();

        $this->assertSoftDeleted($this->message);
        $this->assertSame(self::DELETED_AT, $foreign->refresh()->deleted_at?->format('Y-m-d H:i:s'));
    }

    public function testOwnDeletedMessageKeepsItsDeletedAt(): void
    {
        $deleted = $this->createMessage($this->dialog, ['deleted_at' => self::DELETED_AT]);

        $this->post(self::URL, ['ids' => [$this->message->id, $deleted->id]])->assertOk();

        $this->assertSoftDeleted($this->message);
        $this->assertSame(self::DELETED_AT, $deleted->refresh()->deleted_at?->format('Y-m-d H:i:s'));
    }

    public function testForeignDeletedMessageStaysInTheIndex(): void
    {
        $foreign = $this->createMessage($this->partnerDialog);
        $this->addToIndex($foreign);
        $foreign->delete();

        $this->post(self::URL, ['ids' => [$this->message->id, $foreign->id]])->assertOk();

        $this->assertSame([$foreign->id], $this->search($this->partnerDialog));
    }

    /**
     * The index job may run later than the request, when the id already belongs to a message of somebody else.
     */
    public function testUnknownIdIsNotRemovedFromTheIndex(): void
    {
        // the row is gone, the document stays: an id that has no message at the moment of the request
        $unknown = $this->createMessage($this->partnerDialog);
        $this->addToIndex($unknown);
        $unknown->forceDelete();

        $this->post(self::URL, ['ids' => [$this->message->id, $unknown->id]])->assertOk();

        $this->assertSoftDeleted($this->message);
        $this->assertSame([$unknown->id], $this->search($this->partnerDialog));
    }

    public function testForeignMessage(): void
    {
        $foreign = $this->createMessage($this->partnerDialog);

        $this->post(self::URL, ['ids' => [$foreign->id]])
            ->assertNotFound()
            ->assertJsonPath('message', 'Found no dialogs for presented messages');

        $this->assertNotSoftDeleted($foreign);
    }

    /**
     * Inconsistent data: the message belongs to the user, its dialog does not. Deleting it would move the foreign dialog.
     */
    public function testOwnMessageInForeignDialog(): void
    {
        Dialog::query()->whereKey($this->partnerDialog->id)->update([Dialog::UPDATED_AT => self::DELETED_AT]);
        $stray = Message::factory()->create([
            'dialog_id' => $this->partnerDialog->id,
            'owner_id' => $this->user->id,
            'partner_id' => $this->partner->id,
            'deleted_at' => null,
        ]);

        $this->post(self::URL, ['ids' => [$stray->id]])
            ->assertNotFound()
            ->assertJsonPath('message', "No query results for model [App\\Models\\Dialog] {$this->partnerDialog->id}");

        $this->assertNotSoftDeleted($stray);
        $this->assertSame(self::DELETED_AT, $this->partnerDialog->refresh()->updated_at->format('Y-m-d H:i:s'));
    }

    public function testOwnDeletedDialog(): void
    {
        $this->dialog->delete();

        $this->post(self::URL, ['ids' => [$this->message->id]])->assertNotFound();

        $this->assertNotSoftDeleted($this->message);
    }

    /**
     * @param \Closure(int): int $id
     */
    #[DataProvider('missingIds')]
    public function testNotFound(\Closure $id): void
    {
        $deleted = $this->createMessage($this->dialog, ['deleted_at' => self::DELETED_AT]);

        $this->post(self::URL, ['ids' => [$id($deleted->id)]])
            ->assertNotFound()
            ->assertJsonPath('message', 'Found no dialogs for presented messages');
    }

    /**
     * @return array<string, array{\Closure(int): int}>
     */
    public static function missingIds(): array
    {
        return [
            'unknown' => [static fn(int $deletedId): int => 999999999],
            'own and already deleted' => [static fn(int $deletedId): int => $deletedId],
        ];
    }

    /**
     * @param \Closure(int): array<string, mixed> $data
     */
    #[DataProvider('wrongIds')]
    public function testValidation(\Closure $data, string $field): void
    {
        $this->post(self::URL, $data($this->message->id))->assertUnprocessable()->assertJsonValidationErrors([$field]);

        $this->assertNotSoftDeleted($this->message);
    }

    /**
     * @return array<string, array{\Closure(int): array<string, mixed>, string}>
     */
    public static function wrongIds(): array
    {
        return [
            'no ids' => [static fn(int $id): array => [], 'ids'],
            'trailing letters' => [static fn(int $id): array => ['ids' => ["{$id}abc"]], 'ids.0'],
        ];
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function createMessage(Dialog $dialog, array $attributes = []): Message
    {
        return Message::factory()->create($attributes + [
            'dialog_id' => $dialog->id,
            'owner_id' => $dialog->owner_id,
            'partner_id' => $dialog->partner_id,
            'text' => 'Text ' . self::WORD,
            'created_at' => self::CREATED_AT,
            'deleted_at' => null,
        ]);
    }

    private function addToIndex(Message ...$messages): void
    {
        $ids = \array_values(\array_map(static fn(Message $message): int => $message->id, $messages));
        $this->app->make(MessageIndex::class)->add($ids);
        \array_push($this->indexedIds, ...$ids);
    }

    /**
     * @return int[]
     */
    private function search(Dialog $dialog): array
    {
        $index = $this->app->make(MessageIndex::class);
        $index->refresh();

        return $index->search(self::WORD, $dialog->id, 0, 10);
    }
}
