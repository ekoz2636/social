<?php

declare(strict_types=1);

namespace App\Repositories\Message;

use App\Dto\Dialog\AddMessageDialogDto;
use App\Jobs\MessageAddToIndex;
use App\Jobs\MessagesDeleteFromIndex;
use App\Models\Message;
use App\Models\User;
use App\Services\Elasticsearch\MessageIndex;
use App\Services\QueueMessage\EnqueueService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class MessageRepository implements MessageRepositoryInterface
{
    private const CHUNK_SIZE = 20;

    public function __construct(
        private readonly MessageIndex $messageIndex,
        private readonly EnqueueService $enqueueService,
    ) {}

    /**
     * @return Collection<int, Message>
     */
    public function searchInDialog(string $text, int $dialogId, int $offset, int $sortCode = SORT_DESC): Collection
    {
        /** @var User $user */
        $user = Auth::user();

        $ids = $this->messageIndex->search($text, $dialogId, $offset, self::CHUNK_SIZE, $sortCode);

        return Message::query()
            ->select(['id', 'text', 'type', 'created_at', 'updated_at', 'read_at', 'owner_id', 'partner_id'])
            ->with([
                'owner',
                'partner' => fn(BelongsTo $belongsTo) => $belongsTo->select([
                    'id',
                    'first_name',
                    'last_name',
                    'avatar',
                    'visibility_mode',
                    'deleted_at',
                ])->withoutGlobalScope(SoftDeletingScope::class),
            ])
            ->whereIn('id', $ids)
            ->where('owner_id', $user->id)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();
    }

    /**
     * @return Collection<int, Message>
     */
    public function chunk(int $dialogId, int $offset = 0): Collection
    {
        /** @var User $user */
        $user = Auth::user();

        return Message::query()
            ->select(['id', 'text', 'type', 'created_at', 'updated_at', 'read_at', 'owner_id', 'partner_id'])
            ->with([
                'owner',
                'partner' => fn(BelongsTo $belongsTo) => $belongsTo->select([
                    'id',
                    'first_name',
                    'last_name',
                    'avatar',
                    'visibility_mode',
                    'deleted_at',
                ])->withoutGlobalScope(SoftDeletingScope::class),
            ])
            ->where('dialog_id', $dialogId)
            ->where('owner_id', $user->id)
            ->limit(self::CHUNK_SIZE)
            ->offset($offset)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();
    }

    /**
     * @param int[] $ids
     */
    public function massDelete(int $dialogId, int $ownerId, array $ids): void
    {
        $now = Carbon::now()->format(new Message()->getDateFormat());

        // the owner, the dialog and the state are checked again: rows may change after the caller has read them
        DB::table(new Message()->getTable())
            ->whereIn('id', $ids)
            ->where('dialog_id', $dialogId)
            ->where('owner_id', $ownerId)
            ->whereNull('deleted_at')
            ->update(['deleted_at' => $now]);

        $this->enqueueService->enqueue(new MessagesDeleteFromIndex($ids), 'messagesDeleteFromIndex');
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

        $this->enqueueService->enqueue(new MessageAddToIndex($message), 'messageAddToIndex');

        return $message;
    }
}
