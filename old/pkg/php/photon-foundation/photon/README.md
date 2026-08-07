# init/photon

Foundation Laravel package for Photon manifest contracts and integration registries.

## Назначение

init/photon — Laravel/Composer package; Photon integration or runtime layer. Пакет подключается как отдельный Composer-модуль и держит свою область ответственности внутри namespace <code>Init\Photon\</code>, <code>Init\Photon\Database\Seeders\</code>.

- Этот пакет находится в слое Photon. Доменная логика должна оставаться в базовых пакетах, а здесь должны быть только адаптеры, настройки страниц, runtime-провайдеры или UI-kit для конструктора.

## Установка

~~~bash
composer require init/photon
~~~

После установки выполните миграции и сидеры в host-приложении, если пакет содержит database-артефакты.

## Интеграция

Laravel service provider автообнаружения: <code>Init\Photon\RootServiceProvider</code>.

PSR-4 namespace:
- <code>Init\Photon\</code>
- <code>Init\Photon\Database\Seeders\</code>

Конфиги пакета:
- <code>photon.php</code>

Маршруты пакета:
- <code>api.php</code>

## Versioned-State Studio API

The Photon API exposes package-owned Studio endpoints under the configured
Photon API prefix:

- document/aggregate history with pagination;
- revision, time, and release preview lenses;
- restore by appending a new event;
- server stale-draft status;
- release list, create/update, schedule, publish, cancel, and contents;
- editor-visible operations;
- typed unsupported response for generic command attempts.

Concrete domain commands remain package-owned. Next.js hosts call these
endpoints through an injected transport such as
`createLaravelPhotonVersionedStateTransport()` and must not proxy them through a
generic Next.js command gateway.

## Состав пакета

- **Assets**: <code>Assets/MediaLibraryPhotonAssetResolver.php</code>, <code>Assets/PassthroughPhotonAssetResolver.php</code>
- **Authorization**: <code>Authorization/DenyAllPhotonAuthorizer.php</code>
- **Commands**: <code>Commands/MigratePhotonLocalizedDocumentsCommand.php</code>
- **Contracts**: <code>Contracts/PhotonAssetResolver.php</code>, <code>Contracts/PhotonAuthorizer.php</code>, <code>Contracts/PhotonDocumentDefinition.php</code>, <code>Contracts/PhotonIntegration.php</code>
- **Data**: <code>Data/PhotonAreaData.php</code>, <code>Data/PhotonBlockData.php</code>, <code>Data/PhotonDocumentData.php</code>
- **Http**: <code>Http/Controllers/CreatePhotonPageController.php</code>, <code>Http/Controllers/ListPhotonIntegrationsController.php</code>, <code>Http/Controllers/ListPhotonPagesController.php</code>, <code>Http/Controllers/ResolvePhotonPageController.php</code>, <code>Http/Controllers/SavePhotonDocumentController.php</code>, <code>Http/Controllers/SavePhotonPageController.php</code>, <code>Http/Controllers/SearchPhotonPagesController.php</code>, <code>Http/Controllers/ShowPhotonDocumentController.php</code>, ...и еще 1
- **Models**: <code>Models/PhotonDocument.php</code>
- **Pages**: <code>Pages/Contracts/PhotonPageDefinition.php</code>, <code>Pages/Contracts/PhotonPageRuntimeDataProvider.php</code>, <code>Pages/Contracts/PhotonPageSettingsExtension.php</code>, <code>Pages/Contracts/PhotonSearchablePageDefinition.php</code>, <code>Pages/Registry/PhotonPageRegistry.php</code>, <code>Pages/Registry/PhotonPageRuntimeDataRegistry.php</code>, <code>Pages/Registry/PhotonPageSettingsExtensionRegistry.php</code>, <code>Pages/Services/PhotonPageManager.php</code>, ...и еще 1
- **ProfileSeeding**: <code>ProfileSeeding/PhotonProfileSeedSnapshotFactory.php</code>
- **Registry**: <code>Registry/PhotonDocumentRegistry.php</code>, <code>Registry/PhotonIntegrationRegistry.php</code>
- **Root**: <code>RootServiceProvider.php</code>
- **Search**: <code>Search/Services/PhotonSearchService.php</code>, <code>Search/Services/PhotonSearchTextExtractor.php</code>, <code>Search/Support/PhotonSearchPageCandidate.php</code>
- **Site**: <code>Site/Contracts/PhotonSiteFrameRegionDefinition.php</code>, <code>Site/Contracts/PhotonSiteSettingsExtension.php</code>, <code>Site/Frame/FooterPhotonSiteFrameRegion.php</code>, <code>Site/Frame/HeaderPhotonSiteFrameRegion.php</code>, <code>Site/Models/PhotonSiteSetting.php</code>, <code>Site/Registry/PhotonSiteFrameRegionRegistry.php</code>, <code>Site/Registry/PhotonSiteSettingsExtensionRegistry.php</code>, <code>Site/Services/PhotonSiteManager.php</code>, ...и еще 1
- **Storage**: <code>Storage/PhotonDocumentStore.php</code>
- **Support**: <code>Support/PhotonLocalizationManifest.php</code>, <code>Support/PhotonLocalizedDocument.php</code>
- **Workspace**: <code>Workspace/Exceptions/PhotonWorkspaceHeadMismatchException.php</code>, <code>Workspace/Exceptions/PhotonWorkspaceReadonlyException.php</code>, <code>Workspace/Exceptions/PhotonWorkspaceVersioningUnavailableException.php</code>, <code>Workspace/Models/PhotonWorkspaceValue.php</code>, <code>Workspace/Support/InteractsWithPhotonWorkspace.php</code>, <code>Workspace/PhotonRequestWorkspaceResolver.php</code>, <code>Workspace/PhotonWorkspace.php</code>, <code>Workspace/PhotonWorkspaceContext.php</code>, ...и еще 3

## Основные точки расширения

Models:
- <code>Models/PhotonDocument.php</code>
- <code>Site/Models/PhotonSiteSetting.php</code>
- <code>Workspace/Models/PhotonWorkspaceValue.php</code>

Services:
- <code>Pages/Services/PhotonPageManager.php</code>
- <code>Search/Services/PhotonSearchService.php</code>
- <code>Search/Services/PhotonSearchTextExtractor.php</code>
- <code>Site/Services/PhotonSiteManager.php</code>

Commands:
- <code>Commands/MigratePhotonLocalizedDocumentsCommand.php</code>

## Данные

Миграции:
- <code>2026_03_31_000000_add_uuid_to_photon_documents_table.php</code>
- <code>2026_04_10_000000_add_locale_to_photon_documents_table.php</code>

Сидеры:
- <code>DefaultPhotonProfileSeeder.php</code>
- <code>RootSeeder.php</code>

## Зависимости

Внутренние пакеты Init:
- <code>init/core-database ^1.0</code>
- <code>init/settings dev-main || ^1.0</code>
- <code>init/spatie-medialibrary-temporary-uploads dev-main || ^1.0</code>

Внешние runtime-зависимости:
- <code>spatie/laravel-medialibrary ^11.21</code>
- <code>spatie/laravel-data ^4.20</code>
- <code>spatie/laravel-package-tools ^1.16</code>

## Разработка

- держите публичные контракты и DTO в <code>src/Contracts</code>, <code>src/Data</code> или ближайших существующих каталогах;
- регистрируйте Laravel bindings, migrations, routes, commands и Filament plugins через <code>RootServiceProvider</code>;
- если пакет является интеграционным слоем, не переносите в него базовую доменную модель;
- перед релизом проверьте autoload и минимальный сценарий подключения из host-приложения.
