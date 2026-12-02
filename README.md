# Player Feedback API

Учебный REST API для предложений игроков, голосования и рекомендаций. Приложение работает на PHP 8.4 с Nginx и PostgreSQL.

Для запуска откройте PowerShell в корне репозитория и запустите Docker Desktop с Linux-контейнерами и Docker Compose. Для первого скачивания образов и зависимостей нужен доступ к сети. Для ручных запросов используйте настольный Postman.

## Основное приложение

Создайте `.env` командой `Copy-Item .env.example .env`, если файла ещё нет. Задайте свой `DB_PASSWORD`. Для существующего тома используйте пароль уже созданной роли PostgreSQL. При первой настройке сгенерируйте ключ и вставьте результат в `JWT_SECRET`.

```powershell
$key = New-Object byte[] 32
$rng = [Security.Cryptography.RandomNumberGenerator]::Create()
try { $rng.GetBytes($key) } finally { $rng.Dispose() }
[BitConverter]::ToString($key).Replace('-', '')
```

Файл `.env.test` содержит публичные значения только для тестовых сред.

```powershell
docker compose up --build --wait
docker compose exec -T php php bin/migrate.php
curl.exe -i http://127.0.0.1:8080/health
```

Ожидается `200 OK` и `{"status":"ok"}`. Миграция создаёт таблицы, необходимые для регистрации и других операций API. Если изменили `APP_PORT` в `.env`, используйте заданный порт. Команда `docker compose down` останавливает основное приложение и сохраняет его том.

## Автоматические тесты одной командой

```powershell
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\scripts\test.ps1
```

Скрипт использует готовый `.env.test`, поднимает временную БД, применяет миграции, запускает Pytest и проверяет OpenAPI в Docker. При успехе ожидаются `8 passed` и `API tests and OpenAPI validation passed.`. При сбое скрипт выводит причину и завершается с ненулевым кодом. Завершив работу, он удаляет ресурсы только своего прогона. Локальный Python не нужен.

## Ручная проверка в Postman

```powershell
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\scripts\review.ps1 start
```

Скрипт поднимает отдельное приложение, применяет миграцию и выводит адрес. По умолчанию это `http://127.0.0.1:18083`. Для Postman используйте этот адрес как переменную `base_url`.

1. Отправьте `GET {{base_url}}/health`. Ожидается `200 OK`.
2. Отправьте `POST {{base_url}}/api/v1/auth/register` с **Body → raw → JSON** и телом `{"login":"Review_Player","password":"review-demo-pass-02"}`. Для нового логина ожидается `201 Created`.
3. Отправьте тот же JSON в `POST {{base_url}}/api/v1/auth/login`. Из ответа `200 OK` скопируйте `access_token`.
4. Отправьте `GET {{base_url}}/api/v1/users/me`, выбрав **Authorization → Bearer Token** и вставив токен. Ожидается профиль зарегистрированного пользователя. Остальные методы, адреса и примеры приведены в [описании API](docs/api.md).

Состояние контейнеров покажет команда ниже. Остановка сохраняет пользователей, предложения и голоса ручной среды.

```powershell
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\scripts\review.ps1 status
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\scripts\review.ps1 stop
```

## Просмотр OpenAPI в Swagger UI

Запустите отдельный просмотрщик на свободном порте `8081`.

```powershell
$specPath = (Resolve-Path .\docs\openapi.yaml).Path
docker run --rm -d --name pf-api-review-swagger -p 127.0.0.1:8081:8080 --mount "type=bind,source=$specPath,target=/spec/openapi.yaml,readonly" -e SWAGGER_JSON=/spec/openapi.yaml -e VALIDATOR_URL=none -e SHOW_EXTENSIONS=true swaggerapi/swagger-ui:v5.31.0
```

Откройте [Swagger UI](http://127.0.0.1:8081/) и разверните нужную операцию. Для отправки запросов на адрес ручной среды используйте Postman. После просмотра выполните `docker stop pf-api-review-swagger`.

## Техническая документация

- [Требования](docs/requirements.md), [архитектура](docs/architecture.md), [инфраструктура](docs/infrastructure.md) и [схема БД](docs/database.md)
- [Операции API](docs/api.md), [OpenAPI](docs/openapi.yaml) и [реализация](docs/implementation.md)
- [Организация тестирования и результаты](docs/testing.md)
