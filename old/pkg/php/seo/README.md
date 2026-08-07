# init/seo

Полиморфный SEO-пакет для Laravel/Filament с:

- SEO meta на любых моделях через morph relation
- глобальными шаблонами
- шаблонами для конкретных типов ресурсов
- Twig-шаблонизацией SEO-полей
- поддержкой media для `og:image` и `twitter:image`
- отдельными SEO pages
- Filament-ресурсами для администрирования

Пакет собран по тому же принципу, что и пакеты из `parties-foundation`: отдельный `RootServiceProvider`, регистрация Filament plugin через registry, собственные миграции и переиспользуемые трейты для интеграции в доменные модели.

## Состав

Основные модели:

- `Init\Seo\Models\SeoMeta`
- `Init\Seo\Models\SeoMetaResourceTemplate`
- `Init\Seo\Models\SeoMetaGlobalTemplate`
- `Init\Seo\Models\SeoPage`

Основные сервисы:

- `Init\Seo\Services\SeoMetaService`
- `Init\Seo\Services\SeoMetaCollectionService`
- `Init\Seo\Services\SitemapService`

Переиспользуемые контракты и трейты:

- `Init\Seo\Traits\HasSeoMeta`
- `Init\Seo\Traits\HasSeoMetaGlobalTemplate`
- `Init\Seo\Traits\SeoableMediaDefaults`
- `Init\Seo\Contracts\SeoableMedia`
- `Init\Seo\Contracts\WithSeoExtraFields`

Filament:

- cluster `SEO`
- resource `SEO страницы`
- resource `Глобальные шаблоны`
- resource `Шаблоны ресурсов`
- общий schema builder `Init\Seo\Filament\Components\SeoMetaSchema`

## Установка

Подключить пакет в корневой `composer.json` проекта и установить зависимости.

Минимально пакет требует:

- `laravel/framework ^12`
- `filament`
- `spatie/laravel-medialibrary`
- `twig/twig`
- `spatie/sitemap`

После установки:

1. выполнить `composer update` или `composer require`
2. запустить миграции
3. убедиться, что Filament panel использует `Init\Core\Filament\FilamentPluginRegistry`

## Миграции

Пакет создает таблицы:

- `seo_meta`
- `seo_meta_resource_templates`
- `seo_meta_global_templates`
- `seo_pages`

## Конфиг

Файл конфига: `config/seo.php`

Доступные значения:

- `frontend_url` URL фронта для sitemap и canonical-like ссылок
- `errors_log_path` путь для логов ошибок рендера SEO/priority

## Как подключить к модели

Если модели нужна SEO meta:

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Init\Seo\Traits\HasSeoMeta;

class Post extends Model
{
    use HasSeoMeta;
}
```

Это добавит morph relation:

```php
$post->seoMeta()
```

Если модели нужен собственный глобальный шаблон:

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Init\Seo\Traits\HasSeoMetaGlobalTemplate;

class Landing extends Model
{
    use HasSeoMetaGlobalTemplate;
}
```

## Поддержка SEO media

Если ресурс должен отдавать свои изображения для SEO, модель должна реализовать `Init\Seo\Contracts\SeoableMedia`.

Проще всего использовать дефолтный трейт и переопределить нужные методы:

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Init\Seo\Contracts\SeoableMedia;
use Init\Seo\Traits\HasSeoMeta;
use Init\Seo\Traits\SeoableMediaDefaults;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class Post extends Model implements SeoableMedia
{
    use HasSeoMeta;
    use SeoableMediaDefaults;

    public function getSeoOgImage(): ?Media
    {
        return $this->getFirstMedia('cover');
    }
}
```

Поддерживаются поля:

- `og_image`
- `twitter_image`

## Дополнительные SEO поля ресурса

Если ресурсу нужно передавать специальные данные в Twig-шаблоны, модель должна реализовать `Init\Seo\Contracts\WithSeoExtraFields`.

Пример:

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Init\Seo\Contracts\WithSeoExtraFields;
use Init\Seo\Data\SeoExtraField;
use Init\Seo\Data\SeoExtraFields;
use Init\Seo\Traits\HasSeoMeta;

class Category extends Model implements WithSeoExtraFields
{
    use HasSeoMeta;

    public function getSeoExtraFields(): SeoExtraFields
    {
        return SeoExtraFields::fromFields(
            new SeoExtraField('products_count', 120),
            new SeoExtraField('brand_names', ['Apple', 'Samsung']),
        );
    }
}
```

В Twig это будет доступно как:

```twig
{{ seo_extra_fields.products_count }}
{{ seo_extra_fields.brand_names|join(', ') }}
```

## Как получить SEO данные

Для одной модели:

```php
$seo = app(\Init\Seo\Services\SeoMetaService::class)
    ->getEntitySeoData($post);
```

Для набора моделей:

```php
$seoMap = app(\Init\Seo\Services\SeoMetaService::class)
    ->getEntitiesSeoData($posts);
```

Возвращается объект `Init\Seo\Data\SeoMetaData`.

Основные поля:

- `title`
- `description`
- `keywords`
- `canonicalUrl`
- `robots`
- `ogTitle`
- `ogDescription`
- `ogType`
- `ogUrl`
- `twitterTitle`
- `twitterDescription`
- `jsonLd`
- `ogImage`
- `twitterImage`
- `priority`

## Логика каскада

Значения собираются по цепочке:

1. `seo_meta`
2. `seo_meta_resource_template`
3. `seo_meta_global_template`

Для строковых полей используется action:

- `embedded` продолжает цепочку и пробрасывает предыдущее значение в `EMBEDDED`
- `force` останавливает цепочку на текущем уровне

Для массивов:

- `add` объединяет значения
- `replace` заменяет значение полностью

Для media:

- `force` использовать только media из текущей SEO записи
- `resource` брать media у самой доменной модели
- `resource_or_embedded` брать по цепочке: SEO запись -> ресурс -> template -> global template

## Twig-контекст

В Twig-шаблон передаются:

- поля ресурса в корень контекста
- `resource`
- `seo_meta`
- `resource_template`
- `global_template`
- `seo_extra_fields`
- `EMBEDDED`
- `embedded`

Пример:

```twig
{{ name ? name ~ ' | My Site' : EMBEDDED }}
```

## Filament

Пакет регистрирует cluster `SEO` и ресурсы для:

- SEO pages
- global templates
- resource templates

Если нужно встроить SEO-блок в форму своей модели, использовать:

```php
use Init\Seo\Filament\Components\SeoMetaSchema;

SeoMetaSchema::make('seoMeta', \App\Models\Post::class)
```

Это ожидает, что у модели есть relation:

```php
public function seoMeta(): MorphOne
```

Обычно это обеспечивается трейтом `HasSeoMeta`.

## API

Пакет регистрирует route:

```text
POST /api/seo/page
```

Payload:

```json
{
  "path": "/about"
}
```

Если `SeoPage` найден, вернется сериализованный `SeoMetaData`.

## Sitemap

`Init\Seo\Services\SitemapService` генерирует sitemap только для `SeoPage`, где:

- `include_in_sitemap = true`

Использование:

```php
app(\Init\Seo\Services\SitemapService::class)->generateSitemap();
```

Файлы сохраняются в:

```text
storage/app/public/sitemap
```

## Что не входит в пакет

В пакет намеренно не перенесены интеграции из старого `enjoy` проекта для:

- товаров
- категорий
- product/category sitemap логики
- прикладных сидеров под конкретный storefront

Пакет содержит только SEO core и переиспользуемую инфраструктуру.

## Рекомендованный паттерн использования

1. Дать модели `HasSeoMeta`
2. При необходимости реализовать `SeoableMedia`
3. При необходимости реализовать `WithSeoExtraFields`
4. Встроить `SeoMetaSchema::make(...)` в Filament-форму модели
5. Создать default `SeoMetaResourceTemplate` для класса ресурса
6. При необходимости создать общий `SeoMetaGlobalTemplate`

## Замечания

- `resource_type` в resource template хранится как FQCN модели
- `SeoPage` предназначен для статических/служебных страниц
- для корректной работы media проект должен быть настроен с `spatie/laravel-medialibrary`
- для корректной генерации sitemap должен быть доступен `frontend_url`

<!-- BEGIN RX PACKAGE REFERENCE -->
# init/seo

Reusable SEO package with polymorphic meta templates and Filament resources.

## Назначение

init/seo — Laravel/Composer package; SEO integration layer. Пакет подключается как отдельный Composer-модуль и держит свою область ответственности внутри namespace <code>Init\Seo\</code>, <code>Init\Seo\Database\Seeders\</code>.

- Пакет должен оставаться самостоятельным слоем: публичные контракты и сервисы живут здесь, host-приложение только подключает пакет и конфигурирует его.

## Установка

~~~bash
composer require init/seo
~~~

После установки выполните миграции и сидеры в host-приложении, если пакет содержит database-артефакты.

## Интеграция

Laravel service provider автообнаружения: <code>Init\Seo\RootServiceProvider</code>.

PSR-4 namespace:
- <code>Init\Seo\</code>
- <code>Init\Seo\Database\Seeders\</code>

Конфиги пакета:
- <code>seo.php</code>

Маршруты пакета:
- <code>api.php</code>

## Состав пакета

- **Contracts**: <code>Contracts/SeoableMedia.php</code>, <code>Contracts/WithSeoExtraFields.php</code>
- **Data**: <code>Data/SeoExtraField.php</code>, <code>Data/SeoExtraFields.php</code>, <code>Data/SeoMetaData.php</code>, <code>Data/SeoResourceTemplateScope.php</code>
- **Database**: <code>Database/Concerns/HasSeoMetaColumns.php</code>
- **Enums**: <code>Enums/SeoArrayAction.php</code>, <code>Enums/SeoMediaAction.php</code>, <code>Enums/SeoMediaCollection.php</code>, <code>Enums/SeoMediaField.php</code>, <code>Enums/SeoValueAction.php</code>
- **Filament**: <code>Filament/Cluster/Resources/SeoMetaGlobalTemplates/Pages/CreateSeoMetaGlobalTemplate.php</code>, <code>Filament/Cluster/Resources/SeoMetaGlobalTemplates/Pages/EditSeoMetaGlobalTemplate.php</code>, <code>Filament/Cluster/Resources/SeoMetaGlobalTemplates/Pages/ListSeoMetaGlobalTemplates.php</code>, <code>Filament/Cluster/Resources/SeoMetaGlobalTemplates/Schemas/SeoMetaGlobalTemplateForm.php</code>, <code>Filament/Cluster/Resources/SeoMetaGlobalTemplates/SeoMetaGlobalTemplateResource.php</code>, <code>Filament/Cluster/Resources/SeoMetaGlobalTemplates/Tables/SeoMetaGlobalTemplatesTable.php</code>, <code>Filament/Cluster/Resources/SeoMetaResourceTemplates/Pages/CreateSeoMetaResourceTemplate.php</code>, <code>Filament/Cluster/Resources/SeoMetaResourceTemplates/Pages/EditSeoMetaResourceTemplate.php</code>, ...и еще 13
- **Http**: <code>Http/Controllers/SeoController.php</code>
- **Models**: <code>Models/Concerns/HasSeoMediaCollections.php</code>, <code>Models/SeoMeta.php</code>, <code>Models/SeoMetaGlobalTemplate.php</code>, <code>Models/SeoMetaResourceTemplate.php</code>, <code>Models/SeoPage.php</code>
- **Root**: <code>RootServiceProvider.php</code>
- **Services**: <code>Services/SeoMetaCollectionService.php</code>, <code>Services/SeoMetaResourceTemplateResolver.php</code>, <code>Services/SeoMetaService.php</code>, <code>Services/SitemapService.php</code>
- **Support**: <code>Support/NumberParser.php</code>, <code>Support/SeoFieldConfig.php</code>, <code>Support/SeoResourceTemplateScopeRegistry.php</code>
- **Traits**: <code>Traits/HasSeoMeta.php</code>, <code>Traits/HasSeoMetaGlobalTemplate.php</code>, <code>Traits/SeoableMediaDefaults.php</code>

## Основные точки расширения

Models:
- <code>Models/Concerns/HasSeoMediaCollections.php</code>
- <code>Models/SeoMeta.php</code>
- <code>Models/SeoMetaGlobalTemplate.php</code>
- <code>Models/SeoMetaResourceTemplate.php</code>
- <code>Models/SeoPage.php</code>

Services:
- <code>Services/SeoMetaCollectionService.php</code>
- <code>Services/SeoMetaResourceTemplateResolver.php</code>
- <code>Services/SeoMetaService.php</code>
- <code>Services/SitemapService.php</code>

## Данные

Миграции:
- <code>0001_01_01_001001_create_seo_meta_table.php</code>
- <code>0001_01_01_001002_create_seo_meta_resource_templates_table.php</code>
- <code>0001_01_01_001003_create_seo_meta_global_templates_table.php</code>
- <code>0001_01_01_001004_create_seo_pages_table.php</code>
- <code>0001_01_01_001005_add_scope_to_seo_meta_resource_templates_table.php</code>

Сидеры:
- <code>DefaultSeoSeeder.php</code>
- <code>RootSeeder.php</code>

## Зависимости

Внутренние пакеты Init:
- <code>init/core-database ^1</code>
- <code>init/core-filament ^1</code>
- <code>init/core-feature-manager ^1</code>
- <code>init/core-support 0.*</code>

Внешние runtime-зависимости:
- <code>spatie/laravel-package-tools ^1.16</code>
- <code>spatie/laravel-medialibrary ^11.21</code>
- <code>filament/spatie-laravel-media-library-plugin ^5.0</code>
- <code>twig/twig ^3.12</code>
- <code>spatie/laravel-sitemap ^7.3</code>

## Разработка

- держите публичные контракты и DTO в <code>src/Contracts</code>, <code>src/Data</code> или ближайших существующих каталогах;
- регистрируйте Laravel bindings, migrations, routes, commands и Filament plugins через <code>RootServiceProvider</code>;
- если пакет является интеграционным слоем, не переносите в него базовую доменную модель;
- перед релизом проверьте autoload и минимальный сценарий подключения из host-приложения.
<!-- END RX PACKAGE REFERENCE -->
