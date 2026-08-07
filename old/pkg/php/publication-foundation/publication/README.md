# init/publication

Пакет публикаций с конфигурацией через `config`, общей моделью контента и таксономиями, привязанными к типу сущности.

## Что решает пакет

Пакет специально сделан шире, чем обычный блог. Он даёт одну таблицу `publications` и позволяет определять типы публикаций через конфиг, например:

- `blog`
- `news`
- `guides`
- `announcements`

Каждая запись всё так же является `Publication`, но относится к конкретному `entity_code`.

## Возможности

- сущности настраиваются через конфиг, по умолчанию включён `blog`
- одна модель публикации для всех типов сущностей
- таксономии категорий, изолированные по сущности
- таксономии тегов, изолированные по сущности
- Filament-ресурсы для публикаций, категорий и тегов
- опциональный публичный read API
- точка расширения формы публикации для соседних пакетов
- rich content хранится в JSON через Filament Rich Editor
- переводы форм и публичного API берут локали из `init/settings`
- admin UI работает с `editable` локалями, public API - только с `public` локалями

## Установка

```bash
composer require init/publication
```

После установки запустите миграции и сидеры обычным способом в хост-приложении.

## Конфигурация

Опубликуйте или переопределите конфиг пакета из [config/publication.php](~/rx/pkg/php/publication-foundation/publication/config/publication.php).

Минимальный пример:

```php
return [
    'public_api' => [
        'enabled' => false,
        'prefix' => 'publications/v1',
        'middleware' => ['api'],
        'name_prefix' => 'publication.api.',
    ],

    'entities' => [
        'blog' => [
            'label' => 'Блог',
        ],
        'news' => [
            'label' => 'Новости',
        ],
    ],
];
```

Для каждой настроенной сущности пакет гарантирует наличие:

- отдельной таксономии категорий
- отдельной таксономии тегов

Это позволяет изолировать термины по сущностям без изменения базовой схемы таксономий.

## Модель данных

Основная модель: [src/Models/Publication.php](~/rx/pkg/php/publication-foundation/publication/src/Models/Publication.php)

Ключевые поля:

- `entity_code`
- `title`
- `slug`
- `excerpt`
- `content` в формате JSON rich-content
- `meta`
- `status`
- `published_at`

Таксономии привязываются через `termables`.

## Filament

Пакет регистрирует:

- публикации
- категории публикаций
- теги публикаций

Форма публикации динамически фильтрует категории и теги по выбранному `entity_code`.

## Public API

Публичный API по умолчанию отключён.

Когда он включён, маршруты регистрируются под `/api/{prefix}` из [routes/api.php](~/rx/pkg/php/publication-foundation/publication/routes/api.php):

- `GET /entities`
- `GET /publications`
- `GET /publications/{entity}/{slug}`

Поддерживаемые фильтры списка:

- `entity`
- `category`
- `tag`
- `search`
- `per_page`

## Studio Versioned-State API

Publication Studio command endpoints are package-owned and configured through
`config/publication.php` under `studio_api`. When enabled they mount under
`/api/{studio_api.prefix}` and are protected by the configured middleware.

Current endpoints cover:

- `GET /publications/{publication}/state`
- `GET /publications/{publication}/revisions`
- `POST /publications/{publication}/draft`
- `POST /publications/{publication}/publish`
- `DELETE /publications/{publication}/draft`
- `POST /publications/{publication}/revisions/{event}/restore`
- `GET /publications/{publication}/conflict`
- `POST /publications/{publication}/conflict/resolve`

These endpoints execute publication commands and normalize conflict/stale
responses for Studio. Generic Photon/Next.js adapters should call them through
the injected versioned-state transport and module command descriptors, not by
hardcoding publication behavior in the adapter.

## Расширения

Базовый пакет предоставляет лёгкий реестр для расширений формы публикации:

- [src/Ext/PublicationFilamentExtRegistry.php](~/rx/pkg/php/publication-foundation/publication/src/Ext/PublicationFilamentExtRegistry.php)

Расширения могут регистрировать дополнительные компоненты схемы формы:

```php
use Init\Publication\Ext\PublicationFilamentExtRegistry;

PublicationFilamentExtRegistry::registerFormComponent(
    \Filament\Schemas\Components\Section::make('AI')->schema([
        // ...
    ])
);
```

Это рассчитано на соседние пакеты, например:

- `init/publication-ai`
- `init/publication-vector-indexing`

## Примечания

- Имя пакета по умолчанию `publication`, а не `blog`, потому что доменная модель описывает универсальные публикации с настраиваемыми типами сущностей.
- Если вы добавите или переименуете сущности в конфиге, пакет синхронизирует нужные таксономии при загрузке.

<!-- BEGIN RX PACKAGE REFERENCE -->
# init/publication

Config-driven publications foundation package.

## Назначение

init/publication — Laravel/Composer package; publication domain layer. Пакет подключается как отдельный Composer-модуль и держит свою область ответственности внутри namespace <code>Init\Publication\</code>, <code>Init\Publication\Database\Seeders\</code>.

- Пакет должен оставаться самостоятельным слоем: публичные контракты и сервисы живут здесь, host-приложение только подключает пакет и конфигурирует его.

## Установка

~~~bash
composer require init/publication
~~~

После установки выполните миграции и сидеры в host-приложении, если пакет содержит database-артефакты.

## Интеграция

Laravel service provider автообнаружения: <code>Init\Publication\RootServiceProvider</code>.

PSR-4 namespace:
- <code>Init\Publication\</code>
- <code>Init\Publication\Database\Seeders\</code>

Конфиги пакета:
- <code>publication.php</code>

Маршруты пакета:
- <code>api.php</code>

## Состав пакета

- **Actions**: <code>Actions/SyncPublicationTaxonomiesAction.php</code>
- **Commands**: <code>Commands/SyncPublicationTaxonomiesCommand.php</code>
- **Enums**: <code>Enums/PublicationStatus.php</code>
- **Ext**: <code>Ext/PublicationFilamentExtRegistry.php</code>
- **Filament**: <code>Filament/Cluster/PublicationsCluster.php</code>, <code>Filament/Cluster/Resources/PublicationCategories/EntityPublicationCategoryResource.php</code>, <code>Filament/Cluster/Resources/PublicationCategories/Pages/CreatePublicationCategory.php</code>, <code>Filament/Cluster/Resources/PublicationCategories/Pages/EditPublicationCategory.php</code>, <code>Filament/Cluster/Resources/PublicationCategories/Pages/ListPublicationCategories.php</code>, <code>Filament/Cluster/Resources/PublicationCategories/PublicationCategoryResource.php</code>, <code>Filament/Cluster/Resources/PublicationCategories/Schemas/PublicationCategoryForm.php</code>, <code>Filament/Cluster/Resources/PublicationCategories/Tables/PublicationCategoriesTable.php</code>, ...и еще 17
- **Http**: <code>Http/PublicationsController.php</code>
- **Models**: <code>Models/Publication.php</code>, <code>Models/PublicationTranslation.php</code>
- **Root**: <code>RootServiceProvider.php</code>
- **Support**: <code>Support/PublicationEntityRegistry.php</code>, <code>Support/RichContentTextExtractor.php</code>, <code>Support/TranslatableLocales.php</code>

## Основные точки расширения

Actions:
- <code>Actions/SyncPublicationTaxonomiesAction.php</code>

Models:
- <code>Models/Publication.php</code>
- <code>Models/PublicationTranslation.php</code>

Commands:
- <code>Commands/SyncPublicationTaxonomiesCommand.php</code>

## Данные

Миграции:
- <code>0001_01_01_000100_create_publications_table.php</code>
- <code>0001_01_01_000101_create_publication_translations_table.php</code>

Сидеры:
- <code>DemoPublicationLocaleContentFactory.php</code>
- <code>DemoPublicationsSeeder.php</code>
- <code>RootSeeder.php</code>

## Зависимости

Внутренние пакеты Init:
- <code>init/settings ^1 || dev-main</code>
- <code>init/core-database ^1</code>
- <code>init/core-filament ^1</code>
- <code>init/core-feature-manager ^1</code>
- <code>init/core-support 0.*</code>
- <code>init/comment ^1</code>
- <code>init/reaction ^1</code>
- <code>init/spatie-medialibrary ^1</code>
- <code>init/view ^1</code>
- <code>init/taxonomy ^2 || dev-main</code>

Внешние runtime-зависимости:
- <code>spatie/laravel-package-tools ^1.16</code>
- <code>astrotomic/laravel-translatable ^11.16</code>
- <code>codewithdennis/filament-select-tree 4.x</code>
- <code>spatie/laravel-sluggable ^3.7</code>

## Разработка

- держите публичные контракты и DTO в <code>src/Contracts</code>, <code>src/Data</code> или ближайших существующих каталогах;
- регистрируйте Laravel bindings, migrations, routes, commands и Filament plugins через <code>RootServiceProvider</code>;
- если пакет является интеграционным слоем, не переносите в него базовую доменную модель;
- перед релизом проверьте autoload и минимальный сценарий подключения из host-приложения.
<!-- END RX PACKAGE REFERENCE -->
