import os

import pytest


@pytest.fixture(scope="session")
def api_base_url():
    return os.environ["API_BASE_URL"].rstrip("/")
