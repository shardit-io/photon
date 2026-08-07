# init/settings

Shared locale registry and settings foundation package.

## Назначение

init/settings — Laravel/Composer package; settings/locale layer. Пакет подключается как отдельный Composer-модуль и держит свою область ответственности внутри namespace <code>Init\Settings\</code>.

- Пакет должен оставаться самостоятельным слоем: публичные контракты и сервисы живут здесь, host-приложение только подключает пакет и конфигурирует его.

## Установка

~~~bash
composer require init/settings
~~~

После установки выполните миграции и сидеры в host-приложении, если пакет содержит database-артефакты.

## Интеграция

Laravel service provider автообнаружения: <code>Init\Settings\RootServiceProvider</code>.

PSR-4 namespace:
- <code>Init\Settings\</code>

Конфиги пакета:
- <code>settings.php</code>

Маршруты пакета не обнаружены.

## Состав пакета

- **Enums**: <code>Enums/LocaleStatus.php</code>
- **Filament**: <code>Filament/Resources/Locales/LocaleSettingResource.php</code>, <code>Filament/Resources/Locales/Pages/CreateLocaleSetting.php</code>, <code>Filament/Resources/Locales/Pages/EditLocaleSetting.php</code>, <code>Filament/Resources/Locales/Pages/ListLocaleSettings.php</code>, <code>Filament/Resources/Locales/Schemas/LocaleSettingForm.php</code>, <code>Filament/Resources/Locales/Tables/LocaleSettingsTable.php</code>, <code>Filament/RootPlugin.php</code>
- **Models**: <code>Models/LocaleSetting.php</code>, <code>Models/SettingsLocale.php</code>
- **Root**: <code>RootServiceProvider.php</code>
- **Support**: <code>Support/LocaleDefinition.php</code>, <code>Support/LocaleRegistry.php</code>, <code>Support/TranslatableLocales.php</code>

## Основные точки расширения

Models:
- <code>Models/LocaleSetting.php</code>
- <code>Models/SettingsLocale.php</code>

## Данные

Миграции:
- <code>0001_01_01_000000_create_settings_locales_table.php</code>

Сидеры не обнаружены.

## Зависимости

Внутренние пакеты Init:
- <code>init/core-database ^1</code>
- <code>init/core-filament ^1</code>
- <code>init/core-support 0.*</code>

Внешние runtime-зависимости:
- <code>spatie/laravel-package-tools ^1.16</code>

## Разработка

- держите публичные контракты и DTO в <code>src/Contracts</code>, <code>src/Data</code> или ближайших существующих каталогах;
- регистрируйте Laravel bindings, migrations, routes, commands и Filament plugins через <code>RootServiceProvider</code>;
- если пакет является интеграционным слоем, не переносите в него базовую доменную модель;
- перед релизом проверьте autoload и минимальный сценарий подключения из host-приложения.
