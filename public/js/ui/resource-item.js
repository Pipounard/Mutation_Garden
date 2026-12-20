import { h } from './dom.js';
import { formatNum, formatShort } from './format.js';

// Composants génériques d'une ressource (plante ou monnaie). Un modèle :
//   { key, icon, name, amount, tint, full?, extra? }   full : nombre entier au lieu de l'écriture courte
// Rien ici ne connaît une plante ou une monnaie en particulier.
const GAIN_MS = 1200;
const TWEEN_MS = 450;
const NEW_MS = 2400;

const reducedMotion = () => typeof window !== 'undefined' && typeof window.matchMedia === 'function' && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
const canAnimate = () => typeof requestAnimationFrame === 'function' && !document.hidden && !reducedMotion();

function createItem(className, handlers) {
  const icon = h('span', { class: 'res-icon', 'aria-hidden': 'true' });
  const qty = h('span', { class: 'res-qty' });
  const name = h('span', { class: 'res-name' });
  const extra = h('span', { class: 'res-extra' });
  const el = h('button', { type: 'button', class: 'res-item ' + className }, icon, h('span', { class: 'res-text' }, qty, name, extra));
  const it = { el, model: null };
  let gain = null;
  let sum = 0;
  let timer = 0;
  let raf = 0;
  let shown = 0; // valeur affichée en ce moment
  el.addEventListener('mouseenter', () => handlers.hover?.(it));
  el.addEventListener('mouseleave', () => handlers.leave?.(it));
  el.addEventListener('click', () => handlers.click?.(it));

  it.update = (m, delta, isNew) => {
    const old = it.model;
    it.model = m;
    if (old?.icon !== m.icon) icon.textContent = m.icon;
    if (old?.tint !== m.tint) {
      if (old) el.classList.remove('tint-' + old.tint);
      el.classList.add('tint-' + m.tint);
    }
    if (old?.name !== m.name) name.textContent = m.name;
    if (old?.extra !== m.extra) extra.textContent = m.extra ?? '';
    el.setAttribute('aria-label', `${m.name}: ${formatNum(m.amount)}`);
    el.classList.toggle('is-empty', m.amount === 0);
    setNumber(m, delta !== 0 && old !== null);
    if (delta !== 0) flash(delta > 0 ? 'up' : 'down');
    if (delta > 0) showGain(delta);
    if (isNew) {
      el.classList.add('is-new');
      setTimeout(() => el.classList.remove('is-new'), NEW_MS);
    }
  };

  /** Le nombre entier défile vers sa nouvelle valeur ; l'écriture courte change directement. */
  function setNumber(m, changed) {
    if (raf) cancelAnimationFrame(raf);
    raf = 0;
    if (!m.full || !changed || !canAnimate()) {
      shown = m.amount;
      qty.textContent = (m.full ? formatNum : formatShort)(shown);
      return;
    }
    const from = shown;
    let start = null;
    const step = (now) => {
      start ??= now;
      const k = Math.min(1, (now - start) / TWEEN_MS);
      shown = k === 1 ? m.amount : Math.round(from + (m.amount - from) * (1 - (1 - k) ** 3));
      qty.textContent = formatNum(shown);
      raf = k < 1 ? requestAnimationFrame(step) : 0;
    };
    raf = requestAnimationFrame(step);
  }

  function flash(dir) {
    el.classList.remove('up');
    el.classList.remove('down');
    void el.offsetWidth; // relance l'animation
    el.classList.add(dir);
  }

  /** « +5 » temporaire. Les gains rapprochés s'additionnent dans la même bulle. */
  function showGain(delta) {
    sum += delta;
    gain?.remove();
    gain = h('span', { class: 'res-gain', 'aria-hidden': 'true', text: '+' + formatShort(sum) });
    el.append(gain);
    clearTimeout(timer);
    timer = setTimeout(() => {
      gain?.remove();
      gain = null;
      sum = 0;
    }, GAIN_MS);
  }
  return it;
}

const same = (a, b) => ['amount', 'name', 'icon', 'tint', 'extra', 'lang'].every((k) => a[k] === b[k]);

/**
 * Liste de ressources pilotée par les données : crée, met à jour, ordonne et retire les éléments selon les modèles reçus.
 * Aucun maximum. Les quantités déjà vues sont retenues même pour un élément masqué, pour annoncer les bons gains.
 * Renvoie les éléments qui viennent d'apparaître pour la première fois.
 */
export function resourceList(root, className, handlers = {}) {
  const items = new Map();
  const seen = new Map();
  return {
    items,
    sync(models, { quiet = false, show = () => true } = {}) {
      const added = [];
      const shown = models.filter(show);
      const keep = new Set(shown.map((m) => m.key));
      for (const [key, it] of items) {
        if (keep.has(key)) continue;
        it.el.remove();
        items.delete(key);
      }
      shown.forEach((m, i) => {
        const before = seen.get(m.key);
        const isNew = !quiet && before === undefined;
        const delta = quiet || before === undefined ? 0 : m.amount - before;
        let it = items.get(m.key);
        if (!it) items.set(m.key, (it = createItem(className, handlers)));
        if (!it.model || !same(it.model, m)) it.update(m, delta, isNew);
        else it.model = m;
        if (isNew) added.push(it);
        const at = root.childNodes[i] ?? null;
        if (at !== it.el) root.insertBefore(it.el, at);
      });
      for (const m of models) seen.set(m.key, m.amount);
      return added;
    },
  };
}
