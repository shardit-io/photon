# init/parties-listing-review

Review integration package for init/parties-listing.

## Назначение

init/parties-listing-review — Laravel/Composer package; review/rating integration layer. Пакет подключается как отдельный Composer-модуль и держит свою область ответственности внутри namespace <code>Init\Parties\Listing\Review\</code>.

- Этот пакет является слоем отзывов. Он должен регистрировать связь с <code>init/review</code>, не смешивая review-агрегацию с базовой доменной моделью.

## Установка

~~~bash
composer require init/parties-listing-review
~~~

После установки проверьте регистрацию provider и конфигов в host-приложении.

## Интеграция

Laravel service provider автообнаружения: <code>Init\Parties\Listing\Review\RootServiceProvider</code>.

PSR-4 namespace:
- <code>Init\Parties\Listing\Review\</code>

Конфиги пакета не обнаружены.

Маршруты пакета не обнаружены.

## Состав пакета

- **Filament**: <code>Filament/Resources/Listings/Components/PartyListingReviewPlateEntry.php</code>, <code>Filament/Resources/Listings/RelationManagers/PartyListingReviewsRelationManager.php</code>
- **Root**: <code>RootServiceProvider.php</code>

## Основные точки расширения

- Основная точка входа сейчас находится в <code>RootServiceProvider</code> и регистрационных классах пакета.

## Данные

Миграции не обнаружены.

Сидеры не обнаружены.

## Зависимости

Внутренние пакеты Init:
- <code>init/parties-listing ^2</code>
- <code>init/review ^1</code>

Внешние runtime-зависимости:
- <code>spatie/laravel-package-tools ^1.16</code>

## Разработка

- держите публичные контракты и DTO в <code>src/Contracts</code>, <code>src/Data</code> или ближайших существующих каталогах;
- регистрируйте Laravel bindings, migrations, routes, commands и Filament plugins через <code>RootServiceProvider</code>;
- если пакет является интеграционным слоем, не переносите в него базовую доменную модель;
- перед релизом проверьте autoload и минимальный сценарий подключения из host-приложения.
