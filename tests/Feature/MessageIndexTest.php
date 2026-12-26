<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Message;
use App\Services\Elasticsearch\MessageIndex;
use Elastic\Elasticsearch\Client;
use Tests\TestCase;

class MessageIndexTest extends TestCase
{
    private const INDEX = 'message_index_test';

    private Client $client;

    private MessageIndex $index;

    public function setUp(): void
    {
        parent::setUp();

        $this->client = $this->app->make(Client::class);
        $this->index = new MessageIndex($this->client, self::INDEX);
        $this->index->recreate();
        $this->index->add([
            $this->message(1, 10, 'Hello first world', '2026-01-01 10:00:00'),
            $this->message(2, 10, 'hello second', '2026-01-02 10:00:00'),
            $this->message(3, 10, 'something else', '2026-01-03 10:00:00'),
            $this->message(4, 11, 'hello from another dialog', '2026-01-04 10:00:00'),
        ]);
        $this->refresh();
    }

    public function tearDown(): void
    {
        $this->client->indices()->delete(['index' => self::INDEX, 'ignore_unavailable' => true]);

        parent::tearDown();
    }

    public function testSearchIsLimitedToDialogAndSorted(): void
    {
        $this->assertSame([2, 1], $this->index->search('HELLO', 10, 0, 20));
        $this->assertSame([1, 2], $this->index->search('hello', 10, 0, 20, SORT_ASC));
        $this->assertSame([], $this->index->search('hello', 1, 0, 20));
    }

    public function testSearchPagination(): void
    {
        $this->assertSame([2], $this->index->search('hello', 10, 0, 1));
        $this->assertSame([1], $this->index->search('hello', 10, 1, 1));
    }

    public function testDeleteIgnoresMissingIds(): void
    {
        $this->index->delete([2, 999]);
        $this->index->delete([]);
        $this->refresh();

        $this->assertSame([1], $this->index->search('hello', 10, 0, 20));
    }

    public function testRejectedDocumentThrows(): void
    {
        $this->client->indices()->putSettings([
            'index' => self::INDEX,
            'body' => ['index.blocks.write' => true],
        ]);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Elasticsearch bulk request failed');
        $this->index->add([$this->message(5, 10, 'hello', '2026-01-05 10:00:00')]);
    }

    private function message(int $id, int $dialogId, string $text, string $createdAt): Message
    {
        return new Message()->forceFill([
            'id' => $id,
            'dialog_id' => $dialogId,
            'text' => $text,
            'created_at' => $createdAt,
        ]);
    }

    private function refresh(): void
    {
        $this->client->indices()->refresh(['index' => self::INDEX]);
    }
}
