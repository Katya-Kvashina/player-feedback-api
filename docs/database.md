# PostgreSQL и схема данных

Контейнер PostgreSQL создаёт прикладную БД из параметров окружения. Миграция `database/migrations/001_initial_schema.sql` создаёт таблицы и индексы.

| Таблица | Поля | Связи и ограничения |
| --- | --- | --- |
| `users` | `id integer GENERATED ALWAYS AS IDENTITY`, `login varchar(32)`, `password_hash varchar(255)`, `created_at timestamptz(3) DEFAULT CURRENT_TIMESTAMP` | PK `id`, UNIQUE `login`, проверка логина по `^[a-z0-9_]{3,32}$`. |
| `suggestions` | `id integer GENERATED ALWAYS AS IDENTITY`, `author_id integer`, `title varchar(120)`, `description varchar(2000)`, `created_at timestamptz(3) DEFAULT CURRENT_TIMESTAMP` | PK `id`, FK `author_id → users.id ON DELETE RESTRICT`, проверка непустого названия и описания. |
| `votes` | `suggestion_id integer`, `user_id integer` | Составной PK `(suggestion_id, user_id)`, FK на `suggestions.id` и `users.id` с `ON DELETE CASCADE`. |
| `schema_migrations` | `version text`, `applied_at timestamptz(3) DEFAULT CURRENT_TIMESTAMP` | PK `version`, одна строка на успешно применённую миграцию. |

Все поля имеют `NOT NULL`. Даты передаются в UTC с миллисекундами. Публичный объект предложения содержит сведения об авторе и число голосов, вычисляемое по таблице `votes`.

## Индексы

- PK и UNIQUE автоматически создают уникальные B-tree индексы. Первый столбец PK таблицы `votes` используется для поиска голосов предложения.
- Миграция создаёт индекс `suggestions (created_at DESC, id DESC)` для списка по дате.
- Индексы `suggestions (author_id)` и `votes (user_id)` поддерживают проверки внешних ключей со стороны родительских таблиц.
- Популярность и рекомендации сортируются по вычисляемым значениям.

## Миграции и транзакции

`php bin/migrate.php` вызывает `App\MigrationRunner::apply()`. Команда берёт транзакционную advisory-блокировку PostgreSQL, создаёт таблицу учёта при первом вызове и применяет SQL-файлы в порядке имён в одной транзакции. Ошибка откатывает DDL и записи о применении. Повторный запуск пропускает зарегистрированные имена файлов. Compose запускает команду при старте контейнера PHP до запуска PHP-FPM.

Уникальный индекс логина разрешает гонку регистраций через `ON CONFLICT (login) DO NOTHING`. Запись голоса использует `INSERT ... ON CONFLICT (suggestion_id, user_id) DO NOTHING`, отмена — `DELETE` по той же паре. `Votes::change()` в одном SQL-операторе проверяет существование предложения с `FOR KEY SHARE`, изменяет голос владельца токена и возвращает признак существования предложения. `Suggestions::paginate()` читает страницу и общее количество в одной транзакции `REPEATABLE READ READ ONLY`.
