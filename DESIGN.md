# Design system: Nautischer Verein Rostock

The site should feel like a serious maritime institution with a working club behind it: a harbour chart's clarity, the club's own blue, one signal yellow. Nothing moves for effect. Photographs of real evenings, boats and people carry the warmth.

All values live in `src/assets/css/tokens.css`. Components and pages use only these tokens; no colour or font literal appears below the token block.

## Colour

| Token | Value | Use |
| --- | --- | --- |
| `--color-paper` | oklch(98.4% 0.003 245) | Page background |
| `--color-paper-2` | oklch(95.4% 0.007 245) | Wells (alternate sections), inputs, footer |
| `--color-paper-3` | oklch(91.6% 0.011 245) | Hover on wells and inputs, tags |
| `--color-ink` | oklch(21% 0.04 255) | Text, primary buttons, heavy rules |
| `--color-ink-2` | oklch(33% 0.045 255) | Secondary text, button hover |
| `--color-muted` | oklch(46% 0.03 255) | Captions, metadata (AA on paper and paper-2) |
| `--color-rule` | oklch(87% 0.012 245) | Hairline rules between rows |
| `--color-field` / `--color-accent` | oklch(45% 0.132 251.6), the club blue #02569b | The one full-bleed blue band per page (membership, support); link hover; current nav item |
| `--color-mark` | oklch(89.7% 0.16 100.5), the club yellow #f5df4e | Signal only: the primary button (joining, sending a form), the next real event row, the active step. Never text on paper. |
| `--color-duotone` / `--color-duotone-tint` | oklch(31% 0.1 253) / oklch(87% 0.05 247) | The two ends of the photo duotone: shadows and highlights. |

Rules: one blue field section per page at most. Yellow is the action to take; an empty placeholder never wears it. On the blue field, text switches to paper; the yellow button stays yellow.

## Type

- Display: Radio Canada Big (variable, 400 to 700), self-hosted. Headings at weight 700, tight tracking (−0.02 to −0.042em), one colour.
- Body: Radio Canada (variable), 17px base (`--text-md`), line height 1.55 to 1.7 in prose.
- Scale tokens: `--text-poster` (home headline only), `--text-display` (page titles), `--text-section` (h2), `--text-title` (h3, row titles), `--text-lead`.
- Labels, dates, tags and nav are body face, sentence case, never tracked capitals.

## Layout

- Container 1440px, gutters 64px (24px on phones), 12 columns with 32px gaps; grids use `minmax(0, 1fr)`.
- Section rhythm: 112px (`--section-gap`), 96px small, 144px large.
- Radius 0 everywhere. Hairline rules only for rows and tables; a 2px ink rule opens every list.
- Compositions: a full-width photo hero with the headline below it on the home pages, a text-only title block on inner pages, dated rows (programme, archive), feature stack (sticky steps beside photographs), rows on a well, tiers on the blue field, split (photo and text), three-column news.

## Photographs

All photographs are rendered as a deep-blue duotone (grayscale and brightened, shadows lifted to `--color-duotone`, everything multiplied by `--color-duotone-tint`), so phone snapshots from club evenings sit together as one set and read as the club's colour. Posters and programmes (`doc: true`) keep their own colours. Every photo has written alt text and, on content pages, a caption with what and when.

## Controls

- Primary button: yellow block with ink text, 52px tall, no radius, the same on paper and on the blue field. One primary style site-wide; the header join link is its compact form.
- Text link with underline (`.link`) for secondary actions.
- Menu button (narrow screens): ink block, reads "Menü" or "Schließen".
- Every control has hover, active, focus-visible (2px outline), disabled and busy states.
- Forms: labels above inputs, paper-2 fields with a bottom border, errors in text below the field (`aria-invalid`, `:user-invalid`), status messages in a `role="status"` line.

## Motion

Colour and opacity transitions under 200ms; the mobile menu fades in. Nothing else moves. Everything respects `prefers-reduced-motion`.
