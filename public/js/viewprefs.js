// Préférence d'affichage de la boutique : localStorage['jdm.view.v1'] = {"hide_maxed": bool}.
const KEY = 'jdm.view.v1';

export function loadView() {
  const v = { hide_maxed: false };
  try {
    const data = JSON.parse(window.localStorage.getItem(KEY));
    if (data && typeof data === 'object' && !Array.isArray(data) && data.hide_maxed === true) v.hide_maxed = true;
  } catch {
    // stockage indisponible ou JSON invalide : défaut
  }
  return v;
}

export function saveView(v) {
  try {
    window.localStorage.setItem(KEY, JSON.stringify({ hide_maxed: v && v.hide_maxed === true }));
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
