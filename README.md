# nv-rostock.de

Website of the Nautischer Verein Rostock e.V., built with [Eleventy](https://www.11ty.dev/) as a static site. German at `/`, English at `/en/`. Old URLs from the WordPress site (`/verein/`, `/mitglied-werden/`, `/2024/12/03/besuch-aus-monaco/` and so on) are kept.

## Work on it

```bash
npm install
npm start          # http://localhost:8080, rebuilds on save
npm run build      # writes the site to _site/
```

Node 20 or newer. The first build converts every photo to AVIF, WebP and JPEG and takes a few minutes; later builds reuse the results.

## Everyday edits

| What | Where |
| --- | --- |
| Announce an event | `src/_data/events.js`, add an entry to `upcoming` (the format is described at the top of the file). The home page and the events page pick it up; the first upcoming entry is highlighted. Move it to `past` afterwards. |
| Write a news post | Add `src/posts/YYYY-MM-DD-slug.md`. Copy the front matter of an existing post: `title`, `date`, `permalink`, a one-sentence `summary`, and optional `images` (files in `src/assets/img/src/`, each with an `alt` text; set `doc: true` for posters so they keep their colours). |
| Board members | `src/_data/board.js` |
| E-mail, bank details, register, social links | `src/_data/site.js` |
| Navigation and footer labels | `src/_data/i18n.js` |
| Page texts | The front matter (`c:`) of each page in `src/` and `src/en/`. The markup lives in `src/_includes/pages/`, shared by both languages. |
| Colours, type, spacing | `src/assets/css/tokens.css` (see `DESIGN.md`) |

## Forms

The contact and membership forms validate in the browser. While `formEndpoint` in `src/_data/site.js` is empty, sending opens the visitor's e-mail program with the message prepared for info@nv-rostock.de, and the page says so. To receive submissions directly, set `formEndpoint` to the URL of a form service (Formspree, Netlify Forms, a small script on the club's server) that accepts a `POST` of form data and answers with a 2xx status.

## Deploy

Upload the contents of `_site/` to any static host. `404.html`, `sitemap.xml`, `feed.xml` and `robots.txt` are generated.
