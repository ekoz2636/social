<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Dialog;
use App\Models\Message;
use App\Models\User;
use App\Services\Elasticsearch\MessageIndex;
use Elastic\Elasticsearch\Client;
use Tests\TestCase;

class MessageIndexTest extends TestCase
{
    private const string INDEX = 'message_index_test';

    private Client $client;

    private MessageIndex $index;

    private User $user;

    private User $partner;

    private Dialog $dialog;

    private Message $first;

    private Message $second;

    public function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create(['deleted_at' => null]);
        $this->partner = User::factory()->create(['deleted_at' => null]);
        $this->dialog = $this->createDialog($this->user, $this->partner);
        $anotherDialog = $this->createDialog($this->partner, $this->user);
        $this->first = $this->createMessage($this->dialog, 'Hello first world', '2026-01-01 10:00:00');
        $this->second = $this->createMessage($this->dialog, 'hello second', '2026-01-02 10:00:00');
        $other = $this->createMessage($this->dialog, 'something else', '2026-01-03 10:00:00');
        $foreign = $this->createMessage($anotherDialog, 'hello from another dialog', '2026-01-04 10:00:00');

        $this->client = $this->app->make(Client::class);
        $this->index = new MessageIndex($this->client, self::INDEX);
        $this->index->recreate();
        $this->index->add([$this->first->id, $this->second->id, $other->id, $foreign->id]);
        $this->index->refresh();
    }

    public function tearDown(): void
    {
        $this->client->indices()->delete(['index' => self::INDEX, 'ignore_unavailable' => true]);

        $userIds = [$this->user->id, $this->partner->id];
        Message::withTrashed()->whereIn('owner_id', $userIds)->forceDelete();
        Dialog::withTrashed()->whereIn('owner_id', $userIds)->forceDelete();
        $this->user->forceDelete();
        $this->partner->forceDelete();

        parent::tearDown();
    }

    public function testSearchIsLimitedToDialogAndSorted(): void
    {
        $this->assertSame([$this->second->id, $this->first->id], $this->index->search('HELLO', $this->dialog->id, 0, 20));
    }

    public function testSearchPagination(): void
    {
        $this->assertSame([$this->first->id], $this->index->search('hello', $this->dialog->id, 1, 1));
    }

    public function testDeleteIgnoresMissingIds(): void
    {
        $this->index->delete([$this->second->id, 999999999]);
        $this->index->refresh();

        $this->assertSame([$this->first->id], $this->index->search('hello', $this->dialog->id, 0, 20));
    }

    public function testRejectedDocumentThrows(): void
    {
        $this->client->indices()->putSettings([
            'index' => self::INDEX,
            'body' => ['index.blocks.write' => true],
        ]);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Elasticsearch bulk request failed');
        $this->index->add([$this->first->id]);
    }

    private function createDialog(User $owner, User $partner): Dialog
    {
        return Dialog::factory()->create([
            'owner_id' => $owner->id,
            'partner_id' => $partner->id,
            'partner_dialog_id' => null,
            'deleted_at' => null,
        ]);
    }

    private function createMessage(Dialog $dialog, string $text, string $createdAt): Message
    {
        return Message::factory()->create([
            'dialog_id' => $dialog->id,
            'owner_id' => $dialog->owner_id,
            'partner_id' => $dialog->partner_id,
            'text' => $text,
            'created_at' => $createdAt,
            'deleted_at' => null,
        ]);
    }
}
