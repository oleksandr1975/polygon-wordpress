#!/usr/bin/env python3
"""Перевіряє стрічку на трьох пробних сайтах. Перед цим: compose.sh, потім seed.php на кожному сайті (див. README)."""
import re
import subprocess
import sys
import urllib.error
import urllib.request
import xml.etree.ElementTree as ET
from datetime import datetime, timezone
from email.utils import parsedate_to_datetime

SITES = {"wp50": 8150, "wp64": 8164, "wp72": 8172}
C, D = "{http://purl.org/rss/1.0/modules/content/}encoded", "{http://purl.org/dc/terms/}modified"
opener = urllib.request.build_opener(urllib.request.ProxyHandler({}))
bad = 0


def get(url, **headers):
    try:
        with opener.open(urllib.request.Request(url, headers=headers), timeout=20) as r:
            return r.status, r.headers, r.read()
    except urllib.error.HTTPError as e:
        return e.code, e.headers, e.read()


def php(site, code):
    """Виконати код у WordPress пробного сайту."""
    pre = f'$_SERVER["HTTP_HOST"]="localhost:{SITES[site]}";$_SERVER["REQUEST_URI"]="/";require "/var/www/html/wp-load.php";'
    r = subprocess.run(["docker", "exec", "-e", f"WPDB={site}", site, "php", "-r", pre + code], capture_output=True, text=True)
    assert r.returncode == 0, r.stdout + r.stderr
    return r.stdout.strip()


def ok(site, name, cond, info=""):
    global bad
    bad += not cond
    if not cond:
        print(f"ПОМИЛКА {site}: {name} {info}")


def items(data):
    return {i.findtext("title"): i for i in ET.fromstring(data).iter("item")}


for site, port in SITES.items():
    base = f"http://localhost:{port}"
    url = base + "/polygon.xml"
    code, head, data = get(url)
    ok(site, "відповідь 200", code == 200, code)
    ok(site, "тип", head["Content-Type"].startswith("application/rss+xml"), head["Content-Type"])
    ok(site, "немає порожнього рядка на початку", data.startswith(b"<?xml"), data[:30])
    it = items(data)
    text = {t: i.findtext(C) or "" for t, i in it.items()}
    every = data.decode()
    ok(site, "8 статей", len(it) == 8, list(it))
    for word in ("ЧЕРНЕТКА", "ПРИВАТНА", "ПІД ПАРОЛЕМ", "МАЙБУТНЯ", "ПІДПИС", "ПОДІЛИТИСЯ", "НАДРУКОВАНО", "ЧУЖИЙ ЗАГОЛОВОК",
                 "ФОРМА", "alert(", "onclick", "style=", "javascript", "twitter", "vc_row", "vc_column", "[boom]", "[caption"):
        ok(site, f"немає «{word}»", word not in every)
    ok(site, "повний текст", text["Звичайна стаття «з лапками» & знаком"].count("<p>") == 4)
    first = it["Звичайна стаття «з лапками» & знаком"]
    ok(site, "анонс редакції", first.findtext("description") == "Анонс, який написала редакція.")
    ok(site, "рубрики", {c.text for c in first.iter("category")} == {"Політика", "Спорт & дозвілля"})
    ok(site, "фото", first.find("enclosure").get("url").endswith("foto-1.jpg") and int(first.find("enclosure").get("length")) > 1000)
    age = (datetime.now(timezone.utc) - parsedate_to_datetime(first.findtext("pubDate"))).total_seconds()
    ok(site, "час не зсунутий", 3500 < age < 3600 + 1800, age)
    ok(site, "час правки", first.findtext(D).endswith("Z"))
    ok(site, "ролик YouTube", "embed/dQw4w9WgXcQ" in text["Блоки"] and "embed/abcdefghijk" in text["Шорткоди"])
    ok(site, "повні адреси", f'src="{base}/wp-content/a.jpg"' in text["Блоки"] and f'href="{base}/stattia-1/"' in text["Блоки"])
    ok(site, "текст мертвого шорткоду", "Текст усередині мертвого шорткоду" in text["Шорткоди"])
    ok(site, "дужки лишилися", "[сміється]" in text["Шорткоди"] and "[…]" in text["Шорткоди"])
    ok(site, "зламаний шорткод не ламає", text["Зламаний шорткод"].count("Міська рада") == 4)
    odd = next(v for k, v in text.items() if k.startswith("Дивні"))
    ok(site, "CDATA і смайлик", "]]" in odd and "🎉" in odd)
    ok(site, "речення «Читайте також у школах» лишилося", "Читайте також у школах більше" in text["Читайте також у школах"])
    ok(site, "«Без категорії» немає", not it["Гороскоп"].findall("category"))
    ok(site, "закріплена стаття не лізе вгору", list(it)[-1].startswith("Стара"))

    ok(site, "304, якщо нового немає", get(url, **{"If-None-Match": head["ETag"]})[0] == 304)
    ok(site, "304 для мітки зі стисненням", get(url, **{"If-None-Match": "W/" + head["ETag"][:-1] + '-gzip"'})[0] == 304)
    ok(site, "запасна адреса", get(base + "/?polygon_feed=1")[2] == data)
    ok(site, "адреса на сторінці", b'title="POLYGON.UA" href="' + url.encode() in get(base + "/stattia-1/")[2])
    # Код 404 тут не побачити: пробна «тема» друкує порожні рядки раніше за заголовки. Дивимося на саму сторінку.
    ok(site, "решта сайту ціла", b"error404" not in get(base + "/stattia-1/")[2] and b"error404" in get(base + "/nema-takoi/")[2])

    pid = php(site, 'echo get_page_by_path("stattia-1",OBJECT,"post")->ID;')
    php(site, f'wp_update_post(array("ID"=>{pid},"post_title"=>"ВИПРАВЛЕНО"));')
    now = get(url, **{"If-None-Match": head["ETag"]})
    ok(site, "правка видна одразу", now[0] == 200 and "ВИПРАВЛЕНО" in items(now[2]))
    php(site, f'wp_update_post(array("ID"=>{pid},"post_status"=>"draft"));')
    ok(site, "знята стаття зникла", "ВИПРАВЛЕНО" not in items(get(url)[2]))
    php(site, f'wp_update_post(wp_slash(array("ID"=>{pid},"post_status"=>"publish","post_title"=>"Звичайна стаття «з лапками» & знаком")));')

    php(site, 'update_option("permalink_structure","");')
    ok(site, "без гарних посилань", len(items(get(base + "/?polygon_feed=1")[2])) == 8
       and b"/?polygon_feed=1" in get(base + "/?p=" + pid)[2])
    php(site, 'update_option("permalink_structure","/%postname%/");')

    # Порожній рядок надруковано ще до плагіна.
    sh = lambda c: subprocess.run(["docker", "exec", site, "sh", "-c", c], check=True)
    sh(r"""printf '<?php while(ob_get_level()) ob_end_clean(); echo "\\n\\n"; flush();' > /var/www/html/wp-content/mu-plugins/early.php""")
    data = get(url)[2]
    ok(site, "порожній рядок до плагіна не ламає", data.startswith(b"\n") and len(items(data)) == 8, data[:40])
    sh("rm /var/www/html/wp-content/mu-plugins/early.php")

    # На сайті давно нічого не виходило.
    php(site, 'global $wpdb; $wpdb->query("update $wpdb->posts set post_date=date_sub(post_date, interval 900 day), post_date_gmt=date_sub(post_date_gmt, interval 900 day) where post_type=\'post\' and post_status=\'publish\'"); wp_cache_flush(); Polygon_UA_Feed::forget();')
    ok(site, "давні статті, а стрічка не порожня", len(items(get(url)[2])) == 8)
    php(site, 'global $wpdb; $wpdb->query("update $wpdb->posts set post_date=date_add(post_date, interval 900 day), post_date_gmt=date_add(post_date_gmt, interval 900 day) where post_type=\'post\' and post_status=\'publish\'"); wp_cache_flush(); Polygon_UA_Feed::forget();')

    log = subprocess.run(["docker", "exec", site, "sh", "-c", "grep -h polygon-ua /tmp/wp-debug.log /var/www/html/wp-content/debug.log 2>/dev/null | sort | uniq -c"], capture_output=True, text=True).stdout
    ok(site, "журнал без зауважень до плагіна", not log.strip(), log[:600])

print("Усе гаразд" if not bad else f"Помилок: {bad}")
sys.exit(bool(bad))
