import { h, clear } from './dom.js';
import { T } from './i18n.js';
import { plantIcon } from './icons.js';

// Onglet Plans : le serveur décide de ce qui est visible (ids opaques, motif seulement si le plan est acquis).
function costParts(s, cost) {
  if (typeof cost.tokens === 'number') return { text: T.costTokens(cost.tokens), ok: (s.market?.tokens ?? 0) >= cost.tokens };
  const parts = [T.costMoney(cost.money)];
  let ok = s.money >= cost.money;
  for (const [pid, q] of Object.entries(cost.plants)) {
    parts.push(`${q} ${s.plants_catalog[pid]?.name ?? T.bpUnknown}`);
    if ((s.plants[pid] ?? 0) < q) ok = false;
  }
  return { text: parts.join(' + '), ok };
}

function patternCells(p) {
  if (p.kind === 'sandwich') {
    return [
      { dr: -1, dc: 0, plants: [p.plant] },
      { dr: 1, dc: 0, plants: [p.plant] },
    ];
  }
  return p.cells;
}

// Schéma sur papier millimétré : au moins 3x3 autour de la cible, une icône par plante, légende dessous.
function miniGrid(s, p) {
  const cells = patternCells(p);
  let r0 = -1, r1 = 1, c0 = -1, c1 = 1;
  for (const c of cells) {
    r0 = Math.min(r0, c.dr);
    r1 = Math.max(r1, c.dr);
    c0 = Math.min(c0, c.dc);
    c1 = Math.max(c1, c.dc);
  }
  const name = (id) => s.plants_catalog[id]?.name ?? T.bpUnknown;
  const grid = h('div', { class: 'bp-grid', role: 'img', 'aria-label': T.bpTarget });
  grid.style.setProperty('--bp-cols', String(c1 - c0 + 1));
  const at = new Map(cells.map((c) => [`${c.dr},${c.dc}`, c]));
  const used = new Set();
  for (let r = r0; r <= r1; r++) {
    for (let c = c0; c <= c1; c++) {
      const cell = at.get(`${r},${c}`);
      if (r === 0 && c === 0) {
        grid.append(h('div', { class: 'bp-cell target', title: T.bpTarget, text: '◎' }));
      } else if (cell) {
        for (const id of cell.plants) used.add(id);
        const mix = cell.plants.length > 1;
        grid.append(h('div', { class: 'bp-cell used' + (mix ? ' mix' : ''), title: cell.plants.map(name).join(' / '), text: cell.plants.map((id) => plantIcon(s, id)).join(mix ? '/' : '') }));
      } else {
        grid.append(h('div', { class: 'bp-cell' }));
      }
    }
  }
  const legend = h('ul', { class: 'bp-legend' }, h('li', {}, h('span', { class: 'bp-key target', text: '◎' }), T.bpTarget));
  for (const id of used) legend.append(h('li', {}, h('span', { class: 'bp-key', text: plantIcon(s, id) }), name(id)));
  return h('div', { class: 'bp-sheet' }, grid, legend);
}

export function renderBlueprints(root, s, actions) {
  clear(root);
  const list = s.blueprints || [];
  if (list.length === 0) {
    root.append(h('p', { class: 'muted', text: T.bpEmpty }));
    return;
  }
  for (const b of list) {
    const name = b.result_name ?? T.bpUnknown;
    const card = h('div', { class: 'bp-card' + (b.owned ? '' : ' locked'), dataset: { recipe: b.recipe } }, h('div', { class: 'bp-title', text: name }));
    if (!b.owned) {
      const c = costParts(s, b.cost);
      const btn = h('button', { type: 'button', class: 'btn' + (c.ok ? ' ready' : ''), text: T.bpBuy, 'aria-label': T.bpBuyAria(name, c.text) });
      btn.disabled = !c.ok;
      btn.addEventListener('click', () => actions.buyBlueprint(b.recipe));
      card.append(
        h('div', { class: 'bp-redact', 'aria-hidden': 'true' }, h('span'), h('span'), h('span')),
        h('span', { class: 'bp-stamp', text: T.bpLocked }),
        h('div', { class: 'bp-buy' }, h('span', { class: 'bp-cost', text: c.text }), btn),
      );
    } else {
      const p = b.pattern;
      card.append(
        h('div', { class: 'bp-meta', text: T.bpOwned }),
        miniGrid(s, p),
        h('div', { class: 'bp-facts' },
          h('span', { text: T.bpMinGrid(b.min_grid) }),
          h('span', { text: p.rotations === 4 ? T.bpRot4 : p.rotations === 2 ? T.bpRot2 : T.bpRot1 }),
          h('span', { class: 'bp-chance', text: T.bpChance(Number((b.chance_bp / 100).toFixed(2))) }),
        ),
      );
    }
    root.append(card);
  }
}
