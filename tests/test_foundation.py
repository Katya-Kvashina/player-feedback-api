import os

import pytest
import requests


@pytest.fixture(scope="module")
def api_base_url():
    return os.environ.get("API_BASE_URL", "http://127.0.0.1:8080").rstrip("/")


def test_health_confirms_database_connection(api_base_url):
    response = requests.get(f"{api_base_url}/health", timeout=5)

    assert response.status_code == 200
    assert response.headers["Content-Type"] == "application/json"
    assert response.headers["Cache-Control"] == "no-store"
    assert response.json() == {"status": "ok"}


def test_unknown_route_returns_json_error(api_base_url):
    response = requests.get(f"{api_base_url}/route-does-not-exist", timeout=5)

    assert response.status_code == 404
    assert response.headers["Content-Type"] == "application/json"
    assert response.json()["error"]["code"] == "route_not_found"


def test_unsupported_health_method_returns_allow_header(api_base_url):
    response = requests.post(f"{api_base_url}/health", timeout=5)

    assert response.status_code == 405
    assert response.headers["Content-Type"] == "application/json"
    assert response.headers["Allow"] == "GET"
    assert response.json()["error"]["code"] == "method_not_allowed"


def test_nginx_rejects_oversized_body(api_base_url):
    response = requests.post(
        f"{api_base_url}/health",
        data=b"x" * (16 * 1024 + 1),
        timeout=5,
    )

    assert response.status_code == 413
    assert response.headers["Content-Type"] == "application/json"
    assert response.json()["error"]["code"] == "body_too_large"
