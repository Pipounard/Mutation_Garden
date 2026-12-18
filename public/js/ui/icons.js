// Symbole d'une plante d'après son rang dans le catalogue renvoyé par le serveur (aucun nom en dur).
const SYMBOLS = ['♣', '☘', '✺', '☾', '❀', '✿', '✦', '❁', '✾', '❃'];
export const TOKEN_ICON = '◈';

export function plantIcon(s, id) {
  const i = Object.keys(s?.plants_catalog ?? {}).indexOf(id);
  return i >= 0 ? SYMBOLS[i % SYMBOLS.length] : '?';
}
