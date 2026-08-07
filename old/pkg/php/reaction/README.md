# init/reaction

Generic reactions package for polymorphic subjects and actors.

## Назначение

init/reaction — Laravel/Composer package. Пакет подключается как отдельный Composer-модуль и держит свою область ответственности внутри namespace <code>Init\Reaction\</code>.

- Пакет должен оставаться самостоятельным слоем: публичные контракты и сервисы живут здесь, host-приложение только подключает пакет и конфигурирует его.

## Установка

~~~bash
composer require init/reaction
~~~

После установки выполните миграции и сидеры в host-приложении, если пакет содержит database-артефакты.

## Интеграция

Laravel service provider автообнаружения: <code>Init\Reaction\RootServiceProvider</code>.

PSR-4 namespace:
- <code>Init\Reaction\</code>

Конфиги пакета:
- <code>reaction.php</code>

Маршруты пакета не обнаружены.

## Состав пакета

- **Enums**: <code>Enums/ReactionType.php</code>
- **Models**: <code>Models/Reaction.php</code>
- **Root**: <code>RootServiceProvider.php</code>
- **Services**: <code>Services/ReactionManager.php</code>

## Основные точки расширения

Models:
- <code>Models/Reaction.php</code>

Services:
- <code>Services/ReactionManager.php</code>

## Данные

Миграции:
- <code>0001_01_01_000000_create_reactions_table.php</code>

Сидеры не обнаружены.

## Зависимости

Внутренние пакеты Init:
- <code>init/core-database ^1</code>
- <code>init/core-support 0.*</code>
- <code>init/visitor-session ^1</code>

Внешние runtime-зависимости:
- <code>spatie/laravel-package-tools ^1.16</code>

## Разработка

- держите публичные контракты и DTO в <code>src/Contracts</code>, <code>src/Data</code> или ближайших существующих каталогах;
- регистрируйте Laravel bindings, migrations, routes, commands и Filament plugins через <code>RootServiceProvider</code>;
- если пакет является интеграционным слоем, не переносите в него базовую доменную модель;
- перед релизом проверьте autoload и минимальный сценарий подключения из host-приложения.
