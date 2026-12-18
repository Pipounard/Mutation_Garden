import { h } from './dom.js';

const KEY = 'jdm.collapse.v1';

function readAll() {
  try {
    const raw = window.localStorage.getItem(KEY);
    if (!raw) return {};
    const data = JSON.parse(raw);
    if (!data || typeof data !== 'object' || Array.isArray(data)) return {};
    const out = {};
    for (const [k, v] of Object.entries(data)) if (typeof v === 'boolean') out[k] = v;
    return out;
  } catch {
    return {};
  }
}

function writeOne(id, open) {
  try {
    const all = readAll();
    all[id] = open;
    window.localStorage.setItem(KEY, JSON.stringify(all));
  } catch {
    // stockage indisponible : on ignore
  }
}

// Crée UNE fois une section repliable ; seul `body` est ensuite re-rempli par les rendus.
export function collapsible(id, title, i18nKey = null) {
  const saved = readAll();
  const open = id in saved ? saved[id] : true;
  const body = h('div', { class: 'section-body' });
  const el = h('details', { class: 'section', dataset: { section: id }, open }, h('summary', { text: title, 'data-i18n': i18nKey }), body);
  el.addEventListener('toggle', () => writeOne(id, el.open));
  return { el, body };
}
