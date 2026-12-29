"""Підставний POLYGON для перевірки кнопки «Перевірити зв'язок». Справжній сервер тут не потрібен.

Запуск: python3 tests/stub.py  (порт 8199). Що відповідати, каже файл /tmp/polygon_stub/mode; останній запит плагіна лежить у /tmp/polygon_stub/last.json.
"""
import datetime
import json
import pathlib
import urllib.error
import urllib.request
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from zoneinfo import ZoneInfo

DIR = pathlib.Path("/tmp/polygon_stub")


def today(hour, minute):
    """Час сьогодні за Києвом: екран пише «сьогодні о …», тому сталу дату тут ставити не можна."""
    return datetime.datetime.now(ZoneInfo("Europe/Kyiv")).replace(hour=hour, minute=minute, second=0, microsecond=0).isoformat()


EVIL = '<img src=x onerror="window.hacked=1"><script>window.hacked=1</script>'
POINT = {"code": "photo", "state": "warn", "title": "Фото є не в усіх статтях", "text": "Фото знайшли у 7 з 10 статей. Сюжет без фото помітно програє сусіднім."}
ANSWERS = {
    "collecting": {"state": "collecting", "polled_at": today(12, 43), "feed_error": False, "verdict": "fix", "articles": 10, "points": [POINT],
                   "no_photo": [{"title": "Стаття без фото", "url": "SITE/2026/12/bez-foto/"}, {"title": "", "url": "SITE/?p=5"}]},
    "collecting_new": {"state": "collecting", "polled_at": None, "feed_error": True, "verdict": "ok", "points": [], "no_photo": []},
    "other_feed": {"state": "other_feed", "our_feed": "SITE/feed/", "verdict": "ok", "points": [], "no_photo": []},
    "paused": {"state": "paused", "verdict": "ok", "points": [], "no_photo": []},
    "unknown": {"state": "unknown", "verdict": "ok", "points": [], "no_photo": []},
    "app_new": {"state": "unknown", "verdict": "ok", "applied": True, "application": {"stage": "new", "sent_at": today(19, 30), "stage_at": today(19, 30), "reason": None}},
    "app_review": {"state": "unknown", "verdict": "ok", "applied": True, "application": {"stage": "review", "sent_at": today(19, 30), "stage_at": today(20, 0), "reason": None}},
    "app_refused": {"state": "unknown", "verdict": "ok", "applied": False, "application": {"stage": "refused", "sent_at": today(19, 30), "stage_at": today(20, 10), "reason": "На сайті немає сторінки з контактами редакції."}},
    "app_refused_no": {"state": "unknown", "verdict": "no", "applied": False, "points": [{"code": "text", "state": "bad", "title": "Повного тексту немає", "text": "x"}], "application": {"stage": "refused", "sent_at": today(19, 30), "stage_at": None, "reason": None}},
    "app_evil": {"state": "unknown", "verdict": "ok", "applied": False, "application": {"stage": "refused", "sent_at": EVIL, "stage_at": EVIL, "reason": EVIL}},
    "app_evil_stage": {"state": "unknown", "verdict": "ok", "applied": False, "application": {"stage": EVIL, "reason": EVIL}},
    "app_review_reason": {"state": "unknown", "verdict": "ok", "applied": True, "application": {"stage": "review", "sent_at": today(19, 30), "reason": "ТАЄМНА НОТАТКА"}},
    "unknown_applied": {"state": "unknown", "verdict": "ok", "applied": True, "points": [], "no_photo": []},
    "unknown_no": {"state": "unknown", "verdict": "no", "points": [{"code": "text", "state": "bad", "title": "У стрічці немає повного тексту", "text": "Повний текст знайшли у 0 з 10 статей."}], "no_photo": []},
    "unreachable": {"state": "unreachable", "reason": "Сайт не пускає нашу програму: відповів кодом 403. Дозвольте в захисті сайту робота PolygonBot."},
    "unverified": {"state": "unverified", "reason": "Сайт не підтвердив запит. Перевірте, чи сторінки сайту не віддає кеш замість WordPress."},
    "evil": {"state": "collecting", "polled_at": EVIL, "feed_error": EVIL, "verdict": EVIL, "reason": EVIL, "our_feed": "javascript:alert(1)",
             "points": [{"state": "warn", "title": EVIL, "text": EVIL}, {"state": EVIL, "title": "x", "text": "y"}, "рядок", None] + [dict(POINT)] * 30,
             "no_photo": [{"title": EVIL, "url": "SITE/a"}, {"title": "чужий", "url": "https://evil.test/x"}, {"title": "js", "url": "javascript:alert(1)"}, 5] + [{"title": "t", "url": "SITE/b"}] * 20},
    "evil_state": {"state": EVIL, "points": "x", "no_photo": {"a": 1}},
    "evil_other": {"state": "other_feed", "our_feed": 'https://x.test/"><script>window.hacked=1</script>', "verdict": "ok"},
}


def fetch(url):
    try:
        with urllib.request.urlopen(url, timeout=20) as r:
            return r.status, r.read(500).decode("utf-8", "replace"), r.headers.get("Content-Type", "")
    except urllib.error.HTTPError as e:
        return e.code, e.read(500).decode("utf-8", "replace"), e.headers.get("Content-Type", "")


class Handler(BaseHTTPRequestHandler):
    def log_message(self, *a):
        pass

    def do_POST(self):
        mode = (DIR / "mode").read_text().strip()
        raw = self.rfile.read(int(self.headers.get("Content-Length", 0)))
        asked = json.loads(raw)
        site = asked["site"].rstrip("/")
        # «Передзвонюємо» сайту: з правильним кодом і з чужим.
        asked["echo"] = fetch(f"{site}/?polygon_feed={asked['code']}")
        asked["echo_wrong"] = fetch(f"{site}/?polygon_feed={'x' * 32}")
        asked["path"], asked["type"] = self.path, self.headers.get("Content-Type")
        (DIR / "last.json").write_text(json.dumps(asked, ensure_ascii=False))
        if mode == "drop":
            self.connection.close()
            return
        status, body = 200, None
        if self.path.endswith("/apply"):
            # Заявка: режими apply_* кажуть, що відповісти; інакше — «надіслано».
            answers = {"apply_already": {"state": "already"}, "apply_refused": {"state": "refused", "reason": "x", "check": json.loads(json.dumps(ANSWERS["other_feed"]).replace("SITE", site))},
                       "apply_evil": {"state": "refused", "check": json.loads(json.dumps(ANSWERS["evil"]).replace("SITE", site))}}
            if mode == "apply_422":
                status, body = 422, {"detail": "Перевірте адресу пошти. " + EVIL}
            elif mode == "apply_500":
                status, body = 500, "<html>"
            else:
                body = answers.get(mode, {"state": "sent"})
            mode = "done"
        if mode == "429":
            status, body = 429, {"detail": "Забагато перевірок. Спробуйте за годину. " + EVIL}
        elif mode == "422":
            status, body = 422, {"detail": [{"loc": ["body", "site"], "msg": "x"}]}
        elif mode == "500":
            status, body = 500, "<html>Internal Server Error</html>"
        elif mode == "garbage":
            body = "<html>" + EVIL
        elif mode != "done":
            body = json.loads(json.dumps(ANSWERS[mode]).replace("SITE", site))
        out = (body if isinstance(body, str) else json.dumps(body)).encode()
        self.send_response(status)
        self.send_header("Content-Type", "application/json")
        self.send_header("Content-Length", str(len(out)))
        self.end_headers()
        self.wfile.write(out)


if __name__ == "__main__":
    DIR.mkdir(exist_ok=True)
    (DIR / "mode").write_text("unknown")
    ThreadingHTTPServer(("0.0.0.0", 8199), Handler).serve_forever()
