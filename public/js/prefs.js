// Préférences client (thème, langue) : localStorage['jdm.prefs.v1'], liste blanche stricte.
import { setLang } from './ui/i18n.js';

export const THEMES = ['meadow', 'night', 'autumn', 'ocean'];
export const LANGS = ['en', 'fr'];
const KEY = 'jdm.prefs.v1';
const DEFAULTS = { theme: 'meadow', lang: 'en' };

export function loadPrefs() {
  const p = { ...DEFAULTS };
  try {
    const data = JSON.parse(window.localStorage.getItem(KEY));
    if (data && typeof data === 'object' && !Array.isArray(data)) {
      if (THEMES.includes(data.theme)) p.theme = data.theme;
      if (LANGS.includes(data.lang)) p.lang = data.lang;
    }
  } catch {
    // stockage indisponible ou JSON invalide : défauts
  }
  return p;
}

export function savePrefs(p) {
  try {
    const theme = p && THEMES.includes(p.theme) ? p.theme : DEFAULTS.theme;
    const lang = p && LANGS.includes(p.lang) ? p.lang : DEFAULTS.lang;
    window.localStorage.setItem(KEY, JSON.stringify({ theme, lang }));
  } catch {
    // ignoré : préférence valable pour la page seulement
  }
}

// Notation des grands nombres : localStorage['jdm.numbers.v1'] = {"sci": bool}.
const NUM_KEY = 'jdm.numbers.v1';

export function loadNotation() {
  try {
    const data = JSON.parse(window.localStorage.getItem(NUM_KEY));
    return data && typeof data === 'object' && data.sci === true ? 'sci' : 'short';
  } catch {
    return 'short';
  }
}

export function saveNotation(n) {
  try {
    window.localStorage.setItem(NUM_KEY, JSON.stringify({ sci: n === 'sci' }));
  } catch {
    // ignoré : préférence valable pour la page seulement
  }
}

export function applyTheme(theme) {
  const t = THEMES.includes(theme) ? theme : DEFAULTS.theme;
  document.documentElement.setAttribute('data-theme', t);
  return t;
}

export function applyLang(lang) {
  const l = LANGS.includes(lang) ? lang : DEFAULTS.lang;
  setLang(l);
  return l;
}

// Récolte au clic gauche : localStorage['jdm.harvest.v1'] = {"left_click": bool}, désactivée par défaut.
const HARVEST_KEY = 'jdm.harvest.v1';
let leftHarvest = null;

export function getLeftHarvest() {
  if (leftHarvest === null) {
    leftHarvest = false;
    try {
      const data = JSON.parse(window.localStorage.getItem(HARVEST_KEY));
      leftHarvest = !!(data && typeof data === 'object' && data.left_click === true);
    } catch {
      // stockage indisponible ou JSON invalide : défaut
    }
  }
  return leftHarvest;
}

export function setLeftHarvest(on) {
  leftHarvest = on === true;
  try {
    window.localStorage.setItem(HARVEST_KEY, JSON.stringify({ left_click: leftHarvest }));
  } catch {
    // ignoré : valable pour la page seulement
  }
}

// Couleurs des cases gérées par le jardinier : localStorage['jdm.autocolors.v1'] = {"harvest": id, "replant": id}.
export const AUTO_COLORS = ['green', 'blue', 'gold', 'purple', 'orange', 'pink', 'teal', 'red'];
const AUTO_KEY = 'jdm.autocolors.v1';
const AUTO_DEFAULTS = { harvest: 'green', replant: 'blue' };

function pickColor(v, def) {
  return AUTO_COLORS.includes(v) ? v : def;
}

export function loadAutoColors() {
  const out = { ...AUTO_DEFAULTS };
  try {
    const data = JSON.parse(window.localStorage.getItem(AUTO_KEY));
    if (data && typeof data === 'object') {
      out.harvest = pickColor(data.harvest, AUTO_DEFAULTS.harvest);
      out.replant = pickColor(data.replant, AUTO_DEFAULTS.replant);
    }
  } catch {
    // stockage indisponible ou JSON invalide : défaut
  }
  return out;
}

export function saveAutoColors(c) {
  try {
    window.localStorage.setItem(AUTO_KEY, JSON.stringify({ harvest: pickColor(c.harvest, AUTO_DEFAULTS.harvest), replant: pickColor(c.replant, AUTO_DEFAULTS.replant) }));
  } catch {
    // ignoré : valable pour la page seulement
  }
}

export function applyAutoColors(c) {
  const root = document.documentElement;
  root.setAttribute('data-hc', pickColor(c && c.harvest, AUTO_DEFAULTS.harvest));
  root.setAttribute('data-rc', pickColor(c && c.replant, AUTO_DEFAULTS.replant));
}
