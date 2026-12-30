<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Helpers\User\Avatar;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    private const int PICTURE_TIMEOUT = 10;

    protected $model = User::class;

    public function definition(): array
    {
        $createdAt = $this->faker->dateTimeBetween('-5 years');
        $updatedAt = $this->faker->dateTimeBetween($createdAt);
        $deletedAt = $this->faker->boolean(10) ? $this->faker->dateTimeBetween($updatedAt) : null;

        return [
            'first_name' => $this->faker->firstName,
            'last_name' => $this->faker->lastName,
            'email' => $this->faker->unique()->safeEmail,
            'password' => bcrypt('000000'),
            'avatar' => Avatar::getDefaultAvatar(),
            'date_of_birth' => $this->faker->date(),
            'about' => $this->faker->text,
            'visibility_mode' => rand(0, 2),
            'created_at' => $createdAt,
            'updated_at' => $updatedAt,
            'deleted_at' => $deletedAt,
            'remember_token' => Str::random(10),
        ];
    }

    /**
     * Downloads a random picture, so it needs the network.
     */
    public function withAvatar(): static
    {
        return $this->state(fn(): array => ['avatar' => $this->uploadRandomPicture()]);
    }

    private function uploadRandomPicture(): string
    {
        try {
            $response = Http::timeout(self::PICTURE_TIMEOUT)->get('https://picsum.photos/640/480');
        } catch (ConnectionException) {
            // seeding has to work offline
            return Avatar::getDefaultAvatar();
        }

        if (!$response->ok()) {
            return Avatar::getDefaultAvatar();
        }

        $path = Avatar::getAvatarRelativePath(Str::random(40) . '.jpg');
        if (!Storage::put($path, $response->body())) {
            throw new \RuntimeException('Failed to store the avatar');
        }

        return $path;
    }
}
