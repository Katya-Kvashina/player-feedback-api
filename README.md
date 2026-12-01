# Player Feedback API

Автономный REST API для предложений игроков и голосования за будущие функции. Приложение использует PHP 8.4, Nginx и собственную PostgreSQL. Текущий этап включает инфраструктуру, проект MVP и реализованный `GET /health`.

## Запуск с нуля

Понадобятся Git и запущенный Docker Engine с Docker Compose v2 или новее. Для локальных тестов используется Python 3.14. PHP, Composer и PostgreSQL запускаются в контейнерах.

1. В корне репозитория скопируйте `.env.example` в `.env` командой `cp .env.example .env` или `Copy-Item .env.example .env` в PowerShell.
2. Впишите собственный `DB_PASSWORD` в `.env`. При занятом порте 8080 измените `APP_PORT`.
3. Проверьте конфигурацию и запустите контейнеры.

   ```sh
   docker compose config --quiet
   docker compose up --build --wait
   docker compose ps
   ```

4. Запросите проверку состояния. В Windows PowerShell используйте `curl.exe`.

   ```sh
   curl -i http://127.0.0.1:8080/health
   ```

Успех возвращает `200 OK` и `{"status":"ok"}`. При недоступности БД или PHP-FPM ожидается `503`. Для остановки используйте `docker compose down`.

На этапе 1 PostgreSQL создаёт пустую БД при первом запуске. Применение миграций появится вместе со схемой MVP. Порядок проектируемых миграций описан в [документации БД](docs/database.md).

## Документация и тесты

- [Технические требования](docs/requirements.md), [архитектура](docs/architecture.md) и [среда запуска](docs/infrastructure.md).
- [Операции API и примеры](docs/api.md), [OpenAPI 3.0.4](docs/openapi.yaml) и [алгоритмы](docs/implementation.md).
- [Запуск Pytest, валидация контракта и результаты проверок](docs/testing.md).
- Коллекция Postman запланирована на этап 3. Проверку состояния сейчас можно выполнить по примеру запроса в [описании API](docs/api.md).
