"""Targeted MVP checks for the separate pf-api-mvp-check Compose project."""

import base64
from concurrent.futures import ThreadPoolExecutor
import hashlib
import hmac
import json
import os
import re
import subprocess
import time
from uuid import uuid4

import pytest
import requests


PROJECT = os.environ.get("MVP_TEST_PROJECT", "pf-api-mvp-check")
if re.fullmatch(r"pf-api-mvp-check(?:-[a-z0-9]+)*", PROJECT) is None:
    raise ValueError("Use a dedicated pf-api-mvp-check Compose project or a suffixed variant")

COMPOSE = ["docker", "compose", "--env-file", ".env.mvp-check", "-p", PROJECT]
AS_OF = "2026-12-01T12:00:00.000Z"


def sql(statement):
    command = 'psql -X -qAt -v ON_ERROR_STOP=1 -U "$POSTGRES_USER" -d "$POSTGRES_DB"'
    return subprocess.run(
        [*COMPOSE, "exec", "-T", "db", "sh", "-ec", command],
        input=statement,
        text=True,
        check=True,
        capture_output=True,
    ).stdout.strip()


@pytest.fixture(scope="module")
def api_url():
    endpoint = subprocess.run(
        [*COMPOSE, "port", "nginx", "80"], text=True, capture_output=True, check=True
    ).stdout.strip()
    assert endpoint.startswith("127.0.0.1:")
    assert sql("SELECT count(*) FROM suggestions;") == "0", "Use an isolated database without suggestions"
    return f"http://{endpoint}/api/v1"


@pytest.fixture
def prefix(api_url):
    value = f"mvp_{uuid4().hex[:12]}_"
    try:
        yield value
    finally:
        # Delete only records owned by accounts created by this test.
        condition = f"left(login, {len(value)}) = '{value}'"
        sql(
            "BEGIN; "
            f"DELETE FROM suggestions WHERE author_id IN (SELECT id FROM users WHERE {condition}); "
            f"DELETE FROM users WHERE {condition}; "
            "COMMIT;"
        )


def call(method, url, status, **kwargs):
    response = requests.request(method, url, timeout=8, **kwargs)
    assert response.status_code == status, (method, response.url, response.status_code)
    return response


def account(api_url, login):
    credentials = {"login": login, "password": uuid4().hex}
    user = call("POST", f"{api_url}/auth/register", 201, json=credentials).json()
    token = call("POST", f"{api_url}/auth/login", 200, json=credentials).json()
    assert token["token_type"] == "Bearer"
    assert token["expires_in"] == 3600
    return user, credentials, {"Authorization": f"Bearer {token['access_token']}"}


def create_suggestion(api_url, headers, title):
    response = call(
        "POST",
        f"{api_url}/suggestions",
        201,
        headers=headers,
        json={"title": title, "description": "Test description"},
    )
    suggestion = response.json()
    assert response.headers["Location"] == f"/api/v1/suggestions/{suggestion['id']}"
    return suggestion


def expired_token(user_id):
    key = subprocess.run(
        [*COMPOSE, "exec", "-T", "php", "printenv", "JWT_SECRET"],
        text=True,
        capture_output=True,
        check=True,
    ).stdout.strip()

    def encode(data):
        return base64.urlsafe_b64encode(data).rstrip(b"=")

    expires_at = int(time.time()) - 60
    claims = {"iss": "player-feedback-api", "sub": str(user_id), "iat": expires_at - 3600, "exp": expires_at}
    message = encode(b'{"alg":"HS256","typ":"JWT"}') + b"." + encode(json.dumps(claims).encode())
    signature = hmac.new(bytes.fromhex(key), message, hashlib.sha256).digest()
    return (message + b"." + encode(signature)).decode()


def test_registration_login_and_token_checks(api_url, prefix):
    user, credentials, headers = account(api_url, (prefix + "player").upper())
    assert user == {"id": user["id"], "login": prefix + "player"}
    call("POST", f"{api_url}/auth/register", 409, json=credentials)
    call("POST", f"{api_url}/auth/login", 401, json={**credentials, "password": "incorrect-password"})
    assert call("GET", f"{api_url}/users/me", 200, headers=headers).json() == user
    response = call("GET", f"{api_url}/users/me", 401)
    assert response.headers["WWW-Authenticate"] == "Bearer"

    value, signature = headers["Authorization"].rsplit(".", 1)
    tampered = ("B" if signature[0] == "A" else "A") + signature[1:]
    call("GET", f"{api_url}/users/me", 401, headers={"Authorization": f"{value}.{tampered}"})
    call(
        "GET", f"{api_url}/users/me", 401,
        headers={"Authorization": f"Bearer {expired_token(user['id'])}"},
    )


def test_input_validation_and_protected_operations(api_url, prefix):
    _, _, headers = account(api_url, prefix + "player")
    register = f"{api_url}/auth/register"
    suggestions = f"{api_url}/suggestions"
    call("POST", register, 415, data="{}")
    call("POST", register, 400, data="{", headers={"Content-Type": "application/json"})
    call("POST", register, 422, json={"login": "bad login", "password": "long-enough-password"})
    call("POST", register, 422, json={"login": prefix + "nul", "password": "long-enough\0-password"})
    valid = {"title": "Feature", "description": "Description"}
    call("POST", suggestions, 401, json=valid)
    call("POST", suggestions, 422, headers=headers, json={**valid, "author_id": 1})
    call("POST", suggestions, 422, headers=headers, json={**valid, "title": "\u2003"})
    created = create_suggestion(api_url, headers, "\u00a0Пример\u2003")
    assert created["title"] == "Пример"
    call("GET", f"{suggestions}/0", 422)
    call("GET", f"{suggestions}/2147483647", 404)
    call("PUT", f"{suggestions}/{created['id']}/vote", 401)
    call("PUT", f"{suggestions}/2147483647/vote", 404, headers=headers)
    call("DELETE", f"{suggestions}/2147483647/vote", 404, headers=headers)
    for query in ("limit=101", "page=0", "page=1&page=2", "sort=unsupported"):
        call("GET", f"{suggestions}?{query}", 422)


def test_concurrent_votes_and_cancellation(api_url, prefix):
    author, _, author_headers = account(api_url, prefix + "author")
    _, _, player_headers = account(api_url, prefix + "voter")
    suggestion = create_suggestion(api_url, author_headers, "Concurrent votes")
    assert suggestion["author"] == author and suggestion["votes_count"] == 0
    detail = f"{api_url}/suggestions/{suggestion['id']}"
    vote = f"{detail}/vote"

    def add_duplicate(_):
        response = call("PUT", vote, 204, headers=player_headers)
        assert response.content == b""

    with ThreadPoolExecutor(max_workers=6) as workers:
        list(workers.map(add_duplicate, range(8)))
    assert call("GET", detail, 200).json()["votes_count"] == 1
    call("PUT", vote, 204, headers=author_headers)
    assert call("GET", detail, 200).json()["votes_count"] == 2
    for _ in range(2):
        assert call("DELETE", vote, 204, headers=player_headers).content == b""
    assert call("GET", detail, 200).json()["votes_count"] == 1


def test_recommendations_differ_from_newest_and_popular(api_url, prefix):
    path = f"{api_url}/suggestions"
    recommendations = f"{path}/recommendations"
    assert call("GET", recommendations, 200, params={"as_of": AS_OF}).json() == {
        "items": [], "meta": {"page": 1, "limit": 20, "total": 0, "as_of": AS_OF}
    }

    author, _, headers = account(api_url, prefix + "author")
    data = {
        "new": ("2026-12-01", 0),
        "supported": ("2026-11-29", 8),
        "older": ("2026-10-27", 30),
        "lower": ("2026-11-29", 4),
        "week": ("2026-11-24", 8),
        "tie": ("2026-11-29", 8),
    }
    ids = {name: create_suggestion(api_url, headers, name)["id"] for name in data}
    sql(
        "INSERT INTO users (login, password_hash) "
        f"SELECT '{prefix}fixture_' || i, 'fixture' FROM generate_series(1, 30) i;"
    )
    for name, (created, votes) in data.items():
        sql(
            f"UPDATE suggestions SET created_at = '{created}T12:00:00.000Z' WHERE id = {ids[name]};"
            "INSERT INTO votes (suggestion_id, user_id) "
            f"SELECT {ids[name]}, id FROM users WHERE left(login, {len(prefix) + 8}) = '{prefix}fixture_' "
            f"ORDER BY id LIMIT {votes};"
        )

    result = call("GET", recommendations, 200, params={"as_of": AS_OF}).json()
    assert [item["title"] for item in result["items"]] == ["tie", "supported", "older", "week", "lower", "new"]
    assert [item["score"] for item in result["items"]] == [7, 7, 5.166667, 4.5, 3.888889, 1]
    assert all(item["author"] == author for item in result["items"])
    assert call("GET", path, 200).json()["items"][0]["title"] == "new"
    assert call("GET", path, 200, params={"sort": "popular"}).json()["items"][0]["title"] == "older"
    page = call("GET", recommendations, 200, params={"as_of": AS_OF, "page": 2, "limit": 2}).json()
    assert page["items"] == result["items"][2:4]
    assert page["meta"] == {"page": 2, "limit": 2, "total": 6, "as_of": AS_OF}
    assert call("GET", path, 200, params={"page": 7, "limit": 1}).json()["items"] == []
    assert call("GET", recommendations, 200).json()["meta"]["as_of"].endswith("Z")
    call("GET", recommendations, 422, params={"as_of": "2026-02-29T12:00:00.000Z"})
    call("GET", recommendations, 422, params={"as_of": "9999-12-31T12:00:00.000Z"})
