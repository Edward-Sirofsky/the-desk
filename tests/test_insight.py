from datetime import datetime, timedelta, timezone

from common.db import iso
from engine import insight as ins

NOW = datetime(2026, 12, 7, 0, 0, tzinfo=timezone.utc)


def coin(i, ch, mcap=1e8, vol=5e6, sym=None):
    return {"id": f"c{i}", "symbol": sym or f"c{i}", "name": f"Coin {i}", "price_change_percentage_24h": ch,
            "market_cap": mcap, "total_volume": vol}


def test_market_vs_verdicts():
    g = {"market_cap_change_percentage_24h_usd": 3.3, "market_cap_percentage": {"btc": 53.8, "sol": 2.1}}
    assert "beating" in ins.market_vs(8.9, g)["verdict"]
    assert "lagging" in ins.market_vs(-1.0, g)["verdict"]
    assert "with the whole market" in ins.market_vs(3.0, g)["verdict"]
    assert ins.market_vs(1.0, None) is None


def test_fear_greed_label():
    assert ins.fear_greed({"fear_and_greed_index": {"value": 15, "sentiment": "extreme_fear"}}) == {"value": 15, "label": "Extreme fear"}
    assert ins.fear_greed({}) is None


def test_breadth_counts_and_drops_stables(cfg):
    m = [coin(i, 2.0) for i in range(8)] + [coin(8, -1.0), coin(9, -1.0), coin(10, 0.5, sym="usdc")]
    b = ins.breadth(m, cfg, None)
    assert (b["up"], b["down"], b["total"]) == (8, 2, 10)
    assert b["verdict"].startswith("Broad rally")
    assert ins.breadth(m[:5], cfg, None) is None  # too few coins to say anything


def test_sectors_ignore_small_categories(cfg):
    cats = [{"id": f"s{i}", "name": f"S{i}", "market_cap": 5e9, "market_cap_change_24h": i} for i in range(6)]
    cats.append({"id": "tiny", "name": "Tiny", "market_cap": 1e6, "market_cap_change_24h": 99})
    cats.append({"id": "solana-meme-coins", "name": "Solana Meme", "market_cap": 2e9, "market_cap_change_24h": 6.3})
    s = ins.sectors(cats, cfg)
    assert s["top"][0]["name"] == "Solana Meme" and all(r["name"] != "Tiny" for r in s["top"])
    assert s["bottom"][0]["name"] == "S0"
    assert s["solana_meme"]["change_24h_pct"] == 6.3


def test_leverage_weighted_by_open_interest():
    d = [{"index_id": "SOL", "contract_type": "perpetual", "funding_rate": 0.05, "open_interest": 900},
         {"index_id": "SOL", "contract_type": "perpetual", "funding_rate": -0.05, "open_interest": 100},
         {"index_id": "BTC", "contract_type": "perpetual", "funding_rate": 1.0, "open_interest": 1e9}]
    lev = ins.leverage(d)
    assert lev["funding_pct"] == 0.04 and lev["exchanges"] == 2 and lev["mood"] == "crowded"
    d2 = [dict(x, funding_rate=0.008) for x in d[:2]]
    assert ins.leverage(d2)["mood"] == "normal"


def test_unusual_trading_vs_typical(cfg):
    m = [coin(i, 1.0, mcap=1e8, vol=5e6) for i in range(12)] + [coin(99, 20.0, mcap=1e8, vol=6e7)]
    u = ins.unusual(m, cfg, None)
    assert u["typical_turnover_pct"] == 5.0
    assert [c["id"] for c in u["coins"]] == ["c99"] and u["coins"][0]["times_typical"] == 12.0


def test_scorecard_records_once_checks_after_24h_and_compares(conn, cfg):
    first = iso(NOW - timedelta(hours=26))
    pools = [{"address": "A", "name": "A / SOL", "price_usd": 1.0, "risk": "high"},
             {"address": "B", "name": "B / SOL", "price_usd": 2.0, "risk": "lower"},
             {"address": "C", "name": "C / SOL", "price_usd": 1.0, "risk": "caution"}]
    assert ins.record_pools(conn, "solana", pools, first) == 3
    assert ins.record_pools(conn, "solana", [dict(pools[0], price_usd=9.0)], iso(NOW)) == 0  # first sighting kept
    ins.record_pools(conn, "solana", [{"address": "D", "name": "D", "price_usd": 1.0, "risk": "high"}], iso(NOW - timedelta(hours=2)))
    due = ins.due_checks(conn, "solana", cfg, NOW)
    assert sorted(due) == ["A", "B", "C"]  # D is too new
    payload = {"data": [{"attributes": {"address": "A", "base_token_price_usd": "0.2"}},
                        {"attributes": {"address": "B", "base_token_price_usd": "2.2"}}]}
    ins.save_checks(conn, "solana", due, payload, NOW)
    sc = ins.scorecard(conn, "solana")
    assert sc["warned"] == {"pools": 1, "fell": 1, "median_change_pct": -80.0, "fell_half": 1}
    assert sc["clean"]["median_change_pct"] == 10.0
    assert sc["warned_gone"] == 1 and sc["pending"] == 1 and sc["after_hours_min"] == 26


def test_three_things_uses_only_given_numbers():
    mv = {"sol_change_pct": 8.9, "market_change_pct": 3.3, "verdict": "SOL is beating the whole market by 5.6 points."}
    br = {"up": 80, "down": 20, "total": 100, "verdict": "Broad rally: most Solana coins are up, not just a few."}
    pools = [{"name": "FEPE / SOL", "risk": "high"}, {"name": "QI / SOL", "risk": "lower"}]
    t = ins.three_things("SOL", mv, br, None, pools, None, None, None)
    assert [x["text"] for x in t] == [
        "SOL +8.9% vs the whole crypto market +3.3%. SOL is beating the whole market by 5.6 points.",
        "80 of the 100 biggest Solana coins are up. Broad rally.",
        "1 of 2 trending pools looks high-risk (FEPE). Check before you buy.",
    ]
