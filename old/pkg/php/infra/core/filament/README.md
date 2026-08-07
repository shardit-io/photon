# Init Core Filament

Базовый пакет для интеграции Filament Admin Panel в Laravel приложения.

## Описание

`init/core-filament` — это пакет-основа для работы с [Filament v4](https://filamentphp.com/) в Laravel приложениях. Пакет предоставляет базовую конфигурацию админ-панели, систему регистрации плагинов и расширяемую архитектуру для построения административных интерфейсов.

## Основной функционал

### 1. **Готовая конфигурация админ-панели**
- Преднастроенный `AdminPanelProvider` с базовыми настройками
- Автоматическая регистрация ресурсов, страниц и виджетов из директории `app/Filament/Admin`
- Настроенный middleware stack для аутентификации и безопасности
- Встроенная система авторизации

### 2. **Система регистрации плагинов**
`FilamentPluginRegistry` — централизованная система для регистрации Filament плагинов:
- Регистрация плагинов из разных модулей
- Поддержка нескольких панелей
- Автоматическое применение зарегистрированных плагинов

### 3. **Базовый плагин**
`CorePlugin` — встроенный плагин с базовыми стилями и ассетами для кастомизации темы.

### 4. **Расширенный базовый Resource**
Абстрактный класс `Resource` с автоматической сортировкой навигации через `FilamentSettings`.

## Установка

### 1. Установите пакет через Composer

```bash
composer require init/core-filament
```

### 2. Опубликуйте конфигурацию (опционально)

```bash
php artisan vendor:publish --tag="init-core-filament-config"
```

## Использование

### Базовая настройка

После установки пакет автоматически регистрирует `AdminPanelProvider`. Админ-панель будет доступна по адресу `/admin`.

### Конфигурация

Откройте файл `config/core-filament.php`:

```php
return [
    'admin-panel-provider' => \Init\Core\Filament\AdminPanelProvider::class,
];
```

Вы можете изменить провайдер админ-панели на свой собственный класс, который расширяет базовый `AdminPanelProvider` или установить его как `null`.

### Создание собственного AdminPanelProvider

```php
<?php

namespace App\Providers;

use Init\Core\Filament\AdminPanelProvider as BaseAdminPanelProvider;
use Filament\Panel;

class CustomAdminPanelProvider extends BaseAdminPanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return parent::panel($panel)
            ->brandName('Моя Компания')
            ->favicon('/images/favicon.ico')
            // Дополнительные настройки
        ;
    }
}
```

Затем обновите конфигурацию:

```php
// config/core-filament.php
return [
    'admin-panel-provider' => \App\Providers\CustomAdminPanelProvider::class,
];
```

### Регистрация плагинов

В вашем `ServiceProvider`:

```php
use Init\Core\Filament\FilamentPluginRegistry;
use YourVendor\YourPlugin\YourPlugin;

public function packageRegistered(): void
{
    // Регистрация одного плагина
    FilamentPluginRegistry::registerPlugin(
        YourPlugin::make(),
        'admin' // ID панели
    );
    
    // Регистрация нескольких плагинов
    FilamentPluginRegistry::registerPlugins([
        YourPlugin::make(),
        AnotherPlugin::make(),
    ], 'admin');
}
```

### Создание ресурсов

Создайте ресурс, расширяющий базовый класс для автоматической сортировки:

```php
<?php

namespace App\Filament\Admin\Resources;

use Init\Core\Filament\Resource;
use App\Models\User;

class UserResource extends Resource
{
    protected static ?string $model = User::class;
    
    protected static ?string $navigationIcon = 'heroicon-o-users';
    
    // Сортировка будет определена автоматически через FilamentSettings
}
```

### Структура директорий

Пакет автоматически обнаруживает компоненты в следующих директориях:

```
app/Filament/Admin/
├── Resources/     # Ресурсы (CRUD)
├── Pages/         # Кастомные страницы
└── Widgets/       # Виджеты для дашборда
```

### Расширение функционала

#### Добавление собственных стилей

Пакет включает базовый CSS файл, который можно расширить. Создайте свой плагин:

```php
use Filament\Contracts\Plugin;
use Filament\Panel;
use Filament\Support\Assets\Css;

class YourPlugin implements Plugin
{
    public function register(Panel $panel): void
    {
        $panel->assets([
            Css::make('custom-theme', resource_path('css/filament/custom.css')),
        ]);
    }
}
```

#### Настройка сортировки ресурсов

Используйте `FilamentSettings` для управления порядком ресурсов в навигации:

```php
use Init\Core\Filament\FilamentSettings;

$settings = app(FilamentSettings::class);
$sort = $settings->getResourceSort(UserResource::class, 'admin');
```

## Требования

- PHP ^8.4
- Laravel ^12.0
- Filament ^4.0
- init/core-support

## Структура пакета

```
php-core-filament/
├── config/
│   └── core-filament.php           # Конфигурация
├── resources/
│   └── css/filament/admin/
│       └── theme.css               # Базовые стили
├── src/
│   ├── AdminPanelProvider.php      # Провайдер админ-панели
│   ├── CorePlugin.php              # Базовый плагин
│   ├── FilamentPluginRegistry.php  # Реестр плагинов
│   ├── FilamentSettings.php        # Настройки и сортировка
│   ├── FilamentSettingsInterface.php
│   ├── Resource.php                # Базовый класс ресурса
│   └── RootServiceProvider.php     # Главный сервис-провайдер
└── README.md
```

## Лицензия

MIT

## Автор

Init (dev@init.com)

<!-- BEGIN RX PACKAGE REFERENCE -->
# init/core-filament

Пакет init/core-filament из набора Init/Rx.

## Назначение

init/core-filament — Laravel/Composer package. Пакет подключается как отдельный Composer-модуль и держит свою область ответственности внутри namespace <code>Init\Core\Filament\</code>.

- Пакет должен оставаться самостоятельным слоем: публичные контракты и сервисы живут здесь, host-приложение только подключает пакет и конфигурирует его.

## Установка

~~~bash
composer require init/core-filament
~~~

После установки проверьте регистрацию provider и конфигов в host-приложении.

## Интеграция

Laravel service provider автообнаружения: <code>Init\Core\Filament\RootServiceProvider</code>.

PSR-4 namespace:
- <code>Init\Core\Filament\</code>

Конфиги пакета:
- <code>core-filament.php</code>

Маршруты пакета не обнаружены.

## Состав пакета

- **Root**: <code>AdminPanelProvider.php</code>, <code>CorePlugin.php</code>, <code>FilamentPluginRegistry.php</code>, <code>FilamentSettings.php</code>, <code>Resource.php</code>, <code>RootServiceProvider.php</code>

## Основные точки расширения

- Основная точка входа сейчас находится в <code>RootServiceProvider</code> и регистрационных классах пакета.

## Данные

Миграции не обнаружены.

Сидеры не обнаружены.

## Зависимости

Внутренние пакеты Init:
- <code>init/core-support 0.*</code>

Внешние runtime-зависимости:
- <code>spatie/laravel-package-tools ^1.16</code>
- <code>filament/filament ^5.0</code>

## Разработка

- держите публичные контракты и DTO в <code>src/Contracts</code>, <code>src/Data</code> или ближайших существующих каталогах;
- регистрируйте Laravel bindings, migrations, routes, commands и Filament plugins через <code>RootServiceProvider</code>;
- если пакет является интеграционным слоем, не переносите в него базовую доменную модель;
- перед релизом проверьте autoload и минимальный сценарий подключения из host-приложения.
<!-- END RX PACKAGE REFERENCE -->
