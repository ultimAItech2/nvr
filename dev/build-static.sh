#!/usr/bin/env bash
# Writes a static copy of the public website for a preview on GitHub Pages.
# Forms and the administration need PHP, so the copy shows a note instead of sending.
# Usage: bash dev/build-static.sh [base path] [output folder]
#   base path: where the copy will live, e.g. /nvr/ for https://<user>.github.io/nvr/
set -eu
cd "$(dirname "$0")/.."
BASE=${1:-/nvr/}
OUT=${2:-static-preview}
SITE=http://127.0.0.1:48170
curl -sf -o /dev/null "$SITE/" || { echo "Start the local server first: docker compose -f dev/compose.yaml up -d web mail"; exit 1; }
rm -rf "$OUT" && mkdir -p "$OUT"
wget -q -r -l inf -nH -e robots=off --reject-regex '/(admin|newsletter)(/|$)' -P "$OUT" "$SITE/" || true
# The crawl does not follow <video><source>, so fetch the opening film directly.
for f in intro.webm intro.mp4 intro.webp; do curl -sf -o "$OUT/assets/$f" "$SITE/assets/$f"; done
python3 - "$OUT" "$BASE" <<'PY'
import pathlib, re, sys
out, base = pathlib.Path(sys.argv[1]), sys.argv[2]
# style.css?v=123 was saved under that name; GitHub Pages ignores the query, so drop it from the file name.
for f in list(out.rglob('*?*')):
    f.rename(f.with_name(f.name.split('?')[0]))
note = ('<script>document.addEventListener("submit",function(e){var f=e.target;if((f.method||"").toLowerCase()!=="post")return;e.preventDefault();'
        'var n=document.createElement("div");n.className="form-done";n.setAttribute("role","status");'
        'n.innerHTML="<h3>Nur eine Vorschau</h3><p>Hier wird nichts verschickt. Auf nv-rostock.de kommt das Formular direkt beim Verein an.</p>";'
        'f.replaceWith(n);});</script>')
for page in out.rglob('*.html'):
    html = page.read_text(encoding='utf-8')
    html = re.sub(r'(\s(?:href|src|action|poster)=")/(?!/)', r'\g<1>' + base, html)
    html = html.replace('<head>', '<head>\n  <meta name="robots" content="noindex">', 1)
    html = html.replace('</body>', note + '</body>', 1)
    page.write_text(html, encoding='utf-8')
(out / '.nojekyll').write_text('')
(out / '404.html').write_text('<!doctype html><meta charset="utf-8"><title>Nicht gefunden</title><p style="font:18px sans-serif;margin:10vh auto;max-width:34em">Diese Seite gibt es in der Vorschau nicht. <a href="' + base + '">Zur Startseite</a></p>', encoding='utf-8')
PY
echo "Static preview in $OUT/ ($(find "$OUT" -type f | wc -l) files), base path $BASE"
