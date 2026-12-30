# rules-fix: реализация групп 2, 5, 6

## Файлы

- **Группа 2:** `Repositories/User/{UserRepository,UserRepositoryInterface}`, `Controllers/Api/{ProfileController,AuthController}`, `Services/User/RegisterService`, `Dto/User/SaveDto`, новый `Dto/User/RegisterDto`, `Requests/User/RegisterRequest`, `Helpers/User/DateOfBirth`, `Models/User`.
- **Группа 5:** `Resources/{AbstractResource,Message}`, `Helpers/User/Visibility`, `Requests/User/SettingsSaveRequest`, `database/factories/*`, `database/seeders/{Dialogs,Messages}TableSeeder`; `Utils/Randomize.php` удалён.
- **Группа 6:** 8 запросов из 6.1, `Providers/{Route,App}ServiceProvider`, `Services/QueueMessage/{EnqueueService,BrokerQueue}`, `config/queue.php`.

## Сигнатуры

- `UserRepositoryInterface`: `save(int $userId, SaveDto)`, `changePassword(int $userId, string)`, `saveSettings(int $userId, SettingsSaveDto)`, `delete(int $userId): User` (было `void`), `restore(int $userId): User`. `deleteAvatar(User)` и `uploadAvatar()` не тронуты.
- `RegisterService::register(RegisterDto $registerDto): User`
- `RegisterDto::createFromRequest(RegisterRequest)`; геттеры `getEmail`, `getPassword`, `getFirstName`, `getLastName`, `getDateOfBirth(): ?string`
- `RegisterRequest`: `getEmail`, `getPassword`, `getFirstName`, `getLastName`
- `DateOfBirth::getDateFormatted(?int, ?int, ?int): ?string`; `getFormat()` удалён
- Удалены `User::fillDefaultAttributes()`, `Visibility::getVisibilityOptions()`, `AbstractResource::{successResponse,errorResponse}`; `Visibility::getVisibilityRules()` теперь `private`.

## Расхождение с планом: 5.1 меняет схему

План считал, что 5.1 не влияет на контракт. На деле Scramble теперь видит `additional(['status' => 'success'])` в конструкторе и добавляет в схему успешных ответов обязательное поле `status` (`const: success`). С прежним `AbstractResource` выгрузка совпадает с `docs/openapi.json`, то есть причина только в нём. Сами ответы не изменились: `status` приходил и раньше, схема стала точнее. Но `make openapi` даст более широкий diff, а `make api-sync` фронтенда изменит типы. Код сделан по плану; решить, принять это или вернуть прежний вид класса.

## 5.4

Приведение `(bool)` убрано: выгрузка схемы до и после этой правки одинакова.

## Проверки

- `php -l`, `php-cs-fixer check`, `phpcs` по своим файлам, `phpstan` по всему проекту — без ошибок. На момент прогона правок групп 1, 3, 4 в дереве ещё не было.
- Тесты не запускались (общая тестовая база). По 5.3 до удаления `VisibilityTest` нужен прогон его и `Api/ProfileTest` без изменений. По 2.1 обязателен `ChangePasswordTest::testSessionThatChangedThePasswordStaysLoggedIn`.
- Ожидаемо сломаются из-за 2.1: `Feature/ProfileTest` (`testEditSave*`, `testChangePassword`, `testSettingsSave`), `Api/ProfileTest::testDeleteAndRestore`.
