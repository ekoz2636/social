<?php

declare(strict_types=1);

namespace App\Repositories\Message;

use App\Dto\Dialog\AddMessageDialogDto;
use App\Jobs\MessageAddToIndex;
use App\Jobs\MessagesDeleteFromIndex;
use App\Models\Message;
use App\Models\User;
use Carbon\Carbon;
use Elasticquent\ElasticquentCollection;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class MessageRepository implements MessageRepositoryInterface
{
    private const CHUNK_SIZE = 20;

    private function search(array $conditions, array $sort, int $offset): Collection
    {
        $message = new Message();

        $params = [
            'index' => $message->getIndexName(),
            'type'  => $message->getTypeName(),
        ];

        $params['body']['query']['bool']['must'] = $conditions;
        $params['body']['sort'] = $sort;
        $params['body']['from'] = $offset;
        $params['body']['size'] = self::CHUNK_SIZE;

        $result = $message->getElasticSearchClient()->search($params);

        return (new Message())->hydrateElasticsearchResult($result);
    }

    public function searchInDialog(string $text, int $dialogId, int $offset, int $sortCode = SORT_DESC): Collection
    {
        /** @var User $user */
        $user = Auth::user();

        $sort = $sortCode === SORT_DESC ? 'DESC' : 'ASC';
        $searchResKeys = $this->search([
            ['match' => ['text' => $text]],
            ['match' => ['dialog_id' => $dialogId]],
        ],
            ['created_at' => $sort],
            $offset
        )->keyBy('id')
        ->keys()
        ->all();

        return Message::query()
            ->select(['id', 'text', 'type', 'created_at', 'updated_at', 'read_at', 'owner_id', 'partner_id'])
            ->with([
                'owner',
                'partner' => function (BelongsTo $belongsTo) {
                    return $belongsTo->select([
                        'id',
                        'first_name',
                        'last_name',
                        'avatar',
                        'visibility_mode',
                        'deleted_at',
                    ])->withoutGlobalScope(SoftDeletingScope::class);
                },
            ])
            ->whereIn('id', $searchResKeys)
            ->where('owner_id', $user->id)
            ->orderByDesc('created_at')
            ->get();
    }

    public function chunk(int $dialogId, int $offset = 0): Collection
    {
        /** @var User $user */
        $user = Auth::user();

        return Message::query()
            ->select(['id', 'text', 'type', 'created_at', 'updated_at', 'read_at', 'owner_id', 'partner_id'])
            ->with([
                'owner',
                'partner' => function (BelongsTo $belongsTo) {
                    return $belongsTo->select([
                        'id',
                        'first_name',
                        'last_name',
                        'avatar',
                        'visibility_mode',
                        'deleted_at',
                    ])->withoutGlobalScope(SoftDeletingScope::class);
                },
            ])
            ->where('dialog_id', $dialogId)
            ->where('owner_id', $user->id)
            ->limit(self::CHUNK_SIZE)
            ->offset($offset)
            ->orderByDesc('created_at')
            ->get();
    }

    public function massDelete(array $ids): void
    {
        $now = Carbon::now()->format((new Message)->getDateFormat());

        DB::table((new Message())->getTable())
            ->whereIn('id', $ids)
            ->update(['deleted_at' => $now]);

        /** @var ElasticquentCollection $messages */
        $messages = Message::withTrashed()->whereIn('id', $ids)->get();

        dispatch((new MessagesDeleteFromIndex($messages))
            ->onQueue('messagesDeleteFromIndex')
            ->afterCommit()
        );
    }

    public function add(AddMessageDialogDto $addMessageDialogDto, string $text, bool $type): Message
    {
        $now = Carbon::now()->format(Carbon::DEFAULT_TO_STRING_FORMAT);

        $message = new Message([
            'dialog_id' => $addMessageDialogDto->getDialogId(),
            'partner_id' => $addMessageDialogDto->getPartnerId(),
            'owner_id' => $addMessageDialogDto->getOwnerId(),
            'text' => $text,
            'type' => $type,
            'read_at' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $message->save();

        dispatch((new MessageAddToIndex($message))
            ->onQueue('messageAddToIndex')
            ->afterCommit()
        );

        return $message;
    }
}