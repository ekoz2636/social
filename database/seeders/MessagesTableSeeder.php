<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Dialog;
use App\Utils\Randomize;
use Faker\Generator as Faker;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class MessagesTableSeeder extends Seeder
{
    public function run(Faker $faker): void
    {
        // create messages for each dialog
        $dialogsCollection = Dialog::withTrashed()->get(['id', 'owner_id', 'partner_id', 'partner_dialog_id'])->keyBy('id');
        $dialogsCount = $dialogsCollection->count();
        $skipItemsIds = [];
        $forDialogsCreatedCount = 0;

        /** @var Dialog $dialog */
        foreach ($dialogsCollection as $key => $dialog) {
            if (isset($skipItemsIds[$dialog->id])) {
                unset($dialogsCollection[$key]);
                unset($skipItemsIds[$dialog->id]);
                continue;
            }

            // try to find partner's copy of dialog
            /** @var Dialog|null $partnerDialog */
            $partnerDialog = $dialogsCollection->get($dialog->partner_dialog_id);
            if ($partnerDialog === null) {
                exit('Can\'t find partner dialog while grouping dialogs.');
            }

            // add partner's copy of dialog in skip array
            $skipItemsIds[$partnerDialog->id] = true;

            $multiInsert = $this->makeMessages($faker, $dialog, $partnerDialog);
            if (\count($multiInsert) > 0) {
                DB::table('messages')->insert($multiInsert);
            }

            // Progress logs
            $forDialogsCreatedCount += 2;
            if ($forDialogsCreatedCount % 100 === 0) {
                echo "create messages for $forDialogsCreatedCount dialogs of $dialogsCount.\n";
            }
        }
    }

    /**
     * @return list<array<string, mixed>> the same messages for both copies of the dialog
     */
    private function makeMessages(Faker $faker, Dialog $dialog, Dialog $partnerDialog): array
    {
        $randomize = new Randomize();
        $messagesCount = rand(0, 100);
        $multiInsert = [];
        for ($i = 0; $i < $messagesCount; $i++) {
            $type = $faker->boolean;
            $createdAt = $faker->dateTimeBetween('-5 years');
            $updatedAt = $randomize->randWithProbability(0.1) ? $faker->dateTimeBetween($createdAt) : $createdAt;
            $readAt = $randomize->randWithProbability(0.5) ? $faker->dateTimeBetween($createdAt) : null;
            $text = $faker->text;

            $currentDialogInsert = [
                'dialog_id' => $dialog->id,
                'owner_id' => $dialog->owner_id,
                'partner_id' => $dialog->partner_id,
                'type' => $type,
                'created_at' => $createdAt,
                'updated_at' => $updatedAt,
                'text' => $text,
                'read_at' => $readAt,
                'deleted_at' => $randomize->randWithProbability(0.2) ? $faker->dateTimeBetween($createdAt) : null,
            ];
            $partnerDialogInsert = [
                'dialog_id' => $partnerDialog->id,
                'owner_id' => $partnerDialog->owner_id,
                'partner_id' => $partnerDialog->partner_id,
                'type' => !$type,
                'created_at' => $createdAt,
                'updated_at' => $updatedAt,
                'text' => $text,
                'read_at' => $readAt,
                'deleted_at' => $randomize->randWithProbability(0.2) ? $faker->dateTimeBetween($createdAt) : null,
            ];

            $multiInsert[] = $currentDialogInsert;
            $multiInsert[] = $partnerDialogInsert;
        }

        return $multiInsert;
    }
}
