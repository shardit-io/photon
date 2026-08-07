# init/review

Config-driven reviews and rating aggregation package.

## Назначение

init/review — Laravel/Composer package; review/rating integration layer. Пакет подключается как отдельный Composer-модуль и держит свою область ответственности внутри namespace <code>Init\Review\</code>, <code>Init\Review\Database\Seeders\</code>.

- Пакет должен оставаться самостоятельным слоем: публичные контракты и сервисы живут здесь, host-приложение только подключает пакет и конфигурирует его.

## Установка

~~~bash
composer require init/review
~~~

После установки выполните миграции и сидеры в host-приложении, если пакет содержит database-артефакты.

## Интеграция

Laravel service provider автообнаружения: <code>Init\Review\RootServiceProvider</code>.

PSR-4 namespace:
- <code>Init\Review\</code>
- <code>Init\Review\Database\Seeders\</code>

Конфиги пакета:
- <code>review.php</code>

Маршруты пакета не обнаружены.

## Состав пакета

- **Actions**: <code>Actions/SyncReviewRatingAction.php</code>
- **Enums**: <code>Enums/ReviewStatus.php</code>
- **Filament**: <code>Filament/Resources/Reviews/Pages/CreateReview.php</code>, <code>Filament/Resources/Reviews/Pages/EditReview.php</code>, <code>Filament/Resources/Reviews/Pages/ListReviews.php</code>, <code>Filament/Resources/Reviews/RelationManagers/ReviewsRelationManager.php</code>, <code>Filament/Resources/Reviews/ReviewResource.php</code>, <code>Filament/Resources/Reviews/Schemas/ReviewForm.php</code>, <code>Filament/Resources/Reviews/Tables/ReviewsTable.php</code>, <code>Filament/RootPlugin.php</code>
- **Models**: <code>Models/Review.php</code>, <code>Models/ReviewRating.php</code>
- **Observers**: <code>Observers/ReviewObserver.php</code>
- **Root**: <code>RootServiceProvider.php</code>
- **Support**: <code>Support/ReviewSubjectDefinition.php</code>, <code>Support/ReviewSubjectRegistry.php</code>

## Основные точки расширения

Actions:
- <code>Actions/SyncReviewRatingAction.php</code>

Models:
- <code>Models/Review.php</code>
- <code>Models/ReviewRating.php</code>

## Данные

Миграции:
- <code>0001_01_01_000000_create_review_reviews_table.php</code>
- <code>0001_01_01_000001_create_review_review_ratings_table.php</code>

Сидеры:
- <code>RootSeeder.php</code>

## Зависимости

Внутренние пакеты Init:
- <code>init/core-database ^1</code>
- <code>init/core-filament ^1</code>
- <code>init/core-support 0.*</code>

Внешние runtime-зависимости:
- <code>spatie/laravel-package-tools ^1.16</code>

## Разработка

- держите публичные контракты и DTO в <code>src/Contracts</code>, <code>src/Data</code> или ближайших существующих каталогах;
- регистрируйте Laravel bindings, migrations, routes, commands и Filament plugins через <code>RootServiceProvider</code>;
- если пакет является интеграционным слоем, не переносите в него базовую доменную модель;
- перед релизом проверьте autoload и минимальный сценарий подключения из host-приложения.
