# Init Auth

Кастомный Laravel-пакет аутентификации. Пакет держит backend-часть auth: API-роуты, действия, модели провайдеров, выдачу токенов, Google OAuth callback, password reset и Filament-ресурсы.

## Что живёт в модуле

- API auth-роуты под `/api/auth/v1`
- credentials flow: `register`, `login`, `restore-send`, `restore-password`
- google flow: `redirect` и `callback`
- authorized flow: `me`, `logout`, `logout-all`
- выпуск Sanctum token и формирование auth response
- связывание пользователя с `auth_providers`
- модели `User`, `AuthProvider`, `Role`, `Permission`
- Filament plugin и ресурсы пользователей/ролей/прав
- feature-manager интеграция для включения/выключения auth-функций

Пакет не держит frontend UX. Например popup, cookie-storage и экран callback в Next.js живут вне этого модуля.

## Где что начинается и заканчивается

### Общий request flow

1. Роут регистрируется в [src/RootServiceProvider.php](./src/RootServiceProvider.php) и [routes/api.php](./routes/api.php).
2. Роут попадает в controller внутри `src/Features/*`.
3. Controller делегирует работу в action.
4. Action использует shared actions/helpers/models.
5. На выходе пакет либо:
   - возвращает JSON response
   - либо делает redirect обратно во frontend

### Credentials: register/login

Старт:
- `POST /api/auth/v1/register`
- `POST /api/auth/v1/login`

Внутри:
- вход в [src/Features/Credentials/CredentialsController.php](./src/Features/Credentials/CredentialsController.php)
- основная логика в `src/Features/Credentials/Actions/*`
- при успехе вызывается `MakeAuthDataAction`, который создаёт Sanctum token
- credentials provider синхронизируется через `auth_providers`

Финиш:
- JSON вида `token + user + roles`
- дальше frontend сам решает, куда класть token и как строить UX

### Password reset

Старт:
- `POST /api/auth/v1/restore-send`
- `POST /api/auth/v1/restore-password`

Внутри:
- генерация reset token
- отправка письма
- установка нового пароля

Финиш:
- JSON response со статусом операции

### Google OAuth

Старт:
- `GET /api/auth/v1/google/redirect?redirect_url=...`

Внутри:
- `RedirectAction` валидирует `redirect_url`
- собирается Socialite Google provider
- в `state` шифруется frontend redirect URL
- пользователь уходит в Google

Возврат:
- `GET /api/auth/v1/google/callback`
- `CallbackAction` получает Google user
- `ResolveGoogleAuthUserAction` ищет/создаёт пользователя
- `SyncAuthProviderAction` привязывает provider `google`
- `MakeAuthDataAction` выпускает token

Финиш:
- redirect обратно во frontend `redirect_url`
- при успехе в query добавляется `token`
- при ошибке в query добавляется `error`

На этом ответственность пакета заканчивается. Дальше frontend обрабатывает callback, popup и local cookie/session state.

### Authorized actions

Старт:
- `GET /api/auth/v1/me`
- `POST /api/auth/v1/logout`
- `POST /api/auth/v1/logout-all`

Внутри:
- все роуты идут под `auth:sanctum`
- действия лежат в `src/Features/Authorized/Actions/*`

Финиш:
- `me` отдаёт текущего пользователя
- `logout` удаляет текущий token
- `logout-all` удаляет все token пользователя

## Структура модуля

- `src/Features` — entrypoints по сценариям: Credentials, Google, Authorized
- `src/Actions` — переиспользуемые auth actions, общие для нескольких flow
- `src/Models` — Eloquent модели auth-домена
- `src/Data` — DTO/response data objects
- `src/Helpers/AuthHelper.php` — доступ к config и feature statuses
- `src/Services/AuthFeatureManager.php` — интеграция с feature manager
- `routes/api.php` — публичные и приватные auth endpoints
- `config/auth.php` — точки расширения и auth-конфиг
- `database` — миграции и сидеры
- `resources` — ассеты, dev views, email templates
- `tests` — feature coverage по маршрутам и actions

## Установка

### Установка в проект

`composer require "init/auth:^1.0"`

### Публикация ассетов

`php artisan vendor:publish --tag=auth-assets`

## Как модифицировать функционал

Большая часть логики пакета живёт в actions. Почти любой шаг можно переопределить через `config/auth.php`, не переписывая весь flow целиком.

<!-- BEGIN RX PACKAGE REFERENCE -->
# init/auth

Пакет init/auth из набора Init/Rx.

## Назначение

init/auth — Laravel/Composer package. Пакет подключается как отдельный Composer-модуль и держит свою область ответственности внутри namespace <code>Init\Auth\</code>, <code>Init\Auth\Database\Seeders\</code>.

- Пакет должен оставаться самостоятельным слоем: публичные контракты и сервисы живут здесь, host-приложение только подключает пакет и конфигурирует его.

## Установка

~~~bash
composer require init/auth
~~~

После установки выполните миграции и сидеры в host-приложении, если пакет содержит database-артефакты.

## Интеграция

Laravel service provider автообнаружения: <code>Init\Auth\RootServiceProvider</code>.

PSR-4 namespace:
- <code>Init\Auth\</code>
- <code>Init\Auth\Database\Seeders\</code>

Конфиги пакета:
- <code>init-auth.php</code>

Маршруты пакета:
- <code>api.php</code>
- <code>web.php</code>

## Состав пакета

- **Actions**: <code>Actions/BuildGoogleProviderAction.php</code>, <code>Actions/MakeAuthDataAction.php</code>, <code>Actions/ResolveGoogleAuthUserAction.php</code>, <code>Actions/SyncAuthProviderAction.php</code>, <code>Actions/SyncUserRoleAction.php</code>
- **Commands**: <code>Commands/CreateAdminUserCommand.php</code>
- **Data**: <code>Data/AuthData.php</code>, <code>Data/RoleData.php</code>, <code>Data/UserData.php</code>
- **Enums**: <code>Enums/AuthProviderType.php</code>
- **Features**: <code>Features/Authorized/Actions/CompleteRoleAction.php</code>, <code>Features/Authorized/Actions/LogoutAction.php</code>, <code>Features/Authorized/Actions/LogoutAllAction.php</code>, <code>Features/Authorized/Actions/MeAction.php</code>, <code>Features/Authorized/AuthorizedController.php</code>, <code>Features/Credentials/Actions/LoginAction.php</code>, <code>Features/Credentials/Actions/RegisterAction.php</code>, <code>Features/Credentials/Actions/RestorePasswordAction.php</code>, ...и еще 6
- **Filament**: <code>Filament/Cluster/CoreCluster.php</code>, <code>Filament/Cluster/Resources/Permissions/Pages/ListPermissions.php</code>, <code>Filament/Cluster/Resources/Permissions/PermissionResource.php</code>, <code>Filament/Cluster/Resources/Permissions/Tables/PermissionsTable.php</code>, <code>Filament/Cluster/Resources/Roles/Pages/CreateRole.php</code>, <code>Filament/Cluster/Resources/Roles/Pages/EditRole.php</code>, <code>Filament/Cluster/Resources/Roles/Pages/ListRoles.php</code>, <code>Filament/Cluster/Resources/Roles/RoleResource.php</code>, ...и еще 9
- **Helpers**: <code>Helpers/AuthHelper.php</code>
- **Models**: <code>Models/AuthProvider.php</code>, <code>Models/Permission.php</code>, <code>Models/Role.php</code>, <code>Models/User.php</code>
- **Root**: <code>RootServiceProvider.php</code>
- **Services**: <code>Services/AuthFeatureManager.php</code>

## Основные точки расширения

Actions:
- <code>Actions/BuildGoogleProviderAction.php</code>
- <code>Actions/MakeAuthDataAction.php</code>
- <code>Actions/ResolveGoogleAuthUserAction.php</code>
- <code>Actions/SyncAuthProviderAction.php</code>
- <code>Actions/SyncUserRoleAction.php</code>
- <code>Features/Authorized/Actions/CompleteRoleAction.php</code>
- <code>Features/Authorized/Actions/LogoutAction.php</code>
- <code>Features/Authorized/Actions/LogoutAllAction.php</code>
- <code>Features/Authorized/Actions/MeAction.php</code>
- <code>Features/Credentials/Actions/LoginAction.php</code>
- <code>Features/Credentials/Actions/RegisterAction.php</code>
- <code>Features/Credentials/Actions/RestorePasswordAction.php</code>
- <code>Features/Credentials/Actions/RestoreSendAction.php</code>
- <code>Features/Google/Actions/CallbackAction.php</code>
- <code>Features/Google/Actions/RedirectAction.php</code>

Models:
- <code>Models/AuthProvider.php</code>
- <code>Models/Permission.php</code>
- <code>Models/Role.php</code>
- <code>Models/User.php</code>

Services:
- <code>Services/AuthFeatureManager.php</code>

Commands:
- <code>Commands/CreateAdminUserCommand.php</code>

## Данные

Миграции:
- <code>0001_01_00_000000_create_users_table.php</code>
- <code>0001_01_00_000001_create_personal_access_tokens_table.php</code>
- <code>0001_01_00_000002_create_permission_tables.php</code>

Сидеры:
- <code>Role/DefaultRoleSeederDataFactory.php</code>
- <code>Role/RoleSeeder.php</code>
- <code>Role/RoleSeederDataFactory.php</code>
- <code>RootSeeder.php</code>
- <code>UserSeeder.php</code>

## Зависимости

Внутренние пакеты Init:
- <code>init/core-database ^1</code>
- <code>init/core-filament ^1</code>
- <code>init/core-feature-manager ^1</code>
- <code>init/core-support 0.*</code>

Внешние runtime-зависимости:
- <code>laravel/sanctum ^4.0</code>
- <code>spatie/laravel-package-tools ^1.16</code>
- <code>spatie/laravel-data ^4.20</code>
- <code>spatie/laravel-permission ^6.23</code>
- <code>laravel/socialite ^5.25</code>

## Разработка

- держите публичные контракты и DTO в <code>src/Contracts</code>, <code>src/Data</code> или ближайших существующих каталогах;
- регистрируйте Laravel bindings, migrations, routes, commands и Filament plugins через <code>RootServiceProvider</code>;
- если пакет является интеграционным слоем, не переносите в него базовую доменную модель;
- перед релизом проверьте autoload и минимальный сценарий подключения из host-приложения.
<!-- END RX PACKAGE REFERENCE -->
