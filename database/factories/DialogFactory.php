<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Dialog;
use App\Models\User;
use App\Utils\Randomize;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Dialog>
 */
class DialogFactory extends Factory
{
    protected $model = Dialog::class;

    public function definition(): array
    {
        $randomize = new Randomize();
        $users = User::withTrashed()->limit(50)->pluck('id')->toArray();
        $usersCount = \count($users);
        if ($usersCount < 2) {
            throw new \Exception('Not enough users to generate dialog');
        }

        $ownerId = $partnerId = $users[\rand(0, $usersCount - 1)];
        while ($partnerId === $ownerId) {
            $partnerId = $users[\rand(0, $usersCount - 1)];
        }

        $createdAt = $this->faker->dateTimeBetween('-5 years');

        return [
            'owner_id' => $ownerId,
            'partner_id' => $partnerId,
            'partner_dialog_id' => null,
            'created_at' => $createdAt,
            'updated_at' => $this->faker->dateTimeBetween($createdAt),
            'deleted_at' => $randomize->randWithProbability(0.1) ? $this->faker->dateTimeBetween($createdAt) : null,
        ];
    }
}
