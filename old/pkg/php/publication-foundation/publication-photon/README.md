# init/publication-photon

Photon integration package for init/publication.

## Назначение

init/publication-photon — Laravel/Composer package; Photon integration or runtime layer; publication domain layer. Пакет подключается как отдельный Composer-модуль и держит свою область ответственности внутри namespace <code>Init\PublicationPhoton\</code>.

- Этот пакет находится в слое Photon. Доменная логика должна оставаться в базовых пакетах, а здесь должны быть только адаптеры, настройки страниц, runtime-провайдеры или UI-kit для конструктора.

## Установка

~~~bash
composer require init/publication-photon
~~~

После установки проверьте регистрацию provider и конфигов в host-приложении.

## Интеграция

Laravel service provider автообнаружения: <code>Init\PublicationPhoton\RootServiceProvider</code>.

PSR-4 namespace:
- <code>Init\PublicationPhoton\</code>

Конфиги пакета не обнаружены.

Маршруты пакета не обнаружены.

## Состав пакета

- **Pages**: <code>Pages/AbstractPublicationPhotonPageDefinition.php</code>, <code>Pages/PublicationArchivePageDefinition.php</code>, <code>Pages/PublicationSinglePageDefinition.php</code>
- **Root**: <code>PublicationPhotonIntegration.php</code>, <code>RootServiceProvider.php</code>

## Основные точки расширения

- Основная точка входа сейчас находится в <code>RootServiceProvider</code> и регистрационных классах пакета.

## Данные

Миграции не обнаружены.

Сидеры не обнаружены.

## Зависимости

Внутренние пакеты Init:
- <code>init/publication ^2.0</code>
- <code>init/photon ^1.0</code>

Внешние runtime-зависимости:
- <code>spatie/laravel-package-tools ^1.16</code>

## Разработка

- держите публичные контракты и DTO в <code>src/Contracts</code>, <code>src/Data</code> или ближайших существующих каталогах;
- регистрируйте Laravel bindings, migrations, routes, commands и Filament plugins через <code>RootServiceProvider</code>;
- если пакет является интеграционным слоем, не переносите в него базовую доменную модель;
- перед релизом проверьте autoload и минимальный сценарий подключения из host-приложения.
