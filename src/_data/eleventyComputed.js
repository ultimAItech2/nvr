// `t` is the dictionary for the page's language, available in page bodies and layouts alike.
export default {
  t: (data) => data.i18n[data.lang || "de"],
};
