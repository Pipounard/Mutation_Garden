import { h, clear } from './dom.js';
import { T, getLang, displayKey } from './i18n.js';
import { plantIcon } from './icons.js';
import { formatShort, sellGain } from './format.js';
import { resourceList } from './resource-item.js';
import { createTip } from './resource-tip.js';
import { loadResourceView, saveResourceView } from '../viewprefs.js';

// Barre de ressources : monnaies (s.currencies) puis étagère des plantes (s.plants_catalog + s.plants).
// Tout vient de l'état envoyé par le serveur : une plante ou une monnaie ajoutée au catalogue apparaît d'elle-même.
// Trois niveaux : étagère repliée, étagère (une ligne qui défile), inventaire détaillé (panneau par-dessus le jardin).
const MANY = 12; // au-delà, l'inventaire se range par catégorie et propose une recherche
const TINTS = ['leaf', 'mint', 'sun', 'moon', 'gold', 'violet', 'ember', 'rose', 'teal', 'sand']; // secours si le catalogue n'en donne pas
const bars = new WeakMap();
let quietOnce = false;

/** Le prochain état remplace toute la partie (import, remise à zéro) : ne pas annoncer de faux gains. */
export function skipNextGains() {
  quietOnce = true;
}

export function renderHeader(root, s) {
  if (!bars.has(root)) bars.set(root, createBar(root));
  bars.get(root)(s, quietOnce);
  quietOnce = false;
}

const currencyModels = (s) => (s.currencies ?? []).map((c) => ({ ...c, key: c.id, full: c.main, lang: displayKey() }));

function plantModels(s) {
  return Object.entries(s.plants_catalog)
    .map(([id, p], i) => ({ id, p, tint: p.tint ?? TINTS[i % TINTS.length] }))
    .filter(({ p }) => p.discovered)
    .map(({ id, p, tint }) => {
      const amount = s.plants[id] ?? 0;
      const value = sellGain(p.sell_price ?? 0, amount, p.sell_bonus_pct ?? 0);
      return { key: id, isPlant: true, icon: plantIcon(s, id), name: p.name, amount, tint, value, category: p.category ?? null, lang: displayKey() };
    });
}

const button = (cls, attrs = {}) => h('button', { type: 'button', class: cls, ...attrs });

function createBar(root) {
  const view = loadResourceView();
  let state = null;
  let first = true;
  let panelOpen = false;
  let filter = '';
  let category = null;
  const tip = createTip(() => state);

  // --- monnaies
  const mainBox = h('div', { class: 'res-main' });
  const pills = h('div', { class: 'res-currencies' });
  const badges = h('div', { class: 'res-badges' });
  const mainList = resourceList(mainBox, 'res-currency res-currency-main', tip);
  const pillList = resourceList(pills, 'res-currency', tip);

  // --- étagère
  const toggle = button('res-toggle', { 'aria-controls': 'res-shelf' });
  const shelf = h('div', { class: 'res-shelf', id: 'res-shelf', role: 'group' });
  const shelfList = resourceList(shelf, 'res-plant', tip);
  const prev = button('res-arrow', { text: '‹' });
  const next = button('res-arrow', { text: '›' });
  const note = h('span', { class: 'res-note' });
  const more = button('res-more', { 'aria-controls': 'res-panel' });

  // --- inventaire détaillé
  const search = h('input', { type: 'search', class: 'res-search' });
  const chips = h('div', { class: 'res-chips', role: 'group' });
  const hideBox = h('input', { type: 'checkbox', class: 'maxed-box' });
  const hideText = h('span');
  const compactBox = h('input', { type: 'checkbox', class: 'maxed-box' });
  const compactText = h('span');
  const summary = h('p', { class: 'res-summary' });
  const sectionsEl = h('div', { class: 'res-sections' });
  const none = h('p', { class: 'muted' });
  const panel = h('div', { class: 'res-panel', id: 'res-panel', role: 'region' },
    h('div', { class: 'res-tools' }, search, chips,
      h('label', { class: 'maxed-toggle' }, hideBox, hideText),
      h('label', { class: 'maxed-toggle' }, compactBox, compactText)),
    summary, sectionsEl, none);
  const sections = new Map(); // catégorie -> { el, title, list }
  let chipKey = null;

  hideBox.checked = view.hide_empty;
  compactBox.checked = view.compact;
  clear(root);
  root.append(
    h('div', { class: 'res-top' }, mainBox, pills, badges),
    h('div', { class: 'res-stock' }, toggle, prev, shelf, note, next, more),
    panel,
  );

  const setPref = (key, value) => {
    view[key] = value;
    saveResourceView(view);
    draw(true);
  };
  const setPanel = (open) => {
    panelOpen = open;
    draw(true);
  };
  toggle.addEventListener('click', () => setPref('shelf', !view.shelf));
  hideBox.addEventListener('change', () => setPref('hide_empty', hideBox.checked));
  compactBox.addEventListener('change', () => setPref('compact', compactBox.checked));
  more.addEventListener('click', () => setPanel(!panelOpen));
  search.addEventListener('input', () => {
    filter = search.value.trim().toLowerCase();
    draw(true);
  });
  root.addEventListener('keydown', (e) => {
    if (e.key !== 'Escape' || !panelOpen || tip.isPinned()) return;
    setPanel(false);
    more.focus();
  });

  // --- défilement de l'étagère : molette, flèches, doigt
  const overflow = () => shelf.scrollWidth - shelf.clientWidth;
  function arrows() {
    const on = view.shelf && overflow() > 2;
    prev.hidden = !on;
    next.hidden = !on;
    prev.disabled = shelf.scrollLeft <= 1;
    next.disabled = shelf.scrollLeft >= overflow() - 1;
  }
  const slide = (dir) => shelf.scrollBy({ left: dir * shelf.clientWidth * 0.8, behavior: 'smooth' });
  prev.addEventListener('click', () => slide(-1));
  next.addEventListener('click', () => slide(1));
  shelf.addEventListener('scroll', () => {
    tip.close();
    arrows();
  }, { passive: true });
  shelf.addEventListener('wheel', (e) => {
    if (!(overflow() > 2) || Math.abs(e.deltaX) > Math.abs(e.deltaY)) return;
    e.preventDefault();
    shelf.scrollLeft += e.deltaY;
  }, { passive: false });
  if (typeof ResizeObserver !== 'undefined') new ResizeObserver(arrows).observe(shelf);

  const visible = (m) => !view.hide_empty || m.amount > 0;

  /** Filtres par catégorie ; reconstruits seulement si la liste, le choix ou la langue change (garde le focus). */
  function drawChips(cats) {
    const list = cats.size > 1 ? [[null, T.resAll], ...cats] : [];
    const key = JSON.stringify([list, category]);
    if (key === chipKey) return;
    chipKey = key;
    clear(chips);
    for (const [id, label] of list) {
      const chip = button('res-chip', { 'aria-pressed': String(category === id), text: label });
      chip.addEventListener('click', () => {
        category = id;
        draw(true);
        chips.childNodes[list.findIndex(([x]) => x === id)]?.focus?.();
      });
      chips.append(chip);
    }
  }

  /** Section d'une catégorie, à sa place dans l'ordre du catalogue. */
  function section(id, rank) {
    if (!sections.has(id)) {
      const title = h('h3');
      const grid = h('div', { class: 'res-grid' });
      const el = h('section', {}, title, grid);
      sections.set(id, { el, title, list: resourceList(grid, 'res-plant res-card', tip) });
    }
    const sec = sections.get(id);
    const at = sectionsEl.childNodes[rank] ?? null;
    if (at !== sec.el) sectionsEl.insertBefore(sec.el, at);
    return sec;
  }

  function drawPanel(models) {
    const many = models.length > MANY;
    const cats = new Map(models.filter((m) => many && m.category).map((m) => [m.category.id, m.category.name]));
    if (category !== null && !cats.has(category)) category = null;
    drawChips(cats);
    search.hidden = !many;
    if (search.hidden) filter = search.value = '';
    search.setAttribute('placeholder', T.resSearch);
    search.setAttribute('aria-label', T.resSearch);
    hideText.textContent = T.resHideEmpty;
    compactText.textContent = T.resCompact;
    const sum = (key) => formatShort(models.reduce((n, m) => n + m[key], 0));
    summary.textContent = T.resSummary(models.length, sum('amount'), sum('value'));

    for (const [id, sec] of sections) if (id !== '' && !cats.has(id)) sec.el.hidden = true;
    let shown = 0;
    for (const [rank, id] of [...cats.keys(), ''].entries()) {
      const sec = section(id, rank);
      const list = models
        .filter((m) => (many && m.category ? m.category.id : '') === id && (category === null || category === id) && visible(m) && m.name.toLowerCase().includes(filter))
        .map((m) => ({ ...m, extra: T.costMoney(formatShort(m.value)) }));
      sec.title.textContent = id === '' ? T.resOther : cats.get(id);
      sec.title.hidden = cats.size === 0;
      sec.list.sync(list, { quiet: true });
      sec.el.hidden = list.length === 0;
      shown += list.length;
    }
    none.hidden = shown > 0;
    none.textContent = T.resNone;
  }

  /** quiet : changement d'affichage ou nouvelle partie, donc ni gain ni nouveauté à signaler. */
  function draw(quiet) {
    const s = state;
    const currencies = currencyModels(s);
    mainList.sync(currencies.filter((m) => m.main), { quiet });
    pillList.sync(currencies.filter((m) => !m.main), { quiet });
    pills.hidden = pillList.items.size === 0;
    clear(badges);
    if (s.market?.status === 'open') badges.append(h('span', { class: 'res-badge', text: '★ ' + T.marketRepShort(s.market.rep.level) }));

    const plants = plantModels(s);
    toggle.textContent = `${view.shelf ? '▾' : '▸'} ${T.resStock}`;
    toggle.setAttribute('aria-expanded', String(view.shelf));
    toggle.setAttribute('title', view.shelf ? T.resFold : T.resUnfold);
    root.classList.toggle('is-compact', view.compact);
    shelf.hidden = !view.shelf;
    shelf.setAttribute('aria-label', T.resStock);
    const added = shelfList.sync(plants, { quiet, show: visible });
    if (added.length > 0 && view.shelf) added.at(-1).el.scrollIntoView?.({ block: 'nearest', inline: 'nearest', behavior: 'smooth' });
    const empty = shelfList.items.size === 0;
    note.hidden = view.shelf && !empty;
    note.textContent = view.shelf ? T.resAllHidden : T.resKinds(plants.length);
    prev.setAttribute('aria-label', T.resPrev);
    next.setAttribute('aria-label', T.resNext);
    more.textContent = panelOpen ? T.close : T.resInventory;
    more.setAttribute('aria-expanded', String(panelOpen));
    panel.hidden = !panelOpen;
    panel.setAttribute('aria-label', T.resInventory);
    if (panelOpen) drawPanel(plants);
    tip.refresh();
    arrows();
  }

  return (s, quiet) => {
    state = s;
    draw(quiet || first);
    first = false;
  };
}
