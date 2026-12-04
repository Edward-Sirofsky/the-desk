"""Cache the latest public posts from blockdesk.news for the local preview (read-only, public REST)."""
import html
import json
import pathlib
from datetime import datetime

import httpx

URL = "https://blockdesk.news/wp-json/wp/v2/posts?per_page=10&_embed=wp:featuredmedia,wp:term"
out = []
for p in httpx.get(URL, timeout=30, headers={"User-Agent": "desk-preview"}).json():
    emb = p.get("_embedded", {})
    thumb = None
    try:
        m = emb["wp:featuredmedia"][0]
        sizes = m.get("media_details", {}).get("sizes", {})
        thumb = (sizes.get("medium") or sizes.get("thumbnail") or {}).get("source_url") or m.get("source_url")
    except (KeyError, IndexError):
        pass
    cat = ""
    for group in emb.get("wp:term", []):
        for t in group:
            if t.get("taxonomy") == "category":
                cat = html.unescape(t["name"])
                break
        if cat:
            break
    out.append({
        "title": html.unescape(p["title"]["rendered"]),
        "url": p["link"],
        "category": cat,
        "ts": int(datetime.fromisoformat(p["date_gmt"] + "+00:00").timestamp()),
        "thumb": thumb,
    })
pathlib.Path(__file__).with_name("posts.json").write_text(json.dumps(out, indent=1))
print(f"{len(out)} posts cached")

# Posts tagged "solana", for the notepad.
tag = httpx.get("https://blockdesk.news/wp-json/wp/v2/tags?slug=solana&_fields=id", timeout=30,
                headers={"User-Agent": "desk-preview"}).json()
chain = []
if tag:
    for p in httpx.get(f"https://blockdesk.news/wp-json/wp/v2/posts?tags={tag[0]['id']}&per_page=4&_fields=title,link,date_gmt",
                       timeout=30, headers={"User-Agent": "desk-preview"}).json():
        chain.append({"title": html.unescape(p["title"]["rendered"]), "url": p["link"],
                      "ts": int(datetime.fromisoformat(p["date_gmt"] + "+00:00").timestamp())})
pathlib.Path(__file__).with_name("chain_posts.json").write_text(json.dumps(chain, indent=1))
print(f"{len(chain)} solana posts cached")
