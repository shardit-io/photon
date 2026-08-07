# init/publication-review

Review integration package for init/publication.

## Назначение

init/publication-review — Laravel/Composer package; review/rating integration layer; publication domain layer. Пакет подключается как отдельный Composer-модуль и держит свою область ответственности внутри namespace <code>Init\PublicationReview\</code>.

- Этот пакет является слоем отзывов. Он должен регистрировать связь с <code>init/review</code>, не смешивая review-агрегацию с базовой доменной моделью.

## Установка

~~~bash
composer require init/publication-review
~~~

После установки проверьте регистрацию provider и конфигов в host-приложении.

## Интеграция

Laravel service provider автообнаружения: <code>Init\PublicationReview\RootServiceProvider</code>.

PSR-4 namespace:
- <code>Init\PublicationReview\</code>

Конфиги пакета не обнаружены.

Маршруты пакета не обнаружены.

## Состав пакета

- **Filament**: <code>Filament/Resources/Publications/Components/PublicationReviewPlateEntry.php</code>, <code>Filament/Resources/Publications/RelationManagers/PublicationReviewsRelationManager.php</code>
- **Root**: <code>RootServiceProvider.php</code>

## Основные точки расширения

- Основная точка входа сейчас находится в <code>RootServiceProvider</code> и регистрационных классах пакета.

## Данные

Миграции не обнаружены.

Сидеры не обнаружены.

## Зависимости

Внутренние пакеты Init:
- <code>init/publication ^2</code>
- <code>init/review ^1</code>

Внешние runtime-зависимости:
- <code>spatie/laravel-package-tools ^1.16</code>

## Разработка

- держите публичные контракты и DTO в <code>src/Contracts</code>, <code>src/Data</code> или ближайших существующих каталогах;
- регистрируйте Laravel bindings, migrations, routes, commands и Filament plugins через <code>RootServiceProvider</code>;
- если пакет является интеграционным слоем, не переносите в него базовую доменную модель;
- перед релизом проверьте autoload и минимальный сценарий подключения из host-приложения.
