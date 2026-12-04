"""Settings: secrets from .env (never logged), everything else from config/*.yaml."""
from __future__ import annotations

import os
from dataclasses import dataclass, field
from functools import lru_cache
from pathlib import Path

import yaml

ROOT = Path(__file__).resolve().parent.parent
CONFIG_DIR = ROOT / "config"
DATA_DIR = Path(os.environ.get("DESK_DATA_DIR", ROOT / "data"))
LOG_DIR = Path(os.environ.get("DESK_LOG_DIR", ROOT / "logs"))

SECRET_KEYS = {"WP_APP_PASSWORD", "COINGECKO_API_KEY", "ANTHROPIC_API_KEY",
               "TELEGRAM_BOT_TOKEN", "SFTP_PASSWORD"}


def load_env(path: Path | None = None) -> dict[str, str]:
    """Parse a simple KEY=VALUE .env file. Process env wins over the file."""
    path = path or ROOT / ".env"
    values: dict[str, str] = {}
    if path.exists():
        for raw in path.read_text().splitlines():
            line = raw.strip()
            if not line or line.startswith("#") or "=" not in line:
                continue
            k, v = line.split("=", 1)
            v = v.strip()
            if len(v) >= 2 and v[0] == v[-1] and v[0] in "\"'":
                v = v[1:-1]
            values[k.strip()] = v
    # Process environment wins (also for keys not in the file, e.g. TELEGRAM_DRY_RUN=1).
    for k, v in os.environ.items():
        if k.isupper():
            values[k] = v
    return values


def load_yaml(name: str) -> dict:
    with open(CONFIG_DIR / name) as f:
        return yaml.safe_load(f) or {}


@dataclass(frozen=True)
class Chain:
    slug: str
    name: str
    coingecko_category: str
    coingecko_network: str
    native_coin_id: str
    enabled: bool
    coingecko_platform: str = ""
    rpc_url: str | None = None


@dataclass(frozen=True)
class Settings:
    env: dict[str, str] = field(repr=False)
    desk: dict
    chains: tuple[Chain, ...]

    def secret(self, key: str) -> str:
        return self.env.get(key, "")

    def get(self, key: str, default: str = "") -> str:
        return self.env.get(key, default) or default

    @property
    def enabled_chains(self) -> tuple[Chain, ...]:
        return tuple(c for c in self.chains if c.enabled)

    def chain(self, slug: str) -> Chain:
        for c in self.chains:
            if c.slug == slug:
                return c
        raise KeyError(slug)


@lru_cache(maxsize=1)
def get_settings() -> Settings:
    chains = tuple(Chain(**c) for c in load_yaml("chains.yaml")["chains"])
    return Settings(env=load_env(), desk=load_yaml("desk.yaml"), chains=chains)
