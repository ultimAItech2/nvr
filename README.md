# Nautischer Verein Rostock

Website of the Nautischer Verein Rostock e.V. with an administration area. Plain PHP 8 and SQLite, no framework and no build step, so it runs on the club's All-Inkl shared hosting as it is.

| Folder | Content | Reachable from the web |
|---|---|---|
| `public/` | Web root: `index.php`, styles, scripts, pictures, `uploads/` | yes |
| `app/` | Code, page templates (`views/site`), starting content (`seed/`) | no |
| `data/` | Database `nvr.sqlite`, `config.php`, a secret key. Created on first use | no |
| `dev/`, `tests/` | Local test server and the end-to-end test | no |
| `archive/` | The earlier static version, packed | no |

`app/`, `data/`, `dev/`, `tests/` and `archive/` each hold an `.htaccess` that blocks all access, in case they ever end up inside the web root.

## Administration

Open `/admin/`. Two roles:

- **Verwaltung** sees everything: Anfragen (applications and contact messages), Mitglieder, Zugänge, newsletter recipients.
- **Redaktion** maintains Vorstand, Termine, Berichte and writes newsletters, but sees no personal data of members or applicants.

What each area does:

- **Anfragen**: everything sent through the contact and membership forms. A membership application becomes a member with one click (next free number, joined today), optionally with a welcome e-mail. Add notes, set a status, delete finished requests.
- **Mitglieder**: search and filter, edit, export as CSV for Excel, import an existing list (first row with column names such as Nachname, Vorname, E-Mail, Eintritt). An existing member number updates that member.
- **Vorstand**: board, Beirat and Kassenprüfer. Upload a portrait, choose the 4:5 crop by dragging and zooming, change the order, hide people temporarily. The first board member is shown large on the website.
- **Termine**: upcoming and past events. "Der genaue Tag steht noch nicht fest" shows only the month. Upcoming events get a calendar download on the website.
- **Berichte**: reports with several pictures and a cover picture. Changing the date or address keeps links from events intact.
- **Newsletter**: write, test to yourself, preview, then send. Goes to members who want it plus confirmed sign-ups from the website, each address once. "Vereinsmitteilung" goes to all active members with an e-mail address. Sending runs in batches of ten while the page is open and can be resumed. Every newsletter has an unsubscribe link (also one-click in mail programs).
- **Zugänge**: invite people by e-mail. The invitation link sets the password and is valid for seven days. Forgotten passwords: link on the login page, valid one hour.

Text fields use a small format: blank line for a new paragraph, `**bold**`, `[link text](https://…)`, lines starting with `- ` for a list, `## ` for a heading.

## Run it locally

Needs Docker. From this folder:

    docker compose -f dev/compose.yaml up -d web mail

- Website: http://127.0.0.1:48170/
- Administration: http://127.0.0.1:48170/admin/
- Test mailbox (every e-mail the site sends ends up here, nothing leaves the computer): http://127.0.0.1:48171/

On the first visit to `/admin/` you create the first account. The page asks for a setup code, which is in `data/einrichtungscode.txt`. The file disappears once the account exists.

The database starts with the content of the previous website (board, events, reports). The member list starts empty on purpose: import the real list in the administration.

To start over, stop the server and delete `data/nvr.sqlite` and `data/key`.

## Running on Vercel

The whole site, forms and administration included, runs on Vercel (team ultimAItech, project `nvr`, https://nvr-nine.vercel.app). The same code runs there as on shared hosting; only where data is kept differs:

| | Shared hosting | Vercel |
|---|---|---|
| PHP | Apache, `public/index.php` | community runtime `vercel-php`, `api/index.php` loads `public/index.php` |
| Database | SQLite `data/nvr.sqlite` | Neon Postgres (`DATABASE_URL`), tables from `app/schema_pg.sql` |
| Uploaded pictures | `public/uploads/` | Vercel Blob store `nvr-uploads` (`BLOB_READ_WRITE_TOKEN`) |
| Admin sign-ins | PHP session files | table `sessions` |
| Secret key, setup code | `data/key`, `data/einrichtungscode.txt` | environment variables `NVR_KEY`, `NVR_SETUP_CODE` |

`vercel.json` copies `public/` (without `index.php` and `uploads/`) as static files and sends every other address to `api/index.php`. `.vercelignore` keeps the local database, secrets, tests and old copies out of the upload. `DATABASE_URL` and `BLOB_READ_WRITE_TOKEN` came with the Neon and Blob integrations.

Environment variables of the project (Settings › Environment Variables):

- `NVR_URL`: address used in e-mail links, now `https://nvr-nine.vercel.app`. Change it when the domain moves.
- `NVR_MAIL`: **required for any e-mail** (notifications, invitations, password reset, newsletter), e.g. `smtps://info%40nv-rostock.de:PASSWORT@w01ee58f.kasserver.com:465`. Vercel has no mail server of its own. Add it with `vercel env add NVR_MAIL production --sensitive`.
- Optional: `NVR_NOTIFY`, `NVR_FROM`, `NVR_FROM_NAME`, otherwise the values in `app/config.example.php`.
- `NVR_KEY`, `NVR_SETUP_CODE`: set once, keep them. The setup code is also in the local, untracked file `data/einrichtungscode-vercel.txt`.

Deploy: `vercel deploy --prod` from this folder. Vercel accepts at most 4.5 MB per request, so pictures there are limited to 4 MB each.

Test both databases locally: `bash tests/smoke.sh` (SQLite) and `SVC=test-pg bash tests/smoke.sh` (Postgres, service `test-pg` in `dev/compose.yaml`).

## Static pages (no longer served by Vercel)

    bash dev/build-static.sh / static

Writes the public pages into `static/` with root links and forms that only show a note. Vercel served this folder before the full site moved there; it is kept as a plain copy.

## Static preview on GitHub Pages

    bash dev/build-static.sh

Copies the public pages from the local server into `static-preview/` with links for https://ultimaitech2.github.io/nvr/. Forms show a note instead of sending; the administration is not included. Publish the folder on the `gh-pages` branch.

## Tests

    bash tests/smoke.sh

Starts a second server with a throwaway database (port 48172) and checks 96 things over HTTP: every page, blocked files, forms, spam trap, newsletter sign-up and confirmation, first-time setup, login limit, form tokens, roles, applications becoming members, CSV import and export, upload checks (disguised and SVG files are refused), events, reports, sending a newsletter without duplicates, unsubscribing, password reset. Pictures it uploads are removed afterwards.

## Publishing on All-Inkl

Requirements: PHP 8.1 or newer with the extensions `pdo_sqlite`, `gd` (with WebP) and `mbstring`. All three are standard at All-Inkl. Set the PHP version in KAS under *Tools › PHP-Einstellungen*.

1. **Back up the current WordPress site** (KAS › Tools › Backup, or download its folder and database).
2. **Upload** `app/`, `public/` and the empty `data/` folder (with its `.htaccess`) by FTP into a new folder, for example `/nvr/`. Not needed on the server: `dev/`, `tests/`, `archive/`, the Markdown files, hidden folders.
3. **Point the domain at `public/`**: KAS › Domain › nv-rostock.de › Bearbeiten › Pfad: `/nvr/public/`. Keep "SSL" on. Now `app/` and `data/` lie outside the web root.
4. **Mail settings**: copy `app/config.example.php` to `data/config.php`. Sending through the club mailbox is most reliable:

       'mail' => 'smtps://info%40nv-rostock.de:PASSWORT@w01ee58f.kasserver.com:465',

   Write `@` in the user name as `%40`, and URL-encode special characters in the password. Without this line the site uses PHP's own mail function.
5. **Open https://nv-rostock.de/admin/**, read the setup code from `data/einrichtungscode.txt` (FTP) and create the first account. Then invite the others under *Zugänge*.
6. **Try it once**: send the contact form, apply for membership with your own address, sign up for the newsletter, send a newsletter test to yourself.
7. Import the member list under *Mitglieder › Import*.

At All-Inkl, PHP runs as the FTP user, so `data/` and `public/uploads/` are writable without changing permissions. If a save fails with a message about write permissions, set these two folders to 755.

**Backups**: everything changeable lives in `data/nvr.sqlite` and `public/uploads/`. Download both regularly; All-Inkl's own backups include them too.

## Before going live

- Have the club check the privacy text on `/impressum/` (it now describes the forms, member administration, newsletter and abuse protection).
- Confirm picture rights and the consent of the people shown (see [SOURCES.md](SOURCES.md)), and ask board members for consent before uploading their portraits.
- Phone number: the site shows +49 381 9698 4576; the old site's telephone link used a different number.
- Delete finished requests and former members' data in line with the club's retention rules.

Design notes: [DESIGN.md](DESIGN.md). Product notes: [PRODUCT.md](PRODUCT.md). Picture sources: [SOURCES.md](SOURCES.md).
