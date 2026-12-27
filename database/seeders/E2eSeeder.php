<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Helpers\User\Avatar;
use App\Helpers\User\Visibility;
use App\Models\Dialog;
use App\Models\Message;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Data of the Playwright scenarios, the names and texts are repeated in social-frontend/e2e/fixtures.ts.
 * Every scenario changes only the data of its own users.
 */
class E2eSeeder extends Seeder
{
    public const string PASSWORD = 'e2e-password';

    private const int DIALOGS_COUNT = 25;
    private const int MESSAGES_COUNT = 60;

    private string $passwordHash;

    private Carbon $now;

    public function run(): void
    {
        $this->passwordHash = bcrypt(self::PASSWORD);
        $this->now = Carbon::now()->startOfMinute();

        $partners = [];
        for ($i = 1; $i <= self::DIALOGS_COUNT; ++$i) {
            $partners[] = $this->user(\sprintf('partner%02d', $i), 'Partner', \sprintf('Number%02d', $i));
        }

        // reads dialogs and messages, changes nothing
        $reader = $this->user('reader', 'Rita', 'Reader');
        $this->dialogs($reader, $partners);

        // deletes dialogs and messages, searches
        $cleaner = $this->user('cleaner', 'Clark', 'Cleaner');
        $this->dialogs($cleaner, $partners);

        // send messages to each other
        $anna = $this->user('anna', 'Anna', 'Sender');
        $boris = $this->user('boris', 'Boris', 'Receiver');
        $annaDialog = $this->dialog($anna, $boris, 0);
        $borisDialog = $this->dialog($boris, $anna, 0);
        $annaDialog->update(['partner_dialog_id' => $borisDialog->id]);
        $borisDialog->update(['partner_dialog_id' => $annaDialog->id]);
        $this->message($annaDialog, 'Hello, Boris', Message::OUTGOING, 5);
        $this->message($borisDialog, 'Hello, Boris', Message::INCOMING, 5);

        // edits the profile; changes settings and deletes the profile
        $this->user('editor', 'Eve', 'Editor');
        $this->user('settings', 'Sam', 'Settings');

        // are looked at by others
        $this->user('public', 'Paul', 'Public');
        $this->user('private', 'Peter', 'Private', Visibility::VISIBILITY_PRIVATE);
        $this->user('invisible', 'Ivan', 'Invisible', Visibility::VISIBILITY_INVISIBLE);
        $this->user('deleted', 'Dora', 'Deleted')->delete();
    }

    private function user(string $name, string $firstName, string $lastName, int $visibility = Visibility::VISIBILITY_VISIBLE): User
    {
        return User::query()->create([
            'first_name' => $firstName,
            'last_name' => $lastName,
            'email' => "{$name}@e2e.test",
            'password' => $this->passwordHash,
            'avatar' => Avatar::getDefaultAvatar(),
            'date_of_birth' => '1990-05-06',
            'about' => "About {$firstName}",
            'visibility_mode' => $visibility,
        ]);
    }

    /**
     * The first dialog is the latest one and has several pages of messages, the others have one message each.
     *
     * @param list<User> $partners
     */
    private function dialogs(User $owner, array $partners): void
    {
        foreach ($partners as $i => $partner) {
            $dialog = $this->dialog($owner, $partner, $i * 60);
            if ($i > 0) {
                $this->message($dialog, "Last message of {$partner->last_name}", Message::INCOMING, $i * 60);

                continue;
            }

            for ($n = 1; $n <= self::MESSAGES_COUNT; ++$n) {
                $text = $n === 3 ? 'Message 3 with a rare word: xylophone' : "Message {$n}";
                $this->message($dialog, $text, $n % 2 === 0, self::MESSAGES_COUNT - $n);
            }
        }
    }

    private function dialog(User $owner, User $partner, int $minutesAgo): Dialog
    {
        $date = $this->now->copy()->subMinutes($minutesAgo);

        return Dialog::query()->create([
            'owner_id' => $owner->id,
            'partner_id' => $partner->id,
            'created_at' => $date,
            'updated_at' => $date,
        ]);
    }

    private function message(Dialog $dialog, string $text, bool $type, int $minutesAgo): void
    {
        $date = $this->now->copy()->subMinutes($minutesAgo);

        Message::query()->create([
            'dialog_id' => $dialog->id,
            'owner_id' => $dialog->owner_id,
            'partner_id' => $dialog->partner_id,
            'text' => $text,
            'type' => $type,
            'created_at' => $date,
            'updated_at' => $date,
        ]);
    }
}
