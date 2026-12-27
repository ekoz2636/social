<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Dialog;
use App\Models\Message;
use App\Models\User;
use App\Services\Elasticsearch\MessageIndex;
use Elastic\Elasticsearch\Client;
use Elastic\Elasticsearch\Response\Elasticsearch;
use Elastic\Transport\Exception\NoNodeAvailableException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

class MessagesTest extends TestCase
{
    private User $user;

    private MessagesTest $userActing;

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
            'text' => 'Long long text of message (Not so long actually)',
            'deleted_at' => null,
        ]);
        try {
            $this->app->make(MessageIndex::class)->add([$this->message]);
        } catch (NoNodeAvailableException $exception) {
        }

        $this->partnerMessage = Message::factory()->create([
            'dialog_id' => $this->partnerDialog->id,
            'owner_id' => $this->partner->id,
            'partner_id' => $this->user->id,
            'type' => !$this->message->type,
            'text' => $this->message->text,
            'deleted_at' => null,
        ]);
        try {
            $this->app->make(MessageIndex::class)->add([$this->partnerMessage]);
        } catch (NoNodeAvailableException $exception) {
        }
    }

    public function tearDown(): void
    {
        try {
            $this->app->make(MessageIndex::class)->delete([$this->message->id]);
        } catch (NoNodeAvailableException $exception) {
        }
        $this->message->forceDelete();
        try {
            $this->app->make(MessageIndex::class)->delete([$this->partnerMessage->id]);
        } catch (NoNodeAvailableException $exception) {
        }
        $this->partnerMessage->forceDelete();

        $this->dialog->forceDelete();
        $this->partnerDialog->forceDelete();
        $this->user->forceDelete();
        $this->partner->forceDelete();

        parent::tearDown();
    }

    public function testSearchToolConnection(): void
    {
        /** @var Client $client */
        $client = $this->app->make(Client::class);
        $response = $client->ping();
        $this->assertInstanceOf(Elasticsearch::class, $response);
        $this->assertTrue($response->asBool());
    }

    /**
     * @depends testSearchToolConnection
     */
    public function testSearch(): void
    {
        sleep(1); // ES adds messages async so we have to wait a little
        $text = 'long';
        $response = $this->userActing->get(
            "/api/messages/search?dialogId={$this->dialog->id}&text={$text}"
        );
        $response->assertOk();

        $response->assertJsonFragment([
            'id' => $this->message->id,
            'text' => $this->message->text,
        ]);

        $partnerActing = $this->actingAs($this->partner);
        $response = $partnerActing->get(
            "/api/messages/search?dialogId={$this->partnerDialog->id}&text={$text}"
        );
        $response->assertOk();
        $response->assertJsonFragment([
            'id' => $this->partnerMessage->id,
            'text' => $this->partnerMessage->text,
        ]);
    }

    /**
     * The client takes a page shorter than 20 as the last one, so deleted messages must not take places in it.
     *
     * @depends testSearchToolConnection
     */
    public function testSearchPageIsFullAfterIndexIsCreatedWithDeletedMessages(): void
    {
        $attributes = [
            'dialog_id' => $this->dialog->id,
            'owner_id' => $this->user->id,
            'partner_id' => $this->partner->id,
            'text' => 'wombat',
        ];
        $active = Message::factory()->count(20)->create([...$attributes, 'created_at' => now()->subDay(), 'deleted_at' => null]);
        $deleted = Message::factory()->count(5)->create([...$attributes, 'created_at' => now(), 'deleted_at' => now()]);

        try {
            $this->assertSame(0, Artisan::call('elasticsearch:createIndex'));

            $response = $this->userActing->get("/api/messages/search?dialogId={$this->dialog->id}&text=wombat");
            $response->assertOk();
            $this->assertEqualsCanonicalizing($active->pluck('id')->all(), $response->json('data.*.id'));
        } finally {
            $ids = \array_values($active->concat($deleted)->map(static fn(Message $message): int => $message->id)->all());
            DB::table(new Message()->getTable())->whereIn('id', $ids)->delete();
            $this->app->make(MessageIndex::class)->delete($ids);
        }
    }

    /**
     * Elasticsearch rejects such offsets.
     */
    public function testSearchOffsetIsLimited(): void
    {
        $url = "/api/messages/search?dialogId={$this->dialog->id}&text=long&offset=";

        $this->userActing->get($url . '-1')->assertUnprocessable()->assertJsonValidationErrors('offset');
        $this->userActing->get($url . '9981')->assertUnprocessable()->assertJsonValidationErrors('offset');
        $this->userActing->get($url . '9980')->assertOk();
    }

    public function testChunk(): void
    {
        $this->message->delete();
        /** @var Collection<int, Message> $messages */
        $messages = Message::factory()->count(50)->create([
            'dialog_id' => $this->dialog->id,
            'owner_id' => $this->user->id,
            'partner_id' => $this->partner->id,
            'deleted_at' => null,
        ]);
        $messagesChunkIds = $messages->sortByDesc('created_at')->pluck('id')->chunk(20);

        $responseFirstPage = $this->userActing->get(
            "/api/messages/chunk?dialogId={$this->dialog->id}"
        );
        $responseFirstPage->assertOk();
        $latestChunkIds = $messagesChunkIds->firstOrFail()->all();

        /** @var Message $latestMessage */
        $latestMessage = $messages->sortByDesc('created_at')->first();
        $firstPageIds = $responseFirstPage->json('data.*.id');
        $this->assertEquals($firstPageIds, $latestChunkIds);
        $responseFirstPage->assertJsonStructure([
            'data',
            'partner',
            'owner',
        ])->assertJsonFragment([
            'id' => $latestMessage->id,
            'text' => $latestMessage->text,
        ]);

        // second page
        $responseSecondPage = $this->userActing->get(
            "/api/messages/chunk?dialogId={$this->dialog->id}&offset=20"
        );
        $responseSecondPage->assertOk();
        $secondChunkIds = \array_values($messagesChunkIds->skip(1)->firstOrFail()->all());
        $secondPageIds = $responseSecondPage->json('data.*.id');
        $this->assertEquals($secondPageIds, $secondChunkIds);

        DB::table(new Message()->getTable())->whereIn('id', $messages->keyBy('id')->keys()->all())->delete();
    }

    public function testEmptyChunk(): void
    {
        $response = $this->userActing->get("/api/messages/chunk?dialogId={$this->dialog->id}&offset=20");
        $response->assertOk();
        $response->assertJsonPath('data', []);
        $response->assertJsonPath('partner.id', $this->partner->id);
        $response->assertJsonPath('owner.id', $this->user->id);
    }

    public function testChunkOfAnotherUserDialog(): void
    {
        $this->userActing->get("/api/messages/chunk?dialogId={$this->partnerDialog->id}")->assertNotFound();
    }

    public function testChunkOrderIsStableForSameCreatedAt(): void
    {
        $messages = Message::factory()->count(30)->create([
            'dialog_id' => $this->dialog->id,
            'owner_id' => $this->user->id,
            'partner_id' => $this->partner->id,
            'created_at' => now()->addMinute(),
            'deleted_at' => null,
        ]);
        $ids = $messages->pluck('id')->all();

        try {
            $response = $this->userActing->get("/api/messages/chunk?dialogId={$this->dialog->id}");
            $response->assertOk();
            $this->assertEquals(
                \array_slice(\array_reverse($ids), 0, 20),
                $response->json('data.*.id')
            );
        } finally {
            DB::table(new Message()->getTable())->whereIn('id', $ids)->delete();
        }
    }

    /**
     * @depends testSearchToolConnection
     */
    public function testSend(): void
    {
        $text = 'test text send 321';
        $response = $this->userActing->post('/api/messages/send', ['dialogId' => $this->dialog->id, 'text' => $text]);
        $response->assertStatus(Response::HTTP_CREATED);
        $response->assertJsonStructure([
            'data' => [
                'id',
                'type',
                'text',
                'readAt',
            ],
        ]);

        $messageId = $response->json('data.id');
        /** @var Message $message */
        $message = Message::query()->findOrFail($messageId);
        $this->assertEquals($text, $message->text);
        $this->assertEquals(Message::OUTGOING, $message->type);
        $this->assertNull($message->read_at);
        $this->assertEquals($this->dialog->id, $message->dialog_id);
        $this->assertEquals($this->user->id, $message->owner_id);
        $this->assertEquals($this->partner->id, $message->partner_id);

        /**
         * @var Message $partnerMessage
         */
        $partnerMessage = Message::query()
            ->where([
                'owner_id' => $message->partner_id,
                'partner_id' => $message->owner_id,
                'dialog_id' => $this->partnerDialog->id,
            ])->orderByDesc('id')
            ->firstOrFail();
        $this->assertEquals($text, $partnerMessage->text);
        $this->assertEquals(Message::INCOMING, $partnerMessage->type);
        $this->assertNull($partnerMessage->read_at);

        $message->forceDelete();
        $partnerMessage->forceDelete();
    }

    public function testSendFail(): void
    {
        $text = 'test text send 321';
        $responseWrongDialog = $this->userActing->post('/api/messages/send', ['dialogId' => $this->partnerDialog->id, 'text' => $text]);
        $responseWrongDialog->assertForbidden();
        $this->assertInstanceOf(AccessDeniedHttpException::class, $responseWrongDialog->exception);
    }

    /**
     * @depends testSearchToolConnection
     */
    public function testDelete(): void
    {
        $messages = Message::factory()->count(2)->create([
            'dialog_id' => $this->dialog->id,
            'owner_id' => $this->user->id,
            'partner_id' => $this->partner->id,
            'deleted_at' => null,
        ]);
        $messageIds = $messages->keyBy('id')->keys()->all();
        $postIds = [$this->message->id, ...$messageIds];
        $response = $this->userActing->post('/api/messages/delete', ['ids' => $postIds]);
        $response->assertOk();
        $this->message->refresh();
        $this->assertNotNull($this->message->deleted_at);

        DB::table(new Message()->getTable())->whereIn('id', $messageIds)->delete();
    }

    public function testDeleteFail(): void
    {
        $wrongMessageId = [0];
        $wrongMessageIdResponse = $this->userActing->post('/api/messages/delete', ['ids' => $wrongMessageId]);
        $wrongMessageIdResponse->assertNotFound();
        $this->assertInstanceOf(NotFoundHttpException::class, $wrongMessageIdResponse->exception);

        /** @var User $anotherUser */
        $anotherUser = User::factory()->create(['deleted_at' => null]);
        /** @var Dialog $dialog */
        $dialog = Dialog::factory()->create([
            'owner_id' => $anotherUser->id,
            'partner_id' => $this->partner->id,
            'deleted_at' => null,
        ]);

        /**
         * @var Message $message
         */
        $message = Message::factory()->create([
            'dialog_id' => $dialog->id,
            'owner_id' => $anotherUser->id,
            'deleted_at' => null,
        ]);
        $twoDialogsIds = [$this->message->id, $message->id];
        $twoDialogsIdsResponse = $this->userActing->post('/api/messages/delete', ['ids' => $twoDialogsIds]);
        $twoDialogsIdsResponse->assertStatus(Response::HTTP_BAD_REQUEST);
        $this->assertInstanceOf(BadRequestHttpException::class, $twoDialogsIdsResponse->exception);

        $wrongDialogResponse = $this->userActing->post('/api/messages/delete', ['ids' => [$this->partnerMessage->id]]);
        $wrongDialogResponse->assertForbidden();
        $this->assertInstanceOf(AccessDeniedHttpException::class, $wrongDialogResponse->exception);

        $message->forceDelete();
        $dialog->forceDelete();
        $anotherUser->forceDelete();
    }
}
