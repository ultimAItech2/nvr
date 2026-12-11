import path from "node:path";
import Image from "@11ty/eleventy-img";

const IMG_SRC = "src/assets/img/src";
const IMG_OUT = "_site/assets/img/";
const IMG_URL = "/assets/img/";

const MONTHS = {
  de: ["Januar", "Februar", "März", "April", "Mai", "Juni", "Juli", "August", "September", "Oktober", "November", "Dezember"],
  en: ["January", "February", "March", "April", "May", "June", "July", "August", "September", "October", "November", "December"],
};

/**
 * Responsive, format-negotiated <picture> for a photograph in src/assets/img/src.
 * Options: alt, sizes, widths, priority (true for the LCP image), position (object-position), cls.
 */
async function photo(file, opts = {}) {
  const {
    alt = "",
    sizes = "100vw",
    widths = [480, 800, 1200, 1600, 2400],
    priority = false,
    position,
    cls,
  } = opts;
  const metadata = await Image(path.join(IMG_SRC, file), {
    widths: [...widths, "auto"].filter((w, i, a) => a.indexOf(w) === i),
    formats: ["avif", "webp", "jpeg"],
    outputDir: IMG_OUT,
    urlPath: IMG_URL,
    sharpOptions: { failOn: "none" },
    sharpJpegOptions: { quality: 78, progressive: true, mozjpeg: true },
    sharpWebpOptions: { quality: 74 },
    sharpAvifOptions: { quality: 56 },
    filenameFormat: (id, src, width, format) =>
      `${path.basename(src, path.extname(src)).replace(/[^a-z0-9]+/gi, "-").toLowerCase()}-${width}.${format}`,
  });
  // eleventy-img applies EXIF orientation, so width/height are the displayed ones
  const attrs = {
    alt,
    sizes,
    decoding: "async",
    ...(priority ? { fetchpriority: "high" } : { loading: "lazy" }),
    ...(position ? { style: `object-position: ${position}` } : {}),
    ...(cls ? { class: cls } : {}),
  };
  return Image.generateHTML(metadata, attrs, { whitespaceMode: "inline" });
}

export default function (eleventyConfig) {
  eleventyConfig.addPassthroughCopy({ "src/assets/css": "assets/css" });
  eleventyConfig.addPassthroughCopy({ "src/assets/js": "assets/js" });
  eleventyConfig.addPassthroughCopy({ "src/assets/docs": "assets/docs" });
  eleventyConfig.addPassthroughCopy({ "src/assets/logo": "assets/logo" });
  eleventyConfig.addPassthroughCopy({ "src/favicon.ico": "favicon.ico" });
  eleventyConfig.addPassthroughCopy({ "src/robots.txt": "robots.txt" });
  eleventyConfig.addPassthroughCopy({
    "node_modules/@fontsource-variable/radio-canada-big/files/radio-canada-big-latin-wght-normal.woff2":
      "assets/fonts/radio-canada-big-latin-wght-normal.woff2",
    "node_modules/@fontsource-variable/radio-canada-big/files/radio-canada-big-latin-ext-wght-normal.woff2":
      "assets/fonts/radio-canada-big-latin-ext-wght-normal.woff2",
    "node_modules/@fontsource-variable/radio-canada/files/radio-canada-latin-wght-normal.woff2":
      "assets/fonts/radio-canada-latin-wght-normal.woff2",
    "node_modules/@fontsource-variable/radio-canada/files/radio-canada-latin-ext-wght-normal.woff2":
      "assets/fonts/radio-canada-latin-ext-wght-normal.woff2",
  });

  eleventyConfig.addAsyncShortcode("photo", photo);

  eleventyConfig.addCollection("posts", (api) =>
    api.getFilteredByGlob("src/posts/*.md").sort((a, b) => b.date - a.date)
  );

  // 7. November 2024 / 7 November 2024
  eleventyConfig.addFilter("longDate", (d, lang = "de") => {
    const date = new Date(d);
    const day = date.getUTCDate();
    const month = MONTHS[lang][date.getUTCMonth()];
    const year = date.getUTCFullYear();
    return lang === "de" ? `${day}. ${month} ${year}` : `${day} ${month} ${year}`;
  });
  // März 2026 / March 2026
  eleventyConfig.addFilter("monthYear", (d, lang = "de") => {
    const date = new Date(d);
    return `${MONTHS[lang][date.getUTCMonth()]} ${date.getUTCFullYear()}`;
  });
  eleventyConfig.addFilter("isoDate", (d) => new Date(d).toISOString().slice(0, 10));
  eleventyConfig.addFilter("year", (d) => new Date(d).getUTCFullYear());
  eleventyConfig.addFilter("limit", (arr, n) => (arr || []).slice(0, n));
  eleventyConfig.addFilter("excerpt", (html = "", words = 30) => {
    const text = String(html).replace(/<[^>]+>/g, " ").replace(/\s+/g, " ").trim();
    const parts = text.split(" ");
    return parts.length > words ? parts.slice(0, words).join(" ") + "…" : text;
  });
  // Group a list of items by year of their `date`, newest first
  eleventyConfig.addFilter("groupByYear", (items = []) => {
    const map = new Map();
    for (const it of items) {
      const y = new Date(it.date || it.data?.date).getUTCFullYear();
      if (!map.has(y)) map.set(y, []);
      map.get(y).push(it);
    }
    return [...map.entries()].sort((a, b) => b[0] - a[0]).map(([year, list]) => ({ year, list }));
  });
  // The page in the other language, found by its shared `key`
  eleventyConfig.addFilter("alternate", (all, key, lang) => {
    if (!key) return null;
    const hit = all.find((p) => p.data.key === key && p.data.lang && p.data.lang !== lang);
    return hit ? hit.url : null;
  });
  eleventyConfig.addFilter("absoluteUrl", (url, base) => new URL(url, base).href);

  return {
    dir: { input: "src", output: "_site", includes: "_includes", data: "_data" },
    templateFormats: ["njk", "md"],
    markdownTemplateEngine: "njk",
    htmlTemplateEngine: "njk",
  };
}
