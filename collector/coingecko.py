"""CoinGecko client (Demo plan, or the hackathon paid key until it ends) with a hard call-budget guard.

- Header auth `x-cg-demo-api-key` (verified 2026-12-04: /ping → 200 with header, 401 without).
- Every request (including retries) is logged in api_calls and counts toward the budget.
- Above `critical_only_above_pct` of the daily or monthly budget, only critical calls run.
- At 100% nothing runs. Ed is alerted once at each threshold in `alert_at_pct`.
- The key is never logged: only the endpoint path is stored.
"""
from __future__ import annotations

import time
from dataclasses import dataclass
from datetime import datetime

import httpx

from common.db import alert_once, iso, utcnow

PROVIDER = "coingecko"


class BudgetExceeded(RuntimeError):
    pass


class CoinGeckoError(RuntimeError):
    def __init__(self, status: int | None, msg: str):
        super().__init__(f"CoinGecko {status}: {msg}")
        self.status = status


@dataclass
class Usage:
    day: int
    month: int
    daily_budget: int
    monthly_budget: int

    @property
    def day_pct(self) -> float:
        return 100.0 * self.day / self.daily_budget

    @property
    def month_pct(self) -> float:
        return 100.0 * self.month / self.monthly_budget

    @property
    def worst_pct(self) -> float:
        return max(self.day_pct, self.month_pct)


def usage(conn, cfg: dict, now: datetime | None = None) -> Usage:
    now = now or utcnow()
    day_start = iso(now.replace(hour=0, minute=0, second=0, microsecond=0))
    month_start = iso(now.replace(day=1, hour=0, minute=0, second=0, microsecond=0))
    q = "SELECT COUNT(*) FROM api_calls WHERE provider=? AND counted=1 AND called_at>=?"
    day = conn.execute(q, (PROVIDER, day_start)).fetchone()[0]
    month = conn.execute(q, (PROVIDER, month_start)).fetchone()[0]
    return Usage(day, month, int(cfg["daily_call_budget"]), int(cfg["monthly_call_budget"]))


def check_budget(conn, cfg: dict, *, critical: bool, notify=None, now: datetime | None = None) -> Usage:
    """Raise BudgetExceeded if this call may not run. Sends threshold alerts once."""
    now = now or utcnow()
    u = usage(conn, cfg, now)
    for pct in sorted(cfg.get("alert_at_pct", [90, 100])):
        for scope, value, period in (("daily", u.day_pct, now.strftime("%Y-%m-%d")),
                                     ("monthly", u.month_pct, now.strftime("%Y-%m"))):
            if value >= pct and notify and alert_once(conn, f"cg_budget:{scope}:{pct}:{period}"):
                used = u.day if scope == "daily" else u.month
                cap = u.daily_budget if scope == "daily" else u.monthly_budget
                notify(f"⚠️ CoinGecko {scope} call budget at {value:.0f}% ({used}/{cap}). "
                       + ("Nothing more will be fetched until it resets; pages show the last good data."
                          if pct >= 100 else "Only critical data jobs will run now."))
    if u.worst_pct >= 100:
        raise BudgetExceeded(f"CoinGecko budget used up (day {u.day}/{u.daily_budget}, month {u.month}/{u.monthly_budget})")
    if u.worst_pct >= float(cfg["critical_only_above_pct"]) and not critical:
        raise BudgetExceeded(f"CoinGecko budget above {cfg['critical_only_above_pct']}%: non-critical call skipped")
    return u


DEMO_HEADER = "x-cg-demo-api-key"
PRO_HEADER = "x-cg-pro-api-key"


class CoinGeckoClient:
    def __init__(self, conn, cfg: dict, api_key: str, *, notify=None, transport: httpx.BaseTransport | None = None,
                 max_attempts: int = 3, backoff_s: float = 2.0, header: str = DEMO_HEADER,
                 fallback: tuple[dict, str] | None = None):
        if not api_key:
            raise ValueError("COINGECKO_API_KEY is empty")
        self.conn, self.notify = conn, notify
        self.max_attempts, self.backoff_s = max_attempts, backoff_s
        self.transport = transport
        self.fallback = fallback          # (demo cfg, demo key): used if the paid key is refused
        self._connect(cfg, api_key, header)

    def _connect(self, cfg: dict, api_key: str, header: str):
        self.cfg, self.plan = cfg, "pro" if header == PRO_HEADER else "demo"
        self.http = httpx.Client(base_url=cfg["base_url"], timeout=30, transport=self.transport,
                                 headers={header: api_key, "accept": "application/json",
                                          "user-agent": "blockdesk-desk/0.1"})

    def _fall_back(self) -> bool:
        """Paid key refused (expired or revoked): switch to the free Demo key for the rest of this run."""
        if not self.fallback:
            return False
        cfg, key = self.fallback
        self.fallback = None
        self._connect(cfg, key, DEMO_HEADER)
        if self.notify and alert_once(self.conn, f"cg_pro_refused:{utcnow():%Y-%m-%d}"):
            self.notify("⚠️ CoinGecko paid key was refused. The Desk switched back to the free Demo key.")
        return True

    def _log(self, endpoint: str, status: int | None, ms: int, critical: bool, error: str | None = None):
        self.conn.execute(
            "INSERT INTO api_calls(provider, endpoint, status, duration_ms, counted, critical, error, called_at) "
            "VALUES (?,?,?,?,1,?,?,?)",
            (PROVIDER, endpoint, status, ms, int(critical), error, iso(utcnow())))
        self.conn.commit()

    def get(self, path: str, params: dict | None = None, *, critical: bool = False):
        last: Exception | None = None
        for attempt in range(1, self.max_attempts + 1):
            check_budget(self.conn, self.cfg, critical=critical, notify=self.notify)
            t0 = time.monotonic()
            try:
                r = self.http.get(path, params=params)
            except httpx.HTTPError as e:
                self._log(path, None, int((time.monotonic() - t0) * 1000), critical, type(e).__name__)
                last = CoinGeckoError(None, type(e).__name__)
            else:
                self._log(path, r.status_code, int((time.monotonic() - t0) * 1000), critical,
                          None if r.is_success else r.text[:200])
                if r.is_success:
                    return r.json()
                last = CoinGeckoError(r.status_code, r.text[:200])
                if r.status_code in (401, 403) and self._fall_back():
                    return self.get(path, params, critical=critical)
                if r.status_code not in (429, 500, 502, 503, 504):
                    raise last          # 401/404 etc: retrying won't help
            if attempt < self.max_attempts:
                time.sleep(self.backoff_s * attempt)
        raise last  # type: ignore[misc]

    # --- endpoints used by The Desk (all verified on Demo 2026-12-04) ---
    def markets(self, category: str, per_page: int = 100):
        return self.get("/coins/markets", {"vs_currency": "usd", "category": category, "per_page": per_page,
                                           "page": 1, "price_change_percentage": "24h"}, critical=True)

    def categories(self):
        return self.get("/coins/categories")

    def market_chart(self, coin_id: str, days: int = 7):
        return self.get(f"/coins/{coin_id}/market_chart", {"vs_currency": "usd", "days": days})

    def trending_pools(self, network: str):
        return self.get(f"/onchain/networks/{network}/trending_pools")

    def new_pools(self, network: str):
        return self.get(f"/onchain/networks/{network}/new_pools")

    def coins_list_with_platforms(self):
        return self.get("/coins/list", {"include_platform": "true"})

    def category_ids(self, category: str) -> list[str]:
        rows = self.get("/coins/markets", {"vs_currency": "usd", "category": category, "per_page": 250, "page": 1})
        return [r["id"] for r in rows]

    def exchange_rates(self):
        return self.get("/exchange_rates")

    # --- market insight (verified on Demo 2026-12-07) ---
    def global_data(self):
        return self.get("/global")["data"]

    def derivatives(self):
        return self.get("/derivatives")

    def search_trending(self):
        return self.get("/search/trending")

    def pools_multi(self, network: str, addresses: list[str]):
        """Up to 30 pools per call."""
        return self.get(f"/onchain/networks/{network}/pools/multi/{','.join(addresses[:30])}")

    # --- holder data (verified 2026-12-07: info works on Demo; holders_chart needs the paid key) ---
    def token_info(self, network: str, address: str):
        return self.get(f"/onchain/networks/{network}/tokens/{address}/info")

    def holders_chart(self, network: str, address: str, days: int = 7):
        return self.get(f"/onchain/networks/{network}/tokens/{address}/holders_chart", {"days": days})


def make_client(conn, desk_cfg: dict, settings, *, notify=None, today=None) -> CoinGeckoClient:
    """Use the hackathon paid key (COINGECKO_PRO_KEY) until its end date, with the Demo key as fallback."""
    demo_cfg, demo_key = desk_cfg["coingecko"], settings.secret("COINGECKO_API_KEY")
    pro_cfg, pro_key = desk_cfg.get("coingecko_pro"), settings.secret("COINGECKO_PRO_KEY")
    today = today or utcnow().date()
    if pro_cfg and pro_key and today.isoformat() <= str(pro_cfg["until"]):
        return CoinGeckoClient(conn, pro_cfg, pro_key, notify=notify, header=PRO_HEADER,
                               fallback=(demo_cfg, demo_key) if demo_key else None)
    return CoinGeckoClient(conn, demo_cfg, demo_key, notify=notify)
