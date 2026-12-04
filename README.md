# The Desk: Solana movers, the news on them, and what's hot on-chain

**Live:** https://blockdesk.news/desk/solana/

The Desk is a live Solana market page on [BlockDesk News](https://blockdesk.news). It's drawn as a two-screen trading desk. The left screen holds the BlockDesk newsroom. The right screen is a market terminal that says what the numbers mean, not just what they are:

- **The desk read:** the day in one sentence, built only from the numbers. For example: "SOL is down 0.3% today and down 9.0% this week. Biggest Solana mover: TRUMP +4.1%; biggest faller: JTO -9.1%."
- **Movers & news:** the biggest Solana-native movers over 24 hours (over $10M market cap, with stablecoins, wrapped and staked tokens filtered out). Each mover shows the latest headline that names it, or plainly says "No clear catalyst in today's coverage". It never invents a reason.
- **Hot on-chain:** trending Solana pools, each with a risk level (High / Caution / Lower) and one plain-English sentence, such as "Only $44k in the pool, so prices swing hard." or "Launched 12 h ago."
- **Desk props that do something:** the phone shows the trending pool to be careful with. The notepad opens BlockDesk's Solana stories on the left screen. The bobblehead reads out live facts when you tap it.

It's built for people who read crypto news but don't live in a DEX screener. They want to know what moved, whether there's news behind it, and which hot pools are risky.

![The Desk](docs/screenshots/desk.png)

| Hot on-chain, in plain English | Hide news: the terminal goes full screen |
|---|---|
| ![Hot on-chain](docs/screenshots/hot-on-chain.png) | ![Big screen](docs/screenshots/big-screen.png) |

![Articles open inside the left screen](docs/screenshots/article-reader.png)

## How CoinGecko API is used

CoinGecko data drives everything on the right screen. A Python collector calls the API on a schedule, with a hard daily and monthly call budget, and builds one validated JSON snapshot:

| What | Endpoint | How often |
|---|---|---|
| Solana token prices, 24h change, market cap, volume (for movers) | `/coins/markets?category=solana-ecosystem` | 15 min |
| Solana ecosystem totals | `/coins/categories` | daily |
| SOL 7-day price chart | `/coins/solana/market_chart` | hourly |
| Trending pools on Solana (liquidity, volume, FDV, buys/sells, age) | `/onchain/networks/solana/trending_pools` | 30 min |
| Newly created Solana pools | `/onchain/networks/solana/new_pools` | 8 h |
| Which tokens are really Solana-native (platform addresses) | `/coins/list?include_platform=true` | daily |
| Currency conversion | `/exchange_rates` | daily |

The **risk levels** come straight from the on-chain pool data. A pool gets a warning sign when liquidity is under $50k, when it's under 24 hours old, when FDV is over 100× liquidity, or when sells outnumber buys 2 to 1 in the last hour. Two or more signs is **High**, one is **Caution**, and none is **Lower**.

CoinGecko is credited wherever its data appears ("Powered by CoinGecko", linked).

## How Solana is used

- **Solana on-chain data:** trending and new Solana DEX pools (via CoinGecko's on-chain API), each with its DEX, liquidity, FDV and buy/sell flow.
- **Live network speed:** transactions per second from a Solana RPC node (`getRecentPerformanceSamples`), shown on the terminal.
- **Solana-only movers:** tokens are kept only if CoinGecko lists a Solana platform address for them and they aren't wrapped, bridged or staked versions of other assets.

## How it works

```
CoinGecko API ─┐
Solana RPC ────┼─> Python collector (every 15 min) ──> snapshot JSON ──> WordPress plugin ──> /desk/solana/
Google News ───┘    budgets, caching, validation         (HTTPS push)       (server-rendered, no
BlockDesk REST ─┘                                                            API key in the browser)
```

- `collector/`: API clients (CoinGecko with a call budget, Solana RPC, news) and the scheduled run.
- `engine/snapshot.py`: turns raw data into movers, pool risk notes and the desk read, then validates the result against `config/snapshot.schema.json`.
- `publisher/wp.py`: pushes the snapshot to the plugin's REST endpoint, using a WordPress application password.
- `wp-plugin/blockdesk-desk/`: the WordPress plugin. It renders the desk server-side (fast, indexable, works without JavaScript) and escapes every value from the API.
- If a source fails, the page shows the last good data with its real time and a "Data delayed" note, never made-up numbers.

## Run it yourself

You need Python 3.12 with [uv](https://docs.astral.sh/uv/), PHP 8 for the local preview, and a free CoinGecko Demo API key.

```bash
git clone https://github.com/Edward-Sirofsky/the-desk.git
cd the-desk
uv sync
cp .env.example .env        # then put your CoinGecko key in COINGECKO_API_KEY
uv run desk collect         # fetches the data and writes data/snapshot-solana.json
uv run desk budget          # shows how many API calls were used
php -S 127.0.0.1:8787 wp-plugin/dev/router.php
```

Then open http://127.0.0.1:8787/desk/solana/. The local preview runs without WordPress. Without a collect, it falls back to the sample snapshot in `tests/fixtures/`. To show real BlockDesk headlines on the left screen, run `uv run python wp-plugin/dev/fetch_posts.py` first.

Tests:

```bash
uv run pytest
php wp-plugin/dev/test_plugin.php
```

To run it on a WordPress site, install `wp-plugin/blockdesk-desk/`, activate it, then run `uv run desk collect --push` on a schedule. `ops/launchd/` has a macOS LaunchAgent that does this every 15 minutes.

## Built during the hackathon

Everything in this repo was built from 4 December 2026, during the [Long Tail hackathon](https://superteam.fun/earn/hackathon/long-tail/) (CoinGecko API × Superteam), for the Analytics, Data & Media track. BlockDesk News itself, the WordPress site the desk lives on, existed before.

## Honesty rules the code follows

- Every number comes from a recorded API response.
- A headline is shown as "in the news", never as the proven cause of a price move.
- No fake "live" data: stale data is labelled with its real time.
- API keys stay on the server side, in `.env`, and are never sent to the browser or committed (a gitleaks pre-commit hook is in `ops/pre-commit`).
