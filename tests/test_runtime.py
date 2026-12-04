import httpx
import pytest
import respx

from approvals import telegram
from collector.solana_rpc import fetch_tps
from common.runtime import AlreadyRunning, job_lock, redact


def test_lock_blocks_overlapping_run(tmp_path):
    with job_lock("x", lock_dir=tmp_path):
        with pytest.raises(AlreadyRunning):
            with job_lock("x", lock_dir=tmp_path):
                pass
    with job_lock("x", lock_dir=tmp_path):  # free again afterwards
        pass


def test_redact_masks_keys():
    s = redact("key CG-abcdefghijklmnop token 123456789:AAAbbbcccdddeeefffggghhhiiijjjkkklll sk-ant-api03-xyz")
    assert "CG-abc" not in s and "AAAbbb" not in s and "sk-ant" not in s


def test_telegram_never_polls():
    with pytest.raises(telegram.TelegramError, match="send-only"):
        telegram._call("getUpdates", data={})


def test_telegram_dry_run_sends_nothing(monkeypatch):
    from common.settings import get_settings
    get_settings.cache_clear()
    monkeypatch.setenv("TELEGRAM_BOT_TOKEN", "1:x")
    monkeypatch.setenv("TELEGRAM_ADMIN_CHAT_ID", "1")
    with respx.mock(assert_all_called=False) as m:
        route = m.post(url__startswith="https://api.telegram.org").mock(return_value=httpx.Response(200))
        r = telegram.send_message("hi")
        assert r["dry_run"] is True and not route.called
    get_settings.cache_clear()


@respx.mock
def test_tps_average(conn):
    samples = [{"numTransactions": 6000, "numNonVoteTransactions": 3000, "samplePeriodSecs": 60}] * 5
    respx.post("https://rpc.example").mock(return_value=httpx.Response(200, json={"result": samples}))
    assert fetch_tps(conn, "https://rpc.example") == {"tps": 100.0, "non_vote_tps": 50.0, "sample_seconds": 300}
