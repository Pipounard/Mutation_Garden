import { h, clear } from './dom.js';
import { T } from './i18n.js';
import { formatHMS, formatNum } from './format.js';

// Infobulle des ressources : nom et quantité exacte au survol ; un clic la fixe et ajoute le détail.
export function createTip(getState) {
  let el = null;
  let item = null;
  let pinned = false;

  function details(m) {
    const s = getState();
    const p = m.isPlant ? s.plants_catalog[m.key] : null;
    if (!p) return [];
    const out = [
      [T.resUnitPrice, T.costMoney(formatNum(p.sell_price))],
      [T.resStockValue, T.costMoney(formatNum(m.value))],
      [T.resGrow, formatHMS(p.grow_seconds)],
      [T.resWither, formatHMS(p.wilt_seconds)],
    ];
    if (s.seeds?.[m.key] !== undefined) out.push([T.seeds, formatNum(s.seeds[m.key])]);
    return out;
  }

  function create() {
    el = h('div', { class: 'res-tip', role: 'status' });
    document.addEventListener?.('pointerdown', (e) => {
      if (pinned && !el.contains(e.target) && !item.el.contains(e.target)) close();
    });
    document.addEventListener?.('keydown', (e) => {
      if (e.key === 'Escape') close();
    });
    window.addEventListener?.('resize', close);
  }

  function draw() {
    const m = item.model;
    if (!el) create();
    if (!el.parentNode) document.body.append(el);
    el.className = `res-tip tint-${m.tint}${pinned ? ' pinned' : ''}`;
    clear(el);
    el.append(h('strong', { text: `${m.icon} ${m.name}` }), h('span', { class: 'res-tip-qty', text: formatNum(m.amount) }));
    if (!pinned) el.append(h('span', { class: 'res-tip-hint', text: T.resMore }));
    else {
      if (m.description) el.append(h('p', { text: m.description }));
      const rows = details(m);
      if (rows.length > 0) el.append(h('dl', {}, ...rows.flatMap(([k, v]) => [h('dt', { text: k }), h('dd', { text: v })])));
    }
    place();
  }

  function place() {
    if (!item.el.getBoundingClientRect) return;
    const r = item.el.getBoundingClientRect();
    const [w, t] = [el.offsetWidth, el.offsetHeight];
    const left = Math.max(8, Math.min(document.documentElement.clientWidth - w - 8, r.left + r.width / 2 - w / 2));
    const top = r.bottom + 8 + t <= window.innerHeight ? r.bottom + 8 : Math.max(8, r.top - t - 8);
    el.style.setProperty('left', `${Math.round(left)}px`);
    el.style.setProperty('top', `${Math.round(top)}px`);
  }

  function close() {
    el?.remove();
    item = null;
    pinned = false;
  }

  return {
    hover(it) {
      if (pinned) return;
      item = it;
      draw();
    },
    leave() {
      if (!pinned) close();
    },
    click(it) {
      if (pinned && item === it) return close();
      item = it;
      pinned = true;
      draw();
    },
    /** Suit les nouvelles quantités tant qu'elle est ouverte. */
    refresh() {
      if (!item) return;
      if (item.el.parentNode) draw();
      else close();
    },
    isPinned: () => pinned,
    close,
  };
}
