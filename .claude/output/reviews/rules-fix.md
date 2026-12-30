# rules-fix: ревью

Diff `master...HEAD` (до `04f6f59`), 2026-12-30. Код только читался, правок нет.

## Находки

| # | Область | Уровень | Место | Проблема | CWE | Как исправить |
|---|---|---|---|---|---|---|
| 1 | Документы | WARN | `.claude/skills/storage/SKILL.md:196-197` | Описаны ошибки, которых в коде нет. 196: гонка первой отправки «не обработана», а её закрывает `SendService::lockDialogs()`; это противоречит и строке 59 того же файла, исправленной в этой ветке. 197: `massDelete()` «обновляет все переданные id», а он повторяет `owner_id`, `dialog_id`, `deleted_at IS NULL` и получает только проверенные id. Скилл читают агенты: они будут чинить исправленное | — | Удалить обе строки |
| 2 | Документы | WARN | `.claude/skills/architecture/SKILL.md:186` | «`MessageSent` берёт последнее сообщение, два события могут нести одно и то же»: копия передаётся аргументом (`app/Events/MessageSent.php:30-39`) | — | Удалить строку |
| 3 | Документы | WARN | `.claude/skills/architecture/SKILL.md:37` | Пункт плана (группа 7: «список DTO — `RegisterDto`») не выполнен. В списке нет и `Dto/Message/SentMessagesDto` | — | `Dto/{User,Dialog,Message}`, добавить `RegisterDto`, `SentMessagesDto` |
| 4 | Документы | WARN | `.claude/skills/architecture/SKILL.md:71` | Указано `SendService::send(…): Message`, метод возвращает `SentMessagesDto`. Строка правилась в этой ветке | — | Исправить тип |
| 5 | Документы | INFO | `architecture/SKILL.md:30`; `storage/SKILL.md:49, 171` | Нет `Requests/Dialog`; событие `MessageSent` названо среди мест с выборками, а запросов в нём нет | — | Поправить вместе с 1–4 |

Строки 1, 2 и 5 устарели ещё на master; они здесь потому, что документы должны описывать код как он есть.

В `app/`, `config/`, `database/`, `tests/`, `docs/openapi.json` находок нет.

## Что проверено

**Доступ.** `show`, `delete`, `restore`, `send` ставят `owner_id` в сам запрос; чужой и отсутствующий диалог дают один ответ 404. В `messages/delete` чужие id отсеяны до `UPDATE` и до задачи индекса.

**Блокировки.** Удаление берёт одну строку `dialogs`, отправка — обе по возрастанию id, и те и другие до записи в `messages`: цикла ожидания нет. `updateUpdatedAt()` читает последнее сообщение уже после блокировки. Два одновременных удаления одного сообщения: второе не меняет строк и ставит лишнюю, но безопасную задачу удаления из индекса; так было и раньше.

**Очередь.** `id` + `attempts` + незавершённый статус не дают опоздавшему процессу затереть новую попытку. Условие `whereNotExists` в `requeueFailed()` стоит внутри `UPDATE`.

**Старые строки `queue_messages`.** Обе задачи сериализованы старым классом (основное дерево, `app/Jobs` там равен master, с `ShouldBeUnique`) и новым: байты совпадают. Значит, ожидающие строки читаются, и `body_hash` тех же задач не меняется. Само выполнение старой строки worker'ом не запускалось. `BroadcastEvent` и `MessageSent` не менялись.

**Сессия.** `AuthenticateSession` после ответа берёт хеш из `Auth::user()`; `Auth::setUser()` вызван после коммита, текущая сессия остаётся. Есть тест.

**Регистрация.** Набор полей и значения по умолчанию прежние, email приводится к нижнему регистру до проверки, дата без одного из полей — `null`.

**Правила и план.** Обещанные планом правки в `app/` сделаны. Остался `UserRepository::deleteAvatar(User)`: отложен планом до слияния `s3-avatars`. Сверх плана в коде только поле `status` в схеме, оно принято пользователем.

**Контракт.** `docs/openapi.json` совпадает с выгрузкой. Для фронтенда меняются коды 403 → 404 и обязательное поле `status`; `e2e/auth.spec.ts:76` и `make api-sync` в `../social-frontend` остаются открытым вопросом из state.

**Тесты.** Прочитаны `MessageDeleteTest`, `DialogLockTest` и diff `ProfileTest`, `ChangePasswordTest`, `RegisterTest`, `MessageIndexTest`; остальные — по отчёту red-team, заново не разбирались.

## Проверки

| Команда | Результат |
|---|---|
| `phpunit` | OK (221 tests, 804 assertions) |
| `php-cs-fixer check --diff` | 0 из 148 файлов |
| `phpcs` | без ошибок |
| `phpstan analyse` | No errors |
| `scramble:export --fail-on-unknown` + `diff` | расхождений нет |

Отказов в вызовах не было.

## После слияния

`docker-compose restart queue reverb`: менялись `app/Jobs`, `MessageIndex` и `PublishService`, worker держит старый код в памяти. Исполнитель отметил, что перезапуск не делал.

## Verdict: PASS WITH WARNINGS
