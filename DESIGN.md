---
name: Nautischer Verein Rostock e.V.
description: White lettering and metallic gold on the club navy #000080.
colors:
  main: "#000080"
  accent: "#d4af37"
  light: "#7373b3"
  dark: "#000080"
  deep: "#0d0d8f"
  white: "#ffffff"
typography:
  name:
    fontFamily: "Instrument Serif, Georgia, serif"
    fontSize: "min(28cqh, 15.5cqw)"
    fontWeight: 400
    lineHeight: .8
    letterSpacing: "-.012em"
  display:
    fontFamily: "Manrope, sans-serif"
    fontSize: "clamp(4rem, 6.85vw, 7.5rem)"
    fontWeight: 520
    lineHeight: 1.015
    letterSpacing: "-.04em"
  section:
    fontFamily: "Manrope, sans-serif"
    fontSize: "clamp(2.25rem, 4vw, 4.5rem)"
    fontWeight: 550
    lineHeight: 1.05
    letterSpacing: "-.04em"
  title:
    fontFamily: "Manrope, sans-serif"
    fontSize: "clamp(1.375rem, 2vw, 2.25rem)"
    fontWeight: 520
    lineHeight: 1.55
  lead:
    fontFamily: "Manrope, sans-serif"
    fontSize: "clamp(1.125rem, 1.51vw, 1.5rem)"
    fontWeight: 400
    lineHeight: 1.65
  body:
    fontFamily: "Manrope, sans-serif"
    fontSize: "1rem"
    fontWeight: 400
    lineHeight: 1.55
  action:
    fontFamily: "Manrope, sans-serif"
    fontSize: "1rem"
    fontWeight: 640
    lineHeight: 1.55
  date:
    fontFamily: "Manrope, sans-serif"
    fontSize: ".875rem"
    fontWeight: 500
    lineHeight: 1.55
rounded:
  pill: "100px"
  subnav: "20px"
  menu: "24px"
  circle: "50%"
spacing:
  3xs: "2px"
  2xs: "4px"
  xs: "8px"
  sm: "12px"
  md: "16px"
  lg: "24px"
  xl: "40px"
  2xl: "64px"
  3xl: "96px"
  gap-columns: "32px"
  gutter: "clamp(40px, 7vw, 124px)"
  section-gap: "clamp(88px, 8.5vw, 144px)"
components:
  button:
    backgroundColor: "{colors.accent}"
    textColor: "{colors.dark}"
    typography: "{typography.action}"
    rounded: "{rounded.pill}"
    padding: "12px 24px"
  button-join:
    backgroundColor: "{colors.accent}"
    textColor: "{colors.dark}"
    rounded: "{rounded.pill}"
    padding: "12px 24px"
  button-explore:
    backgroundColor: "{colors.accent}"
    textColor: "{colors.dark}"
    typography: "{typography.action}"
    rounded: "{rounded.pill}"
    padding: "12px 24px"
  bar:
    backgroundColor: "{colors.deep}"
    textColor: "{colors.white}"
    rounded: "{rounded.pill}"
    padding: "8px 16px 8px 24px"
  bar-solid:
    backgroundColor: "{colors.dark}"
  image-control:
    backgroundColor: "{colors.dark}"
    textColor: "{colors.white}"
    rounded: "{rounded.circle}"
    size: "48px"
  image-control-hover:
    backgroundColor: "{colors.white}"
    textColor: "{colors.dark}"
  image-control-disabled:
    backgroundColor: "{colors.dark}"
    textColor: "{colors.light}"
  news-row:
    textColor: "{colors.dark}"
    padding: "24px 0"
  disclosure:
    textColor: "{colors.dark}"
    padding: "20px 0"
  text-link:
    typography: "{typography.action}"
  fees:
    backgroundColor: "{colors.dark}"
    textColor: "{colors.white}"
    width: "100%"
---
# Design System: Nautischer Verein Rostock e.V.

## Overview

**Creative North Star: "Warnemünde at dusk"**

The club name sits against open sky, with the supplied compass and wordmark in white above it.

Below the waterline, generous margins and fine rules give reports and figures room to breathe. The dark blue of the approach returns behind the membership table and deepens in the footer.

**Key Characteristics**

- White Manrope lettering against a muted dark blue
- Gold actions with dark ink on every surface, with fine directional arrows
- Full-width colour bands and square-edged photographs

## Colors

The brand guide sets two colours, navy #000080 and white; metallic gold is kept as the accent. Every neutral is a tint or shade of the navy. `public/tokens.css` defines them; the admin area (`public/admin/admin.css`) and the newsletter e-mail (`app/mail.php`) use the same values.

| Role | Hex | Use |
|---|---|---|
| `night` / `dark` | #000080 | Page headers, membership section, footer |
| `bar-blue` / `deep` | #0d0d8f | Navigation bar, portrait tiles, admin primary buttons |
| `abyss` | #000050 | Deepest shade in the hero |
| `accent` (gold) | #d4af37 | Buttons with `accent-ink` #000080, current page, initials, highlights on dark |
| `ink` | #00004d | Text on light surfaces |
| `muted` | #4d4d80 | Secondary text |
| `paper` / `paper-2` | #ffffff / #f0f0f8 | Light backgrounds |
| `rule` | #d1d1e8 | Hairlines |
| `main` / `focus` | #000080 | Focus outlines and step numbers on light surfaces |
| `light` | #7373b3 | Field outlines (4.3:1 on white) |
| `mist`, `quiet` | #e4e4f5, #c2c2e0 | Light text on dark surfaces |

- Gold is metallic, never flat on large surfaces: `--gold-metal` (a sheen from #b8912f through #fff0b0) fills buttons, the image progress bar, the current-page underline and initials; the sheen slides across a button on hover. Thin lines and small icons use `--gold-bright` #e8c766.
- Buttons are gold with navy ink everywhere (7.6:1). Gold as text works only on navy (7.6:1), never on white (2.1:1).
- Supporting links keep the colour of the surrounding text with an underline.
- Light mode only: the site sets `color-scheme: light` and ignores the visitor's dark-mode preference. Navy sections carry the dark moments.

## Typography

The embedded Manrope variable font carries every role with a sans-serif fallback. Fluid sizes scale independently.

- **Display** sets the two-line club name. At 40rem and below, it scales to 11vw.
- **Section** sets the largest section heading. Longer headings use smaller fluid sizes with the same tight tracking.
- **Title** sets the annual fee caption. **Lead** sets explanatory paragraphs up to 55ch wide. The shorter hero introduction uses a tighter line height (1.52).
- **Body** covers supporting details. **Action** distinguishes links and buttons. **Date** keeps report dates quiet.

## Layout

Centre content within 1720px including the gutters. Use five columns for headings and seven for detail, with a 32px gap. Training pairs a photograph and text in equal halves.

The bar tightens at 75rem. At 66rem the menu collapses and the main split becomes four to five. Gutters narrow to 24px at 60rem. At 53rem sections stack and the ferry moves below the introduction. At 40rem gutters become 6% and section padding drops to 72px. The brand shrinks again at 23rem. At 22rem only the compass remains.

Inner pages open with a dark header (`page-head`): title, short introduction and, where a photograph adds something, the picture fading in from the right (`backdrop`). Pages without a telling picture use `plain`. Photographs move below the text at 53rem.

## Elevation & Depth

Use tonal changes and thin borders without shadows. The fixed bar deepens to `dark` when the page header leaves view. Fades at the image edges keep white text legible.

## Shapes

Reserve full rounding for the bar and actions. Use circles for image controls and softer corners for menu panels. Keep photographs, tables and news rows square. Draw arrows with rounded strokes (1.65 units in a 24-unit view box).

## Components

- **Opening** plays the club's logo film (`assets/intro.webm` / `.mp4`, made from the supplied GIF) once per browser session on the brand navy. When it ends, the compass and the lettering take the film's place and glide into the bar's brand. Skipped when the visitor prefers reduced motion; it clears itself after seven seconds if scripts fail.
- **Navigation** floats 24px from the top on desktop. Keep the brand left and the joining action right. Links turn gold on hover. The current page carries a gold underline. Escape closes the innermost open menu and restores focus.
- **Actions** pair a label with an arrow. The application, header and discovery links have minimum desktop heights of 52px, 48px and 54px respectively. Brighten on hover, darken on press and inset a 3px focus outline.
- **Image controls** step through views manually with buttons or left and right arrow keys. The location updates with the scene. The rings fill white on hover. At 40rem hide the counter and shrink controls to 44px.
- **News rows** place a date above the headline with one arrow spanning both lines. Underline the headline on hover. Supporting text links thicken their underline on hover.
- **Disclosures** place a plus opposite the label. Opening removes the vertical stroke. Keep the board between fine rules.
- **Fees** align categories left and unbroken amounts right. Separate rows with translucent lines and 20px vertical padding.

- **Dates** group by year, with day and time left, title and description in the middle, type and place right.
- **Forms** use 52px fields with a 12px radius and a `light` outline. Labels sit above, optional fields say so. After sending, a calm panel with an action-coloured left edge replaces the form. Errors sit above the form in a 2px outlined box and mark the fields concerned.
- **Board** shows portraits at 4:5. The chair takes the full width, portrait left and name large; the other board members follow four in a row (two on tablets and phones). Academic titles sit on their own small line above the name, the function above that in small capitals. Without a photo, a deep-blue tile shows the initials in the accent colour. Beirat and Kassenprüfer are compact ruled rows with 52px round portraits.
- **Newsletter sign-up** is a single bordered panel: one e-mail field and the button side by side, wrapping on phones.

## Administration

The admin area (`public/admin/admin.css`) uses the same palette and Manrope at 15px, but quieter: a `dark` sidebar with the current section marked by an accent bar, white cards with 10px radius on a pale blue-grey page, tables with uppercase column labels. Primary buttons are navy (`deep`) with a gold icon, destructive ones red outline and always ask once more. On screens under 900px the sidebar becomes a top bar with a sideways-scrolling menu. Status badges: blue for new, amber for in progress, green for done or accepted, grey for closed.

## Do's and Don'ts

### Do:

- **Do** keep the supplied compass and wordmark together above 22rem.
- **Do** preserve a 2px focus outline with 2px offset on ordinary links and controls.
- **Do** respect reduced motion for image fades and scrolling.

### Don't:

- **Don't** run the club name across the illuminated hull.
- **Don't** autoplay the harbour views.
- **Don't** turn the ruled news list or fee table into raised cards.
