# init/core-support

Support utilities for Init Core.

## Назначение

init/core-support — Laravel/Composer package. Пакет подключается как отдельный Composer-модуль и держит свою область ответственности внутри namespace <code>Init\Core\Support\</code>.

- Пакет должен оставаться самостоятельным слоем: публичные контракты и сервисы живут здесь, host-приложение только подключает пакет и конфигурирует его.

## Установка

~~~bash
composer require init/core-support
~~~

После установки проверьте регистрацию provider и конфигов в host-приложении.

## Интеграция

Laravel service provider автообнаружения: <code>Init\Core\Support\RootServiceProvider</code>.

PSR-4 namespace:
- <code>Init\Core\Support\</code>

Конфиги пакета не обнаружены.

Маршруты пакета не обнаружены.

## Состав пакета

- **Root**: <code>Assert.php</code>, <code>RootServiceProvider.php</code>

## Основные точки расширения

- Основная точка входа сейчас находится в <code>RootServiceProvider</code> и регистрационных классах пакета.

## Данные

Миграции не обнаружены.

Сидеры не обнаружены.

## Зависимости

Внутренние пакеты Init:
- не обнаружено

Внешние runtime-зависимости:
- не обнаружено

## Разработка

- держите публичные контракты и DTO в <code>src/Contracts</code>, <code>src/Data</code> или ближайших существующих каталогах;
- регистрируйте Laravel bindings, migrations, routes, commands и Filament plugins через <code>RootServiceProvider</code>;
- если пакет является интеграционным слоем, не переносите в него базовую доменную модель;
- перед релизом проверьте autoload и минимальный сценарий подключения из host-приложения.
