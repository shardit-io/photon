# init/qdrant

`init/qdrant` — небольшой Laravel-пакет для работы с Qdrant без превращения кода приложения в набор сырых HTTP-вызовов.

Идея простая: сделать интеграцию с векторным поиском спокойной, типизированной и читаемой. Пакет оборачивает Qdrant в Laravel-friendly клиент, регистрирует его в контейнере и опирается на DTO, чтобы создание коллекций, индексов, вставка и поиск оставались явными в коде, а не расползались по проекту в виде массивов непонятной формы.

Пакет подойдёт, если вам нужен:

- единый клиент, который можно получить из контейнера;
- типизированный слой запросов и ответов вместо ручной сборки payload'ов;
- предсказуемая интеграция в сервисы, actions и пайплайны приложения;
- ощущение, что Qdrant это часть Laravel-приложения, а не отдельный скриптовый угол.

При этом пакет не пытается заменить официальную документацию Qdrant. Если нужны детали движка, особенности поиска, тюнинг или вопросы деплоя, лучше сразу идти в документацию Qdrant. Здесь фокус на прикладной стороне: сделать код интеграции чище и удобнее в сопровождении.

## Конфигурация

Укажите эти значения в Laravel-конфиге:

```php
services.qdrant.url
services.qdrant.prefix
```

После этого клиент можно получать из контейнера там, где он нужен:

```php
use Init\Qdrant\Client\Qdrant;

$qdrant = app(Qdrant::class);
```

Если проект уже понимает, зачем ему нужен Qdrant, то этот пакет берёт на себя менее романтичную часть работы: превращает это решение в вменяемый и поддерживаемый PHP-код.

<!-- BEGIN RX PACKAGE REFERENCE -->
# init/qdrant

Qdrant integration for Laravel.

## Назначение

init/qdrant — Laravel/Composer package. Пакет подключается как отдельный Composer-модуль и держит свою область ответственности внутри namespace <code>Init\Qdrant\</code>.

- Пакет должен оставаться самостоятельным слоем: публичные контракты и сервисы живут здесь, host-приложение только подключает пакет и конфигурирует его.

## Установка

~~~bash
composer require init/qdrant
~~~

После установки проверьте регистрацию provider и конфигов в host-приложении.

## Интеграция

Laravel service provider автообнаружения: <code>Init\Qdrant\RootServiceProvider</code>.

PSR-4 namespace:
- <code>Init\Qdrant\</code>

Конфиги пакета не обнаружены.

Маршруты пакета не обнаружены.

## Состав пакета

- **Client**: <code>Client/Qdrant.php</code>
- **Dtos**: <code>Dtos/Collection/CheckExists/CheckCollectionExistsResponse.php</code>, <code>Dtos/Collection/Create/CreateCollectionParams.php</code>, <code>Dtos/Collection/Create/CreateCollectionResponse.php</code>, <code>Dtos/Collection/Create/Distance.php</code>, <code>Dtos/Collection/Create/VectorParams.php</code>, <code>Dtos/Collection/GetCollection/GetCollectionResponse.php</code>, <code>Dtos/Collection/ListCollections/ListCollectionsResponse.php</code>, <code>Dtos/Indexes/CreatePayloadIndexResponse.php</code>, ...и еще 18
- **Root**: <code>RootServiceProvider.php</code>

## Основные точки расширения

- Основная точка входа сейчас находится в <code>RootServiceProvider</code> и регистрационных классах пакета.

## Данные

Миграции не обнаружены.

Сидеры не обнаружены.

## Зависимости

Внутренние пакеты Init:
- не обнаружено

Внешние runtime-зависимости:
- <code>spatie/laravel-data ^4.20</code>

## Разработка

- держите публичные контракты и DTO в <code>src/Contracts</code>, <code>src/Data</code> или ближайших существующих каталогах;
- регистрируйте Laravel bindings, migrations, routes, commands и Filament plugins через <code>RootServiceProvider</code>;
- если пакет является интеграционным слоем, не переносите в него базовую доменную модель;
- перед релизом проверьте autoload и минимальный сценарий подключения из host-приложения.
<!-- END RX PACKAGE REFERENCE -->
