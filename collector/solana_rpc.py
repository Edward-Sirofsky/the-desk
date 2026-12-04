"""Solana network TPS from the public RPC (free; not counted against CoinGecko)."""
from __future__ import annotations

import time

import httpx

from common.db import iso, utcnow


def fetch_tps(conn, rpc_url: str, *, samples: int = 5, transport: httpx.BaseTransport | None = None,
              attempts: int = 3) -> dict:
    """Average TPS over the last `samples` 60-second performance samples.

    Returns {"tps": float, "non_vote_tps": float|None, "sample_seconds": int}.
    """
    body = {"jsonrpc": "2.0", "id": 1, "method": "getRecentPerformanceSamples", "params": [samples]}
    last: Exception | None = None
    with httpx.Client(timeout=20, transport=transport) as http:
        for i in range(attempts):
            t0 = time.monotonic()
            status = None
            try:
                r = http.post(rpc_url, json=body)
                status = r.status_code
                r.raise_for_status()
                result = r.json()["result"]
                if not result:
                    raise ValueError("empty performance samples")
                txs = sum(s["numTransactions"] for s in result)
                secs = sum(s["samplePeriodSecs"] for s in result)
                non_vote = (sum(s["numNonVoteTransactions"] for s in result)
                            if all("numNonVoteTransactions" in s for s in result) else None)
                out = {"tps": round(txs / secs, 1), "sample_seconds": secs,
                       "non_vote_tps": round(non_vote / secs, 1) if non_vote is not None else None}
                _log(conn, status, t0, None)
                return out
            except Exception as e:  # noqa: BLE001
                _log(conn, status, t0, type(e).__name__)
                last = e
                time.sleep(1.5 * (i + 1))
    raise RuntimeError(f"Solana RPC failed: {type(last).__name__}")


def _log(conn, status, t0, error):
    conn.execute(
        "INSERT INTO api_calls(provider, endpoint, status, duration_ms, counted, critical, error, called_at) "
        "VALUES ('solana_rpc','getRecentPerformanceSamples',?,?,0,1,?,?)",
        (status, int((time.monotonic() - t0) * 1000), error, iso(utcnow())))
    conn.commit()
