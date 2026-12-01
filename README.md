# Player Feedback API

Автономный REST API для предложений игроков и голосования за будущие функции. Приложение использует PHP 8.4, Nginx и собственную PostgreSQL. API поддерживает регистрацию, вход с JWT, создание и просмотр предложений, голосование и рекомендации.

## Запуск с нуля

Понадобятся Git и запущенный Docker Engine с Docker Compose v2 или новее. Для локальных тестов используется Python 3.14. PHP, Composer и PostgreSQL запускаются в контейнерах.

1. В корне репозитория скопируйте `.env.example` в `.env` командой `cp .env.example .env` или `Copy-Item .env.example .env` в PowerShell.
2. Впишите `DB_PASSWORD` и `JWT_SECRET` в `.env`. Для существующего тома сохраните пароль, установленный при инициализации БД. Ключ JWT должен содержать 64 шестнадцатеричных символа. В PowerShell его можно сгенерировать командой `[Convert]::ToHexString([Security.Cryptography.RandomNumberGenerator]::GetBytes(32))`, в оболочке POSIX — `openssl rand -hex 32`. При занятом порте 8080 измените `APP_PORT`.
3. Проверьте конфигурацию и запустите контейнеры.

   ```sh
   docker compose config --quiet
   docker compose up --build --wait
   docker compose exec -T php php bin/migrate.php
   docker compose ps
   ```

4. Запросите проверку состояния. В Windows PowerShell используйте `curl.exe`.

   ```sh
   curl -i http://127.0.0.1:8080/health
   ```

Успех возвращает `200 OK` и `{"status":"ok"}`. При недоступности БД или PHP-FPM ожидается `503`. Для остановки используйте `docker compose down`.

Повторный запуск команды миграций пропускает уже применённые файлы. Схема и порядок применения описаны в [документации БД](docs/database.md).

## Документация и тесты

- [Технические требования](docs/requirements.md), [архитектура](docs/architecture.md) и [среда запуска](docs/infrastructure.md).
- [Операции API и примеры](docs/api.md), [OpenAPI 3.0.4](docs/openapi.yaml) и [алгоритмы](docs/implementation.md).
- [Запуск Pytest, валидация контракта и результаты проверок](docs/testing.md).
- Коллекция Postman запланирована на этап 3. Для ручных запросов доступны [примеры API](docs/api.md).
