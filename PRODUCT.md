# Product


## Platform

web

## Stack

Static site built with Eleventy 3 (Nunjucks templates, Markdown posts), self-hosted fonts, responsive images generated at build time with @11ty/eleventy-img. Hostable on any static host. Chosen by the board's representative on 2026-12-11 over a WordPress theme and a design-only prototype.

## Users

- **Maritime professionals in the Rostock region**: nautical officers, marine engineers, pilots, people from the maritime industry, authorities and research. They look for the next talk, decide whether membership is worth it, and check who runs the association.
- **Students and trainees** in nautical and marine engineering (Hochschule Wismar, Bereich Seefahrt Warnemünde). Membership is free for them; the seamanship programme on the fire-fighting boat FLB 40-3 prepares them for their first internship at sea.
- **Partners, industry and politics**: companies, authorities and other associations who judge whether the club is a credible voice for shipping in Rostock, and corporate members (75 € a year).
- **International visitors** (guests, speakers, partner organisations), served by English versions of the main pages.

## Product Purpose

The Nautischer Verein Rostock e.V. (founded 1990) is the regional association of the Deutscher Nautischer Verein (DNV). It is a home and community for people from the maritime economy, nautical officers, marine engineers and everyone who cares about shipping, the sea and the coast. The site exists so that visitors come to the talks, join the association, and see it as a serious, well-connected voice. Success: more members (especially students and corporate members), fuller club evenings, and partners who take the association seriously.

## Positioning

The only nautical association rooted in Rostock and Warnemünde: monthly expert talks followed by open discussion, the annual Nautisches Essen with the maritime industry and local politics, active work in the DNV's Ständiger Fachausschuss that carries regional expertise into political decision-making, and hands-on seamanship training for students aboard the traditional fire-fighting boat FLB 40-3.

## Operating Context

- Club evenings with a talk (Vereinsabend), the Nautisches Essen, partner events (Schifffahrtskolleg Warnemünde, Lotsenkonferenz, BSH open day, Aktionswochen Rostock Maritim, Rostocker Blaulichttag).
- Events are open to everyone with an interest in nautical matters, members or not.
- Contact by e-mail (info@nv-rostock.de); Instagram @nautischer_verein_rostock.
- Membership by application form; fees by bank transfer.

## Capabilities and Constraints

- Pages: home, about, board, membership, join form, events, news (12 posts, 2024 to 2026), seamanship programme, contact, legal notice (Impressum). German is primary; English versions of the main pages; news posts stay German.
- Keep the old URLs (`/verein/`, `/vorstand/`, `/mitgliedschaft/`, `/mitglied-werden/`, `/neuigkeiten/`, `/veranstaltungen/`, `/seemannschaft-lernen/`, `/kontakt/`, `/impressum/`, `/YYYY/MM/DD/slug/`) so links and search results keep working.
- Forms (contact, join) have no server endpoint yet. Until one is configured, submitting opens the visitor's e-mail program with the message prepared for info@nv-rostock.de; nothing claims to have been sent.
- **Undecided:** dates of upcoming events (the old events page lists none); a form endpoint; a privacy policy page beyond the Impressum's data paragraph.

## Brand Commitments

- Name: Nautischer Verein Rostock e.V. (short: NV Rostock, N.V. Rostock).
- Logo: the blue lighthouse mark "N.V. Rostock" (`src/assets/img/src/Logo-blau-neu.png`, 192 × 259 px raster only; never redraw it).
- Colours from the existing site: blue `#02569b`, signal yellow `#f5df4e`.
- Voice: formal German "Sie"; factual, warm, no hype.

## Evidence on Hand

- Real photographs from club events 2024 to 2026 (`src/assets/img/src/`): club evenings, the Nautisches Essen 2026 at AIDA Cruises, FLB 40-3 (deck, bridge, engine room), conferences in Warnemünde. All photographs on the site are the club's own; the hero is the FLB 40-3 at its quay in Rostock.
- Membership fees: 30 € single, free in training or study, 75 € corporate (clubs, organisations, companies).
- Board, advisory council and auditor names and e-mail addresses (Vorstand page).
- Statutes PDF (`src/assets/docs/Sz_NVHRO.pdf`), Schifffahrtskolleg 2024 programme PDF.
- **Absent, never invent:** member counts, testimonials, partner logos, upcoming event dates.

## Product Principles

1. Show the real club: its evenings, its people, its boat, its harbour.
2. Every fact once, in the place it does work; no invented numbers or quotes.
3. Make joining and attending obvious from every page.
4. Read as an international, professional association, in German and English.

## Accessibility & Inclusion

WCAG 2.2 AA: keyboard navigation, visible focus, 4.5:1 text contrast, reduced-motion support, forms with visible labels. Audience skews older: body text 17px or larger, generous line height.
