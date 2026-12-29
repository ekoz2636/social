# План: queue-messages-outbox

Дата: 2026-12-28. Фаза ARCHITECTURE пайплайна new-code. Вход: `queue-messages-outbox-spec.md` (решения раздела 12 соблюдены).

Версии: Laravel 13.49.0, laravel-queue-rabbitmq 15.0.2, php-amqplib 3.8.0. Сокращения: `FW` = `vendor/laravel/framework/src/Illuminate`, `RMQ` = `vendor/vladimir-yuldashev/laravel-queue-rabbitmq/src`, `AMQP` = `vendor/php-amqplib/php-amqplib/PhpAmqpLib`.

Проверено запуском в контейнере `app`: временная таблица в `social_test` с откатом, сериализация в памяти, соединение с закрытым портом. Рабочая база, очереди и контейнеры не менялись. Подтверждения брокера проверены только по исходникам: для запуска пришлось бы создать очередь в рабочем RabbitMQ.

## 1. Цель и границы

Все три сообщения (`MessageAddToIndex`, `MessagesDeleteFromIndex`, `MessageSent`) пишутся в таблицу `queue_messages` в той же транзакции, что и данные. Первая попытка публикации идёт сразу после COMMIT, остальные делает команда раз в минуту.

HTTP-контракт, тело `MessageSent`, список очередей и `../social-frontend` не меняются.

## 2. Повторное использование

- Репозиторий с интерфейсом: по образцу `app/Repositories/Message/`. Команда: по образцу `Elasticsearch/CreateIndex.php`. Сервис compose: по образцу `queue`.
- Очистка старых строк: готовая команда Laravel `model:prune` с трейтом `MassPrunable`, свою не пишем.
- Payload для брокера собирает сам драйвер в `push()`, свою сборку не пишем.
- Аналогов outbox нет. Искал `outbox`, `queue_messages`, `pushRaw`, `afterCommit`, `schedule` по `app`, `config`, `routes`, `tests`.

## 3. Как это работает

```
контроллер: DB::transaction
  ├─ данные + EnqueueService::enqueue() × 3 → INSERT … ON CONFLICT DO NOTHING (available, attempts = 0)
  └─ COMMIT
       └─ DB::afterCommit → PublishService::publish([id, id, id]) ─┐
крон, каждую минуту: queueMessages:publish → publish(созревшие id) ─┤
                                                                   ▼
             claim(id) → BrokerQueue::push() → подтверждение → success | attempted | failed
```

### 3.1. Захват строки

И запрос, и крон вызывают один метод `PublishService::publish(array $ids)`. Строки он берёт по одной, одним условным UPDATE:

```sql
UPDATE queue_messages
SET attempts = attempts + 1, status = 'in_progress', available_at = :now + 5 минут, updated_at = :now
WHERE id = :id AND status IN ('available', 'in_progress', 'attempted') AND available_at <= :now
```

Изменена одна строка: она наша. Ноль строк: её взял другой процесс, пропускаем. При гонке второй UPDATE ждёт первого, заново проверяет условие и не находит строку, потому что `available_at` уже в будущем.

**`available_at` означает «когда строку можно брать».** Для `in_progress` это срок аренды. Если процесс упал, через 5 минут строка сама становится доступной и следующий захват прибавляет попытку. Отдельное поле времени захвата и отдельный перевод зависших строк не нужны.

**Отличие от спецификации (п. 6.5):** там `FOR UPDATE SKIP LOCKED` пачкой. Условный UPDATE даёт ту же гарантию без транзакции, а строка находится в `in_progress` только пока её публикуют. Кроме того, `MessageSendLockTest` считает запросы `for update`, лишний его сломал бы.

Все завершающие UPDATE проверяют `status` и `attempts` захваченной строки. Опоздавший процесс не перезапишет результат нового.

### 3.2. Статусы, попытки и паузы

Попытка после COMMIT — первая из пяти.

| Событие | Статус | attempts | Когда следующая |
|---|---|---|---|
| Записана | `available` | 0 | сразу |
| Захвачена | `in_progress` | +1 | аренда 5 минут |
| Брокер подтвердил | `success` | как есть | нет |
| Неудача 1 / 2 / 3 / 4 | `attempted` | 1 / 2 / 3 / 4 | через 1 / 2 / 5 / 30 минут |
| Неудача 5 | `failed` + `Log::error` | 5 | нет |

Время следующей попытки: `Carbon::now()->roundMinute()->addMinutes($pause)`, то есть от **ближайшей** минуты.

- Попытка крона в 12:00:02 даёт 12:01:00, запуск в 12:01 её возьмёт. Паузы между запусками крона точные.
- Первая попытка идёт из запроса в произвольную секунду, поэтому первая пауза составит от 30 до 90 секунд. Точнее при кроне раз в минуту нельзя.
- **Отличие от спецификации (п. 6.7):** там отсчёт от начала минуты. Для попытки из запроса в 12:00:59 это дало бы повтор через секунду. Отсчёт от точного времени давал бы до двух минут.

Время везде берётся из приложения (`Carbon::now()`), не из `now()` базы: иначе тесты не смогут его подменять.

### 3.3. Ошибка публикации и try/catch

**Нужно исключение из правила «в `app/` нет try/catch»: ровно одно место, `PublishService::publish()`, вокруг отправки одной строки.** Без него исключение колбэка после COMMIT уходит клиенту как 500 и обрывает остальные колбэки (`FW/Database/Concerns/ManagesTransactions.php`, `transaction()`). `rescue()` не подходит: текст ошибки нужен для `last_error`, а тип — для решения ниже.

| Ошибка | Что с этой строкой | Что с остальными |
|---|---|---|
| Относится к строке: тело не читается, модели нет, брокер отказал (nack, return), канал закрыт из-за сообщения, исключение задания на `sync` | попытка засчитана | цикл продолжается |
| Брокер недоступен: соединение, таймаут, блокировка | попытка засчитана | цикл прекращается; остальные **не тронуты**, попытка у них не тратится, их возьмёт следующий запуск крона |

Условие второй строки: `$e instanceof AMQPExceptionInterface && !$e instanceof AMQPProtocolChannelException`. Проверять только `AMQPRuntimeException` нельзя: `AMQPIOException` (отказ соединения) и `AMQPTimeoutException` его не наследуют.

Почему остальные строки не тратят попытку: никто не пробовал их отправить, а таймаут ждём один раз, а не три. **Следствие для пользователя:** при простое брокера в `failed` за 38 минут попадёт не всё накопленное, а только строки, которыми проверяли связь (одна за запуск). Остальные уйдут в первую минуту после восстановления. См. вопрос 1.

Ошибка **базы** после COMMIT (захват или отметка) по-прежнему даст 500. Строка при этом цела, её возьмёт крон.

### 3.4. Без транзакции и в тестах

- Транзакции нет: `DB::afterCommit()` вызывает колбэк немедленно (`FW/Database/DatabaseTransactionsManager.php`, `addCallback()`). Строка записана и сразу публикуется.
- Откат: строка исчезает вместе с данными, колбэк не вызывается. Id остаётся в памяти `EnqueueService` до следующего COMMIT, но захват ничего не найдёт.
- Тесты не оборачиваются в транзакцию (`DatabaseTransactions` в проекте не используется), поэтому колбэки срабатывают как в работе.

### 3.5. Драйвер `sync` (тесты и app-e2e)

`BrokerQueue` вызывает `Queue::connection()->push($job, '', $queue)`. На `sync` это выполняет задание в том же процессе (`FW/Queue/SyncQueue.php`, `executeJob()`). `pushRaw()` там пустой, его не используем.

Исключение задания: `sync` вызывает `failed()` задания и бросает исключение дальше, его ловит `publish()`. Строка получает `attempted`, `attempts = 1`, ответ остаётся 201. **Это меняет поведение тестов и e2e:** раньше ошибка индексации давала 500, теперь она видна только в `last_error` и в логе. В e2e нет планировщика, такая строка там останется в `attempted`.

`success` на `sync` означает «задание выполнено».

### 3.6. Подтверждения брокера

Порядок вызовов в `BrokerQueue::push()` для `RabbitMQQueue`:

1. `$channel = $connection->getChannel()`. Если `!$channel->is_open() || !$connection->getConnection()->isConnected()`, то `getChannel(true)`.
2. Для нового канала один раз: `set_nack_handler()`, `set_return_listener()`, `confirm_select()`.
3. `$connection->push($job, '', $queue)`.
4. `$channel->wait_for_pending_acks_returns($confirmTimeout)`, 3 секунды.
5. Если сработал обработчик nack или return, бросить `\RuntimeException`.

Ловушки, каждая проверена по исходникам:

- **`confirm_select()` дважды на одном канале ломает счёт.** Клиент сбрасывает номер на 1, сервер продолжает свой, и приходит «unknown delivery_tag» (`AMQP/Channel/AMQPChannel.php`, `confirm_select()`). Поэтому `BrokerQueue` — singleton и помнит канал.
- **nack без обработчика выглядит успехом:** сообщение просто убирается из ожидающих (`internal_ack_handler()`).
- **Сообщение в несуществующую очередь тоже подтверждается:** драйвер публикует с `mandatory`, брокер шлёт `basic.return`, затем `ack`. Без слушателя return теряется молча.
- **`getChannel(true)` на живом канале нельзя:** если это воркер с заданием в работе, его `ack` уйдёт в чужой канал. На мёртвом канале безопасно: его задания брокер уже вернул в очередь.
- `reconnect()` у драйвера protected. Закрытый канал сам не восстанавливается, `getChannel()` возвращает его же.

**Общий канал.** В запросе и в кроне других публикаций нет. Воркер сейчас ничего не ставит в таблицу, его канал остаётся обычным, `release()` работает как раньше. Если задание когда-нибудь вызовет `enqueue()`, канал воркера перейдёт в режим подтверждений. Подтверждения его `release()` будут копиться до следующего `push()`; это не ошибка, но лишняя память.

**Таймауты.** Соединение — 3 с (по умолчанию). Ответы на открытие канала, объявление очереди и `confirm_select` сейчас ждут **бесконечно** (`channel_rpc_timeout = 0`): зависший брокер подвесит запрос. Добавляем `'channel_rpc_timeout' => 3.0`; больше нельзя, он не должен превышать таймаут чтения (`AMQPStreamConnection::__construct()`). Настройка действует и на воркер: если брокер не отвечает дольше 3 с, воркер запишет ошибку и продолжит опрос, а не зависнет.

Таймаут подтверждения может означать, что брокер сообщение всё же принял. Тогда будет дубль; потребители к этому готовы (R4 спецификации).

### 3.7. Что хранится в `body`

- `base64_encode(serialize($job))`. В сериализованной команде есть байты NUL (60 у `MessageSent`), тип `text` их не примет.
- Хеш: `hash('sha256', serialize($job))`, от строки до base64. Две сборки одного `MessageSent` совпали побайтно.
- Задание создаётся через `new`, без `dispatch()`: иначе `ShouldBeUnique` добавит случайный `uniqueLockOwner` и хеш всегда будет разным.
- Полный JSON-payload не храним: в нём случайные `uuid`, `id` и время. Драйвер собирает его при публикации из восстановленного задания, поэтому `tries = 5`, `backoff = 5` и формат для воркера те же, что сейчас. Воркер разницы не увидит.
- `MessageSent` заворачивается в `Illuminate\Broadcasting\BroadcastEvent`, как это делает `event()` (`FW/Broadcasting/BroadcastManager.php`, `queue()`). `tries` там `null`, действует `--tries=3` воркера, как сейчас.
- Очередь `MessageSent` — явно `default`: именно её читает `--queue` в compose.

При публикации `MessageAddToIndex` модель читается из базы. Драйвер RabbitMQ делает это и сейчас (`RMQ/Queue/RabbitMQQueue.php`, `createMessage()` вызывает `unserialize`). Если строки сообщения физически нет, попытка неудачна.

### 3.8. Частичный индекс и ON CONFLICT

Blueprint частичный индекс не умеет: `compileUnique()` в `PostgresGrammar` условия не принимает. Нужен `DB::statement`.

Вставка: `insertOrIgnoreReturning($values, ['id'])`. **Третий аргумент `$uniqueBy` не передавать:** с колонками, но без условия WHERE PostgreSQL не сопоставит частичный индекс и вернёт ошибку. Без него получается `ON CONFLICT DO NOTHING`, который работает. Проверено: повтор при `available` вернул пусто, после `success` вставка прошла.

Тот же индекс обслуживает выборку крона: на 20 000 завершённых строк план показал Index Scan по нему. Второй индекс не нужен.

### 3.9. Возврат `failed`

`queueMessages:requeue` проходит по `failed` от старых к новым. Если такое же сообщение уже ждёт отправки, строка пропускается, иначе UPDATE нарушил бы индекс. Остальные получают `available`, `attempts = 0`, `available_at = now`. Публикует их ближайший запуск крона.

Между проверкой и UPDATE возможна гонка. Тогда команда упадёт с ошибкой уникальности; уже возвращённые строки сохранятся, повторный запуск безопасен. Ради ручной команды ещё один try/catch не вводим.

### 3.10. Зависшие строки

| Состояние | Что делает крон |
|---|---|
| `in_progress`, аренда истекла, попыток меньше 5 | обычный захват, попыток +1 |
| `in_progress`, аренда истекла, попыток 5 | `failed` + `Log::error`, без отправки |

Второй случай обрабатывает `PublishService::failExhausted()` в начале команды. Условие выборки: незавершённый статус, `available_at <= now`, `attempts >= max_attempts`. Оно же закроет строки, если лимит в конфиге уменьшат.

### 3.11. R5: добавление в индекс после удаления

**Решение: пропускать удалённые.** В начале `MessageAddToIndex::handle()`:

```php
// a retried job may run after the message has been deleted and removed from the index
if ($this->message->trashed()) {
    return;
}
```

Модель восстанавливается из базы без `SoftDeletingScope`, поэтому `deleted_at` свежий. С командой возврата добавление может прийти и через 30 дней; без проверки удалённые сообщения занимали бы места на странице поиска, а клиент считает неполную страницу последней. Спецификация относит логику заданий к «не входит», но R5 оставляет решение этой фазе. Остаётся окно в миллисекунды между чтением модели и записью в индекс, оно есть и сейчас.

## 4. Изменения по слоям (порядок работ)

| # | Слой | Файл | | Что |
|---|---|---|---|---|
| 1 | Миграция | `database/migrations/2026_12_28_120000_create_queue_messages_table.php` | новый | таблица и частичный индекс |
| 2 | Конфиг | `config/queue.php` | правка | раздел `messages`, `channel_rpc_timeout` |
| 3 | Модель | `app/Models/QueueMessage.php` | новый | константы статусов, `MassPrunable` |
| 4 | Репозиторий | `app/Repositories/QueueMessage/QueueMessageRepository{,Interface}.php` | новые | все запросы к таблице |
| 5 | DI | `RepositoriesServiceProvider`, `AppServiceProvider` | правка | `bind` репозитория; `singleton` для `EnqueueService` и `BrokerQueue` |
| 6 | Сервисы | `app/Services/QueueMessage/{BrokerQueue,PublishService,EnqueueService}.php` | новые | раздел 5 |
| 7 | Задание | `app/Jobs/MessageAddToIndex.php` | правка | пропуск удалённых |
| 8 | Команды | `app/Console/Commands/QueueMessages/{Publish,Requeue}.php` | новые | `queueMessages:publish`, `queueMessages:requeue` |
| 9 | Расписание | `app/Console/Kernel.php` | правка | две записи |
| 10 | Точки публикации | `MessageRepository.php`, `MessagesController.php` | правка | `enqueue()` вместо `dispatch()` и `event()` |
| 11 | Окружение | `docker-compose.yml` | правка | сервис `scheduler` |
| 12 | Документация | `.claude/skills/{storage,architecture,testing}/SKILL.md` | правка | таблица, запись через `enqueue()`, планировщик, исключение для try/catch |

### Таблица `queue_messages`

| Колонка | Тип | Назначение |
|---|---|---|
| `id` | `bigIncrements` | порядок отправки |
| `queue` | `string` | очередь |
| `body` | `longText` | base64 от сериализованного задания |
| `body_hash` | `string(64)` | sha256 |
| `status` | `string(20)` | `available`, `in_progress`, `attempted`, `success`, `failed` |
| `attempts` | `unsignedSmallInteger`, default 0 | начатые попытки |
| `available_at` | `dateTime` | когда строку можно брать; для `in_progress` — конец аренды |
| `last_error` | `text`, nullable | последняя ошибка; после успеха не стирается |
| `created_at`, `updated_at` | `dateTime` | у завершённой строки `updated_at` — время завершения |

```php
// Blueprint cannot build a partial index
DB::statement(<<<'SQL'
    CREATE UNIQUE INDEX queue_messages_queue_body_hash_unique ON queue_messages (queue, body_hash)
    WHERE status IN ('available', 'in_progress', 'attempted')
    SQL);
```

`down()`: `Schema::dropIfExists('queue_messages')`, индекс удалится с таблицей.

Статус — строка, хотя соглашение проекта — `unsignedSmallInteger` с константами. Названия задал пользователь, и эту таблицу будут смотреть SQL-запросами при разборе сбоев.

### Конфиг

```php
// config/queue.php, connections.rabbitmq.options
'channel_rpc_timeout' => 3.0, // must not exceed the read timeout (3 seconds by default)

// config/queue.php, верхний уровень
'messages' => [
    'max_attempts' => 5,
    'pauses' => [1, 2, 5, 30],   // minutes after attempts 1-4
    'lease' => 5,                // minutes before an interrupted attempt is retried
    'confirm_timeout' => 3.0,    // seconds
    'batch' => 1000,             // rows per run of the command
    'keep_days' => 30,
],
```

Если попыток больше, чем пауз плюс одна, повторяется последняя пауза.

## 5. Контракты

```php
// App\Models\QueueMessage
public const string AVAILABLE = 'available';     // и IN_PROGRESS, ATTEMPTED, SUCCESS, FAILED
/** Statuses covered by the partial unique index of the table. */
public const array UNFINISHED = [self::AVAILABLE, self::IN_PROGRESS, self::ATTEMPTED];
/** @return Builder<static> */
public function prunable(): Builder;             // SUCCESS и FAILED, updated_at < now − keep_days

// App\Repositories\QueueMessage\QueueMessageRepositoryInterface
public function add(string $queue, string $body, string $bodyHash): ?int;  // null: такое сообщение уже ждёт
/** @return list<int> */
public function getDueIds(int $maxAttempts, int $limit): array;            // attempts < max, ORDER BY id
/** @return Collection<int, QueueMessage> */
public function getExhausted(int $maxAttempts): Collection;
public function claim(int $id, int $leaseMinutes): ?QueueMessage;          // null: взял другой процесс
public function markSuccess(QueueMessage $queueMessage): void;
public function markAttempted(QueueMessage $queueMessage, string $error, Carbon $availableAt): void;
public function markFailed(QueueMessage $queueMessage, string $error): void;
public function requeueFailed(): int;                                      // сколько возвращено

// App\Services\QueueMessage\EnqueueService (singleton)
public function enqueue(ShouldQueue $job, string $queue): void;

// App\Services\QueueMessage\PublishService
/** @param int[] $ids */
public function publish(array $ids): void;
public function failExhausted(): void;

// App\Services\QueueMessage\BrokerQueue (singleton)
public function push(ShouldQueue $job, string $queue): void;               // исключение: сообщение не принято
```

`EnqueueService` — singleton, потому что копит id одной транзакции: первый колбэк публикует все, остальные видят пустой список. Регистрировать колбэк нужно при каждом `enqueue()`, а не только при пустом списке: после отката в списке мог остаться старый id.

```php
public function enqueue(ShouldQueue $job, string $queue): void
{
    $body = \serialize($job);
    $id = $this->queueMessageRepository->add($queue, \base64_encode($body), \hash('sha256', $body));
    if ($id === null) {
        return;
    }

    $this->ids[] = $id;
    DB::afterCommit(function (): void {
        [$ids, $this->ids] = [$this->ids, []];
        $this->publishService->publish($ids);
    });
}
```

В docblock `enqueue()` записать ограничение: не использовать для сообщений вида «пересчитай X». Второе такое сообщение отбросится, пока первое в работе, а первое могло уже прочитать старые данные.

```php
// PublishService::publish()
foreach ($ids as $id) {
    $queueMessage = $this->queueMessageRepository->claim($id, $lease);
    if ($queueMessage === null) {
        continue;
    }

    // the only try/catch of the application: the data is already committed, a broker failure must not reach the client
    try {
        $this->brokerQueue->push($this->restoreJob($queueMessage), $queueMessage->queue);
    } catch (\Throwable $exception) {
        $this->registerFailure($queueMessage, $exception);
        if ($this->isBrokerUnavailable($exception)) {
            return;
        }

        continue;
    }

    $this->queueMessageRepository->markSuccess($queueMessage);
}
```

- `restoreJob()`: `base64_decode(…, true)`, `unserialize()`; если результат не `ShouldQueue`, то `\RuntimeException`. Так отсеивается и `__PHP_Incomplete_Class` после переименования задания.
- Текст ошибки: класс и сообщение, очищенные через `mb_scrub()` и от NUL, не длиннее 1000 символов. Иначе PostgreSQL отвергнет строку, и ошибка уйдёт клиенту. Имя анонимного класса, например, содержит NUL.
- `Log::error('Queue message has failed', ['id', 'queue', 'attempts', 'error'])`, **без тела**: в нём текст переписки.
- `BrokerQueue` обращается к фасаду `Queue` при каждом вызове, а не хранит соединение: иначе `Queue::fake()` в тестах не подействует.

### Команды и расписание

```php
// queueMessages:publish
$publishService->failExhausted();
$publishService->publish($repository->getDueIds($maxAttempts, $batch));

// Kernel::schedule()
$schedule->command(Publish::class)->everyMinute();
$schedule->command('model:prune', ['--model' => [QueueMessage::class]])->daily();
```

- Пустая таблица: `publish([])` не обращается к `Queue`, соединения с брокером нет.
- **`withoutOverlapping()` не ставим (отличие от раздела 10 спецификации).** Захват и так исключает двойную отправку, а блокировка живёт в Redis: без него публикация встала бы.
- `queueMessages:requeue` печатает, сколько строк возвращено и сколько осталось в `failed`.

### Точки публикации

```php
// MessageRepository::add() и massDelete(); EnqueueService добавляется в конструктор
$this->enqueueService->enqueue(new MessageAddToIndex($message), 'messageAddToIndex');
$this->enqueueService->enqueue(new MessagesDeleteFromIndex($ids), 'messagesDeleteFromIndex');

// MessagesController::send()
$sent = DB::transaction(function () use ($user, $request): SentMessagesDto {
    $sent = $this->sendService->send($user->id, $request->getDialogId(), $request->getText());
    // read after sending: SendService creates the partner dialog if it did not exist
    $dialog = Dialog::query()->findOrFail($request->getDialogId());
    $this->enqueueService->enqueue(new BroadcastEvent(new MessageSent($dialog, $sent->getPartnerMessage())), 'default');

    return $sent;
});
```

`LogicException` из конструктора `MessageSent` теперь откатит отправку. Раньше сообщение оставалось, а клиент получал 500.

### Сервис `scheduler`

Копия `queue` с другими `container_name: social-scheduler` и `command: php artisan schedule:work`; `depends_on`: `app`, `rabbitmq`; `restart: always`. В профиль `e2e` не добавлять.

## 6. Доступ и данные

- Проверки `owner_id` не меняются: `SendService`, `DeleteService`, условия в `massDelete()`.
- Копии: отправка ставит в индекс обе, удаление — только копии владельца. Как сейчас.
- Таблица наружу не отдаётся. Тексты переписки лежат в ней до 30 дней, в том числе после удаления сообщения; base64 их не скрывает.
- Эндпоинты и OpenAPI не меняются.

## 7. Тесты

### Существующие

| Файл | Что меняется | Почему |
|---|---|---|
| `Feature/Api/MessageSentTest` | `Event::fake([MessageSent])` → `Queue::fake([BroadcastEvent::class])`; событие брать из `$job->event`; проверить очередь `default` | `event()` больше не вызывается |
| там же, `testEventCarriesTheSentMessageWhenNewerOneExists` | «более новое» сообщение создавать до сборки события: слушателем `QueryExecuted` после второй вставки в `messages`, с защитой от рекурсии | событие собирается внутри транзакции, `TransactionCommitted` приходит слишком поздно, и тест ничего бы не проверял |
| `Feature/Api/MessageSendLockTest` | так же заменить `Event::fake` и `Event::assertDispatched` | та же причина; число `for update` не изменится |
| эти два, `MessageDeleteTest`, `DialogTest`, `Feature/MessagesTest` | в `tearDown()` удалить строки `queue_messages` | тест убирает за собой; владельца в таблице нет, поэтому удаляются все строки `social_test` |

**Поправка к спецификации (R3, раздел 11):** `MessageDeleteTest` не упадёт. На `sync` удаление из индекса выполняется сразу после COMMIT, меняется только `tearDown()`.

`Queue::fake([BroadcastEvent::class])` подменяет только этот класс, задания индексации выполняются на настоящем `sync`.

### Новые

`tests/Feature/QueueMessagesTest.php`:

1. Отправка: три строки `success`, `attempts = 1`, очереди верные; откат транзакции — строк нет.
2. **Брокер недоступен:** `queue.default = rabbitmq`, хост `127.0.0.1`, порт `1` (настоящий отказ соединения, около 10 мс, без моков). Ответ 201; первая строка `attempted`/1, две другие `available`/0.
3. Паузы: задание, которое бросает исключение, и `travelTo()`. Проверить 1, 2, 5, 30 минут, `failed` после пятой, попытку в 12:00:59, и что раньше срока строка не берётся.
4. Ошибка одной строки не мешает следующей (на `sync`).
5. Дедупликация: повтор при каждом из трёх незавершённых статусов не создаёт строку и не рвёт транзакцию; при `success`, `failed` и в другой очереди — создаёт. Два одинаковых текста подряд дают шесть строк.
6. `claim()` дважды подряд: второй раз `null`. Опоздавший `markSuccess()` не меняет строку, захваченную заново.
7. Зависшие: `attempts = 1` публикуется со второй попыткой; `attempts = 5` становится `failed` без отправки.
8. Возврат: обычная строка; строка с ожидающим двойником; две `failed` с одним телом.
9. Очистка: 31 день — удалены `success` и `failed`; 29 дней и незавершённые — остались.
10. Нечитаемое тело: `attempted`, следующая строка отправлена. Пустая таблица при `queue.default = rabbitmq` с закрытым портом: код 0.
11. Расписание содержит обе команды.
12. Удалённое сообщение не попадает в индекс.

`tests/Unit/Services/BrokerQueueTest.php`: `confirm_select` один раз на два `push()`; nack и return дают исключение; закрытый канал заменяется. Нужны заглушки `RabbitMQQueue` и `AMQPChannel`: это внешние классы, а в CI нет RabbitMQ. Моков в проекте пока нет, см. вопрос 3.

Критерий приёмки 1 спецификации («строки в статусе `available`») после решения 1а верен только до COMMIT: к моменту ответа строки обычно уже `success`.

## 8. После реализации

**Порядок важен: контейнеры видят код рабочего дерева сразу.** Как только изменится `MessageRepository`, отправка в рабочем приложении начнёт падать, если таблицы нет.

1. После шага 1: `make test-db-install`.
2. **До шага 10, с согласия пользователя:** `docker-compose exec -T -e XDEBUG_MODE=off app php artisan migrate`.
3. `make check`; `docs/openapi.json` измениться не должен.
4. `docker-compose restart queue reverb`: воркер держит в памяти старый `MessageAddToIndex` и старый конфиг.
5. **С согласия пользователя:** `docker-compose up -d scheduler`. Перезапускать его после правок кода не нужно: `schedule:work` каждую минуту запускает новый процесс.
6. Ручная проверка с согласия пользователя, потому что останавливает контейнер: отправить сообщение; остановить `rabbitmq`, отправить ещё одно (ответ 201), запустить `rabbitmq`, дождаться `success`. Это единственная проверка подтверждений на настоящем брокере.

## 9. Риски

- Без запущенного `scheduler` повторов нет: неотправленное копится в таблице.
- Отправка сообщения станет чуть дольше: на каждую из трёх строк захват, подтверждение и отметка. При недоступном брокере запрос ждёт обычно до 3 секунд.
- Переименование класса задания или его свойств ломает ожидающие строки, а для `failed` — на срок до 30 дней.
- Возврат `failed` через несколько дней разошлёт и старые `MessageSent`: фронтенд отбросит те, что уже загружены.
- Том у `rabbitmq` не появляется: пересоздание контейнера теряет уже принятые сообщения.

## 10. Открытые вопросы

1. **Тратить ли попытки остальных строк, когда брокер недоступен?** По плану — нет (раздел 3.3): меньше потерь при долгом простое, но `failed` наступает не для всех сообщений через 38 минут. Буквальное чтение постановки — тратить у всех. Рекомендация: как в плане. Переделка: одно условие в `publish()` и тест 2.
2. **Согласие на миграцию рабочей базы** нужно до правки точек публикации, на запуск `scheduler` — в конце.
3. **Моки в `BrokerQueueTest`.** Рекомендация: разрешить только для классов драйвера. Иначе nack, return и повторный `confirm_select` останутся без автоматической проверки.
4. **`CLAUDE.md`** описывает `->afterCommit()`, событие после транзакции и запрет try/catch. После реализации эти строки устареют; правка — с согласия пользователя.

## 11. Ответы пользователя на вопросы раздела 10 (2026-12-28)

1. Недоступный брокер: попытку тратит только строка, на которой обнаружился сбой (как в разделе 3.3).
2. Разрешено: миграция рабочей базы (`php artisan migrate`), запуск `scheduler` в конце, ручная проверка с остановкой `rabbitmq`.
3. Моки в `BrokerQueueTest` разрешены, только для классов драйвера.
4. Правка `CLAUDE.md` разрешена: строки про `->afterCommit()`, событие после транзакции и отсутствие try/catch.
