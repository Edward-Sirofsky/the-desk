# The Desk: live Solana market insight in plain English

**Live:** https://blockdesk.news/desk/solana/

The Desk is a live Solana market page on [BlockDesk News](https://blockdesk.news). It's drawn as an illustrated trading desk with three screens and a monster mascot. It explains what the numbers mean, not just what they are, so someone who reads crypto news but doesn't live in a DEX screener can answer three questions in under a minute:

1. **What moved on Solana today, and is there news behind it?**
2. **Is this a real rally, or just a few coins?**
3. **Is this token or pool safe to touch?**

![The Desk](docs/screenshots/desk.png)

## What it does

The main screen is a market terminal with five tabs. Any dotted word can be tapped for a one-line plain-English explanation.

### Today
- **3 things to know today:** the day in three short sentences, built only from the numbers (for example: "SOL +6.9% vs the whole crypto market +3.3%. SOL is beating the whole market by 3.6 points."). Tapping one opens the tab with the detail.
- **Biggest movers 24h:** Solana-native tokens over $10M market cap, with stablecoins, wrapped, bridged and staked tokens left out. Each one shows the latest headline that names it, and BlockDesk's own story when there is one. With no headline it says "No clear catalyst in today's coverage". It never invents a reason.
- **Hot on-chain:** trending Solana pools, each with a risk label (High / Caution / Lower) and one plain-English sentence, such as "Only $8k in the pool, so prices swing hard."

### Market mood
![Market mood](docs/screenshots/market-mood.png)
- **Solana vs the market:** SOL's 24h change next to the whole crypto market's, with a verdict.
- **Coins up vs down:** how many of the biggest Solana coins rose or fell, to tell a broad rally from a narrow one.
- **Fear & Greed:** CoinGecko's 0 to 100 score for the market mood.
- **Bets on SOL futures:** funding rate (weighted by open interest) and open interest across exchanges, with a verdict on whether the crowd leans too far one way.
- **Hot sectors today:** the CoinGecko categories over $1B gaining and losing the most, plus Solana meme coins.
- **Most searched on CoinGecko:** what people are looking up, and whether those coins are rising or falling.
- **Unusual trading:** Solana coins trading 3× or more of their value compared with a typical Solana coin. That's often a sign that something is happening.

### Check a token
![Check a token](docs/screenshots/check-a-token.png)

Paste any Solana token address, or type a name. The page reads live on-chain data and checks 9 warning signs, each explained in plain English: money in the pool, age, top-10 wallet share, mint authority, freeze authority, honeypot flag, creator holdings, selling pressure, and value vs the cash in its pool. It also shows GeckoTerminal's trust score. 3 or more signs means High risk, 1 or 2 means Caution.

### Track record: do our warnings work?
![Track record](docs/screenshots/track-record.png)

Every time The Desk lists a trending pool, it saves the pool's price and risk label. About a day later it checks the price again, and the tab shows what happened. In the first checks (7 Dec), pools we warned about fell a median 83.7% (8 of 8 fell, 6 lost more than half), against a median 2.8% fall for pools with no warning signs. The page updates as new checks come in.

### Real rally or not?

A price can rise because new buyers arrive, or because the same few wallets trade it up. For each big Solana mover and each hot pool, The Desk compares the price move with the change in the number of holder wallets over 24 hours (and 7 days), and adds a one-line verdict: **real** (new wallets are buying), **thin** (few new buyers), or a warning when holders leave during a rise. It also shows how much the top 10 wallets hold. The token checker shows the same line for any token. Holder history comes from CoinGecko's on-chain holder data, which needs a paid API key; with the free Demo key the line is simply left out.

### Watchlist
![Watchlist](docs/screenshots/watchlist.png)

Tap ☆ on any coin, pool or checked token to follow it (a "tap ☆ to follow" hint shows the first time, and a note confirms each add). It's saved in your browser, with no account needed. The watchlist shows live prices, the change since you added it, and an alert when something moves 10% or more.

### Around the room
- **Vitals screen:** SOL price, market cap, 24h volume, live network speed (TPS), a 7-day chart, and the trending pool to be careful with.
- **Newsroom screen:** the latest BlockDesk News stories and BlockDesk's Solana coverage. Articles open inside the screen.
- **Big screen:** hides the newsroom so the terminal fills the desk.
- **The monster:** tap him and he tells you a live fact from the data.
- **Header box:** a mint "THE DESK" box in the site header on every page shows the live SOL price, next to a menu link.
- **Phones:** the screens stack (terminal, then vitals, then news).

| Big screen | Tap the monster |
|---|---|
| ![Big screen](docs/screenshots/big-screen.png) | ![Monster facts](docs/screenshots/monster-facts.png) |

## Who it's for

- **Traders:** see what moved and whether there's a real reason, spot crowded futures bets and unusual trading, and check a token before buying it.
- **Investors:** tell a broad Solana rally from a narrow one, see if Solana is moving on its own story or with the whole market, and follow coins on a watchlist.
- **Solana projects:** see how attention, trading and risk look from the outside, which is what their holders see.

## How CoinGecko API is used

CoinGecko data is at the core of every screen. A Python collector calls the API on a schedule, inside a hard daily and monthly call budget (280 a day and 9,000 a month on the Demo plan), and builds one validated JSON snapshot.

| What | Endpoint | Refresh |
|---|---|---|
| Solana token prices, 24h change, market cap, volume (movers, breadth, unusual trading) | `/coins/markets?category=solana-ecosystem` | 15 min |
| Trending Solana pools (liquidity, volume, FDV, buys/sells, age) | `/onchain/networks/solana/trending_pools` | 30 min |
| Re-pricing warned pools for the track record | `/onchain/networks/solana/pools/multi/{addresses}` | 2 h |
| Newly created Solana pools | `/onchain/networks/solana/new_pools` | 8 h |
| Whole-market cap and change, Fear & Greed | `/global` | 2 h |
| Hot sectors, Solana ecosystem totals | `/coins/categories` | 2 h |
| SOL perpetual funding rates and open interest | `/derivatives` | 3 h |
| Most searched coins | `/search/trending` | 2 h |
| SOL 7-day price chart | `/coins/solana/market_chart` | 1 h |
| Which tokens are really Solana-native | `/coins/list?include_platform=true` | daily |
| Currency conversion | `/exchange_rates` | daily |
| Holder count, top-10 share, mint/freeze authority for movers and hot pools | `/onchain/networks/solana/tokens/{address}/info` | 1 h |
| Holder count over the last 7 days (real rally or not?) | `/onchain/networks/solana/tokens/{address}/holders_chart` (paid key) | 1 h |

In the visitor's browser, the token checker and watchlist read CoinGecko's public on-chain API (GeckoTerminal) and `/simple/price` directly. No API key ever reaches the browser, and answers are cached for a minute to stay inside the public rate limit.

CoinGecko is credited wherever its data appears ("Powered by CoinGecko", linked).

## How Solana is used

- **Solana on-chain data:** trending, new and watched Solana DEX pools through CoinGecko's on-chain API (DEX, liquidity, FDV, buys and sells, pool age).
- **Token safety checks:** live Solana token data for any address: mint authority, freeze authority, top holders, creator holdings and honeypot flags.
- **Live network speed:** transactions per second from a Solana RPC node (`getRecentPerformanceSamples`).
- **Solana-only movers:** tokens are kept only if CoinGecko lists a Solana platform address for them, and they aren't wrapped, bridged or staked versions of other assets.

## How it works

```
CoinGecko API ─┐
Solana RPC ────┼─> Python collector (every 15 min) ──> snapshot JSON ──> WordPress plugin ──> /desk/solana/
News search ───┘    budgets, caching, validation,        (HTTPS push)       server-rendered page,
                    insight, track record (SQLite)                         live checks in the browser
```

- `collector/`: API clients (CoinGecko with a call budget, Solana RPC, news) and the scheduled run.
- `engine/snapshot.py`: turns raw data into movers, pool risk notes and the desk read, then validates the result against `config/snapshot.schema.json`.
- `engine/insight.py`: market mood, breadth, sectors, futures leverage, unusual trading, the warning track record and the 3 things to know.
- `publisher/wp.py`: pushes the snapshot to the plugin's REST endpoint with a WordPress application password.
- `wp-plugin/blockdesk-desk/`: the WordPress plugin. It renders the desk on the server (fast and indexable) and escapes every value that comes from an API.
- If a source fails, the page shows the last good data with its real time and a "Data delayed" note. It never shows made-up numbers.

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

Then open http://127.0.0.1:8787/. The local preview runs without WordPress. Before the first collect, it uses the sample snapshot in `tests/fixtures/`. To show real BlockDesk headlines on the newsroom screen, run `uv run python wp-plugin/dev/fetch_posts.py` first.

Tests:

```bash
uv run pytest                      # collector, snapshot and insight
php wp-plugin/dev/test_plugin.php  # plugin: validation, escaping, URL safety
```

## Built during the hackathon

The whole project was started and built from 4 December 2026, during the CoinGecko × Superteam Solana hackathon:

- **4 Dec:** data collector with call budgets, Solana snapshot, movers with news, plain-English pool risk, and the first desk on blockdesk.news.
- **7 Dec:** market mood, unusual trading, the warning track record, 3 things to know today, the token checker, the watchlist, tap-to-explain, the new illustrated three-screen desk with the monster, the site-wide header box and the phone layout.
- **7 Dec (later):** support for a paid CoinGecko key (used for the hackathon, with automatic fallback to the free Demo key if it is refused or expires), the "real rally or not?" holder test on movers, hot pools and the token checker, and easier watchlist stars.

## Rights

The code is © 2026 BlockDesk News. The BlockDesk monster character and the desk artwork belong to BlockDesk News, with all rights reserved: https://blockdesk.news/the-monster/
