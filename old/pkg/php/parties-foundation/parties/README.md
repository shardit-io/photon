# init/parties

Пакет init/parties из набора Init/Rx.

## Назначение

init/parties — Laravel/Composer package. Пакет подключается как отдельный Composer-модуль и держит свою область ответственности внутри namespace <code>Init\Parties\</code>, <code>Init\Parties\Database\Seeders\</code>.

- Пакет должен оставаться самостоятельным слоем: публичные контракты и сервисы живут здесь, host-приложение только подключает пакет и конфигурирует его.

## Установка

~~~bash
composer require init/parties
~~~

После установки выполните миграции и сидеры в host-приложении, если пакет содержит database-артефакты.

## Интеграция

Laravel service provider автообнаружения: <code>Init\Parties\RootServiceProvider</code>.

PSR-4 namespace:
- <code>Init\Parties\</code>
- <code>Init\Parties\Database\Seeders\</code>

Конфиги пакета:
- <code>parties.php</code>

Маршруты пакета:
- <code>api.php</code>

## Состав пакета

- **Actions**: <code>Actions/CreateOrganizationParty.php</code>, <code>Actions/CreateParty.php</code>, <code>Actions/CreatePersonParty.php</code>
- **Enums**: <code>Enums/PartyCapabilityEnum.php</code>, <code>Enums/PartyCapabilityStatus.php</code>, <code>Enums/PartyIdentifierEnum.php</code>, <code>Enums/PartyOrganizationType.php</code>, <code>Enums/PartyPersonGender.php</code>, <code>Enums/PartyStatus.php</code>, <code>Enums/PartyType.php</code>
- **Ext**: <code>Ext/PartyAddressFilamentExtRegistry.php</code>, <code>Ext/PartyContactFilamentExtRegistry.php</code>, <code>Ext/PartyFilamentExtRegistry.php</code>
- **Filament**: <code>Filament/Cluster/PartiesCluster.php</code>, <code>Filament/Cluster/Resources/Parties/Pages/CreateParty.php</code>, <code>Filament/Cluster/Resources/Parties/Pages/EditParty.php</code>, <code>Filament/Cluster/Resources/Parties/Pages/ListParties.php</code>, <code>Filament/Cluster/Resources/Parties/Pages/ManagePartyAddress.php</code>, <code>Filament/Cluster/Resources/Parties/Pages/ManagePartyContact.php</code>, <code>Filament/Cluster/Resources/Parties/PartyResource.php</code>, <code>Filament/Cluster/Resources/Parties/Schemas/PartyAddressesSection.php</code>, ...и еще 24
- **Models**: <code>Models/Party.php</code>, <code>Models/PartyAddress.php</code>, <code>Models/PartyCapability.php</code>, <code>Models/PartyContact.php</code>, <code>Models/PartyIdentifier.php</code>, <code>Models/PartyOrganizationProfile.php</code>, <code>Models/PartyPersonProfile.php</code>, <code>Models/PartyRelationship.php</code>, ...и еще 2
- **Root**: <code>RootServiceProvider.php</code>

## Основные точки расширения

Actions:
- <code>Actions/CreateOrganizationParty.php</code>
- <code>Actions/CreateParty.php</code>
- <code>Actions/CreatePersonParty.php</code>

Models:
- <code>Models/Party.php</code>
- <code>Models/PartyAddress.php</code>
- <code>Models/PartyCapability.php</code>
- <code>Models/PartyContact.php</code>
- <code>Models/PartyIdentifier.php</code>
- <code>Models/PartyOrganizationProfile.php</code>
- <code>Models/PartyPersonProfile.php</code>
- <code>Models/PartyRelationship.php</code>
- <code>Models/PartyTag.php</code>
- <code>Models/PartyTagAssignment.php</code>

## Данные

Миграции:
- <code>0001_01_01_001001_create_parties_table.php</code>

Сидеры:
- <code>RootSeeder.php</code>

## Зависимости

Внутренние пакеты Init:
- <code>init/core-database ^1</code>
- <code>init/core-filament ^1</code>
- <code>init/core-feature-manager ^1</code>
- <code>init/core-support 0.*</code>

Внешние runtime-зависимости:
- <code>spatie/laravel-package-tools ^1.16</code>
- <code>spatie/laravel-medialibrary ^11.21</code>
- <code>filament/spatie-laravel-media-library-plugin ^5.0</code>

## Разработка

- держите публичные контракты и DTO в <code>src/Contracts</code>, <code>src/Data</code> или ближайших существующих каталогах;
- регистрируйте Laravel bindings, migrations, routes, commands и Filament plugins через <code>RootServiceProvider</code>;
- если пакет является интеграционным слоем, не переносите в него базовую доменную модель;
- перед релизом проверьте autoload и минимальный сценарий подключения из host-приложения.
