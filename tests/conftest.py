import copy

import pytest

from common.db import connect
from common.settings import Chain, load_yaml


@pytest.fixture
def conn(tmp_path):
    c = connect(tmp_path / "test.db")
    yield c
    c.close()


@pytest.fixture
def cfg():
    return copy.deepcopy(load_yaml("desk.yaml"))


@pytest.fixture
def solana():
    return Chain(slug="solana", name="Solana", coingecko_category="solana-ecosystem",
                 coingecko_network="solana", native_coin_id="solana", enabled=True, coingecko_platform="solana",
                 rpc_url="https://rpc.example")


@pytest.fixture(autouse=True)
def _no_real_telegram(monkeypatch):
    monkeypatch.setenv("TELEGRAM_DRY_RUN", "1")
