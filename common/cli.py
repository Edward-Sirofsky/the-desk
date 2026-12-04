"""`desk` command line.

  desk collect [--force]   refresh due data sources and rebuild snapshots (the 15-min job)
  desk budget              CoinGecko call usage (AI spend is added in Phase 2)
  desk snapshot [--chain solana]   print the current snapshot
  desk push [--chain solana] [--dry-run]   send the snapshot to the live plugin
  desk deploy-plugin [--yes]       upload wp-plugin/blockdesk-desk over FTPS (dry run without --yes)
"""
from __future__ import annotations

import argparse
import sys

from common.db import connect
from common.runtime import AlreadyRunning, job_lock, setup_logging
from common.settings import DATA_DIR, get_settings


def cmd_collect(args) -> int:
    from collector import collect

    log = setup_logging("collect")
    try:
        with job_lock("collect"):
            conn = connect()
            snaps = collect.run(conn, log, force=args.force)
    except AlreadyRunning:
        log.info("skip_already_running")
        return 0
    rc = 0
    for slug, s in snaps.items():
        p = s["stats"]["price"]
        print(f"{slug}: price={p['value_usd']} movers={len(s['movers']['gainers'])}+{len(s['movers']['losers'])} "
              f"pools={len(s['hot_pools'])} delayed={s['delayed']} as_of={s['data_as_of']}")
        if args.push:
            from publisher.wp import push_snapshot
            try:
                r = push_snapshot(slug)
            except Exception as e:  # network trouble must not kill the job
                log.warning("push_failed", chain=slug, error=type(e).__name__)
                rc = 1
                continue
            log.info("push", chain=slug, status=r.get("status"), code=r.get("code"))
            print(f"{slug}: pushed status={r.get('status')} {r.get('code') or ''}".rstrip())
            if r.get("status") != 200:
                rc = 1
    return rc


def cmd_push(args) -> int:
    from publisher.wp import push_snapshot

    r = push_snapshot(args.chain, dry_run=args.dry_run)
    print(r)
    return 0 if args.dry_run or r.get("status") == 200 else 1


def cmd_deploy(args) -> int:
    from publisher.wp import deploy_plugin

    for line in deploy_plugin(dry_run=not args.yes):
        print(line)
    if not args.yes:
        print("Dry run only. Add --yes to upload.")
    return 0


def cmd_budget(args) -> int:
    from collector.coingecko import usage

    s = get_settings()
    conn = connect()
    u = usage(conn, s.desk["coingecko"])
    print(f"CoinGecko today:      {u.day:>5} / {u.daily_budget}  ({u.day_pct:.0f}%)")
    print(f"CoinGecko this month: {u.month:>5} / {u.monthly_budget}  ({u.month_pct:.0f}%)")
    rows = conn.execute(
        "SELECT endpoint, COUNT(*) n, SUM(status BETWEEN 200 AND 299) ok FROM api_calls "
        "WHERE provider='coingecko' AND called_at >= date('now','-1 day') GROUP BY endpoint ORDER BY n DESC").fetchall()
    for r in rows:
        print(f"  last 24h  {r['endpoint']:<45} {r['n']:>4} calls  {r['ok']} ok")
    print("AI spend: not tracked yet (Phase 2).")
    return 0


def cmd_snapshot(args) -> int:
    p = DATA_DIR / f"snapshot-{args.chain}.json"
    if not p.exists():
        print(f"No snapshot yet for {args.chain}. Run: uv run desk collect", file=sys.stderr)
        return 1
    print(p.read_text())
    return 0


def main(argv=None) -> int:
    ap = argparse.ArgumentParser(prog="desk")
    sub = ap.add_subparsers(dest="cmd", required=True)
    c = sub.add_parser("collect"); c.add_argument("--force", action="store_true"); c.add_argument("--push", action="store_true"); c.set_defaults(fn=cmd_collect)
    pu = sub.add_parser("push"); pu.add_argument("--chain", default="solana"); pu.add_argument("--dry-run", action="store_true"); pu.set_defaults(fn=cmd_push)
    de = sub.add_parser("deploy-plugin"); de.add_argument("--yes", action="store_true"); de.set_defaults(fn=cmd_deploy)
    b = sub.add_parser("budget"); b.set_defaults(fn=cmd_budget)
    sn = sub.add_parser("snapshot"); sn.add_argument("--chain", default="solana"); sn.set_defaults(fn=cmd_snapshot)
    args = ap.parse_args(argv)
    return args.fn(args)


if __name__ == "__main__":
    sys.exit(main())
