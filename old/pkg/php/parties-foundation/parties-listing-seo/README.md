# init/parties-listing-seo

SEO integration package for init/parties-listing.

## Назначение

init/parties-listing-seo — Laravel/Composer package; SEO integration layer. Пакет подключается как отдельный Composer-модуль и держит свою область ответственности внутри namespace <code>Init\Parties\Listing\Seo\</code>, <code>Init\Parties\Listing\Seo\Database\Seeders\</code>.

- Этот пакет является SEO-слоем. Он должен подключать SEO-возможности к доменному пакету, не перенося доменную модель в SEO-пакет.

## Установка

~~~bash
composer require init/parties-listing-seo
~~~

После установки выполните миграции и сидеры в host-приложении, если пакет содержит database-артефакты.

## Интеграция

Laravel service provider автообнаружения: <code>Init\Parties\Listing\Seo\RootServiceProvider</code>.

PSR-4 namespace:
- <code>Init\Parties\Listing\Seo\</code>
- <code>Init\Parties\Listing\Seo\Database\Seeders\</code>

Конфиги пакета не обнаружены.

Маршруты пакета не обнаружены.

## Состав пакета

- **Filament**: <code>Filament/Resources/Listings/Components/PartyListingSeoPlateEntry.php</code>, <code>Filament/Resources/Listings/Components/PartyListingSeoSection.php</code>
- **Root**: <code>RootServiceProvider.php</code>

## Основные точки расширения

- Основная точка входа сейчас находится в <code>RootServiceProvider</code> и регистрационных классах пакета.

## Данные

Миграции не обнаружены.

Сидеры:
- <code>DefaultPartyListingSeoTemplatesSeeder.php</code>
- <code>RootSeeder.php</code>

## Зависимости

Внутренние пакеты Init:
- <code>init/core-database ^1</code>
- <code>init/parties ^1</code>
- <code>init/parties-listing ^2</code>
- <code>init/seo ^1</code>

Внешние runtime-зависимости:
- <code>spatie/laravel-package-tools ^1.16</code>

## Разработка

- держите публичные контракты и DTO в <code>src/Contracts</code>, <code>src/Data</code> или ближайших существующих каталогах;
- регистрируйте Laravel bindings, migrations, routes, commands и Filament plugins через <code>RootServiceProvider</code>;
- если пакет является интеграционным слоем, не переносите в него базовую доменную модель;
- перед релизом проверьте autoload и минимальный сценарий подключения из host-приложения.
