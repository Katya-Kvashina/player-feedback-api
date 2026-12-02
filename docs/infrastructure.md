# Локальное развёртывание

`compose.yaml` задаёт проект `player-feedback-api`, три сервиса приложения и необязательный профиль `docs`.

| Сервис | Образ | Подключение и данные |
| --- | --- | --- |
| `nginx` | `nginx:1.28.3-alpine` | TCP 80. С хоста доступен через `127.0.0.1:APP_PORT`. `docker/nginx/default.conf` монтируется только для чтения. |
| `php` | Сборка `docker/php/Dockerfile` на основе `php:8.4.28-fpm-bookworm`, Composer из `composer:2.10.3` | Внутренний FastCGI TCP 9000. При сборке устанавливается `pdo_pgsql`, копируется код, выполняется `composer install` по lock-файлу. |
| `db` | `postgres:17.12-bookworm` | Внутренний TCP 5432. Именованный том `postgres-data` подключён к `/var/lib/postgresql/data`. |
| `swagger` | `swaggerapi/swagger-ui:v5.31.0` | Необязательный просмотрщик на `127.0.0.1:8082`. Монтирует `docs/openapi.yaml` только для чтения. |

Сервисы используют создаваемую Compose bridge-сеть `<project>_default` и DNS-имена `php` и `db`. Порты PHP-FPM и PostgreSQL на хосте не публикуются. Nginx передаёт запросы в единственную точку входа FastCGI, явно передаёт `Authorization` и ограничивает тело 16 КиБ. При сбое FastCGI Nginx возвращает JSON `503`. `docker/php/app.ini` задаёт UTC и отключает вывод внутренних ошибок в HTTP.

## Ручная настройка и запуск приложения

### Подготовка окружения

Нужны запущенный Docker Desktop в режиме Linux-контейнеров, Docker Compose и PowerShell. Для первой сборки нужен доступ к реестрам образов и зависимостей. Выполняйте команды в корне репозитория. Если `.env` ещё отсутствует, создайте его из шаблона.

```powershell
Copy-Item .env.example .env
```

| Переменная | Назначение | Пример | Самостоятельная настройка |
| --- | --- | --- | --- |
| `APP_PORT` | HTTP-порт Nginx на хосте | `8080` | При необходимости |
| `DB_NAME` | Имя прикладной базы | `player_feedback` | При необходимости |
| `DB_USER` | Роль PostgreSQL, под которой подключается PHP | `feedback_app` | При необходимости |
| `DB_PASSWORD` | Пароль роли PostgreSQL | `REPLACE_WITH_LOCAL_PASSWORD` | Обязательно |
| `JWT_SECRET` | Ключ подписи HS256, 32 байта в виде 64 шестнадцатеричных символов | Результат команды ниже | Обязательно |
| `DB_HOST`, `DB_PORT` | Адрес PostgreSQL внутри сети Compose | `db`, `5432` | Заданы в Compose |

Для новой БД задайте собственный пароль. Compose передаёт `DB_NAME`, `DB_USER` и `DB_PASSWORD` в PHP и сопоставляет их с `POSTGRES_DB`, `POSTGRES_USER` и `POSTGRES_PASSWORD` для инициализации PostgreSQL. Если том уже создан, сохраните имя БД, роль и её действующий пароль. Редактирование `.env` само по себе пароль роли в существующей БД не меняет.

Сгенерируйте случайный ключ командой ниже и вставьте результат в `JWT_SECRET`. Смена ключа делает ранее выданные токены недействительными.

```powershell
$bytes = New-Object byte[] 32
$rng = [Security.Cryptography.RandomNumberGenerator]::Create()
try { $rng.GetBytes($bytes) } finally { $rng.Dispose() }
[BitConverter]::ToString($bytes).Replace('-', '').ToLowerInvariant()
```

Пример файла `.env`. Замените демонстрационный пароль и ключ своими значениями перед запуском.

```dotenv
APP_PORT=8080
DB_NAME=player_feedback
DB_USER=feedback_app
DB_PASSWORD=REPLACE_WITH_LOCAL_PASSWORD
JWT_SECRET=0123456789abcdef0123456789abcdef0123456789abcdef0123456789abcdef
```

Git игнорирует пользовательский `.env`, а `.dockerignore` исключает файлы среды из контекста PHP-сборки. Публичная конфигурация `.env.test` предназначена для автоматических тестов.

### Сборка, запуск и остановка

```powershell
docker compose config --quiet
docker compose build
docker compose up -d --wait --wait-timeout 90
docker compose ps
curl.exe -i http://127.0.0.1:8080/health
```

Ожидаются три запущенных сервиса со статусом `healthy` и ответ `200 OK` с `{"status":"ok"}`. Если в `.env` задан другой `APP_PORT`, используйте его для запроса.

```powershell
docker compose --profile docs down
```

Команда останавливает приложение и Swagger UI, если он запущен. Именованный том `postgres-data` сохраняется и подключается снова при следующем запуске. Флаг `--volumes` удаляет том проекта вместе с данными PostgreSQL.

### Миграции и готовность

На пустом томе PostgreSQL создаёт базу и роль. После успешной проверки `pg_isready` контейнер PHP выполняет `php bin/migrate.php`. Мигратор применяет ожидающие SQL-миграции и фиксирует их в `schema_migrations`. При повторном запуске он пропускает уже применённые файлы. PHP-FPM запускается только после успеха мигратора. Nginx ждёт открытия FastCGI-порта, затем проверяет `GET /health`, который выполняет `SELECT 1`. При ошибке миграции PHP завершает работу с ненулевым кодом, а подробность доступна через `docker compose logs php`. Схема и транзакции описаны в [документации БД](database.md).

Для диагностики или повторного запуска мигратора в работающем контейнере PHP можно использовать команду ниже. Обычный запуск Compose уже включает этот шаг.

```powershell
docker compose exec -T php php bin/migrate.php
```

Если PHP завершился из-за ошибки миграции, после устранения причины повторите запуск Compose. Для отдельной проверки мигратора при запущенной и готовой БД и собранном образе PHP используйте `docker compose run --rm --no-deps php php bin/migrate.php`.

## Автоматизация запуска

- `scripts/start.ps1` заполняет шаблон криптографически случайными значениями пароля БД и ключа JWT, если `.env` отсутствует. Затем он собирает образы и запускает Compose с ожиданием готовности. Старт контейнера PHP включает миграции.
- `scripts/test.ps1` использует готовый `.env.test` и создаёт временный Compose-проект с собственным томом. Файл `compose.test.yaml` отключает публикацию HTTP-порта и добавляет контейнер тестов. Скрипт ждёт готовности приложения после миграций, запускает Pytest и валидатор OpenAPI внутри сети проекта и удаляет ресурсы этого прогона. Сценарии описаны в [документации тестирования](testing.md).

Коллекция Postman обращается к обычному приложению по `http://127.0.0.1:8080` или по адресу, указанному в её переменной `base_url`. Команды запуска и импорта собраны в [README](../README.md).
