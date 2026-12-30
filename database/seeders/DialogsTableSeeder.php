<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Dialog;
use App\Models\User;
use Faker\Generator as Faker;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DialogsTableSeeder extends Seeder
{
    /**
     * @return array<int, int[]>
     */
    private function getUsersPartners(): array
    {
        $usersPartners = [];

        /** @var list<int> $usersIds */
        $usersIds = User::withTrashed()->get(['id'])->pluck('id')->toArray();
        $usersCount = \count($usersIds);

        foreach ($usersIds as $userId) {
            $dialogsCount = mt_rand(1, $usersCount - 1);
            $partnerIds = $usersIds;

            $keysRemove = array_rand($partnerIds, \count($partnerIds) - $dialogsCount);
            if (!\is_array($keysRemove)) {
                $keysRemove = [$keysRemove];
            }
            $partnerIds = array_diff_key($partnerIds, array_flip($keysRemove));

            $usersPartners[$userId] = $partnerIds;

            foreach ($partnerIds as $partnerId) {
                $usersPartners[$partnerId][] = $userId;
            }
        }

        foreach ($usersIds as $userId) {
            $usersPartners[$userId] = array_unique($usersPartners[$userId]);
        }

        return $usersPartners;
    }

    public function run(Faker $faker): void
    {
        $usersPartners = $this->getUsersPartners();
        $usersCount = \count($usersPartners);

        $i = 0;
        foreach ($usersPartners as $userId => $userPartners) {
            $i++;
            foreach ($userPartners as $partnerId) {
                $createdAt = $faker->dateTimeBetween('-5 years');
                $updatedAt = $faker->dateTimeBetween($createdAt);
                $updatedPartnerAt = $faker->dateTimeBetween($createdAt);
                $deletedAt = $faker->boolean(10) ? $faker->dateTimeBetween($createdAt) : null;
                $deletedPartnerAt = $faker->boolean(10) ? $faker->dateTimeBetween($createdAt) : null;

                $dialogExists = Dialog::withTrashed()->where([
                    'owner_id' => $userId,
                    'partner_id' => $partnerId,
                ])->exists();

                if ($dialogExists) {
                    continue;
                }

                $dialog = new Dialog([
                    'owner_id' => $userId,
                    'partner_id' => $partnerId,
                    'created_at' => $createdAt,
                    'updated_at' => $updatedAt,
                    'deleted_at' => $deletedAt,
                ]);

                if ($userId === $partnerId) {
                    $partnerDialog = null;
                } else {
                    // create partner's dialog (this is not a rule, but mostly, it is like that)
                    /** @var Dialog $partnerDialog */
                    $partnerDialog = Dialog::withTrashed()->firstOrNew([
                        'owner_id' => $partnerId,
                        'partner_id' => $userId,
                    ], [
                        'created_at' => $createdAt,
                        'updated_at' => $updatedPartnerAt,
                        'deleted_at' => $deletedPartnerAt,
                    ]);
                }

                DB::transaction(function () use ($dialog, $partnerDialog) {
                    $dialog->save();

                    if ($partnerDialog === null) {
                        $dialog->partner_dialog_id = $dialog->id;
                        $dialog->save();
                    } else {
                        $partnerDialog->save();
                        $dialog->partner_dialog_id = $partnerDialog->id;
                        $partnerDialog->partner_dialog_id = $dialog->id;
                        $dialog->save();
                        $partnerDialog->save();
                    }
                });
            }

            echo "Dialogs for $i users of $usersCount created.\n";
        }
    }
}
