# Настройка локальной разработки

## Для разработчиков

Для локальной разработки с симлинками на пакет `init/core`:

1. Скопируйте файл-шаблон:
```bash
cp composer.local.json.example composer.local.json
```

2. Отредактируйте `composer.local.json` и укажите корректный путь к вашему локальному пакету:
```json
{
    "repositories": [
        {
            "type": "path",
            "url": "../../ваш-путь/к/core",
            "options": {
                "symlink": true
            }
        }
    ],
    "require": {
        "init/core": "@dev"
    }
}
```

3. Установите зависимости:
```bash
composer install
```

Composer автоматически применит настройки из `composer.local.json` поверх `composer.json`.

## Для production

В production используется основной `composer.json` с приватным репозиторием:
```bash
composer install --no-dev --optimize-autoloader
```

Файл `composer.local.json` игнорируется git и не попадет в production.

## Как это работает

- `composer.json` - основной файл с production настройками (vcs репозиторий)
- `composer.local.json` - локальные настройки (path репозиторий), игнорируется git
- Composer автоматически мерджит `composer.local.json` поверх `composer.json`
- Каждый разработчик настраивает свой `composer.local.json` под свою структуру проекта
