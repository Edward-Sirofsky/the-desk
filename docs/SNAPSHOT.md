# snapshot.json

The data behind The Desk's right-hand monitor, one file per chain. `uv run desk collect` builds it every 15 minutes from the last good response of each source, and writes it to `data/snapshot-<chain>.json`. From Phase 1 deployment it is also POSTed to the plugin.

- The formal schema is `config/snapshot.schema.json`; the plugin validates against the same rules.
- The size cap is 512 KB. Today's file is about 9 KB.

## Fields
| Field | Meaning |
|---|---|
| `schema_version` | `1` |
| `chain`, `chain_name` | `solana`, `Solana` |
| `generated_at` | When this file was built (UTC, `YYYY-MM-DDTHH:MM:SSZ`) |
| `data_as_of` | Newest `fetched_at` across sources |
| `delayed` | `true` if market prices are older than `stale_after_minutes` (45). The page then shows "data delayed" next to the real timestamp |
| `stats.price` | Native coin price and 24h % (`markets`) |
| `stats.market_cap` | Ecosystem market cap **if CoinGecko provides it**, otherwise the native coin's market cap. The label says which (see note) |
| `stats.volume_24h` | Same rule as `market_cap` |
| `stats.tps` | Network transactions per second, the average of the last 5 one-minute samples (public Solana RPC) |
| `chart_7d.points` | `[unix_ms, price_usd]`, downsampled to about 2-hour steps; the last point is always the latest |
| `movers.gainers` / `losers` | Up to 5 each, 24h %. Only this chain's own tokens with market cap ≥ $10M and volume ≥ $500k. Stablecoins, wrapped, bridged, staked and tokenised assets are excluded (`movers_filter` in config) |
| `hot_pools` | Up to 8 trending pools, stable/stable pairs removed, with `flags`: `low_liquidity` (< $50k), `new_pool` (< 24h), `high_fdv_vs_liquidity` (> 100×), `heavy_selling` (h1 sells/buys > 2) |
| `sources.<name>` | `fetched_at` and `stale` for each source |
| `attribution` | "Powered by CoinGecko" + link (required by the Demo plan) |

## Safety
- Token names, symbols and pool names are **untrusted text** (anyone can name a token `<script>`). They are stored as-is, and the plugin must escape every value on output (`esc_html` / `esc_url`).
- Token images are kept only from `coin-images.coingecko.com` / `assets.coingecko.com` over https, otherwise `null`. The schema rejects any URL that isn't `https://`.

## Note: ecosystem totals (checked 2026-12-04)
CoinGecko's `/coins/categories` returns `null` for `market_cap` and `volume_24h` on `solana-ecosystem`. So the tiles currently show **SOL market cap** and **SOL 24h volume**, labelled as such, rather than an invented total. The category row is re-checked daily, and the tiles switch back automatically once the values return.

## Calls per day (CoinGecko Demo)
| Source | Every | Calls/day |
|---|---|---|
| markets | 15 min | 96 |
| trending_pools | 30 min | 48 |
| chart (SOL 7d) | 60 min | 24 |
| new_pools | 8 h | 3 |
| category | 24 h | 1 |
| classification (`/coins/list` + 10 category lists) | 24 h | 11 |
| fx (`/exchange_rates`) | 24 h | 1 |
| **Total** | | **≈ 184/day ≈ 5,500/month** (caps: 280/day, 9,000/month) |
