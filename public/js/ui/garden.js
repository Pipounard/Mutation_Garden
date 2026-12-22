import { h, clear } from './dom.js';
import { serverNow } from '../store.js';
import { openMenu, closeMenu } from './menu.js';
import { formatHMS, formatNum } from './format.js';
import { plantIcon } from './icons.js';
import { panZoom, DRAG_PX } from './panzoom.js';
import { attachLongPress } from './gestures.js';
import { gardenerSprite } from './gardener.js';
import { openGardenerConfig, refreshGardenerConfig } from './gardener-config.js';
import { getLeftHarvest } from '../prefs.js';
import { T, getLang, displayKey } from './i18n.js';

// Tous les jardins sont posés côte à côte sur le même plan déplaçable/zoomable.
let root, stageEl, seedsEl;
let grids = []; // [{ wrap, label, gridEl, cells: [{el, fill, timer, name, icon}], prev }]
let layoutKey = null;
let actions;
let dragging = false;
let selectedSeed = null;
let lastState = null;
let refreshAsked = new Set();
let seedsKey = null;
let pz = null;
// Jardinier : élément superposé à une case (n'occupe pas la parcelle)
let gardenerEl = null, gardenerKey = null, zoneSticky = false, moving = false, moveBar = null;
let lastGardenerDrop = 0;
let gestureOpts = {}; // minuteurs injectables (tests) : { setTimer, clearTimer, now, delay }
let lastSeedPointer = 'mouse';
let abortDrag = null;

export function setGestureOptions(o) {
  gestureOpts = o || {};
}

// Désarme le sachet choisi (Échap, changement d'onglet, fermeture de dialogue, tap hors du jardin).
export function disarmSeed() {
  if (!selectedSeed) return;
  selectedSeed = null;
  seedsKey = null;
  if (lastState) renderSeeds(lastState);
}

const isMenuKey = (e) => e.key === 'ContextMenu' || (e.shiftKey && e.key === 'F10');

function gardenCells(g) {
  if (!lastState) return [];
  if (lastState.gardens) return lastState.gardens[g]?.cells ?? [];
  return g === 0 ? lastState.grid.cells : [];
}

function resetDrag() {
  if (!dragging) return;
  dragging = false;
  if (lastState) renderGarden(lastState);
}

export function initGarden(el, acts) {
  root = el;
  actions = acts;
  seedsEl = h('div', { class: 'seeds' });
  stageEl = h('div', { class: 'garden-stage' });
  clear(root);
  const viewport = h('div', { class: 'garden-viewport' }, stageEl);
  pz = panZoom(viewport, stageEl);
  const zbtn = (key, text, fn) => {
    const b = h('button', { type: 'button', class: 'btn zoom-btn', text, title: T[key], 'aria-label': T[key], 'data-i18n-aria': key });
    b.addEventListener('click', fn);
    return b;
  };
  const zoomBar = h('div', { class: 'zoom-bar', role: 'group' }, zbtn('zoomOut', '−', pz.zoomOut), zbtn('zoomReset', '⌖', pz.recenter), zbtn('zoomIn', '+', pz.zoomIn));
  root.append(
    h(
      'div',
      { class: 'tray' },
      h('div', { class: 'tray-head' }, h('h2', { class: 'tray-label', text: T.garden, 'data-i18n': 'garden' }), buildMoveBar(), zoomBar),
      viewport,
      h('p', { class: 'pan-hint', text: T.panHint, 'data-i18n': 'panHint' }),
    ),
    h('div', { class: 'seedbox' }, h('h2', { class: 'seedbox-label', text: T.seeds, 'data-i18n': 'seeds' }), seedsEl),
  );
  // Un drag ne doit jamais geler le rendu : on le réarme sur tout événement de fin.
  for (const ev of ['dragend', 'drop', 'pointerdown', 'mouseup']) document.addEventListener(ev, resetDrag, true);
  document.addEventListener('visibilitychange', resetDrag);
  window.addEventListener('blur', resetDrag);
  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') {
      if (moving) stopMove();
      disarmSeed();
    }
  });
  // Tap hors du jardin, fermeture d'un dialogue : on désarme.
  document.addEventListener('click', (e) => {
    const t = e.target;
    if (t && t.isConnected === false) return; // sachet cliqué : renderSeeds vient de le remplacer, ce n'est pas un clic dehors
    if (t && t.closest && !t.closest('#garden') && !t.closest('#ctx-menu')) disarmSeed();
  });
  document.addEventListener('close', () => disarmSeed(), true);
  setInterval(tickBars, 250);
}

// Appelée à chaque réponse serveur.
export function resetDragging() {
  dragging = false;
}

function buildCell(g, i) {
  const fill = h('div', { class: 'fill' });
  const timer = h('span', { class: 'timer' });
  const icon = h('span', { class: 'cell-icon', 'aria-hidden': 'true' });
  const name = h('span', { class: 'plant-name' });
  const el = h('div', { class: 'cell', dataset: { index: String(i), garden: String(g) }, tabindex: '0' }, icon, name, timer, h('div', { class: 'bar' }, fill));
  el.addEventListener('dragover', (e) => {
    if (lastState && gardenCells(g)[i] === null) e.preventDefault();
  });
  el.addEventListener('drop', (e) => {
    e.preventDefault();
    const id = e.dataTransfer.getData('text/plain');
    dragging = false;
    if (id) actions.plant(id, i, g);
  });
  const lp = attachLongPress(el, (pt) => onCellMenu(pt, g, i), gestureOpts);
  el.addEventListener('click', (e) => {
    if (lp.onClick(e)) return; // le tap qui suit un appui long est supprimé
    onLeftClick(e, g, i);
  });
  el.addEventListener('contextmenu', (e) => {
    if (lp.onContextMenu(e)) return; // doublon natif après un appui long
    e.preventDefault();
    onCellMenu(e, g, i);
  });
  el.addEventListener('keydown', (e) => {
    if (e.key === 'Enter' || e.key === ' ' || isMenuKey(e)) {
      e.preventDefault();
      const r = el.getBoundingClientRect();
      if (isMenuKey(e) && !gardenCells(g)[i]) return; // touche menu : jamais de semis implicite
      onCellMenu({ clientX: r.left + 10, clientY: r.bottom, stopPropagation() {} }, g, i);
    }
  });
  return { el, fill, timer, name, icon };
}

// (Re)construit les grilles quand le nombre de jardins, la taille ou la langue change.
function buildGrids(sizes) {
  const count = sizes.length;
  clear(stageEl);
  grids = [];
  for (let g = 0; g < count; g++) {
    const size = sizes[g]; // chaque jardin a sa propre taille
    const gridEl = h('div', { class: 'grid' });
    gridEl.style.setProperty('--grid-size', String(size));
    const label = h('div', { class: 'grid-label', text: T.gardenN(g + 1) });
    label.hidden = count < 2;
    const cells = [];
    for (let i = 0; i < size * size; i++) {
      const c = buildCell(g, i);
      cells.push(c);
      gridEl.append(c.el);
    }
    const wrap = h('div', { class: 'garden-plot', role: 'group', 'aria-label': T.gardenN(g + 1) }, label, gridEl);
    grids.push({ wrap, label, gridEl, cells, prev: null });
    stageEl.append(wrap);
  }
  // Nouvelle disposition : on recadre une fois la mise en page faite.
  (typeof requestAnimationFrame === 'function' ? requestAnimationFrame : (fn) => setTimeout(fn, 0))(() => pz && pz.fit());
}

// Clic gauche : plante la graine choisie sur une case vide ; sur une plante, récolte si l'option est active.
// Le menu (Harvest / Remove) n'apparaît qu'au clic droit ou au clavier.
function onLeftClick(e, g, i) {
  e.stopPropagation();
  closeMenu();
  if (moving) {
    stopMove();
    actions.moveGardener(i, g);
    return;
  }
  const cell = gardenCells(g)[i];
  if (!cell) {
    if (selectedSeed) actions.plant(selectedSeed, i, g);
    return;
  }
  if (getLeftHarvest() && cell.status === 'mature') actions.harvest(i, g);
}

function onCellMenu(e, g, i) {
  e.stopPropagation();
  if (moving) {
    stopMove();
    closeMenu();
    return;
  }
  const cell = gardenCells(g)[i];
  if (!cell) {
    closeMenu();
    if (selectedSeed) actions.plant(selectedSeed, i, g);
    return;
  }
  const items = [];
  if (cell.status !== 'wilted') {
    items.push({ label: T.harvest, disabled: cell.status !== 'mature', onSelect: () => actions.harvest(i, g) });
  }
  items.push({ label: T.remove, disabled: false, onSelect: () => actions.remove(i, g) });
  openMenu(e.clientX, e.clientY, items);
}

// ---------- Jardinier ----------
function buildMoveBar() {
  const cancel = h('button', { type: 'button', class: 'btn', text: T.cancel, 'data-i18n': 'cancel' });
  cancel.addEventListener('click', (e) => {
    e.stopPropagation();
    stopMove();
  });
  moveBar = h('div', { class: 'move-bar', role: 'status' }, h('span', { text: T.moveHint, 'data-i18n': 'moveHint' }), cancel);
  moveBar.hidden = true;
  return moveBar;
}

function startMove() {
  moving = true;
  zoneSticky = false;
  showZone(false);
  stageEl.classList.add('moving');
  moveBar.hidden = false;
}

function stopMove() {
  moving = false;
  stageEl.classList.remove('moving');
  moveBar.hidden = true;
}

function showZone(on) {
  for (const gr of grids) for (const ce of gr.cells) ce.el.classList.remove('in-zone');
  const gd = lastState && lastState.gardener;
  if (!on || !gd) return;
  for (const idx of gd.zone) grids[gd.garden]?.cells[idx]?.el.classList.add('in-zone');
}

function buildGardenerEl(gd) {
  const el = h('div', { class: 'gardener', role: 'button', tabindex: '0', title: `${T.gardenerAria(gd.level)} - ${T.gardenerHint}`, 'aria-label': T.gardenerAria(gd.level), dataset: { level: String(gd.level) } });
  const svg = gardenerSprite(gd.level);
  if (svg) el.append(svg);
  const menuAt = (x, y) => {
    const cur = lastState && lastState.gardener;
    if (!cur) return;
    openMenu(x, y, [
      { label: T.moveGardener, disabled: false, onSelect: startMove },
      { label: T.configGardener, disabled: false, onSelect: () => openGardenerConfig(() => lastState, actions) },
    ]);
  };
  el.addEventListener('mouseenter', () => showZone(true));
  el.addEventListener('mouseleave', () => showZone(zoneSticky));
  const lp = attachLongPress(el, (pt) => {
    if (abortDrag) abortDrag();
    menuAt(pt.clientX, pt.clientY);
  }, { ...gestureOpts, manualDown: true });
  el.addEventListener('pointerdown', (e) => {
    lp.down(e);
    startGardenerDrag(e, el, lp);
  });
  el.addEventListener('click', (e) => {
    if (lp.onClick(e)) return;
    if (Date.now() - lastGardenerDrop < 400) {
      e.stopPropagation();
      return;
    }
    e.stopPropagation();
    closeMenu();
    if (moving) {
      stopMove();
      return;
    }
    zoneSticky = !zoneSticky;
    showZone(zoneSticky);
  });
  el.addEventListener('contextmenu', (e) => {
    if (lp.onContextMenu(e)) return;
    e.preventDefault();
    e.stopPropagation();
    menuAt(e.clientX, e.clientY);
  });
  el.addEventListener('keydown', (e) => {
    if (e.key === 'Enter' || e.key === ' ' || isMenuKey(e)) {
      e.preventDefault();
      e.stopPropagation();
      const r = el.getBoundingClientRect();
      menuAt(r.left, r.bottom);
    }
  });
  return el;
}

// Glisser-déposer du Jardinier (pointeur : souris et tactile). Le plan ne se déplace pas pendant le glisser ;
// un fantôme suit le pointeur, la case visée est surlignée, le serveur valide le déplacement au lâcher.
function startGardenerDrag(e, el, lp) {
  if (e.pointerType === 'mouse' && e.button !== 0) return;
  e.stopPropagation();
  if (e.isPrimary === false) return; // pointeurs secondaires ignorés
  if (abortDrag) abortDrag();
  try { el.setPointerCapture(e.pointerId); } catch { /* ignoré */ }
  const pid = e.pointerId;
  const sx = e.clientX;
  const sy = e.clientY;
  let ghost = null;
  let over = null;
  const setOver = (t) => {
    if (over === t) return;
    if (over) over.classList.remove('drop-target');
    over = t;
    if (over) over.classList.add('drop-target');
  };
  const move = (ev) => {
    if (ev.pointerId !== undefined && ev.pointerId !== pid) return;
    if (!ghost) {
      if (Math.hypot(ev.clientX - sx, ev.clientY - sy) < DRAG_PX) return;
      if (lp && lp.fired) return; // l'appui long s'est armé le premier
      if (lp) lp.cancel(); // le glisser s'arme : l'appui long est annulé
      closeMenu();
      if (moving) stopMove();
      zoneSticky = false;
      showZone(false);
      ghost = el.cloneNode(true);
      ghost.classList.add('gardener-ghost');
      ghost.removeAttribute('tabindex');
      document.body.append(ghost);
      el.classList.add('dragging-src');
      stageEl.classList.add('gardener-drag');
    }
    ghost.style.setProperty('left', `${ev.clientX}px`);
    ghost.style.setProperty('top', `${ev.clientY}px`);
    const hit = document.elementFromPoint(ev.clientX, ev.clientY);
    const cell = hit && hit.closest ? hit.closest('.cell') : null;
    setOver(cell && stageEl.contains(cell) ? cell : null);
  };
  const end = (ev) => {
    if (ev.pointerId !== undefined && ev.pointerId !== pid) return;
    document.removeEventListener('pointermove', move);
    document.removeEventListener('pointerup', end);
    document.removeEventListener('pointercancel', end);
    try { el.releasePointerCapture(pid); } catch { /* ignoré */ }
    if (abortDrag === abort) abortDrag = null;
    if (!ghost) return;
    ghost.remove();
    el.classList.remove('dragging-src');
    stageEl.classList.remove('gardener-drag');
    const target = over;
    setOver(null);
    lastGardenerDrop = Date.now();
    if (ev.type === 'pointerup' && target) actions.moveGardener(Number(target.dataset.index), Number(target.dataset.garden));
  };
  // Appui long déclenché : le glisser est abandonné sans déplacement.
  const abort = () => end({ type: 'pointercancel', pointerId: pid });
  abortDrag = abort;
  document.addEventListener('pointermove', move);
  document.addEventListener('pointerup', end);
  document.addEventListener('pointercancel', end);
}

// Place le personnage sur sa case et colore les parcelles qu'il gère : auto-h (récolte), auto-r (replantation).
function placeGardener(s) {
  const gd = s.gardener;
  const zone = gd ? new Set(gd.zone) : new Set();
  grids.forEach((gr, g) => {
    const auto = s.gardens?.[g]?.auto;
    gr.cells.forEach((ce, i) => {
      const managed = !!gd && g === gd.garden && zone.has(i);
      const v = auto && Number.isInteger(auto[i]) ? auto[i] : 3;
      ce.el.classList.toggle('auto-h', managed && (v & 1) !== 0);
      ce.el.classList.toggle('auto-r', managed && (v & 2) !== 0);
    });
  });
  refreshGardenerConfig();
  if (!gd) {
    if (gardenerEl) gardenerEl.remove();
    gardenerEl = null;
    gardenerKey = null;
    if (moving) stopMove();
    return;
  }
  const key = JSON.stringify([gd.level, getLang(), layoutKey]);
  if (key !== gardenerKey || !gardenerEl) {
    if (gardenerEl) gardenerEl.remove();
    gardenerEl = buildGardenerEl(gd);
    gardenerKey = key;
  }
  const target = grids[gd.garden]?.cells[gd.cell]?.el;
  if (target && gardenerEl.parentNode !== target) target.append(gardenerEl);
  showZone(zoneSticky);
}

function renderSeeds(s) {
  clear(seedsEl);
  for (const [id, p] of Object.entries(s.plants_catalog)) {
    if (!p.discovered) continue;
    const stock = p.seed_free ? Infinity : (s.seeds[id] ?? 0);
    const empty = stock < 1;
    const count = p.seed_free ? '∞' : stock;
    const item = h(
      'div',
      {
        class: 'seed sachet' + (empty ? ' empty' : '') + (selectedSeed === id ? ' selected armed' : ''),
        draggable: empty ? null : 'true',
        role: 'button',
        tabindex: empty ? '-1' : '0',
        'aria-disabled': empty ? 'true' : 'false',
        'aria-pressed': selectedSeed === id ? 'true' : 'false',
        'aria-label': T.seedItem(p.name, count) + (selectedSeed === id ? `, ${T.seedArmed}` : ''),
      },
      h('span', { class: 'sachet-icon', 'aria-hidden': 'true', text: plantIcon(s, id) }),
      h('span', { class: 'sachet-name', 'aria-hidden': 'true', text: p.name }),
      h('span', { class: 'sachet-count', 'aria-hidden': 'true', text: formatNum(count) }),
    );
    if (!empty) {
      item.addEventListener('pointerdown', (e) => { lastSeedPointer = e.pointerType || 'mouse'; });
      item.addEventListener('dragstart', (e) => {
        if (lastSeedPointer !== 'mouse') { e.preventDefault(); return; } // tactile : pas de DnD HTML5, on arme par tap
        dragging = true;
        e.dataTransfer.setData('text/plain', id);
        e.dataTransfer.effectAllowed = 'copy';
      });
      const select = () => {
        selectedSeed = selectedSeed === id ? null : id;
        seedsKey = null;
        if (lastState) renderSeeds(lastState);
      };
      item.addEventListener('click', select);
      item.addEventListener('keydown', (e) => {
        if (e.key === 'Enter' || e.key === ' ') {
          e.preventDefault();
          select();
        }
      });
    }
    seedsEl.append(item);
  }
}

function cellText(c, now) {
  if (c.status === 'growing') return formatHMS(c.ready_at - now);
  if (c.status === 'mature') return T.withersIn(formatHMS(c.wilt_at - now));
  return T.withered;
}

// Dernière minute avant de faner : la plante mûre passe au rouge.
const WILT_SOON = 60;
const wiltsSoon = (c, now) => c !== null && c.status === 'mature' && c.wilt_at - now < WILT_SOON;

const refreshKey = (g, i, c) => `${g}:${i}:${c.status}:${c.status === 'growing' ? c.ready_at : c.wilt_at}`;

export function renderGarden(s) {
  lastState = s;
  const size = s.grid_size ?? s.grid.size;
  const sizes = (s.gardens ?? [{}]).map((g) => g.size ?? size);
  const lk = JSON.stringify([sizes, getLang()]);
  if (lk !== layoutKey) {
    layoutKey = lk;
    buildGrids(sizes);
  }
  const cur = selectedSeed && s.plants_catalog[selectedSeed];
  if (selectedSeed && (!cur || !cur.discovered || (!cur.seed_free && (s.seeds[selectedSeed] ?? 0) < 1))) {
    selectedSeed = null;
  }
  // Pendant un drag on ne reconstruit pas la liste de graines (l'élément dragué doit rester dans le DOM).
  const sk = JSON.stringify([displayKey(), s.seeds, Object.entries(s.plants_catalog).map(([id, p]) => [id, p.discovered, p.name])]);
  if (sk !== seedsKey && !dragging) {
    seedsKey = sk;
    renderSeeds(s);
  }
  const now = serverNow();
  const keys = new Set();
  grids.forEach((gr, g) => {
    const sigs = [];
    gardenCells(g).forEach((c, i) => {
      const ce = gr.cells[i];
      if (!ce) return;
      const sig = c ? `${c.plant}:${c.planted_at}` : null;
      sigs[i] = sig;
      if (gr.prev && sig !== null && gr.prev[i] !== sig) pulse(ce.el, c.origin === 'mutation' ? 'flash' : 'shake');
      ce.icon.textContent = c ? plantIcon(s, c.plant) : '';
      ce.el.classList.toggle('planted', c !== null);
      ce.el.classList.toggle('mature', c !== null && c.status === 'mature');
      ce.el.classList.toggle('wilt-soon', wiltsSoon(c, now));
      ce.el.classList.toggle('wilted', c !== null && c.status === 'wilted');
      ce.name.textContent = c ? (s.plants_catalog[c.plant]?.name ?? c.plant) : '';
      ce.timer.textContent = c ? cellText(c, now) : '';
      ce.fill.style.setProperty('width', barWidth(c, now));
      ce.el.setAttribute('aria-label', c ? T.cellLabel(ce.name.textContent, c.status) : T.emptyCell);
      if (c) keys.add(refreshKey(g, i, c));
    });
    gr.prev = sigs;
  });
  refreshAsked = new Set([...refreshAsked].filter((k) => keys.has(k)));
  placeGardener(s);
}

// Mise à jour visuelle toutes les 250 ms sans reconstruire les nœuds ; un seul refresh serveur par événement.
function tickBars() {
  if (!lastState) return;
  const now = serverNow();
  grids.forEach((gr, g) => {
    gardenCells(g).forEach((c, i) => {
      const ce = gr.cells[i];
      if (!c || !ce) return;
      let remaining;
      if (c.status === 'growing') {
        remaining = c.ready_at - now;
      } else if (c.status === 'mature') {
        remaining = c.wilt_at - now;
        ce.el.classList.toggle('wilt-soon', wiltsSoon(c, now));
      } else {
        return;
      }
      ce.fill.style.setProperty('width', barWidth(c, now));
      ce.timer.textContent = cellText(c, now);
      const key = refreshKey(g, i, c);
      if (remaining <= 0 && !refreshAsked.has(key)) {
        refreshAsked.add(key);
        actions.refresh();
      }
    });
  });
}

// Barre d'une case : monte par crans de 10 % pendant la pousse, puis se vide en continu jusqu'au flétrissement.
export function barWidth(c, now) {
  if (!c) return '0%';
  const ratio = (a, b) => (b > a ? Math.max(0, Math.min(1, (now - a) / (b - a))) : 1);
  if (c.status === 'growing') return `${Math.floor(ratio(c.planted_at, c.ready_at) * 10) * 10}%`;
  if (c.status === 'mature') return `${Math.round((1 - ratio(c.ready_at, c.wilt_at)) * 1000) / 10}%`;
  return '0%';
}

// Relance une animation CSS courte (secousse à la plantation, flash doré à la mutation).
function pulse(el, cls) {
  el.classList.remove('shake');
  el.classList.remove('flash');
  void el.offsetWidth;
  el.classList.add(cls);
  setTimeout(() => el.classList.remove(cls), 700);
}
