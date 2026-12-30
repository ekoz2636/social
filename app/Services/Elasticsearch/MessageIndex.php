<?php

declare(strict_types=1);

namespace App\Services\Elasticsearch;

use App\Models\Message;
use Elastic\Elasticsearch\Client;
use Elastic\Elasticsearch\Response\Elasticsearch;
use Http\Promise\Promise;

class MessageIndex
{
    private const PROPERTIES = [
        'text' => ['type' => 'text', 'analyzer' => 'standard'],
        'dialog_id' => ['type' => 'long'],
        'created_at' => ['type' => 'date'],
    ];

    public function __construct(
        private readonly Client $client,
        private readonly string $name,
    ) {}

    /**
     * Drops the index with all its documents and creates an empty one.
     */
    public function recreate(): void
    {
        $this->client->indices()->delete(['index' => $this->name, 'ignore_unavailable' => true]);
        $this->client->indices()->create([
            'index' => $this->name,
            'body' => ['mappings' => ['properties' => self::PROPERTIES]],
        ]);
    }

    /**
     * @param int[] $ids
     */
    public function add(array $ids): void
    {
        // without the deleted ones: they would take places in the pages of the search
        $messages = Message::query()
            ->select(['id', 'dialog_id', 'text', 'created_at'])
            ->whereIn('id', $ids)
            ->get();

        $body = [];
        foreach ($messages as $message) {
            $body[] = ['index' => ['_id' => (string) $message->id]];
            $body[] = [
                'text' => $message->text,
                'dialog_id' => $message->dialog_id,
                'created_at' => $message->created_at->toJSON(),
            ];
        }

        $this->bulk($body);
    }

    /**
     * Makes the added documents searchable at once instead of within a second.
     */
    public function refresh(): void
    {
        $this->client->indices()->refresh(['index' => $this->name]);
    }

    /**
     * Ids missing from the index are ignored.
     *
     * @param int[] $ids
     */
    public function delete(array $ids): void
    {
        $this->bulk(\array_map(
            static fn(int $id): array => ['delete' => ['_id' => (string) $id]],
            \array_values($ids)
        ));
    }

    /**
     * @return int[] ids of the found messages
     */
    public function search(string $text, int $dialogId, int $offset, int $limit): array
    {
        /** @var array{hits: array{hits: list<array{_id: string}>}} $response */
        $response = $this->toArray($this->client->search([
            'index' => $this->name,
            'body' => [
                'query' => [
                    'bool' => [
                        'must' => [['match' => ['text' => $text]]],
                        'filter' => [['term' => ['dialog_id' => $dialogId]]],
                    ],
                ],
                'sort' => ['created_at' => 'desc'],
                'from' => $offset,
                'size' => $limit,
                '_source' => false,
            ],
        ]));

        return \array_map('intval', \array_column($response['hits']['hits'], '_id'));
    }

    /**
     * @param list<array<string, mixed>> $body
     */
    private function bulk(array $body): void
    {
        if ($body === []) {
            return;
        }

        /** @var array{errors: bool, items: list<non-empty-array<string, array{error?: array{type: string, reason: string}}>>} $response */
        $response = $this->toArray($this->client->bulk(['index' => $this->name, 'body' => $body]));
        if (!$response['errors']) {
            return;
        }

        foreach ($response['items'] as $item) {
            $error = \reset($item)['error'] ?? null;
            if ($error !== null) {
                throw new \RuntimeException("Elasticsearch bulk request failed: {$error['type']}: {$error['reason']}");
            }
        }

        throw new \RuntimeException('Elasticsearch bulk request failed');
    }

    /**
     * @return array<mixed>
     */
    private function toArray(Elasticsearch | Promise $response): array
    {
        if (!$response instanceof Elasticsearch) {
            throw new \LogicException('Asynchronous Elasticsearch client is not supported');
        }

        return $response->asArray();
    }
}
