# init/comment

Threaded comments package with optional ratings and media support.

## Назначение

init/comment — Laravel/Composer package. Пакет подключается как отдельный Composer-модуль и держит свою область ответственности внутри namespace <code>Init\Comment\</code>.

- Пакет должен оставаться самостоятельным слоем: публичные контракты и сервисы живут здесь, host-приложение только подключает пакет и конфигурирует его.

## Установка

~~~bash
composer require init/comment
~~~

После установки выполните миграции и сидеры в host-приложении, если пакет содержит database-артефакты.

## Интеграция

Laravel service provider автообнаружения: <code>Init\Comment\RootServiceProvider</code>.

PSR-4 namespace:
- <code>Init\Comment\</code>

Конфиги пакета:
- <code>comment.php</code>

Маршруты пакета не обнаружены.

## Состав пакета

- **Enums**: <code>Enums/CommentStatus.php</code>
- **Models**: <code>Models/Comment.php</code>, <code>Models/CommentRating.php</code>
- **Observers**: <code>Observers/CommentObserver.php</code>
- **Root**: <code>RootServiceProvider.php</code>
- **Services**: <code>Services/CommentRatingAggregator.php</code>, <code>Services/CommentTreeBuilder.php</code>

## Основные точки расширения

Models:
- <code>Models/Comment.php</code>
- <code>Models/CommentRating.php</code>

Services:
- <code>Services/CommentRatingAggregator.php</code>
- <code>Services/CommentTreeBuilder.php</code>

## Данные

Миграции:
- <code>0001_01_01_000000_create_comments_table.php</code>
- <code>0001_01_01_000001_create_comment_ratings_table.php</code>

Сидеры не обнаружены.

## Зависимости

Внутренние пакеты Init:
- <code>init/core-database ^1</code>
- <code>init/core-support 0.*</code>
- <code>init/spatie-medialibrary ^1</code>

Внешние runtime-зависимости:
- <code>spatie/laravel-package-tools ^1.16</code>

## Разработка

- держите публичные контракты и DTO в <code>src/Contracts</code>, <code>src/Data</code> или ближайших существующих каталогах;
- регистрируйте Laravel bindings, migrations, routes, commands и Filament plugins через <code>RootServiceProvider</code>;
- если пакет является интеграционным слоем, не переносите в него базовую доменную модель;
- перед релизом проверьте autoload и минимальный сценарий подключения из host-приложения.
