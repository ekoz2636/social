<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Helpers\User\Visibility;
use App\Models\Dialog;
use App\Models\Message;
use App\Models\QueueMessage;
use App\Models\User;
use App\Services\Elasticsearch\MessageIndex;
use Illuminate\Support\Facades\Artisan;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MessagesTest extends TestCase
{
    private const string WORD = 'wombat338832';

    private User $user;

    private User $partner;

    private Dialog $dialog;

    private Dialog $partnerDialog;

    public function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create(['deleted_at' => null]);
        $this->partner = User::factory()->create(['visibility_mode' => Visibility::VISIBILITY_VISIBLE, 'deleted_at' => null]);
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

        $this->actingAs($this->user);
    }

    public function tearDown(): void
    {
        $userIds = [$this->user->id, $this->partner->id];
        $messages = Message::withTrashed()->whereIn('owner_id', $userIds)->get();
        $this->app->make(MessageIndex::class)->delete($messages->map(static fn(Message $message): int => $message->id)->all());
        Message::withTrashed()->whereIn('owner_id', $userIds)->forceDelete();
        Dialog::withTrashed()->whereIn('owner_id', $userIds)->forceDelete();
        $this->user->forceDelete();
        $this->partner->forceDelete();
        QueueMessage::query()->delete();

        parent::tearDown();
    }

    public function testSearch(): void
    {
        $message = $this->createMessage($this->dialog);
        $other = $this->createMessage($this->dialog, ['text' => 'Something else']);
        $partnerCopy = $this->createMessage($this->partnerDialog);
        $this->addToIndex($message, $other, $partnerCopy);

        $this->get($this->searchUrl($this->dialog->id))
            ->assertOk()
            ->assertJsonPath('data.*.id', [$message->id])
            ->assertJsonPath('data.0.text', self::WORD)
            ->assertJsonPath('partner.id', $this->partner->id)
            ->assertJsonPath('owner.id', $this->user->id);
    }

    /**
     * The index knows nothing about owners, so the message is found there and must be dropped afterwards.
     */
    public function testSearchInForeignDialog(): void
    {
        $foreign = $this->createMessage($this->partnerDialog);
        $this->addToIndex($foreign);
        $this->assertSame([$foreign->id], $this->app->make(MessageIndex::class)->search(self::WORD, $this->partnerDialog->id, 0, 20));

        $this->get($this->searchUrl($this->partnerDialog->id))
            ->assertOk()
            ->assertJsonPath('data', [])
            ->assertJsonMissingPath('partner')
            ->assertJsonMissingPath('owner');
    }

    public function testSearchWithDeletedPartner(): void
    {
        $message = $this->createMessage($this->dialog);
        $this->addToIndex($message);
        $this->partner->delete();

        $this->get($this->searchUrl($this->dialog->id))
            ->assertOk()
            ->assertJsonPath('data.*.id', [$message->id])
            ->assertJsonPath('partner.avatar', '/images/deleted.png');
    }

    /**
     * The client takes a page shorter than 20 as the last one, so deleted messages must not take places in it.
     */
    public function testSearchPageIsFullAfterIndexIsCreatedWithDeletedMessages(): void
    {
        $attributes = ['dialog_id' => $this->dialog->id, 'owner_id' => $this->user->id, 'partner_id' => $this->partner->id, 'text' => self::WORD];
        $active = Message::factory()->count(20)->create([...$attributes, 'created_at' => '2026-01-01 10:00:00', 'deleted_at' => null]);
        Message::factory()->count(5)->create([...$attributes, 'created_at' => '2026-01-02 10:00:00', 'deleted_at' => '2026-01-03 10:00:00']);

        $this->assertSame(0, Artisan::call('elasticsearch:createIndex'));

        $response = $this->get($this->searchUrl($this->dialog->id))->assertOk();
        $this->assertEqualsCanonicalizing($active->pluck('id')->all(), $response->json('data.*.id'));
    }

    /**
     * Elasticsearch rejects such offsets.
     */
    #[DataProvider('wrongOffsets')]
    public function testSearchOffsetIsLimited(int $offset): void
    {
        $this->get($this->searchUrl($this->dialog->id) . "&offset={$offset}")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['offset']);
    }

    /**
     * @return array<string, array{int}>
     */
    public static function wrongOffsets(): array
    {
        return [
            'negative' => [-1],
            'above the limit' => [9981],
        ];
    }

    public function testSearchWithTheLastOffset(): void
    {
        $this->get($this->searchUrl($this->dialog->id) . '&offset=9980')->assertOk()->assertJsonPath('data', []);
    }

    #[DataProvider('pages')]
    public function testChunk(int $offset, int $count): void
    {
        $ids = [];
        for ($hour = 20; $hour >= 0; --$hour) {
            // the newest one is created first, so the order by id would be the opposite
            $ids[] = $this->createMessage($this->dialog, ['created_at' => \sprintf('2026-01-01 %02d:00:00', $hour)])->id;
        }
        $this->createMessage($this->dialog, ['created_at' => '2026-01-02 10:00:00', 'deleted_at' => '2026-01-03 10:00:00']);

        $this->get("/api/messages/chunk?dialogId={$this->dialog->id}&offset={$offset}")
            ->assertOk()
            ->assertJsonCount($count, 'data')
            ->assertJsonPath('data.*.id', \array_slice($ids, $offset, $count))
            ->assertJsonPath('data.0.text', self::WORD)
            ->assertJsonPath('partner.id', $this->partner->id)
            ->assertJsonPath('owner.id', $this->user->id);
    }

    /**
     * @return array<string, array{int, int}>
     */
    public static function pages(): array
    {
        return [
            'first page' => [0, 20],
            'second page' => [20, 1],
        ];
    }

    public function testChunkOrderIsStableForSameCreatedAt(): void
    {
        $ids = [];
        for ($i = 0; $i < 30; ++$i) {
            $ids[] = $this->createMessage($this->dialog)->id;
        }

        $this->get("/api/messages/chunk?dialogId={$this->dialog->id}")
            ->assertOk()
            ->assertJsonPath('data.*.id', \array_slice(\array_reverse($ids), 0, 20));
    }

    /**
     * There is no message to take the partner from.
     */
    public function testEmptyChunk(): void
    {
        $this->partner->delete();

        $this->get("/api/messages/chunk?dialogId={$this->dialog->id}&offset=20")
            ->assertOk()
            ->assertJsonPath('data', [])
            ->assertJsonPath('partner.id', $this->partner->id)
            ->assertJsonPath('partner.avatar', '/images/deleted.png')
            ->assertJsonPath('owner.id', $this->user->id);
    }

    public function testChunkWithDeletedPartner(): void
    {
        $message = $this->createMessage($this->dialog);
        $this->partner->delete();

        $this->get("/api/messages/chunk?dialogId={$this->dialog->id}")
            ->assertOk()
            ->assertJsonPath('data.*.id', [$message->id])
            ->assertJsonPath('partner.id', $this->partner->id)
            ->assertJsonPath('partner.avatar', '/images/deleted.png');
    }

    /**
     * @param \Closure(Dialog): int $id
     */
    #[DataProvider('wrongDialogs')]
    public function testChunkOfWrongDialog(\Closure $id): void
    {
        $this->createMessage($this->partnerDialog);
        $dialogId = $id($this->partnerDialog);

        $this->get("/api/messages/chunk?dialogId={$dialogId}")
            ->assertNotFound()
            ->assertJsonPath('message', "No query results for model [App\\Models\\Dialog] {$dialogId}");
    }

    public function testSend(): void
    {
        $this->travelTo('2026-01-05 12:00:00');

        $response = $this->post('/api/messages/send', ['dialogId' => $this->dialog->id, 'text' => self::WORD])->assertCreated();

        $message = Message::query()->where('owner_id', $this->user->id)->sole();
        $response
            ->assertJsonPath('data.id', $message->id)
            ->assertJsonPath('data.type', Message::OUTGOING)
            ->assertJsonPath('data.text', self::WORD)
            ->assertJsonPath('data.readAt', null)
            ->assertJsonPath('data.createdAt', $message->created_at->toJSON());
        $this->assertSentMessage($message, $this->dialog, Message::OUTGOING);

        $partnerCopy = Message::query()->where('owner_id', $this->partner->id)->sole();
        $this->assertSentMessage($partnerCopy, $this->partnerDialog, Message::INCOMING);
    }

    /**
     * @param \Closure(Dialog): int $id
     */
    #[DataProvider('wrongDialogs')]
    public function testSendToWrongDialog(\Closure $id): void
    {
        $dialogId = $id($this->partnerDialog);

        $this->post('/api/messages/send', ['dialogId' => $dialogId, 'text' => self::WORD])
            ->assertNotFound()
            ->assertJsonPath('message', "No query results for model [App\\Models\\Dialog] {$dialogId}");

        $this->assertNothingIsSent();
    }

    /**
     * @return array<string, array{\Closure(Dialog): int}>
     */
    public static function wrongDialogs(): array
    {
        return [
            'foreign' => [static fn(Dialog $foreign): int => $foreign->id],
            'unknown' => [static fn(Dialog $foreign): int => 999999999],
        ];
    }

    public function testSendValidation(): void
    {
        $this->post('/api/messages/send', ['text' => '   '])
            ->assertUnprocessable()
            ->assertJsonPath('errors', [
                'dialogId' => ['The dialog id field is required.'],
                'text' => ['The text field is required.'],
            ]);

        $this->assertNothingIsSent();
    }

    private function searchUrl(int $dialogId): string
    {
        return "/api/messages/search?dialogId={$dialogId}&text=" . self::WORD;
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
            'text' => self::WORD,
            'created_at' => '2026-01-01 10:00:00',
            'deleted_at' => null,
        ]);
    }

    private function addToIndex(Message ...$messages): void
    {
        $index = $this->app->make(MessageIndex::class);
        $index->add(\array_values(\array_map(static fn(Message $message): int => $message->id, $messages)));
        $index->refresh();
    }

    private function assertSentMessage(Message $message, Dialog $dialog, bool $type): void
    {
        $this->assertSame($dialog->id, $message->dialog_id);
        $this->assertSame($dialog->partner_id, $message->partner_id);
        $this->assertSame(self::WORD, $message->text);
        $this->assertSame($type, $message->type);
        $this->assertNull($message->read_at);
        $this->assertSame('2026-01-05 12:00:00', $message->created_at->format('Y-m-d H:i:s'));
        $this->assertSame('2026-01-05 12:00:00', $dialog->refresh()->updated_at->format('Y-m-d H:i:s'));
    }

    private function assertNothingIsSent(): void
    {
        $this->assertSame(0, Message::withTrashed()->whereIn('owner_id', [$this->user->id, $this->partner->id])->count());
    }
}
