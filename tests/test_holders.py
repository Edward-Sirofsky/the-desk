from datetime import datetime, timezone

from engine.holders import holder_read, pool_base_token, summarize_holders

CFG = {"flat_pct": 0.1, "top10_high_pct": 50, "week_note_pct": 5, "max_age_hours": 6}
NOW = datetime(2026, 12, 7, 12, tzinfo=timezone.utc)


def _series():
    return [["2026-11-30T12:00:00Z", 1000], ["2026-12-06T11:00:00Z", 1100], ["2026-12-07T11:30:00Z", 1150]]


def test_summary_counts_24h_and_7d():
    h = summarize_holders({"holders": {"count": 1150, "distribution_percentage": {"top_10": "61.25"}}}, _series(), NOW)
    assert h["count"] == 1150 and h["change_24h"] == 50
    assert h["change_24h_pct"] == 4.55 and h["change_7d_pct"] == 15.0 and h["top10_pct"] == 61.2


def test_short_history_has_no_week_change():
    h = summarize_holders({}, [["2026-12-06T10:00:00Z", 10], ["2026-12-07T11:00:00Z", 20]], NOW)
    assert h["change_7d_pct"] is None and h["change_24h_pct"] == 100.0


def test_verdicts():
    base = {"change_24h": 0, "change_7d_pct": None, "top10_pct": None}
    assert holder_read(10, {**base, "change_24h_pct": 2.0}, CFG)["verdict"] == "real"
    assert holder_read(10, {**base, "change_24h_pct": 0.05}, CFG)["verdict"] == "thin"
    assert holder_read(10, {**base, "change_24h_pct": -1.0}, CFG)["verdict"] == "exit"
    assert holder_read(-10, {**base, "change_24h_pct": 1.0}, CFG)["verdict"] == "dip"
    assert holder_read(-10, {**base, "change_24h_pct": 0.0}, CFG)["verdict"] == "steady"
    assert holder_read(-10, {**base, "change_24h_pct": -3.0}, CFG)["verdict"] == "leaving"
    assert holder_read(10, None, CFG) is None
    assert holder_read(10, {**base, "change_24h_pct": None}, CFG) is None


def test_note_mentions_week_and_big_holders():
    r = holder_read(15, {"change_24h": 41, "change_24h_pct": 0.02, "change_7d_pct": -19.98, "top10_pct": 82.9}, CFG)
    assert "+41 wallets" in r["note"] and "down 20%" in r["note"] and "83%" in r["note"]


def test_pool_base_token():
    p = {"relationships": {"base_token": {"data": {"id": "solana_ABC"}}}}
    assert pool_base_token(p, "solana") == "ABC" and pool_base_token({}, "solana") is None
