import { h, clear } from './dom.js';
import { collapsible } from './collapse.js';
import { formatEffect, sellGain } from './format.js';
import { canAfford, costLabel, openUpgradeDetail, refreshUpgradeDetail } from './upgrade-detail.js';
import { T } from './i18n.js';
import { loadView, saveView } from '../viewprefs.js';

let built = false;
let sellBody, seedsSec, seedsBody, upsBody, hintEl, showBox, lastS;
const view = loadView();
const GARDEN_KEY = '_garden';
const seedCards = new Map(); // id -> {el, name, price, stock, btn}
const groups = new Map();
const sellRows = new Map(); // id -> {row, label, range, out, gain, btn, all, price, bonus}

function buildOnce(root) {
  if (built) return;
  const b = collapsible('shop_sell', T.sell, 'sell');
  const sd = collapsible('shop_seeds', T.seeds, 'seeds');
  const c = collapsible('shop_upgrades', T.upgrades, 'upgrades');
  sellBody = b.body;
  seedsSec = sd.el;
  seedsSec.hidden = true;
  seedsBody = h('div', { class: 'seed-grid' });
  sd.body.append(seedsBody);
  upsBody = c.body;
  hintEl = h('p', { class: 'muted upgrades-hint', text: T.moreUpgrades, 'data-i18n': 'moreUpgrades' });
  hintEl.hidden = true;
  upsBody.append(hintEl);
  clear(root);
  root.append(buildViewBar(), b.el, sd.el, c.el);
  built = true;
}

function buildViewBar() {
  showBox = h('input', { type: 'checkbox', id: 'show-maxed', class: 'maxed-box' });
  showBox.checked = !view.hide_maxed;
  showBox.addEventListener('change', () => {
    view.hide_maxed = !showBox.checked;
    saveView(view);
    if (lastS) applyView(lastS);
  });
  const label = h('label', { class: 'maxed-toggle', for: 'show-maxed' }, showBox, h('span', { text: T.showMaxed, 'data-i18n': 'showMaxed' }));
  return h('div', { class: 'viewbar', role: 'group', 'aria-label': T.viewBarLabel, 'data-i18n-aria': 'viewBarLabel' }, label);
}

export function renderShop(root, s, actions) {
  buildOnce(root);
  lastS = s;
  renderSell(s, actions);
  renderSeeds(s, actions);
  renderUpgrades(s, actions);
  applyView(s);
}

// Filtre Hide Maxed : purement client, ne touche que les cartes d'amélioration au niveau maximal.
function applyView(s) {
  const on = view.hide_maxed;
  showBox.checked = !on;
  for (const [id, u] of Object.entries(s.upgrades)) {
    const g = groups.get(u.target.plant_id ?? GARDEN_KEY);
    const c = g && g.cards.get(id);
    if (!c) continue;
    const maxed = u.next_cost === null && u.next_locked !== true;
    const hide = on && maxed;
    c.el.hidden = hide;
    c.el.classList.toggle('is-maxed', maxed);
  }
  for (const g of groups.values()) {
    const all = [...g.cards.values()];
    g.el.hidden = on && all.length > 0 && all.every((c) => c.el.hidden);
  }
}

// Cartes de graines créées une fois par plante puis mises à jour en place.
function renderSeeds(s, actions) {
  const present = [];
  for (const [id, p] of Object.entries(s.plants_catalog)) {
    if (p.discovered === true && p.seed_free === false && typeof p.seed_price === 'number') present.push(id);
  }
  for (const id of present) {
    const p = s.plants_catalog[id];
    let c = seedCards.get(id);
    if (!c) {
      c = {
        name: h('span', { class: 'seed-name' }),
        price: h('span', { class: 'seed-price' }),
        stock: h('span', { class: 'seed-stock' }),
        btn: h('button', { type: 'button', class: 'btn', text: T.buy, 'data-i18n': 'buy' }),
      };
      c.el = h('div', { class: 'seed-card', dataset: { plant: id } }, c.name, c.price, c.stock, c.btn);
      c.btn.addEventListener('click', () => actions.buySeed(id));
      seedCards.set(id, c);
    }
    const n = s.seeds[id] ?? 0;
    c.name.textContent = p.name;
    c.price.textContent = T.costMoney(p.seed_price);
    c.stock.textContent = T.seedStock(n);
    c.btn.setAttribute('aria-label', T.buyAria(p.name, p.seed_price));
    c.btn.disabled = s.money < p.seed_price || n >= s.max_count;
  }
  for (const [id, c] of seedCards) {
    if (!present.includes(id)) {
      c.el.remove();
      seedCards.delete(id);
    }
  }
  let ref = null;
  for (const id of [...present].reverse()) {
    const c = seedCards.get(id);
    if (c.el.parentNode !== seedsBody || c.el.nextSibling !== ref) seedsBody.insertBefore(c.el, ref);
    ref = c.el;
  }
  seedsSec.hidden = present.length === 0;
}

// Lignes de vente créées une fois par plante puis mises à jour en place (le glissement n'est pas interrompu).
function renderSell(s, actions) {
  const present = new Set();
  for (const [id, p] of Object.entries(s.plants_catalog)) {
    if (!p.discovered) continue;
    const stock = s.plants[id] ?? 0;
    if (stock < 1) continue;
    present.add(id);
    const max = stock;
    let r = sellRows.get(id);
    if (!r) {
      const range = h('input', { type: 'range', min: '1', max: String(max), step: '1', value: '1', class: 'slider' });
      const out = h('input', { type: 'number', min: '1', step: '1', value: '1', inputmode: 'numeric', class: 'qty' });
      const gain = h('span', { class: 'gain muted' });
      const label = h('span', { class: 'label' });
      const btn = h('button', { type: 'button', class: 'btn', text: T.sell, 'data-i18n': 'sell' });
      const all = h('button', { type: 'button', class: 'btn sell-all', text: T.sellAll, 'data-i18n': 'sellAll' });
      const row = h('div', { class: 'row sell-row' }, label, range, out, gain, h('span', { class: 'sell-btns' }, btn, all));
      r = { row, label, range, out, gain, btn, all, price: 0 };
      range.addEventListener('input', () => {
        updateSell(r);
        r.out.value = r.range.value;
      });
      // saisie au clavier : le curseur suit ; un nombre vide ou hors limites est corrigé en quittant le champ
      out.addEventListener('input', () => {
        const n = Math.floor(Number(out.value));
        if (n >= 1) {
          r.range.value = String(Math.min(n, Number(r.range.max)));
          updateSell(r);
        }
      });
      out.addEventListener('change', () => { out.value = r.range.value; });
      out.addEventListener('keydown', (e) => { if (e.key === 'Enter') out.blur(); });
      btn.addEventListener('click', () => actions.sell(id, Number(r.range.value)));
      all.addEventListener('click', () => actions.sellAll(id));
      sellRows.set(id, r);
    }
    const cur = Number(r.range.value);
    r.range.max = String(max);
    r.range.value = String(Math.max(1, Math.min(Number.isFinite(cur) ? cur : 1, max)));
    r.out.setAttribute('max', String(max));
    r.out.setAttribute('aria-label', T.sellQty(p.name));
    if (document.activeElement !== r.out) r.out.value = r.range.value; // ne pas gêner la frappe
    r.price = p.sell_price;
    r.bonus = p.sell_bonus_pct ?? 0;
    r.label.textContent = T.sellLabel(p.name, p.sell_price_effective ?? p.sell_price, stock);
    r.all.setAttribute('title', T.gain(sellGain(r.price, stock, r.bonus)));
    updateSell(r);
  }
  for (const [id, r] of sellRows) {
    if (!present.has(id)) {
      r.row.remove();
      sellRows.delete(id);
    }
  }
  // ordre stable : les lignes sont ajoutées dans l'ordre du catalogue
  let ref = null;
  for (const id of [...present].reverse()) {
    const r = sellRows.get(id);
    if (r.row.parentNode !== sellBody || r.row.nextSibling !== ref) sellBody.insertBefore(r.row, ref);
    ref = r.row;
  }
  const empty = sellBody.querySelector('.empty-sell');
  if (present.size === 0) {
    if (!empty) sellBody.append(h('p', { class: 'muted empty-sell', text: T.noPlantsToSell }));
  } else if (empty) {
    empty.remove();
  }
}

function updateSell(r) {
  const q = Number(r.range.value);
  r.gain.textContent = T.gain(sellGain(r.price, q, r.bonus));
}

// Groupes (un <details> par plante) et cartes créés une fois, mis à jour en place.
// Le serveur décide de ce qui est visible : on affiche tout ce que contient s.upgrades, sans logique de déblocage.
function renderUpgrades(s, actions) {
  const wanted = [];
  const titles = new Map();
  for (const [id, u] of Object.entries(s.upgrades)) {
    const pid = u.target.plant_id ?? GARDEN_KEY;
    wanted.push([id, u, pid]);
    titles.set(pid, u.target.plant_id === null ? T.gardenSelectLabel : u.target.plant_name);
  }
  const order = [...Object.keys(s.plants_catalog).filter((p) => titles.has(p)), ...[...titles.keys()].filter((p) => !(p in s.plants_catalog))];
  for (const pid of order) {
    let g = groups.get(pid);
    if (!g) {
      const sec = collapsible('shop_up_' + pid, '');
      g = { el: sec.el, body: sec.body, title: sec.el.querySelector('summary'), cards: new Map() };
      groups.set(pid, g);
    }
    g.title.textContent = titles.get(pid);
  }
  // les groupes sont insérés avant l'indice (hintEl reste en dernier)
  let ref = hintEl;
  for (const pid of [...order].reverse()) {
    const g = groups.get(pid);
    if (g.el.parentNode !== upsBody || g.el.nextSibling !== ref) upsBody.insertBefore(g.el, ref);
    ref = g.el;
  }
  for (const [pid, g] of groups) {
    if (!order.includes(pid)) {
      g.el.remove();
      groups.delete(pid);
    }
  }
  hintEl.hidden = !(s.locked_upgrades > 0);
  const seen = new Set();
  for (const [id, u, pid] of wanted) {
    seen.add(id);
    const g = groups.get(pid);
    let c = g.cards.get(id);
    if (!c) {
      c = {
        el: h('div', { class: 'row upgrade has-detail' }),
        label: h('span', { class: 'label', role: 'button', tabindex: '0', 'aria-haspopup': 'dialog' }),
        name: h('span', { class: 'up-name' }),
        lv: h('span', { class: 'up-level' }),
        desc: h('span', { class: 'muted' }),
        effect: h('span', { class: 'effect' }),
        cost: h('span', { class: 'cost' }),
        btn: h('button', { type: 'button', class: 'btn', text: T.upgrade, 'data-i18n': 'upgrade' }),
      };
      c.btn.addEventListener('click', () => actions.buyUpgrade(id));
      // toute la carte ouvre le détail ; au clavier, c'est le nom
      c.el.addEventListener('click', (e) => { if (e.target !== c.btn) openUpgradeDetail(lastS, id, actions); });
      c.label.addEventListener('keydown', (e) => {
        if (e.key !== 'Enter' && e.key !== ' ') return;
        e.preventDefault();
        openUpgradeDetail(lastS, id, actions);
      });
      c.label.append(c.name, c.lv);
      c.el.append(c.label, c.desc, c.effect, c.cost, c.btn);
      g.cards.set(id, c);
      g.body.append(c.el);
    }
    const locked = u.next_locked === true;
    const maxed = u.next_cost === null && !locked;
    let costText = locked ? (u.next_lock_kind === 'blueprint' ? T.nextLockedBlueprint : T.nextLocked) : T.max;
    let affordable = false;
    if (!maxed && !locked) {
      affordable = canAfford(s, u.next_cost);
      costText = costLabel(s, u.next_cost);
    }
    const bonus = u.bonus_levels ?? 0;
    c.name.textContent = u.name;
    c.lv.textContent = ` (${bonus > 0 ? T.levelMastery(u.level, u.max_level, bonus) : T.level(u.level, u.max_level)})`;
    c.label.setAttribute('aria-label', T.upgradeDetails(u.name));
    c.el.classList.toggle('has-mastery', bonus > 0);
    c.desc.textContent = u.description;
    if (locked) c.effect.textContent = formatEffect(u.unit, u.current);
    else if (maxed) c.effect.textContent = T.effectMax(formatEffect(u.unit, u.current));
    else c.effect.textContent = T.effectNext(formatEffect(u.unit, u.current), formatEffect(u.unit, u.next));
    c.cost.textContent = costText;
    // texte coupé par « … » : complet au survol
    c.name.setAttribute('title', u.name);
    for (const e of [c.desc, c.effect, c.cost]) e.setAttribute('title', e.textContent);
    c.btn.disabled = maxed || locked || !affordable;
    c.btn.classList.toggle('ready', !maxed && !locked && affordable);
  }
  // même ordre que le catalogue, même pour une amélioration débloquée plus tard
  const last = new Map();
  for (const [id, , pid] of wanted) {
    const g = groups.get(pid);
    const { el } = g.cards.get(id);
    const prev = last.get(pid) ?? null;
    const at = prev ? prev.nextSibling : g.body.firstChild;
    if (at !== el) g.body.insertBefore(el, at);
    last.set(pid, el);
  }
  refreshUpgradeDetail(s);
  // cartes disparues du state (ne devrait pas arriver) : retirées
  for (const g of groups.values()) {
    for (const [id, c] of g.cards) {
      if (!seen.has(id)) {
        c.el.remove();
        g.cards.delete(id);
      }
    }
  }
}
