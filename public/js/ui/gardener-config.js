import { h, clear } from './dom.js';
import { T } from './i18n.js';
import { plantIcon } from './icons.js';

// Fenêtre « Réglages du jardinier » : deux grilles (récolte / replantation) du jardin du jardinier.
// Un clic bascule le réglage de la case via actions.configCell ; le serveur reste maître, la fenêtre
// se redessine à chaque nouvel état (refreshGardenerConfig appelé par le rendu du jardin).
let dlg = null;
let ctx = null; // { getState, actions, busy }

function cfgOf(s, g, i) {
  const v = s?.gardens?.[g]?.auto?.[i];
  return Number.isInteger(v) ? v : 3;
}

const cleans = (s) => Object.values(s.upgrades ?? {}).some((u) => u.effect_type === 'gardener_clean' && u.level > 0);

function ensureDialog() {
  if (dlg) {
    if (!dlg.parentNode) document.body.append(dlg);
    return dlg;
  }
  dlg = h('dialog', { class: 'gardener-dialog', id: 'gardener-dialog', 'aria-labelledby': 'gcfg-title' });
  dlg.addEventListener('close', () => {
    ctx = null;
    clear(dlg);
  });
  document.body.append(dlg);
  return dlg;
}

function grid(s, gd, kind) {
  const g = gd.garden;
  const garden = s.gardens?.[g];
  const size = garden?.size ?? s.grid_size ?? s.grid?.size ?? 3;
  const zone = new Set(gd.zone);
  const bit = kind === 'h' ? 1 : 2;
  // Seule la zone du jardinier est affichée, à sa place autour de lui : 1×1 au niveau 1, 3×3 ensuite
  // (croix au niveau 2 : les coins restent vides). Une case hors du jardin (bord) reste vide aussi.
  const span = gd.level >= 2 ? 1 : 0;
  const gr = Math.floor(gd.cell / size);
  const gc = gd.cell % size;
  const wrap = h('div', { class: 'gcfg-grid', role: 'group', 'aria-labelledby': `gcfg-${kind}` });
  wrap.style.setProperty('--grid-size', String(span * 2 + 1));
  for (let dr = -span; dr <= span; dr++) for (let dc = -span; dc <= span; dc++) {
    const rr = gr + dr;
    const cc = gc + dc;
    const i = rr * size + cc;
    const inside = rr >= 0 && cc >= 0 && rr < size && cc < size;
    // Forme complète de la zone : croix au niveau 2, carré 3×3 au niveau 3+.
    const inShape = gd.level >= 3 || dr === 0 || dc === 0;
    if (inside ? !zone.has(i) : !inShape) {
      wrap.append(h('span', { class: 'gcfg-void', 'aria-hidden': 'true' }));
      continue;
    }
    if (!inside) {
      wrap.append(h('span', { class: 'gcfg-ghost', role: 'img', 'aria-disabled': 'true', 'aria-label': T.cfgOutside, title: T.cfgOutside }));
      continue;
    }
    const on = (cfgOf(s, g, i) & bit) !== 0;
    const cell = garden?.cells?.[i];
    const r = Math.floor(i / size) + 1;
    const c = (i % size) + 1;
    const btn = h('button', {
      type: 'button',
      class: `gcfg-cell gcfg-${kind}` + (on ? ' on' : '') + (i === gd.cell ? ' is-gardener' : ''),
      'aria-pressed': on ? 'true' : 'false',
      'aria-label': T.cfgCellAria(r, c),
      dataset: { index: String(i), kind },
      text: cell ? plantIcon(s, cell.plant) : '',
    });
    btn.addEventListener('click', () => toggle(g, i, kind));
    wrap.append(btn);
  }
  return wrap;
}

async function toggle(g, i, kind) {
  if (!ctx || ctx.busy) return;
  const s = ctx.getState();
  const v = cfgOf(s, g, i);
  const hv = (v & 1) !== 0;
  const rv = (v & 2) !== 0;
  ctx.busy = true;
  try {
    await ctx.actions.configCell(i, g, kind === 'h' ? !hv : hv, kind === 'r' ? !rv : rv);
  } finally {
    if (ctx) ctx.busy = false;
  }
  refreshGardenerConfig(`${kind}:${i}`);
}

function closeDialog() {
  if (!dlg) return;
  const wasOpen = !!ctx;
  if (typeof dlg.close === 'function' && dlg.open) dlg.close();
  dlg.removeAttribute('open');
  if (wasOpen) {
    ctx = null;
    clear(dlg);
  }
}

function render(focusKey = null) {
  if (!ctx || !dlg) return;
  const s = ctx.getState();
  const gd = s && s.gardener;
  if (!gd) {
    closeDialog();
    return;
  }
  const active = document.activeElement;
  const key = focusKey ?? (active && active.dataset && active.dataset.kind && active.classList && active.classList.contains('gcfg-cell') ? `${active.dataset.kind}:${active.dataset.index}` : null);
  const close = h('button', { type: 'button', class: 'btn', text: T.close });
  close.addEventListener('click', closeDialog);
  clear(dlg);
  dlg.append(
    h('h2', { id: 'gcfg-title', text: T.cfgTitle }),
    h('p', { class: 'muted', text: T.cfgHelp(gd.garden + 1) }),
    ...(cleans(s) ? [h('p', { class: 'muted gcfg-clean', text: T.cfgCleanHelp })] : []),
    h(
      'div',
      { class: 'gcfg-panes' },
      h('section', { class: 'gcfg-pane' }, h('h3', { id: 'gcfg-h', class: 'gcfg-label harvest', text: T.cfgHarvestGrid }), grid(s, gd, 'h')),
      h('section', { class: 'gcfg-pane' }, h('h3', { id: 'gcfg-r', class: 'gcfg-label replant', text: T.cfgReplantGrid }), grid(s, gd, 'r')),
    ),
    h('div', { class: 'dlg-actions' }, close),
  );
  if (key) {
    const [k, idx] = key.split(':');
    const target = Array.from(dlg.querySelectorAll('.gcfg-cell')).find((b) => b.dataset.kind === k && b.dataset.index === idx);
    if (target) target.focus();
  }
}

export function openGardenerConfig(getState, actions) {
  const d = ensureDialog();
  ctx = { getState, actions, busy: false };
  render();
  if (!d.open) {
    if (typeof d.showModal === 'function') {
      try {
        d.showModal();
      } catch {
        d.setAttribute('open', '');
      }
    } else d.setAttribute('open', '');
  }
  const first = d.querySelector('.gcfg-cell');
  if (first) first.focus();
}

export function refreshGardenerConfig(focusKey = null) {
  if (ctx && dlg) render(focusKey);
}

export function isGardenerConfigOpen() {
  return !!ctx;
}
