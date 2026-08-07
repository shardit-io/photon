# init/taxonomy

Пакет init/taxonomy из набора Init/Rx.

## Назначение

init/taxonomy — Laravel/Composer package; taxonomy domain layer. Пакет подключается как отдельный Composer-модуль и держит свою область ответственности внутри namespace <code>Init\Taxonomy\</code>, <code>Init\Taxonomy\Database\Seeders\</code>.

- Пакет должен оставаться самостоятельным слоем: публичные контракты и сервисы живут здесь, host-приложение только подключает пакет и конфигурирует его.

## Установка

~~~bash
composer require init/taxonomy
~~~

После установки выполните миграции и сидеры в host-приложении, если пакет содержит database-артефакты.

## Интеграция

Laravel service provider автообнаружения: <code>Init\Taxonomy\RootServiceProvider</code>.

PSR-4 namespace:
- <code>Init\Taxonomy\</code>
- <code>Init\Taxonomy\Database\Seeders\</code>

Конфиги пакета:
- <code>taxonomy.php</code>

Маршруты пакета:
- <code>api.php</code>

## Состав пакета

- **Actions**: <code>Actions/MakeTermsTreeAction.php</code>
- **Commands**: <code>Commands/FixTreeCommand.php</code>
- **Data**: <code>Data/TaxonomyTermData.php</code>
- **Ext**: <code>Ext/TaxonomyTermFilamentExtRegistry.php</code>
- **Filament**: <code>Filament/Cluster/Resources/Taxonomies/Pages/CreateTaxonomy.php</code>, <code>Filament/Cluster/Resources/Taxonomies/Pages/EditTaxonomy.php</code>, <code>Filament/Cluster/Resources/Taxonomies/Pages/ListTaxonomies.php</code>, <code>Filament/Cluster/Resources/Taxonomies/Schemas/TaxonomyForm.php</code>, <code>Filament/Cluster/Resources/Taxonomies/Tables/TaxonomiesTable.php</code>, <code>Filament/Cluster/Resources/Taxonomies/TaxonomyResource.php</code>, <code>Filament/Cluster/Resources/TaxonomyTerms/Pages/CreateTaxonomyTerm.php</code>, <code>Filament/Cluster/Resources/TaxonomyTerms/Pages/EditTaxonomyTerm.php</code>, ...и еще 6
- **Http**: <code>Http/TermsController.php</code>
- **Models**: <code>Models/Taxonomy.php</code>, <code>Models/TaxonomyTerm.php</code>, <code>Models/TaxonomyTermTranslation.php</code>, <code>Models/TaxonomyTranslation.php</code>
- **Root**: <code>RootServiceProvider.php</code>
- **Support**: <code>Support/TranslatableLocales.php</code>

## Основные точки расширения

Actions:
- <code>Actions/MakeTermsTreeAction.php</code>

Models:
- <code>Models/Taxonomy.php</code>
- <code>Models/TaxonomyTerm.php</code>
- <code>Models/TaxonomyTermTranslation.php</code>
- <code>Models/TaxonomyTranslation.php</code>

Commands:
- <code>Commands/FixTreeCommand.php</code>

## Данные

Миграции:
- <code>0001_01_01_000000_create_taxonomy_tables.php</code>
- <code>0001_01_01_000001_create_taxonomy_translation_tables.php</code>

Сидеры:
- <code>RootSeeder.php</code>

## Зависимости

Внутренние пакеты Init:
- <code>init/settings ^1 || dev-main</code>
- <code>init/core-database ^1.0</code>
- <code>init/core-filament ^1.0</code>

Внешние runtime-зависимости:
- <code>spatie/laravel-package-tools ^1.16</code>
- <code>astrotomic/laravel-translatable ^11.16</code>
- <code>kalnoy/nestedset ^6.0</code>
- <code>spatie/laravel-sluggable ^3.7</code>
- <code>codewithdennis/filament-select-tree 4.x</code>
- <code>spatie/laravel-data ^4.20</code>

## Разработка

- держите публичные контракты и DTO в <code>src/Contracts</code>, <code>src/Data</code> или ближайших существующих каталогах;
- регистрируйте Laravel bindings, migrations, routes, commands и Filament plugins через <code>RootServiceProvider</code>;
- если пакет является интеграционным слоем, не переносите в него базовую доменную модель;
- перед релизом проверьте autoload и минимальный сценарий подключения из host-приложения.
