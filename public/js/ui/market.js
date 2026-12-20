import { h, clear } from './dom.js';
import { T, getLang } from './i18n.js';
import { formatHMS } from './format.js';
import { plantIcon, currencyIcon } from './icons.js';
import { customerSprite } from './customer-svg.js';

// Onglet Golden Market. Le serveur décide de tout (temps, prix, tirages, déblocages) : on affiche ce que contient s.market.
// Le compte à rebours n'est qu'un affichage décroissant depuis next_in ; à zéro, on redemande l'état au serveur.
let key = null;
let timer = null;
let countEl = null;
let baseSeconds = 0;
let baseAt = 0;
let refreshed = false;
let lastActions = null;

export function stopMarketTimer() {
  if (timer !== null) clearTimeout(timer);
  timer = null;
}

function paintCountdown() {
  if (!countEl) return;
  const left = Math.max(0, baseSeconds - (Date.now() - baseAt) / 1000);
  countEl.textContent = T.marketNext(formatHMS(left));
  if (left <= 0) {
    if (!refreshed && lastActions) {
      refreshed = true;
      lastActions.refresh();
    }
    return;
  }
  timer = setTimeout(paintCountdown, 1000);
}

function startCountdown(el, nextIn, actions) {
  stopMarketTimer();
  countEl = el;
  baseSeconds = Number(nextIn) || 0;
  baseAt = Date.now();
  refreshed = false;
  lastActions = actions;
  paintCountdown();
}

function sprite(type, persona) {
  const s = customerSprite(type, persona);
  return h('div', { class: `customer c-${type}`, role: 'img', 'aria-label': T.customerType(type) }, s);
}

function renderLocked(root) {
  root.append(h('p', { class: 'muted market-locked', text: T.marketLocked }));
}

function renderClosed(root, s, actions) {
  const m = s.market;
  const parts = Object.entries(m.open_cost).map(([pid, q]) => `${q} ${s.plants_catalog[pid]?.name ?? '???'}`);
  const cost = parts.join(' + ');
  const btn = h('button', { type: 'button', class: 'btn' + (m.can_open ? ' ready' : ''), text: T.marketOpen, 'aria-label': T.marketOpenAria(cost) });
  btn.disabled = !m.can_open;
  btn.addEventListener('click', () => actions.openMarket());
  root.append(
    h('div', { class: 'market-closed' },
      sprite('normal', 0),
      h('p', { text: T.marketClosed }),
      h('div', { class: 'bp-buy' }, h('span', { class: 'bp-cost', text: T.marketOpenCost(cost) }), btn)),
  );
}

function stand(s, m, actions) {
  const wrap = h('section', { class: 'market-stand', 'aria-label': T.marketStand });
  const c = m.customer;
  if (c === null) {
    const cnt = h('p', { class: 'market-countdown', role: 'timer' });
    wrap.append(h('div', { class: 'market-empty' }, sprite('normal', 0), h('div', {}, h('p', { class: 'muted', text: T.marketEmpty }), cnt)));
    startCountdown(cnt, m.next_in, actions);
    return wrap;
  }
  stopMarketTimer();
  countEl = null;
  const items = h('ul', { class: 'order-items' });
  for (const it of c.items) {
    const enough = it.owned >= it.qty;
    items.append(h('li', { class: 'order-item' + (enough ? ' enough' : ' short'), dataset: { plant: it.plant } },
      h('span', { class: 'order-icon', 'aria-hidden': 'true', text: plantIcon(s, it.plant) }),
      h('span', { class: 'order-name', text: it.name }),
      h('span', { class: 'order-qty', text: T.marketNeed(it.owned, it.qty) })));
  }
  const btn = h('button', { type: 'button', class: 'btn' + (c.can_deliver ? ' ready' : ''), text: T.marketDeliver, 'aria-label': T.marketDeliverAria(c.reward) });
  btn.disabled = c.can_deliver !== true;
  btn.addEventListener('click', () => {
    btn.disabled = true; // anti double clic ; la clé de rendu est invalidée : le prochain état (succès, échec ou rafraîchissement) reconstruit le bouton
    key = null;
    actions.deliver();
  });
  wrap.append(
    sprite(c.type, c.persona),
    h('div', { class: 'bubble' },
      h('div', { class: 'bubble-head' }, h('strong', { class: 'cust-name', text: c.name }), h('span', { class: 'cust-type t-' + c.type, text: T.customerType(c.type) })),
      h('p', { class: 'cust-line', text: c.line }),
      items,
      h('div', { class: 'bubble-foot' }, h('span', { class: 'reward', text: T.marketReward(c.reward) }), btn)),
  );
  return wrap;
}

function statsBlock(m) {
  const st = m.stats;
  const row = (label, v) => h('div', { class: 'stat' }, h('dt', { text: label }), h('dd', { text: String(v) }));
  return h('section', { class: 'market-stats' }, h('h3', { text: T.marketStats }),
    h('dl', {}, row(T.statDelivered, st.delivered), row(T.statEarned, st.earned), row(T.statVip, st.vip_seen), row(T.statStreak, st.streak), row(T.statBest, st.best_streak)));
}

function upgradeCard(u, mastery, tokens, actions) {
  if (u.locked) {
    return h('div', { class: 'row market-up locked', dataset: { id: u.id } }, h('span', { class: 'label', text: T.marketUpLocked }), h('span', { class: 'muted', text: mastery ? T.masteryLocked : T.marketUpLockedHint }));
  }
  const maxed = u.next_cost === null;
  const btn = h('button', { type: 'button', class: 'btn' + (u.can_buy ? ' ready' : ''), text: T.marketBuy, 'aria-label': maxed ? T.max : T.marketBuyAria(u.name, T.costTokens(u.next_cost)) });
  btn.disabled = !u.can_buy;
  btn.addEventListener('click', () => {
    btn.disabled = true; // anti double clic ; le rendu suivant reconstruit le bouton
    key = null;
    if (mastery) actions.buyMastery(u.id);
    else actions.buyMarketUpgrade(u.id);
  });
  return h('div', { class: 'row market-up upgrade' + (mastery ? ' mastery' : ''), dataset: { id: u.id } },
    h('span', { class: 'label', text: `${u.name} (${T.level(u.level, u.max_level)})` }),
    h('span', { class: 'muted', text: u.description }),
    h('span', { class: 'cost', text: maxed ? T.max : T.costTokens(u.next_cost) }),
    btn);
}

function upgradesBlock(m, actions) {
  const sec = h('section', { class: 'market-ups' }, h('h3', { text: T.marketUpgrades }));
  for (const u of m.upgrades) sec.append(upgradeCard(u, false, m.tokens, actions));
  const ms = h('section', { class: 'market-mastery' }, h('h3', { text: T.marketMastery }), h('p', { class: 'muted', text: T.marketMasteryHint }));
  for (const u of m.mastery ?? []) ms.append(upgradeCard(u, true, m.tokens, actions));
  return [sec, ms];
}

function renderOpen(root, s, actions) {
  const m = s.market;
  const wallet = h('div', { class: 'wallet' },
    h('span', { class: 'tokens', text: `${currencyIcon(s, 'tokens')} ${T.marketTokens(m.tokens)}` }),
    h('span', { class: 'rep', text: m.rep.next_at_points === null ? T.marketRepMax(m.rep.level, m.rep.points) : T.marketRep(m.rep.level, m.rep.points, m.rep.next_at_points) }));
  root.append(wallet, stand(s, m, actions), statsBlock(m), ...upgradesBlock(m, actions));
}

export function renderMarket(root, s, actions) {
  const m = s.market ?? { status: 'locked' };
  const k = JSON.stringify([getLang(), m.status, m.status === 'open' ? { ...m, next_in: 0 } : m, s.plants_catalog]);
  if (k === key) {
    // même contenu : seul le décompte avance (l'état serveur a pu changer next_in)
    if (m.status === 'open' && m.customer === null && countEl && Math.abs(baseSeconds - (Date.now() - baseAt) / 1000 - m.next_in) > 2) startCountdown(countEl, m.next_in, actions);
    return;
  }
  key = k;
  stopMarketTimer();
  countEl = null;
  clear(root);
  if (m.status === 'open') renderOpen(root, s, actions);
  else if (m.status === 'closed') renderClosed(root, s, actions);
  else renderLocked(root);
}
