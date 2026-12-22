import { act, fetchState, isBusy, onFatal } from './api.js';
import { getState, setState, subscribe } from './store.js';
import { renderHeader, skipNextGains } from './ui/header.js';
import { initGarden, renderGarden, resetDragging } from './ui/garden.js';
import { initMenu } from './ui/menu.js';
import { renderShop } from './ui/shop.js';
import { renderBlueprints } from './ui/blueprints.js';
import { renderMarket } from './ui/market.js';
import { renderStats } from './ui/stats.js';
import { T, getLang, applyStatic, displayKey, setNotation } from './ui/i18n.js';
import { loadPrefs, applyTheme, applyLang, loadAutoColors, applyAutoColors, loadNotation } from './prefs.js';
import { initTabs, fitTabs } from './ui/tabs.js';
import { initOptions } from './ui/options.js';

const $ = (id) => document.getElementById(id);
let toastTimer = null;
let shopKey = null;
let bpKeyLast = null;

function toast(msg) {
  const t = $('toast');
  t.textContent = msg;
  t.classList.add('show');
  clearTimeout(toastTimer);
  toastTimer = setTimeout(() => t.classList.remove('show'), 2000);
}

onFatal((msg) => {
  const b = $('banner');
  b.textContent = msg;
  b.hidden = false;
});

async function run(promise) {
  const r = await promise;
  if (r.state) {
    resetDragging();
    setState(r.state);
  }
  if (!r.ok && r.message) toast(r.message);
  if (r.save_failed) toast(T.save_failed);
  if (r.ok && r.seed_gained === true) toast(T.seedGained);
  else if (r.ok && r.seed_gained === false) toast(T.noSeed);
  return r;
}

/** L'état reçu remplace la partie : la barre de ressources n'annonce pas la différence comme un gain. */
async function runNewGame(promise) {
  const r = await promise;
  if (r.ok) skipNextGains();
  return run(r);
}

const actions = {
  plant: (seed, cell, garden = 0) => run(act('plant', garden > 0 ? { seed, cell, garden } : { seed, cell })),
  harvest: (cell, garden = 0) => run(act('harvest', garden > 0 ? { cell, garden } : { cell })),
  remove: (cell, garden = 0) => run(act('remove', garden > 0 ? { cell, garden } : { cell })),
  buyBlueprint: async (recipe) => {
    const r = await run(act('buy_blueprint', { recipe }));
    if (r.ok) {
      const bp = getState()?.blueprints?.find((b) => b.recipe === recipe);
      toast(T.bpBought(bp?.result_name ?? '???'));
    }
    return r;
  },
  openMarket: async () => {
    const r = await run(act('open_market'));
    if (r.ok) toast(T.marketOpened);
    return r;
  },
  deliver: async () => {
    const r = await run(act('deliver'));
    if (r.ok && typeof r.reward === 'number') toast(r.perfect === true ? T.marketDeliveredPerfect(r.reward) : T.marketDelivered(r.reward));
    return r;
  },
  buyMarketUpgrade: (upgrade) => run(act('buy_market_upgrade', { upgrade })),
  buyMastery: (upgrade) => run(act('buy_mastery', { upgrade })),
  sell: (plant, qty) => run(act('sell', { plant, qty })),
  sellAll: (plant) => run(act('sell_all', { plant })),
  buyUpgrade: (upgrade) => run(act('buy_upgrade', { upgrade })),
  moveGardener: (cell, garden = 0) => run(act('gardener_move', garden > 0 ? { cell, garden } : { cell })),
  configCell: (cell, garden, harvest, replant) => run(act('cell_config', garden > 0 ? { cell, garden, harvest, replant } : { cell, harvest, replant })),
  buySeed: async (plant, qty = 1) => {
    const before = getState()?.seeds?.[plant] ?? 0;
    const r = await run(act('buy_seed', qty === 1 ? { plant } : { plant, qty }));
    if (r.ok) {
      const s = getState();
      toast(T.seedBought(s?.plants_catalog?.[plant]?.name ?? plant, Math.max(1, (s?.seeds?.[plant] ?? 0) - before)));
    }
    return r;
  },
  refresh: () => run(fetchState()),
  exportSave: () => run(act('export')),
  importSave: (data) => runNewGame(act('import', { data })),
  reset: () => runNewGame(act('reset', { confirm: true })),
};

function syncMarketTab(s) {
  const tab = $('tab-market');
  if (!tab) return;
  const locked = (s.market?.status ?? 'locked') === 'locked';
  const changed = tab.hidden !== locked;
  tab.hidden = locked; // affiché seulement une fois l'orchidée dorée découverte
  tab.disabled = locked;
  tab.setAttribute('aria-disabled', String(locked));
  if (changed) fitTabs();
  if (locked && tab.getAttribute('aria-selected') === 'true') $('tab-shop').click();
}

/** Les statistiques ne se dessinent que lorsque leur onglet est ouvert. */
function syncStats(s) {
  if (s && !$('panel-stats').hidden) renderStats($('stats'), s);
}

const prefs = loadPrefs();
applyTheme(prefs.theme);
applyLang(prefs.lang);
setNotation(loadNotation());
applyAutoColors(loadAutoColors());
applyStatic();

initTabs((tab) => { if (tab === 'stats') syncStats(getState()); });
initMenu();
initGarden($('garden'), actions);

function renderAll(s) {
  renderHeader($('header-stats'), s);
  renderGarden(s);
  const key = JSON.stringify([displayKey(), s.money, s.seeds, s.plants, s.upgrades, s.plants_catalog, s.locked_upgrades, s.max_count]);
  if (key !== shopKey) {
    shopKey = key;
    renderShop($('shop'), s, actions);
  }
  renderMarket($('market'), s, actions);
  syncMarketTab(s);
  syncStats(s);
  const bpKey = JSON.stringify([displayKey(), s.money, s.plants, s.blueprints, s.plants_catalog, s.grid_size, s.market?.tokens ?? null]);
  if (bpKey !== bpKeyLast) {
    bpKeyLast = bpKey;
    renderBlueprints($('blueprints'), s, actions);
  }
}

subscribe(renderAll);

const options = initOptions($('options'), {
  exportSave: actions.exportSave,
  importSave: actions.importSave,
  reset: actions.reset,
  toast,
  changeNotation: () => {
    const s = getState();
    if (s) renderAll(s);
  },
  changeLang: (l) => {
    applyLang(l);
    applyStatic();
    fitTabs();
    options.sync();
    const s = getState();
    if (s) renderAll(s);
    actions.refresh();
  },
});

actions.refresh();
setInterval(() => {
  if (!isBusy() && getState()) actions.refresh();
}, 5000);
