"""Screenshots of the local preview: the fitted room at common desktop sizes, plus phone.
   uv run python wp-plugin/dev/shoot.py [base_url] [out_dir] [--video]"""
import sys
import pathlib
from playwright.sync_api import sync_playwright

args = [a for a in sys.argv[1:] if not a.startswith("--")]
base = args[0] if args else "http://127.0.0.1:8787/desk/solana/"
out = pathlib.Path(args[1] if len(args) > 1 else "media/out/preview")
out.mkdir(parents=True, exist_ok=True)
shots = [
    ("desktop-1920", 1920, 960, "", False),
    ("desktop-1440", 1440, 820, "", False),
    ("laptop-1366", 1366, 650, "", False),
    ("wide-2560", 2560, 1300, "?desk=walnut", False),
    ("news-off", 1440, 820, "?wire=off", False),
    ("mobile", 390, 844, "", True),
]
with sync_playwright() as p:
    b = p.chromium.launch(channel="chrome")
    for name, w, h, q, full in shots:
        pg = b.new_page(viewport={"width": w, "height": h}, device_scale_factor=1 if w > 2000 else 2)
        errors = []
        pg.on("pageerror", lambda e: errors.append(str(e)))
        pg.on("dialog", lambda d: (errors.append("DIALOG " + d.message), d.dismiss()))
        pg.goto(base + q, wait_until="networkidle")
        pg.wait_for_timeout(2600)
        if name == "desktop-1440":
            pg.click(".bdd-bob")
            pg.click(".bdd-mug")
            pg.wait_for_timeout(1200)
            pg.click(".bdd-mug")
            pg.wait_for_timeout(1000)
        pg.screenshot(path=str(out / f"{name}.png"), full_page=full)
        sy = pg.evaluate("[scrollY, document.documentElement.scrollHeight, innerHeight, document.querySelector('.bdd').className]")
        print(name, "ok", sy, errors or "")
        pg.close()
    if "--video" in sys.argv:
        ctx = b.new_context(viewport={"width": 1440, "height": 820}, record_video_dir=str(out / "video"),
                            record_video_size={"width": 1440, "height": 820})
        pg = ctx.new_page()
        pg.goto(base, wait_until="networkidle")
        pg.wait_for_timeout(3000)
        pg.click(".bdd-bob"); pg.wait_for_timeout(1600)
        pg.click(".bdd-mug"); pg.wait_for_timeout(1400)
        pg.click(".bdd-finish [data-finish=walnut]"); pg.wait_for_timeout(1200)
        pg.click(".bdd-newsbtn"); pg.wait_for_timeout(1400)
        pg.click(".bdd-newsbtn"); pg.wait_for_timeout(1000)
        ctx.close()
        print("video", list((out / "video").glob("*.webm")))
    b.close()
