import { h, clear } from './dom.js';
import { T, getLang, getNotation, setNotation } from './i18n.js';
import { THEMES, LANGS, loadPrefs, savePrefs, saveNotation, applyTheme, getLeftHarvest, setLeftHarvest, AUTO_COLORS, loadAutoColors, saveAutoColors, applyAutoColors } from '../prefs.js';
import { confirmDialog } from './modal.js';

const MAX_LEN = 32768;
const THEME_KEYS = { meadow: 'themeMeadow', night: 'themeNight', autumn: 'themeAutumn', ocean: 'themeOcean' };
const LANG_KEYS = { en: 'langEn', fr: 'langFr' };

// api : { exportSave(), importSave(data), reset(), toast(msg), changeLang(lang) } ; nœuds créés UNE fois.
export function initOptions(root, api) {
  clear(root);
  let busy = false;
  const prefs = loadPrefs();
  const i18n = (tag, key, props = {}) => h(tag, { ...props, 'data-i18n': key, text: T[key] });

  // Thème : pastilles d'encre (boutons à bascule)
  const themeBtns = [];
  const syncTheme = () => {
    for (const b of themeBtns) b.el.setAttribute('aria-pressed', b.id === prefs.theme ? 'true' : 'false');
  };
  const themeSet = h('div', { class: 'ink-row', role: 'group', 'aria-labelledby': 'opt-theme-h' });
  for (const id of THEMES) {
    const el = h('button', { type: 'button', class: 'choice ink', dataset: { theme: id } }, h('span', { class: 'swatch', 'data-swatch': id, 'aria-hidden': 'true' }), i18n('span', THEME_KEYS[id]));
    el.addEventListener('click', () => {
      prefs.theme = applyTheme(id);
      savePrefs(prefs);
      syncTheme();
    });
    themeBtns.push({ id, el });
    themeSet.append(el);
  }
  syncTheme();

  // Langue : boutons francs EN / FR
  const langBtns = [];
  const syncLang = () => {
    for (const b of langBtns) b.el.setAttribute('aria-pressed', b.id === getLang() ? 'true' : 'false');
  };
  const langSet = h('div', { class: 'lang-row', role: 'group', 'aria-labelledby': 'opt-lang-h' });
  for (const id of LANGS) {
    const el = h('button', { type: 'button', class: 'btn lang-btn', lang: id, 'aria-label': T[LANG_KEYS[id]], text: id.toUpperCase() });
    el.addEventListener('click', () => {
      prefs.lang = id;
      savePrefs(prefs);
      api.changeLang(id);
      syncLang();
      syncHarvest();
      syncSci();
      syncColors();
    });
    langBtns.push({ id, el });
    langSet.append(el);
  }
  syncLang();

  // Jeu : récolte au clic gauche (bouton à bascule ON/OFF)
  const harvestBtn = h('button', { type: 'button', class: 'btn toggle-btn', id: 'opt-left-harvest', 'aria-describedby': 'opt-left-harvest-hint' });
  const syncHarvest = () => {
    const on = getLeftHarvest();
    harvestBtn.setAttribute('aria-pressed', on ? 'true' : 'false');
    harvestBtn.textContent = on ? T.toggleOn : T.toggleOff;
  };
  harvestBtn.addEventListener('click', () => {
    setLeftHarvest(!getLeftHarvest());
    syncHarvest();
  });
  syncHarvest();

  // Nombres : notation scientifique (bouton à bascule ON/OFF)
  const sciBtn = h('button', { type: 'button', class: 'btn toggle-btn', id: 'opt-sci', 'aria-describedby': 'opt-sci-hint' });
  const syncSci = () => {
    const on = getNotation() === 'sci';
    sciBtn.setAttribute('aria-pressed', on ? 'true' : 'false');
    sciBtn.textContent = on ? T.toggleOn : T.toggleOff;
  };
  sciBtn.addEventListener('click', () => {
    setNotation(getNotation() === 'sci' ? 'short' : 'sci');
    saveNotation(getNotation());
    syncSci();
    api.changeNotation?.();
  });
  syncSci();

  // Jeu : couleurs des cases du jardinier (récolte / replantation)
  const colors = loadAutoColors();
  const chips = [];
  const syncColors = () => {
    for (const c of chips) {
      c.el.setAttribute('aria-pressed', colors[c.kind] === c.id ? 'true' : 'false');
      c.el.setAttribute('aria-label', T.colorName(c.id));
      c.el.title = T.colorName(c.id);
    }
  };
  const colorRow = (kind, key) => {
    const hid = `opt-color-${kind}`;
    const row = h('div', { class: 'color-row', role: 'group', 'aria-labelledby': hid });
    for (const id of AUTO_COLORS) {
      const el = h('button', { type: 'button', class: 'color-chip', dataset: { color: id, kind } });
      el.addEventListener('click', () => {
        colors[kind] = id;
        saveAutoColors(colors);
        applyAutoColors(colors);
        syncColors();
      });
      chips.push({ kind, id, el });
      row.append(el);
    }
    return h('div', { class: 'color-pick' }, i18n('span', key, { id: hid, class: 'color-label' }), row);
  };
  const harvestColors = colorRow('harvest', 'colorHarvest');
  const replantColors = colorRow('replant', 'colorReplant');
  syncColors();

  // Sauvegarde / chargement
  const saveOut = h('textarea', { id: 'save-out', rows: '4', readonly: true, 'aria-labelledby': 'save-out-label' });
  const saveIn = h('textarea', { id: 'save-in', rows: '4', 'aria-labelledby': 'save-in-label', autocomplete: 'off', spellcheck: 'false' });
  const status = h('p', { class: 'muted opt-status', role: 'status' });
  const saveBtn = i18n('button', 'saveButton', { type: 'button', class: 'btn' });
  const copyBtn = i18n('button', 'copy', { type: 'button', class: 'btn' });
  const loadBtn = i18n('button', 'loadButton', { type: 'button', class: 'btn' });
  const resetBtn = i18n('button', 'resetButton', { type: 'button', class: 'btn danger' });
  const buttons = [saveBtn, copyBtn, loadBtn, resetBtn];
  const say = (key) => {
    status.textContent = key ? T[key] : '';
  };
  const lock = (v) => {
    busy = v;
    for (const b of buttons) b.disabled = v;
  };

  saveBtn.addEventListener('click', async () => {
    if (busy) return;
    lock(true);
    say(null);
    try {
      const r = await api.exportSave();
      if (r.ok && typeof r.save === 'string') saveOut.value = r.save;
      else if (r.message) api.toast(r.message);
    } finally {
      lock(false);
    }
  });

  copyBtn.addEventListener('click', async () => {
    if (!saveOut.value) return;
    try {
      await navigator.clipboard.writeText(saveOut.value);
      say('copied');
    } catch {
      saveOut.focus();
      saveOut.select();
      say('copyFailed');
    }
  });

  loadBtn.addEventListener('click', async () => {
    if (busy) return;
    const data = saveIn.value.trim();
    if (data === '') return say('loadEmpty');
    if (data.length > MAX_LEN) return say('importTooLarge');
    lock(true);
    say(null);
    try {
      const go = await confirmDialog({ title: T.dlgLoadTitle, body: T.dlgLoadBody, confirmLabel: T.dlgLoadConfirm, trigger: loadBtn });
      if (!go) return;
      const r = await api.importSave(data);
      if (r.ok) {
        saveIn.value = '';
        saveOut.value = '';
        api.toast(T.loadDone);
      } else if (r.message) {
        api.toast(r.message);
      }
    } finally {
      lock(false);
    }
  });

  resetBtn.addEventListener('click', async () => {
    if (busy) return;
    lock(true);
    say(null);
    try {
      const go = await confirmDialog({ title: T.dlgResetTitle, body: T.dlgResetBody, confirmLabel: T.dlgResetConfirm, word: T.resetWord, trigger: resetBtn });
      if (!go) return;
      const r = await api.reset();
      if (r.ok) {
        saveIn.value = '';
        saveOut.value = '';
        api.toast(T.resetDone);
      } else if (r.message) {
        api.toast(r.message);
      }
    } finally {
      lock(false);
    }
  });

  root.append(
    h('section', { class: 'opt-section' }, i18n('h2', 'optTheme', { id: 'opt-theme-h' }), i18n('p', 'optThemeHint', { class: 'muted' }), themeSet),
    h('section', { class: 'opt-section' }, i18n('h2', 'optLanguage', { id: 'opt-lang-h' }), langSet),
    h(
      'section',
      { class: 'opt-section' },
      i18n('h2', 'optNumbers'),
      h('div', { class: 'toggle-row' }, i18n('label', 'sciNotation', { for: 'opt-sci' }), sciBtn),
      i18n('p', 'sciNotationHint', { class: 'muted', id: 'opt-sci-hint' }),
    ),
    h(
      'section',
      { class: 'opt-section' },
      i18n('h2', 'optGameplay'),
      h('div', { class: 'toggle-row' }, i18n('label', 'leftHarvest', { for: 'opt-left-harvest' }), harvestBtn),
      i18n('p', 'leftHarvestHint', { class: 'muted', id: 'opt-left-harvest-hint' }),
      harvestColors,
      replantColors,
    ),
    h(
      'section',
      { class: 'opt-section' },
      i18n('h2', 'optSave'),
      i18n('p', 'saveHint', { class: 'muted' }),
      h('div', { class: 'opt-actions' }, saveBtn, copyBtn),
      i18n('label', 'saveLabel', { id: 'save-out-label', for: 'save-out' }),
      saveOut,
      i18n('label', 'loadLabel', { id: 'save-in-label', for: 'save-in' }),
      saveIn,
      h('div', { class: 'opt-actions' }, loadBtn),
      i18n('p', 'loadHint', { class: 'muted' }),
      status,
    ),
    h('section', { class: 'opt-section danger-zone' }, i18n('h2', 'resetTitle'), i18n('p', 'resetHint', { class: 'muted' }), resetBtn),
  );

  // Langue : l état des boutons suit la langue courante.
  return {
    sync() {
      syncLang();
      syncHarvest();
      syncSci();
    },
  };
}
