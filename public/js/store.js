let state = null;
let offset = 0;
const listeners = new Set();

export function getState() {
  return state;
}

export function setState(s) {
  state = s;
  offset = s.server_time - Date.now() / 1000;
  for (const fn of listeners) fn(state);
}

export function subscribe(fn) {
  listeners.add(fn);
  return () => listeners.delete(fn);
}

// Heure serveur estimée (purement visuel : barres de progression).
export function serverNow() {
  return Date.now() / 1000 + offset;
}
