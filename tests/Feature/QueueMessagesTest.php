<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Events\MessageSent;
use App\Jobs\MessageAddToIndex;
use App\Jobs\MessagesDeleteFromIndex;
use App\Models\Dialog;
use App\Models\Message;
use App\Models\QueueMessage;
use App\Models\User;
use App\Repositories\QueueMessage\QueueMessageRepositoryInterface;
use App\Services\Elasticsearch\MessageIndex;
use App\Services\QueueMessage\EnqueueService;
use Carbon\Carbon;
use Illuminate\Console\Scheduling\Event as ScheduledEvent;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use PhpAmqpLib\Exception\AMQPConnectionClosedException;
use PhpAmqpLib\Exception\AMQPProtocolChannelException;
use PhpAmqpLib\Exception\AMQPTimeoutException;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * The queue is "sync": a successful publication means that the job has been executed.
 */
class QueueMessagesTest extends TestCase
{
    private const string SEND_URL = '/api/messages/send';
    private const string DELETE_QUEUE = 'messagesDeleteFromIndex';
    private const string ADD_QUEUE = 'messageAddToIndex';
    private const string WORD = 'outbox774412';
    private const int UNKNOWN_ID = 999999999;
    private const string SECOND_CONNECTION = 'second';

    private User $user;

    private User $partner;

    private Dialog $dialog;

    private Dialog $partnerDialog;

    public function setUp(): void
    {
        parent::setUp();

        // the tests count all rows, and an interrupted run may have left some
        QueueMessage::query()->delete();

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

        $this->actingAs($this->user);
    }

    public function tearDown(): void
    {
        $userIds = [$this->user->id, $this->partner->id];
        $messages = Message::withTrashed()->whereIn('owner_id', $userIds)->get();
        $this->app->make(MessageIndex::class)->delete($messages->map(static fn(Message $message): int => $message->id)->all());
        Message::withTrashed()->whereIn('owner_id', $userIds)->forceDelete();
        Dialog::withTrashed()->whereIn('owner_id', $userIds)->forceDelete();
        $this->user->forceDelete();
        $this->partner->forceDelete();
        QueueMessage::query()->delete();

        parent::tearDown();
    }

    public function testSendWritesAndPublishesThreeMessages(): void
    {
        $this->send()->assertCreated();

        $this->assertSame([
            [self::ADD_QUEUE, QueueMessage::SUCCESS, 1],
            [self::ADD_QUEUE, QueueMessage::SUCCESS, 1],
            ['default', QueueMessage::SUCCESS, 1],
        ], $this->rows());
        $this->assertCount(1, $this->search($this->dialog));
        $this->assertCount(1, $this->search($this->partnerDialog));
    }

    public function testDeleteWritesAndPublishesOneMessage(): void
    {
        $message = $this->createMessage();
        $this->app->make(MessageIndex::class)->add([$message->id]);

        $this->post('/api/messages/delete', ['ids' => [$message->id]])->assertOk();

        $this->assertSame([[self::DELETE_QUEUE, QueueMessage::SUCCESS, 1]], $this->rows());
        $this->assertSame([], $this->search($this->dialog));
    }

    public function testMessagesAreNotPublishedBeforeTheCommit(): void
    {
        DB::transaction(function (): void {
            $this->enqueue($this->goodJob());
            $this->assertSame([[self::DELETE_QUEUE, QueueMessage::AVAILABLE, 0]], $this->rows());
        });

        $this->assertSame([[self::DELETE_QUEUE, QueueMessage::SUCCESS, 1]], $this->rows());
    }

    public function testRollbackRemovesMessages(): void
    {
        Queue::fake([MessagesDeleteFromIndex::class]);

        try {
            DB::transaction(function (): void {
                $this->enqueue($this->goodJob());

                throw new \DomainException('Rolled back');
            });
        } catch (\DomainException) {
        }

        $this->assertSame([], $this->rows());
        Queue::assertNotPushed(MessagesDeleteFromIndex::class);

        // the id of the rolled back message does not get in the way of the next one
        $this->enqueue($this->goodJob());
        $this->assertSame([[self::DELETE_QUEUE, QueueMessage::SUCCESS, 1]], $this->rows());
        Queue::assertPushedTimes(MessagesDeleteFromIndex::class, 1);
    }

    /**
     * The data and the queue messages are saved together or not at all.
     */
    public function testSendIsRolledBackIfItsQueueMessageCannotBeWritten(): void
    {
        $inserts = 0;
        DB::connection()->beforeExecuting(static function (string $query) use (&$inserts): void {
            if (\str_starts_with($query, 'insert into "queue_messages"') && ++$inserts === 3) {
                throw new \DomainException('The third message is not written');
            }
        });

        $this->send()->assertInternalServerError();

        $this->assertSame(3, $inserts);
        $this->assertSame([], $this->rows());
        $this->assertSame(0, Message::withTrashed()->whereIn('owner_id', [$this->user->id, $this->partner->id])->count());
        $this->assertSame([], $this->search($this->dialog));
    }

    public function testBrokerIsUnavailable(): void
    {
        $this->travelTo('2026-01-05 12:00:02');
        $this->breakBroker();

        $this->send()->assertCreated()->assertJsonPath('data.text', self::WORD);

        $this->assertSame(2, Message::query()->whereIn('owner_id', [$this->user->id, $this->partner->id])->count());
        // only the message that has discovered the failure loses an attempt
        $this->assertSame([
            [self::ADD_QUEUE, QueueMessage::ATTEMPTED, 1],
            [self::ADD_QUEUE, QueueMessage::AVAILABLE, 0],
            ['default', QueueMessage::AVAILABLE, 0],
        ], $this->rows());
        $this->assertStringStartsWith('PhpAmqpLib\Exception\\', (string) $this->first()->last_error);

        // so does each run of the command
        $this->publish();
        $this->assertSame([
            [self::ADD_QUEUE, QueueMessage::ATTEMPTED, 1],
            [self::ADD_QUEUE, QueueMessage::ATTEMPTED, 1],
            ['default', QueueMessage::AVAILABLE, 0],
        ], $this->rows());

        // the broker is back
        config(['queue.default' => 'sync']);
        $this->travelTo('2026-01-05 12:01:02');
        $this->publish();
        $this->assertSame([
            [self::ADD_QUEUE, QueueMessage::SUCCESS, 2],
            [self::ADD_QUEUE, QueueMessage::SUCCESS, 2],
            ['default', QueueMessage::SUCCESS, 1],
        ], $this->rows());
        $this->assertCount(1, $this->search($this->dialog));
    }

    /**
     * @param \Closure(): \Throwable $exception
     */
    #[DataProvider('publicationErrors')]
    public function testErrorOfOneMessage(\Closure $exception, bool $isNextPublished): void
    {
        $this->failJobs(MessageAddToIndex::class, $exception);

        DB::transaction(function (): void {
            $this->enqueue(new MessageAddToIndex($this->createMessage()), self::ADD_QUEUE);
            $this->enqueue($this->goodJob());
        });

        $this->assertSame([
            [self::ADD_QUEUE, QueueMessage::ATTEMPTED, 1],
            $isNextPublished ? [self::DELETE_QUEUE, QueueMessage::SUCCESS, 1] : [self::DELETE_QUEUE, QueueMessage::AVAILABLE, 0],
        ], $this->rows());
    }

    /**
     * @return array<string, array{\Closure(): \Throwable, bool}>
     */
    public static function publicationErrors(): array
    {
        return [
            'exception of the job' => [static fn(): \Throwable => new \RuntimeException('Failed'), true],
            'channel is closed because of the message' => [static fn(): \Throwable => new AMQPProtocolChannelException(406, 'PRECONDITION_FAILED', [60, 40]), true],
            'timeout' => [static fn(): \Throwable => new AMQPTimeoutException('Timeout'), false],
            'connection is closed' => [static fn(): \Throwable => new AMQPConnectionClosedException('Closed'), false],
        ];
    }

    public function testFailedJobDoesNotReachTheClient(): void
    {
        $this->failJobs(MessageSent::class, static fn(): \Throwable => new \RuntimeException('Broadcast failed'));

        $this->send()->assertCreated();

        $this->assertSame([
            [self::ADD_QUEUE, QueueMessage::SUCCESS, 1],
            [self::ADD_QUEUE, QueueMessage::SUCCESS, 1],
            ['default', QueueMessage::ATTEMPTED, 1],
        ], $this->rows());
        $this->assertSame('RuntimeException: Broadcast failed', QueueMessage::query()->where('queue', 'default')->sole()->last_error);
    }

    /**
     * PostgreSQL rejects such a text, and the error would reach the client.
     */
    public function testErrorTextIsCleaned(): void
    {
        $this->failJobs(MessagesDeleteFromIndex::class, static fn(): \Throwable => new \RuntimeException("a\0b\xFF" . \str_repeat('я', 2000)));

        $this->enqueue($this->goodJob());

        $error = (string) $this->first()->last_error;
        $this->assertStringStartsWith('RuntimeException: ab?я', $error);
        $this->assertSame(1000, \mb_strlen($error));
    }

    public function testPausesAndFailureAfterTheFifthAttempt(): void
    {
        $errors = $this->collectLoggedErrors();
        $this->failJobs(MessagesDeleteFromIndex::class, static fn(): \Throwable => new \RuntimeException('Broken'));

        $this->travelTo('2026-01-05 12:00:02');
        $this->enqueue($this->goodJob());
        $this->assertAttempt(1, '2026-01-05 12:01:00');

        $schedule = [
            // the last second when it is too early, the run that takes the message, the next attempt
            ['2026-01-05 12:00:59', '2026-01-05 12:01:02', '2026-01-05 12:03:00'],
            ['2026-01-05 12:02:59', '2026-01-05 12:03:02', '2026-01-05 12:08:00'],
            ['2026-01-05 12:07:59', '2026-01-05 12:08:02', '2026-01-05 12:38:00'],
        ];
        foreach ($schedule as $index => [$early, $due, $next]) {
            $before = $this->first()->available_at;
            $this->travelTo($early);
            $this->publish();
            $this->assertAttempt($index + 1, $before);

            $this->travelTo($due);
            $this->publish();
            $this->assertAttempt($index + 2, $next);
        }
        $this->assertSame([], $this->outboxErrors($errors));

        $this->travelTo('2026-01-05 12:37:59');
        $this->publish();
        $this->assertAttempt(4, '2026-01-05 12:38:00');

        $this->travelTo('2026-01-05 12:38:02');
        $this->publish();
        $this->assertSame([[self::DELETE_QUEUE, QueueMessage::FAILED, 5]], $this->rows());

        // the context has no body: it contains private messages
        $this->assertSame([[
            'id' => $this->first()->id,
            'queue' => self::DELETE_QUEUE,
            'attempts' => 5,
            'error' => 'RuntimeException: Broken',
        ]], $this->outboxErrors($errors));

        // a failed message is never taken again
        $this->travelTo('2026-01-06 12:38:02');
        $this->publish();
        $this->assertSame([[self::DELETE_QUEUE, QueueMessage::FAILED, 5]], $this->rows());
    }

    #[DataProvider('firstAttempts')]
    public function testPauseIsCountedFromTheNearestMinute(string $attemptedAt, string $availableAt): void
    {
        $this->failJobs(MessagesDeleteFromIndex::class, static fn(): \Throwable => new \RuntimeException('Broken'));
        $this->travelTo("2026-01-05 {$attemptedAt}");

        $this->enqueue($this->goodJob());

        $this->assertAttempt(1, "2026-01-05 {$availableAt}");
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function firstAttempts(): array
    {
        return [
            'start of the minute' => ['12:00:00', '12:01:00'],
            'first half' => ['12:00:29', '12:01:00'],
            'second half' => ['12:00:30', '12:02:00'],
            'end of the minute' => ['12:00:59', '12:02:00'],
        ];
    }

    #[DataProvider('unfinishedStatuses')]
    public function testDuplicateOfUnfinishedMessageIsDropped(string $status): void
    {
        $this->createRow($status, attempts: 1, availableAt: Carbon::now()->addMinutes(5));

        DB::transaction(function (): void {
            $this->enqueue($this->goodJob());
            // the transaction must stay usable: in PostgreSQL a violated index would abort it
            $this->createMessage();
        });

        $this->assertSame([[self::DELETE_QUEUE, $status, 1]], $this->rows());
        $this->assertSame(1, Message::query()->where('owner_id', $this->user->id)->count());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function unfinishedStatuses(): array
    {
        return [
            'available' => [QueueMessage::AVAILABLE],
            'in progress' => [QueueMessage::IN_PROGRESS],
            'attempted' => [QueueMessage::ATTEMPTED],
        ];
    }

    #[DataProvider('finishedStatuses')]
    public function testMessageIsWrittenAgainAfterTheFirstOneIsFinished(string $status): void
    {
        $this->createRow($status, attempts: 5);

        $this->enqueue($this->goodJob());

        $this->assertSame([[self::DELETE_QUEUE, $status, 5], [self::DELETE_QUEUE, QueueMessage::SUCCESS, 1]], $this->rows());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function finishedStatuses(): array
    {
        return [
            'success' => [QueueMessage::SUCCESS],
            'failed' => [QueueMessage::FAILED],
        ];
    }

    public function testSameMessageInAnotherQueueIsNotDuplicate(): void
    {
        $this->createRow(QueueMessage::ATTEMPTED, attempts: 1, availableAt: Carbon::now()->addMinutes(5));

        $this->enqueue($this->goodJob(), 'default');

        $this->assertSame([[self::DELETE_QUEUE, QueueMessage::ATTEMPTED, 1], ['default', QueueMessage::SUCCESS, 1]], $this->rows());
    }

    public function testEqualTextsAreNotDuplicates(): void
    {
        // nothing is finished between the requests, so the index would drop a duplicate
        $this->breakBroker();

        $this->send()->assertCreated();
        $this->send()->assertCreated();

        $this->assertCount(6, $this->rows());
    }

    public function testMessageIsClaimedOnce(): void
    {
        $id = $this->createRow(QueueMessage::AVAILABLE)->id;
        $repository = $this->app->make(QueueMessageRepositoryInterface::class);

        $claimed = $repository->claim($id, 5);

        $this->assertNotNull($claimed);
        $this->assertSame(QueueMessage::IN_PROGRESS, $claimed->status);
        $this->assertSame(1, $claimed->attempts);
        $this->assertNull($repository->claim($id, 5));
        $this->assertSame([[self::DELETE_QUEUE, QueueMessage::IN_PROGRESS, 1]], $this->rows());
    }

    /**
     * Two processes cannot be raced here, so a second connection plays the parallel one
     * right before the statement that takes the message.
     */
    public function testMessageTakenByParallelProcessIsNotClaimed(): void
    {
        $id = $this->createRow(QueueMessage::AVAILABLE)->id;
        $repository = $this->app->make(QueueMessageRepositoryInterface::class);

        // the same database as the default connection, so the guard of TestCase covers it too
        $default = config()->string('database.default');
        config(['database.connections.' . self::SECOND_CONNECTION => config()->array("database.connections.{$default}")]);
        // a claim that locks the row first must fail here, not hang
        DB::connection(self::SECOND_CONNECTION)->statement("set lock_timeout = '1s'");

        $parallel = null;
        DB::connection()->beforeExecuting(static function (string $query) use (&$parallel, $repository, $id): void {
            if (\str_starts_with($query, 'update "queue_messages"')) {
                $parallel ??= DB::usingConnection(self::SECOND_CONNECTION, static fn(): ?QueueMessage => $repository->claim($id, 5));
            }
        });

        try {
            $claimed = $repository->claim($id, 5);
        } finally {
            DB::purge(self::SECOND_CONNECTION);
        }

        $this->assertInstanceOf(QueueMessage::class, $parallel);
        $this->assertNull($claimed, 'Both processes would publish the message.');
        $this->assertSame([[self::DELETE_QUEUE, QueueMessage::IN_PROGRESS, 1]], $this->rows());
    }

    public function testLateProcessDoesNotOverwriteNewerAttempt(): void
    {
        $this->travelTo('2026-01-05 12:00:00');
        $id = $this->createRow(QueueMessage::AVAILABLE)->id;
        $repository = $this->app->make(QueueMessageRepositoryInterface::class);
        $late = $repository->claim($id, 5);
        $this->assertNotNull($late);

        $this->travelTo('2026-01-05 12:05:00');
        $newer = $repository->claim($id, 5);
        $this->assertNotNull($newer);

        $repository->markSuccess($late->id, $late->attempts);
        $repository->markAttempted($late->id, $late->attempts, 'Late', Carbon::now());
        $repository->markFailed($late->id, $late->attempts, 'Late');
        $this->assertSame([[self::DELETE_QUEUE, QueueMessage::IN_PROGRESS, 2]], $this->rows());
        $this->assertNull($this->first()->last_error);

        $repository->markSuccess($newer->id, $newer->attempts);
        $this->assertSame([[self::DELETE_QUEUE, QueueMessage::SUCCESS, 2]], $this->rows());
    }

    public function testInterruptedAttemptIsRepeatedAfterTheLease(): void
    {
        $this->travelTo('2026-01-05 12:00:00');
        $this->createRow(QueueMessage::IN_PROGRESS, attempts: 1, availableAt: Carbon::now()->addMinutes(5));

        $this->travelTo('2026-01-05 12:04:59');
        $this->publish();
        $this->assertSame([[self::DELETE_QUEUE, QueueMessage::IN_PROGRESS, 1]], $this->rows());

        $this->travelTo('2026-01-05 12:05:00');
        $this->publish();
        $this->assertSame([[self::DELETE_QUEUE, QueueMessage::SUCCESS, 2]], $this->rows());
    }

    public function testInterruptedLastAttemptFails(): void
    {
        Queue::fake([MessagesDeleteFromIndex::class]);
        $errors = $this->collectLoggedErrors();
        $this->createRow(QueueMessage::IN_PROGRESS, attempts: 5);

        $this->publish();

        $this->assertSame([[self::DELETE_QUEUE, QueueMessage::FAILED, 5]], $this->rows());
        $this->assertSame('The last attempt was interrupted', $this->first()->last_error);
        $this->assertCount(1, $this->outboxErrors($errors));
        Queue::assertNotPushed(MessagesDeleteFromIndex::class);
    }

    /**
     * The last attempt outlived its lease, and the command of another process has already finished the message.
     */
    public function testFailureIsNotLoggedByTheProcessThatHasLostTheMessage(): void
    {
        $errors = $this->collectLoggedErrors();
        $this->createRow(QueueMessage::ATTEMPTED, attempts: 4);
        $this->failJobs(MessagesDeleteFromIndex::class, static function (): \Throwable {
            QueueMessage::query()->update(['status' => QueueMessage::FAILED, 'last_error' => 'Another process']);

            return new \RuntimeException('Broken');
        });

        $this->publish();

        $this->assertSame([[self::DELETE_QUEUE, QueueMessage::FAILED, 5]], $this->rows());
        $this->assertSame('Another process', $this->first()->last_error);
        $this->assertSame([], $this->outboxErrors($errors));
    }

    public function testRequeue(): void
    {
        $this->createRow(QueueMessage::FAILED, attempts: 5);

        $this->assertSame('Requeued: 1, still failed: 0.', $this->requeue());
        $this->assertSame([[self::DELETE_QUEUE, QueueMessage::AVAILABLE, 0]], $this->rows());

        $this->publish();
        $this->assertSame([[self::DELETE_QUEUE, QueueMessage::SUCCESS, 1]], $this->rows());
    }

    public function testRequeueSkipsMessageWithWaitingDuplicate(): void
    {
        $this->createRow(QueueMessage::FAILED, attempts: 5);
        $this->createRow(QueueMessage::ATTEMPTED, attempts: 2);
        $this->createRow(QueueMessage::SUCCESS, attempts: 1);

        $this->assertSame('Requeued: 0, still failed: 1.', $this->requeue());

        $this->assertSame([
            [self::DELETE_QUEUE, QueueMessage::FAILED, 5],
            [self::DELETE_QUEUE, QueueMessage::ATTEMPTED, 2],
            [self::DELETE_QUEUE, QueueMessage::SUCCESS, 1],
        ], $this->rows());
    }

    public function testRequeueReturnsOneOfEqualMessages(): void
    {
        $this->createRow(QueueMessage::FAILED, attempts: 5);
        $this->createRow(QueueMessage::FAILED, attempts: 5);

        $this->assertSame('Requeued: 1, still failed: 1.', $this->requeue());

        $this->assertSame([
            [self::DELETE_QUEUE, QueueMessage::AVAILABLE, 0],
            [self::DELETE_QUEUE, QueueMessage::FAILED, 5],
        ], $this->rows());
    }

    public function testOldFinishedMessagesArePruned(): void
    {
        $old = Carbon::now()->subDays(31);
        $recent = Carbon::now()->subDays(29);
        foreach ([QueueMessage::SUCCESS, QueueMessage::FAILED] as $status) {
            $this->createRow($status, updatedAt: $old);
            $this->createRow($status, updatedAt: $recent);
        }
        foreach (QueueMessage::UNFINISHED as $index => $status) {
            $this->createRow($status, updatedAt: $old, job: new MessagesDeleteFromIndex([$index]));
        }

        $this->assertSame(0, Artisan::call('model:prune', ['--model' => [QueueMessage::class]]));

        $this->assertSame(
            [QueueMessage::SUCCESS, QueueMessage::FAILED, ...QueueMessage::UNFINISHED],
            \array_column($this->rows(), 1)
        );
        $this->assertSame(0, QueueMessage::query()
            ->whereIn('status', [QueueMessage::SUCCESS, QueueMessage::FAILED])
            ->where('updated_at', '<', $recent->copy()->subDay())
            ->count());
    }

    #[DataProvider('unreadableBodies')]
    public function testUnreadableBodyDoesNotStopTheNextMessage(string $body): void
    {
        $this->createRow(QueueMessage::AVAILABLE, body: $body);
        $this->createRow(QueueMessage::AVAILABLE);

        $this->publish();

        $this->assertSame([
            [self::DELETE_QUEUE, QueueMessage::ATTEMPTED, 1],
            [self::DELETE_QUEUE, QueueMessage::SUCCESS, 1],
        ], $this->rows());
        $this->assertNotNull($this->first()->last_error);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function unreadableBodies(): array
    {
        return [
            'not base64' => ['!!!'],
            'not serialized' => [\base64_encode('text')],
            'not a job' => [\base64_encode(\serialize(new \ArrayObject()))],
            'class of the job has been renamed' => [\base64_encode('O:19:"App\Jobs\RenamedJob":0:{}')],
        ];
    }

    public function testMessageWithoutModelIsAttempted(): void
    {
        $message = $this->createMessage();
        $job = new MessageAddToIndex($message);
        $message->forceDelete();

        $this->enqueue($job, self::ADD_QUEUE);

        $this->assertSame([[self::ADD_QUEUE, QueueMessage::ATTEMPTED, 1]], $this->rows());
        $this->assertStringContainsString('ModelNotFoundException', (string) $this->first()->last_error);
    }

    public function testNothingToPublishDoesNotNeedTheBroker(): void
    {
        $this->breakBroker();

        $this->publish();

        $this->assertSame([], $this->rows());
    }

    public function testSchedule(): void
    {
        $expressions = [];
        foreach ($this->app->make(Schedule::class)->events() as $event) {
            $this->assertInstanceOf(ScheduledEvent::class, $event);
            $expressions[(string) $event->command] = $event->expression;
        }

        $this->assertSame(['* * * * *'], $this->expressionsOf('queueMessages:publish', $expressions));
        $this->assertSame(['0 0 * * *'], $this->expressionsOf('model:prune', $expressions));
        $this->assertStringContainsString('QueueMessage', \implode(' ', \array_keys($expressions)));
    }

    /**
     * The pause signal is read from the cache before anything is run: without Redis the scheduler would stop.
     */
    public function testScheduleDoesNotDependOnTheCache(): void
    {
        // the property is static, another test may have changed it
        Schedule::$pausable = true;

        $this->app->make(Schedule::class);

        $this->assertFalse(Schedule::$pausable);
    }

    public function testDeletedMessageIsNotAddedToTheIndex(): void
    {
        $kept = $this->createMessage();
        $deleted = $this->createMessage();
        // the job is written before the message is deleted and is executed after it
        DB::transaction(function () use ($kept, $deleted): void {
            $this->enqueue(new MessageAddToIndex($kept), self::ADD_QUEUE);
            $this->enqueue(new MessageAddToIndex($deleted), self::ADD_QUEUE);
            $deleted->delete();
        });

        $this->assertSame([
            [self::ADD_QUEUE, QueueMessage::SUCCESS, 1],
            [self::ADD_QUEUE, QueueMessage::SUCCESS, 1],
        ], $this->rows());
        $this->assertSame([$kept->id], $this->search($this->dialog));
    }

    /**
     * @return TestResponse<Response>
     */
    private function send(): TestResponse
    {
        return $this->post(self::SEND_URL, ['dialogId' => $this->dialog->id, 'text' => self::WORD]);
    }

    private function enqueue(ShouldQueue $job, string $queue = self::DELETE_QUEUE): void
    {
        $this->app->make(EnqueueService::class)->enqueue($job, $queue);
    }

    private function publish(): void
    {
        $this->assertSame(0, Artisan::call('queueMessages:publish'));
    }

    private function requeue(): string
    {
        $this->assertSame(0, Artisan::call('queueMessages:requeue'));

        return \trim(Artisan::output());
    }

    /**
     * Deletes from the index an id that is not there, so it can be executed any number of times.
     */
    private function goodJob(): MessagesDeleteFromIndex
    {
        return new MessagesDeleteFromIndex([self::UNKNOWN_ID]);
    }

    /**
     * Nothing listens on the port: a real refusal, and the working RabbitMQ is not touched.
     */
    private function breakBroker(): void
    {
        config([
            'queue.default' => 'rabbitmq',
            'queue.connections.rabbitmq.hosts' => [
                ['host' => '127.0.0.1', 'port' => 1, 'user' => 'guest', 'password' => 'guest', 'vhost' => '/'],
            ],
        ]);
    }

    /**
     * Selected by the name: "sync" does not tell the job its queue.
     *
     * @param class-string            $name      class of the job or of the broadcast event
     * @param \Closure(): \Throwable $exception
     */
    private function failJobs(string $name, \Closure $exception): void
    {
        Event::listen(JobProcessing::class, static function (JobProcessing $event) use ($name, $exception): void {
            if ($event->job->resolveName() === $name) {
                throw $exception();
            }
        });
    }

    /**
     * @return \ArrayObject<int, MessageLogged>
     */
    private function collectLoggedErrors(): \ArrayObject
    {
        /** @var \ArrayObject<int, MessageLogged> $errors */
        $errors = new \ArrayObject();
        Event::listen(MessageLogged::class, static function (MessageLogged $event) use ($errors): void {
            if ($event->level === 'error') {
                $errors->append($event);
            }
        });

        return $errors;
    }

    /**
     * The jobs log their failures too, those are not counted.
     *
     * @param \ArrayObject<int, MessageLogged> $errors
     *
     * @return list<array<mixed>>
     */
    private function outboxErrors(\ArrayObject $errors): array
    {
        $contexts = [];
        foreach ($errors as $error) {
            if ($error->message === 'Queue message has failed') {
                $contexts[] = $error->context;
            }
        }

        return $contexts;
    }

    private function createMessage(): Message
    {
        return Message::factory()->create([
            'dialog_id' => $this->dialog->id,
            'owner_id' => $this->user->id,
            'partner_id' => $this->partner->id,
            'text' => self::WORD,
            'deleted_at' => null,
        ]);
    }

    /**
     * A row as if it had been left by earlier attempts; by default it is already due.
     */
    private function createRow(
        string $status,
        int $attempts = 0,
        ?Carbon $availableAt = null,
        ?Carbon $updatedAt = null,
        ?ShouldQueue $job = null,
        ?string $body = null,
    ): QueueMessage {
        $serialized = \serialize($job ?? $this->goodJob());
        $updatedAt ??= Carbon::now();

        return QueueMessage::query()->create([
            'queue' => self::DELETE_QUEUE,
            'body' => $body ?? \base64_encode($serialized),
            'body_hash' => \hash('sha256', $body ?? $serialized),
            'status' => $status,
            'attempts' => $attempts,
            'available_at' => ($availableAt ?? Carbon::now())->format('Y-m-d H:i:s'),
            'created_at' => $updatedAt->format('Y-m-d H:i:s'),
            'updated_at' => $updatedAt->format('Y-m-d H:i:s'),
        ]);
    }

    private function first(): QueueMessage
    {
        return QueueMessage::query()->orderBy('id')->firstOrFail();
    }

    private function assertAttempt(int $attempts, string $availableAt): void
    {
        $this->assertSame([[self::DELETE_QUEUE, QueueMessage::ATTEMPTED, $attempts]], $this->rows());
        $this->assertSame($availableAt, $this->first()->available_at);
    }

    /**
     * @return list<array{string, string, int}> queue, status and attempts in the order of sending
     */
    private function rows(): array
    {
        $rows = [];
        foreach (QueueMessage::query()->orderBy('id')->get() as $message) {
            $rows[] = [$message->queue, $message->status, $message->attempts];
        }

        return $rows;
    }

    /**
     * @return int[]
     */
    private function search(Dialog $dialog): array
    {
        $index = $this->app->make(MessageIndex::class);
        $index->refresh();

        return $index->search(self::WORD, $dialog->id, 0, 10);
    }

    /**
     * @param array<string, string> $expressions
     *
     * @return list<string>
     */
    private function expressionsOf(string $command, array $expressions): array
    {
        return \array_values(\array_filter(
            $expressions,
            static fn(string $key): bool => \str_contains($key, $command),
            ARRAY_FILTER_USE_KEY
        ));
    }
}
