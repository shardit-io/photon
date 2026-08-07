# Seeder Registry

`SeederRegistry` is an orchestrator that manages dependencies between multiple seeders across different packages. It supports topological sorting to ensure seeders run in the correct order based on their dependencies.

It also supports **keyed collections**, allowing you to manage separate lists of seeders for different contexts (e.g., "Central" app vs. "Tenant" app).

## Basic Usage (Default Key)

If you don't specify a key, seeders are registered to the default collection (`__default`).

### Registration in ServiceProvider

```php
use Init\Core\Database\SeederRegistry;
use Modules\User\Database\Seeders\UserSeeder;

class UserServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // Register seeders for the 'User' package
        SeederRegistry::register('User', [
            UserSeeder::class,
        ]);
    }
}
```

### Running Seeders

Usually, you run the seeders in your main `DatabaseSeeder`:

```php
use Init\Core\Database\SeederRegistry;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // Get sorted list of seeders
        $seeders = SeederRegistry::builder()->get();
        
        $this->call($seeders);
    }
}
```

---

## Keyed Usage (Multi-Tenancy)

You can maintain separate seeder registries for different contexts by passing a `key` to the `register` and `builder` methods.

### 1. Registering Seeders

You can register seeders specifically for a **Central** context and others for a **Tenant** context.

#### Central ServiceProvider

```php
use Init\Core\Database\SeederRegistry;

class CentralServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // Register seeders ONLY for the 'central' context
        SeederRegistry::register('CentralPackage', [
            CentralUserSeeder::class,
            PlanSeeder::class,
        ], 'central'); // <--- Key: 'central'
    }
}
```

#### Tenant ServiceProvider

```php
use Init\Core\Database\SeederRegistry;

class TenantServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // Register seeders ONLY for the 'tenant' context
        SeederRegistry::register('TenantPackage', [
            TenantSettingsSeeder::class,
            TenantRoleSeeder::class,
        ], 'tenant'); // <--- Key: 'tenant'
    }
}
```

### 2. Running Seeders

#### In `CentralDatabaseSeeder`

```php
class CentralDatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // Run only 'central' seeders
        $seeders = SeederRegistry::builder('central')->get();
        
        $this->call($seeders);
    }
}
```

#### In `TenantDatabaseSeeder`

```php
class TenantDatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // Run only 'tenant' seeders
        $seeders = SeederRegistry::builder('tenant')->get();
        
        $this->call($seeders);
    }
}
```

### 3. Creating a Generic Seeder Runner

You can also create a reusable seeder class that accepts a context, or simply use different entry points.

```php
namespace Init\Core\Database;

use Illuminate\Database\Seeder;

class KeyedSeederRunner extends Seeder
{
    protected string $registryKey;
    
    public function __construct(string $registryKey = '__default')
    {
        $this->registryKey = $registryKey;
    }

    public function run(): void
    {
        $seeders = SeederRegistry::builder($this->registryKey)->get();
        $this->call($seeders);
    }
}
```

<!-- BEGIN RX PACKAGE REFERENCE -->
# init/core-database

Database utilities for Init Core.

## Назначение

init/core-database — Laravel/Composer package. Пакет подключается как отдельный Composer-модуль и держит свою область ответственности внутри namespace <code>Init\Core\Database\</code>.

- Пакет должен оставаться самостоятельным слоем: публичные контракты и сервисы живут здесь, host-приложение только подключает пакет и конфигурирует его.

## Установка

~~~bash
composer require init/core-database
~~~

После установки проверьте регистрацию provider и конфигов в host-приложении.

## Интеграция

Laravel service provider автообнаружения: <code>Init\Core\Database\RootServiceProvider</code>.

PSR-4 namespace:
- <code>Init\Core\Database\</code>

Конфиги пакета не обнаружены.

Маршруты пакета не обнаружены.

## Состав пакета

- **Exceptions**: <code>Exceptions/Seeder/BrokenDependencyGraphException.php</code>, <code>Exceptions/Seeder/CircularDependencyException.php</code>, <code>Exceptions/Seeder/MissingDependencyException.php</code>, <code>Exceptions/Seeder/SeederCollisionException.php</code>, <code>Exceptions/Seeder/SeederException.php</code>
- **Root**: <code>PackageSeeder.php</code>, <code>RootServiceProvider.php</code>, <code>SeederDiscovery.php</code>, <code>SeederGraphBuilder.php</code>, <code>SeederRegistry.php</code>, <code>SeederRepository.php</code>

## Основные точки расширения

- Основная точка входа сейчас находится в <code>RootServiceProvider</code> и регистрационных классах пакета.

## Данные

Миграции не обнаружены.

Сидеры не обнаружены.

## Зависимости

Внутренние пакеты Init:
- не обнаружено

Внешние runtime-зависимости:
- не обнаружено

## Разработка

- держите публичные контракты и DTO в <code>src/Contracts</code>, <code>src/Data</code> или ближайших существующих каталогах;
- регистрируйте Laravel bindings, migrations, routes, commands и Filament plugins через <code>RootServiceProvider</code>;
- если пакет является интеграционным слоем, не переносите в него базовую доменную модель;
- перед релизом проверьте autoload и минимальный сценарий подключения из host-приложения.
<!-- END RX PACKAGE REFERENCE -->
