<?php

declare(strict_types=1);

namespace App\Services\Elasticsearch;

use App\Models\Message;
use Elastic\Elasticsearch\Client;

class MessageIndex
{
    public const COLUMNS = ['id', 'dialog_id', 'text', 'created_at'];

    private const PROPERTIES = [
        'text' => ['type' => 'text', 'analyzer' => 'standard'],
        'dialog_id' => ['type' => 'long'],
        'created_at' => ['type' => 'date'],
    ];

    public function __construct(
        private readonly Client $client,
        private readonly string $name,
    ) {
    }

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
     * @param iterable<Message> $messages
     */
    public function add(iterable $messages): void
    {
        $body = [];
        foreach ($messages as $message) {
            $body[] = ['index' => ['_id' => (string) $message->id]];
            $body[] = [
                'text' => $message->text,
                'dialog_id' => $message->dialog_id,
                'created_at' => $message->created_at?->toJSON(),
            ];
        }

        $this->bulk($body);
    }

    /**
     * Ids missing from the index are ignored.
     *
     * @param int[] $ids
     */
    public function delete(array $ids): void
    {
        $this->bulk(\array_map(
            static fn (int $id): array => ['delete' => ['_id' => (string) $id]],
            \array_values($ids)
        ));
    }

    /**
     * @return int[] ids of the found messages
     */
    public function search(string $text, int $dialogId, int $offset, int $limit, int $sortCode = SORT_DESC): array
    {
        $response = $this->client->search([
            'index' => $this->name,
            'body' => [
                'query' => [
                    'bool' => [
                        'must' => [['match' => ['text' => $text]]],
                        'filter' => [['term' => ['dialog_id' => $dialogId]]],
                    ],
                ],
                'sort' => ['created_at' => $sortCode === SORT_DESC ? 'desc' : 'asc'],
                'from' => $offset,
                'size' => $limit,
                '_source' => false,
            ],
        ])->asArray();

        return \array_map('intval', \array_column($response['hits']['hits'], '_id'));
    }

    private function bulk(array $body): void
    {
        if ($body === []) {
            return;
        }

        $response = $this->client->bulk(['index' => $this->name, 'body' => $body])->asArray();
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
}
