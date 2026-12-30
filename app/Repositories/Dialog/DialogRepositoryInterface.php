<?php

declare(strict_types=1);

namespace App\Repositories\Dialog;

use App\Models\Dialog;
use Illuminate\Database\Eloquent\Collection;

interface DialogRepositoryInterface
{
    /**
     * @return Collection<int, Dialog>
     */
    public function chunk(int $ownerId, int $offset = 0): Collection;

    public function delete(int $id, int $ownerId): void;

    public function restore(int $id, int $ownerId): Dialog;

    public function create(int $ownerId, int $partnerId, ?int $partnerDialogId): Dialog;

    /**
     * @param int[] $ids
     *
     * @return Collection<int, Dialog> locked dialogs keyed by id
     */
    public function lockForUpdate(array $ids): Collection;

    public function updateUpdatedAt(int $dialogId, ?string $datetime = null): Dialog;
}
