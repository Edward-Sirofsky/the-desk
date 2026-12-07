from datetime import datetime, timezone

import httpx
import pytest
import respx

from collector.coingecko import BudgetExceeded, CoinGeckoClient, CoinGeckoError, check_budget, usage
from common.db import iso

BASE = "https://api.coingecko.com/api/v3"


def _fill(conn, n, when):
    for _ in range(n):
        conn.execute("INSERT INTO api_calls(provider, endpoint, status, duration_ms, counted, critical, called_at) "
                     "VALUES ('coingecko','/x',200,1,1,0,?)", (iso(when),))
    conn.commit()


def test_usage_counts_day_and_month(conn, cfg):
    now = datetime(2026, 12, 4, 12, tzinfo=timezone.utc)
    _fill(conn, 3, datetime(2026, 12, 4, 1, tzinfo=timezone.utc))   # today
    _fill(conn, 5, datetime(2026, 12, 2, 1, tzinfo=timezone.utc))   # this month
    _fill(conn, 7, datetime(2026, 11, 30, 1, tzinfo=timezone.utc))  # last month
    u = usage(conn, cfg["coingecko"], now)
    assert (u.day, u.month) == (3, 8)


def test_non_critical_blocked_above_90pct_but_critical_allowed(conn, cfg):
    now = datetime(2026, 12, 4, 12, tzinfo=timezone.utc)
    _fill(conn, 253, now)  # 253/280 = 90.4 %
    sent = []
    with pytest.raises(BudgetExceeded):
        check_budget(conn, cfg["coingecko"], critical=False, notify=sent.append, now=now)
    check_budget(conn, cfg["coingecko"], critical=True, notify=sent.append, now=now)
    assert len(sent) == 1 and "90%" in sent[0]  # alerted once, not twice


def test_everything_blocked_at_100pct(conn, cfg):
    now = datetime(2026, 12, 4, 12, tzinfo=timezone.utc)
    _fill(conn, 280, now)
    sent = []
    with pytest.raises(BudgetExceeded):
        check_budget(conn, cfg["coingecko"], critical=True, notify=sent.append, now=now)
    assert any("100%" in s for s in sent)


def test_monthly_cap_applies(conn, cfg):
    now = datetime(2026, 12, 20, 12, tzinfo=timezone.utc)
    _fill(conn, 9000, datetime(2026, 12, 3, tzinfo=timezone.utc))
    with pytest.raises(BudgetExceeded):
        check_budget(conn, cfg["coingecko"], critical=True, now=now)


@respx.mock
def test_client_sends_demo_header_and_logs_path_only(conn, cfg):
    route = respx.get(f"{BASE}/ping").mock(return_value=httpx.Response(200, json={"gecko_says": "ok"}))
    cg = CoinGeckoClient(conn, cfg["coingecko"], "CG-testkey123456789")
    assert cg.get("/ping") == {"gecko_says": "ok"}
    assert route.calls[0].request.headers["x-cg-demo-api-key"] == "CG-testkey123456789"
    row = conn.execute("SELECT endpoint, status FROM api_calls").fetchone()
    assert (row["endpoint"], row["status"]) == ("/ping", 200)
    dump = "\n".join(str(tuple(r)) for r in conn.execute("SELECT * FROM api_calls"))
    assert "testkey" not in dump


@respx.mock
def test_client_retries_429_and_counts_each_attempt(conn, cfg):
    respx.get(f"{BASE}/ping").mock(side_effect=[httpx.Response(429), httpx.Response(200, json={"ok": 1})])
    cg = CoinGeckoClient(conn, cfg["coingecko"], "CG-k", backoff_s=0)
    assert cg.get("/ping") == {"ok": 1}
    assert conn.execute("SELECT COUNT(*) FROM api_calls").fetchone()[0] == 2


@respx.mock
def test_client_does_not_retry_401(conn, cfg):
    respx.get(f"{BASE}/ping").mock(return_value=httpx.Response(401, json={"error": "bad key"}))
    cg = CoinGeckoClient(conn, cfg["coingecko"], "CG-wrong", backoff_s=0)
    with pytest.raises(CoinGeckoError) as e:
        cg.get("/ping")
    assert e.value.status == 401
    assert conn.execute("SELECT COUNT(*) FROM api_calls").fetchone()[0] == 1


PRO = "https://pro-api.coingecko.com/api/v3"


class _S:
    def __init__(self, **env):
        self.env = env

    def secret(self, k):
        return self.env.get(k, "")


def _desk_cfg(cfg):
    return {"coingecko": cfg["coingecko"],
            "coingecko_pro": {**cfg["coingecko"], "base_url": PRO, "until": "2026-12-31"}}


@respx.mock
def test_paid_key_used_until_end_date(conn, cfg):
    from datetime import date
    from collector.coingecko import make_client
    route = respx.get(f"{PRO}/ping").mock(return_value=httpx.Response(200, json={"ok": 1}))
    s = _S(COINGECKO_API_KEY="CG-demo", COINGECKO_PRO_KEY="CG-pro")
    cg = make_client(conn, _desk_cfg(cfg), s, today=date(2026, 12, 7))
    assert cg.get("/ping") == {"ok": 1} and cg.plan == "pro"
    assert route.calls[0].request.headers["x-cg-pro-api-key"] == "CG-pro"
    assert make_client(conn, _desk_cfg(cfg), s, today=date(2027, 1, 1)).plan == "demo"
    assert make_client(conn, _desk_cfg(cfg), _S(COINGECKO_API_KEY="CG-demo"), today=date(2026, 12, 7)).plan == "demo"


@respx.mock
def test_refused_paid_key_falls_back_to_demo(conn, cfg):
    from datetime import date
    from collector.coingecko import make_client
    respx.get(f"{PRO}/ping").mock(return_value=httpx.Response(401, json={"error": "expired"}))
    demo = respx.get(f"{BASE}/ping").mock(return_value=httpx.Response(200, json={"ok": 2}))
    sent = []
    s = _S(COINGECKO_API_KEY="CG-demo", COINGECKO_PRO_KEY="CG-pro")
    cg = make_client(conn, _desk_cfg(cfg), s, today=date(2026, 12, 7), notify=sent.append)
    assert cg.get("/ping") == {"ok": 2} and cg.plan == "demo"
    assert demo.calls[0].request.headers["x-cg-demo-api-key"] == "CG-demo"
    assert len(sent) == 1
