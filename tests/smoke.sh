#!/usr/bin/env bash
# End-to-end check against the throwaway test server (dev/compose.yaml, service "test").
# Starts it with an empty database, drives every flow over HTTP and reads mail from Mailpit.
# Usage: bash tests/smoke.sh            (SQLite, as on shared hosting)
#        SVC=test-pg bash tests/smoke.sh  (Postgres, as on Vercel)
set -u
cd "$(dirname "$0")/.."
SVC=${SVC:-test}
[ "$SVC" = test-pg ] && B=http://127.0.0.1:48173 || B=http://127.0.0.1:48172
M=http://127.0.0.1:48171/api/v1
T=$(mktemp -d)
# Pictures uploaded during the test land in public/uploads like real ones; remove them afterwards.
find public/uploads -name '*.webp' | sort > "$T.before"
cleanup() { find public/uploads -name '*.webp' | sort | comm -13 "$T.before" - | xargs -r rm -f; rm -rf "$T" "$T.before"; }
trap cleanup EXIT
pass=0; fail=0
ok() { if [ "$1" = "$2" ]; then pass=$((pass+1)); else fail=$((fail+1)); echo "FAIL: $3 (expected '$2', got '$1')"; fi; }
has() { if grep -q -- "$2" "$1"; then pass=$((pass+1)); else fail=$((fail+1)); echo "FAIL: $3"; fi; }
hasnt() { if grep -q -- "$2" "$1"; then fail=$((fail+1)); echo "FAIL: $3"; else pass=$((pass+1)); fi; }
code() { curl -s -o /dev/null -w '%{http_code}' "$@"; }
csrf() { curl -s -c "$1" -b "$1" "$2" | grep -o 'name="csrf" value="[a-f0-9]*' | head -1 | sed 's/.*value="//'; }
dc() { docker compose -f dev/compose.yaml "$@"; }
mails() { curl -s "$M/messages?limit=200"; }
mail_link() { # newest mail to $1 containing a link that matches $2
  local id; id=$(mails | python3 -c "import json,sys; print(next((m['ID'] for m in json.load(sys.stdin)['messages'] if any(t['Address']=='$1' for t in m['To'])), ''))")
  curl -s "$M/message/$id" | python3 -c "import json,sys,re; m=json.load(sys.stdin); print((re.findall(r'$2', m['Text']) or [''])[0])"
}

if [ "$SVC" = test-pg ]; then
  dc up -d pg test-pg >/dev/null 2>&1; sleep 3
  dc exec -T pg psql -q -U nvr -c 'DROP SCHEMA public CASCADE; CREATE SCHEMA public;' >/dev/null
fi
dc restart $SVC >/dev/null 2>&1; sleep 2
curl -s -X DELETE "$M/messages" >/dev/null
for _ in 1 2 3 4 5 6 7 8 9 10; do [ "$(code $B/)" = 200 ] && break; sleep 1; done

echo "== public pages and protected files"
for p in / /verein/ /mitgliedschaft/ /vorstand/ /veranstaltungen/ /neuigkeiten/ /seemannschaft-lernen/ /kontakt/ /mitglied-werden/ /impressum/ /2024/12/03/besuch-aus-monaco/; do ok "$(code $B$p)" 200 "page $p"; done
ok "$(code $B/vorstand)" 303 "missing slash redirects"
ok "$(code $B/gibts-nicht/)" 404 "unknown page"
for p in /.htaccess /uploads/ /uploads/x.php /uploads/portraits/x.php /index.php/../../app/lib.php; do r=$(code $B$p); [ "$r" = 403 ] || [ "$r" = 404 ] || [ "$r" = 303 ]; ok $? 0 "blocked $p ($r)"; done
curl -s -D "$T/h" -o /dev/null $B/; hasnt "$T/h" "Set-Cookie" "public pages set no cookie"
has "$T/h" "X-Content-Type-Options: nosniff" "nosniff header"

echo "== forms"
ok "$(code -d 'first_name=A' $B/mitglied-werden/)" 422 "incomplete application rejected"
ok "$(code --data-urlencode type=einzel --data-urlencode first_name=Erika --data-urlencode last_name=Muster --data-urlencode 'street=Am Strande' --data-urlencode house_no=3 --data-urlencode zip=18055 --data-urlencode city=Rostock --data-urlencode phone=0381 --data-urlencode email=erika@example.org --data-urlencode newsletter=1 --data-urlencode consent=1 $B/mitglied-werden/)" 303 "application saved"
ok "$(code --data-urlencode 'email=frage@example.org' --data-urlencode 'message=Wann ist der nächste Vortrag? <b>x</b>' $B/kontakt/)" 303 "message saved"
ok "$(code -d 'email=bot@example.org&message=spam&website=http://spam' $B/kontakt/)" 303 "bot gets the same answer"
sleep 1; ok "$(mails | python3 -c "import json,sys; print(sum('info@nv-rostock.de' in [t['Address'] for t in m['To']] for m in json.load(sys.stdin)['messages']))")" 2 "two notifications, none for the bot"

echo "== newsletter double opt-in"
curl -s -d 'email=leserin@example.org' $B/newsletter/ > "$T/p"; has "$T/p" "Fast geschafft" "signup answer"
sleep 1; L=$(mail_link leserin@example.org 'http://[^ ]*/newsletter/bestaetigen/[a-f0-9]+/')
ok "$(curl -s "$L" | grep -c 'Anmeldung bestätigen')" 1 "confirm link shows a button only"
curl -s -X POST "$L" | grep -q 'Willkommen an Bord'; ok $? 0 "confirmation works"
curl -s -d 'email=keine-adresse' $B/newsletter/ -o /dev/null -w '%{http_code}' > "$T/c"; ok "$(cat $T/c)" 422 "bad address rejected"

echo "== first-time setup"
J=$T/admin.jar
ok "$(curl -s -c $J -b $J $B/admin/ | grep -c 'Verwaltung einrichten')" 1 "setup page while no account exists"
SETUP=$(dc exec -T $SVC cat /tmp/nvr-test/einrichtungscode.txt | tr -d '\r\n')
PW=$(head -c 24 /dev/urandom | base64 | tr -dc 'A-Za-z0-9' | head -c 20)
C=$(csrf $J $B/admin/)
ok "$(code -c $J -b $J --data-urlencode csrf=$C --data-urlencode code=$SETUP --data-urlencode name='Test Verwaltung' --data-urlencode email=admin@example.org --data-urlencode password=kurz --data-urlencode repeat=kurz $B/admin/)" 200 "short password refused"
ok "$(code -c $J -b $J --data-urlencode csrf=$C --data-urlencode code=$SETUP --data-urlencode name='Test Verwaltung' --data-urlencode email=admin@example.org --data-urlencode password=$PW --data-urlencode repeat=$PW $B/admin/)" 303 "setup creates the first account"
ok "$(dc exec -T $SVC sh -c 'test -e /tmp/nvr-test/einrichtungscode.txt && echo still || echo gone')" gone "setup code is used up"
ok "$(curl -s -b $J $B/admin/ | grep -c 'Neue Anfragen')" 1 "dashboard after setup"
curl -s -D "$T/h" -o /dev/null -b $J $B/admin/; has "$T/h" "Content-Security-Policy" "admin sends CSP"
ok "$(code -b $J -d 'x=1' $B/admin/benutzer/neu)" 400 "POST without CSRF token refused"

echo "== login, rate limit, session"
A=$T/anon.jar
ok "$(code -c $A -b $A $B/admin/mitglieder)" 303 "signed out user is sent to login"
for i in 1 2 3 4 5; do C=$(csrf $A $B/admin/anmelden); curl -s -o /dev/null -c $A -b $A --data-urlencode csrf=$C -d 'email=admin@example.org&password=falsch' $B/admin/anmelden; done
C=$(csrf $A $B/admin/anmelden)
curl -s -c $A -b $A --data-urlencode csrf=$C --data-urlencode email=admin@example.org --data-urlencode password=$PW $B/admin/anmelden > "$T/p"
has "$T/p" "Zu viele Fehlversuche" "sixth try blocked even with the right password"
grep -q 'nvr_admin' $J; ok $? 0 "session cookie"
grep 'nvr_admin' $J | grep -q '/admin'; ok $? 0 "session cookie limited to /admin"

echo "== requests become members"
RID=$(curl -s -b $J "$B/admin/anfragen?zeigen=antraege" | grep -o '/admin/anfragen/[0-9]\+' | head -1 | grep -o '[0-9]*$')
curl -s -b $J -c $J $B/admin/anfragen/$RID > "$T/p"; has "$T/p" "Erika Muster" "application details"; has "$T/p" "Als Mitglied aufnehmen" "accept form"
C=$(csrf $J $B/admin/anfragen/$RID)
curl -s -o /dev/null -w '%{redirect_url}' -b $J -c $J --data-urlencode csrf=$C -d 'action=accept&welcome=1' --data-urlencode 'welcome_text=Willkommen an Bord, Erika.' $B/admin/anfragen/$RID > "$T/r"
has "$T/r" "/admin/mitglieder/" "accept leads to the new member"
sleep 1; ok "$(mail_link erika@example.org 'Willkommen an Bord')" "Willkommen an Bord" "welcome mail"
curl -s -b $J "$B/admin/mitglieder" > "$T/p"; has "$T/p" "Muster, Erika" "member listed"
ok "$(curl -s -b $J -c $J $B/admin/anfragen/$RID | grep -c 'Als Mitglied aufnehmen')" 0 "cannot accept twice"
MID=$(curl -s -b $J "$B/admin/anfragen?zeigen=nachrichten" | grep -o '/admin/anfragen/[0-9]\+' | head -1 | grep -o '[0-9]*$')
curl -s -b $J -c $J $B/admin/anfragen/$MID > "$T/p"; has "$T/p" '&lt;b&gt;x&lt;/b&gt;' "message text is escaped"
C=$(csrf $J $B/admin/anfragen/$MID); ok "$(code -b $J -c $J --data-urlencode csrf=$C -d action=delete $B/admin/anfragen/$MID)" 303 "delete request"
ok "$(code -b $J $B/admin/anfragen/$MID)" 303 "deleted request is gone"

echo "== members: import, search, export"
printf 'Nr;Vorname;Nachname;Firma;Straße;Hausnummer;PLZ;Ort;Telefon;E-Mail;Mitgliedsart;Eintritt;Newsletter\n100;Hans;Seemann;;Kai;1;18119;Rostock;0381 1;hans@example.org;Einzelmitglied;01.04.1998;ja\n101;;;Reederei Test GmbH;Hafen;2;18057;Rostock;;reederei@example.org;korporativ;2010;nein\n102;=HYPERLINK("x");Formel;;;;;;;keine-mail;;;\n;;;;;;;;;;;;\n' > "$T/m.csv"
C=$(csrf $J $B/admin/mitglieder/import)
curl -s -o /dev/null -b $J -c $J -F csrf=$C -F "file=@$T/m.csv;type=text/csv" $B/admin/mitglieder/import
curl -s -b $J $B/admin/mitglieder/import > "$T/p"; has "$T/p" "3 Mitglieder neu eingetragen" "import counts"; has "$T/p" "E-Mail-Adresse ungültig" "import notes"
curl -s -b $J "$B/admin/mitglieder?suche=reederei" > "$T/p"; has "$T/p" "Reederei Test GmbH" "search finds company"; hasnt "$T/p" "Seemann" "search filters"
curl -s -b $J $B/admin/mitglieder/export > "$T/e.csv"; has "$T/e.csv" "Seemann" "export"; has "$T/e.csv" "'=HYPERLINK" "export defuses formulas"
curl -s -b $J -c $J $B/admin/mitglieder/neu > /dev/null; C=$(csrf $J $B/admin/mitglieder/neu)
curl -s -b $J -c $J --data-urlencode csrf=$C -d 'first_name=X&number=100' $B/admin/mitglieder/neu > "$T/p"; has "$T/p" "schon vergeben" "duplicate member number refused"

echo "== board: portrait upload"
dc exec -T $SVC php -r '$i=imagecreatetruecolor(1200,900); imagefill($i,0,0,imagecolorallocate($i,40,90,160)); imagejpeg($i,"/tmp/p.jpg");' && dc exec -T $SVC cat /tmp/p.jpg > "$T/p.jpg"
printf 'GIF89a<?php echo 1; ?>' > "$T/evil.jpg"; printf '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>' > "$T/x.svg"
PID=$(curl -s -b $J $B/admin/vorstand | grep -o '/admin/vorstand/[0-9]\+' | head -1 | grep -o '[0-9]*$')
post_person() { C=$(csrf $J $B/admin/vorstand/$PID); curl -s -b $J -c $J -F csrf=$C -F section=vorstand -F 'title=M.Sc.' -F 'name=Dirk Kahnke' -F role=Vorsitzender -F email=dirk.kahnke@nv-rostock.de -F visible=1 "$@" $B/admin/vorstand/$PID; }
post_person -F "photo=@$T/evil.jpg;type=image/jpeg" > "$T/p"; has "$T/p" "JPG, PNG oder WebP" "disguised file refused"
post_person -F "photo=@$T/x.svg;type=image/svg+xml" > "$T/p"; has "$T/p" "JPG, PNG oder WebP" "SVG refused"
post_person -F "photo=@$T/p.jpg;type=image/jpeg" -o /dev/null
PHOTO=$(curl -s $B/vorstand/ | grep -o 'uploads/portraits/[a-f0-9]*\.webp' | head -1)
[ -n "$PHOTO" ]; ok $? 0 "portrait shown on the board page"
curl -s "$B/$PHOTO" -o "$T/w.webp"; ok "$(dc exec -T $SVC php -r "print_r(getimagesize('/site/public/$PHOTO')[0].'x'.getimagesize('/site/public/$PHOTO')[1]);")" "720x900" "portrait cut to 4:5"
C=$(csrf $J $B/admin/vorstand); curl -s -o /dev/null -b $J -c $J --data-urlencode csrf=$C -d "id=$PID&move=down" $B/admin/vorstand
curl -s $B/vorstand/ | grep -o '<h2>\(<small>[^<]*</small> \)\?[^<]*</h2>' | head -1 > "$T/p"; hasnt "$T/p" "Kahnke" "reordering changes who is first"
C=$(csrf $J $B/admin/vorstand); curl -s -o /dev/null -b $J -c $J --data-urlencode csrf=$C -d "id=$PID&move=up" $B/admin/vorstand
post_person -F remove_photo=1 -o /dev/null
dc exec -T $SVC sh -c "test -e /site/public/$PHOTO && echo still || echo gone" > "$T/r"; ok "$(cat $T/r)" gone "removed portrait file is deleted"

echo "== events and reports"
C=$(csrf $J $B/admin/termine/neu)
curl -s -o /dev/null -b $J -c $J --data-urlencode csrf=$C -d "date=$(date -d '+30 days' +%F)&time=18:30&title=Testvortrag Radar&type=Vortrag&place=Hörsaal&published=1" --data-urlencode 'text=Mit **Kapitän** und [Link](https://example.org)' $B/admin/termine/neu
curl -s $B/veranstaltungen/ > "$T/p"; has "$T/p" "Testvortrag Radar" "event on the website"; has "$T/p" "<strong>Kapitän</strong>" "markup rendered"
EID=$(grep -o '/veranstaltungen/[0-9]*\.ics' "$T/p" | head -1); curl -s "$B$EID" > "$T/ics"; has "$T/ics" "SUMMARY:Testvortrag Radar" "calendar file"
C=$(csrf $J $B/admin/termine/neu)
curl -s -o /dev/null -b $J -c $J --data-urlencode csrf=$C -d "date=$(date -d '+60 days' +%F)&month_only=1&title=Ausfahrt ohne Tag&published=1" $B/admin/termine/neu
curl -s $B/veranstaltungen/ > "$T/p"; has "$T/p" "Ausfahrt ohne Tag" "month-only event"
C=$(csrf $J $B/admin/berichte/neu)
curl -s -o /dev/null -b $J -c $J -F csrf=$C -F "date=$(date +%F)" -F 'title=Test über Radar & Co' -F 'teaser=Kurz' -F 'body=Erster Absatz.

- Punkt <script>' -F published=1 -F "images[]=@$T/p.jpg;type=image/jpeg" -F "images[]=@$T/evil.jpg;type=image/jpeg" $B/admin/berichte/neu
ok "$(curl -s $B/neuigkeiten/ | grep -c 'Test über Radar')" 0 "report with a bad picture is not saved"
C=$(csrf $J $B/admin/berichte/neu)
curl -s -o /dev/null -b $J -c $J -F csrf=$C -F "date=$(date +%F)" -F 'title=Test über Radar & Co' -F 'teaser=Kurz' -F 'body=Erster Absatz.

- Punkt <script>' -F published=1 -F "images[]=@$T/p.jpg;type=image/jpeg" $B/admin/berichte/neu
URL=$(curl -s $B/neuigkeiten/ | grep -o '/[0-9]\{4\}/[0-9][0-9]/[0-9][0-9]/test-ueber-radar-co/' | head -1); ok "$URL" "/$(date +%Y/%m/%d)/test-ueber-radar-co/" "new report is the lead story"
curl -s "$B$URL" > "$T/p"; has "$T/p" "&lt;script&gt;" "report text escaped"; has "$T/p" "uploads/news/" "report picture"

echo "== roles"
C=$(csrf $J $B/admin/benutzer/neu)
curl -s -L -b $J -c $J --data-urlencode csrf=$C -d 'name=Test Redaktion&email=redaktion@example.org&role=redaktion' $B/admin/benutzer/neu > "$T/p"
INV=$(grep -o 'http://[^"]*/admin/passwort/[a-f0-9]*' "$T/p" | head -1); [ -n "$INV" ]; ok $? 0 "invitation link shown once"
R=$T/red.jar; C=$(csrf $R "$INV"); PW2=$(head -c 24 /dev/urandom | base64 | tr -dc 'A-Za-z0-9' | head -c 20)
ok "$(code -b $R -c $R --data-urlencode csrf=$C --data-urlencode password=$PW2 --data-urlencode repeat=$PW2 "$INV")" 303 "invited person sets a password"
ok "$(code -b $R "$INV")" 200 "used link"; curl -s -b $R "$INV" | grep -q 'Link abgelaufen'; ok $? 0 "invitation works only once"
for p in anfragen mitglieder mitglieder/export benutzer newsletter/empfaenger; do ok "$(code -b $R $B/admin/$p)" 403 "editor blocked from $p"; done
for p in vorstand termine berichte newsletter; do ok "$(code -b $R $B/admin/$p)" 200 "editor may open $p"; done
curl -s -b $R $B/admin/ > "$T/p"; hasnt "$T/p" "Erika" "editor dashboard shows no member data"

echo "== newsletter sending and unsubscribe"
curl -s -X DELETE "$M/messages" >/dev/null
C=$(csrf $J $B/admin/newsletter/neu)
curl -s -o /dev/null -b $J -c $J --data-urlencode csrf=$C -d 'subject=Test-Newsletter Dezember&audience=newsletter&action=save' --data-urlencode 'body=Moin,

**fett** und [Termine](/veranstaltungen/)' $B/admin/newsletter/neu
NID=$(curl -s -b $J $B/admin/newsletter | grep -o '/admin/newsletter/[0-9]\+' | head -1 | grep -o '[0-9]*$')
curl -s -b $J $B/admin/newsletter/$NID/senden > "$T/p"; has "$T/p" "an 3 Adressen" "recipients: 2 members who want it + 1 subscriber, deduplicated"
C=$(csrf $J $B/admin/newsletter/$NID/senden); curl -s -o /dev/null -b $J -c $J --data-urlencode csrf=$C -d action=start $B/admin/newsletter/$NID/senden
C=$(csrf $J $B/admin/newsletter/$NID/senden)
curl -s -b $J -c $J -H 'Accept: application/json' --data-urlencode csrf=$C -d action=batch $B/admin/newsletter/$NID/senden > "$T/j"; has "$T/j" '"done":true' "batch sends everything"
sleep 1; ok "$(mails | python3 -c "import json,sys; print(sum(m['Subject']=='Test-Newsletter Dezember' for m in json.load(sys.stdin)['messages']))")" 3 "three newsletters in the mailbox"
ID=$(mails | python3 -c "import json,sys; print(next(m['ID'] for m in json.load(sys.stdin)['messages'] if m['To'][0]['Address']=='leserin@example.org'))")
curl -s "$M/message/$ID/headers" > "$T/h"; has "$T/h" "List-Unsubscribe-Post" "one-click unsubscribe header"
curl -s "$M/message/$ID" > "$T/m"; has "$T/m" "$B/veranstaltungen/" "relative links become absolute"
C=$(csrf $J $B/admin/newsletter/$NID/senden); curl -s -o /dev/null -b $J -c $J --data-urlencode csrf=$C -d action=batch $B/admin/newsletter/$NID/senden
sleep 1; ok "$(mails | python3 -c "import json,sys; print(sum(m['Subject']=='Test-Newsletter Dezember' for m in json.load(sys.stdin)['messages']))")" 3 "never sent twice"
OUT=$(python3 -c "import json,sys,re; print(re.findall(r'http://[^ \n]*/newsletter/abmelden/[a-f0-9]+/', json.load(open('$T/m'))['Text'])[0])")
curl -s -X POST -d 'List-Unsubscribe=One-Click' "$OUT" | grep -q 'Abgemeldet'; ok $? 0 "unsubscribe"
C=$(csrf $J $B/admin/newsletter/neu)
curl -s -o /dev/null -b $J -c $J --data-urlencode csrf=$C -d 'subject=Zweiter&audience=newsletter&action=save&body=x' $B/admin/newsletter/neu
N2=$(curl -s -b $J $B/admin/newsletter | grep -o '/admin/newsletter/[0-9]\+' | head -1 | grep -o '[0-9]*$')
curl -s -b $J $B/admin/newsletter/$N2/senden > "$T/p"; has "$T/p" "an 2 Adressen" "unsubscribed address is left out"

echo "== password reset and sign-out"
curl -s -X DELETE "$M/messages" >/dev/null
C=$(csrf $A $B/admin/passwort-vergessen); curl -s -o /dev/null -b $A -c $A --data-urlencode csrf=$C -d email=redaktion@example.org $B/admin/passwort-vergessen
sleep 1; RES=$(mail_link redaktion@example.org 'http://[^ ]*/admin/passwort/[a-f0-9]+'); [ -n "$RES" ]; ok $? 0 "reset mail"
C=$(csrf $A $B/admin/passwort-vergessen); curl -s -b $A -c $A --data-urlencode csrf=$C -d email=niemand@example.org $B/admin/passwort-vergessen > "$T/p"; has "$T/p" "Wenn es zu dieser Adresse" "same answer for unknown address"
C=$(csrf $R $B/admin/); ok "$(code -b $R -c $R --data-urlencode csrf=$C $B/admin/abmelden)" 303 "sign out"
ok "$(code -b $R $B/admin/vorstand)" 303 "signed out for real"
# KEEP=/path/jar.txt keeps the admin session for screenshots.
[ -n "${KEEP:-}" ] && cp "$J" "$KEEP"

echo
echo "$pass passed, $fail failed"
[ "$fail" = 0 ]
