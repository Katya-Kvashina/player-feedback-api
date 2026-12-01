# PostgreSQL и схема данных

На этапе 1 контейнер создаёт пустую прикладную БД из параметров окружения. PHP выполняет `SELECT 1` через PDO. Таблицы, ограничения и миграции ниже спроектированы для этапа 2.

| Таблица | Поля | Связи и ограничения |
| --- | --- | --- |
| `users` | `id integer GENERATED ALWAYS AS IDENTITY`, `login varchar(32)`, `password_hash varchar(255)`, `created_at timestamptz(3) DEFAULT CURRENT_TIMESTAMP` | PK `id`, UNIQUE `login`, проверка логина по `^[a-z0-9_]{3,32}$`. |
| `suggestions` | `id integer GENERATED ALWAYS AS IDENTITY`, `author_id integer`, `title varchar(120)`, `description varchar(2000)`, `created_at timestamptz(3) DEFAULT CURRENT_TIMESTAMP` | PK `id`, FK `author_id → users.id ON DELETE RESTRICT`, проверка непустого названия и описания. |
| `votes` | `suggestion_id integer`, `user_id integer` | Составной PK `(suggestion_id, user_id)`, FK на `suggestions.id` и `users.id` с `ON DELETE CASCADE`. |
| `schema_migrations` | `version text`, `applied_at timestamptz(3) DEFAULT CURRENT_TIMESTAMP` | PK `version`, одна строка на успешно применённую миграцию. |

Все поля имеют `NOT NULL`. Даты передаются в UTC с миллисекундами. Публичный объект предложения содержит сведения об авторе и число голосов, вычисляемое по таблице `votes`.

## Индексы

- PK и UNIQUE автоматически создают уникальные B-tree индексы. Первый столбец PK таблицы `votes` используется для поиска голосов предложения.
- Для списка по дате предназначен индекс `suggestions (created_at DESC, id DESC)`.
- Индексы `suggestions (author_id)` и `votes (user_id)` поддерживают проверки внешних ключей со стороны родительских таблиц.
- Популярность и рекомендации сортируются по вычисляемым значениям.

## Миграции и транзакции

На этапе 2 запланированы `database/migrations/001_initial_schema.sql` и команда `php bin/migrate.php` внутри контейнера PHP. Команда возьмёт транзакционную advisory-блокировку PostgreSQL, создаст таблицу учёта при первом вызове и применит SQL-файлы по порядку версий в одной транзакции. Ошибка откатит и DDL, и записи о применении. Повторный запуск пропустит зарегистрированные версии. Миграции выполняются отдельной командой при развёртывании.

Уникальный индекс логина разрешает гонку регистраций. Запись голоса использует `INSERT ... ON CONFLICT (suggestion_id, user_id) DO NOTHING`, отмена — `DELETE` по той же паре. Оба запроса опираются на проверку существования предложения и идентификатор из токена. Для выборок с отдельным запросом общего количества используется одна транзакция `REPEATABLE READ READ ONLY`, чтобы данные страницы и счётчик соответствовали одному снимку.
