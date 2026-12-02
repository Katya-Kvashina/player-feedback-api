"""Validate selected real HTTP responses using the mounted OpenAPI contract."""

from pathlib import Path
import re
from urllib.parse import urlsplit

from openapi_schema_validator import OAS30Validator
import yaml


SPEC = yaml.safe_load(Path(__file__).with_name("openapi.yaml").read_text(encoding="utf-8"))


def definition(value):
    if "$ref" not in value:
        return value

    keys = value["$ref"].removeprefix("#/").split("/")
    target = SPEC
    for key in keys:
        target = target[key]
    return target


def assert_response(method, response):
    path = urlsplit(response.url).path
    paths = SPEC["paths"]
    if path not in paths:
        path = re.sub(r"^(/api/v1/suggestions)/[^/]+(/vote)?$", r"\1/{id}\2", path)

    operation = paths[path][method.lower()]
    expected = definition(operation["responses"][str(response.status_code)])
    for header, description in expected.get("headers", {}).items():
        assert header in response.headers, f"Missing contract header {header}"
        OAS30Validator(description["schema"]).validate(response.headers[header])

    if not expected.get("content"):
        assert response.content == b""
        return

    assert response.headers["Content-Type"].split(";", 1)[0] == "application/json"
    schema = expected["content"]["application/json"]["schema"]
    # Keep the components at the validation root so local schema references resolve.
    validator = OAS30Validator(
        {"components": SPEC["components"], **schema},
        format_checker=OAS30Validator.FORMAT_CHECKER,
    )
    validator.validate(response.json())
