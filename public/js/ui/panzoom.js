// Vue déplaçable : molette ou pincement pour zoomer, appui + glissement pour se déplacer.
// Un glissement ne déclenche jamais le clic d'une case ; un simple clic reste un clic.
const MIN = 0.25; // assez petit pour voir deux jardins 5×5 entiers sur un téléphone
const MAX = 2.5;
export const DRAG_PX = 12; // en dessous, main ou doigt qui tremble : c'est un clic (récolte), pas un glissement
const KEEP_PX = 80; // portion du jardin toujours visible

export function panZoom(viewport, stage) {
  let scale = 1, x = 0, y = 0;
  let touched = false; // l'utilisateur a déplacé/zoomé : on ne recadre plus tout seul au redimensionnement
  let moved = false;
  const pts = new Map();
  let drag = null;
  let pinch = null;

  const box = () => (viewport.getBoundingClientRect ? viewport.getBoundingClientRect() : { left: 0, top: 0, width: 0, height: 0 });
  const size = () => ({ w: stage.offsetWidth || 0, h: stage.offsetHeight || 0 });

  function apply() {
    const r = box();
    const s = size();
    if (r.width > 0 && s.w > 0) {
      x = Math.min(r.width - KEEP_PX, Math.max(KEEP_PX - s.w * scale, x));
      y = Math.min(r.height - KEEP_PX, Math.max(KEEP_PX - s.h * scale, y));
    }
    stage.style.setProperty('transform', `translate(${Math.round(x)}px, ${Math.round(y)}px) scale(${scale})`);
  }

  function zoomAt(cx, cy, factor) {
    const ns = Math.min(MAX, Math.max(MIN, scale * factor));
    x = cx - (cx - x) * (ns / scale);
    y = cy - (cy - y) * (ns / scale);
    scale = ns;
    touched = true;
    apply();
  }

  function fit() {
    const r = box();
    const s = size();
    if (!(r.width > 0 && s.w > 0)) return;
    scale = Math.min(MAX, Math.max(MIN, Math.min(r.width / s.w, r.height / s.h) * 0.92));
    x = (r.width - s.w * scale) / 2;
    y = (r.height - s.h * scale) / 2;
    touched = false;
    apply();
  }

  viewport.addEventListener('wheel', (e) => {
    e.preventDefault();
    const r = box();
    zoomAt(e.clientX - r.left, e.clientY - r.top, Math.exp(-e.deltaY * 0.0015));
  }, { passive: false });

  viewport.addEventListener('pointerdown', (e) => {
    if (e.pointerType === 'mouse' && e.button !== 0) return;
    pts.set(e.pointerId, { x: e.clientX, y: e.clientY });
    moved = false;
    if (pts.size === 1) drag = { id: e.pointerId, sx: e.clientX, sy: e.clientY, ox: x, oy: y, on: false };
    if (pts.size === 2) {
      const [a, b] = [...pts.values()];
      pinch = { d: Math.hypot(a.x - b.x, a.y - b.y) || 1, s: scale };
      drag = null;
    }
  });

  viewport.addEventListener('pointermove', (e) => {
    if (!pts.has(e.pointerId)) return;
    if (e.pointerType === 'mouse' && e.buttons === 0) { end(e); return; } // bouton relâché hors du jardin : on lâche
    pts.set(e.pointerId, { x: e.clientX, y: e.clientY });
    if (pinch && pts.size === 2) {
      const [a, b] = [...pts.values()];
      const r = box();
      const d = Math.hypot(a.x - b.x, a.y - b.y) || 1;
      moved = true;
      zoomAt((a.x + b.x) / 2 - r.left, (a.y + b.y) / 2 - r.top, (pinch.s * d) / pinch.d / scale);
      return;
    }
    if (!drag || drag.id !== e.pointerId) return;
    const dx = e.clientX - drag.sx;
    const dy = e.clientY - drag.sy;
    if (!drag.on && Math.hypot(dx, dy) < DRAG_PX) return;
    if (!drag.on) {
      drag.on = true;
      moved = true;
      viewport.classList.add('panning');
      try { viewport.setPointerCapture(e.pointerId); } catch { /* ignoré */ }
    }
    x = drag.ox + dx;
    y = drag.oy + dy;
    touched = true;
    apply();
  });

  const end = (e) => {
    pts.delete(e.pointerId);
    if (pts.size < 2) pinch = null;
    if (drag && drag.id === e.pointerId) drag = null;
    if (pts.size === 0) viewport.classList.remove('panning');
  };
  viewport.addEventListener('pointerup', end);
  viewport.addEventListener('pointercancel', end);

  // Après un glissement, le clic (et le menu) de la case sous le curseur est annulé.
  viewport.addEventListener('click', (e) => {
    if (!moved) return;
    moved = false;
    e.stopPropagation();
    e.preventDefault();
  }, true);

  if (typeof ResizeObserver !== 'undefined') {
    // Changement de proportions (fenêtre, rotation) : sans intervention on recadre ; sinon on garde le même point au centre.
    let last = box();
    new ResizeObserver(() => {
      const r = box();
      if (touched && last.width > 0 && last.height > 0) {
        x += (r.width - last.width) / 2;
        y += (r.height - last.height) / 2;
        apply();
      } else {
        fit();
      }
      last = r;
    }).observe(viewport);
  }

  const center = () => {
    const r = box();
    return [r.width / 2, r.height / 2];
  };
  return {
    fit,
    zoomIn: () => zoomAt(...center(), 1.25),
    zoomOut: () => zoomAt(...center(), 0.8),
  };
}
