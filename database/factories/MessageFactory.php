<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Message;
use App\Models\User;
use App\Utils\Randomize;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Message>
 */
class MessageFactory extends Factory
{
    protected $model = Message::class;

    public function definition(): array
    {
        $randomize = new Randomize();
        /** @var User $owner */
        $owner = User::withTrashed()->firstOrFail();
        /** @var User $partner */
        $partner = User::withTrashed()->firstOrFail();
        $createdAt = $this->faker->dateTimeBetween('-5 years');

        return [
            'owner_id' => $owner->id,
            'partner_id' => $partner->id,
            'text' => $this->faker->text,
            'type' => $this->faker->boolean,
            'created_at' => $createdAt,
            'updated_at' => $this->faker->dateTimeBetween($createdAt),
            'deleted_at' => $randomize->randWithProbability(0.2) ? $this->faker->dateTimeBetween($createdAt) : null,
        ];
    }
}
