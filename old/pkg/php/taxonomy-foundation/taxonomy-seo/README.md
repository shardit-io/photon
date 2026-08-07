# init/taxonomy-seo

SEO integration package for init/taxonomy.

## Назначение

init/taxonomy-seo — Laravel/Composer package; SEO integration layer; taxonomy domain layer. Пакет подключается как отдельный Composer-модуль и держит свою область ответственности внутри namespace <code>Init\TaxonomySeo\</code>, <code>Init\TaxonomySeo\Database\Seeders\</code>.

- Этот пакет является SEO-слоем. Он должен подключать SEO-возможности к доменному пакету, не перенося доменную модель в SEO-пакет.

## Установка

~~~bash
composer require init/taxonomy-seo
~~~

После установки выполните миграции и сидеры в host-приложении, если пакет содержит database-артефакты.

## Интеграция

Laravel service provider автообнаружения: <code>Init\TaxonomySeo\RootServiceProvider</code>.

PSR-4 namespace:
- <code>Init\TaxonomySeo\</code>
- <code>Init\TaxonomySeo\Database\Seeders\</code>

Конфиги пакета не обнаружены.

Маршруты пакета не обнаружены.

## Состав пакета

- **Filament**: <code>Filament/Resources/TaxonomyTerms/Components/TaxonomyTermSeoPlateEntry.php</code>, <code>Filament/Resources/TaxonomyTerms/Components/TaxonomyTermSeoSection.php</code>
- **Root**: <code>RootServiceProvider.php</code>

## Основные точки расширения

- Основная точка входа сейчас находится в <code>RootServiceProvider</code> и регистрационных классах пакета.

## Данные

Миграции не обнаружены.

Сидеры:
- <code>DefaultTaxonomySeoTemplatesSeeder.php</code>
- <code>RootSeeder.php</code>

## Зависимости

Внутренние пакеты Init:
- <code>init/core-database ^1</code>
- <code>init/parties ^1</code>
- <code>init/taxonomy ^2</code>
- <code>init/seo ^1</code>

Внешние runtime-зависимости:
- <code>spatie/laravel-package-tools ^1.16</code>

## Разработка

- держите публичные контракты и DTO в <code>src/Contracts</code>, <code>src/Data</code> или ближайших существующих каталогах;
- регистрируйте Laravel bindings, migrations, routes, commands и Filament plugins через <code>RootServiceProvider</code>;
- если пакет является интеграционным слоем, не переносите в него базовую доменную модель;
- перед релизом проверьте autoload и минимальный сценарий подключения из host-приложения.
