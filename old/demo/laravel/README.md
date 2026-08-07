# Base Laravel

## RU

### Зависимости
Убедитесь что у вас установлен docker, docker compose, docker buildx

### Запуск
Используйте `make bash` для запуска проекта и входа в контейнер
Используйте `make start` для запуска проекта и просмотра логов

### Настройка
- composer i
- art key:generate
- art migrate
- npm i
- npm run build

Используйте эти команды чтобы узнать свой UID & GID
id -u
id -g

Укажите их в .env в переменных UID & GID (только для разработки)

### Возможности

#### Обновление типов

Мы используем `barryvdh/laravel-ide-helper` для генерации IDE helper файлов.

```bash
php artisan ua

# ua | app:update-autocomplete объединяет эти две команды:
php artisan ide-helper:generate
php artisan ide-helper:models -M
```

### Дополнительно

#### OTEL (observability)

Если вы хотите использовать OTEL, вам нужно клонировать репозиторий git@github.com:init/observability.git и сделать top level docker compose файл, который будет включать docker compose файл этого проекта и docker compose файл observability;

## EN

### Requirements:
- Taskfile
- Docker & Docker compose plugin

### Install:
- docker compose -f compose.dev.yml up -d
- task enter
- art migrate
- art dev

When you work from `demo/laravel`, keep `up` and `exec` on the same compose
file. Do not mix `compose.dev.yml` in this directory with `../docker-compose.yml`,
or the `laravel` and `postgres_test` services can land in different compose
projects and the test database host will not resolve.

---

Update types autocomplete

php artisan ide-helper:generate
php artisan ide-helper:models -M

or just 
php artisan app:update-autocomplete

use this commands to get your UID & GID
id -u
id -g

set it in .env to UID & GID (dev only)

if you need observability stack you should clone git@github.com:init/observability.git and make top level docker compose file that will includes this project docker compose file and observability project docker compose file.
