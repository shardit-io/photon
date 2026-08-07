# init/parties-listing

Пакет init/parties-listing из набора Init/Rx.

## Назначение

init/parties-listing — Laravel/Composer package. Пакет подключается как отдельный Composer-модуль и держит свою область ответственности внутри namespace <code>Init\Parties\Listing\</code>, <code>Init\Parties\Listing\Database\Seeders\</code>.

- Пакет должен оставаться самостоятельным слоем: публичные контракты и сервисы живут здесь, host-приложение только подключает пакет и конфигурирует его.

## Установка

~~~bash
composer require init/parties-listing
~~~

После установки выполните миграции и сидеры в host-приложении, если пакет содержит database-артефакты.

## Интеграция

Laravel service provider автообнаружения: <code>Init\Parties\Listing\RootServiceProvider</code>.

PSR-4 namespace:
- <code>Init\Parties\Listing\</code>
- <code>Init\Parties\Listing\Database\Seeders\</code>

Конфиги пакета:
- <code>parties-listing.php</code>

Маршруты пакета:
- <code>api.php</code>

## Состав пакета

- **Enums**: <code>Enums/PartyListingStatus.php</code>, <code>Enums/PartyListingTaxonomy.php</code>
- **Ext**: <code>Ext/PartyListingFilamentExtRegistry.php</code>
- **Filament**: <code>Filament/Resources/Categories/CategoryResource.php</code>, <code>Filament/Resources/Categories/Pages/CreateCategory.php</code>, <code>Filament/Resources/Categories/Pages/EditCategory.php</code>, <code>Filament/Resources/Categories/Pages/ListCategories.php</code>, <code>Filament/Resources/Categories/Schemas/CategoryForm.php</code>, <code>Filament/Resources/Categories/Tables/CategoriesTable.php</code>, <code>Filament/Resources/Listings/Components/PartyAddressListingPlateEntry.php</code>, <code>Filament/Resources/Listings/Components/PartyContactListingPlateEntry.php</code>, ...и еще 10
- **Http**: <code>Http/PartyListingsController.php</code>
- **Models**: <code>Models/PartyListing.php</code>, <code>Models/PartyListingTranslation.php</code>
- **Root**: <code>RootServiceProvider.php</code>
- **Support**: <code>Support/PartyListingSubjectPresenter.php</code>, <code>Support/TranslatableLocales.php</code>

## Основные точки расширения

Models:
- <code>Models/PartyListing.php</code>
- <code>Models/PartyListingTranslation.php</code>

## Данные

Миграции:
- <code>0010_01_01_001001_create_listing_table.php</code>
- <code>0010_01_01_001002_create_party_listing_translations_table.php</code>

Сидеры:
- <code>CategorySeederDataProvider.php</code>
- <code>CategoryTermsSeeder.php</code>
- <code>ListingSeeder.php</code>
- <code>RootSeeder.php</code>

## Зависимости

Внутренние пакеты Init:
- <code>init/settings ^1 || dev-main</code>
- <code>init/core-database ^1</code>
- <code>init/core-filament ^1</code>
- <code>init/filament-extensions ^1</code>
- <code>init/core-feature-manager ^1</code>
- <code>init/core-support 0.*</code>
- <code>init/parties ^1 || dev-main</code>
- <code>init/comment ^1</code>
- <code>init/reaction ^1</code>
- <code>init/taxonomy ^2 || dev-main</code>
- <code>init/spatie-medialibrary ^1</code>
- <code>init/view ^1</code>

Внешние runtime-зависимости:
- <code>spatie/laravel-package-tools ^1.16</code>
- <code>astrotomic/laravel-translatable ^11.16</code>

## Разработка

- держите публичные контракты и DTO в <code>src/Contracts</code>, <code>src/Data</code> или ближайших существующих каталогах;
- регистрируйте Laravel bindings, migrations, routes, commands и Filament plugins через <code>RootServiceProvider</code>;
- если пакет является интеграционным слоем, не переносите в него базовую доменную модель;
- перед релизом проверьте autoload и минимальный сценарий подключения из host-приложения.
