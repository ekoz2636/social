<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Helpers\User\Avatar;
use App\Models\User;
use App\Utils\Faker\Provider\PicsumImage;
use App\Utils\Randomize;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected $model = User::class;

    public function definition(): array
    {
        $randomize = new Randomize();
        $createdAt = $this->faker->dateTimeBetween('-5 years');
        $updatedAt = $this->faker->dateTimeBetween($createdAt);
        $deletedAt = $randomize->randWithProbability(0.1) ? $this->faker->dateTimeBetween($updatedAt) : null;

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
        $image = PicsumImage::image(null, 640, 480);
        if (!\is_string($image)) {
            return Avatar::getDefaultAvatar();
        }

        $path = Storage::putFile(Avatar::getAvatarRelativePath(), $image);
        \unlink($image);
        if ($path === false) {
            throw new \RuntimeException('Failed to store the avatar');
        }

        return $path;
    }
}
