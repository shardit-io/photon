# init/spatie-medialibrary-temporary-uploads

Reusable temporary upload pipeline built on top of Spatie Media Library.

## Назначение

init/spatie-medialibrary-temporary-uploads — Laravel/Composer package. Пакет подключается как отдельный Composer-модуль и держит свою область ответственности внутри namespace <code>Init\Spatie\MediaLibrary\TemporaryUploads\</code>.

- Пакет должен оставаться самостоятельным слоем: публичные контракты и сервисы живут здесь, host-приложение только подключает пакет и конфигурирует его.

## Установка

~~~bash
composer require init/spatie-medialibrary-temporary-uploads
~~~

После установки выполните миграции и сидеры в host-приложении, если пакет содержит database-артефакты.

## Интеграция

Laravel service provider автообнаружения: <code>Init\Spatie\MediaLibrary\TemporaryUploads\RootServiceProvider</code>.

PSR-4 namespace:
- <code>Init\Spatie\MediaLibrary\TemporaryUploads\</code>

Конфиги пакета:
- <code>spatie-medialibrary-temporary-uploads.php</code>

Маршруты пакета:
- <code>api.php</code>

## Состав пакета

- **Actions**: <code>Actions/ConsumeTemporaryUploadAction.php</code>, <code>Actions/PruneExpiredTemporaryUploadsAction.php</code>, <code>Actions/StoreTemporaryUploadAction.php</code>
- **Authorization**: <code>Authorization/AllowAllTemporaryUploadAuthorizer.php</code>
- **Commands**: <code>Commands/PruneTemporaryUploadsCommand.php</code>
- **Contracts**: <code>Contracts/TemporaryUploadAuthorizer.php</code>, <code>Contracts/TemporaryUploadConsumer.php</code>
- **Data**: <code>Data/TemporaryUploadData.php</code>
- **Exceptions**: <code>Exceptions/TemporaryUploadNotFound.php</code>
- **Http**: <code>Http/Controllers/DeleteTemporaryUploadController.php</code>, <code>Http/Controllers/StoreTemporaryUploadController.php</code>
- **Models**: <code>Models/TemporaryUpload.php</code>
- **Root**: <code>RootServiceProvider.php</code>
- **Support**: <code>Support/TemporaryUploadPathGenerator.php</code>

## Основные точки расширения

Actions:
- <code>Actions/ConsumeTemporaryUploadAction.php</code>
- <code>Actions/PruneExpiredTemporaryUploadsAction.php</code>
- <code>Actions/StoreTemporaryUploadAction.php</code>

Models:
- <code>Models/TemporaryUpload.php</code>

Commands:
- <code>Commands/PruneTemporaryUploadsCommand.php</code>

## Данные

Миграции:
- <code>create_temporary_uploads_table.php</code>

Сидеры не обнаружены.

## Зависимости

Внутренние пакеты Init:
- <code>init/spatie-medialibrary ^1.0</code>

Внешние runtime-зависимости:
- <code>spatie/laravel-data ^4.20</code>
- <code>spatie/laravel-package-tools ^1.16</code>

## Разработка

- держите публичные контракты и DTO в <code>src/Contracts</code>, <code>src/Data</code> или ближайших существующих каталогах;
- регистрируйте Laravel bindings, migrations, routes, commands и Filament plugins через <code>RootServiceProvider</code>;
- если пакет является интеграционным слоем, не переносите в него базовую доменную модель;
- перед релизом проверьте autoload и минимальный сценарий подключения из host-приложения.
