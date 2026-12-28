<?php

declare(strict_types=1);

namespace App\Repositories\Message;

use App\Dto\Dialog\AddMessageDialogDto;
use App\Models\Message;
use Illuminate\Database\Eloquent\Collection;

interface MessageRepositoryInterface
{
    /**
     * @return Collection<int, Message>
     */
    public function searchInDialog(string $text, int $dialogId, int $offset, int $sort = SORT_DESC): Collection;

    /**
     * @return Collection<int, Message>
     */
    public function chunk(int $dialogId, int $offset = 0): Collection;

    /**
     * @param int[] $ids
     */
    public function massDelete(int $dialogId, int $ownerId, array $ids): void;

    public function add(AddMessageDialogDto $addMessageDialogDto, string $text, bool $type): Message;
}
