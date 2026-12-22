// Préférence d'affichage de la boutique : localStorage['jdm.view.v1'] = {"hide_maxed": bool}.
// Le Golden Market a la sienne, même format, sous MARKET_VIEW_KEY.
export const MARKET_VIEW_KEY = 'jdm.market.view.v1';
const KEY = 'jdm.view.v1';

export function loadView(key = KEY) {
  const v = { hide_maxed: false };
  try {
    const data = JSON.parse(window.localStorage.getItem(key));
    if (data && typeof data === 'object' && !Array.isArray(data) && data.hide_maxed === true) v.hide_maxed = true;
  } catch {
    // stockage indisponible ou JSON invalide : défaut
  }
  return v;
}

export function saveView(v, key = KEY) {
  try {
    window.localStorage.setItem(key, JSON.stringify({ hide_maxed: v && v.hide_maxed === true }));
  } catch {
    // ignoré : valable pour la page seulement
  }
}

// Quantité d'achat de graines : localStorage['jdm.seedqty.v1'] = 1 | 10 | 25 | 100 | "max".
export const SEED_QTYS = [1, 10, 25, 100, 'max'];
const QTY_KEY = 'jdm.seedqty.v1';

export function loadSeedQty() {
  try {
    const v = JSON.parse(window.localStorage.getItem(QTY_KEY));
    return SEED_QTYS.includes(v) ? v : 1;
  } catch {
    return 1;
  }
}

export function saveSeedQty(q) {
  try {
    window.localStorage.setItem(QTY_KEY, JSON.stringify(SEED_QTYS.includes(q) ? q : 1));
  } catch {
    // ignoré : valable pour la page seulement
  }
}

// Barre de ressources : localStorage['jdm.resources.v1'] = {"shelf": bool, "compact": bool, "hide_empty": bool}.
const RES_KEY = 'jdm.resources.v1';

export function loadResourceView() {
  const v = { shelf: true, compact: false, hide_empty: false };
  try {
    const data = JSON.parse(window.localStorage.getItem(RES_KEY));
    for (const k of Object.keys(v)) if (typeof data?.[k] === 'boolean') v[k] = data[k];
  } catch {
    // stockage indisponible ou JSON invalide : défauts
  }
  return v;
}

export function saveResourceView(v) {
  try {
    window.localStorage.setItem(RES_KEY, JSON.stringify(v));
  } catch {
    // ignoré : valable pour la page seulement
  }
}
