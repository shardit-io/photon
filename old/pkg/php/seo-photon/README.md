# init/seo-photon

Photon page settings integration for init/seo.

## Назначение

init/seo-photon — Laravel/Composer package; Photon integration or runtime layer; SEO integration layer; settings/locale layer. Пакет подключается как отдельный Composer-модуль и держит свою область ответственности внутри namespace <code>Init\SeoPhoton\</code>.

- Этот пакет находится в слое Photon. Доменная логика должна оставаться в базовых пакетах, а здесь должны быть только адаптеры, настройки страниц, runtime-провайдеры или UI-kit для конструктора.
- Этот пакет является SEO-слоем. Он должен подключать SEO-возможности к доменному пакету, не перенося доменную модель в SEO-пакет.

## Установка

~~~bash
composer require init/seo-photon
~~~

После установки проверьте регистрацию provider и конфигов в host-приложении.

## Интеграция

Laravel service provider автообнаружения: <code>Init\SeoPhoton\RootServiceProvider</code>.

PSR-4 namespace:
- <code>Init\SeoPhoton\</code>

Конфиги пакета не обнаружены.

Маршруты пакета не обнаружены.

## Состав пакета

- **PageRuntime**: <code>PageRuntime/SeoPhotonRuntimeDataProvider.php</code>
- **PageSettings**: <code>PageSettings/SeoPhotonPageSettingsExtension.php</code>, <code>PageSettings/SeoPhotonPageSettingsSynchronizer.php</code>
- **Root**: <code>RootServiceProvider.php</code>
- **Support**: <code>Support/SeoPhotonSettingsPayloadFactory.php</code>, <code>Support/SeoPhotonSettingsPersister.php</code>

## Основные точки расширения

- Основная точка входа сейчас находится в <code>RootServiceProvider</code> и регистрационных классах пакета.

## Данные

Миграции не обнаружены.

Сидеры не обнаружены.

## Зависимости

Внутренние пакеты Init:
- <code>init/settings ^1.0</code>
- <code>init/seo ^1.0</code>
- <code>init/spatie-medialibrary-temporary-uploads ^1.0</code>
- <code>init/photon ^1.0</code>

Внешние runtime-зависимости:
- <code>spatie/laravel-package-tools ^1.16</code>

## Разработка

- держите публичные контракты и DTO в <code>src/Contracts</code>, <code>src/Data</code> или ближайших существующих каталогах;
- регистрируйте Laravel bindings, migrations, routes, commands и Filament plugins через <code>RootServiceProvider</code>;
- если пакет является интеграционным слоем, не переносите в него базовую доменную модель;
- перед релизом проверьте autoload и минимальный сценарий подключения из host-приложения.
