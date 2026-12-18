// Gestes tactiles : appui long = clic droit. Ne réagit qu'à pointerType touch ou pen (jamais la souris).
// Minuteurs injectables (opts.setTimer / opts.clearTimer / opts.now) pour les tests.
import { DRAG_PX } from './panzoom.js';

export const LONG_PRESS_MS = 500;
export const CTX_DEDUP_MS = 700;

// onLong({clientX, clientY, stopPropagation, preventDefault}) : même forme qu'un événement contextmenu.
// Retourne { cancel, fired } : cancel() annule l'appui en cours (ex. le glisser du jardinier s'est armé).
// Les handlers click/contextmenu ne sont pas posés ici : l'appelant appelle lp.onClick(e) / lp.onContextMenu(e)
// en tête de ses propres handlers (true = événement absorbé).
export function attachLongPress(el, onLong, opts = {}) {
  const delay = opts.delay ?? LONG_PRESS_MS;
  const movePx = opts.movePx ?? DRAG_PX;
  const dedup = opts.dedupMs ?? CTX_DEDUP_MS;
  const setT = opts.setTimer ?? ((fn, ms) => setTimeout(fn, ms));
  const clearT = opts.clearTimer ?? ((t) => clearTimeout(t));
  const now = opts.now ?? (() => Date.now());
  const touches = new Set();
  let timer = null, id = null, sx = 0, sy = 0;
  let firedAt = -Infinity, ctxAt = -Infinity, suppressClick = false;

  const cancel = () => {
    if (timer !== null) clearT(timer);
    timer = null;
    id = null;
  };
  const isTouch = (e) => e.pointerType === 'touch' || e.pointerType === 'pen';

  const down = (e) => {
    if (!isTouch(e)) { suppressClick = false; return; } // appareil hybride : un clic souris n'est jamais absorbé
    touches.add(e.pointerId);
    suppressClick = false;
    if (touches.size > 1 || e.isPrimary === false) { cancel(); return; }
    cancel();
    id = e.pointerId;
    sx = e.clientX;
    sy = e.clientY;
    timer = setT(() => {
      timer = null;
      id = null;
      if (now() - ctxAt < dedup) return; // le contextmenu natif a déjà ouvert le menu
      firedAt = now();
      suppressClick = true;
      onLong({ clientX: sx, clientY: sy, stopPropagation() {}, preventDefault() {} });
    }, delay);
  };
  if (!opts.manualDown) el.addEventListener('pointerdown', down); // manualDown : l'appelant appelle lp.down(e)
  el.addEventListener('pointermove', (e) => {
    if (timer === null || e.pointerId !== id) return;
    if (Math.hypot(e.clientX - sx, e.clientY - sy) > movePx) cancel();
  });
  const up = (e) => {
    touches.delete(e.pointerId);
    if (e.pointerId === id) cancel();
  };
  el.addEventListener('pointerup', up);
  el.addEventListener('pointercancel', up);

  // Un appui long déclenché supprime le tap/clic qui suit ; le contextmenu qui suit est ignoré 700 ms.
  const onClick = (e) => {
    if (!suppressClick) return false;
    suppressClick = false;
    e.preventDefault();
    e.stopPropagation();
    return true;
  };
  const onContextMenu = (e) => {
    if (now() - firedAt < dedup) {
      e.preventDefault();
      e.stopPropagation();
      return true;
    }
    ctxAt = now();
    return false;
  };

  return { cancel, onClick, onContextMenu, down, get fired() { return suppressClick; } };
}
