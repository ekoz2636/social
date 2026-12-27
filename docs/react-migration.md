# Миграция фронтенда на React + TypeScript: план и состояние

Файл состояния. Сессия без контекста: прочитай раздел 1, затем шаг из раздела 5, на который указывает статус, и нужные ему части разделов 3–4 и [анализа](react-migration-analysis.md).
Репозиториев два: бэкенд `/home/egor/Projects/social` (этот файл лежит в нём) и фронтенд `/home/egor/Projects/social-frontend`. Пути без пометки — от корня бэкенда. Пути фронтенда начинаются с `social-frontend/` либо стоят в шаге с пометкой **[Ф]** (тогда они от корня фронтенда).
Номера строк верны на 2026-12-26 (HEAD бэкенда `b7f7c7c`).

## 1. Статус

| | |
|---|---|
| Обновлено | 2026-12-27 |
| Текущий этап | миграция закончена, сайт работает на SPA |
| Следующий шаг | нет. Не проверялась полная установка с нуля с созданием базы (журнал, шаг 7.3) |
| Ветки | `react_ts_migration` влита в `master` в обоих репозиториях. CI фронтенда — в ветке `ci`, ждёт push и слияния |
| Что мешает начать | ничего |

**Как вести файл.** После каждого выполненного шага: отметить чекбокс в разделе 5, обновить таблицу выше, дописать строку в раздел 8. Решения из раздела 3 не стирать: если решение меняется, дописать новое с датой и причиной. Новые находки — в 2.13 анализа, новые вопросы — в раздел 7.

**Git (решение пользователя от 2026-12-27).** Сессия сама коммитит законченные шаги в ветку `react_ts_migration` обоих репозиториев и идёт дальше. Если шагу нужна ручная проверка или действие пользователя, сессия останавливается до коммита и пишет, что проверить. Push, merge и другие ветки — только пользователь. Один шаг раздела 5 — один коммит: проверки шага, обновление этого файла, `git add` с явным перечнем путей (включая новые файлы), `git commit`, затем `git status --short` должен быть пуст. Изменения `docs/` входят в коммит шага бэкенда; после шага фронтенда — отдельный коммит `Update migration state`.

**Достоверность утверждений.**
`[✔]` — проверено командой либо прямо написано в первоисточнике (код, реестр, документация); без даты — 2026-12-25, новые проверки помечены 2026-12-26.
`[~]` — поведение выведено из кода, запросом или запуском не воспроизводилось.
`[?]` — предположение, проверить при реализации.

**Ограничения среды** (действуют для всех сессий, пока пользователь не отменил):
- PHP есть только в контейнере `social-app`. Команды: `docker exec -e XDEBUG_MODE=off social-app php artisan …`.
- На хосте Node 18.19.1 — для Vite 8 не годится `[✔]`. Node запускать только в контейнере `node` из compose фронтенда (шаг 3.1).
- `queue`, `rabbitmq`, `elasticsearch` поднимаются сами (`restart: always`, шаг 2.2). У RabbitMQ нет тома: пересоздание контейнера теряет задания, поэтому сначала дать воркеру разобрать очередь. `logstash` и `kibana` для миграции не нужны.
- PHP-тесты изолированы (шаг 0.2): база `social_test`, индекс `messages_test`, подставной диск. Запускать `make test`; с рабочими данными они падают на проверке в `tests/TestCase.php`.
- Секреты из `.env` не печатать и не записывать. Файл `.env` правит только пользователь. Имя пользователя, почту, название проекта во внешние сервисы не отправлять.
- Решениями 7.1 разрешены без отдельного согласия: сервисы compose `queue`, `reverb`, `app-e2e`; `composer require` пакетов `dedoc/scramble` и `laravel/reverb`; создание баз `social_test`, `social_e2e` и индексов `messages_test`, `messages_e2e`. Любое другое изменение контейнеров и данных — с согласия пользователя.
- В рабочей БД нельзя выполнять `migrate:fresh`, `db:seed`, `elasticsearch:createIndex`. Перед командой с подменой окружения (`-e DB_DATABASE=…`) убедиться, что подмена действует (команда в 4.6). Кэша конфигурации нет: в `bootstrap/cache` только `packages.php` и `services.php` `[✔ 2026-12-26]`.

---

## 2. Анализ

Вынесен в [react-migration-analysis.md](react-migration-analysis.md). Ссылки вида 2.x и B1–B29 ведут туда.

---

## 3. Решения и отвергнутые альтернативы

### 3.1. Архитектура

Отдельное SPA на React 19 + TypeScript в репозитории `social-frontend`. Laravel отдаёт только JSON API (`/api/*`), авторизацию каналов (`/broadcasting/auth`) и файлы (`/storage/*`, `/images/*`). Адрес один — `https://social.local`: nginx бэкенда отдаёт собранное SPA из соседнего каталога, а `/api`, `/broadcasting`, файлы и WebSocket Reverb направляет в бэкенд. Вход — по сессии Laravel в cookie, запросы защищены CSRF-проверкой. Типы TypeScript генерируются из схемы OpenAPI, которую Scramble строит по коду Laravel. Старый интерфейс (Blade + Vue) работает без изменений до шага 6.2, где nginx переключается на SPA одним коммитом.

Из этого следуют три правила на всё время до переключения:
- изменения API только добавляющие: старый клиент (axios 0.18 в собранных бандлах) продолжает работать;
- Blade-шаблоны, маршруты `routes/web.php`, собранные бандлы в `public/` и их PHP-тесты не трогаются до этапа 7;
- новое SPA открывается по отдельным адресам (3.4), на основном адресе его нет.

Отвергнуто:
- **Inertia 3 + React (прежний вариант этого плана, 2026-12-25)** — отклонён пользователем 2026-12-26 в пользу отдельного SPA. С решениями 7.1 «отдельный репозиторий» и «Laravel только JSON API» несовместим: в Inertia маршруты и данные страниц остаются в Laravel.
- **React-острова в Blade** — закрепляют нынешнюю архитектуру (несколько корней на страницу, данные через атрибуты).
- **Sanctum и токены** — исключены решением 7.1. Origin один, сессия в группе `api` уже подключена; режим SPA в Sanctum дал бы только `/sanctum/csrf-cookie` и middleware, которые заменяются тремя строками (шаг 1.3).
- **SSR и фреймворки с сервером Node (Next.js, framework mode у React Router)** — всё за авторизацией, поисковая индексация не нужна, Node в рантайме лишний.
- **Монорепозиторий, отдельный домен для API (CORS)** — исключены решениями 7.1.

### 3.2. Решения по стеку

| Тема | Решение | Почему; что отвергнуто |
|---|---|---|
| Сборка | Vite 8 + `@vitejs/plugin-react` 6; вход `index.html` → `src/main.tsx` | Отвергнуто: `laravel-vite-plugin` (нужен только Blade-страницам), `vite-plus` (форк Vite с форматтером версии 0.x) |
| Маршрутизация | `react-router` 8, `createBrowserRouter` + `RouterProvider`, без `loader` и `action` | нужны вложенные каркасы, охранники, `ScrollRestoration`, экран ошибки на маршрут; две транзитивные зависимости `[✔ 2026-12-26]`. Отвергнуто: TanStack Router (типизация search-параметров и дерево маршрутов не окупаются на десяти маршрутах), wouter (прокрутку и экран ошибки пришлось бы писать самим), `loader`/`action` (второй механизм данных рядом с TanStack Query) |
| Данные с сервера | `@tanstack/react-query` 5: `useQuery` (текущий пользователь, профиль, диалог), `useInfiniteQuery` (диалоги, сообщения, поиск), `useMutation` | в SPA нет серверных пропсов: каждому экрану нужны загрузка, ошибка, отмена и дедупликация; текущий пользователь одновременно нужен шапке, охранникам и экранам; real-time и мутации правят уже загруженные списки (`setQueryData`). Отвергнуто: самописные хуки на `useEffect` (те же две сотни строк и гонки запросов), SWR (слабее ручная правка бесконечных списков), RTK Query (тянет Redux) |
| HTTP-клиент | `openapi-fetch` 0.17 — типизированная обёртка над `fetch` | путь, метод, параметры и тело ответа проверяет компилятор по схеме; одна транзитивная зависимость (`openapi-typescript-helpers`) `[✔ 2026-12-26]`. Отвергнуто: axios (схемы не знает), генерация SDK (`@hey-api/openapi-ts` версии 0.x, `orval` — десятки зависимостей и генерируемый код вместо типов), `openapi-react-query` (версия 0.5; ключи запросов нужны явные, чтобы править кэш) |
| Схема API | `dedoc/scramble` 0.13 (dev-зависимость): OpenAPI 3.1 из маршрутов, `FormRequest` и `JsonResource`, экспорт командой `scramble:export` `[✔ документация, 2026-12-26]` | Отвергнуто: `darkaonline/l5-swagger` 12 (схема пишется вручную в атрибутах — это не «из кода»), `knuckleswtf/scribe` 5 (делает документацию, тела ответов берёт из примеров), `vyuldashev/laravel-openapi` (последний релиз 2023 года, Laravel не выше 10 `[✔]`), `spatie/laravel-data` + трансформер типов (ресурсы пришлось бы переписать на DTO, и это не OpenAPI) |
| Типы TypeScript | `openapi-typescript` 7.13 генерирует `src/api/schema.d.ts`; генератор живёт в npm-воркспейсе `tools/openapi` со своим `typescript` 5.9 | в одном `package.json` с TypeScript 7 не ставится: peer `typescript ^5.x`, `npm install` даёт `ERESOLVE`, `overrides` не помогает `[✔ 2026-12-26]`; к тому же ему нужен JS-API компилятора, которого в пакете `typescript` 7 нет `[✔ exports пакета]`. С воркспейсом npm ставит обе версии: 7.1.2 в корень, 5.9.3 рядом с генератором `[✔ npm install --package-lock-only, 2026-12-26]` |
| Состояние клиента | серверное — в кэше TanStack Query; интерфейсное — `useState`, `useReducer` (режимы и выделение на странице диалога), два контекста (`useToasts`, `useConfirm`) | Отвергнуто: Redux, Zustand — глобального клиентского состояния нет |
| Формы | управляемые поля и `useMutation`; ошибки 422 — в общий блок сообщений, как сейчас | шесть форм по 1–8 полей, правила уже в `FormRequest`, ошибки показываются списком, а не у полей, клиентских проверок три. Отвергнуто: react-hook-form, zod, formik |
| Стили | обычный CSS: переменные в `:root`, нативная вложенность, БЭМ-классы переносятся как есть; базовые стили в `src/styles/`, стили компонента — в файле рядом | вид не меняется, перенос почти механический. Отвергнуто: Sass (актуальная 2.3.0 не входит в peer-диапазон Vite `^1.70.0` `[✔]`), Tailwind и UI-киты (это редизайн), CSS Modules (переименование всех классов без пользы) |
| Даты | `Intl.DateTimeFormat` в `src/lib/datetime.ts` | нужны три формата. Отвергнуто: moment, dayjs, date-fns |
| Real-time | сервер — Laravel Reverb 1.15; клиент — `@laravel/echo-react` (`configureEcho`, `useEcho`) + `pusher-js` | решение 7.1; официальная React-обвязка, сама отписывается при размонтировании |
| TypeScript | 7.1.2 (нативный компилятор), строгий режим | версия `latest` в npm и в шаблоне `create-vite` `[✔]`; Vite, Vitest, oxlint, Prettier, Playwright от пакета `typescript` не зависят. Запасной вариант — 5.9.3 в корне (риск R2) |
| Линтер | `oxlint` 1.99 с плагинами `react`, `typescript`, `jsx-a11y`; правила `complexity` (max 10) и `max-depth` (max 5) с уровнем `error` | оба правила есть в исходниках версии 1.99.0, срабатывают при превышении `max`, ошибка даёт ненулевой код выхода, предупреждения проваливают проверку флагом `--deny-warnings` `[✔ исходники по тегу oxlint_v1.99.0 и документация, 2026-12-26]`. Отвергнуто: ESLint + `typescript-eslint` 8.77 — peer `typescript <6.1.0`, с TypeScript 7 несовместим `[✔]` |
| Форматтер | Prettier 3 | код пишут разные сессии. Отвергнуто: `oxfmt` 0.84 (до 1.0), Biome (дублирует oxlint) |
| Модульные тесты | Vitest 5 + jsdom + Testing Library (`react`, `dom`, `user-event`); `fetch` подменяется через `vi.stubGlobal` | Отвергнуто: MSW (два десятка эндпоинтов проще замокать напрямую), `jest-dom` (обходимся `getByRole`) |
| Сквозные тесты | Playwright 1.66 в официальном образе Docker, восемь сценариев на отдельном стенде со своей БД (4.6) | решение 7.1 |
| Node | 26 LTS, только в контейнере (`node:26.15-trixie-slim`), запуск по требованию | на хосте Node 18. В образе PHP Node больше не нужен (шаг 7.2) |
| Статика | интерфейсные картинки и шрифт — в `social-frontend/src/assets` (Vite добавляет хеш в имя); `default_ava.png`, `hidden.gif`, `deleted.png` остаются в бэкенде в `public/images` | эти три адреса бэкенд сам отдаёт в данных (`app/Helpers/User/Avatar.php`), значит и файлы его |

### 3.3. Вход, сессия, CSRF

- Сессия — cookie Laravel на `social.local` (`SESSION_DOMAIN=social.local` `[✔ 2026-12-26]`), `HttpOnly`, `SameSite=Lax` (шаг 1.3 задаёт явно; сейчас `config/session.php:199` — `null`). Флаг `Secure` выключен (`config/session.php:171`) и остаётся выключенным: dev-сервер работает по HTTP. Окружение только локальное; для боевого понадобились бы `SESSION_SECURE_COOKIE=true` и HTTPS на dev-сервере.
- CSRF: в группу `api` добавляется `VerifyCsrfToken` (в Laravel 13 это `PreventRequestForgery`). Запрос проходит, если браузер прислал `Sec-Fetch-Site: same-origin`; иначе сверяется токен из заголовка `X-XSRF-TOKEN` (расшифрованная cookie `XSRF-TOKEN`), `X-CSRF-TOKEN` или поля `_token` `[✔ исходник фреймворка]`. `Sec-Fetch-Site` браузеры шлют только по HTTPS `[✔ csrf.md]`, поэтому на dev-сервере работает ветка с токеном, а на `https://…` — обе.
- Клиент SPA перед каждым не-GET читает cookie `XSRF-TOKEN` заново и кладёт её в `X-XSRF-TOKEN`. Запоминать токен в памяти нельзя: он меняется при входе и выходе.
- Cookie `XSRF-TOKEN` ставит любой ответ группы `api` после шага 1.3, в том числе первый `GET /api/me` с кодом 401: исключение превращается в ответ внутри конвейера, и middleware группы его дообрабатывают `[✔ curl, 2026-12-26]`. Отдельный `GET /api/csrf-cookie` нужен для восстановления после 419 и страхует этот случай.
- **Вход:** `POST /api/auth/login` → `Auth::attempt` → `session()->regenerate()` (новый id сессии и новый токен) → ответ 200 уже с новыми cookie. Клиент кладёт пользователя в кэш `['me']`.
- **Регистрация:** `POST /api/auth/register` → `Auth::login` → `session()->regenerate()` → 201.
- **Выход:** `POST /api/auth/logout` → `Auth::logout()` → `session()->invalidate()` → `session()->regenerateToken()` → 204. Клиент очищает кэш запросов, отключает Echo, уходит на `/login`.
- Вход и регистрация не требуют статуса гостя: повторный вход просто меняет пользователя, сессия пересоздаётся.
- **Старый клиент не ломается** (шаг 1.3): axios 0.18.1 сам ставит `X-XSRF-TOKEN` из cookie на запросах к своему origin — в собранных бандлах есть `xsrfCookieName:"XSRF-TOKEN"` и чтение cookie `[✔ public/js/dialog/index.js и ещё три бандла, 2026-12-26]`; cookie ставят Blade-страницы (`$addHttpCookie = true`); по HTTPS запрос проходит ещё и по `Sec-Fetch-Site`. Формы редактирования и настроек шлют `_token`. Проверено запросами с теми же заголовками `[✔ curl, 2026-12-26]`; в браузере — ручная проверка шага 1.3.
- В PHPUnit проверка CSRF отключена самим middleware (`runningUnitTests`), поэтому `tests/Feature/Api/CsrfTest.php` подменяет middleware вариантом с включённой проверкой; сквозная проверка — сценарий 8 Playwright.

### 3.4. Адреса

Где что открывается:

| Адрес | Что отдаёт | Данные |
|---|---|---|
| `https://social.local` | до шага 6.2 — старый интерфейс, после — SPA | рабочая БД |
| `https://social.local:8444` | до шага 6.2 — сборка SPA из `social-frontend/dist`, после — старый интерфейс на время окна отката | рабочая БД |
| `http://social.local:5173` | dev-сервер Vite с HMR, запросы к бэкенду проксирует на `https://social.local` | рабочая БД |
| `https://e2e.social.local` | та же сборка SPA | база `social_e2e`, только для Playwright |

Первые три адреса — один хост, cookie у них общие: порт на cookie не влияет, вход на `:443` действует и на `:8444`, старый и новый интерфейс можно сравнивать под одной сессией. Между `http://…:5173` и `https://…` cookie без `Secure` по стандарту тоже общие; если браузер привязывает cookie к схеме, у dev-сервера будет своя сессия — работе это не мешает `[?]`.

Старые и новые адреса страниц:

| Старый адрес | Новый адрес SPA | Что со старым после переключения |
|---|---|---|
| `/` (форма входа; вошедшего уводит на профиль) | `/` → гостю `/login`, вошедшему `/profile` (переход в роутере, с заменой записи истории) | — |
| вкладки Login и Register на `/` | `/login`, `/register` (одна страница, вкладка = маршрут) | — |
| `/profile/view` | `/profile` | редирект nginx |
| `/profile/view?id=5` | `/profile/5` | редирект nginx |
| `/profile/edit` | `/profile/edit` | адрес тот же |
| `/profile/settings` | `/profile/settings` | адрес тот же |
| `/dialogs` | `/dialogs` | адрес тот же |
| `/dialog?id=12` | `/dialogs/12` | редирект nginx |
| `/about` | `/about` | адрес тот же |
| GET `/auth/logout`, `/profile/delete`, `/profile/restore` | адресов нет: кнопки шлют `POST /api/auth/logout`, `/api/profile/delete`, `/api/profile/restore` | на основном адресе до Laravel не доходят (nginx отдаёт SPA, оно показывает 404); из кода удаляются шагом 7.1 |
| POST `/auth/authenticate`, `/auth/register` | `POST /api/auth/login`, `/api/auth/register` | то же |
| несуществующий адрес | экран 404 в SPA | — |

- **Редиректы делает nginx**, а не Laravel: после переключения Laravel страниц не отдаёт, и PHP на них не нужен. Правила лежат в блоке `server` для SPA, поэтому до переключения проверяются на порту 8444. Код ответа — 302 до шага 7.3, затем 301: постоянный редирект браузер запоминает, и после отката старый `/profile/view` стал бы недоступен.
- **`/` для гостя и вошедшего** решает SPA по ответу `GET /api/me`. Закрытые маршруты гостя уводят на `/login?next=<путь>`; после входа — переход на `next`, если он начинается с одного `/`, иначе на `/profile`. Вошедшего `/login` и `/register` уводят на `/profile`. Удалённого пользователя любой закрытый маршрут уводит на `/profile`, где показан экран удалённого профиля.
- **Конфликты путей.** `/profile/edit` и `/profile/settings` против `/profile/:id`: статический сегмент в React Router старше параметра, а `:id` принимает только цифры (иначе 404). Старый `/profile/view` перехватывает nginx раньше SPA. Старый `/dialog` и новый `/dialogs` — разные пути. SPA не заводит маршрутов с префиксами, занятыми бэкендом и сборкой: `/api`, `/broadcasting`, `/storage`, `/images`, `/app` (WebSocket Reverb), `/docs`, `/assets`.
- В API `GET /api/dialogs/{id}` не пересекается с `dialogs/chunk`: параметр ограничен цифрами (`whereNumber`).

### 3.5. Правила кода

Фронтенд:
- `strict`, без `any`. Типы API — только из сгенерированного `src/api/schema.d.ts`, руками его не править. Запросы — только через `src/api/client.ts`; в компонентах `fetch` не вызывается.
- Данные сервера живут в кэше TanStack Query, ключи — в одном модуле `src/api/keys.ts`.
- **Цикломатическая сложность функции не больше 10, вложенность блоков не больше 5** — решение пользователя от 2026-12-26, те же пределы, что в `phpcs.xml` бэкенда. Правила oxlint `complexity` и `max-depth` с уровнем `error`. В сложность входят `if`, циклы, `case`, `catch`, тернарный оператор, `&&`, `||`, `??`, `?.` и параметры по умолчанию, поэтому условная разметка быстро набирает счёт: компоненты держать мелкими. `max-depth` считает вложенность внутри одной функции. Отключать эти правила комментариями нельзя. Правило `max-nested-callbacks` не включается: его не заказывали.
- React `StrictMode` включён: эффекты (подписка Echo, слушатель прокрутки) обязаны иметь очистку и переживать двойной вызов. Слушатели — через `addEventListener`, не `window.onscroll =`.
- Пользовательский текст выводится только через JSX. `dangerouslySetInnerHTML` запрещён.
- Тесты рядом с кодом: `*.test.ts(x)`; сквозные — в `e2e/`.
- Тексты интерфейса английские, как сейчас. Заголовок вкладки — элемент `<title>` в компоненте страницы (React 19 переносит его в `<head>`), шаблон `{title} | VK`.
- Заглушки без функций не переносятся (решение 7.1). Внешний вид прежний.

Бэкенд:
- Новый PHP-код проходит `make lint`: PHP-CS-Fixer (`.php-cs-fixer.php`), PHPCS (сложность не больше 10, вложенность не больше 5, `phpcs.xml`), PHPStan level 9 (`phpstan.neon`). Писать как в соседнем коде: `declare(strict_types=1)`, типы в сигнатурах, типизированные геттеры в `FormRequest`, `@return array<string, mixed>` у ресурсов.
- Любое изменение API — вместе с обновлённым `docs/openapi.json` в том же коммите.
- После правки PHP-кода, который исполняют воркер или Reverb, перезапустить сервисы: `docker compose restart queue reverb`.

---

## 4. Целевая структура и версии

### 4.1. Версии (проверено 2026-12-26: registry.npmjs.org, Packagist, mcr.microsoft.com; Node — 2026-12-25 по nodejs.org)

| Пакет | Версия | Совместимость |
|---|---|---|
| Node.js | 26.15.x (LTS с 2026-10-28, поддержка до 2029-04-30) | Vite 8: `^20.19 \|\| >=22.12`; React Router 8: `>=22.22`; Vitest 5: `^22.12 \|\| ^24 \|\| >=26`; jsdom 31: `^22.22.2 \|\| ^24.15 \|\| >=26` `[✔]` |
| `react`, `react-dom` | 19.3.1 | |
| `react-router` | 8.5.5 | peer `react >=19.2.7` `[✔]` |
| `@tanstack/react-query` | 5.108.10 | peer `react ^18 \|\| ^19` `[✔]` |
| `openapi-fetch` | 0.17.0 | peer-зависимостей нет |
| `@laravel/echo-react`, `pusher-js` | 2.6.5, 8.6.0 | `echo-react` включает `laravel-echo` `[✔]` |
| `vite`, `@vitejs/plugin-react` | 8.4.6, 6.4.0 | плагин: peer `vite ^8` `[✔]` |
| `typescript` | 7.1.2 в корне; 5.9.3 в `tools/openapi` | |
| `openapi-typescript` (в `tools/openapi`) | 7.13.0 | peer `typescript ^5.x`; читает OpenAPI 3.0 и 3.1; есть флаг `--check` `[✔ bin/cli.js]` |
| `@types/react`, `@types/react-dom`, `@types/node` | 19.3.4, 19.3.0, ^26 | |
| `oxlint` | 1.99.0 | |
| `prettier` | 3.10.3 | |
| `vitest`, `jsdom` | 5.1.2, 31.3.0 | Vitest: peer `vite ^6.4 \|\| ^7 \|\| ^8` `[✔]` |
| `@testing-library/react`, `/dom`, `/user-event` | 16.3.3, 10.4.2, 14.6.15 | |
| `@playwright/test` | 1.66.1 | образ `mcr.microsoft.com/playwright:v1.66.1-noble` существует `[✔]`; версии пакета и образа обязаны совпадать |
| `dedoc/scramble` (composer, dev) | ^0.13.55 | `php ^8.1`, `illuminate/contracts ^10 … ^13` `[✔]` |
| `laravel/reverb` (composer) | ^1.15 | `php ^8.2`, `illuminate ^12 \|\| ^13`, `pusher/pusher-php-server ^7.2` (стоит 7.3.0) `[✔]` |

Runtime-зависимостей фронтенда семь. Весь набор npm из таблицы разрешается без конфликтов peer-зависимостей: `npm install --package-lock-only` на черновом `package.json` во временном каталоге, 204 записи в lock-файле `[✔ 2026-12-26, npm 9.2.0]`. Требования `dedoc/scramble`, `laravel/reverb` и их новых транзитивных пакетов сверены с `composer show` вручную, конфликтов с установленными версиями нет `[✔ 2026-12-26]`. Ни один пакет не устанавливался и не запускался.
Версии фиксируются в lock-файлах; обновления — отдельным шагом, не внутри этапа.

### 4.2. Контракт API

Все маршруты — в `routes/api.php`, группа `api`, префикс `/api`. Конверт ответов прежний: `{data, status: "success"}` (поле `status` добавляет `AbstractResource`; SPA его не читает).

Доступ: **Г** — без входа; **В** — любой вошедший, в том числе с удалённым профилем (middleware `auth`); **А** — вошедший с неудалённым профилем (`auth` + `deleted`).

Есть сейчас и не меняется (кроме двух новых полей у `User`):

| Метод и URL | Доступ | Запрос | Успех | Свои ошибки |
|---|---|---|---|---|
| POST `/api/profile/edit/save` | А | multipart: `firstName`, `lastName`, `dayOfBirth`, `monthOfBirth`, `yearOfBirth`, `about`, `avatar` | 200 `{data: User}` | 422 |
| POST `/api/profile/settings/save` | А | `visibilityMode` (0..2), `email` (после шага 1.6 необязателен) | 200 `{data: User}` | 422 |
| POST `/api/profile/settings/change-password` | А | `password`, `new_password`, `new_password_confirmation` | 200 `{data: User}` | 422 |
| GET `/api/dialogs/chunk?offset=` | А | — | 200 `{data: Dialog[], owner: User}` | — |
| POST `/api/dialogs/delete`, `/api/dialogs/restore` | А | `id` | 200 `{status}` | 403 чужой |
| GET `/api/messages/chunk?dialogId=&offset=` | А | — | 200 `{data: Message[], partner: Partner, owner: Owner}` | 404 чужой или несуществующий диалог |
| GET `/api/messages/search?dialogId=&text=&offset=` | А | — | то же; при пустом результате только `{data: []}` | — |
| POST `/api/messages/send` | А | `dialogId`, `text` | 201 `{data: Message}` | 403 чужой, 404 |
| POST `/api/messages/delete` | А | `ids[]` | 200 `{status}` | 400 сообщения из разных диалогов, 403 чужие |

Добавляется:

| Метод и URL | Доступ | Запрос | Успех | Свои ошибки | Шаг |
|---|---|---|---|---|---|
| GET `/api/csrf-cookie` | Г | — | 204, ставит cookie сессии и `XSRF-TOKEN` | — | 1.3 |
| POST `/api/auth/login` | Г | `email`, `password` | 200 `{data: User}` | 422 `errors.email` = «Incorrect login or password.»; 429 | 1.4 |
| POST `/api/auth/register` | Г | `email`, `password`, `password_confirmation`, `firstName`, `lastName`, `dayOfBirth`, `monthOfBirth`, `yearOfBirth` | 201 `{data: User}` | 422 (в том числе занятый email); 429 | 1.4 |
| POST `/api/auth/logout` | В | — | 204 | — | 1.4 |
| GET `/api/me` | В | — | 200 `{data: User}` | 401 — гость | 1.4 |
| GET `/api/profiles/{id}` | А | — | 200 `{data: User, isCurrentUser: boolean}` | 404 | 1.5 |
| POST `/api/profile/delete` | А | — | 200 `{data: User}` с заполненным `deletedAt` | — | 1.5 |
| POST `/api/profile/restore` | В | — | 200 `{data: User}` | — | 1.5 |
| GET `/api/dialogs/{id}` | А | — | 200 `{data: DialogDetails}` | 403 чужой, 404 нет или удалён | 1.7 |

Изменения структур:
- `User` получает `id` и `deletedAt` (`string | null`). Старому клиенту лишние поля не мешают. У удалённого пользователя `avatar` — `/images/deleted.png`, как на старой странице.
- `GET /api/profiles/{id}` отдаёт пользователя через `Visibility` (как `ProfileController@index`): чужой профиль со скрытыми полями приходит уже без них, удалённый — с `deletedAt` и аватаром-заглушкой. Удалённого и скрытого различает клиент по `deletedAt` и `visibilityMode`; тексты экрана удалённого профиля — в SPA.
- `DialogDetails`: `id`, `partner: Partner`, `channel: string | null`. `channel` — готовое имя приватного канала `dialog.{меньший id}.{больший id}`; `null`, пока у собеседника нет своей копии диалога (она создаётся при первой отправке, `app/Services/Message/SendService.php`). Имя считает один метод на сервере — им же пользуется событие `MessageSent`. Клиент id не сортирует (B3).
- Событие `MessageSent` в схему OpenAPI не входит. Тип `MessageSentEvent` (`receiverMessage: {id, dialogId, ownerId, text, createdAt}`) пишется вручную в `src/realtime/types.ts`, форма проверяется сценарием 7 Playwright.

Общие коды и реакция SPA:

| Код | Когда | Тело | Что делает SPA |
|---|---|---|---|
| 401 | сессии нет или она истекла | `{message}` | кэш `['me']` → гость; закрытый маршрут уводит на `/login?next=…` |
| 403 с `code: "account_deleted"` | удалённый пользователь зовёт эндпоинт с доступом А | `{message, code}` | перечитать `/api/me`, показать экран удалённого профиля |
| 403 | чужой диалог или сообщения | `{message}` | страница диалога — экран «нет доступа»; действие — сообщение об ошибке |
| 404 | нет пользователя или диалога | `{message}` | экран 404; действие — сообщение об ошибке |
| 419 | CSRF-токен не совпал | `{message}` | `GET /api/csrf-cookie`, повтор запроса один раз; снова 419 — сообщение «страница устарела» |
| 422 | валидация | `{message, errors: {поле: [..]}}` | все тексты из `errors` — в блок сообщений |
| 429 | превышен лимит | `{message}`, заголовок `Retry-After` | сообщение об ошибке; автоматического повтора нет |
| 400, 5xx, сеть | — | `{message}` или ничего | сообщение об ошибке; у экрана — состояние ошибки с повтором |

Для этого шаг 1.2 делает ответы `/api/*` всегда JSON, даже без заголовка `Accept` (сейчас гость без него получает редирект на `/`, удалённый — редирект на HTML, B26).
Ошибки клиент различает по коду статуса, а не по схеме: в схеме обязательны тела успешных ответов и 422.

Лимиты (шаг 1.2): вместо `throttle:60,1` — именованные `api` (300 запросов в минуту на пользователя или IP) и `auth` (10 в минуту на пару email + IP, для входа и регистрации). SPA делает по запросу на каждый экран и порцию списка, 60 в минуту ему мало; ограничения попыток входа сейчас нет вовсе (B19).

Совместимость со старым интерфейсом — что проверять после шагов этапа 1: отправка и удаление сообщений, удаление и восстановление диалога, сохранение профиля и настроек, вход, регистрация, выход (пункты «старый интерфейс» в 4.8).

### 4.3. OpenAPI: генерация, передача между репозиториями, актуальность

```
код Laravel ──scramble:export──▶ social/docs/openapi.json ──cp──▶ social-frontend/openapi/api.json
                                                                        │ openapi-typescript
                                                                        ▼
                                                    social-frontend/src/api/schema.d.ts
```

- Бэкенд: `make openapi` выполняет `php artisan scramble:export --path=docs/openapi.json`. Файл в git. Scramble берёт типы атрибутов моделей из схемы БД, поэтому миграции должны быть применены `[✔ документация]`; сама БД не меняется.
- Бэкенд, актуальность: `make openapi-check` экспортирует схему во временный файл и сравнивает с `docs/openapi.json`; расхождение — ошибка. Входит в `make check`.
- Передача: `make api-sync` во фронтенде копирует `../social/docs/openapi.json` в `openapi/api.json` (путь к бэкенду — переменная `BACKEND_DIR`) и запускает генерацию. Оба файла — копия схемы и `schema.d.ts` — в git: фронтенд собирается без соседнего репозитория.
- Фронтенд, актуальность: `make api-check` сравнивает копию с файлом бэкенда (`cmp`) и проверяет, что `schema.d.ts` соответствует копии (`openapi-typescript --check`). Вторая проверка входит в `npm run check`.
- Поломка контракта видна сразу: после `make api-sync` код, который расходится со схемой, не проходит `tsc`.
- Документация API в браузере: `/docs/api` (Scramble, только в окружении `local`).
- В схеме сервер — `/api`, пути без префикса (`/me`, `/dialogs/chunk`) `[✔ документация]`; клиент создаётся с `baseUrl: '/api'`.

### 4.4. Бэкенд: compose и nginx

Эскизы не запускались — сверять при реализации.

`docker-compose.yml`, изменения:

```yaml
  web:
    ports:
      - 8081:80
      - 443:443
      - 8444:8444                                         # второй адрес: SPA до переключения, старый интерфейс после
    volumes:
      - .:/social
      - ${SPA_DIST:-../social-frontend/dist}:/spa:ro      # сборка SPA из соседнего репозитория
      - ./deploy/docker/nginx/nginx.conf:/etc/nginx/nginx.conf
      - ./deploy/docker/nginx/site.conf:/etc/nginx/conf.d/site.conf
      - ./deploy/docker/nginx/snippets:/etc/nginx/snippets:ro
      - ./deploy/docker/nginx/hosts:/etc/hosts
    networks:
      local:
        aliases: [social.local, e2e.social.local]         # чтобы контейнеры фронтенда находили nginx по имени сайта

  queue:                                                  # шаг 2.2
    image: php-fpm
    command: php artisan queue:work --queue=default,messageAddToIndex,messagesDeleteFromIndex --tries=3
    # volumes, env_file, networks — как у app; environment: XDEBUG_MODE=off; restart: always
    depends_on: [db, redis, rabbitmq, elasticsearch]

  reverb:                                                 # шаг 2.3
    image: php-fpm
    command: php artisan reverb:start --host=0.0.0.0 --port=8080
    # остальное как у queue; порт наружу не публикуется

  app-e2e:                                                # шаг 2.5
    image: php-fpm
    profiles: ["e2e"]                                     # не стартует при обычном docker compose up
    # volumes, networks — как у app
    env_file: [.env]
    environment:                                          # перекрывает env_file
      APP_ENV: e2e
      APP_URL: https://e2e.social.local
      DB_DATABASE: social_e2e
      ELASTICSEARCH_MESSAGES_INDEX: messages_e2e
      SESSION_DOMAIN: e2e.social.local
      SESSION_COOKIE: social_e2e_session
      REDIS_DB: 10
      REDIS_CACHE_DB: 11
      REDIS_SESSION_DB: 12
      QUEUE_CONNECTION: sync                              # индексация и рассылка событий выполняются сразу, воркер не нужен
      XDEBUG_MODE: "off"
```

- Сборка попадает в nginx томом: `social-frontend/dist` смонтирован в `/spa` только для чтения. `vite build` очищает содержимое каталога, а не сам каталог, поэтому новая сборка видна без перезапуска nginx. Каталог должен существовать до создания контейнера `web`, иначе Docker создаст его от root; удалять сам каталог (`rm -rf dist`) нельзя — монтирование отвалится до перезапуска `web`.
- Образ `php-fpm` собирается сервисом `app`; `queue`, `reverb`, `app-e2e` используют его же.
- `rabbitmq` получает `restart: always` (воркер от него зависит); то же предлагается для `elasticsearch`.
- Правки `.env` доходят до контейнеров только при пересоздании (`docker compose up -d app queue reverb`), не при `restart`.

`deploy/docker/nginx/site.conf` после шагов 2.1–2.5 (до переключения):

```nginx
server { listen 80; server_name social.local e2e.social.local; return 301 https://$host$request_uri; }

server {                                    # SPA
    listen 8444 ssl http2;                  # шаг 6.2: 443 default_server
    server_name social.local;
    include snippets/common.conf;           # сертификат, client_max_body_size, заголовки безопасности — из нынешнего блока; resolver
    set $php_upstream app:9000;
    include snippets/spa.conf;
}

server {                                    # старый интерфейс
    listen 443 ssl http2;                   # шаг 6.2: 8444
    server_name social.local;
    include snippets/common.conf;
    include snippets/legacy.conf;           # нынешние location без fastcgi_cache
    include snippets/reverb.conf;           # через этот блок ходит прокси dev-сервера
}

server {                                    # стенд e2e, шаг 2.5
    listen 443 ssl http2;
    server_name e2e.social.local;
    include snippets/common.conf;
    set $php_upstream app-e2e:9000;
    include snippets/spa.conf;
}
```

`deploy/docker/nginx/snippets/spa.conf`:

```nginx
root /spa;
# в common.conf: resolver 127.0.0.11 valid=10s;  — DNS Docker, имена сервисов ищутся при запросе, а не при старте nginx

# старые адреса; 302 до шага 7.3, затем 301
location = /profile/view { if ($arg_id ~ "^[0-9]+$") { return 302 /profile/$arg_id; } return 302 /profile; }
location = /dialog       { if ($arg_id ~ "^[0-9]+$") { return 302 /dialogs/$arg_id; } return 302 /dialogs; }

# Laravel: API, авторизация каналов, документация API
location ~ ^/(api|broadcasting)(/|$)|^/docs/api {
    root /social/public;
    rewrite ^ /index.php break;             # $request_uri остаётся исходным, скрипт — index.php, как в нынешнем блоке
    include fastcgi_params;
    fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
    fastcgi_pass $php_upstream;
}

# файлы бэкенда
location /storage/ { root /social/public; try_files $uri =404; expires 30d; access_log off; }   # аватары: имя файла случайное
location /images/  { root /social/public; try_files $uri =404; expires 1d;  access_log off; }   # три служебные картинки

include snippets/reverb.conf;

# сборка SPA
location /assets/      { try_files $uri =404; expires 1y; add_header Cache-Control "public, immutable"; include snippets/security-headers.conf; access_log off; }
location = /index.html { add_header Cache-Control "no-cache"; include snippets/security-headers.conf; }
location /             { try_files $uri /index.html; }
```

`deploy/docker/nginx/snippets/reverb.conf` (заголовки — из `reverb.md`):

```nginx
location /app/ {
    proxy_http_version 1.1;
    proxy_set_header Host $http_host;
    proxy_set_header Scheme $scheme;
    proxy_set_header SERVER_PORT $server_port;
    proxy_set_header REMOTE_ADDR $remote_addr;
    proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
    proxy_set_header Upgrade $http_upgrade;
    proxy_set_header Connection "Upgrade";
    set $reverb reverb:8080;
    proxy_pass http://$reverb;
}
```

- **Fallback:** любой путь, которого нет в сборке, отдаёт `index.html`, кроме `/api`, `/broadcasting`, `/docs/api` (отвечает Laravel), `/storage`, `/images`, `/assets` (честный 404) и `/app` (Reverb).
- **Кэширование:** `index.html` — `no-cache` (всегда перепроверяется); `/assets/*` — год и `immutable` (в именах хеш); аватары — 30 дней; ответы API кэш не получают — `fastcgi_cache` удаляется шагом 2.1 (B27).
- Путь `/apps` (HTTP-API Reverb для публикации событий) наружу не проксируется: Laravel ходит на `reverb:8080` внутри сети Docker.
- `add_header` в `location` отменяет серверные, поэтому заголовки безопасности подключаются повторно сниппетом.
- Имена `app-e2e` и `reverb` стоят в переменных: nginx стартует, даже когда эти контейнеры остановлены, и отвечает 502 только на их адресах.
- После правки конфигурации — `docker compose restart web`: файлы смонтированы по одному, `reload` может не увидеть замену файла. Перезапуск заново выпускает самоподписанный сертификат (`deploy/docker/nginx/entrypoint.sh`, срок 1 день), браузер спросит исключение снова; для `:8444` исключение отдельное.
- **Переключение** (шаг 6.2) — поменять местами порты в двух строках `listen` и перезапустить `web`. **Откат** — вернуть строки (revert коммита) и перезапустить `web`: секунды, пока выполняются условия из раздела 6.

Reverb: сервер публикует события на `reverb:8080` по HTTP внутри сети; браузер подключается к `wss://<текущий хост>/app/<ключ>` через nginx. Переменные для `.env` (вносит пользователь, значения в документ не записывать): `BROADCAST_CONNECTION=reverb`, `REVERB_APP_ID`, `REVERB_APP_KEY`, `REVERB_APP_SECRET`, `REVERB_HOST=reverb`, `REVERB_PORT=8080`, `REVERB_SCHEME=http`. `REVERB_APP_KEY` — открытый идентификатор, он попадает в бандл. Чтобы сессиям не читать `.env` бэкенда, значение ключа задаёт шаг 2.3 в `.env.example`, и то же значение шаг 3.1 пишет в `social-frontend/.env` как `VITE_REVERB_APP_KEY`; пользователь переносит его в свой `.env`, а `REVERB_APP_ID` и `REVERB_APP_SECRET` задаёт сам. Команду `reverb:install` не запускать: она правит `.env`.

### 4.5. Фронтенд: каталоги и конфигурация

```
social-frontend/
  package.json  package-lock.json        корень; workspaces: ["tools/openapi"]
  tools/openapi/package.json             openapi-typescript + typescript 5.9; скрипты generate и check
  tools/lint-probe/{pass,fail}.ts        пробные функции для пределов сложности и вложенности
  openapi/api.json                       копия схемы из бэкенда
  docker-compose.yml  Makefile  README.md
  index.html                             <meta name="viewport"> (B23), favicon, <div id="root">
  vite.config.ts  tsconfig.json  tsconfig.app.json  tsconfig.node.json
  .oxlintrc.json  .prettierrc  .prettierignore  .gitignore
  .env                                   VITE_REVERB_APP_KEY (открытый ключ)
  public/favicon.ico
  playwright.config.ts
  e2e/                                   сценарии Playwright, fixtures.ts
  src/
    main.tsx                             StrictMode, QueryClientProvider, RouterProvider, styles/app.css
    router.tsx                           таблица маршрутов, каркасы, охранники
    vite-env.d.ts
    api/schema.d.ts                      сгенерировано, руками не править
    api/client.ts                        openapi-fetch: XSRF-заголовок, повтор после 419, ApiError
    api/errors.ts  api/keys.ts  api/types.ts
    api/{session,profile,dialogs,messages}.ts     запросы и мутации по областям
    session/                             useMe, RequireAuth, GuestOnly
    realtime/echo.ts  realtime/types.ts
    lib/datetime.ts  lib/birthdate.ts  lib/cookies.ts
    layouts/AppLayout.tsx                шапка, меню, блок сообщений, окно подтверждения
    components/                          FormInput, PrimaryButton, SecondaryButton, LinkButton, SearchBar,
                                         Toasts, ConfirmDialog, BirthdateSelect
    components/layout/                   HeaderProfile, ProfileMenu, MobileMenu
    components/auth/                     LoginForm, RegisterForm
    components/dialog/                   DialogItem, DialogHeader, MessageList, MessageItem, SendMessage, dialogReducer.ts
    pages/                               About, NotFound, Forbidden, ErrorPage, auth/AuthPage,
                                         profile/{ProfilePage,DeletedProfile,EditPage,SettingsPage},
                                         dialogs/{DialogsPage,DialogPage}
    styles/                              app.css, variables.css, base.css
    assets/images/  assets/fonts/Roboto-Regular.ttf
    test/setup.ts
  dist/                                  результат vite build, не в git; его читает nginx бэкенда
```

`social-frontend/docker-compose.yml` (сервисы запускаются по требованию, `docker compose run --rm`):

```yaml
services:
  node:
    image: node:26.15-trixie-slim
    user: node                              # uid 1000 = пользователь хоста [✔ id -u]
    working_dir: /app
    volumes: [".:/app"]
    ports: ["127.0.0.1:5173:5173"]
    networks: [backend]
  playwright:
    image: mcr.microsoft.com/playwright:v1.66.1-noble
    user: "1000:1000"                       # [?] проверить, что браузеры в образе запускаются от этого uid
    working_dir: /app
    volumes: [".:/app"]
    environment: { HOME: /tmp, E2E_BASE_URL: "https://e2e.social.local" }
    ipc: host
    networks: [backend]
networks:
  backend:
    name: social_local                      # сеть compose бэкенда [✔ docker network ls]
    external: true
```

Контейнеры фронтенда сидят в сети бэкенда и находят nginx по именам `social.local` и `e2e.social.local` (алиасы из 4.4). Без запущенного бэкенда сеть не существует, и compose скажет об этом прямо.

`vite.config.ts`:

```ts
const backend = { target: 'https://social.local', changeOrigin: true, secure: false };

export default defineConfig({                // defineConfig — из 'vitest/config', иначе ключ test не пройдёт типы
  plugins: [react()],
  resolve: { alias: { '@': `${import.meta.dirname}/src` } },
  server: {
    host: true, port: 5173, strictPort: true,
    allowedHosts: ['social.local'],          // иначе Vite отклоняет запросы с этим именем хоста
    proxy: {
      '/api': backend,
      '/broadcasting': backend,
      '/storage': backend,
      '/images': backend,
      '^/app/': { ...backend, ws: true },    // WebSocket Reverb
    },
  },
  build: { outDir: 'dist', sourcemap: true },
  test: { environment: 'jsdom', setupFiles: ['src/test/setup.ts'], include: ['src/**/*.test.{ts,tsx}'] },
});
```

Разработка:
- Dev-сервер открывается как `http://social.local:5173` (имя уже есть в `/etc/hosts` хоста, порт проброшен на `127.0.0.1`).
- **Самоподписанный сертификат бэкенда:** `secure: false` отключает его проверку в прокси (срок сертификата — 1 день, он почти всегда просрочен). `changeOrigin: true` ставит заголовок `Host: social.local`, по нему nginx выбирает блок `server`.
- **Cookie:** бэкенд ставит их с `Domain=social.local` и без `Secure` — браузер принимает их на `http://social.local:5173` без переписывания. `SESSION_DOMAIN` и `.env` не меняются. Если когда-нибудь включат `SESSION_SECURE_COOKIE`, dev-серверу понадобится HTTPS (`server.https`).
- **CSRF:** по HTTP браузер не шлёт `Sec-Fetch-Site`, работает ветка с `X-XSRF-TOKEN` (3.3) — dev-режим заодно проверяет её.
- **HMR:** сокет Vite идёт на тот же хост и порт, что и страница; настройки `server.ws` не нужны. Прокси `^/app/` с ним не пересекается.
- Echo настраивается от текущего адреса страницы (`wsHost: location.hostname`, порт и TLS — из `location`), поэтому один и тот же код работает на 5173, 8444 и 443.

`.oxlintrc.json` (сверить со схемой `node_modules/oxlint/configuration_schema.json`):

```json
{
  "plugins": ["react", "typescript", "jsx-a11y"],
  "categories": { "correctness": "error", "suspicious": "warn" },
  "rules": {
    "complexity": ["error", { "max": 10 }],
    "max-depth": ["error", { "max": 5 }],
    "react/rules-of-hooks": "error",
    "react/exhaustive-deps": "error"
  }
}
```

Скрипты `package.json`: `dev` (`vite`), `build` (`tsc -b && vite build`), `typecheck` (`tsc -b`), `lint` (`oxlint --deny-warnings src e2e`), `lint:probe` (`oxlint tools/lint-probe/pass.ts && ! oxlint tools/lint-probe/fail.ts`), `format`, `format:check`, `test` (`vitest run`), `api:types` и `api:check` (скрипты воркспейса `tools/openapi`), `e2e` (`playwright test`), `check` (typecheck + lint + lint:probe + format:check + api:check + test).
`tools/lint-probe/pass.ts` — функция со сложностью 10 и функция с вложенностью 5; `fail.ts` — со сложностью 11 и с вложенностью 6. `lint:probe` ловит случай, когда правила пропали из конфигурации или изменили поведение после обновления линтера.

TypeScript — три файла, как в шаблоне `create-vite`: `tsconfig.json` только со ссылками; `tsconfig.app.json` для `src` (`target es2023`, `lib [ES2023, DOM, DOM.Iterable]`, `module esnext`, `moduleResolution bundler`, `jsx react-jsx`, `strict`, `noEmit`, `skipLibCheck`, `verbatimModuleSyntax`, `erasableSyntaxOnly`, `noUnusedLocals`, `noUnusedParameters`, `noUncheckedIndexedAccess`, `types ["vite/client"]`, `paths {"@/*": ["./src/*"]}`); `tsconfig.node.json` для `vite.config.ts`, `playwright.config.ts` и `e2e/` (те же строгие флаги, `types ["node"]`). Каталог `tools/` в проверку типов не входит.
Prettier не трогает `src/api/schema.d.ts`, `openapi/`, `dist/`.

### 4.6. Тесты

**PHP (шаг 0.2).** Отдельные база `social_test` и индекс `messages_test`:
- в `phpunit.xml` переменные заданы элементами `<server>`, а не `<env>`: контейнер передаёт значения `.env` через `$_SERVER`, Laravel читает его первым, а `<env force="true">` в PHPUnit 13 меняет только `putenv` и `$_ENV` `[✔ исходник PhpHandler, 2026-12-26]`. Там же `QUEUE_CONNECTION=sync`, `BROADCAST_DRIVER` и `LOG_CHANNEL` = `null`: тесты не зависят от RabbitMQ и Logstash;
- в `tests/TestCase.php` — проверка в `setUp`: имя базы не `social_test` или индекс не `messages_test` → тест падает до первого запроса;
- создание: `docker compose exec db sh -c 'createdb -U "$POSTGRES_USER" social_test'`, затем миграции и индекс с подменой окружения (`-e DB_DATABASE=social_test -e ELASTICSEARCH_MESSAGES_INDEX=messages_test`). Перед ними — контроль подмены: `docker compose exec -e XDEBUG_MODE=off -e DB_DATABASE=social_test app php artisan tinker --execute='echo DB::connection()->getDatabaseName();'` должно вывести `social_test`;
- тесты сами создают и удаляют свои строки (`forceDelete` в `tearDown`), `RefreshDatabase` не используют — сидирование тестовой базе не нужно;
- файлы: `Storage::fake` в `TestCase`, а `UserFactory` в тестах ставит стандартный аватар. Раньше каждый прогон скачивал картинки из интернета и складывал их в рабочую папку аватаров. Весь набор теперь идёт около 5 секунд.

Новые эндпоинты покрываются Feature-тестами в `tests/Feature/Api/`. Тесты старых страниц (`assertViewIs` и другие) не трогаются до шага 7.1: они охраняют старый интерфейс.

**Vitest.** Что тестировать: `api/client.ts` (каждая ветка ошибок), `lib/*`, охранники маршрутов, `dialogReducer` (там B10–B13), расчёт смещения списков (B12), компоненты с логикой — блок сообщений, окно подтверждения, формы, элемент диалога, выделение сообщений. Прокрутку jsdom не проверяет — она в Playwright.

**Playwright: восемь сценариев.**

| № | Сценарий | Что ловит |
|---|---|---|
| 1 | Регистрация → профиль → выход → вход с неверным и верным паролем → после перезагрузки страницы пользователь остаётся вошедшим | cookie сессии, регенерация, CSRF после смены сессии |
| 2 | Адреса: гость на `/dialogs` → `/login?next=/dialogs` → после входа возврат на `/dialogs`; `/` → `/profile`; `/profile/view?id=N` → `/profile/N`; `/dialog?id=N` → `/dialogs/N`; несуществующий адрес → 404 | охранники, редиректы nginx, fallback |
| 3 | Профили: чужой публичный, скрытый, удалённый, несуществующий id; редактирование своего с загрузкой JPEG — изменения видны после перезагрузки; SVG отклонён | видимость на сервере, multipart, запрет SVG |
| 4 | Настройки: смена видимости и пароля (вход с новым паролем); удаление профиля → экран удалённого → восстановление | POST вместо GET, код `account_deleted` |
| 5 | Список диалогов: догрузка при прокрутке, удаление с подтверждением (No и Yes), restore, переход в диалог | бесконечный список, смещение после удаления |
| 6 | Диалог: прокрутка вверх догружает и сохраняет позицию; отправка кнопкой и по Enter; поиск находит сообщение, Cancel возвращает список; выделить два сообщения и удалить — их нет и после перезагрузки | прокрутка, Elasticsearch, режимы шапки |
| 7 | Real-time: два контекста браузера, сообщение первого появляется у второго без перезагрузки | Reverb, авторизация канала, имя канала |
| 8 | Защита: POST на `/api/messages/send` с `Sec-Fetch-Site: cross-site` и без токена → 419; гость на `/api/me` → 401; чужой диалог → экран «нет доступа» | CSRF, коды ошибок |

- **Где бежит:** сервис `playwright` (4.5), адрес `https://e2e.social.local`, `ignoreHTTPSErrors: true`, один воркер, трассировка при падении. Проверяется та же сборка `dist`, что уйдёт на основной адрес.
- **Откуда данные:** команда `php artisan e2e:reset` в контейнере `app-e2e` пересоздаёт базу `social_e2e` (`migrate:fresh`), запускает `database/seeders/E2eSeeder.php`, пересоздаёт индекс `messages_e2e`, очищает кэш в Redis-базе 11 (счётчики лимитов). Сидер детерминированный: пользователи с фиксированными email на домене `e2e.test` и общим тестовым паролем (константа сидера, она же в `e2e/fixtures.ts`; учётные данные существуют только в базе `social_e2e`). Набор: читатель с 25 диалогами и диалогом на 60 сообщений с уникальным словом для поиска; пара собеседников для отправки и real-time; пользователь для удаления сообщений и диалогов; пользователь для настроек и удаления профиля; публичный, приватный, невидимый и удалённый профили. Сценарии меняют только данные своих пользователей и не зависят от порядка; регистрация берёт уникальный email. Диалоги создаёт только сидер: создания диалога в интерфейсе нет (B29 вне рамок).
- **Как не задеть рабочую БД:** отдельный контейнер `app-e2e` с жёстко заданными базой, индексом, базами Redis и именем cookie; `e2e:reset` отказывается работать, если окружение не `e2e`, база не `social_e2e` или индекс не `messages_e2e` (на это есть PHP-тест); счётчики id в `social_e2e` начинаются с 1 000 000, чтобы имена каналов Reverb не совпадали с рабочими. Контроль: число строк в `users`, `dialogs`, `messages` рабочей базы до и после прогона одинаково.
- **Запуск:** бэкенд `make e2e-up` (поднять `app-e2e`, сбросить данные) → фронтенд `make build` → `make e2e` (сначала вызывает `make -C ../social e2e-reset`).

### 4.7. Команды

```bash
# бэкенд, /home/egor/Projects/social
make check                 # lint + test + openapi-check — проверка каждого шага бэкенда (цели test, openapi-check, check появляются в шагах 0.2 и 1.1)
make lint                  # cs-check + phpcs + phpstan
make cs-fix                # автоисправление стиля
make test                  # php artisan test в базе social_test
make openapi               # перегенерировать docs/openapi.json
make e2e-up | e2e-reset | e2e-down
docker exec -e XDEBUG_MODE=off social-app php artisan route:list
docker compose restart web             # после правки конфигурации nginx
docker compose restart queue reverb    # после правки PHP-кода

# фронтенд, /home/egor/Projects/social-frontend (все цели запускают контейнер node)
make install               # npm ci
make dev                   # http://social.local:5173
make check                 # typecheck + lint + lint:probe + format:check + api:check + test
make build                 # dist/ → https://social.local:8444
make api-sync              # забрать схему из ../social и перегенерировать типы
make api-check             # копия схемы совпадает с бэкендом, типы совпадают с копией
make e2e                   # Playwright на https://e2e.social.local
```

### 4.8. Ручной чек-лист

Новый интерфейс: до переключения `https://social.local:8444`, после — `https://social.local`. Пароль сид-пользователей рабочей БД — значение по умолчанию из `database/factories/UserFactory.php:33`.

1. Вход: неверный пароль — ошибка; верный — профиль; `/login` вошедшим — профиль; `/dialogs` гостем — вход и возврат.
2. Регистрация: пустые поля, несовпадение паролей, дата в будущем, 31 февраля, занятый email, успех.
3. Профиль: свой; чужой `/profile/N`; чужой со скрытой видимостью; чужой удалённый; `/profile/abc` и несуществующий id — 404.
4. Редактирование: имя, дата, about, аватар JPEG до 2 МБ; файл больше 2 МБ и SVG — ошибка.
5. Настройки: видимость; email; смена пароля (неверный текущий, короткий новый, несовпадение, успех); удаление профиля — экран удалённого — восстановление с сообщением.
6. Диалоги: список; догрузка при прокрутке; удаление с подтверждением — Yes и No; restore; переходы в диалог и в профиль; пользователь без диалогов.
7. Диалог: загрузка; прокрутка вверх с сохранением позиции; отправка кнопкой и по Enter; поиск с результатами и без, догрузка результатов, Cancel; выделение, счётчик, снятие выделения, удаление; чужой диалог — «нет доступа»; пустой диалог.
8. Шапка: попап и ссылки My profile, Edit profile, Settings, Log out; мобильное меню при ширине до 768px.
9. Real-time: два браузера, сообщение приходит без перезагрузки.
10. `/about`; заголовки вкладок по шаблону `{title} | VK`.
11. Старые адреса: `/profile/view`, `/profile/view?id=N`, `/dialog?id=N` ведут на новые.

Старый интерфейс (`https://social.local` до переключения) — после каждого шага этапа 1 и после шагов 2.1–2.4: вход и выход; регистрация; профиль; сохранение профиля с аватаром; сохранение настроек; список диалогов с догрузкой, удаление и restore; диалог: отправка, поиск, удаление сообщений.

---

## 5. Этапы

### Действия пользователя

Сделано:
- [x] **П1** Ветка `codestyle` влита (2026-12-26): `master`, `origin/master` и `react_ts_migration` на `b7f7c7c`, рабочее дерево одно. Вместе с ней пришли файлы Elasticsearch, `make lint`, PHPStan level 9.
- [x] **П2** Репозиторий фронтенда создан (2026-12-26): `/home/egor/Projects/social-frontend`, ветка `react_ts_migration`, приватный на GitHub.

Предстоит:
- [x] **П3** `docs/` закоммичен (2026-12-26).
- [x] **П4** (выполнила сессия 2026-12-26) До шага 0.2 запустить остановленные сервисы: `docker compose up -d elasticsearch rabbitmq`. Elasticsearch нужен тестам поиска, RabbitMQ — отправке сообщений и шагу 2.2.
- [ ] **П5** После каждого шага: просмотреть diff, выполнить выданные сессией `git add`, `git commit`, `git push`.
- [x] **П6** Шаг 2.3: добавить в `.env` переменные Reverb (имена в 4.4), пересоздать контейнеры командой из шага.
- [x] **П7** Шаг 2.4: принять в браузере сертификат для `https://social.local:8444`.
- [ ] **П8** Шаг 2.5, по желанию: строка `127.0.0.1 e2e.social.local` в `/etc/hosts`, чтобы открывать стенд e2e в браузере. Playwright она не нужна.
- [x] **П9** Шаг 6.1: приёмка нового интерфейса по чек-листу 4.8 и решение о переключении.
- [x] **П10** Шаг 6.2: коммит переключения; при проблемах — откат (раздел 6).
- [x] **П11** После этапа 7 — слияние веток `react_ts_migration` в обоих репозиториях.
- [x] **П12** Вопросы раздела 7 решены (2026-12-26).

### Правила этапов

- Пометки: **[Б]** — бэкенд, ветка `react_ts_migration` в `/home/egor/Projects/social`; **[Ф]** — фронтенд, ветка `react_ts_migration` в `/home/egor/Projects/social-frontend`; **[П]** — действие пользователя.
- **Проверка шага [Б]:** `make check` (внутри `make lint` — PHP-CS-Fixer, PHPCS, PHPStan level 9, — затем `make test` и `make openapi-check`) плюс проверки из шага. До шага 0.2 — только `make lint`, до шага 1.1 — `make lint` и `make test`.
- **Проверка шага [Ф]:** `make check` и `make build` плюс проверки из шага.
- Шаг закрыт, когда проверки зелёные, чекбокс и журнал обновлены, команды коммита выданы пользователю.
- Ручные пункты чек-листа 4.8 выполняет пользователь, если у сессии нет браузера; сессия заранее проверяет то же запросами `curl`, где это возможно.
- Порядок: этапы 1 и 2 — до этапа 3 (типы и прокси dev-сервера зависят от них). Шаги [Б] и [Ф] разных этапов можно вести параллельно, если зависимости шага выполнены.
- До шага 6.2 действуют три правила из 3.1.

### Этап 0. Подготовка

- [x] **0.1 [Б] Резервная копия сборки старого интерфейса.** Бандлы не в git, владелец root, пересобрать их можно только на Node 14. `docker exec social-app tar czf storage/app/legacy-frontend.tar.gz public/js public/css public/images public/fonts public/mix-manifest.json`. Проверка: `docker exec social-app tar tzf storage/app/legacy-frontend.tar.gz` показывает 7 JS и 4 CSS. Коммита нет (`/storage/app` в `.gitignore`).
- [x] **0.2 [Б] Отдельная база и индекс для PHP-тестов** (4.6). Файлы: `phpunit.xml`, `tests/TestCase.php`, `tests/Feature/{MessageIndexTest,ProfileTest}.php`, `database/factories/UserFactory.php`, `Makefile` (цели `test`, `test-db-install`), `readme.md`. Проверка: `make lint`; `make test` зелёный; число строк в `users`, `dialogs`, `messages` рабочей базы до и после одинаково; с испорченным именем базы в `phpunit.xml` тесты падают на проверке из `TestCase`. Коммит: `Isolate PHP tests in a separate database and Elasticsearch index`.
- [ ] **0.3 [Б] Базовая линия.** `make lint` и `make test` зелёные; чек-лист 4.8 (старый интерфейс) пройден, расхождения с 2.13 дописаны в 2.13. Коммита нет, только запись в журнале. Сделано 2026-12-26: `make lint` и `make test` зелёные; запросами проверены вход, все страницы, порции диалогов и сообщений, поиск, статика. Осталось пользователю: отправка, удаление, сохранение профиля и настроек в браузере.

### Этап 1. Бэкенд: контракт API

Каждый шаг: Feature-тесты на новое поведение, `make openapi`, ручная проверка старого интерфейса по 4.8.

- [x] **1.1 [Б] Схема OpenAPI существующего API.** `composer require --dev dedoc/scramble:^0.13.55`; `config/scramble.php` (`export_path` → `docs/openapi.json`); цели `openapi`, `openapi-check`, `check` в `Makefile`. Довести вывод Scramble до таблицы 2.4: модель ресурса задаётся PHPDoc `@property-read` там, где её не найти по имени класса (`Owner`, `Partner`, `MessageSent`); nullable-поля (`Dialog.message`, `Message.readAt`, даты рождения, `deletedAt`) размечаются `@var`; верхнеуровневые `partner`, `owner`, `status` должны попасть в схему. Поведение кода не меняется. Файлы: `composer.json`, `composer.lock`, `config/scramble.php`, `app/Http/Resources/*`, при необходимости PHPDoc в `app/Http/Controllers/Api/*`, `Makefile`, `docs/openapi.json`. Проверка: каждый из десяти эндпоинтов из 4.2 описан с параметрами запроса, полями и nullable как в 2.4; `/docs/api` открывается. Коммит: `Generate OpenAPI schema with Scramble`. Отступление от плана: поля `status` в схеме нет (Scramble его не видит, SPA его не читает, у ответов-списков его и на деле нет). Приёмы для следующих шагов: пользователя брать через `BaseApiController::currentUser()`, иначе в схеме появится лишний `null`; у ресурса, имя которого не совпадает с моделью, писать `@property Модель $resource`; нестандартные типы полей и правил — комментарий `/** @var … */` над элементом; параметры без `FormRequest` — атрибут `#[BodyParameter]`; ответ не 200 — явно через `->response()->setStatusCode()`.
- [x] **1.2 [Б] Ответы API всегда JSON, лимиты.** `app/Exceptions/Handler.php`: `shouldReturnJson` возвращает `true` для `api/*`. `app/Http/Middleware/RedirectIfDeleted.php`: для `api/*` — 403 `{message, code: "account_deleted"}` (B26). `app/Providers/RouteServiceProvider.php`: лимиты `api` и `auth`; в `app/Http/Kernel.php:45` `throttle:60,1` → `throttle:api`. Проверка: гость на `/api/dialogs/chunk` без заголовка `Accept` получает 401 JSON; удалённый пользователь — 403 с кодом. Коммит: `Return JSON errors on API routes and raise the rate limit`.
- [x] **1.3 [Б] CSRF для API (B1).** Группа `api` в `app/Http/Kernel.php:42-47`: добавить `AddQueuedCookiesToResponse` (перед `StartSession`; нужен cookie из очереди, например сбросу remember-cookie при выходе) и `VerifyCsrfToken` (после `StartSession`). `config/session.php:199`: `same_site` → `'lax'`. Маршрут `GET /api/csrf-cookie` → 204. Проверка: старый интерфейс — отправка сообщения, удаление диалога, сохранение профиля и настроек; в DevTools у запросов есть `X-XSRF-TOKEN`; `curl` с cookie сессии из браузера, заголовком `Sec-Fetch-Site: cross-site` и без токена на POST `/api/messages/send` получает 419. Откат отдельно от остального: убрать строку из `Kernel.php`. Коммит: `Enable CSRF protection for API routes`.
- [x] **1.4 [Б] Вход, регистрация, выход, текущий пользователь (B2, B17, B19).** `app/Http/Controllers/Api/AuthController.php` (`login`, `register`, `logout`, `me`), `app/Http/Requests/User/LoginRequest.php`; создание пользователя вынести в сервис, общий с `Auth/RegisterController`. Порядок работы с сессией — 3.3. `User` получает `id` и `deletedAt`. `RegisterRequest`: правило `unique:users,email` (B17). Старые `LoginController@authenticate` и `@logout` получают `regenerate()` и `invalidate()` (B19) — старому интерфейсу это не мешает. Файлы: перечисленные, `routes/api.php`, `app/Http/Resources/User.php`, `tests/Feature/Api/AuthTest.php`, `tests/Feature/RegisterTest.php`. Проверка: тесты на 200, 201, 204, 401, 422 (неверный пароль, занятый email), 429; удалённый пользователь входит и получает `deletedAt`. Коммит: `Add JSON authentication endpoints`. Уточнение: `Auth::attempt` и `Auth::login` сами пересоздают id сессии и CSRF-токен `[✔ SessionGuard::updateSession]`, явный `regenerate()` не нужен; из B19 реальными были только выход без `invalidate()` и отсутствие лимита. На старом `/auth/authenticate` лимита по-прежнему нет, маршрут удаляется шагом 7.1.
- [x] **1.5 [Б] Профиль: просмотр по id, удаление, восстановление (B2, B6, B22).** `GET /api/profiles/{id}`, `POST /api/profile/delete`, `POST /api/profile/restore` (без `deleted`) в `app/Http/Controllers/Api/ProfileController.php`. Сообщение о восстановлении показывает клиент, сервер его не передаёт. Кэша HTML, как в `app/Helpers/User/Deleted.php`, здесь нет (B6). Файлы: контроллер, `routes/api.php`, `tests/Feature/Api/ProfileTest.php`. Проверка: тесты на свой профиль, чужой с каждым режимом видимости, удалённый, 404; после удаления `dialogs/chunk` отвечает 403 `account_deleted`, после восстановления — 200. Коммит: `Add profile view, delete and restore endpoints`.
- [x] **1.6 [Б] Валидация профиля: даты, email, SVG.** B18: несуществующая дата — ошибка 422 по ключу `date` в `RegisterRequest` и `EditSaveRequest` (проверка `checkdate` до `DateOfBirth::getDate`); тесты `tests/Feature/RegisterTest.php:134` и `tests/Feature/ProfileTest.php:175`, которые сейчас считают исключение нормой, переписать. B9: сначала проверить, есть ли SVG среди загруженных (файлы в `storage/app/public/images/avatars` и значения `users.avatar`), и сообщить пользователю; на 2026-12-26 в каталоге 368 файлов, все `.jpg` `[✔]`. Затем убрать `allow_svg` из `app/Http/Requests/User/EditSaveRequest.php:35` и `svg` из `Avatar::MIME_TYPES` (`app/Helpers/User/Avatar.php:9`). B16, B17: в `SettingsSaveRequest` `email` — необязательный и уникальный, кроме своего; пустое значение — «не менять»; значение, равное обфусцированному текущему адресу, по-прежнему значит «не менять» (так шлёт старый интерфейс; ветка убирается шагом 7.1); `app/Utils/Email.php` не возвращает `null` для доменов из трёх частей. Проверка: тесты на каждое правило; пункты 2, 4, 5 чек-листа на старом интерфейсе. Коммит: `Validate birth dates and emails, reject SVG avatars`.
- [x] **1.7 [Б] Метаданные диалога.** `GET /api/dialogs/{id}` (`whereNumber`), ресурс `DialogDetails`; имя канала считает один метод, им же пользуются `app/Events/MessageSent.php` и `MessagesController@send` (B3). Файлы: `app/Http/Controllers/Api/DialogsController.php`, `app/Http/Resources/DialogDetails.php`, `app/Models/Dialog.php`, `app/Events/MessageSent.php`, `routes/api.php`, `tests/Feature/Api/DialogTest.php`. Проверка: тесты на свой диалог с копией у собеседника и без неё, чужой (403), удалённый и несуществующий (404), пару id разной разрядности. Коммит: `Add dialog details endpoint`.

Готово, когда: в `docs/openapi.json` весь контракт 4.2, старый интерфейс работает как раньше.

### Этап 2. Бэкенд: инфраструктура

- [x] **2.1 [Б] Убрать кэш nginx (B27).** Из `deploy/docker/nginx/site.conf` удалить `fastcgi_cache_path`, `fastcgi_cache_key` (строки 2–3 и комментарий в строке 1), `fastcgi_ignore_headers`, `fastcgi_cache`, `fastcgi_cache_valid` (строки 67–69). `docker compose restart web`. Проверка: `docker exec social-nginx nginx -t`; старый интерфейс открывается. Коммит: `Remove FastCGI cache from nginx`.
- [x] **2.2 [Б] Воркер очереди (B4).** Сервис `queue` (4.4), `restart: always` для `rabbitmq`. До запуска посмотреть, сколько заданий накопилось (`docker compose exec rabbitmq rabbitmqctl list_queues`): воркер выполнит их все, индексация от повтора не страдает. Проверка: отправленное в старом интерфейсе сообщение находится поиском; `docker compose logs queue` показывает выполненные задания индексации. Задания рассылки событий до шага 2.3 падают (ключ Pusher пуст) — шаги 2.2 и 2.3 делать подряд. Коммит: `Add queue worker service`.
- [x] **2.3 [Б] Reverb (B4).** `composer require laravel/reverb:^1.15`; команду `reverb:install` не запускать; `config/reverb.php` публиковать, только если значений пакета по умолчанию не хватит `[?]`; `config/broadcasting.php`: соединение `reverb` по образцу `vendor/laravel/framework/config/broadcasting.php`, `default` — `env('BROADCAST_CONNECTION', env('BROADCAST_DRIVER', 'null'))`, чтобы до правки `.env` ничего не изменилось; сервис `reverb`; `.env.example`: переменные из 4.4 со значением открытого ключа. Проксирование WebSocket через nginx добавляет шаг 2.4. Пользователь — П6, затем `docker compose up -d app queue reverb`. Проверка: `docker compose logs reverb` — сервер слушает 8080; после отправки сообщения в логе `queue` нет упавших заданий; тест на имя канала события. Полная проверка доставки — шаг 4.7. Коммит: `Add Laravel Reverb broadcasting`.
- [x] **2.4 [Б] Адрес для SPA в nginx.** Сниппеты `common.conf`, `security-headers.conf`, `legacy.conf`, `spa.conf`, `reverb.conf` (подключён в оба блока); `site.conf` с блоками SPA (8444) и старого интерфейса (443); в compose у `web` — порт 8444, том `/spa`, каталог сниппетов, алиасы сети. До пересоздания контейнера: `mkdir -p ../social-frontend/dist`. Затем `docker compose up -d web`. Проверка: `nginx -t`; `https://social.local` — старый интерфейс без изменений; `curl -sk https://social.local:8444/api/me` → 401 JSON; `curl -skI 'https://social.local:8444/profile/view?id=5'` → 302 на `/profile/5`; `/dialog?id=12` → `/dialogs/12`; аватар по `https://social.local:8444/storage/…` отдаётся. Коммит: `Add SPA preview server to nginx`.
- [x] **2.5 [Б] Стенд e2e.** Сервис `app-e2e`, блок `server` для `e2e.social.local`, база `social_e2e`; `app/Console/Commands/E2e/Reset.php` (`e2e:reset` с отказом вне стенда), `database/seeders/E2eSeeder.php` (набор из 4.6), цели `e2e-up`, `e2e-reset`, `e2e-down` в `Makefile`, тест на отказ. Проверка: `docker compose exec app php artisan e2e:reset` в рабочем контейнере отказывается; после `make e2e-up` число строк в рабочих таблицах прежнее; `curl -sk --resolve e2e.social.local:443:127.0.0.1 https://e2e.social.local/api/me` → 401; вход сид-пользователем через `curl` проходит. Коммит: `Add isolated e2e environment with seed data`.

Готово, когда: сообщения индексируются и рассылаются, на `:8444` отвечает блок SPA, стенд e2e поднимается и сбрасывается, рабочие данные не тронуты.

### Этап 3. Фронтенд: каркас

- [x] **3.1 [Ф] Инструменты (B23 — `<meta name="viewport">` в `index.html`).** Файлы: `package.json`, `package-lock.json`, `tools/openapi/package.json`, `tools/lint-probe/{pass,fail}.ts`, `docker-compose.yml`, `Makefile`, `index.html`, `vite.config.ts`, `tsconfig.json`, `tsconfig.app.json`, `tsconfig.node.json`, `.oxlintrc.json`, `.prettierrc`, `.prettierignore`, `.gitignore`, `.env`, `src/main.tsx` (заготовка), `src/vite-env.d.ts`, `src/test/setup.ts`, один пробный тест, `README.md`. Версии — 4.1. Проверка: `make install`, `make check`, `make build` (появился `dist/index.html`). **Пределы линтера:** `npx oxlint tools/lint-probe/fail.ts` завершается с ненулевым кодом, в выводе ошибка `complexity` у функции со сложностью 11 и ошибка `max-depth` у функции с вложенностью 6; `npx oxlint tools/lint-probe/pass.ts` (сложность 10, вложенность 5) завершается с кодом 0; `npm run check` падает, если пробную функцию из `fail.ts` перенести в `src/`. Dev-режим: `http://social.local:5173` открывается, правка файла применяется без перезагрузки, `curl http://social.local:5173/api/me` → 401 JSON. Сборка видна на `https://social.local:8444/`. Коммит: `Scaffold Vite, React and TypeScript toolchain`.
- [x] **3.2 [Ф] Типы и клиент API.** `make api-sync`; `src/api/client.ts`: `baseUrl: '/api'`, `credentials: 'same-origin'`, `Accept: application/json`, `X-XSRF-TOKEN` из cookie перед каждым не-GET, после 419 — `GET /api/csrf-cookie` и один повтор, любой не-2xx → `ApiError {status, code, message, errors}`, сетевая ошибка и ответ не JSON → `ApiError` с общим текстом (B24), `FormData` уходит как есть. Файлы: `openapi/api.json`, `src/api/{schema.d.ts,client.ts,errors.ts,keys.ts,types.ts}`, `src/lib/cookies.ts`, тесты. Проверка: тест на каждую ветку; `make api-check`. Коммит: `Add generated API types and API client`.
- [x] **3.3 [Ф] Каркас приложения.** `src/router.tsx` со всеми маршрутами из 3.4 (экраны этапа 4 — заглушки), `QueryClientProvider` (без повторов для 4xx, без перезапроса списков при возврате фокуса), `session/` (`useMe` на `GET /api/me`, `RequireAuth`, `GuestOnly`, правило для удалённого профиля), `AppLayout` (логотип, `HeaderProfile`, `ProfileMenu`, `MobileMenu`, содержимое), блок сообщений на всех страницах (B25) с автоочисткой через 5 с, окно подтверждения с оформленной кнопкой «No» и промисом, который завершается всегда (B14), `LinkButton`, страницы `About` (публичная, без общего каркаса, как сейчас), `NotFound`, `Forbidden`, `ErrorPage`, заголовки вкладок, базовые стили из `resources/scss/main.scss` (`variables.css`, `base.css`; миксин `pseudo` и `%button-main` развернуть, `font: {}` расписать), картинки и шрифт из `resources/images` и `resources/fonts/Roboto` бэкенда (копии). Пункт меню Friends не переносится (B21). Проверка: тесты охранников (гость → `/login?next=`, вошедший на `/login` → `/profile`, удалённый → `/profile`), блока сообщений, подтверждения (Yes, No, закрытие); пункты 8 и 10 чек-листа на `:8444`. Коммит: `Add app shell with routing, session and layout`.

Готово, когда: `/about` и каркас проходят весь путь — dev-сервер, сборка, nginx на `:8444`, запрос `/api/me`.

### Этап 4. Фронтенд: экраны

Каждый шаг: компоненты, стили из соответствующего SCSS и SFC, тесты Vitest, пункт чек-листа 4.8 на `:8444`. Дефекты старого интерфейса исправляются сразу (номера в скобках).

- [x] **4.1 [Ф] Вход, регистрация, выход.** `pages/auth/AuthPage.tsx` с вкладками-маршрутами `/login` и `/register`, `LoginForm`, `RegisterForm`, `FormInput`, `PrimaryButton`, `BirthdateSelect`, `lib/birthdate.ts` (месяцы с исправленным «June» — B28, дни по длине месяца, годы с 1900); при ошибке поля и вкладка сохраняются; переход на `next` после входа; Log out в `HeaderProfile` (`POST /api/auth/logout`, очистка кэша). Ссылка «Forgot your password?» не переносится (B21). Тесты: переключение вкладок, отправка, показ ошибок 422, выход. Чек-лист: 1, 2. Коммит: `Add login and registration pages`.
- [x] **4.2 [Ф] Профиль.** `ProfilePage` для `/profile` и `/profile/:id`: аватар, имя, дата рождения в виде `DD MMM YYYY`, about, кнопка Edit profile у своего; скрытые поля просто отсутствуют; статус Online/Offline не переносится (B20); `DeletedProfile`: текст и для своего профиля кнопка Restore (`POST /api/profile/restore`) с сообщением «The profile has been restored.» (B22); заголовок вкладки с именем (B7), для удалённого — «(Deleted account)». Тесты: свой, чужой, без даты и about, удалённый свой и чужой, 404. Чек-лист: 3. Коммит: `Add profile page`.
- [x] **4.3 [Ф] Редактирование профиля.** `EditPage`: текущий аватар и выбор файла, имя, фамилия, дата, about; пустые значения уходят пустой строкой, а не `"null"`; успех — сообщение «Profile has been saved» и обновление кэша `['me']` из ответа. Заголовок секции и список секций с одним пунктом Main; пустая секция Other не переносится. Тесты: отправка с файлом и без, ошибки 422. Чек-лист: 4. Коммит: `Add profile editing page`.
- [x] **4.4 [Ф] Настройки.** `SettingsPage`: email, три режима видимости (подписи как в `Settings.vue`), смена пароля, Delete profile с подтверждением (`POST /api/profile/delete`). Поле email пустое, обфусцированный адрес — подсказка; пустое значение не меняет адрес (B15, B16). Два запроса, как сейчас; сообщение об успехе — только если прошли оба (B15). Клиентские проверки: подтверждение совпадает, текущий пароль задан, новый не равен текущему. Тесты: ветви смены пароля, удаление. Чек-лист: 5. Коммит: `Add settings page`.
- [x] **4.5 [Ф] Список диалогов.** `DialogsPage` на `useInfiniteQuery`: догрузка за 200px до конца страницы, пустой список — текст-заглушка (B5); смещение следующей порции — число загруженных диалогов, которые сервер ещё считает существующими, то есть без помеченных удалёнными (B12). `DialogItem`: аватар и имя собеседника, последнее сообщение до 190 символов, дата (`lib/datetime.ts`: сегодня `HH:mm`, этот год `DD MMM`, иначе `DD MMM YYYY`, локаль задана явно), удаление с подтверждением, restore, ссылки в диалог и в профиль. Тесты: форматы дат с фиксированным «сейчас», обрезка текста, удаление (Yes и No), restore, расчёт смещения. Чек-лист: 6. Коммит: `Add dialogs list page`.
- [x] **4.6 [Ф] Диалог.** `DialogPage`: метаданные из `GET /api/dialogs/{id}` (403 → «нет доступа», 404 → экран 404), заголовок вкладки «Messages from {имя}» (B7). `dialogReducer.ts`: режим (обычный, поиск, управление) и предыдущий режим, выделенные id, текст поиска; тесты на B10–B13. `MessageList` и `MessageItem`: входящие и исходящие с именем и аватаром (ссылки на профиль), время с полной датой в подсказке, пометка `(Upd)`, выделение кликом; догрузка при прокрутке вверх с сохранением позиции по разнице `scrollHeight`; прокрутка вниз при открытии, отправке и получении; при слиянии порций дубликаты по `id` отбрасываются; смещение учитывает отправленные, полученные и удалённые сообщения (B12); пустой диалог (B5). `DialogHeader`: Back, имя и аватар собеседника, кнопка поиска; поиск (`SearchBar`: Enter и кнопка Search, Cancel, подсветка при нуле результатов, догрузка результатов); управление (счётчик «N message(s)», снять выделение, удалить). Кнопки «звезда» и «спам» не переносятся. `SendMessage`: поле и кнопка, пустой текст не отправляется, Enter отправляет (решение 7.1), ошибка отправки — сообщение (B25). Чек-лист: 7. Коммит: `Add dialog page with messages, search and deletion`.
- [x] **4.7 [Ф] Real-time (B3, B4).** `realtime/echo.ts`: `configureEcho` с `broadcaster: 'reverb'`, ключом из `VITE_REVERB_APP_KEY`, хостом и портом из `location`, авторизацией канала на `/broadcasting/auth` с заголовком `X-XSRF-TOKEN` (у `pusher-js` для этого есть `channelAuthorization.headersProvider` `[✔ типы 8.6.0]`; проходит ли опция через типы `configureEcho` — проверить `[?]`); без ключа Echo не настраивается и ошибок нет. В `DialogPage` — `useEcho` на `channel` из метаданных, событие `.message-sent`, фильтр по `receiverMessage.dialogId`, добавление сообщения в кэш и прокрутка вниз; после первой отправки в диалоге без `channel` метаданные перечитываются. При выходе Echo отключается. Тесты: обработчик события (своё, чужое, дубликат). Чек-лист: 9, на `:8444` и на dev-сервере. Коммит: `Add real-time message delivery`.

Готово, когда: на `https://social.local:8444` работают все экраны и функции из 2.14, чек-лист 4.8 пройден целиком.

### Этап 5. Сквозные тесты

- [x] **5.1 [Ф] Playwright и первые сценарии.** `playwright.config.ts`, сервис `playwright` в compose, цель `make e2e`, `e2e/fixtures.ts` (пользователи сидера, вход через API с сохранением состояния), сценарии 1 и 2. Проверка: `make e2e` зелёный дважды подряд; число строк в рабочих таблицах не изменилось. Коммит: `Add Playwright setup and auth scenarios`.
- [x] **5.2 [Ф] Остальные сценарии.** Сценарии 3–8 из 4.6. Проверка: `make e2e` зелёный; упавший сценарий оставляет трассировку. Коммит: `Add Playwright scenarios for profiles, dialogs and real-time`.

### Этап 6. Переключение

- [x] **6.1 [Б][Ф][П] Приёмка.** Одновременно выполнено: `make check` в обоих репозиториях; `make api-check`; `make build` из закоммиченного состояния фронтенда; `make e2e`; чек-лист 4.8 пройден пользователем на `https://social.local:8444` (П9); копия из шага 0.1 на месте. Коммита нет.
- [x] **6.2 [Б] Переключение.** В `deploy/docker/nginx/site.conf` поменять местами порты: блок SPA — `listen 443 ssl http2 default_server`, блок старого интерфейса — `listen 8444 ssl http2`. `docker compose restart web`. `readme.md`: адрес нового интерфейса и порядок сборки. Проверка: `https://social.local` отдаёт SPA; пункты 1, 6, 7, 9, 11 чек-листа; `https://social.local:8444` — старый интерфейс (окно отката); `curl -skI https://social.local/auth/logout` отдаёт `index.html`, а не редирект Laravel. Коммит: `Switch the site to the React SPA`.
- [x] **6.3 [П] Проверка после переключения.** Пользователь подтверждает, что пункты из 6.2 прошли на основном адресе. Проблема — откат по разделу 6 и запись в журнал. Иначе сразу этап 7 (решение 7.1).

### Этап 7. Удаление старого интерфейса

- [x] **7.1 [Б] Код старого интерфейса.** Удалить: `resources/src`, `resources/scss`, `resources/views/{about,auth,dialog,profile,sections}`, `resources/fonts`, `webpack.mix.js`, `package.json`, `package-lock.json`; маршруты страниц из `routes/web.php`, в том числе GET `/auth/logout`, `/profile/delete`, `/profile/restore` (B2); `app/Http/Controllers/{AboutController,DialogsController,ProfileController}.php`, `app/Http/Controllers/Auth/{LoginController,RegisterController}.php`, `app/Helpers/User/Deleted.php` и его тест (B6), `resources/views/sections/messages.blade.php` вместе с остальными шаблонами (B8), `app/Http/Middleware/{RedirectIfAuthenticated,Ajax}.php` с алиасами `guest` и `ajax` в `app/Http/Kernel.php`; ветку «email равен обфусцированному» из шага 1.6. `Authenticate` и `RedirectIfDeleted` упростить до JSON. Тесты страниц (`AuthTest`, части `ProfileTest`, `DialogsTest`, `RegisterTest`) перенести на API-эндпоинты или удалить, если случай уже покрыт в `tests/Feature/Api/`. Статика: три картинки из 3.2 перенести в `public/images` и убрать `/public/images` из `.gitignore`; остальное в `resources/images` удалить; через контейнер удалить root-файлы `public/js`, `public/css`, `public/fonts`, `public/mix-manifest.json` и лишнее в `public/images`; убрать их строки из `.gitignore`; на хосте удалить `node_modules`. `.env.example`: убрать `MIX_PUSHER_*`, `PUSHER_*`, `BROADCAST_DRIVER`. `laravel/ui` и три контроллера без маршрутов удалить (решение 7.1). Проверка: `php artisan route:list` показывает только `/api/*`, `/broadcasting/auth` и маршруты Scramble; новый интерфейс работает; `make e2e`. Коммит: `Remove legacy Vue frontend and Blade pages`.
- [x] **7.2 [Б] Образ и установка.** `deploy/docker/app/Dockerfile`: убрать строки 7–10 (Node 14), пересобрать образ и пересоздать `app`, `queue`, `reverb`. `Makefile`: из `project-install` убрать `npm-install` и `npm-build`, добавить создание каталога сборки до `compose-up`. `readme.md`: установка двух репозиториев рядом. Проверка: `make check`; сайт и e2e работают на новом образе. Коммит: `Drop Node 14 from the app image and update install docs`.
- [x] **7.3 [Б] nginx.** Удалить блок старого интерфейса, `snippets/legacy.conf`, порт 8444 из compose; редиректы старых адресов 302 → 301. Проверка: `nginx -t`; пункт 11 чек-листа; `https://social.local:8444` не отвечает. Коммит: `Remove legacy nginx server and make redirects permanent`.
- [x] **7.4 [Б][Ф] Финальная проверка.** Поиск остатков (команда ниже) ничего не находит; `make check` в обоих репозиториях; `make e2e`; весь чек-лист 4.8; установка с нуля по `readme.md` обоих репозиториев. Удалить `storage/app/legacy-frontend.tar.gz`. Обновить этот файл. Коммит: `Update migration state`.

```bash
grep -rnE "vuex?|laravel-mix|moment|axios|MIX_|assertViewIs" . \
  --include=*.json --include=*.js --include=*.php --include=*.example \
  --exclude-dir=node_modules --exclude-dir=vendor --exclude-dir=storage --exclude-dir=docs
```

Готово, когда: в бэкенде нет Vue, Mix, Blade-страниц и Node 14; оба репозитория устанавливаются с нуля по своим `readme`.

---

## 6. Риски и откат

| № | Риск | Что делать |
|---|---|---|
| R1 | *Снят для нынешнего API шагом 1.1: ответы всех десяти эндпоинтов сверены со схемой.* Scramble выводит схему хуже, чем нужно: ресурсы читают модель через локальную переменную с `@var`, вложенный ресурс может быть `null`, `status` добавляется в конструкторе `AbstractResource` `[?]` | шаг 1.1 сверяет схему с 2.4 поле за полем; правка — PHPDoc у ресурсов и `@response` у методов; крайний случай — трансформер документа Scramble для отдельных схем. Пока схема не совпала с фактическими ответами, этап 3 не начинать |
| R2 | TypeScript 7 не переварит типы `openapi-fetch` или плохо поддержан в IDE `[?]` | `typescript@5.9.3` в корне; код не меняется |
| R3 | `openapi-typescript` не обновлялся с 2026-02 и привязан к TypeScript 5 | генератор изолирован в воркспейсе; замена на другой генератор затронет только `tools/openapi` и импорты типов |
| R4 | CSRF на `/api` ломает старый клиент | доводы в 3.3; ручная проверка в шаге 1.3; откат одной строкой |
| R5 | Изменение API ломает старый интерфейс до переключения | изменения только добавляющие; тесты старых страниц не трогаются до 7.1; чек-лист старого интерфейса после каждого шага этапа 1 |
| R6 | Потеря сборки старого интерфейса (не в git, владелец root) | копия из шага 0.1. Запасной путь `[?]`: сборка в `node:14-bullseye-slim` (`npm ci && npm run prod`) |
| R7 | Переключение разом: до шага 6.2 новым интерфейсом никто не пользуется на основном адресе | тот же билд на `:8444` с рабочими данными, e2e на той же сборке, приёмка 6.1, откат за секунды |
| R8 | Каталог `dist` создан Docker от root либо удалён и создан заново — nginx отдаёт пустоту | `mkdir` до шага 2.4; не удалять сам каталог; лечится `docker compose restart web` |
| R9 | Сертификат самоподписанный, выпускается на 1 день при старте `web` | прокси Vite — `secure: false`, Playwright — `ignoreHTTPSErrors`; браузеру нужно исключение отдельно для 443 и 8444; `wss` перестаёт работать вместе с сайтом — перезапуск `web` |
| R10 | Очередь: RabbitMQ остановлен или воркер держит старый код — отправка падает, индексация и события не выполняются | `restart: always`; перезапуск `queue` после правок PHP |
| R11 | `laravel/reverb` на PHP 8.5 не запускался `[?]` | без Reverb SPA работает, только без доставки в реальном времени: `BROADCAST_CONNECTION=log`, ключ во фронтенде пуст |
| R12 | Стенд e2e по ошибке смотрит в рабочую БД | три независимые защиты из 4.6 и контроль числа строк |
| R13 | Общие cookie у адресов 443, 8444 и 5173 | это задумано; выход на одном адресе разлогинивает остальные |
| R14 | Пагинация по смещению: новое сообщение сдвигает порции | дубликаты отбрасываются по `id`, смещение считается от состояния кэша (шаги 4.5, 4.6) |
| R15 | Предел сложности 10 считает `&&`, `??`, `?.` и тернарные операторы: компонент с условной разметкой упирается в предел | дробить компоненты и выносить условия в функции; правила не отключать |
| R16 | Копия схемы во фронтенде отстала от бэкенда | `make api-check` в приёмке 6.1 и перед шагами этапов 3–5, которые трогают API |
| R17 | Различия форматов дат moment и `Intl` (точка после месяца, локаль) | локаль задана явно, тесты на точные строки |
| R18 | Свежие мажорные версии (Vite 8, React Router 8, Vitest 5, TypeScript 7): примеры из старых статей не подходят | сверяться с типами в `node_modules` и документацией версии; эскизы из раздела 4 не считать проверенными |
| R19 | Файлы с владельцем root в `public/` | удалять через `docker exec social-app` |
| R20 | Окно отката: старый интерфейс на `:8444` сохраняет B2 (выход и удаление профиля GET-запросом) | окно короткое, окружение локальное; закрывается шагом 7.1 |

**Откат.**
- Шаг — `git revert` его коммита (выполняет пользователь). Шаги этапа 1 только добавляют API; поведение меняют 1.2 (JSON вместо редиректов на `/api/*`), 1.3 (CSRF) и 1.6 (валидация) — они откатываются независимо друг от друга.
- Этап 2: `docker compose stop queue reverb app-e2e`, вернуть `BROADCAST_CONNECTION`, revert коммитов, `docker compose up -d web`.
- Этапы 3–5: репозиторий фронтенда до шага 6.2 ни на что не влияет.
- **Переключение (6.2):** revert коммита и `docker compose restart web` — старый интерфейс снова на `https://social.local`. Это работает, пока не начат этап 7: Blade, маршруты `routes/web.php`, бандлы в `public/` на месте, API менялся только добавлением, редиректы старых адресов — 302.
- После этапа 7 возврат к Vue — revert коммитов этапа 7, распаковка копии из шага 0.1 (до её удаления в 7.4) либо пересборка по R6.
- Полный отказ от миграции: ветки `react_ts_migration` не вливать; остановить сервисы `queue`, `reverb`.

**Не проверено на 2026-12-26** (пакеты не устанавливались, ничего не собиралось и не запускалось, HTTP-запросы к приложению не делались):
- сборка и запуск нового тулчейна; dev-сервер с прокси на HTTPS-бэкенд, cookie и HMR на `http://social.local:5173`;
- TypeScript 7 с типами `openapi-fetch` и сгенерированной схемой; поддержка TypeScript 7 в IDE пользователя;
- поведение `complexity` и `max-depth` в установленном oxlint — подтверждается критерием шага 3.1;
- старый клиент в браузере после шага 1.3 (запросами проверен); общие ли cookie у `http://social.local:5173` и `https://social.local` в браузере пользователя;
- `laravel/reverb` на PHP 8.5; `queue:work` с драйвером RabbitMQ; авторизация канала через `headersProvider`; форма полезной нагрузки `MessageSent`;
- конфигурация nginx из 4.4 (переменные в `fastcgi_pass` и `proxy_pass`, порядок блоков `server`);
- образ Playwright под uid 1000; доступ контейнеров фронтенда к nginx через сеть `social_local`;
- дефекты с пометкой `[~]` в 2.13;
- как именно `php artisan test` и прямой `phpunit` читают окружение контейнера (шаг 0.2 от этого не зависит: `force` и проверка в `TestCase`);
- рецепт пересборки старого интерфейса из R6.

---

## 7. Открытые вопросы

Открытых вопросов нет, всё решённое — в 7.1.

### 7.1. Ответы пользователя (2026-12-26)

Окончательные. Разделы 3–6 им соответствуют.

| Тема | Решение |
|---|---|
| Архитектура | отдельное SPA, Laravel только JSON API (не Inertia) |
| Размещение | отдельный репозиторий; предложенное имя `social-frontend`, папка `/home/egor/Projects/social-frontend` |
| Домен | один, `https://social.local`: nginx отдаёт SPA, `/api`, аватары и WebSocket идут в бэкенд; в разработке — прокси Vite |
| Авторизация | сессия Laravel в cookie плюс CSRF-проверка на `/api`; без Sanctum и токенов |
| Переключение | всё сразу в конце; старый интерфейс работает до финального переключения |
| Адреса | новые (например `/login`, `/profile/5`, `/dialogs/12`), со старых — редиректы |
| Контракт API | OpenAPI из кода Laravel, из него генерируются типы TypeScript |
| Real-time | Laravel Reverb и воркер очереди в compose |
| PHP-тесты | отдельная БД и отдельный индекс Elasticsearch |
| Ветка `codestyle` | вливает пользователь сам, до начала работ |
| Git | репозиторий фронтенда (локально и на GitHub) создаёт пользователь; файлы меняет сессия, все коммиты и push — только пользователь. После каждого шага сессия даёт готовые команды |
| Заглушки без функций | не переносить ни одной |
| Ошибки старого интерфейса | исправлять сразу при переносе, плюс отправка сообщения по Enter; внешний вид прежний |
| SVG-аватары | запретить; перед запретом проверить, есть ли уже загруженные, и сообщить пользователю |
| Тесты | модульные и 5–8 основных сценариев Playwright |
| Смежные задачи | включить: ошибка 500 на несуществующей дате (B18), удаление кэша nginx (B27). Не включать: создание нового диалога (B29) |
| Качество кода фронтенда | цикломатическая сложность функции не больше 10 и вложенность блоков не больше 5, как в бэкенде (`phpcs.xml`); нарушение проваливает проверку |
| Очередь | RabbitMQ, с `restart: always` |
| Браузеры Playwright | только Chromium |
| Старый интерфейс после переключения | удалить сразу: этап 7 идёт за шагом 6.2 без отдельной команды, как только проверки 6.2 прошли |
| Неиспользуемое | на шаге 7.1 удалить `laravel/ui` и контроллеры `ForgotPassword`, `ResetPassword`, `Verification`; `public/svg`, `server.php`, `public/web.config` не трогать |

Не обсуждалось, действуют значения по умолчанию: две последние версии Chrome, Firefox, Safari; окружений кроме локального Docker нет.

---

## 8. Журнал

| Дата | Что сделано |
|---|---|
| 2026-12-25 | Анализ текущего фронтенда и бэкенд-контрактов, проверка версий по npm и Packagist, выбор архитектуры, план этапов. Код проекта не менялся, тесты и сборка не запускались. |
| 2026-12-25 | План разделён на два файла: состояние и план здесь, анализ — в `react-migration-analysis.md`. Недостающие файлы Elasticsearch найдены в `codestyle` (`09d1dc6`), уточнены 0.2 и вопрос 4. |
| 2026-12-26 | Пользователь ответил на вопросы (7.1). Выбрано отдельное SPA, разделы 3–6 помечены устаревшими до переработки. |
| 2026-12-26 | Пользователь влил `codestyle` (`b7f7c7c`) и создал репозиторий `social-frontend`. План переписан под отдельное SPA: разделы 1 и 3–7; в анализе обновлены карта 2.14, этапы дефектов и номера строк по `b7f7c7c`. Добавлено решение о пределах сложности 10 и вложенности 5 для фронтенда. По реестрам и исходникам проверены версии, peer-зависимости всего набора npm, правила oxlint, поведение CSRF у старого клиента. Код обоих репозиториев не менялся, пакеты не устанавливались, тесты не запускались. |
| 2026-12-26 | План проверен основной сессией: решения 7.1, ссылки на файлы, выборочно версии. Реализация не начата, работа приостановлена пользователем. |
| 2026-12-26 | Решены оставшиеся вопросы (7.1). Запущены `elasticsearch` и `rabbitmq`. Шаг 0.1: копия сборки (7 JS, 4 CSS, 34 файла). Шаг 0.2: тесты изолированы, 65 зелёных за 5 с, рабочие БД, индекс, очередь и аватары до и после прогона одинаковы, защита в `TestCase` проверена. В плане исправлено `<env force>` → `<server>`. Шаг 0.3: старый интерфейс проверен запросами на чтение. |
| 2026-12-26 | Шаг 1.1: Scramble 0.13.55, `docs/openapi.json`, цели `openapi`, `openapi-check`, `check`. Реальные ответы десяти эндпоинтов (17 запросов на тестовой базе) совпали со схемой, кроме незаписанного `status`. `make check` зелёный, `openapi-check` ловит расхождение, `/docs/api` открывается. |
| 2026-12-26 | Обновлён Carbon до 3.17.0 (две уязвимости). Шаг 1.2: ошибки `/api/*` всегда JSON, 403 `account_deleted` для удалённого, лимиты `api` (300/мин, подключён) и `auth` (10/мин, подключается в 1.4). `tests/Feature/Api/ErrorsTest.php`; проверки ошибок API в `ProfileTest` переведены с сессии на JSON. 72 теста, `make check` зелёный. |
| 2026-12-26 | Шаг 1.3: CSRF на `/api`, `same_site=lax`, `GET /api/csrf-cookie`, `tests/Feature/Api/CsrfTest.php`. На живом сайте запросы с заголовками старого клиента проходят (7 POST-эндпоинтов с неверными телами, данные не менялись), без токена и с чужого сайта — 419. 79 тестов, `make check` зелёный. Проверка в браузере — за пользователем. |
| 2026-12-27 | Пользователь проверил старый интерфейс после 1.3. Шаг 1.4: `POST /api/auth/{login,register,logout}`, `GET /api/me`, `App\Services\User\RegisterService` (общий со старой регистрацией), занятый email — 422, `User` с `id` и `deletedAt`. Исправлен лимит `auth`: email массивом давал 500. Вход и выход проверены на живом сайте. 89 тестов, `make check` зелёный. |
| 2026-12-27 | Шаг 1.5: `GET /api/profiles/{id}`, `POST /api/profile/delete`, `POST /api/profile/restore`; id ограничен 18 цифрами, чтобы не выходить за bigint. Пользователь разрешил сессии коммитить самой, если не нужна ручная проверка. |
| 2026-12-27 | Шаг 1.6: несуществующая дата — 422 (`HasDateOfBirth`), SVG запрещён по содержимому файла (загруженных SVG нет: 368 jpg на диске, в БД jpg и png), email в настройках необязателен и уникален, обфускация не ломается на доменах из трёх частей и кириллице. Сверх плана: `visibilityMode` обязателен, иначе запрос без него молча делал профиль невидимым. Старая форма настроек проверена на живом сайте. |
| 2026-12-27 | Шаг 1.7: `GET /api/dialogs/{id}` с именем канала; имя считает только `Dialog::getChannelName()`, им же пользуется событие `MessageSent` (теперь принимает диалог отправителя). 110 тестов. Этап 1 закончен: в `docs/openapi.json` весь контракт 4.2. |
| 2026-12-27 | Шаг 2.1: кэш FastCGI удалён из nginx, старый интерфейс и API отвечают как раньше. |
| 2026-12-27 | Шаг 2.2: сервис `queue`, `restart: always` у `queue`, `rabbitmq`, `elasticsearch`. Накопленные задания выполнены до пересоздания RabbitMQ (тома у него нет, пересоздание теряет очередь); 4 сообщения, чьи задания потерялись раньше, проиндексированы, индекс = БД (93118). Рассылка событий падает до правки `.env` (П6). |
| 2026-12-27 | Шаг 2.3: `laravel/reverb` 1.15, соединение `reverb`, сервис `reverb`. Доставка на PHP 8.5 проверена временным сервером с тестовыми ключами (подписка на приватный канал, событие `message-sent`). Предел события поднят с 10 КБ до 1 МБ: иначе не доходили бы сообщения длиннее примерно 1500 кириллических букв. Сервис `reverb` не запущен до П6. |
| 2026-12-27 | Шаг 2.4: SPA на `https://social.local:8444` (порт 8443 из первого плана занят контейнером `aacpanel` пользователя, во всём плане заменён на 8444), старый интерфейс на 443, конфигурация nginx разнесена по `snippets/`. Редиректы старых адресов, API, файлы, fallback и заголовки проверены запросами. Уменьшенные буферы заголовков (1 КБ) убраны: с cookie сессии и CSRF запрос подходил к пределу вплотную. |
| 2026-12-27 | Шаг 2.5: стенд e2e — контейнер `app-e2e`, `https://e2e.social.local`, база `social_e2e`, индекс `messages_e2e`, `make e2e-up/e2e-reset/e2e-down`; сброс занимает меньше секунды. Вне стенда `e2e:reset` отказывается работать (тест). Папка аватаров общая с рабочей, поэтому сброс удаляет загруженные тестами файлы. Рабочие БД, индекс и файлы до и после одинаковы. |
| 2026-12-27 | Влит `master` с CI (GitHub Actions: линтеры, тесты, аудит). В job `tests` добавлена проверка `docs/openapi.json`, `BROADCAST_DRIVER` заменён на `BROADCAST_CONNECTION`. Шаги job повторены локально в чистой копии с отдельными PostgreSQL и Elasticsearch: 116 тестов, схема совпала. На GitHub прогон будет после push. |
| 2026-12-27 | П6 выполнено: ключи Reverb в `.env`. Доставка `message-sent` проверена через nginx на 443 и 8444 с настоящим входом, приватным каналом и очередью. Старый интерфейс в nginx тоже переведён на `$php_upstream`: раньше после пересоздания `app` nginx отвечал 502 до перезапуска. |
| 2026-12-27 | Шаг 3.1: инструменты фронтенда. Пределы сложности 10 и вложенности 5 проверены: `npm run check` падает, если перенести пробную функцию в `src/`. Установка из `package-lock.json` проверена в отдельной копии, dev-сервер — запросом к API и заменой модуля без перезагрузки. |
| 2026-12-27 | Шаг 3.2: типы из схемы и клиент API, 12 тестов на все ветки. `make api-check` ловит и устаревшую копию схемы, и устаревшие типы. |
| 2026-12-27 | Шаг 3.3: маршруты, охранники сессии, шапка, меню, сообщения, окно подтверждения. Проверено в Chrome на стенде e2e, вид сверен со старым интерфейсом. Выход перезагружает страницу, чтобы в памяти не осталось данных прошлой сессии. Сообщения об ошибках мутаций показываются централизованно в `src/api/queryClient.ts`. |
| 2026-12-27 | Шаги 4.1–4.4: вход, регистрация, профиль, редактирование, настройки. Один коммит: у экранов общие файлы. Пункты 1–5 чек-листа пройдены скриптом в Chrome на стенде e2e, вид сверен по снимкам. |
| 2026-12-27 | Шаги 4.5–4.7: список диалогов, диалог, поиск, удаление, real-time. Пройдены в Chrome на стенде: догрузка в обе стороны без сдвига позиции, удаление и восстановление, доставка между двумя браузерами за 50–80 мс. Режим управления вычисляется из выделения, «предыдущий режим» не хранится. Отдельно поставлен `laravel-echo`: без него типы `@laravel/echo-react` становятся `any`. |
| 2026-12-27 | Этап 4 закончен: 113 тестов Vitest. |
| 2026-12-27 | Шаги 5.1–5.2: Playwright, 8 сценариев плана в 10 тестах, одним коммитом. Два прогона подряд зелёные (около 8 секунд), число строк в рабочей базе не изменилось, при падении остаётся трассировка. |
| 2026-12-27 | Этап 5 закончен. |
| 2026-12-27 | Шаг 6.1: приёмка пройдена, пользователь дал команду переключать. По его замечаниям исправлены поля даты рождения и экран удалённого профиля. |
| 2026-12-27 | Шаг 6.2: `https://social.local` отдаёт SPA, старый интерфейс на `:8444`. Пункты 1, 6, 7, 9, 11 проверены: чтение на рабочих данных, запись — сценариями e2e. |
| 2026-12-27 | Шаг 7.1: удалены Vue, Mix, Blade, маршруты страниц, `laravel/ui`. Тесты регистрации перенесены на API, осталось 103 теста. `RedirectIfDeleted` стал `DenyDeleted`: перенаправлений больше нет. |
| 2026-12-27 | Шаг 7.2: Node 14 убран из образа, контейнеры пересозданы на новом. `make project-install` создаёт каталог сборки, `readme.md` описывает установку двух репозиториев. |
| 2026-12-27 | Шаг 7.3: старый блок nginx и порт 8444 убраны, перенаправления постоянные (301). Из 7.4 сделано: поиск остатков пуст, проверки обоих репозиториев, e2e, установка зависимостей и сборка из чистых копий. Полная установка с нуля с созданием базы не запускалась: имена контейнеров и порты заняты рабочими. |
| 2026-12-27 | Шаги 6.3, 7.4 и П11: пользователь подтвердил работу сайта и влил ветки в `master`, копия старой сборки удалена. Вернуть Vue теперь можно только через revert и пересборку по R6. |
| 2026-12-27 | Во фронтенд добавлен CI (ветка `ci`): проверки, сборка, `npm audit`. Сквозные тесты и сверка схемы с бэкендом запускаются только локально. |
