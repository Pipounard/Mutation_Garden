// Façade i18n : T (accesseurs vers la langue courante, repli en), getLang/setLang/onLangChange/applyStatic.
import en from '../i18n/en.js';
import fr from '../i18n/fr.js';
import { fmt, SHORT_FROM } from '../numfmt.js';

// Tout nombre >= SHORT_FROM passé à un texte s'affiche en écriture courte (12.34k, 1.00M, 1.00B / 1.00e9).
// L'objet garde sa valeur numérique pour les comparaisons (n > 1) ; seul son texte change.
const big = (a) => (typeof a === 'number' && Math.abs(a) >= SHORT_FROM ? Object.assign(new Number(a), { toString: () => fmt(a) }) : a);
const wrapped = new WeakMap();
const withNumbers = (f) => {
  if (!wrapped.has(f)) wrapped.set(f, (...args) => f(...args.map(big)));
  return wrapped.get(f);
};

const DICTS = { en, fr };
export const LANGS = ['en', 'fr'];
let lang = 'en';
const subs = new Set();

const defs = {};
for (const key of Object.keys(en)) {
  defs[key] = {
    enumerable: true,
    get() {
      const v = DICTS[lang][key] ?? en[key];
      return typeof v === 'function' ? withNumbers(v) : v;
    },
  };
}
export const T = Object.freeze(Object.defineProperties({}, defs));

// Notation des grands nombres : 'short' (k, M, B, T…) ou 'sci' (k, M, puis 1.23e9). Préférence client.
let notation = 'short';
export function getNotation() {
  return notation;
}
export function setNotation(n) {
  notation = n === 'sci' ? 'sci' : 'short';
}
// Clé d'affichage pour les caches de rendu : change avec la langue ou la notation.
export function displayKey() {
  return lang + ':' + notation;
}

export function getLang() {
  return lang;
}

export function setLang(l) {
  lang = LANGS.includes(l) ? l : 'en';
  if (typeof document !== 'undefined' && document.documentElement) {
    document.documentElement.lang = lang;
    document.title = T.pageTitle;
  }
  for (const fn of subs) fn(lang);
}

export function onLangChange(cb) {
  subs.add(cb);
  return () => subs.delete(cb);
}

// Remplit les textes statiques : data-i18n="clé" (contenu) et data-i18n-aria="clé" (aria-label).
export function applyStatic(root) {
  if (typeof document === 'undefined') return;
  const r = root || document;
  for (const el of r.querySelectorAll('[data-i18n]')) {
    const v = T[el.getAttribute('data-i18n')];
    if (typeof v === 'string') el.textContent = v;
  }
  for (const el of r.querySelectorAll('[data-i18n-aria]')) {
    const v = T[el.getAttribute('data-i18n-aria')];
    if (typeof v === 'string') el.setAttribute('aria-label', v);
  }
}
