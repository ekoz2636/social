<?php

declare(strict_types=1);

namespace Tests\Unit\Models;

use App\Models\Dialog;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DialogTest extends TestCase
{
    #[DataProvider('dialogIds')]
    public function testChannelNameIsSortedAsNumbers(int $id, int $partnerDialogId): void
    {
        $dialog = new Dialog(['partner_dialog_id' => $partnerDialogId]);
        $dialog->id = $id;

        $this->assertSame('dialog.9.10', $dialog->getChannelName());
    }

    /**
     * @return array<string, array{int, int}>
     */
    public static function dialogIds(): array
    {
        return [
            'own id is less' => [9, 10],
            'own id is greater' => [10, 9],
        ];
    }
}
