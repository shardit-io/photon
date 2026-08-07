# init/publication-seo-photon

Photon SEO bridge for publication templates and records.

## Назначение

init/publication-seo-photon — Laravel/Composer package; Photon integration or runtime layer; SEO integration layer; publication domain layer. Пакет подключается как отдельный Composer-модуль и держит свою область ответственности внутри namespace <code>Init\PublicationSeoPhoton\</code>.

- Этот пакет находится в слое Photon. Доменная логика должна оставаться в базовых пакетах, а здесь должны быть только адаптеры, настройки страниц, runtime-провайдеры или UI-kit для конструктора.
- Этот пакет является SEO-слоем. Он должен подключать SEO-возможности к доменному пакету, не перенося доменную модель в SEO-пакет.

## Установка

~~~bash
composer require init/publication-seo-photon
~~~

После установки проверьте регистрацию provider и конфигов в host-приложении.

## Интеграция

Laravel service provider автообнаружения: <code>Init\PublicationSeoPhoton\RootServiceProvider</code>.

PSR-4 namespace:
- <code>Init\PublicationSeoPhoton\</code>

Конфиги пакета не обнаружены.

Маршруты пакета не обнаружены.

## Состав пакета

- **PageRuntime**: <code>PageRuntime/PublicationSeoPhotonRuntimeDataProvider.php</code>
- **PageSettings**: <code>PageSettings/PublicationSeoPhotonPageSettingsExtension.php</code>, <code>PageSettings/PublicationSeoPhotonSynchronizer.php</code>
- **Root**: <code>RootServiceProvider.php</code>

## Основные точки расширения

- Основная точка входа сейчас находится в <code>RootServiceProvider</code> и регистрационных классах пакета.

## Данные

Миграции не обнаружены.

Сидеры не обнаружены.

## Зависимости

Внутренние пакеты Init:
- <code>init/publication-seo ^1.0</code>
- <code>init/publication-photon ^1.0</code>
- <code>init/seo ^1.0</code>
- <code>init/seo-photon ^1.0</code>
- <code>init/photon ^1.0</code>

Внешние runtime-зависимости:
- <code>spatie/laravel-package-tools ^1.16</code>

## Разработка

- держите публичные контракты и DTO в <code>src/Contracts</code>, <code>src/Data</code> или ближайших существующих каталогах;
- регистрируйте Laravel bindings, migrations, routes, commands и Filament plugins через <code>RootServiceProvider</code>;
- если пакет является интеграционным слоем, не переносите в него базовую доменную модель;
- перед релизом проверьте autoload и минимальный сценарий подключения из host-приложения.
