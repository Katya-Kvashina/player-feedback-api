"""HTTP integration tests for MVP behavior in the isolated Compose project."""

import base64
from concurrent.futures import ThreadPoolExecutor
import hashlib
import hmac
import json
import os
import subprocess
import time
from uuid import uuid4

import pytest
import requests

from api_contract import assert_response


AS_OF = "2026-12-01T12:00:00.000Z"


def sql(statement):
    result = subprocess.run(
        ["psql", "-X", "-qAt", "-v", "ON_ERROR_STOP=1"],
        input=statement,
        text=True,
        capture_output=True,
        timeout=10,
    )
    if result.returncode != 0:
        pytest.fail(f"Test database query failed: {result.stderr.strip()}")
    return result.stdout.strip()


@pytest.fixture(scope="module")
def api_url(api_base_url):
    assert sql("SELECT count(*) FROM suggestions;") == "0", "Use an isolated database without suggestions"
    return f"{api_base_url}/api/v1"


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
    assert_response(method, response)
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
    key = bytes.fromhex(os.environ["JWT_SECRET"])

    def encode(data):
        return base64.urlsafe_b64encode(data).rstrip(b"=")

    expires_at = int(time.time()) - 60
    claims = {"iss": "player-feedback-api", "sub": str(user_id), "iat": expires_at - 3600, "exp": expires_at}
    message = encode(b'{"alg":"HS256","typ":"JWT"}') + b"." + encode(json.dumps(claims).encode())
    signature = hmac.new(key, message, hashlib.sha256).digest()
    return (message + b"." + encode(signature)).decode()


def test_registration_normalizes_login_and_rejects_duplicate(api_url, prefix):
    user, credentials, headers = account(api_url, (prefix + "player").upper())
    assert user == {"id": user["id"], "login": prefix + "player"}
    assert call("GET", f"{api_url}/users/me", 200, headers=headers).json() == user
    duplicate = call("POST", f"{api_url}/auth/register", 409, json={**credentials, "login": user["login"]})
    assert duplicate.json()["error"]["code"] == "login_taken"
    assert sql(f"SELECT count(*) FROM users WHERE login = '{user['login']}';") == "1"


def test_login_does_not_distinguish_missing_account_and_wrong_password(api_url, prefix):
    _, credentials, _ = account(api_url, prefix + "player")
    url = f"{api_url}/auth/login"
    wrong = call("POST", url, 401, json={**credentials, "password": "incorrect-password"})
    missing = call("POST", url, 401, json={**credentials, "login": prefix + "missing"})
    assert wrong.json() == missing.json()
    assert wrong.json()["error"]["code"] == "invalid_credentials"


def test_profile_rejects_missing_modified_and_expired_token(api_url, prefix):
    user, _, headers = account(api_url, prefix + "player")
    response = call("GET", f"{api_url}/users/me", 401)
    assert response.headers["WWW-Authenticate"] == "Bearer"

    value, signature = headers["Authorization"].rsplit(".", 1)
    tampered = ("B" if signature[0] == "A" else "A") + signature[1:]
    call("GET", f"{api_url}/users/me", 401, headers={"Authorization": f"{value}.{tampered}"})
    call(
        "GET", f"{api_url}/users/me", 401,
        headers={"Authorization": f"Bearer {expired_token(user['id'])}"},
    )


def test_json_and_registration_validation(api_url, prefix):
    register = f"{api_url}/auth/register"
    call("POST", register, 415, data="{}")
    call("POST", register, 400, data="{", headers={"Content-Type": "application/json"})
    call("POST", register, 422, json={"login": "bad login", "password": "long-enough-password"})
    call("POST", register, 422, json={"login": prefix + "nul", "password": "long-enough\0-password"})
    call("POST", register, 422, json={"login": prefix + "short", "password": "short"})
    call("POST", register, 422, json={"login": prefix + "long", "password": "я" * 37})
    call("POST", register, 422, json={"login": prefix + "missing"})
    call("POST", register, 413, data="a" * (16 * 1024 + 1), headers={"Content-Type": "application/json"})


def test_suggestion_creation_public_read_and_protection(api_url, prefix):
    author, _, headers = account(api_url, prefix + "player")
    suggestions = f"{api_url}/suggestions"
    valid = {"title": "Feature", "description": "Description"}
    call("POST", suggestions, 401, json=valid)
    call("POST", suggestions, 422, headers=headers, json={**valid, "author_id": 1})
    call("POST", suggestions, 422, headers=headers, json={**valid, "title": "\u2003"})
    call("POST", suggestions, 422, headers=headers, json={**valid, "title": "x" * 121})
    call("POST", suggestions, 422, headers=headers, json={**valid, "description": "x" * 2001})
    created = create_suggestion(api_url, headers, "\u00a0Пример\u2003")
    assert created["title"] == "Пример"
    assert created["author"] == author
    assert created["votes_count"] == 0
    assert call("GET", f"{suggestions}/{created['id']}", 200).json() == created
    call("GET", f"{suggestions}/0", 422)
    call("GET", f"{suggestions}/2147483647", 404)
    call("PUT", f"{suggestions}/{created['id']}/vote", 401)
    call("DELETE", f"{suggestions}/{created['id']}/vote", 401)
    call("PUT", f"{suggestions}/2147483647/vote", 404, headers=headers)
    call("DELETE", f"{suggestions}/2147483647/vote", 404, headers=headers)


def test_list_pagination_limits_ties_and_empty_pages(api_url, prefix):
    path = f"{api_url}/suggestions"
    assert call("GET", path, 200).json() == {"items": [], "meta": {"page": 1, "limit": 20, "total": 0}}
    _, _, headers = account(api_url, prefix + "list")
    first = create_suggestion(api_url, headers, "First")
    second = create_suggestion(api_url, headers, "Second")
    sql(f"UPDATE suggestions SET created_at = '{AS_OF}' WHERE id IN ({first['id']}, {second['id']});")
    for sort in ("newest", "popular"):
        options = {"sort": sort, "limit": 1}
        a = call("GET", path, 200, params={**options, "page": 1}).json()
        b = call("GET", path, 200, params={**options, "page": 2}).json()
        assert [item["id"] for item in a["items"] + b["items"]] == [second["id"], first["id"]]
        assert a["meta"] == {"page": 1, "limit": 1, "total": 2}
        assert b["meta"] == {"page": 2, "limit": 1, "total": 2}
    empty = call("GET", path, 200, params={"limit": 100, "page": 100000}).json()
    assert empty == {"items": [], "meta": {"page": 100000, "limit": 100, "total": 2}}
    for query in ("limit=101", "page=0", "page=100001", "page=1&page=2", "sort=unsupported", "extra=1"):
        call("GET", f"{path}?{query}", 422)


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
    call("GET", recommendations, 422, params={"as_of": "2026-12-01T12:00:00Z"})
    oversized = call("GET", recommendations, 413, data=b"x" * (16 * 1024 + 1))
    assert oversized.json()["error"]["code"] == "body_too_large"

    vote = f"{path}/{ids['supported']}/vote"
    call("PUT", vote, 204, headers=headers)
    updated = call("GET", recommendations, 200, params={"as_of": AS_OF}).json()
    assert updated["items"][0]["id"] == ids["supported"]
    assert updated["items"][0]["votes_count"] == 9
    assert updated["items"][0]["score"] == 7.777778
    call("DELETE", vote, 204, headers=headers)
    assert call("GET", recommendations, 200, params={"as_of": AS_OF}).json() == result
