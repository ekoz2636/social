<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Message;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Message>
 */
class MessageFactory extends Factory
{
    protected $model = Message::class;

    public function definition(): array
    {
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
            'deleted_at' => $this->faker->boolean(20) ? $this->faker->dateTimeBetween($createdAt) : null,
        ];
    }
}
