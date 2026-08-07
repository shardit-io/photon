# init/commerce-catalog

Commerce catalog foundation package with product and service offers

## Что решает пакет

- новый reusable package в монорепе Init PHP
- совместимость с `.agents` knowledge base и package conventions
- предсказуемую структуру для service provider, config, database, tests и docker workflow

## Установка

```bash
composer require init/commerce-catalog
```

После подключения:

- обнови зависимости проекта
- примени миграции, если пакет использует БД
- настрой конфиг пакета, если требуется

## Использование

Пакет включает:

- mixed catalog для `product|service` позиций
- rule-based pricing и manual public price override
- event-sourced write model для catalog products с draft / release / correction lifecycle через Photon
- one-shot migration command `php artisan products:import-legacy`
- публичный API чтения каталога
- Filament cluster `Коммерция` с event-sourced ресурсом каталога, историей ревизий и правилами наценки
- extension registry `CatalogItemFilamentExtRegistry` для relation managers и form-компонентов соседних commerce пакетов
- demo seeders, которые запускаются только вне production

## Структура

- path: `commerce-foundation/commerce-catalog`
- `CalculateCatalogItemPublicPrice`
- `products:import-legacy`
- `Product`
- `CreateProduct`
- `SaveProductDraft`
- `PublishProduct`
- `CorrectProductEvent`
- `AdjustProductInventory`

## Разработка

- package workflow по умолчанию идет через Docker / Docker Compose
- package tests запускаются через `make setup && make test`
- action test stubs генерируются через `.agents/scripts/generate_action_test_stubs.py`
- архитектурные и UI правила зафиксированы в `.agents/conventions/`
- package checks лежат в `tests/Feature/`
- app-level Filament integration checks добавлены в `laravel/tests/Feature/Commerce/CommerceAdminIntegrationTest.php`
