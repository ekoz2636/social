<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Dialog;
use App\Models\Message;
use App\Models\User;
use Tests\TestCase;

class DialogsTest extends TestCase
{
    private User $user;

    private DialogsTest $userActing;

    private User $partner;

    private Dialog $dialog;

    private Dialog $partnerDialog;

    private Message $message;

    private Message $partnerMessage;

    public function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create(['deleted_at' => null]);
        $this->userActing = $this->actingAs($this->user);
        $this->partner = User::factory()->create([
            'deleted_at' => null,
        ]);

        $this->dialog = Dialog::factory()->create([
            'owner_id' => $this->user->id,
            'partner_id' => $this->partner->id,
            'deleted_at' => null,
        ]);
        $this->partnerDialog = Dialog::factory()->create([
            'owner_id' => $this->partner->id,
            'partner_id' => $this->user->id,
            'deleted_at' => null,
        ]);
        $this->dialog->partner_dialog_id = $this->partnerDialog->id;
        $this->partnerDialog->partner_dialog_id = $this->dialog->id;
        $this->dialog->save();
        $this->partnerDialog->save();

        $this->message = Message::factory()->create([
            'dialog_id' => $this->dialog->id,
            'owner_id' => $this->user->id,
            'partner_id' => $this->partner->id,
            'deleted_at' => null,
        ]);

        $this->partnerMessage = Message::factory()->create([
            'dialog_id' => $this->partnerDialog->id,
            'owner_id' => $this->partner->id,
            'partner_id' => $this->user->id,
            'type' => !$this->message->type,
            'text' => $this->message->text,
            'deleted_at' => null,
        ]);
    }

    public function tearDown(): void
    {
        $this->message->forceDelete();
        $this->partnerMessage->forceDelete();
        $this->dialog->forceDelete();
        $this->partnerDialog->forceDelete();
        $this->user->forceDelete();
        $this->partner->forceDelete();

        parent::tearDown();
    }

    public function testList(): void
    {
        $response = $this->userActing->get('/dialogs');
        $response->assertOk();
        $response->assertViewIs('dialog.list');

    }

    public function testView(): void
    {
        $response = $this->userActing->get('/dialog?id=' . $this->dialog->id);
        $response->assertOk();
        $response->assertViewIs('dialog.view');
    }

    public function testViewNonNumericId(): void
    {
        $this->userActing->get('/dialog?id=abc')->assertNotFound();
    }

    public function testChunk(): void
    {
        $response = $this->userActing->get('/api/dialogs/chunk');
        $response->assertOk();
        $response->assertJsonStructure([
            'data' => [[
                'id',
                'deletedAt',
                'updatedAt',
                'partner' => [
                    'id',
                    'firstName',
                    'lastName',
                    'avatar',
                    'visibilityMode',
                ],
                'message' => [
                    'id',
                    'type',
                    'text',
                    'readAt',
                    'createdAt',
                    'updatedAt',
                ],
            ]],
            'owner' => [
                'firstName',
                'lastName',
                'dayOfBirth',
                'monthOfBirth',
                'yearOfBirth',
                'about',
                'avatar',
                'email',
                'visibilityMode',
            ],
        ]);
        $response->assertJson([
            'data' => [[
                'id' => $this->dialog->id,
            ]],
        ]);
    }

    /**
     * @depends testChunk
     */
    public function testChunkOffset(): void
    {
        /** @var User $secondPartner */
        $secondPartner = User::factory()->create([
            'deleted_at' => null,
        ]);

        /** @var Dialog $secondDialog */
        $secondDialog = Dialog::factory()->create([
            'owner_id' => $this->user->id,
            'partner_id' => $secondPartner->id,
            'deleted_at' => null,
        ]);
        /** @var Dialog $secondPartnerDialog */
        $secondPartnerDialog = Dialog::factory()->create([
            'owner_id' => $secondPartner->id,
            'partner_id' => $this->user->id,
            'deleted_at' => null,
        ]);
        $secondDialog->partner_dialog_id = $secondPartnerDialog->id;
        $secondPartnerDialog->partner_dialog_id = $secondDialog->id;

        /** @var Message $secondMessage */
        $secondMessage = Message::factory()->create([
            'dialog_id' => $secondDialog->id,
            'owner_id' => $this->user->id,
            'partner_id' => $secondPartner->id,
            'deleted_at' => null,
        ]);

        $response = $this->userActing->get('/api/dialogs/chunk?offset=1');
        $response->assertOk();
        $response->assertJson([
            'data' => [[
                'id' => $secondDialog->id,
            ]],
        ]);

        $secondMessage->forceDelete();
        $secondDialog->forceDelete();
        $secondPartnerDialog->forceDelete();
        $secondPartner->forceDelete();
    }

    public function testEmptyChunk(): void
    {
        $response = $this->userActing->get('/api/dialogs/chunk?offset=20');
        $response->assertOk();
        $response->assertJsonPath('data', []);
        $response->assertJsonPath('owner.firstName', $this->user->first_name);
    }

    public function testDialogDelete(): void
    {
        $response = $this->userActing->post('/api/dialogs/delete', ['id' => $this->dialog->id]);
        $response->assertOk();
        $this->dialog->refresh();
        $this->assertNotNull($this->dialog->deleted_at);
    }

    public function testDialogRestore(): void
    {
        $this->dialog->delete();
        $response = $this->userActing->post('/api/dialogs/restore', ['id' => $this->dialog->id]);
        $response->assertOk();
        $this->dialog->refresh();
        $this->assertNull($this->dialog->deleted_at);
    }
}
