// Symboles de secours, d'après le rang dans le catalogue, pour une plante dont le catalogue ne donne pas d'icône.
const SYMBOLS = ['♣', '🍀︎', '✺', '☾', '❀', '✿', '✦', '❁', '✾', '❃'];

/** Icône d'une monnaie annoncée par le serveur (s.currencies). */
export function currencyIcon(s, id) {
  return s?.currencies?.find((c) => c.id === id)?.icon ?? '';
}

export function plantIcon(s, id) {
  const own = s?.plants_catalog?.[id]?.icon;
  if (own) return own;
  const i = Object.keys(s?.plants_catalog ?? {}).indexOf(id);
  return i >= 0 ? SYMBOLS[i % SYMBOLS.length] : '?';
}
