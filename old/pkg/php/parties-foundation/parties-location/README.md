# INIT Parties Location

`init/parties-location` добавляет extension для связи `PartyAddress` из `init/parties` с канонической `Location` из `init/locations`.

Пакет предназначен для сценариев, где:

- адрес `Party` нужно привязать к нормализованной локации
- локацию нужно иметь возможность выбрать вручную
- локацию нужно уметь переопределять по сохраненным координатам адреса
- сохранение привязки должно происходить либо по явному `Save`, либо через job-резолвер

## Возможности

- таблица `party_address_locations`
- relation `locationBinding()` на `PartyAddress`
- relation `partyAddressBindings()` на `Location`
- Filament-плитка `Локация` в карточке адреса
- отдельная custom page для управления привязкой
- action `Переопределить по координатам`, который только подставляет найденную `Location` в форму
- action для `upsert` привязки адреса к `Location`
- job-обертку, которая резолвит и сохраняет binding в таблицу

## Установка

```bash
composer require init/parties-location
php artisan migrate
```

Опционально можно вынести очередь для job-обертки в `.env`:

```dotenv
PARTIES_LOCATION_RESOLVE_PARTY_ADDRESS_LOCATION_QUEUE=parties-location
```

## Структура данных

Пакет создает таблицу `party_address_locations` со следующими полями:

- `id`
- `party_address_id`
- `loc_id`
- `created_at`
- `updated_at`

Ограничения:

- один `PartyAddress` может иметь не более одной связанной `Location`
- одна `Location` может использоваться у многих адресов

## Доступные отношения

### На `PartyAddress`

```php
$address->locationBinding();
```

### На `Location`

```php
$location->partyAddressBindings();
```

## Filament

Пакет регистрирует:

- плитку `Локация` на manage-page адреса участника
- отдельную страницу управления привязкой адреса к `Location`
- header action для переопределения локации по координатам адреса

Основной UX:

1. Открыть адрес `Party`
2. Перейти в плитку `Локация`
3. Выбрать `Location` вручную или нажать `Переопределить по координатам`
4. Проверить выбранную локацию
5. Нажать `Сохранить локацию`

## Action-обертка

Пакет предоставляет action:

```php
use Init\Parties\Location\Actions\ResolvePartyAddressLocationAction;

$location = app(ResolvePartyAddressLocationAction::class)->execute($addressId);
```

Action:

- загружает `PartyAddress`
- берет его координаты
- вызывает `ResolvePointLocationAction` из `init/locations`
- возвращает наиболее специфичную найденную локацию
- ничего не сохраняет в БД

## Action сохранения binding

Пакет также предоставляет action:

```php
use Init\Parties\Location\Actions\UpsertPartyAddressLocationAction;

$binding = app(UpsertPartyAddressLocationAction::class)->execute($addressId, $location);
```

Action:

- делает `updateOrCreate` по `party_address_id`
- обновляет `loc_id`, если адрес уже был привязан к другой `Location`
- возвращает сохраненный `PartyAddressLocation`

## Job-обертка

Пакет также предоставляет job:

```php
use Init\Parties\Location\Jobs\ResolvePartyAddressLocationJob;

ResolvePartyAddressLocationJob::dispatch($addressId);
```

Имя очереди берется из конфига `parties-location.resolve_party_address_location_queue`
и может быть задано через `PARTIES_LOCATION_RESOLVE_PARTY_ADDRESS_LOCATION_QUEUE`.

Job:

- загружает адрес
- резолвит наиболее специфичную `Location`
- если локация найдена, делает `upsert` в `party_address_locations`
- если локация не найдена, ничего не меняет

<!-- BEGIN RX PACKAGE REFERENCE -->
# init/parties-location

PartyAddress to Location extension package.

## Назначение

init/parties-location — Laravel/Composer package. Пакет подключается как отдельный Composer-модуль и держит свою область ответственности внутри namespace <code>Init\Parties\Location\</code>.

- Пакет должен оставаться самостоятельным слоем: публичные контракты и сервисы живут здесь, host-приложение только подключает пакет и конфигурирует его.

## Установка

~~~bash
composer require init/parties-location
~~~

После установки выполните миграции и сидеры в host-приложении, если пакет содержит database-артефакты.

## Интеграция

Laravel service provider автообнаружения: <code>Init\Parties\Location\RootServiceProvider</code>.

PSR-4 namespace:
- <code>Init\Parties\Location\</code>

Конфиги пакета:
- <code>parties-location.php</code>

Маршруты пакета не обнаружены.

## Состав пакета

- **Actions**: <code>Actions/ResolvePartyAddressLocationAction.php</code>, <code>Actions/UpsertPartyAddressLocationAction.php</code>
- **Filament**: <code>Filament/Resources/PartyAddressLocations/Components/PartyAddressLocationPlateEntry.php</code>, <code>Filament/Resources/PartyAddressLocations/Pages/ManagePartyAddressLocation.php</code>, <code>Filament/Resources/PartyAddressLocations/PartyAddressLocationResource.php</code>, <code>Filament/Resources/PartyAddressLocations/Schemas/PartyAddressLocationManageForm.php</code>, <code>Filament/RootPlugin.php</code>
- **Jobs**: <code>Jobs/ResolvePartyAddressLocationJob.php</code>
- **Models**: <code>Models/PartyAddressLocation.php</code>
- **Root**: <code>RootServiceProvider.php</code>
- **Support**: <code>Support/PartyAddressLocationPresenter.php</code>

## Основные точки расширения

Actions:
- <code>Actions/ResolvePartyAddressLocationAction.php</code>
- <code>Actions/UpsertPartyAddressLocationAction.php</code>

Models:
- <code>Models/PartyAddressLocation.php</code>

## Данные

Миграции:
- <code>0011_01_01_001001_create_party_address_locations_table.php</code>

Сидеры не обнаружены.

## Зависимости

Внутренние пакеты Init:
- <code>init/core-filament ^1</code>
- <code>init/parties ^1</code>
- <code>init/locations ^1</code>

Внешние runtime-зависимости:
- <code>spatie/laravel-package-tools ^1.16</code>

## Разработка

- держите публичные контракты и DTO в <code>src/Contracts</code>, <code>src/Data</code> или ближайших существующих каталогах;
- регистрируйте Laravel bindings, migrations, routes, commands и Filament plugins через <code>RootServiceProvider</code>;
- если пакет является интеграционным слоем, не переносите в него базовую доменную модель;
- перед релизом проверьте autoload и минимальный сценарий подключения из host-приложения.
<!-- END RX PACKAGE REFERENCE -->
