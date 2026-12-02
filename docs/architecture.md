# Архитектура сервиса

Player Feedback API — автономное PHP-приложение с собственной PostgreSQL. Nginx принимает HTTP и передаёт запросы в PHP-FPM. Монолит приложения построен по MVC: контроллеры ведут сценарии API, модели выполняют операции с данными, `JsonResponse` представляет результат в HTTP и JSON.

## Компоненты

| Компонент | Ответственность |
| --- | --- |
| `public/index.php` | Подключение Composer, связывание компонентов, регистрация маршрутов и перевод ошибок в HTTP-ответы. |
| `App\Http\Request`, `Router`, `HttpError` | Разбор JSON и строки запроса, выбор обработчика, передача параметров пути и ожидаемых ошибок. |
| `App\Controller\HealthController` | Проверочный PDO-запрос к PostgreSQL. |
| `App\Controller\AuthController` | Регистрация, вход и текущий профиль. |
| `App\Controller\SuggestionController` | Создание, выдача, рекомендации, установка и отмена голоса. |
| `App\Auth\Authenticator` | Выпуск JWT, проверка токена и поиск его владельца. |
| `App\Model\Users`, `Suggestions`, `Votes` | Подготовленные SQL-запросы для пользователей, предложений и голосов. |
| `App\Database` | PDO-подключение из окружения и классификация ошибок доступности БД. |
| `App\Http\JsonResponse` | Статус, заголовки, JSON или пустое тело для `204`. |
| `App\MigrationRunner` | Применение SQL-миграций через `bin/migrate.php` при старте контейнера PHP, до запуска PHP-FPM. |

```text
player-feedback-api/
  compose.yaml
  compose.test.yaml
  composer.json
  composer.lock
  bin/migrate.php
  database/migrations/001_initial_schema.sql
  docker/
    nginx/default.conf
    php/Dockerfile
    php/app.ini
  public/index.php
  scripts/{start,test}.ps1
  src/
    Auth/Authenticator.php
    Controller/{AuthController,HealthController,SuggestionController}.php
    Http/{HttpError,JsonResponse,Request,Router}.php
    Model/{Suggestions,Users,Votes}.php
    Database.php
    MigrationRunner.php
  docs/
  tests/
    Dockerfile
    requirements.txt
    run-checks.sh
    conftest.py
    api_contract.py
    test_foundation.py
    test_mvp.py
  postman/PlayerFeedbackAPI.postman_collection.json
```

## Прохождение запроса

1. Nginx применяет лимит тела и через FastCGI передаёт метод, URI и заголовки в `/app/public/index.php`.
2. Точка входа создаёт `Request` через `fromGlobals()`. `Router::dispatch()` проверяет точные пути, затем шаблоны. Неизвестный путь даёт `404`, неподдерживаемый метод — `405` с `Allow`.
3. Контроллер применяет правила операции. В защищённой операции `Authenticator::requireUser()` проверяет токен и получает профиль. Модели получают проверенные параметры и используют одно лениво открываемое PDO-соединение на запрос.
4. `JsonResponse::send()` отправляет ответ. `HttpError` задаёт ожидаемую HTTP-ошибку. Точка входа переводит сбои PDO по SQLSTATE доступности в `503`, остальные неожиданные исключения в `500`. `GET /health` отдельно сообщает о недоступности БД кодом `database_unavailable`.

PHP 8.4.28 и PDO с `pdo_pgsql` работают в PHP-FPM, Nginx имеет версию 1.28.3, PostgreSQL — 17.12. Composer 2.10.3 загружает пространство имён `App\` из `src/` по PSR-4. JWT обрабатывает `firebase/php-jwt` 7.2.1, версия закреплена в `composer.lock`. [Контракт OpenAPI 3.0.4](openapi.yaml) описывает операции, [результаты проверок](testing.md) содержат сведения о тестовой среде.
