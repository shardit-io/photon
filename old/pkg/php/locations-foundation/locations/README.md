# init/locations

Foundation-пакет для канонических локаций, импорта OSM-экстрактов и spatial-операций поверх PostgreSQL/PostGIS.

## Что дает пакет

- таблицы `location_countries`, `locations`, `location_import_runs`
- импорт OSM-экстракта в raw schema через `osm2pgsql`
- нормализацию raw OSM-данных в каноническую таблицу `locations`
- иерархию `parent_id`, собранную через PostGIS `ST_Covers`
- reusable actions для:
  - включения PostGIS/hstore/pgcrypto
  - импорта raw OSM
  - нормализации локаций
  - spatial contain / nearest / point resolve

## Что пакет сознательно не делает

- не навязывает frontend UX
- не строит listing search index
- не решает application-layer правила фильтрации

## Базовая команда

```bash
php artisan locations:sync-country KZ
```

Команда:

1. поднимает нужные PostgreSQL extensions
2. сохраняет country extract в `storage/app/private/locations/{country}`
3. импортирует raw OSM-таблицы через `osm2pgsql`
4. нормализует данные в `locations`
5. перестраивает `parent_id`

Если локальный extract уже существует, команда:

- использует его повторно, если remote-версия совпадает
- спросит перед повторной загрузкой, если remote-версия изменилась
- в non-interactive режиме оставит локальный файл и предложит `--force-download`

Полезные флаги:

```bash
php artisan locations:sync-country KZ --prefer-cached
php artisan locations:sync-country KZ --force-download
php artisan locations:sync-country KZ --path=/var/www/storage/app/private/locations/kz/custom.osm.pbf
```

## Зависимости окружения

- PostgreSQL
- PostGIS
- `osm2pgsql` в PATH или в `LOCATIONS_OSM2PGSQL_BINARY`

## Как донастроить PostgreSQL

Модуль рассчитан на PostgreSQL с установленными пакетами PostGIS. Сама миграция и sync-команда уже вызывают:

- `CREATE EXTENSION IF NOT EXISTS postgis`
- `CREATE EXTENSION IF NOT EXISTS hstore`
- `CREATE EXTENSION IF NOT EXISTS pgcrypto`

Но эти команды сработают только если расширения физически установлены в PostgreSQL.

### Docker

Для Docker самый простой вариант: использовать образ `postgis/postgis:16-3.5` вместо голого `postgres:16`.

### Linux / bare metal

Для PostgreSQL 16 обычно нужны пакеты уровня ОС:

```bash
sudo apt-get install postgresql-16-postgis-3 postgresql-16-postgis-3-scripts
```

или на Arch Linux:

```bash
sudo pacman -S postgis
```

После этого достаточно выполнить миграции пакета:

```bash
php artisan migrate
```

или уже полноценный импорт:

```bash
php artisan locations:sync-country KZ
```

Миграция сама попытается включить нужные extensions на текущем инстансе PostgreSQL.

### Проверка

```sql
SELECT extname
FROM pg_extension
WHERE extname IN ('postgis', 'hstore', 'pgcrypto');
```

Если все три расширения видны, модуль готов к работе.

## Расширение на другие страны

Новая страна добавляется через profile class, реализующий `Init\Locations\Contracts\CountryLocationProfile`, и через конфиг `locations.countries`.

## Package SDK

Ниже actions, которые пакет отдает наружу для повторного использования в проекте:

- `EnsurePostgisExtensionAction`
  Включает `postgis`, `hstore`, `pgcrypto` на текущем PostgreSQL-инстансе.
- `EnsureRawSchemaAction`
  Создает raw schema для OSM-таблиц, по умолчанию `locations_raw`.
- `UpsertCountryAction`
  Создает или обновляет запись страны в `location_countries` по country profile.
- `InspectCountryExtractAction`
  Проверяет локальный cached extract, делает `HEAD` на remote URL и решает, совпадает ли версия файла.
- `DownloadCountryExtractAction`
  Скачивает `.osm.pbf` extract в `storage/app/private/locations/...` и пишет sidecar metadata.
- `ImportCountryExtractAction`
  Запускает `osm2pgsql`, импортирует raw OSM-таблицы и чистит старые raw table prefixes перед повторным импортом.
- `NormalizeCountryLocationsAction`
  Переносит raw OSM-данные в каноническую таблицу `locations` по правилам country profile.
- `RebuildLocationHierarchyAction`
  Пересобирает `parent_id` для локаций через spatial contains / minimal parent area.
- `ResolveContainingLocationAction`
  Находит каноническую локацию, в полигон которой попадает заданная точка.
- `FindNearestLocationAction`
  Ищет ближайшую каноническую локацию по типу и стране.
- `ResolvePointLocationAction`
  Композитный action: пытается найти `region/city/district` по точке, а для fallback типов может переключаться на nearest search.

Типичный foundation flow для проекта:

1. `EnsurePostgisExtensionAction`
2. `EnsureRawSchemaAction`
3. `UpsertCountryAction`
4. `InspectCountryExtractAction`
5. `DownloadCountryExtractAction`
6. `ImportCountryExtractAction`
7. `NormalizeCountryLocationsAction`
8. `RebuildLocationHierarchyAction`
9. `ResolvePointLocationAction`

<!-- BEGIN RX PACKAGE REFERENCE -->
# init/locations

Locations foundation package with OSM import and PostGIS actions.

## Назначение

init/locations — Laravel/Composer package. Пакет подключается как отдельный Composer-модуль и держит свою область ответственности внутри namespace <code>Init\Locations\</code>.

- Пакет должен оставаться самостоятельным слоем: публичные контракты и сервисы живут здесь, host-приложение только подключает пакет и конфигурирует его.

## Установка

~~~bash
composer require init/locations
~~~

После установки выполните миграции и сидеры в host-приложении, если пакет содержит database-артефакты.

## Интеграция

Laravel service provider автообнаружения: <code>Init\Locations\RootServiceProvider</code>.

PSR-4 namespace:
- <code>Init\Locations\</code>

Конфиги пакета:
- <code>locations.php</code>

Маршруты пакета не обнаружены.

## Состав пакета

- **Actions**: <code>Actions/DownloadCountryExtractAction.php</code>, <code>Actions/EnsurePostgisExtensionAction.php</code>, <code>Actions/EnsureRawSchemaAction.php</code>, <code>Actions/FindNearestLocationAction.php</code>, <code>Actions/ImportCountryExtractAction.php</code>, <code>Actions/InspectCountryExtractAction.php</code>, <code>Actions/NormalizeCountryLocationsAction.php</code>, <code>Actions/RebuildLocationHierarchyAction.php</code>, ...и еще 3
- **Commands**: <code>Commands/SyncCountryOsmLocationsCommand.php</code>
- **Contracts**: <code>Contracts/CountryLocationProfile.php</code>
- **Exceptions**: <code>Exceptions/UnknownCountryLocationProfileException.php</code>, <code>Exceptions/UnsupportedLocationsDatabaseException.php</code>
- **Filament**: <code>Filament/Cluster/LocationsCluster.php</code>, <code>Filament/Cluster/Resources/LocationCountries/LocationCountryResource.php</code>, <code>Filament/Cluster/Resources/LocationCountries/Pages/CreateLocationCountry.php</code>, <code>Filament/Cluster/Resources/LocationCountries/Pages/EditLocationCountry.php</code>, <code>Filament/Cluster/Resources/LocationCountries/Pages/ListLocationCountries.php</code>, <code>Filament/Cluster/Resources/LocationCountries/Schemas/LocationCountryForm.php</code>, <code>Filament/Cluster/Resources/LocationCountries/Tables/LocationCountriesTable.php</code>, <code>Filament/Cluster/Resources/Locations/LocationResource.php</code>, ...и еще 7
- **Models**: <code>Models/Location.php</code>, <code>Models/LocationCountry.php</code>, <code>Models/LocationImportRun.php</code>
- **Root**: <code>RootServiceProvider.php</code>
- **Support**: <code>Support/Countries/KazakhstanCountryLocationProfile.php</code>, <code>Support/CountryProfileRegistry.php</code>

## Основные точки расширения

Actions:
- <code>Actions/DownloadCountryExtractAction.php</code>
- <code>Actions/EnsurePostgisExtensionAction.php</code>
- <code>Actions/EnsureRawSchemaAction.php</code>
- <code>Actions/FindNearestLocationAction.php</code>
- <code>Actions/ImportCountryExtractAction.php</code>
- <code>Actions/InspectCountryExtractAction.php</code>
- <code>Actions/NormalizeCountryLocationsAction.php</code>
- <code>Actions/RebuildLocationHierarchyAction.php</code>
- <code>Actions/ResolveContainingLocationAction.php</code>
- <code>Actions/ResolvePointLocationAction.php</code>
- <code>Actions/UpsertCountryAction.php</code>

Models:
- <code>Models/Location.php</code>
- <code>Models/LocationCountry.php</code>
- <code>Models/LocationImportRun.php</code>

Commands:
- <code>Commands/SyncCountryOsmLocationsCommand.php</code>

## Данные

Миграции:
- <code>0010_01_01_001001_create_locations_tables.php</code>

Сидеры не обнаружены.

## Зависимости

Внутренние пакеты Init:
- <code>init/core-filament ^1.0</code>

Внешние runtime-зависимости:
- <code>spatie/laravel-package-tools ^1.16</code>
- <code>symfony/process ^7.3</code>

## Разработка

- держите публичные контракты и DTO в <code>src/Contracts</code>, <code>src/Data</code> или ближайших существующих каталогах;
- регистрируйте Laravel bindings, migrations, routes, commands и Filament plugins через <code>RootServiceProvider</code>;
- если пакет является интеграционным слоем, не переносите в него базовую доменную модель;
- перед релизом проверьте autoload и минимальный сценарий подключения из host-приложения.
<!-- END RX PACKAGE REFERENCE -->
