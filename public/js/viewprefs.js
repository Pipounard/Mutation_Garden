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
