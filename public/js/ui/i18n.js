// Façade i18n : T (accesseurs vers la langue courante, repli en), getLang/setLang/onLangChange/applyStatic.
import en from '../i18n/en.js';
import fr from '../i18n/fr.js';

const DICTS = { en, fr };
export const LANGS = ['en', 'fr'];
let lang = 'en';
const subs = new Set();

const defs = {};
for (const key of Object.keys(en)) {
  defs[key] = {
    enumerable: true,
    get() {
      const v = DICTS[lang][key];
      return v === undefined ? en[key] : v;
    },
  };
}
export const T = Object.freeze(Object.defineProperties({}, defs));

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
