// Formateur des montants dans les dictionnaires, sans dépendance (évite le cycle i18n -> format -> i18n).
// format.js installe le vrai formateur au chargement ; sous le million le texte reste brut.
// Seuil commun de l'écriture courte (k) pour tous les nombres affichés.
export const SHORT_FROM = 10000;
let impl = (n) => String(n);

export function fmt(n) {
  return impl(typeof n === 'object' && n !== null ? Number(n) : n);
}

export function setFormatter(f) {
  impl = f;
}
