<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Models\Dialog;
use App\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class BroadcastingAuthTest extends TestCase
{
    private const string URL = '/broadcasting/auth';
    private const string SOCKET_ID = '1234.5678';
    private const string REVERB_KEY = 'test-key';
    private const string REVERB_SECRET = 'test-secret';

    private User $user;

    private User $partner;

    private Dialog $dialog;

    private Dialog $partnerDialog;

    public function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create(['deleted_at' => null]);
        $this->partner = User::factory()->create(['deleted_at' => null]);
        $this->dialog = Dialog::factory()->create([
            'owner_id' => $this->user->id,
            'partner_id' => $this->partner->id,
            'deleted_at' => null,
        ]);
        $this->partnerDialog = Dialog::factory()->create([
            'owner_id' => $this->partner->id,
            'partner_id' => $this->user->id,
            'partner_dialog_id' => $this->dialog->id,
            'deleted_at' => null,
        ]);
        $this->dialog->partner_dialog_id = $this->partnerDialog->id;
        $this->dialog->save();
    }

    public function tearDown(): void
    {
        Dialog::withTrashed()->whereIn('owner_id', [$this->user->id, $this->partner->id])->forceDelete();
        $this->user->forceDelete();
        $this->partner->forceDelete();

        parent::tearDown();
    }

    public function testGuest(): void
    {
        $this->post(self::URL, $this->data($this->dialog->getChannelName()))
            ->assertUnauthorized()
            ->assertExactJson(['message' => 'Unauthenticated.']);
    }

    public function testDeletedProfile(): void
    {
        $this->user->delete();

        $this->actingAs($this->user)->post(self::URL, $this->data($this->dialog->getChannelName()))
            ->assertForbidden()
            ->assertExactJson(['message' => 'The account is deleted.', 'code' => 'account_deleted']);
    }

    public function testActiveProfile(): void
    {
        $this->actingAs($this->user)->post(self::URL, $this->data($this->dialog->getChannelName()))->assertOk();
    }

    public function testOwnDialogChannel(): void
    {
        $this->useReverb();
        $channel = "private-dialog.{$this->dialog->id}.{$this->partnerDialog->id}";
        $signature = \hash_hmac('sha256', self::SOCKET_ID . ":{$channel}", self::REVERB_SECRET);

        foreach ([$this->user, $this->partner] as $user) {
            $this->flushSession();
            $this->actingAs($user)->post(self::URL, $this->data($this->dialog->getChannelName()))
                ->assertOk()
                ->assertExactJson(['auth' => self::REVERB_KEY . ":{$signature}"]);
        }
    }

    public function testForeignDialogChannel(): void
    {
        $this->useReverb();
        $stranger = User::factory()->create(['deleted_at' => null]);

        try {
            $this->actingAs($stranger)->post(self::URL, $this->data($this->dialog->getChannelName()))
                ->assertForbidden()
                ->assertJsonMissingPath('auth');
        } finally {
            $stranger->forceDelete();
        }
    }

    public function testUnknownDialogChannel(): void
    {
        $this->useReverb();

        $this->actingAs($this->user)->post(self::URL, $this->data('dialog.999999998.999999999'))->assertForbidden();
        $this->actingAs($this->user)->post(self::URL, $this->data("user.{$this->user->id}"))->assertForbidden();
    }

    /**
     * The channel name is typed by the client; anything but two numeric ids is a refusal, not a server error.
     */
    #[DataProvider('malformedChannels')]
    public function testMalformedDialogChannel(string $format): void
    {
        $this->useReverb();

        $this->actingAs($this->user)->post(self::URL, $this->data(\sprintf($format, $this->dialog->id)))
            ->assertForbidden()
            ->assertJsonMissingPath('auth');
    }

    /**
     * @return array<string, array{string}>
     */
    public static function malformedChannels(): array
    {
        return [
            'letters' => ['dialog.abc.def'],
            'own id and letters' => ['dialog.%d.abc'],
            'letters and own id' => ['dialog.abc.%d'],
            'own id with trailing letters' => ['dialog.%1$dabc.%1$d'],
            'own id and a number out of bigint' => ['dialog.%d.99999999999999999999'],
            'own id and an exponent' => ['dialog.%d.1e3'],
            'own id and a negative number' => ['dialog.%d.-1'],
            'own id and a padded number' => ['dialog.%d. 1'],
        ];
    }

    /**
     * phpunit.xml sets the "null" broadcaster, which authorizes everything without calling the channel class.
     * Reverb signs the answer locally, no connection to the server is made.
     */
    private function useReverb(): void
    {
        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb' => [
                'driver' => 'reverb',
                'key' => self::REVERB_KEY,
                'secret' => self::REVERB_SECRET,
                'app_id' => 'test-app',
                'options' => ['host' => 'localhost', 'port' => 8080, 'scheme' => 'http', 'useTLS' => false],
            ],
        ]);

        // the channels have been registered on the "null" broadcaster while the application was booting
        require base_path('routes/channels.php');
    }

    /**
     * @return array<string, string>
     */
    private function data(?string $channel): array
    {
        return ['channel_name' => "private-{$channel}", 'socket_id' => self::SOCKET_ID];
    }
}
