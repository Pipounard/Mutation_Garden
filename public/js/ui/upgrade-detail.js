import { h, clear } from './dom.js';
import { T } from './i18n.js';
import { formatEffect, formatNum } from './format.js';

// Fenêtre de détail d'une amélioration : tous ses niveaux, leur effet et leur coût.
// Niveaux possédés en clair, niveau actuel encadré, le reste assombri. Le serveur fournit les niveaux (u.levels) ;
// un niveau verrouillé n'a ni effet ni coût.
let dlg = null;
let parts = null; // éléments fixes : le bouton garde le focus quand l'état change
let ctx = null; // { id, actions, s, from }

// D'où vient l'amélioration : comment la retrouver dans l'état, écrire son coût, savoir si elle est payable et l'acheter.
const SHOP = {
  find: (s, id) => s.upgrades[id],
  cost: (s, cost) => costLabel(s, cost),
  missing: (s, cost) => missingLabel(s, cost),
  can: (s, u) => u.next_cost !== null && canAfford(s, u.next_cost),
  buy: (actions, id) => actions.buyUpgrade(id),
};

/** Texte d'un coût « 100 $ + 3 Tournesol ». */
export function costLabel(s, cost) {
  return amounts(s, cost).join(' + ');
}

function amounts(s, { money, plants }) {
  return [
    ...(money > 0 ? [T.costMoney(formatNum(money))] : []),
    ...Object.entries(plants).filter(([, q]) => q > 0).map(([p, q]) => `${formatNum(q)} ${s.plants_catalog[p]?.name ?? p}`),
  ];
}

/** Ce qu'il manque pour payer, « 40 $ + 2 Tournesol » ; vide si tout est là. */
export function missingLabel(s, cost) {
  return amounts(s, {
    money: cost.money - s.money,
    plants: Object.fromEntries(Object.entries(cost.plants).map(([p, q]) => [p, q - (s.plants[p] ?? 0)])),
  }).join(' + ');
}

export function canAfford(s, cost) {
  return s.money >= cost.money && Object.entries(cost.plants).every(([p, q]) => (s.plants[p] ?? 0) >= q);
}

function ensureDialog() {
  if (!dlg) {
    parts = {
      title: h('h2', { id: 'updet-title' }),
      desc: h('p', { class: 'muted' }),
      list: h('ol', { class: 'updet-list' }),
      miss: h('p', { class: 'missing' }),
      buy: h('button', { type: 'button', class: 'btn updet-buy' }),
      close: h('button', { type: 'button', class: 'btn updet-close' }),
    };
    dlg = h(
      'dialog',
      { class: 'gardener-dialog upgrade-dialog', id: 'upgrade-dialog', 'aria-labelledby': 'updet-title' },
      parts.title, parts.desc, parts.list, parts.miss,
      h('div', { class: 'dlg-actions' }, parts.close, parts.buy),
    );
    parts.close.addEventListener('click', closeDialog);
    parts.buy.addEventListener('click', () => { if (ctx) ctx.from.buy(ctx.actions, ctx.id); });
    dlg.addEventListener('click', (e) => { if (e.target === dlg) closeDialog(); }); // clic sur le fond
    dlg.addEventListener('close', () => { ctx = null; });
  }
  if (!dlg.parentNode) document.body.append(dlg);
  return dlg;
}

function closeDialog() {
  if (typeof dlg.close === 'function' && dlg.open) dlg.close();
  dlg.removeAttribute('open');
  ctx = null;
}

function row(s, u, lv, n) {
  const state = n === u.level ? 'current' : n < u.level ? 'owned' : 'todo';
  const cost = lv.locked ? T.levelNeedsDiscovery : lv.cost !== null ? ctx.from.cost(s, lv.cost) : '';
  const badge = state === 'current' ? T.levelCurrent : state === 'owned' ? '✓' : '';
  return h(
    'li',
    { class: 'updet-row ' + state, 'aria-current': state === 'current' ? 'true' : null },
    h('span', { class: 'updet-n', text: n === 0 ? T.levelBase : T.levelRow(n) }),
    h('span', { class: 'updet-value', text: lv.locked ? '???' : formatEffect(u.unit, lv.value) }),
    h('span', { class: 'updet-cost', text: cost }),
    h('span', { class: 'updet-badge', text: badge, 'aria-label': state === 'owned' ? T.levelOwned : null }),
  );
}

function render() {
  const { s, id } = ctx;
  const u = ctx.from.find(s, id);
  if (!u) {
    closeDialog();
    return;
  }
  const bonus = u.bonus_levels ?? 0;
  parts.title.textContent = `${u.name} (${bonus > 0 ? T.levelMastery(u.level, u.max_level, bonus) : T.level(u.level, u.max_level)})`;
  parts.desc.textContent = u.description;
  clear(parts.list);
  u.levels.forEach((lv, n) => {
    if (bonus > 0 && n === u.max_level - bonus + 1) parts.list.append(h('li', { class: 'updet-mastery', text: T.masteryLevels(bonus) }));
    parts.list.append(row(s, u, lv, n));
  });
  parts.close.textContent = T.close;
  const missing = u.next_cost === null ? '' : ctx.from.missing(s, u.next_cost);
  parts.miss.textContent = missing === '' ? '' : T.missing(missing);
  parts.miss.hidden = missing === '';
  parts.buy.textContent = T.upgrade;
  parts.buy.disabled = !ctx.from.can(s, u);
}

export function openUpgradeDetail(s, id, actions, from = SHOP) {
  const d = ensureDialog();
  ctx = { s, id, actions, from };
  render();
  if (!d.open) {
    try {
      d.showModal();
    } catch {
      d.setAttribute('open', '');
    }
  }
  parts.close.focus();
}

/** Appelé à chaque nouvel état : la fenêtre ouverte suit les achats et la langue. */
export function refreshUpgradeDetail(s) {
  if (!ctx) return;
  ctx.s = s;
  render();
}
