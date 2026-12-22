import { h, clear } from './dom.js';
import { T, getLang, displayKey } from './i18n.js';
import { plantIcon, currencyIcon } from './icons.js';
import { formatNum, formatShort, sellGain } from './format.js';

// Onglet Statistiques : lecture seule. Les compteurs viennent du serveur (s.stats) ; le reste se déduit de l'état affiché ailleurs.
const COLS = ['harvested', 'auto', 'planted', 'mutated', 'lost', 'pulled', 'sold', 'income', 'used', 'seeds_won', 'seeds_bought'];
const keys = new WeakMap();

const pct = (a, b) => (b > 0 ? T.fmtPct(formatNum(Math.round((a / b) * 1000) / 10)) : '–');
const cash = (n) => T.costMoney(formatShort(n));
const exact = (n) => T.costMoney(formatNum(n));

/** Durée lisible : « 2 j 4 h », « 3 h 12 min », « 5 min ». */
function duration(sec) {
  const m = Math.max(0, Math.floor(sec / 60));
  return T.statDuration(Math.floor(m / 1440), Math.floor((m % 1440) / 60), m % 60);
}

function collect(s) {
  const st = s.stats;
  const plants = Object.entries(st.plants).map(([id, c]) => {
    const p = s.plants_catalog[id];
    const stock = s.plants[id] ?? 0;
    return { id, name: p.name, icon: plantIcon(s, id), stock, value: sellGain(p.sell_price, stock, p.sell_bonus_pct), seeds: p.seed_free ? null : (s.seeds[id] ?? 0), found: st.found[id], ...c, all: c.harvested + c.auto };
  });
  const sum = (k) => plants.reduce((n, p) => n + p[k], 0);
  const cells = (s.gardens ?? []).flatMap((g) => g.cells);
  const status = (x) => cells.filter((c) => c?.status === x).length;
  const ups = Object.values(s.upgrades);
  return { s, st, plants, sum, cells, status, ups, spent: st.spent_upgrades + st.spent_blueprints + st.spent_seeds };
}

const section = (title, ...body) => h('section', { class: 'stat-section' }, h('h3', { text: title }), ...body);

const tile = (label, value, title) => h('div', { class: 'stat-tile', title }, h('span', { class: 'stat-label', text: label }), h('strong', { class: 'stat-value', text: value }));

function list(rows) {
  return h('dl', { class: 'stat-list' }, ...rows.filter(Boolean).map(([k, v, title]) => h('div', { title }, h('dt', { text: k }), h('dd', { text: v }))));
}

/** Barres horizontales d'une seule mesure, triées ; nom et valeur toujours écrits. */
function bars(title, rows, format) {
  const data = rows.filter((r) => r.value > 0).sort((a, b) => b.value - a.value);
  const max = data[0]?.value ?? 0;
  const total = data.reduce((n, r) => n + r.value, 0);
  const body = data.length === 0
    ? h('p', { class: 'muted', text: T.statNothing })
    : h('ul', { class: 'stat-bars' }, ...data.map((r) => {
      const fill = h('span', { class: 'stat-fill' });
      fill.style.setProperty('width', `${Math.max(1, (r.value / max) * 100)}%`);
      return h('li', { title: `${r.name} : ${formatNum(r.value)} (${pct(r.value, total)})` },
        h('span', { class: 'stat-bar-name' }, r.icon ? h('span', { class: 'stat-ico', 'aria-hidden': 'true', text: r.icon }) : null, r.name),
        h('span', { class: 'stat-track', 'aria-hidden': 'true' }, fill),
        h('span', { class: 'stat-bar-val', text: format(r.value) }),
        h('span', { class: 'stat-bar-pct', text: pct(r.value, total) }));
    }));
  return h('div', { class: 'stat-chart' }, h('h4', { text: title }), body);
}

function table(d) {
  const cell = (c, v) => (c === 'income' ? cash(v) : formatShort(v));
  const head = h('tr', {}, h('th', { scope: 'col', text: T.statPlant }), h('th', { scope: 'col', text: T.resStock }), h('th', { scope: 'col', text: T.seeds }), ...COLS.map((c) => h('th', { scope: 'col', text: T['statCol_' + c] })));
  const row = (p) => h('tr', {}, h('th', { scope: 'row', text: `${p.icon} ${p.name}` }), h('td', { text: formatShort(p.stock) }), h('td', { text: p.seeds === null ? '∞' : formatShort(p.seeds) }), ...COLS.map((c) => h('td', { title: formatNum(p[c]), text: cell(c, p[c]) })));
  const foot = h('tr', { class: 'stat-total' }, h('th', { scope: 'row', text: T.statTotal }), h('td', { text: formatShort(d.sum('stock')) }), h('td', { text: '' }), ...COLS.map((c) => h('td', { title: formatNum(d.sum(c)), text: cell(c, d.sum(c)) })));
  return h('div', { class: 'stat-table-wrap', tabindex: '0', role: 'region', 'aria-label': T.statByPlant }, h('table', { class: 'stat-table' }, h('thead', {}, head), h('tbody', {}, ...d.plants.map(row), foot)));
}

/** Absent tant que le Golden Market n'est pas débloqué ; à zéro tant que le stand n'est pas ouvert. */
function market(d) {
  if ((d.s.market?.status ?? 'locked') === 'locked') return null;
  const m = { stats: { delivered: 0, earned: 0, vip_seen: 0, streak: 0, best_streak: 0 }, rep: { level: 0 }, ...d.s.market };
  const icon = currencyIcon(d.s, 'tokens');
  return section(T.tabMarket, list([
    [T.statDelivered, formatNum(m.stats.delivered)],
    [T.statEarned, `${icon} ${formatNum(m.stats.earned)}`],
    [T.statTokensSpent, `${icon} ${formatNum(d.st.tokens_spent)}`],
    [T.statTokensAvg, m.stats.delivered > 0 ? `${icon} ${formatNum(Math.round(m.stats.earned / m.stats.delivered))}` : '–'],
    [T.statStreak, formatNum(m.stats.streak)],
    [T.statBest, formatNum(m.stats.best_streak)],
    [T.statVip, formatNum(m.stats.vip_seen)],
    [T.statReputation, formatNum(m.rep.level)],
  ]));
}

function build(s) {
  const d = collect(s);
  const { st, plants, sum } = d;
  const date = new Date(st.since * 1000).toLocaleDateString(getLang() === 'fr' ? 'fr-FR' : 'en-US', { day: 'numeric', month: 'long', year: 'numeric' });
  const hours = st.play_seconds / 3600;
  const perHour = (n) => (st.play_seconds >= 600 ? n / hours : null);
  const grown = sum('all');
  const finished = grown + sum('lost');
  const levels = d.ups.reduce((n, u) => n + u.level, 0);
  const maxLevels = d.ups.reduce((n, u) => n + u.max_level, 0);
  const best = (k) => plants.reduce((b, p) => (p[k] > (b?.[k] ?? 0) ? p : b), null);
  const top = (k) => (best(k) ? `${best(k).icon} ${best(k).name}` : '–');
  const value = sum('value');
  const incomeHour = perHour(st.earned);
  const harvestHour = perHour(grown);
  const found = plants.filter((p) => p.found !== undefined).sort((a, b) => a.found - b.found);

  return [
    h('p', { class: 'stat-intro', text: st.complete ? T.statSinceStart(date) : T.statSinceUpdate(date) }),
    h('div', { class: 'stat-tiles' },
      tile(T.statPlayTime, duration(st.play_seconds)),
      tile(T.statIncome, cash(st.earned), exact(st.earned)),
      tile(T.statHarvests, formatShort(grown), formatNum(grown)),
      tile(T.statMutations, formatShort(sum('mutated')), formatNum(sum('mutated'))),
      tile(T.statBestSale, cash(st.best_sale), exact(st.best_sale)),
      tile(T.statUpgradesBought, formatNum(st.upgrades_bought))),

    section(T.statMoney,
      list([
        [T.statBalance, exact(s.money)],
        [T.statMaxMoney, exact(st.max_money)],
        [T.statIncome, exact(st.earned)],
        [T.statSpent, exact(d.spent)],
        [T.statPerHour, incomeHour === null ? '–' : cash(Math.round(incomeHour)), T.statPerHourHelp],
        [T.statSales, formatNum(st.sales)],
        [T.statAvgSale, st.sales > 0 ? cash(Math.round(st.earned / st.sales)) : '–'],
        [T.statStockValue, exact(value)],
        [T.statWealth, exact(s.money + value), T.statWealthHelp],
      ]),
      h('div', { class: 'stat-charts' },
        bars(T.statIncomeByPlant, plants.map((p) => ({ name: p.name, icon: p.icon, value: p.income })), cash),
        bars(T.statSpending, [[T.upgrades, st.spent_upgrades], [T.tabBlueprints, st.spent_blueprints], [T.seeds, st.spent_seeds]].map(([name, v]) => ({ name, value: v })), cash))),

    section(T.garden,
      list([
        [T.statPlanted, formatNum(sum('planted'))],
        [T.statByHand, formatNum(sum('harvested'))],
        [T.statByGardener, `${formatNum(sum('auto'))} (${pct(sum('auto'), grown)})`],
        [T.statMutations, formatNum(sum('mutated'))],
        [T.statLost, formatNum(sum('lost')), T.statLostHelp],
        [T.statPulled, formatNum(sum('pulled'))],
        [T.statSuccess, pct(grown, finished), T.statSuccessHelp],
        [T.statHarvestHour, harvestHour === null ? '–' : formatShort(Math.round(harvestHour)), T.statPerHourHelp],
        [T.statUsed, formatNum(sum('used')), T.statUsedHelp],
        [T.statSeedsWon, formatNum(sum('seeds_won'))],
        [T.statSeedsBought, formatNum(sum('seeds_bought'))],
      ]),
      h('div', { class: 'stat-charts' },
        bars(T.statHarvestByPlant, plants.map((p) => ({ name: p.name, icon: p.icon, value: p.all })), formatShort),
        bars(T.statMutationByPlant, plants.map((p) => ({ name: p.name, icon: p.icon, value: p.mutated })), formatShort))),

    section(T.statNow, list([
      [T.statGardens, (s.gardens ?? []).map((g) => `${g.size}x${g.size}`).join(' + ')],
      [T.statPlots, T.statOf(d.cells.filter(Boolean).length, d.cells.length)],
      [T.statGrowing, formatNum(d.status('growing'))],
      [T.statRipe, formatNum(d.status('mature'))],
      [T.statWithered, formatNum(d.status('wilted'))],
      [T.statInStock, formatNum(sum('stock'))],
      [T.statSeedStock, formatNum(plants.reduce((n, p) => n + (p.seeds ?? 0), 0))],
    ])),

    section(T.statProgress, list([
      [T.statKinds, formatNum(plants.length)],
      [T.statPlans, formatNum((s.blueprints ?? []).filter((b) => b.owned).length)],
      [T.statLevels, `${T.statOf(levels, maxLevels)} (${pct(levels, maxLevels)})`, T.statLevelsHelp],
      [T.statMaxed, T.statOf(d.ups.filter((u) => u.level >= u.max_level).length, d.ups.length), T.statLevelsHelp],
      [T.statTopHarvest, top('all')],
      [T.statTopIncome, top('income')],
      [T.statTopMutation, top('mutated')],
      ...found.map((p) => [T.statFound(p.name), st.complete ? (p.found - st.since < 60 ? T.statAtStart : T.statAfter(duration(p.found - st.since))) : new Date(p.found * 1000).toLocaleString(getLang() === 'fr' ? 'fr-FR' : 'en-US', { dateStyle: 'medium', timeStyle: 'short' })]),
    ])),

    market(d),
    section(T.statByPlant, table(d)),
  ].filter(Boolean);
}

/** Ne redessine que si une donnée a changé ; garde le défilement du tableau. */
export function renderStats(root, s) {
  const key = JSON.stringify([displayKey(), s.stats, s.money, s.plants, s.seeds, s.upgrades, s.blueprints, s.market, (s.gardens ?? []).map((g) => g.cells.map((c) => c?.status ?? null))]);
  if (keys.get(root) === key) return;
  const left = root.querySelectorAll('.stat-table-wrap')[0]?.scrollLeft ?? 0;
  let body;
  try {
    body = build(s);
  } catch (e) {
    console.error(e);
    body = [h('p', { class: 'muted', text: T.statUnavailable })]; // jamais un onglet vide sans explication
  }
  keys.set(root, key);
  clear(root);
  root.append(h('div', { class: 'stats' }, ...body));
  const wrap = root.querySelectorAll('.stat-table-wrap')[0];
  if (wrap && left) wrap.scrollLeft = left;
}
