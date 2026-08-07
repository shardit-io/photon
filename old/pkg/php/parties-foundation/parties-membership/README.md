# INIT Parties Membership

`init/parties-membership` добавляет слой membership между `Party` из `init/parties` и auth user model приложения.

Пакет предназначен для сценариев, где:

- один пользователь может иметь доступ к нескольким `Party`
- у одной `Party` может быть несколько пользователей
- доступ нужно хранить отдельно от доменных данных `Party`

## Возможности

- таблица `party_user_memberships`
- роли membership: `owner`, `admin`, `member`
- статусы membership: `active`, `invited`, `suspended`, `revoked`
- отношения `Party <-> User`
- Filament-плитка `Команда` в карточке `Party`
- отдельная страница управления командой участника
- глобальная таблица всех memberships
- API endpoint для списка memberships

## Установка

```bash
composer require init/parties-membership
php artisan migrate
```

## Конфигурация

Пакет использует auth user model приложения из `config('auth.providers.users.model')`.

При необходимости можно переопределить конфиг:

```php
return [
    'user_model' => config('auth.providers.users.model'),
    'user_label_attribute' => null,
];
```

### `user_model`

Класс модели пользователя, который будет связан с `Party`.

### `user_label_attribute`

Колонка, используемая в Filament `Select` для выбора пользователя.

Если поле не указано, пакет пытается определить его автоматически:

- `email`
- `name`
- primary key модели

## Структура данных

Пакет создает таблицу `party_user_memberships` со следующими полями:

- `id`
- `party_id`
- `user_id`
- `role`
- `status`
- `meta`
- `created_at`
- `updated_at`

Ограничения:

- уникальная пара `party_id + user_id`

## Доступные отношения

После загрузки пакета доступны следующие relations.

### На `Party`

```php
$party->userMemberships();
$party->users();
```

### На auth user model

```php
$user->partyMemberships();
$user->parties();
```

## Filament

Пакет регистрирует:

- плитку `Команда` на форме `Party`
- отдельную страницу управления membership-записями для конкретной `Party`
- глобальную таблицу всех memberships в cluster `Parties`

Основной UX:

1. Открыть `Party`
2. Перейти в плитку `Команда`
3. Добавить пользователей, роль и статус
4. Сохранить изменения

## Использование

### Создание membership

```php
use Init\Parties\Membership\Enums\PartyUserMembershipRole;
use Init\Parties\Membership\Enums\PartyUserMembershipStatus;

$party->userMemberships()->create([
    'user_id' => $user->getKey(),
    'role' => PartyUserMembershipRole::OWNER,
    'status' => PartyUserMembershipStatus::ACTIVE,
]);
```

### Получить всех пользователей `Party`

```php
$users = $party->users()->get();
```

### Получить активных администраторов `Party`

```php
use Init\Parties\Membership\Enums\PartyUserMembershipRole;
use Init\Parties\Membership\Enums\PartyUserMembershipStatus;

$admins = $party->userMemberships()
    ->where('role', PartyUserMembershipRole::ADMIN->value)
    ->where('status', PartyUserMembershipStatus::ACTIVE->value)
    ->with('user')
    ->get();
```

### Получить все `Party`, доступные пользователю

```php
use Init\Parties\Membership\Enums\PartyUserMembershipStatus;

$parties = $user->parties()
    ->wherePivot('status', PartyUserMembershipStatus::ACTIVE->value)
    ->get();
```

### Работа через membership model

```php
use Init\Parties\Membership\Models\PartyUserMembership;

$memberships = PartyUserMembership::query()
    ->with(['party', 'user'])
    ->get();
```

## API

Пакет регистрирует endpoint:

```text
GET /api/party-memberships/v1
```

Endpoint возвращает пагинированный список memberships.

## Когда использовать `userMemberships`, а когда `users`

Используйте `userMemberships()`, когда нужны:

- `role`
- `status`
- `meta`
- фильтрация по membership-полям

Используйте `users()`, когда нужен только список связанных пользователей.

## Пример типового сценария

```php
use Init\Parties\Membership\Enums\PartyUserMembershipRole;
use Init\Parties\Membership\Enums\PartyUserMembershipStatus;

$party->userMemberships()->create([
    'user_id' => $owner->getKey(),
    'role' => PartyUserMembershipRole::OWNER,
    'status' => PartyUserMembershipStatus::ACTIVE,
]);

$party->userMemberships()->create([
    'user_id' => $manager->getKey(),
    'role' => PartyUserMembershipRole::ADMIN,
    'status' => PartyUserMembershipStatus::ACTIVE,
]);

$party->userMemberships()->create([
    'user_id' => $guest->getKey(),
    'role' => PartyUserMembershipRole::MEMBER,
    'status' => PartyUserMembershipStatus::INVITED,
]);
```

<!-- BEGIN RX PACKAGE REFERENCE -->
# init/parties-membership

Party to auth user membership integration package.

## Назначение

init/parties-membership — Laravel/Composer package. Пакет подключается как отдельный Composer-модуль и держит свою область ответственности внутри namespace <code>Init\Parties\Membership\</code>, <code>Init\Parties\Membership\Database\Seeders\</code>.

- Пакет должен оставаться самостоятельным слоем: публичные контракты и сервисы живут здесь, host-приложение только подключает пакет и конфигурирует его.

## Установка

~~~bash
composer require init/parties-membership
~~~

После установки выполните миграции и сидеры в host-приложении, если пакет содержит database-артефакты.

## Интеграция

Laravel service provider автообнаружения: <code>Init\Parties\Membership\RootServiceProvider</code>.

PSR-4 namespace:
- <code>Init\Parties\Membership\</code>
- <code>Init\Parties\Membership\Database\Seeders\</code>

Конфиги пакета:
- <code>parties-membership.php</code>

Маршруты пакета:
- <code>api.php</code>

## Состав пакета

- **Enums**: <code>Enums/PartyUserMembershipRole.php</code>, <code>Enums/PartyUserMembershipStatus.php</code>
- **Filament**: <code>Filament/Resources/Memberships/Components/PartyMembershipPlateEntry.php</code>, <code>Filament/Resources/Memberships/Pages/ListPartyUserMemberships.php</code>, <code>Filament/Resources/Memberships/Pages/ManagePartyUserMemberships.php</code>, <code>Filament/Resources/Memberships/PartyUserMembershipResource.php</code>, <code>Filament/Resources/Memberships/Schemas/PartyUserMembershipManageForm.php</code>, <code>Filament/Resources/Memberships/Tables/PartyUserMembershipsTable.php</code>, <code>Filament/RootPlugin.php</code>
- **Http**: <code>Http/PartyUserMembershipsController.php</code>
- **Models**: <code>Models/PartyUserMembership.php</code>
- **Root**: <code>RootServiceProvider.php</code>
- **Support**: <code>Support/PartyMembershipPresenter.php</code>, <code>Support/PartyMembershipUserConfig.php</code>

## Основные точки расширения

Models:
- <code>Models/PartyUserMembership.php</code>

## Данные

Миграции:
- <code>0010_01_01_001001_create_party_user_memberships_table.php</code>

Сидеры:
- <code>RootSeeder.php</code>

## Зависимости

Внутренние пакеты Init:
- <code>init/parties ^1</code>
- <code>init/core-database ^1</code>
- <code>init/core-filament ^1</code>
- <code>init/core-feature-manager ^1</code>
- <code>init/core-support 0.*</code>

Внешние runtime-зависимости:
- <code>spatie/laravel-package-tools ^1.16</code>

## Разработка

- держите публичные контракты и DTO в <code>src/Contracts</code>, <code>src/Data</code> или ближайших существующих каталогах;
- регистрируйте Laravel bindings, migrations, routes, commands и Filament plugins через <code>RootServiceProvider</code>;
- если пакет является интеграционным слоем, не переносите в него базовую доменную модель;
- перед релизом проверьте autoload и минимальный сценарий подключения из host-приложения.
<!-- END RX PACKAGE REFERENCE -->
