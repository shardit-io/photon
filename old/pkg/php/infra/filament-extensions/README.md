# init/filament-extensions

Пакет init/filament-extensions из набора Init/Rx.

## Назначение

init/filament-extensions — Laravel/Composer package. Пакет подключается как отдельный Composer-модуль и держит свою область ответственности внутри namespace <code>Init\Filament\Extensions\</code>.

- Пакет должен оставаться самостоятельным слоем: публичные контракты и сервисы живут здесь, host-приложение только подключает пакет и конфигурирует его.

## Установка

~~~bash
composer require init/filament-extensions
~~~

После установки проверьте регистрацию provider и конфигов в host-приложении.

## Интеграция

Laravel service provider автообнаружения: <code>Init\Filament\Extensions\RootServiceProvider</code>.

PSR-4 namespace:
- <code>Init\Filament\Extensions\</code>

Конфиги пакета:
- <code>filament-extensions.php</code>

Маршруты пакета не обнаружены.

## Состав пакета

- **Root**: <code>RootServiceProvider.php</code>
- **Tables**: <code>Tables/Columns/ImageWithTextColumn.php</code>, <code>Tables/Columns/NameAliasColumn.php</code>, <code>Tables/Columns/SpatieMediaLibColumn.php</code>

## Основные точки расширения

- Основная точка входа сейчас находится в <code>RootServiceProvider</code> и регистрационных классах пакета.

## Данные

Миграции не обнаружены.

Сидеры не обнаружены.

## Зависимости

Внутренние пакеты Init:
- <code>init/core-support 0.*</code>

Внешние runtime-зависимости:
- <code>spatie/laravel-package-tools ^1.16</code>
- <code>filament/filament ^5.0</code>
- <code>filament/spatie-laravel-media-library-plugin ^5.0</code>

## Разработка

- держите публичные контракты и DTO в <code>src/Contracts</code>, <code>src/Data</code> или ближайших существующих каталогах;
- регистрируйте Laravel bindings, migrations, routes, commands и Filament plugins через <code>RootServiceProvider</code>;
- если пакет является интеграционным слоем, не переносите в него базовую доменную модель;
- перед релизом проверьте autoload и минимальный сценарий подключения из host-приложения.
