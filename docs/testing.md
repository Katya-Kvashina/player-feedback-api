# Тестирование

## Текущее окружение и запуск

Для тестов нужны Docker Compose, Python 3.14 и зависимости из `tests/requirements.txt`. Pytest и Requests проверяют ответы запущенного API. Валидатор OpenAPI проверяет спецификацию отдельно.

### Подготовка изолированного запуска

Скопируйте `.env.example` в `.env.mvp-check`, укажите отдельные `DB_PASSWORD`, `JWT_SECRET` и свободный `APP_PORT`. В примере используется порт `18082`. Проект `pf-api-mvp-check` использует собственные контейнеры, сеть и том. Для полного прогона нужен тестовый том без предложений. Если в нём уже есть предложения после ручной приёмки, используйте новое имя с суффиксом, например `pf-api-mvp-check-retry`.

Пример для PowerShell из корня репозитория.

```powershell
python -m venv .venv
$testPython = '.\.venv\Scripts\python.exe'
& $testPython -m pip install -r tests/requirements.txt
$env:MVP_TEST_PROJECT = 'pf-api-mvp-check'
$compose = @('compose', '--env-file', '.env.mvp-check', '-p', $env:MVP_TEST_PROJECT)
docker @compose config --quiet
docker @compose up --build --wait --wait-timeout 60
docker @compose exec -T php php bin/migrate.php
$env:API_BASE_URL = "http://$(docker @compose port nginx 80)"
```

В оболочке POSIX используйте `.venv/bin/python`, `export MVP_TEST_PROJECT=pf-api-mvp-check` и `export API_BASE_URL=http://127.0.0.1:18082`. Укажите то же имя проекта в параметре Compose `-p`.

### Запуск тестов и проверка контракта

В том же окне PowerShell выполните команды.

```powershell
& $testPython -m pytest -q tests/test_foundation.py tests/mvp_checks.py
& $testPython -m openapi_spec_validator docs/openapi.yaml
```

`tests/mvp_checks.py` запускается явно и работает только с выделенным Compose-проектом. Тесты создают временные записи с уникальным префиксом и удаляют данные этих записей после прогона. Для короткой проверки запущенного API используйте только `tests/test_foundation.py`. По окончании `docker @compose down` останавливает тестовый проект и сохраняет изолированный том.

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

### Этап 2. Реализация MVP

Прогон выполнен 1 декабря 2026 года, Europe/Moscow, на коммите `300895bd1a6767b17f0783417d8f8c161052bc4a`. Использованы Windows, PowerShell 7, Docker Engine 29.8.2, Docker Compose 5.5.1, PHP 8.4.28, Composer 2.10.3, Nginx 1.28.3, PostgreSQL 17.12, Python 3.14.0, Pytest 9.0.2, Requests 2.32.5 и валидатор OpenAPI 0.7.2. Выделенный проект `pf-api-mvp-check-verify` запущен на порту `18082` с новым томом БД.

| Проверка | Фактический результат |
| --- | --- |
| `docker @compose config --quiet`, `docker @compose up --build --wait --wait-timeout 60` и `nginx -t` в контейнере | Образ собран, три сервиса запущены, конфигурация Nginx действительна. |
| Два вызова `docker @compose exec -T php php bin/migrate.php` | Первый применил `001_initial_schema.sql`, второй сообщил `No pending migrations.`. TCP-запрос к PostgreSQL под ролью приложения вернул одну запись о миграции. |
| `find public src bin -type f -name "*.php" -exec php -l {} +` в контейнере PHP | 15 файлов, 0 синтаксических ошибок. |
| `composer validate --strict --no-check-all` и `composer check-platform-reqs --lock --no-dev` в контейнере PHP | Манифест, lock-файл и требования платформы прошли проверку. `--no-check-all` отключает предупреждение о намеренном закреплении точной версии JWT-пакета. |
| Pytest, четыре проверки основы | Получены ожидаемые `200`, `404`, `405` и `413`. |
| Pytest, четыре сценария MVP | Проверены регистрация, дубликат логина, вход, профиль, отказ при неверной подписи и истёкшем JWT, валидация, создание и чтение предложений, восемь конкурентных запросов на один голос, отмена собственного голоса, сортировка, пагинация и рекомендации. |
| `python -m openapi_spec_validator docs/openapi.yaml` | `docs/openapi.yaml: OK`. |

Итог Pytest — **8 пройдено, 0 упало, 0 пропущено**. При опорном времени `2026-12-01T12:00:00.000Z` лидеры выдач по дате, популярности и рекомендациям различались. Две одинаковые оценки `7` разрешены по убыванию ID при одинаковой дате. Для поддержанного свежего предложения получен балл `7`, для предложения возрастом 35 суток с 30 голосами — `5.166667`. Проверены пустая выдача и переход на вторую страницу с тем же опорным временем.

Ручная приёмка в Postman выполняется пользователем. Проверки этапа покрывают основной функционал и отдельные граничные сценарии. Полный итоговый набор автоматических тестов относится к этапу 3.
