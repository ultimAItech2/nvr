// Veranstaltungen / events.
//
// To announce an event, add it to `upcoming` (dates as YYYY-MM-DD, time as text):
//   {
//     date: "2027-02-11", time: "18:00",
//     title: { de: "Vortrag: …", en: "Talk: …" },
//     speaker: "Name, Organisation",
//     place: { de: "Ort", en: "Place" },
//     kind: "club" | "partner",
//     url: "/2027/02/12/beitrag/"   // optional: a news post or the partner's page
//   }
// Past events stay in `past`; the newest first.

export default {
  upcoming: [],

  past: [
    {
      date: "2026-03-01", precision: "month",
      title: { de: "Nautisches Essen 2026", en: "Nautisches Essen 2026 (annual dinner)" },
      speaker: { de: "Mit Capt. Falck Bleckert und Dr. Wolfgang Blank", en: "With Capt. Falck Bleckert and Dr Wolfgang Blank" },
      place: { de: "AIDA Cruises, Rostocker Stadthafen", en: "AIDA Cruises, Rostock city harbour" },
      kind: "club", url: "/2026/03/28/nautisches-essen-2026/",
    },
    {
      date: "2026-03-01", precision: "month",
      title: { de: "Studierende zu Gast auf dem FLB 40-3", en: "Students aboard the FLB 40-3" },
      speaker: { de: "Seemannschaft für Studierende", en: "Seamanship for students" },
      place: { de: "Feuerlöschboot FLB 40-3", en: "Fire-fighting boat FLB 40-3" },
      kind: "club", url: "/2026/03/08/studierende-zu-gast-auf-dem-flb-40-3/",
    },
    {
      date: "2025-10-03", time: "10 bis 16 Uhr",
      title: { de: "Tag der offenen Tür beim BSH", en: "Open day at the BSH" },
      speaker: { de: "Bundesamt für Seeschifffahrt und Hydrographie, mit den Schiffen Capella und Deneb", en: "Federal Maritime and Hydrographic Agency, with the ships Capella and Deneb" },
      place: { de: "BSH Rostock", en: "BSH Rostock" },
      kind: "partner", url: "/2025/09/30/tag-der-offenen-tuer-beim-bsh-rostock-am-03-oktober/",
    },
    {
      date: "2025-04-01", precision: "month",
      title: { de: "Vortrag: Schiffsrecycling", en: "Talk: ship recycling" },
      speaker: { de: "Henning Gramann, GSR Services", en: "Henning Gramann, GSR Services" },
      place: { de: "Vereinsabend", en: "Club evening" },
      kind: "club", url: "/2025/04/25/vortrag-schiffsrecycling/",
    },
    {
      date: "2024-11-21",
      title: { de: "29. Schifffahrtskolleg Warnemünde", en: "29th Schifffahrtskolleg Warnemünde" },
      speaker: { de: "Schifffahrtsinstitut Warnemünde e.V., 21. und 22. November", en: "Schifffahrtsinstitut Warnemünde e.V., 21 and 22 November" },
      place: { de: "Technologiepark Warnemünde", en: "Technologiepark Warnemünde" },
      kind: "partner", url: "/2024/12/04/29-schifffahrtskolleg-warnemuende/",
    },
    {
      date: "2024-11-07", time: "18:00",
      title: { de: "Vortrag: Hydrographie wird gebraucht", en: "Talk: Hydrography is needed" },
      speaker: { de: "Dr. Mathias Jonas, Generalsekretär der International Hydrographic Organization", en: "Dr Mathias Jonas, Secretary-General of the International Hydrographic Organization" },
      place: { de: "Campus Warnemünde der Hochschule Wismar", en: "Hochschule Wismar, Warnemünde campus" },
      kind: "club", url: "/2024/12/03/besuch-aus-monaco/",
    },
    {
      date: "2024-10-19",
      title: { de: "2. Rostocker Blaulichttag", en: "2nd Rostock Blue Light Day" },
      speaker: { de: "Das FLB 40-3 öffnet seine Schotten", en: "The FLB 40-3 opens to visitors" },
      place: { de: "Haedgehalbinsel, Rostock", en: "Haedge peninsula, Rostock" },
      kind: "partner", url: "/2024/10/20/das-feuerloeschboot-40-3-beim-2-rostocker-blaulichttag/",
    },
    {
      date: "2024-09-08",
      title: { de: "Aktionswochen Rostock Maritim", en: "Rostock Maritime action weeks" },
      speaker: { de: "Maritimer Rat Rostock, 8. September bis 3. Oktober", en: "Maritime Council Rostock, 8 September to 3 October" },
      place: { de: "Rostock und Warnemünde", en: "Rostock and Warnemünde" },
      kind: "partner", url: "/2024/09/03/aktionswochen-rostock-maritim-2024/",
    },
    {
      date: "2024-07-09",
      title: { de: "Vortrag: Die Vertiefung des Rostocker Seekanals", en: "Talk: Deepening the Rostock sea channel" },
      speaker: { de: "Susan Zimmermann, WSA Ostsee", en: "Susan Zimmermann, Baltic Sea Waterways and Shipping Office" },
      place: { de: "Vereinsabend", en: "Club evening" },
      kind: "club", url: "/2024/07/09/vertiefung-des-rostocker-seekanals/",
    },
  ],
};
