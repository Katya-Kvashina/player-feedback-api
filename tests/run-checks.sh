#!/bin/sh

pytest_status=0
openapi_status=0
python -m pytest -q || pytest_status=$?
python -m openapi_spec_validator openapi.yaml || openapi_status=$?

if [ "$pytest_status" -ne 0 ] || [ "$openapi_status" -ne 0 ]; then
    printf 'Checks failed (pytest=%s, OpenAPI=%s).\n' "$pytest_status" "$openapi_status" >&2
    exit 1
fi

echo 'API tests and OpenAPI validation passed.'
