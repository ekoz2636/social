# Миграция фронтенда на React + TypeScript: анализ

Результаты анализа на 2026-12-25. Номера строк, состояние репозитория и контейнеров сверены 2026-12-26 с HEAD `b7f7c7c` (после слияния ветки `codestyle`). План, решения и текущее состояние — в [react-migration.md](react-migration.md).
Нумерация общая для двух файлов: здесь раздел 2, в плане — разделы 1 и 3–8. Дефекты B1–B29 — в 2.13. Новые находки дописывать туда же.
Пути — от корня репозитория бэкенда; `social-frontend/…` — соседний репозиторий фронтенда. «Шаг N.M» — шаг из раздела 5 плана.

**Достоверность утверждений.**
`[✔]` — проверено командой или прямо написано в первоисточнике (код, реестр, документация); без даты — 2026-12-25, новые проверки помечены 2026-12-26.
`[~]` — поведение выведено из кода, запросом или запуском не воспроизводилось.
`[?]` — предположение, проверить при реализации.

## 2. Анализ текущего состояния

### 2.1. Стек и сборка

| Что | Факт |
|---|---|
| Бэкенд | Laravel 13.49.0, PHP 8.5.14, старый скелет (`app/Http/Kernel.php`, `app/Exceptions/Handler.php`, `app/Providers/RouteServiceProvider.php`) `[✔]` |
| Аутентификация | сессионная (guard `web` и `api` оба `session`, `config/auth.php`), сессии в Redis `[✔]` |
| Фронтенд | Vue 2.6 + Vuex 3, Blade-страницы с несколькими корнями Vue на страницу, axios 0.18, moment, laravel-echo 1 + pusher-js 7 (`package.json`) `[✔]` |
| Сборка | laravel-mix 2 (webpack 3) + node-sass 4, требует Node 14: `webpack.mix.js`, `deploy/docker/app/Dockerfile:7-10` копирует Node 14 в образ PHP `[✔]` |
| Точки входа | 7 JS (`resources/src/app.js`, `resources/src/auth/entries/index.js`, `resources/src/profile/entries/{view,edit,settings}.js`, `resources/src/dialog/entries/{list,index}.js`) и 4 SCSS (`resources/scss/{main,auth,profile,dialogs}.scss`) `[✔]` |
| Результат сборки | `public/js/**`, `public/css/*`, `public/images/*`, `public/fonts/**`, `public/mix-manifest.json` — не в git (`.gitignore`), владелец root, минифицированы `[✔]` |
| Объём | `resources/src` — 25 SFC и 30 JS-файлов, ≈4000 строк (из них ≈1300 — SCSS внутри SFC); `resources/scss` 413 строк; Blade 227 строк `[✔]` |
| Docker | `docker-compose.yml`: `web` (nginx, 443), `app` (php-fpm), `db` (postgres 19), `redis`, `rabbitmq`, `elasticsearch`, `logstash`, `kibana`. Сервиса Node и воркера очереди нет `[✔]` |
| Makefile | `npm-install` и `npm-build` выполняют npm внутри `app` (`Makefile:29-33`) `[✔]` |
| Проверки кода | `make lint` = `cs-check` (PHP-CS-Fixer, `.php-cs-fixer.php`) + `phpcs` (`phpcs.xml`: цикломатическая сложность 10, вложенность 5) + `phpstan` (level 9, Larastan, `phpstan.neon`); `make cs-fix` — автоисправление (`Makefile:35-47`). Во всех PHP-файлах `declare(strict_types=1)`. Целей `test` и `check` нет `[✔ 2026-12-26]` |

В коде нет ни одного использования `jquery`, `bootstrap`, `lodash`, `popper.js`, `browser-sync` — только записи в `package.json` и `mix.browserSync('lara.local')` в `webpack.mix.js:31` `[✔ grep]`.
Нет `v-html`, `innerHTML`, `{!! !!}` `[✔ grep]`.

### 2.2. Маршруты

`php artisan route:list` — 23 маршрута `[✔]`.

`routes/web.php` (группа `web`):

| Метод и URL | Контроллер | Middleware | Ответ |
|---|---|---|---|
| GET `/` (имя `login`) | `Auth/LoginController@index` | `guest` | Blade `auth.login`; вошедшего — редирект на `/profile/view` |
| POST `/auth/authenticate` | `Auth/LoginController@authenticate` | `guest` | редирект; при ошибке `back()->withErrors(строка)` |
| POST `/auth/register` | `Auth/RegisterController@register` | `guest` | редирект; ошибки валидации в сессии |
| GET `/auth/logout` | `Auth/LoginController@logout` | — | редирект на `/` |
| GET `/profile/view[?id=]` | `ProfileController@index` | `auth`, `deleted` | Blade `profile.index` или HTML удалённого профиля |
| GET `/profile/edit` | `ProfileController@edit` | `auth`, `deleted` | Blade `profile.edit` |
| GET `/profile/settings` | `ProfileController@settings` | `auth`, `deleted` | Blade `profile.settings` |
| GET `/profile/delete` | `ProfileController@delete` | `auth`, `deleted` | мягкое удаление, редирект |
| GET `/profile/restore` | `ProfileController@restore` | `auth`, `deleted` | восстановление, `back()` |
| GET `/dialogs` | `DialogsController@index` | `auth`, `deleted` | Blade `dialog.list` |
| GET `/dialog?id=` | `DialogsController@view` | `auth`, `deleted` | Blade `dialog.view`; 403 чужой, 404 нет |
| GET `/about` | `AboutController@index` | — | Blade `about.index` (заглушка) |
| GET, POST `/broadcasting/auth` | фреймворк | `web` | авторизация приватных каналов |

`routes/api.php` (группа `api`, префикс `/api`, везде `auth` + `deleted`):

| Метод и URL | Запрос | Ответ |
|---|---|---|
| POST `profile/edit/save` | multipart: `firstName`, `lastName`, `dayOfBirth`, `monthOfBirth`, `yearOfBirth`, `about`, `avatar` (файл) | `{data: User, status}` |
| POST `profile/settings/save` | `email`, `visibilityMode` (0..2) | `{data: User, status}` |
| POST `profile/settings/change-password` | `password`, `new_password`, `new_password_confirmation` | `{data: User, status}` |
| GET `dialogs/chunk?offset=` | — | `{data: Dialog[], owner: User, status}` |
| POST `dialogs/delete`, `dialogs/restore` | `id` | `{status}`; 403 чужой |
| GET `messages/chunk?dialogId=&offset=` | — | `{data: Message[], partner, owner, status}`; чужой или несуществующий диалог — 404 `[✔ 2026-12-26, тест testChunkOfAnotherUserDialog]` |
| GET `messages/search?dialogId=&text=&offset=` | — | то же; при пустом результате только `{data: []}` |
| POST `messages/send` | `dialogId`, `text` | 201 `{data: Message, status}`; 403 чужой диалог |
| POST `messages/delete` | `ids[]` | `{status}`; 400 сообщения из разных диалогов, 403 чужие (`app/Services/Message/DeleteService.php`) `[✔ 2026-12-26]` |

Размер порции 20, пагинация по `offset`, сортировка от новых к старым (`app/Repositories/Dialog/DialogRepository.php`, `app/Repositories/Message/MessageRepository.php`) `[✔]`.
Поиск идёт в Elasticsearch (`app/Services/Elasticsearch/MessageIndex.php`), затем выборка из БД по найденным id `[✔]`.

`routes/channels.php`: приватный канал `dialog.{dialogId}.{partnerDialogId}`, авторизация `app/Broadcasting/DialogChannel.php` (пользователь владеет одним из двух диалогов) `[✔]`.

### 2.3. Middleware, сессия, CSRF

- Группа `web` (`app/Http/Kernel.php:32-40`): cookies, сессия, ошибки из сессии, `VerifyCsrfToken`, bindings `[✔]`.
- Группа `api` (`app/Http/Kernel.php:42-47`): `EncryptCookies`, `StartSession`, `throttle:60,1`, bindings. **CSRF-проверки нет** `[✔]`.
- `app/Http/Middleware/VerifyCsrfToken.php` наследует `PreventRequestForgery` из Laravel 13: запрос проходит, если `Sec-Fetch-Site: same-origin`; иначе сверяется токен (`_token`, `X-CSRF-TOKEN`, `X-XSRF-TOKEN`); в тестах проверка отключена `[✔ исходники фреймворка и csrf.md]`. Каждый прошедший проверку ответ получает cookie `XSRF-TOKEN` (`$addHttpCookie = true`). `Sec-Fetch-Site` браузеры шлют только по HTTPS `[✔ csrf.md, 2026-12-26]`.
- Старый клиент уже шлёт токен: в собранных бандлах axios 0.18.1 с `xsrfCookieName:"XSRF-TOKEN"`, `xsrfHeaderName:"X-XSRF-TOKEN"` и чтением cookie для запросов к своему origin `[✔ 2026-12-26: public/js/dialog/index.js, public/js/dialog/list.js, public/js/profile/edit.js, public/js/profile/settings.js]`.
- `config/session.php:199` — `same_site` = `null`, `:171` — `secure` = `env('SESSION_SECURE_COOKIE', false)`, `:158` — `domain` = `env('SESSION_DOMAIN')`; в контейнере `SESSION_DOMAIN=social.local`, `SESSION_SECURE_COOKIE` не задан `[✔ 2026-12-26]`.
- `app/Http/Middleware/RedirectIfDeleted.php`: удалённого пользователя перенаправляет на `/profile/view`, кроме URI `/profile/view` и `/profile/restore`. Для API тоже отдаёт редирект на HTML `[✔]`.
- `app/Http/Middleware/Authenticate.php`: редирект на `login`, для JSON-запросов 401 `[✔]`.
- Алиас `ajax` (`app/Http/Kernel.php:68`, `app/Http/Middleware/Ajax.php`) нигде не используется `[✔ grep]`.
- Лимит API — 60 запросов в минуту на пользователя: бесконечная прокрутка и отправка сообщений делят один лимит `[✔]`.

### 2.4. Контракты данных

Ресурсы в `app/Http/Resources/`. `AbstractResource` добавляет `status: "success"`.

| Ресурс | Поля |
|---|---|
| `User` | `firstName`, `lastName`, `dayOfBirth`, `monthOfBirth`, `yearOfBirth`, `about`, `avatar`, `email` (обфусцирован), `visibilityMode`. **Поля `id` нет** `[✔ tinker]` |
| `Owner` | `id`, `firstName`, `lastName`, `avatar` |
| `Partner` | `id`, `firstName`, `lastName`, `avatar`, `visibilityMode` |
| `Message` | `id`, `type` (boolean: `false` входящее, `true` исходящее), `text`, `readAt`, `createdAt`, `updatedAt` |
| `Dialog` | `id`, `partner`, `message` (последнее, может быть `null`), `deletedAt`, `updatedAt` |
| `MessageSent` (событие) | `receiverMessage: {id, dialogId, ownerId, text, createdAt}` |

Даты — ISO-8601 в UTC, например `2026-01-22T21:49:36.000000Z` `[✔ tinker]`.
Аватары — относительные URL: `/storage/images/avatars/…` либо `/images/default_ava.png`, `/images/hidden.gif`, `/images/deleted.png` (`app/Helpers/User/Avatar.php`). Три последних файла обязаны лежать в `public/images` `[✔]`.
Видимость профиля применяется на сервере (`app/Helpers/User/Visibility.php`), клиент только рисует то, что пришло `[✔]`.

Валидация — в `app/Http/Requests/`:
- `User/RegisterRequest.php`: `email` required|email (без `unique`), `password` required|confirmed (без минимума), `firstName` min:2, `lastName`; дата рождения не в будущем.
- `User/EditSaveRequest.php`: `firstName` min:2, `lastName`, `about` nullable, `avatar` — `nullable|image:allow_svg|mimes:jpeg,png,jpg,gif,svg|max:2048` (строка 35; список типов — `Avatar::MIME_TYPES`).
- `User/SettingsSaveRequest.php`: `visibilityMode` 0..2, `email` required|email.
- `User/ChangePasswordRequest.php`: текущий пароль, новый `min:6`, не равен текущему, подтверждение.
- `Message/{Chunk,Search,Send,Delete}Request.php`: `dialogId`, `offset`, `text`, `ids[]`.

Ошибки JSON-запросов: 422 `{message, errors: {поле: [..]}}`, остальные 4xx `{message}` — стандартный обработчик (`app/Exceptions/Handler.php` ничего не переопределяет) `[✔]`.

### 2.5. Blade

| Шаблон | Что делает |
|---|---|
| `resources/views/sections/main.blade.php` | общий каркас: `#mobile-menu`, логотип, `#main-header data-user='@json($currentUser)'`, `#modal`. Нет `<meta name="viewport">`. `<title>` = `@yield('title') \| VK` |
| `resources/views/sections/messages.blade.php` | `#messages` с `data-external-errors` из сессии. Подключён только на login, edit, settings, списке диалогов |
| `resources/views/auth/login.blade.php` | `#auth-form`, `/css/auth.css`, `/js/auth/index.js` |
| `resources/views/profile/index.blade.php` | `#profile-main data-user data-is-current-user` |
| `resources/views/profile/deleted.blade.php` | `#profile-deleted data-user data-text data-is-current-user` |
| `resources/views/profile/edit.blade.php` | `<profile-edit :user='@json($user)'>@csrf</profile-edit>`, заголовок секции, список секций |
| `resources/views/profile/settings.blade.php` | `<profile-settings>`, ссылка `/profile/delete` |
| `resources/views/profile/menu.blade.php` | `#profile-menu` |
| `resources/views/dialog/list.blade.php` | `<dialogs-list/>` |
| `resources/views/dialog/view.blade.php` | `#dialog-header`, `#messages-list`, `#send-message` с `data-*` |
| `resources/views/about/index.blade.php` | отдельная статическая заглушка без каркаса, ссылок на неё нет |

### 2.6. Vue-компоненты, store, утилиты

Общее (`resources/src/common/`):
- `api/index.js` — обёртка axios, ошибки кладёт в store сообщений.
- `components/`: `FormInput`, `PrimaryButton`, `SecondaryButton` (только в `SearchBar`), `LinkButton`, `Modal`, `ProfileHeader` (попап: My profile, Edit profile, Settings, Log out), `SearchBar`, `SessionMessages` (info, notice, список ошибок, автоочистка через 5 с).
- `plugins/modal/` — `this.$confirm(text, title)` возвращает промис.
- `helpers/datetime.js` — формат даты: сегодня `HH:mm`, этот год `DD MMM`, иначе `DD MMM YYYY`.
- `mixins/Birthdate.js` — месяцы, дни месяца, годы с 1900.
- `store/modules/sessionMessages` — info, notice, errors.

Аутентификация (`resources/src/auth/`): `AuthForm` (вкладки Login и Register), `form/Login` и `form/Register` — обычные HTML-формы с POST.

Профиль (`resources/src/profile/`): `Main` (аватар, имя, статус, дата рождения, about, кнопка Edit для своего профиля), `Deleted` (текст и ссылка Restore), `Edit` (аватар-файл, имя, фамилия, дата, about; FormData на `/api/profile/edit/save`), `Settings` (email, видимость, смена пароля — два запроса), `Menu` (My profile, Friends, Messages, Settings), `MobileMenu` (гамбургер до 768px), `edit/Header`, `edit/Sections` (Main и пустая Other), `store/modules/edit`.

Диалоги (`resources/src/dialog/`): `List` (бесконечная прокрутка вниз), `DialogItem` (аватар и имя собеседника, последнее сообщение до 190 символов, дата, удаление с подтверждением, restore), `Header` (три режима: обычный, поиск, управление выделенными), `store/modules/{list,view}`.

Сообщения (`resources/src/message/`): `List` (догрузка при прокрутке вверх, режим результатов поиска, подписка Echo), `MessageItem` (входящее или исходящее, выделение кликом, время, пометка `(Upd)`), `SendMessage` (поле и кнопка; Enter не отправляет).

### 2.7. Стили и статика

- SCSS: переменные (палитра, размеры, брейкпоинты 1000px и 768px), вложенность, один миксин `pseudo` (`resources/scss/main.scss:24`, 3 использования), один плейсхолдер `%button-main` (`resources/scss/main.scss:123`, 4 `@extend`), вложенное свойство `font: {}` (`resources/scss/main.scss:46`), одно деление через `/` (`resources/scss/dialogs.scss:38`). Функций Sass и конкатенации `&__` нет `[✔]`.
- Каждый SFC делает `@import "main"`, поэтому базовый CSS продублирован в каждом бандле `[✔]`.
- Классы в стиле БЭМ, глобальные (без `scoped`).
- Статика берётся по абсолютным URL: `/images/{logo.svg,fav.ico,profile_icons.svg,common_icons.png,cross.png,msg_check.png,dropdown_arrow.png}`, `/fonts/Roboto/Roboto-Regular.ttf`. Исходники в `resources/images` (10 файлов, 100 КБ) и `resources/fonts/Roboto` (12 TTF, 2,1 МБ, используется один); в `public/` их копирует Mix `[✔]`.

### 2.8. Real-time

- Сервер: `app/Events/MessageSent.php` — `ShouldBroadcast` (через очередь), канал `dialog.{меньший id}.{больший id}`, событие `message-sent`. Отправляется из `app/Http/Controllers/Api/MessagesController.php` (метод `send`), id сортируются числовым `\sort` `[✔]`.
- Клиент: `resources/src/message/components/List.vue:102-117` создаёт `Echo` с драйвером `pusher`, ключ из `process.env.MIX_PUSHER_APP_KEY` `[✔]`.
- Фактически не работает: `PUSHER_APP_ID/KEY/SECRET` пусты (в `.env.example` и в рабочем `.env`), в собранном бандле ключ — пустая строка `[✔ public/js/dialog/index.js]`; очередь — `rabbitmq`, воркера нет ни в compose, ни в виде процесса `[✔]`.
- Контейнер `social-rabbitmq` на 2026-12-25 и 2026-12-26 остановлен (`Exited`) `[✔ docker ps]`. При `QUEUE_CONNECTION=rabbitmq` отправка и удаление сообщений ставят задания индексации (`app/Repositories/Message/MessageRepository.php:97`, `:119`) и, вероятно, падают с 500 `[?]`.
- На 2026-12-26 остановлены также `social-elasticsearch`, `social-logstash`, `social-kibana`; работают `social-app`, `social-nginx`, `social-postgres`, `social-redis`. Политика перезапуска задана только у работающих четырёх, остальные после перезагрузки хоста не поднимаются `[✔ docker ps, docker inspect, docker-compose.yml]`.
- `config/broadcasting.php`: соединения `pusher`, `redis`, `log`, `null`, по умолчанию `env('BROADCAST_DRIVER', 'null')`; соединения `reverb` нет. В контейнере `BROADCAST_DRIVER=pusher` `[✔ 2026-12-26]`.
- Очереди: `default` (рассылка событий) и именованные `messageAddToIndex`, `messagesDeleteFromIndex` (`app/Repositories/Message/MessageRepository.php:97-99`, `:119-121`) `[✔ 2026-12-26]`.

### 2.9. Загрузка аватара

`resources/src/profile/components/Edit.vue` шлёт `FormData` на `POST /api/profile/edit/save`; файл сохраняется в диск `public` (`storage/app/public/images/avatars`), в БД пишется `/storage/images/avatars/<hash>` (`app/Repositories/User/UserRepository.php:54-57`). Лимиты: 2048 КБ в валидации, 5 МБ в nginx (`deploy/docker/nginx/site.conf`). Предпросмотра выбранного файла нет `[✔]`. Имя файла случайное (`hashName()`), поэтому URL аватара можно кэшировать надолго. На 2026-12-26 в каталоге 368 файлов, все `.jpg` `[✔ ls]`; значения `users.avatar` в БД не проверялись.

### 2.10. Тесты

`tests/Feature/`: `AuthTest`, `RegisterTest`, `ProfileTest`, `DialogsTest`, `MessagesTest`, `MessageIndexTest`; `tests/Unit/`. Фронтенд-тестов нет.
К фронтенду привязаны: `assertViewIs('profile.index')` (`tests/Feature/ProfileTest.php:38`), `assertViewIs('dialog.list')` и `assertViewIs('dialog.view')` (`tests/Feature/DialogsTest.php:86`, `:94`), `assertSee('Deleted account')` и `assertSee('The page was deleted.')` (`tests/Feature/ProfileTest.php:51-52`), GET `/auth/logout` (`tests/Feature/AuthTest.php:78`) `[✔ 2026-12-26]`.
Тесты создают и удаляют строки в рабочей БД и документы в рабочем индексе ES: `phpunit.xml` задаёт только `APP_ENV`, `BCRYPT_ROUNDS`, `CACHE_DRIVER`, `MAIL_DRIVER`, `QUEUE_CONNECTION`, `SESSION_DRIVER`, без `force` и без `DB_*`; `RefreshDatabase` не используется, строки удаляются вручную (`forceDelete`), при падении теста остаются `[✔ 2026-12-26]`. Исправляется шагом 0.2.
Запускать через `php artisan test`: он убирает из окружения переменные, заданные в `.env`, и тогда срабатывает `phpunit.xml` (очередь `sync`, сессия `array`). Прямой `vendor/bin/phpunit` в контейнере унаследует `env_file` (`APP_ENV=local`, `QUEUE_CONNECTION=rabbitmq`) `[?]`.

### 2.11. Неиспользуемое

- npm: `jquery`, `bootstrap`, `popper.js`, `lodash`, `browser-sync*`.
- PHP: `app/Http/Middleware/Ajax.php`, `app/Http/Controllers/Auth/{ForgotPassword,ResetPassword,Verification}Controller.php` (маршрутов нет), `AbstractResource::errorResponse`. Трейты пакета `laravel/ui` используют только пять контроллеров `app/Http/Controllers/Auth/` `[✔ 2026-12-26]`.
- Статика: `public/js/app.js` и `public/css/main.css` собираются, но не подключаются; 11 из 12 шрифтов Roboto; `public/svg/*`, `server.php`, `public/web.config`.
- UI-заглушки: секция Other в редактировании профиля (пустая форма), кнопки «звезда» и «спам» в шапке диалога, статус Online/Offline.

### 2.12. Состояние репозитория

Состояние на 2026-12-26 `[✔ git status, git log, git branch, git worktree list]`:
- Ветка `codestyle` влита: `master`, `origin/master`, `codestyle` и `react_ts_migration` указывают на `b7f7c7c`. Коммиты ветки: `09d1dc6` (файлы Elasticsearch), `86b5f35` (PHPStan level 9, PHP-CS-Fixer, метрики сложности), `3954cc5` (применён PHP-CS-Fixer), `a8c2405` (цели make), `b7f7c7c` (исправления под PHPStan).
- Файлы Elasticsearch (`app/Providers/ElasticsearchServiceProvider.php`, `app/Services/Elasticsearch/`, `config/elasticsearch.php`, `tests/Feature/MessageIndexTest.php`) теперь отслеживаются; от них зависят `config/app.php:147`, `app/Repositories/Message/MessageRepository.php:12`, `app/Jobs/*`. Чистый checkout рабочий. На 2026-12-25 (HEAD `386cabc`) они не отслеживались.
- `git status`: изменён `ТЗ/прогресс.txt`, не отслеживается `docs/`. Worktree один.
- Репозиторий фронтенда `/home/egor/Projects/social-frontend`: ветка `react_ts_migration`, один коммит `c0ddfac`, внутри только `README.md`.
- `ТЗ/прогресс.txt`: пункт «перейти на React + TypeScript» не выполнен; далее в планах прочитанные сообщения, online/offline, friends.

### 2.13. Найденные дефекты

Колонка «Шаг» — шаги раздела 5 плана, где дефект исправляется или исчезает. Дефекты кода Vue и Blade в старом интерфейсе не чинятся: он удаляется шагом 7.1, а в SPA код пишется сразу без них.

| № | Дефект | Где | Статус | Шаг |
|---|---|---|---|---|
| B1 | API с сессионной авторизацией без CSRF-защиты; `same_site` не задан | `app/Http/Kernel.php:42-47`, `config/session.php:199` | `[✔]` | 1.3 |
| B2 | Состояние меняется GET-запросами: выход, удаление и восстановление профиля | `routes/web.php:25`, `:33`, `:36` | `[✔]` | 1.4, 1.5 (POST-эндпоинты); 6.2 (GET недоступны на основном адресе); 7.1 (удаление маршрутов) |
| B3 | Имя канала: JS сортирует id как строки (`[9,10].sort()` → `10,9`), PHP — как числа. При разной разрядности id клиент слушает не тот канал | `resources/src/message/components/List.vue:111` | `[✔ код]` | 1.7, 4.7 |
| B4 | Real-time не работает: пустой ключ, нет воркера очереди (см. 2.8) | — | `[✔]` | 2.2, 2.3, 4.7 |
| B5 | 500 на пустой выборке: `$dialogs->first()->owner`, `$messages->first()->partner`. Новый пользователь без диалогов, пустой диалог, смещение ровно в конец списка. На странице диалога список сообщений тогда не монтируется вовсе. **Сервер исправлен в `b7f7c7c`:** `owner` берётся из `Auth::user()`, `partner` — из диалога, когда сообщений нет; тесты `testEmptyChunk` в `DialogsTest` и `MessagesTest` | `app/Http/Controllers/Api/DialogsController.php:35-37`, `app/Http/Controllers/Api/MessagesController.php:65-70`, `resources/src/dialog/entries/index.js` | сервер `[✔ 2026-12-26]`; поведение старого клиента на пустых данных `[~]` | сервер — исправлено; пустые состояния в SPA — 4.5, 4.6 |
| B6 | HTML удалённого профиля кэшируется под ключами `profile_deleted_self` и `guest` без id пользователя: все видят страницу первого попавшего в кэш, шапка без текущего пользователя | `app/Helpers/User/Deleted.php:17-29` | `[~]` | 1.5 (API без кэша HTML); 7.1 (удаление файла) |
| B7 | В `<title>` пустые имена: `$resource->firstName` у JsonResource даёт `null` | `resources/views/profile/index.blade.php`, `resources/views/dialog/view.blade.php` | `[✔ tinker]` | 4.2, 4.6 |
| B8 | `@json(..., JSON_FORCE_OBJECT)` внутри атрибута в одинарных кавычках: свои флаги отключают HEX-экранирование, апостроф в тексте ошибки ломает атрибут (скрытый XSS) | `resources/views/sections/messages.blade.php:6` | `[✔ исходник CompilesJson]` | 6.2 (на основном адресе Blade больше не отдаётся); 7.1 (удаление шаблона) |
| B9 | Разрешены SVG-аватары, отдаются с того же origin — хранимый XSS при прямом открытии файла | `app/Http/Requests/User/EditSaveRequest.php:35`, `app/Helpers/User/Avatar.php:9` | `[~]` | 1.6 |
| B10 | Удаление выделенных сообщений в режиме поиска: первое же сообщение, которого нет среди загруженных, даёт `Vue.set(undefined…)` — сервер удалил, интерфейс упал; найденные сообщения никогда не помечаются удалёнными (сравнение id с объектом) | `resources/src/dialog/store/modules/view/index.js` (`messagesDeleted`) | `[~]` | 4.6 |
| B11 | Кнопка «снять выделение» не работает: передаёт объекты вместо id и читает несуществующий `this.previousMode` | `resources/src/dialog/components/Header.vue:120-127` | `[~]` | 4.6 |
| B12 | Смещение после удаления: клиент считает и помеченные удалёнными элементы, при догрузке пропускается столько же элементов | `resources/src/message/components/List.vue:68`, `resources/src/dialog/components/List.vue:39` | `[~]` | 4.5, 4.6 |
| B13 | `clearFoundMessages` пишет `{}` вместо `[]`. В собранном бандле не проявляется (spread скомпилирован в `Array.from`), но тип неверный | `resources/src/dialog/store/modules/view/index.js:95` | `[✔]` | 4.6 |
| B14 | Кнопка «No» в модальном окне без стилей (класс `modal__button_no`, в CSS только `_yes` и `_cancel`); промис `$confirm` при отказе не завершается | `resources/src/common/components/Modal.vue:20`, `:152`, `:166` | `[✔ код]` | 3.3 |
| B15 | Настройки: «Settings have been saved» показывается, даже если смена пароля не прошла клиентскую проверку; в поле email подставляется обфусцированный адрес | `resources/src/profile/components/Settings.vue` | `[✔ код]` | 4.4 |
| B16 | Email с доменом не из двух частей (`a@mail.co.uk`): обфускация возвращает `null`, в форму уходит строка `"null"`, настройки не сохраняются | `app/Utils/Email.php`, `app/Repositories/User/UserRepository.php:44` | `[~]` | 1.6, 4.4 |
| B17 | Регистрация или смена email на уже занятый — 500: в БД уникальный индекс, правила `unique` нет | `app/Http/Requests/User/RegisterRequest.php:37`, `app/Http/Requests/User/SettingsSaveRequest.php:28`, `database/migrations/2021_02_11_043643_init.php:17` | `[~]` | 1.4 (регистрация), 1.6 (настройки) |
| B18 | Несуществующая дата рождения (31 февраля) — необработанное `InvalidDateException`, 500: и при регистрации, и при сохранении профиля (оба запроса зовут `DateOfBirth::getDate` в `withValidator`). Тесты это фиксируют как норму | `app/Helpers/User/DateOfBirth.php`, `tests/Feature/RegisterTest.php:134`, `tests/Feature/ProfileTest.php:175` | `[✔ 2026-12-26]` | 1.6 (включено решением 7.1) |
| B19 | Вход без `session()->regenerate()` и без ограничения попыток; выход без `session()->invalidate()` | `app/Http/Controllers/Auth/LoginController.php:54-58`, `:65-70` | `[✔]` | 1.2 (лимит `auth`), 1.4 |
| B20 | Поля `isOnline` в ресурсе нет — всегда «Offline» | `resources/src/profile/components/Main.vue:61` | `[✔]` | 4.2 (статус не переносится) |
| B21 | Ссылки в никуда: `/friends`, `/auth/reset` | `resources/src/profile/components/Menu.vue:13`, `resources/src/profile/components/MobileMenu.vue:30`, `resources/src/auth/components/form/Login.vue:27` | `[✔ route:list]` | 3.3 (Friends), 4.1 (Forgot your password) — не переносятся |
| B22 | Сообщение «The profile has been restored.» передаётся через `withInput` и не показывается | `app/Http/Controllers/ProfileController.php:91` | `[✔]` | 1.5, 4.2 |
| B23 | Нет `<meta name="viewport">`, хотя мобильная вёрстка есть | `resources/views/sections/main.blade.php` | `[✔]` | 3.1 |
| B24 | Сетевая ошибка: `error.response` не определён, обработчик падает | `resources/src/common/api/index.js`, `resources/src/common/helpers/error-handler.js` | `[✔ код]` | 3.2 |
| B25 | На страницах профиля и диалога блок сообщений не подключён — ошибки API (например, отправки) пользователю не видны | `resources/views/dialog/view.blade.php`, `resources/views/profile/index.blade.php` | `[✔]` | 3.3, 4.6 |
| B26 | Удалённый пользователь на API получает редирект на HTML вместо JSON-ошибки | `app/Http/Middleware/RedirectIfDeleted.php` | `[~]` | 1.2 |
| B27 | Кэш nginx: ключ без cookie, `fastcgi_ignore_headers Cache-Control`. Не срабатывает только потому, что каждый ответ ставит cookie | `deploy/docker/nginx/site.conf:2-3`, `:67-69` | `[?]` | 2.1 (включено решением 7.1) |
| B28 | Опечатка «Juny» в списке месяцев | `resources/src/common/mixins/Birthdate.js` | `[✔]` | 4.1 |
| B29 | Нельзя начать новый диалог из интерфейса | — | `[✔]` | вне рамок (решение 7.1) |

Опровергнуто при перепроверке: файл `resources/src/profile/formats/birthdate.js` не пустой (в нём константа без перевода строки в конце, `wc -l` даёт 0).

### 2.14. Карта «экран → адрес → данные → React»

В таблицах этого раздела пути сокращены: Blade — от `resources/views/`, Vue и JS — от `resources/src/`, React — от `social-frontend/src/`. Эндпоинты — из таблицы 4.2 плана, адреса — из 3.4.

| Экран | Адрес в SPA (старый) | Сейчас | Данные в SPA | Станет | Шаг |
|---|---|---|---|---|---|
| Корень, неизвестный адрес, нет доступа | `/`, `*` (было: `/` — страница входа, 404 и 403 — страницы Laravel) | `Auth/LoginController@index`, стандартные страницы ошибок | `GET /api/me` | `router.tsx` (переход с `/`), `pages/{NotFound,Forbidden,ErrorPage}.tsx` | 3.3 |
| Вход и регистрация | `/login`, `/register` (было `/`, POST `/auth/authenticate`, POST `/auth/register`) | `auth/login.blade.php`, `AuthForm.vue`, `form/Login.vue`, `form/Register.vue`; ошибки из сессии | `POST /api/auth/login`, `POST /api/auth/register` → `User`; ошибки 422 | `pages/auth/AuthPage.tsx` + `components/auth/{LoginForm,RegisterForm}.tsx` | 1.4, 4.1 |
| Выход | кнопка Log out (было GET `/auth/logout`) | ссылка в `ProfileHeader.vue` | `POST /api/auth/logout` | `components/layout/HeaderProfile.tsx` | 1.4, 4.1 |
| Профиль | `/profile`, `/profile/:id` (было `/profile/view[?id]`) | `profile/index.blade.php`, `profile/entries/view.js`, `Main.vue`; данные в `data-user`, `data-is-current-user` | свой — `GET /api/me`; по id — `GET /api/profiles/{id}` → `User`, `isCurrentUser` | `pages/profile/ProfilePage.tsx` | 1.5, 4.2 |
| Удалённый профиль | те же адреса | `profile/deleted.blade.php`, `Deleted.vue`; текст приходит с сервера | тот же ответ с заполненным `deletedAt`; восстановление — `POST /api/profile/restore` (было GET `/profile/restore`) | `pages/profile/DeletedProfile.tsx`, тексты в компоненте | 1.5, 4.2 |
| Редактирование профиля | `/profile/edit` (тот же) | `profile/edit.blade.php`, `Edit.vue`, `edit/Header.vue`, `edit/Sections.vue` | `GET /api/me`; `POST /api/profile/edit/save` → `User` | `pages/profile/EditPage.tsx` | 1.6, 4.3 |
| Настройки | `/profile/settings` (тот же) | `profile/settings.blade.php`, `Settings.vue`, ссылка GET `/profile/delete` | `GET /api/me`; `POST /api/profile/settings/save`, `POST /api/profile/settings/change-password` → `User`; удаление — `POST /api/profile/delete` | `pages/profile/SettingsPage.tsx` | 1.5, 1.6, 4.4 |
| Список диалогов | `/dialogs` (тот же) | `dialog/list.blade.php`, `dialog/components/List.vue`, `DialogItem.vue`, store `list` | `GET /api/dialogs/chunk` — порции `Dialog[]`; `POST /api/dialogs/{delete,restore}` | `pages/dialogs/DialogsPage.tsx` + `components/dialog/DialogItem.tsx` | 4.5 |
| Диалог | `/dialogs/:id` (было `/dialog?id`) | `dialog/view.blade.php`, `dialog/components/Header.vue`, `message/components/{List,MessageItem,SendMessage}.vue`, store `view`; `partner`, `dialogId`, `partnerDialogId` в `data-*` | `GET /api/dialogs/{id}` → `DialogDetails` (собеседник, имя канала); `GET /api/messages/{chunk,search}` — порции `Message[]`; `POST /api/messages/{send,delete}` | `pages/dialogs/DialogPage.tsx` + `components/dialog/{DialogHeader,MessageList,MessageItem,SendMessage}.tsx`, `dialogReducer.ts` | 1.7, 4.6 |
| Новое сообщение в реальном времени | канал из `DialogDetails.channel`, событие `.message-sent` (было: имя канала собирал клиент) | `message/components/List.vue` (`initPusher`) | `MessageSentEvent` через Reverb | `realtime/echo.ts`, `useEcho` в `pages/dialogs/DialogPage.tsx` | 2.2, 2.3, 4.7 |
| О проекте | `/about` (тот же) | `about/index.blade.php` | — | `pages/About.tsx`: публичная, без общего каркаса, как сейчас | 3.3 |

Общие части:

| Сейчас | Станет | Шаг |
|---|---|---|
| `sections/main.blade.php` | `social-frontend/index.html` + `layouts/AppLayout.tsx` | 3.1, 3.3 |
| данные в атрибутах Blade (`data-user`, `@json($currentUser)`, `data-partner`) | запросы `GET /api/me`, `GET /api/profiles/{id}`, `GET /api/dialogs/{id}`; кэш TanStack Query | 1.4, 1.5, 1.7, 3.3 |
| `@csrf` в формах, заголовок `X-XSRF-TOKEN` от axios | `api/client.ts`: `X-XSRF-TOKEN` из cookie, повтор после 419 | 1.3, 3.2 |
| проверки `auth`, `guest`, `deleted` в маршрутах страниц | `session/{useMe,RequireAuth,GuestOnly}`; на сервере те же middleware у `/api` | 1.2, 3.3 |
| `ProfileHeader.vue` | `components/layout/HeaderProfile.tsx` | 3.3 |
| `profile/components/Menu.vue`, `MobileMenu.vue` | `components/layout/{ProfileMenu,MobileMenu}.tsx` | 3.3 |
| `SessionMessages.vue`, store `sessionMessages`, `sections/messages.blade.php`, `error-handler.js` | `components/Toasts.tsx` + контекст `useToasts`; источник ошибок — `ApiError` из клиента, сообщений из сессии больше нет | 3.3 |
| `Modal.vue`, `plugins/modal` | `components/ConfirmDialog.tsx` + `useConfirm(): (text, title?) => Promise<boolean>` | 3.3 |
| `LinkButton.vue` | `components/LinkButton.tsx` | 3.3 |
| `FormInput.vue`, `PrimaryButton.vue` | `components/{FormInput,PrimaryButton}.tsx` | 4.1 |
| `mixins/Birthdate.js`, формат даты рождения из `Main.vue` | `lib/birthdate.ts` + `components/BirthdateSelect.tsx` | 4.1, 4.2 |
| `common/api/index.js`, `*/api/*.js` | `api/client.ts` + `api/{session,profile,dialogs,messages}.ts`, типы из `api/schema.d.ts` | 3.2, 4.1–4.6 |
| `helpers/datetime.js` (moment) | `lib/datetime.ts` (`Intl.DateTimeFormat`) | 4.5 |
| `SearchBar.vue`, `SecondaryButton.vue` | `components/{SearchBar,SecondaryButton}.tsx` | 4.6 |
| `helpers/event-bus.js` | не нужен: прокрутка после отправки — эффект в `MessageList` | 4.6 |
| `profile/store/modules/edit` | `useState` в странице | 4.3 |
| `dialog/store/modules/{list,view}` (Vuex) | кэш TanStack Query (`useInfiniteQuery`) + `dialogReducer.ts` | 4.5, 4.6 |
| `<title>` через `@yield('title')` | элемент `<title>` в компоненте страницы | 3.3 |
| `resources/scss/*`, стили SFC | `styles/*.css` и CSS рядом с компонентами | 3.3–4.6 |
| `resources/images`, `resources/fonts/Roboto` | `assets/images`, `assets/fonts/Roboto-Regular.ttf`, `social-frontend/public/favicon.ico`. `default_ava.png`, `hidden.gif`, `deleted.png` остаются в бэкенде (`public/images`) | 3.3, 7.1 |
| `webpack.mix.js`, `package.json` бэкенда, Node 14 в образе PHP | `vite.config.ts`, `package.json` фронтенда, контейнер `node` | 3.1, 7.1, 7.2 |

Намеренно не переносится (решение 7.1 плана: заглушки без функций не переносить): пункт меню Friends, ссылка «Forgot your password?», статус Online/Offline, кнопки «звезда» и «спам», пустая секция Other.
