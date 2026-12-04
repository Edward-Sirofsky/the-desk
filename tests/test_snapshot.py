from datetime import datetime, timedelta, timezone

import jsonschema
import pytest

from common.db import save_source
from engine.snapshot import build_hot_pools, build_movers, build_snapshot, pool_flags, validate_snapshot

NOW = datetime(2026, 12, 4, 7, 0, tzinfo=timezone.utc)


def coin(id_, sym, ch, mcap=5e8, vol=5e7, price=1.0, image="https://coin-images.coingecko.com/coins/images/1/large/x.png"):
    return {"id": id_, "symbol": sym, "name": id_.title(), "current_price": price, "market_cap": mcap,
            "total_volume": vol, "price_change_percentage_24h": ch, "image": image}


def pool(name, liq=200_000, fdv=1e6, created=NOW - timedelta(days=10), buys=10, sells=10):
    return {"attributes": {"name": name, "address": "Addr1", "reserve_in_usd": str(liq), "fdv_usd": str(fdv),
                           "pool_created_at": created.isoformat().replace("+00:00", "Z"),
                           "base_token_price_usd": "0.5", "volume_usd": {"h24": "1000"},
                           "price_change_percentage": {"h24": "3.2"},
                           "transactions": {"h1": {"buys": buys, "sells": sells}}},
            "relationships": {"dex": {"data": {"id": "raydium"}}}}


def test_movers_sorted_filtered_and_stables_dropped(cfg):
    markets = [coin("a", "aaa", 12), coin("b", "bbb", 30), coin("c", "ccc", -20), coin("usdc", "usdc", 0.4),
               coin("tiny", "tny", 90, mcap=1e6), coin("d", "ddd", -2)]
    m = build_movers(markets, cfg)
    assert [x["symbol"] for x in m["gainers"]] == ["BBB", "AAA"]
    assert [x["symbol"] for x in m["losers"]] == ["CCC", "DDD"]


def test_movers_classification_keeps_only_chain_tokens(cfg):
    markets = [coin("bonk", "bonk", 10), coin("starknet", "strk", 27), coin("jito-staked-sol", "jitosol", 5),
               coin("pyth-network", "pyth", 4)]
    cls = {"chain_only_ids": ["bonk", "jito-staked-sol"], "excluded_ids": ["jito-staked-sol"],
           "allow_ids": ["pyth-network"]}
    m = build_movers(markets, cfg, cls)
    assert [x["symbol"] for x in m["gainers"]] == ["BONK", "PYTH"]


def test_untrusted_image_host_is_dropped(cfg):
    m = build_movers([coin("a", "aaa", 5, image="https://evil.example/x.png"),
                      coin("b", "bbb", 4, image="javascript:alert(1)")], cfg)
    assert all(x["image"] is None for x in m["gainers"])


def test_risk_flags(cfg):
    a = pool("X / SOL", liq=20_000, fdv=5e6, created=NOW - timedelta(hours=3), buys=5, sells=20)["attributes"]
    assert set(pool_flags(a, cfg, NOW)) == {"low_liquidity", "new_pool", "high_fdv_vs_liquidity", "heavy_selling"}
    b = pool("Y / SOL")["attributes"]
    assert pool_flags(b, cfg, NOW) == []


def test_stable_stable_pools_excluded(cfg):
    pools = build_hot_pools({"data": [pool("USDC / USDT"), pool("BONK / SOL")]}, cfg, "solana", NOW)
    assert [p["name"] for p in pools] == ["BONK / SOL"]
    assert pools[0]["url"] == "https://www.geckoterminal.com/solana/pools/Addr1"


def _seed(conn, when):
    save_source(conn, "solana", "markets", [coin("solana", "sol", 1.5, price=68.0, mcap=4e10, vol=9e9)], when)
    save_source(conn, "solana", "category", {"id": "solana-ecosystem", "market_cap": None, "volume_24h": None}, when)
    save_source(conn, "solana", "chart", {"prices": [[1700000000000 + i * 3600000, 60 + i] for i in range(169)]}, when)
    save_source(conn, "solana", "trending_pools", {"data": [pool("BONK / SOL")]}, when)
    save_source(conn, "solana", "tps", {"tps": 1400.0, "non_vote_tps": 1400.0, "sample_seconds": 300}, when)


def test_snapshot_valid_and_fresh(conn, cfg, solana):
    _seed(conn, NOW - timedelta(minutes=5))
    s = build_snapshot(conn, solana, cfg, now=NOW)
    validate_snapshot(s, cfg["snapshot"]["max_bytes"])
    assert s["delayed"] is False
    assert s["stats"]["price"]["value_usd"] == 68.0
    # ecosystem totals are null at CoinGecko → labelled SOL fallback, never invented
    assert s["stats"]["market_cap"]["label"] == "SOL market cap" and s["stats"]["market_cap"]["value_usd"] == 4e10
    assert len(s["chart_7d"]["points"]) <= cfg["snapshot"]["chart_points"] + 1
    assert s["chart_7d"]["points"][-1][1] == 228.0  # the latest price is always kept
    assert s["attribution"]["text"] == "Powered by CoinGecko"


def test_stale_markets_marks_delayed_and_keeps_real_timestamp(conn, cfg, solana):
    old = NOW - timedelta(hours=3)
    _seed(conn, old)
    s = build_snapshot(conn, solana, cfg, now=NOW)
    assert s["delayed"] is True
    assert s["sources"]["markets"] == {"fetched_at": "2026-12-04T04:00:00Z", "stale": True}
    assert s["stats"]["price"]["value_usd"] == 68.0  # last good value still shown


def test_no_data_at_all_is_delayed_not_crash(conn, cfg, solana):
    s = build_snapshot(conn, solana, cfg, now=NOW)
    validate_snapshot(s, cfg["snapshot"]["max_bytes"])
    assert s["delayed"] is True and s["data_as_of"] is None


def test_malicious_names_pass_through_as_data_and_schema_rejects_bad_urls(conn, cfg, solana):
    evil = '<script>alert("x")</script><img src=x onerror=alert(1)>'
    _seed(conn, NOW)
    save_source(conn, "solana", "trending_pools", {"data": [pool(evil + " / SOL")]}, NOW)
    s = build_snapshot(conn, solana, cfg, now=NOW)
    validate_snapshot(s, cfg["snapshot"]["max_bytes"])  # stored as plain data; the plugin escapes on output
    assert s["hot_pools"][0]["name"].startswith("<script>")
    s["hot_pools"][0]["url"] = "javascript:alert(1)"
    with pytest.raises(jsonschema.ValidationError):
        validate_snapshot(s, cfg["snapshot"]["max_bytes"])


def test_size_cap(conn, cfg, solana):
    _seed(conn, NOW)
    s = build_snapshot(conn, solana, cfg, now=NOW)
    with pytest.raises(ValueError):
        validate_snapshot(s, 500)
