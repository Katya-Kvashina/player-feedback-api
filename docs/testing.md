# Тестирование

## Текущее окружение и запуск

Для тестов нужны Docker Compose, Python 3.14 и зависимости из `tests/requirements.txt`. Pytest и Requests проверяют ответы запущенного API. Валидатор OpenAPI проверяет спецификацию отдельно.

### Подготовка изолированного запуска

Скопируйте `.env.example` в `.env.foundation-check`, укажите отдельный `DB_PASSWORD` и свободный `APP_PORT`. В примере используется порт `18080`. Параметр `-p pf-api-foundation-check` изолирует контейнеры, сеть и том от основного проекта.

Пример для PowerShell из корня репозитория.

```powershell
python -m venv .venv
$testPython = '.\.venv\Scripts\python.exe'
& $testPython -m pip install -r tests/requirements.txt
$compose = @('compose', '--env-file', '.env.foundation-check', '-p', 'pf-api-foundation-check')
docker @compose config --quiet
docker @compose up --build --wait --wait-timeout 70
$env:API_BASE_URL = 'http://127.0.0.1:18080'
```

В оболочке POSIX используйте `.venv/bin/python` и `export API_BASE_URL=http://127.0.0.1:18080`. Параметры Compose передаются напрямую.

### Запуск тестов и проверка контракта

В том же окне PowerShell выполните команды.

```powershell
& $testPython -m pytest -q tests
& $testPython -m openapi_spec_validator docs/openapi.yaml
```

По окончании проверки `docker @compose down` останавливает тестовый проект и сохраняет изолированный том.

## История проверок

### Этап 1. Проектирование и фундамент

Порт API — `18080`. Дата прогона — 1 декабря 2026 года, Europe/Moscow. Проверенный коммит — `2a1bbddfd3c2ceaa624903d7e6a405a11217e0a3` (`test: cover foundation HTTP responses`). Среда — Windows, PowerShell 7, Docker Desktop 4.94.0 с Linux/amd64, Docker Engine 29.8.2, Docker Compose 5.5.1 и Python 3.14.0. Использованы Pytest 9.0.2, Requests 2.32.5 и валидатор OpenAPI 0.7.2.

#### Compose и Nginx

`docker @compose config --quiet` завершилась с кодом 0. `docker @compose up --build --wait --wait-timeout 70` собрала образ PHP, запустила три сервиса и дождалась готовности Nginx и PostgreSQL. `docker @compose exec -T nginx nginx -t` подтвердила валидность конфигурации Nginx.

#### Подключение к PostgreSQL

```powershell
docker @compose exec -T db sh -ec 'PGPASSWORD="$POSTGRES_PASSWORD" psql -X -h 127.0.0.1 -U "$POSTGRES_USER" -d "$POSTGRES_DB" -v ON_ERROR_STOP=1 -Atc "SELECT current_database(), current_user, 1"'
```

Ожидалась строка с именем БД, ролью приложения и результатом запроса. Получено `player_feedback|feedback_app|1`. Сетевой доступ PHP к БД дополнительно подтверждён через `GET /health`.

#### PHP и Composer

```powershell
docker @compose exec -T php sh -ec 'find public src -type f -name "*.php" -exec php -l {} +'
docker @compose exec -T php composer validate --strict
docker @compose exec -T php composer check-platform-reqs --lock --no-dev
```

Проверены 5 PHP-файлов, синтаксических ошибок 0. Composer подтвердил валидность манифеста и согласованность с lock-файлом. Требования к PHP, PDO и `pdo_pgsql` выполнены.

#### HTTP и FR-11

| Сценарий | Ожидание | Результат |
| --- | --- | --- |
| `GET /health` при доступной БД | `200`, JSON `{"status":"ok"}`, `Cache-Control: no-store` | Пройден |
| Запрос к неизвестному пути | `404`, JSON с `route_not_found` | Пройден |
| `POST /health` | `405`, JSON с `method_not_allowed`, `Allow: GET` | Пройден |
| Тело на один байт больше 16 КиБ | `413`, JSON с `body_too_large` | Пройден |

Итог Pytest — 4 пройдено, 0 упало, 0 пропущено. FR-11 реализован в `HealthController::show()` с `Database::connect()`. Успешный ответ проходит через `test_health_confirms_database_connection`.

Дополнительно вручную проверено временное отключение зависимостей. Сначала выполнена `docker @compose stop -t 5 db`, затем послан `GET /health` и получен `503 database_unavailable`. После `docker @compose up --wait --wait-timeout 40` статус вернулся к `200`. При повторении сценария с `docker @compose stop -t 5 php` получен `503 service_unavailable`, а после восстановления — `200`. Эти сценарии выполняются только в изолированном проекте.

#### OpenAPI

Результат — `docs/openapi.yaml: OK`. Для реализованной операции структура JSON и HTTP-коды подтверждены HTTP-проверками. Остальные операции имеют статус `planned`. Их автоматические сценарии, включая проверку рекомендаций на фиксированном времени, относятся к дальнейшим этапам.
