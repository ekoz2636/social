<?php

declare(strict_types=1);

namespace App\Repositories\Dialog;

use App\Models\Dialog;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Facades\DB;

class DialogRepository implements DialogRepositoryInterface
{
    private const CHUNK_SIZE = 20;

    /**
     * @return Collection<int, Dialog>
     */
    public function chunk(int $ownerId, int $offset = 0): Collection
    {
        return Dialog::query()
            ->select(['id', 'partner_id', 'owner_id', 'deleted_at', 'updated_at'])
            ->with([
                'owner:id,first_name,last_name,avatar,date_of_birth,about,avatar,email,visibility_mode',
                'partner' => fn(BelongsTo $belongsTo) => $belongsTo->select([
                    'id',
                    'first_name',
                    'last_name',
                    'avatar',
                    'visibility_mode',
                    'deleted_at',
                ])->withoutGlobalScope(SoftDeletingScope::class),
                'latestMessage' => fn(HasOne $hasOne) => $hasOne->select([
                    'id',
                    'type',
                    'text',
                    'created_at',
                    'updated_at',
                    'read_at',
                    'dialog_id',
                    'owner_id',
                    'partner_id',
                ])->with([
                    'owner',
                    'partner' => fn(BelongsTo $belongsTo) => $belongsTo->select([
                        'id',
                        'first_name',
                        'last_name',
                        'avatar',
                        'visibility_mode',
                        'deleted_at',
                    ])->withoutGlobalScope(SoftDeletingScope::class),
                ]),
            ])
            ->where('owner_id', $ownerId)
            ->limit(self::CHUNK_SIZE)
            ->offset($offset)
            ->orderByDesc(Dialog::UPDATED_AT)
            ->orderByDesc('id')
            ->get();
    }

    public function delete(int $id, int $ownerId): void
    {
        Dialog::query()->where('owner_id', $ownerId)->findOrFail($id)->delete();
    }

    public function restore(int $id, int $ownerId): Dialog
    {
        $dialog = Dialog::withTrashed()->where('owner_id', $ownerId)->findOrFail($id);
        $dialog->restore();

        return $dialog;
    }

    public function create(int $ownerId, int $partnerId, ?int $partnerDialogId): Dialog
    {
        $now = Carbon::now()->format(Carbon::DEFAULT_TO_STRING_FORMAT);

        $dialog = new Dialog([
            'owner_id' => $ownerId,
            'partner_id' => $partnerId,
            'partner_dialog_id' => $partnerDialogId,
            Dialog::CREATED_AT => $now,
            Dialog::UPDATED_AT => $now,
        ]);
        $dialog->save();

        DB::table(new Dialog()->getTable())
            ->where('id', $partnerDialogId)
            ->update(['partner_dialog_id' => $dialog->id]);

        return $dialog;
    }

    /**
     * @param int[] $ids
     *
     * @return Collection<int, Dialog> locked dialogs keyed by id
     */
    public function lockForUpdate(array $ids): Collection
    {
        // one statement in id order: every transaction takes the row locks in the same sequence
        return Dialog::withTrashed()
            ->select(['id', 'owner_id', 'partner_id', 'partner_dialog_id'])
            ->whereIn('id', $ids)
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');
    }

    public function updateUpdatedAt(int $dialogId, ?string $datetime = null): Dialog
    {
        /** @var Dialog $dialog */
        $dialog = Dialog::withTrashed()->with('latestMessage')->findOrFail($dialogId);
        $datetime ??= $dialog->latestMessage->created_at ?? $dialog->created_at;

        DB::table(new Dialog()->getTable())
            ->where('id', $dialogId)
            ->update([Dialog::UPDATED_AT => $datetime]);

        return $dialog;
    }
}
