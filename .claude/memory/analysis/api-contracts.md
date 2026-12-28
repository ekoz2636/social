# API contracts — project social

Static code analysis, nothing was run. Marks: "test: X" — the behavior is pinned by a test; "framework" — default Laravel/Scramble behavior, vendor was not read; "assumption" — not verified.

## 1. Where routes come from

- Old-style skeleton: `bootstrap/app.php` only binds `App\Http\Kernel`, `App\Console\Kernel`, `App\Exceptions\Handler`. There is **no** `withRouting/withMiddleware/withExceptions` and **no** `bootstrap/providers.php` (providers are in `config/app.php`).
- `app/Providers/RouteServiceProvider.php::mapApiRoutes()` loads `routes/api.php`: prefix `api`, middleware group `api`. There is no `routes/web.php` and there are no pages: an unknown URL (including `/`) is a JSON 404 (test: ErrorsTest).
- Middleware and aliases are registered in `app/Http/Kernel.php`, rate limits in `RouteServiceProvider::configureRateLimiting()`.
- `routes/channels.php` is loaded by `app/Providers/BroadcastServiceProvider.php`; `routes/console.php` is empty.
- nginx (`deploy/docker/nginx/snippets/spa.conf`) passes only `/api`, `/broadcasting`, `/docs/api`, `/docs/api.json` to Laravel; everything else is the SPA and files. An API route outside `/api` is not reachable from outside.
- Methods are only GET (read) and POST (any change). PUT/PATCH/DELETE are not used. There is no versioning, no route names and no route model binding.

## 2. Endpoint table (19)

All of them use the `api` group. Controllers are `App\Http\Controllers\Api\*`.

Access (notation from `docs/react-migration.md`, 4.2): **G** — guest; **U** — logged in: `auth`, including a user with a deleted profile; **A** — `auth` + `deleted`.

| Method | Path | Controller@method | Access | Input | Success | Own errors (from the code) |
|---|---|---|---|---|---|---|
| GET | `/api/csrf-cookie` | closure | G | — | 204, cookie `XSRF-TOKEN` | — |
| POST | `/api/auth/login` | AuthController@login | G + `throttle:auth` | `User\LoginRequest` | 200 `User` | 422, 429 |
| POST | `/api/auth/register` | AuthController@register | G + `throttle:auth` | `User\RegisterRequest` | 201 `User` | 422, 429 |
| POST | `/api/auth/logout` | AuthController@logout | U | — | 204 | — |
| GET | `/api/me` | AuthController@me | U | — | 200 `User` | — |
| POST | `/api/profile/restore` | ProfileController@restore | U | — | 200 `User` | — |
| GET | `/api/profiles/{id}` | ProfileController@show | A | `id` in the path | 200 `User` + `isCurrentUser` | 404 |
| POST | `/api/profile/delete` | ProfileController@delete | A | — | 200 `User` | — |
| POST | `/api/profile/edit/save` | ProfileController@editSave | A | `User\EditSaveRequest`, multipart | 200 `User` | 422 |
| POST | `/api/profile/settings/save` | ProfileController@settingsSave | A | `User\SettingsSaveRequest` | 200 `User` | 422 |
| POST | `/api/profile/settings/change-password` | ProfileController@changePassword | A | `User\ChangePasswordRequest` | 200 `User` | 422 |
| GET | `/api/dialogs/chunk` | DialogsController@chunk | A | query `offset` | 200 `Dialog[]` + `owner: User` | — |
| GET | `/api/dialogs/{id}` | DialogsController@show | A | `id` in the path | 200 `DialogDetails` | 403 someone else's, 404 missing or deleted |
| POST | `/api/dialogs/delete` | DialogsController@delete | A | `id` without validation | 200 `EmptyResource` | 403 |
| POST | `/api/dialogs/restore` | DialogsController@restore | A | `id` without validation | 200 `EmptyResource` | 403 |
| GET | `/api/messages/search` | MessagesController@search | A | `Message\SearchRequest` | 200 `Message[]` + `partner`, `owner` (if there are results) | 422 |
| GET | `/api/messages/chunk` | MessagesController@chunk | A | `Message\ChunkRequest` | 200 `Message[]` + `partner`, `owner` | 422, 404 someone else's or missing |
| POST | `/api/messages/delete` | MessagesController@delete | A | `Message\DeleteRequest` | 200 `EmptyResource` | 422, 400, 403, 404 |
| POST | `/api/messages/send` | MessagesController@send | A | `Message\SendRequest` | 201 `Message` | 422, 403, 404 |

Common to the groups: 401 (U, A), 403 `account_deleted` (A), 419 (all POST), 429 (all, the `api` limit).

`{id}` is constrained by `->where('id', '[0-9]{1,18}')` so that the value fits into bigint; `abc` and an id that is too long give 404 (test: ProfileTest, DialogTest). Repeat this constraint for new numeric path parameters.

Outside `routes/api.php`:
- `/broadcasting/auth` — `Broadcast::routes()` without arguments, that is, the `web` group (framework); not included in openapi.json.
- `/docs/api`, `/docs/api.json` — Scramble UI, according to `docs/react-migration.md` only in the `local` environment.

There are no endpoints for creating a dialog or searching for users.

## 3. Authentication, sessions, CSRF

- The default guard is `web`, driver `session` (`config/auth.php`). The `api` guard is also `session` and is not used in routes. There is no Sanctum, no Passport and no tokens.
- Session: Redis (`config/session.php`), 120 minutes, cookie `<slug APP_NAME>_session`, `http_only`, `same_site=lax`; `secure` is false by default (`SESSION_SECURE_COOKIE`).
- The `api` group is **not stateless**: `EncryptCookies` → `AddQueuedCookiesToResponse` → `StartSession` → `VerifyCsrfToken` → `throttle:api` → `bindings`.
- `app/Providers/CustomUserProvider.php` removes `SoftDeletingScope`: a deleted user can log in and stays logged in (test: AuthTest).
- `app/Http/Middleware/DenyDeleted.php` (alias `deleted`) responds with 403 `{"message":"The account is deleted.","code":"account_deleted"}`. It relies on `Auth::user()`, so it is placed only after `auth`.
- Login: `Auth::attempt($request->getCredentials())`, email in lower case. A wrong pair is a `ValidationException` with the key `email`, that is, **422, not 401**.
- Registration: `RegisterService::register()` → `Auth::login()` → 201.
- `Auth::attempt/login` refresh the session id and CSRF token themselves (comment in AuthController; test: AuthTest). Logout: `Auth::logout()`, `invalidate()`, `regenerateToken()`.
- The current user in a controller is `$this->currentUser()` from `BaseApiController`, only behind `auth`.

CSRF (`app/Http/Middleware/VerifyCsrfToken.php`, extends `PreventRequestForgery`; test: CsrfTest):
- the client calls `GET /api/csrf-cookie`, reads `XSRF-TOKEN` (not HttpOnly) and sends the `X-XSRF-TOKEN` header;
- `Sec-Fetch-Site: same-origin` passes without a token; `same-site` and `cross-site` without a token — 419;
- there are no exceptions (`$except`), GET is not checked;
- CSRF comes before `auth`: a guest POST without a token gets 419, not 401 (follows from the order in Kernel, not pinned by a test);
- in ordinary tests the framework skips the check, `CsrfTest` enables it by overriding `runningUnitTests()`.

Limits: `api` — 300/min per user id or IP; `auth` — 10/min per email + IP pair. Both apply to login/register. 429 comes with `Retry-After`.

Object authorization: Policy and Gate are not used (`$policies` is empty), `FormRequest::authorize()` is `true` everywhere. Ownership is checked manually:
- by comparing `owner_id` with the user id and `throw new AccessDeniedHttpException('You are not allowed to …')` in a controller (`DialogsController`) or a service (`SendService`, `DeleteService`);
- or by filtering on `owner_id` in the query (`MessageRepository::chunk/searchInDialog`).

## 4. Input validation

- FormRequests are in `app/Http/Requests/{Message,User}/`, named `<Action>Request` without the domain name: 9 classes and the trait `User\HasDateOfBirth`.
- Two endpoints have no validation: `dialogs/delete` and `dialogs/restore` take `(int) $request->post('id')`. No `id` → 0 → owner is null → **403, not 422**; a nonexistent dialog is also 403. `dialogs/chunk` reads `$request->integer('offset')`.
- Canonical form: `authorize(): bool`, `rules(): array` with the PHPDoc `@return array<string, mixed>`, then typed getters (`getDialogId(): int`, `getText(): string`). The controller takes data through getters, `validated()` is not used.
- Rules are written as arrays; only `EditSaveRequest` uses strings with `|`. For new code — arrays.
- Field names are camelCase (`dialogId`, `firstName`). Exceptions: `password_confirmation`, `new_password`, `new_password_confirmation`.

| Class | Rules |
|---|---|
| Message\ChunkRequest | `dialogId` required integer; `offset` integer |
| Message\SearchRequest | `dialogId` required integer; `text` required string; `offset` integer 0..9980 (Elasticsearch window limit) |
| Message\SendRequest | `dialogId` required integer; `text` required string (no max) |
| Message\DeleteRequest | `ids` required array; `ids.*` required integer |
| User\LoginRequest | `email`, `password` required string |
| User\RegisterRequest | `email` required email unique; `password` required string confirmed (**no min**); `firstName` 2..255; `lastName` ≤255; date parts nullable |
| User\EditSaveRequest | names as above; `about` nullable string; `avatar` nullable image, mimes jpeg/png/jpg/gif, ≤2048 KB |
| User\SettingsSaveRequest | `visibilityMode` required, 0/1/2; `email` nullable email unique except self (empty = do not change) |
| User\ChangePasswordRequest | `password` + `MatchCurrentPassword`; `new_password` min:6 + `NotMatchCurrentPassword`; `new_password_confirmation` same:new_password |

- Email is normalized to lower case in `prepareForValidation()` (Register, SettingsSave) or in a getter (Login).
- Date of birth is three fields; the check is in `HasDateOfBirth::withValidator()`, the error is under the key **`date`**, which is not among the request fields. An empty field = no date.
- `app/Rules/*` implement the old contract `Illuminate\Contracts\Validation\Rule` (`passes/message`).
- `TrimStrings` and `ConvertEmptyStringsToNull` work globally. Only `password` and `password_confirmation` are excluded from trimming. Therefore `new_password` is trimmed, while `password` at login is not: a password with leading or trailing spaces set through change-password will not match at login (inferred from the code, there is no test).
- `new_password_confirmation` is not required: in the schema the field is optional; omitting the field passes validation (framework).

## 5. Success response format

- Resources are in `app/Http/Resources/`, without the `Resource` suffix and without subdirectories, and extend `AbstractResource` (→ `JsonResource`). On a name conflict with a model, the controller uses an alias: `use App\Http\Resources\User as UserResource`.
- `toArray($request): array` gets the model through `/** @var XModel $x */ $x = $this->resource;` and returns camelCase keys. Models are not returned directly.
- The `data` wrapper is standard. `AbstractResource` adds `"status": "success"` next to `data` in its constructor.
- `status` is **not always** present: `->additional([...])` replaces the whole array (framework), and `X::collection()` creates a collection without it. It is absent from `profiles/{id}`, `dialogs/chunk`, `messages/chunk`, `messages/search` and from nested resources. The schema does not have the field at all, the SPA does not read it. Do not rely on `status`.
- `errorResponse()` is not called anywhere; errors go through exceptions.

```jsonc
// single resource
{ "data": { "id": 1, "firstName": "…" }, "status": "success" }
// collection with sibling objects: ->additional(['partner' => new Partner(…), 'owner' => new Owner(…)])
{ "data": [ … ], "partner": { … }, "owner": { … } }
// EmptyResource (delete, restore)
{ "data": [], "status": "success" }
```

| Resource | Fields |
|---|---|
| User | id, firstName, lastName, dayOfBirth, monthOfBirth, yearOfBirth, about, avatar, email, visibilityMode, deletedAt |
| Partner | id, firstName, lastName, avatar, visibilityMode |
| Owner | id, firstName, lastName, avatar |
| Dialog | id, partner, message (Message or null), deletedAt, updatedAt |
| DialogDetails | id, partner, channel (string or null) |
| Message | id, type (true — outgoing), text, readAt, createdAt, updatedAt |
| MessageSent | id, dialogId, ownerId, text, createdAt — only for the event, not for HTTP |

- Pagination: `offset` in the query, chunks of 20 (`CHUNK_SIZE` in the repositories). There is no `meta`, `links`, `total` or `paginate()`; the chunk size is not reported to the client. Sorting is stable: date and `id`, descending.
- `email` is always masked (`Email::obfuscateEmail`), even in `/me` and for the owner themselves.
- **Privacy:** return another user only through `new Visibility($user)->getUser()` (`app/Helpers/User/Visibility.php`), which hides fields according to `visibility_mode` and for deleted users. The method changes the model attributes in memory — after it the model must not be saved.
- A deleted partner is loaded with `withoutGlobalScope(SoftDeletingScope::class)` or `withTrashed()`.
- Codes: 200; 201 through `->response()->setStatusCode(JsonResponse::HTTP_CREATED)` (register, send); 204 through `response()->noContent()` (logout, csrf-cookie).
- Return type: `JsonResource`; `JsonResponse` for 201; `Response` for 204.

## 6. Error format

`app/Exceptions/Handler.php` changes one thing: `shouldReturnJson()` is always `true` — JSON even without `Accept`. There is no custom error envelope, `render/report` call the parent.

| Code | Source | Body |
|---|---|---|
| 400 | `BadRequestHttpException` (messages from different dialogs, `DeleteService`) | `{message}` |
| 401 | `auth` | exactly `{"message":"Unauthenticated."}` |
| 403 | `AccessDeniedHttpException` | `{message}` |
| 403 | `DenyDeleted` | `{message, code: "account_deleted"}` — the only `code` in the API |
| 404 | `findOrFail`, `NotFoundHttpException`, no route | `{message}` |
| 419 | CSRF | `{message}` |
| 422 | FormRequest, `ValidationException::withMessages` | `{message, errors: {field: [texts]}}` |
| 429 | throttle | `{message}` + `Retry-After` |

- With `APP_DEBUG=true`, `exception`, `file`, `line`, `trace` are added to errors other than 422/401 (framework): in tests for 403/404 check the status and `message`, not the exact body.
- Texts are in English. There are no domain exception classes, Symfony `HttpException`s are thrown — including from services.
- Someone else's object is handled differently: `dialogs/{id}`, `dialogs/delete|restore`, `messages/send|delete` — 403; `messages/chunk` — 404; `messages/search` — 200 with empty `data`. For a new endpoint, state the choice explicitly.

## 7. Scramble and docs/openapi.json

- Package `dedoc/scramble ^0.13.55` in `require-dev`. `config/scramble.php` sets only the differences: `export_path`, version, title, `dev_tools.enabled=false`. There are no custom extensions or `Scramble::…` calls in `app/`.
- `make openapi` — `scramble:export --fail-on-unknown`; `make openapi-check` — export to a temporary file and `diff`; part of `make check`. In CI the check runs in `ci.yml` after migrations.
- **A migrated DB is required**: Scramble reads model attribute types from the schema (comment in `ci.yml`).
- Do not edit the file by hand, change it in the same commit as the code. Paths in it have no `/api` (the server is `https://social.local/api`), `operationId` = `<controller>.<method>`, the tag is the controller name.

What describes what:

| Schema part | Source in the code |
|---|---|
| Body or query | `rules()` in the FormRequest; for GET — query parameters |
| Type that cannot be inferred from the rule | PHPDoc above the key: `/** @var int\|null */`, `/** @var 0\|1\|2 */` |
| multipart | the `image` rule (EditSaveRequest) |
| Parameter without a FormRequest | `$request->integer('offset')`; for the body — `#[BodyParameter('id', required: true, type: 'int')]` |
| Response schema | `toArray()` + `/** @var Model $x */` + `@property` in the model |
| Type of a field that was not inferred | `/** @var int\|null */` above the key (`Resources/User.php`) |
| Field description | a regular `//` above the key (`DialogDetails.channel`) |
| Fields next to `data` | `->additional([...])` directly in the controller method |
| 201, 204 | `setStatusCode(JsonResponse::HTTP_CREATED)`, `noContent()` |
| Operation description | PHPDoc above the route closure (`csrf-cookie`) |

The schema name is the short class name (`DeleteRequest`, `User`). A second class with the same short name in another directory will cause a collision or a rename (assumption) — use unique names, for example `DialogDeleteRequest`.

### Comparison routes ↔ openapi.json

The set of "method + path" matches completely: 19 of 19. The differences are in codes and fields:

| Where | The code returns | Missing from the schema |
|---|---|---|
| all A endpoints | 403 `account_deleted` | this body and the `code` field (anywhere) |
| all POST | 419 | 419 (anywhere) |
| all | 429 (the `api` limit) | specified only for login and register |
| `profiles/{id}` | 404 | 404 |
| `messages/chunk` | 404 | 404 |
| `messages/send` | 403 | 403 |
| `messages/delete` | 400, 403, 404 | all three |
| single resources | `status: "success"` | the `status` field |
| the whole specification | cookie session + CSRF | `security` and `securitySchemes` |

The pattern: the schema includes exceptions thrown directly in the controller method (`AccessDeniedHttpException`, `Dialog::query()->findOrFail()`); those thrown in services, private methods and through `withTrashed()->findOrFail()` are not included. `make openapi-check` does not catch this: it compares the file with the Scramble output, not with the behavior. According to `docs/react-migration.md` this was accepted deliberately: the schema must have the bodies of success responses and 422, the SPA distinguishes other errors by status.

## 8. Realtime (Laravel Reverb)

- One channel: `routes/channels.php` → `dialog.{dialogId}.{partnerDialogId}`, class `app/Broadcasting/DialogChannel.php`. `join()` lets the user in if they own one of the two non-deleted copies of the dialog.
- The channel name is computed only by `Dialog::getChannelName()`: `dialog.<smaller id>.<larger id>`, `null` until the partner has a copy (created on the first send). The client gets it from `GET /api/dialogs/{id}` → `data.channel`, without the `private-` prefix; it does not sort the ids itself.
- One event: `app/Events/MessageSent.php` (`ShouldBroadcast`, `PrivateChannel`), name `message-sent`. On the client, listen in Echo as `.message-sent` (assumption: the standard Echo rule for `broadcastAs`).
- Data: `{"receiverMessage": {id, dialogId, ownerId, text, createdAt}}` — the **receiver's** copy of the message (`dialogId` and `ownerId` are theirs). There is no `data` or `status` inside (`resolve()` in DialogTest).
- Sent from `MessagesController@send` through `event(...)` after `DB::transaction`. `toOthers()` is not used: both sides see the event.
- Delivery goes through a queue: `ShouldBroadcast` → RabbitMQ `default` → service `queue` → Reverb. After editing the event — `docker compose restart queue reverb`.
- The `/broadcasting/auth` authorization goes through the `web` group (session + CSRF), **without `auth` and `deleted`**: a user with a deleted profile is not cut off by this middleware.
- There are no events in openapi.json. The `MessageSentEvent` type in the frontend is written by hand: a change to `Resources/MessageSent.php` breaks the client without `openapi-check` noticing.
- Only a new message is broadcast; deletion and reading are not.
- In tests `BROADCAST_CONNECTION=null`; the event is checked with `Event::fake([MessageSent::class])` and `broadcastOn()->name`. No test for `DialogChannel` and `/broadcasting/auth` was found in `tests/`.

## 9. Checklist: new endpoint

1. **Access and path.** G, U or A; GET for reading, POST for changes; a path in the style of its neighbors (`dialogs/chunk`, `messages/send`).
2. **Route** in `routes/api.php` in the right group, `[XController::class, 'method']`. For A — the group `['auth', 'deleted']`. Numeric `{id}` — `->where('id', '[0-9]{1,18}')`. A guest action that can be brute-forced — `throttle:auth` or its own `RateLimiter::for`.
3. **FormRequest** in `app/Http/Requests/<Domain>/`: rules as an array, camelCase, typed getters, `@var` where the type does not follow from the rule. Do not repeat `(int) $request->post('id')` from DialogsController. Add new password fields to `TrimStrings::$except`.
4. **Controller** extends `BaseApiController`: `$this->currentUser()`, data through getters, writes in `DB::transaction`, logic in a service or repository.
5. **Object ownership**: check explicitly (`AccessDeniedHttpException` or a filter on `owner_id`); `authorize()` does not do this.
6. **Resource** extends `AbstractResource`, `/** @var Model $x */`, camelCase. Other users — through `Visibility`. No data in the response — `EmptyResource`.
7. **Response:** 200 — a resource; 201 — `->response()->setStatusCode(JsonResponse::HTTP_CREATED)`; 204 — `noContent()`. Sibling objects — `->additional([...])` in the controller method itself.
8. **List:** `offset` + `CHUNK_SIZE` 20, secondary sort by `id`, rule `min:0` for `offset`.
9. **Realtime** (if needed): a `ShouldBroadcast` event + `broadcastAs()`, a channel in `routes/channels.php` with a class in `app/Broadcasting/`, sent after the transaction.
10. **Test** in `tests/Feature/Api/<Name>Test.php` (extends `Tests\TestCase`, `actingAs`, its own cleanup in `tearDown`): success with the `data` structure, 401, 403 for a deleted profile, someone else's object, 404, 422.
11. **Schema:** `make openapi`, review the diff: path, body, success code, response fields, no stray `string`. Errors from services will not get into the schema by themselves — list them in the task description.
12. **Verification:** `make check` (lint + test + openapi-check). `docs/openapi.json` — in the same commit.
13. **Frontend** is a separate repository: after a schema change, `make api-sync` is run there. Removing or renaming a field, changing a type or a code is a breaking change, warn about it explicitly.
