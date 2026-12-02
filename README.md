# Player Feedback API

Учебный REST API для сбора предложений игроков, голосования и рекомендаций. Версия MVP — 1.0.0. Стек — PHP 8.4, Composer, PostgreSQL, Nginx, Docker Compose и OpenAPI.

Нужны Docker Desktop в режиме Linux-контейнеров и Windows PowerShell. Выполняйте команды в корне репозитория. Для первой сборки нужен доступ к сети.

## Запуск приложения

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File scripts/start.ps1
```

При первом запуске скрипт создаёт локальный `.env` со случайными секретами. Docker Compose автоматически применяет миграции. API доступен по умолчанию на [http://127.0.0.1:8080](http://127.0.0.1:8080). [GET /health](http://127.0.0.1:8080/health) возвращает `200 OK` и `{"status":"ok"}`.

Для запуска без скрипта см. [ручную настройку и запуск](docs/infrastructure.md#ручная-настройка-и-запуск-приложения).

## Автоматические тесты

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File scripts/test.ps1
```

Pytest и валидатор OpenAPI работают в отдельном Compose-проекте. Готовая конфигурация входит в репозиторий, локальный Python не нужен.

## Postman

Запустите приложение, импортируйте [коллекцию Player Feedback API](postman/PlayerFeedbackAPI.postman_collection.json) через **Import** и выберите **Run collection**. При изменении порта обновите переменную коллекции `base_url`. Каждый прогон создаёт демонстрационного пользователя и два предложения. Состав запросов описан в [сценарии тестирования](docs/testing.md#сценарий-postman).

## Swagger UI

После запуска приложения выполните:

```powershell
docker compose up -d swagger
```

Через несколько секунд откройте [http://127.0.0.1:8082](http://127.0.0.1:8082).

## Остановка

```powershell
docker compose --profile docs down
```

Команда останавливает приложение и Swagger UI, сохраняя данные PostgreSQL.

## Техническая документация

[Требования](docs/requirements.md) · [Архитектура](docs/architecture.md) · [Инфраструктура](docs/infrastructure.md) · [База данных](docs/database.md) · [API](docs/api.md) · [OpenAPI](docs/openapi.yaml) · [Реализация](docs/implementation.md) · [Тестирование](docs/testing.md)
