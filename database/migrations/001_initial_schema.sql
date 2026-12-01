CREATE TABLE users (
    id integer GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    login varchar(32) NOT NULL UNIQUE CHECK (login ~ '^[a-z0-9_]{3,32}$'),
    password_hash varchar(255) NOT NULL,
    created_at timestamptz(3) NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE suggestions (
    id integer GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    author_id integer NOT NULL REFERENCES users (id) ON DELETE RESTRICT,
    title varchar(120) NOT NULL CHECK (char_length(title) > 0),
    description varchar(2000) NOT NULL CHECK (char_length(description) > 0),
    created_at timestamptz(3) NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE votes (
    suggestion_id integer NOT NULL REFERENCES suggestions (id) ON DELETE CASCADE,
    user_id integer NOT NULL REFERENCES users (id) ON DELETE CASCADE,
    PRIMARY KEY (suggestion_id, user_id)
);

CREATE INDEX suggestions_created_at_id_idx ON suggestions (created_at DESC, id DESC);
CREATE INDEX suggestions_author_id_idx ON suggestions (author_id);
CREATE INDEX votes_user_id_idx ON votes (user_id);
