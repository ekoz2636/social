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

    public function delete(int $id): void;

    public function restore(int $id): Dialog;

    public function create(int $ownerId, int $partnerId, ?int $partnerDialogId): Dialog;

    public function updateUpdatedAt(int $dialogId, ?string $datetime = null): Dialog;
}
