import { h, clear } from './dom.js';
import { T } from './i18n.js';

let opened = false;

// confirmDialog({title, body, confirmLabel, word?, trigger}) : Promise<boolean>
export function confirmDialog({ title, body, confirmLabel, word = null, trigger = null }) {
  const dlg = document.getElementById('confirm-dialog');
  if (!dlg || typeof dlg.showModal !== 'function' || opened) return Promise.resolve(false);
  opened = true;
  return new Promise((resolve) => {
    clear(dlg);
    const cancel = h('button', { type: 'button', class: 'btn', text: T.cancel });
    const ok = h('button', { type: 'button', class: 'btn danger', text: confirmLabel });
    let input = null;
    const nodes = [h('h2', { id: 'dlg-title', text: title }), h('p', { id: 'dlg-body', text: body })];
    if (word) {
      input = h('input', { id: 'dlg-word', autocomplete: 'off', spellcheck: 'false' });
      nodes.push(h('label', { for: 'dlg-word', text: T.dlgResetPrompt(word) }), h('br'), input);
      ok.disabled = true;
    }
    const matches = () => !word || input.value.trim().toUpperCase() === word.toUpperCase();
    let done = false;
    const finish = (v) => {
      if (done) return;
      done = true;
      opened = false;
      if (dlg.open) dlg.close();
      clear(dlg);
      if (trigger && typeof trigger.focus === 'function') trigger.focus();
      resolve(v);
    };
    if (input) {
      input.addEventListener('input', () => {
        ok.disabled = !matches();
      });
      input.addEventListener('keydown', (e) => {
        if (e.key === 'Enter') {
          e.preventDefault();
          if (matches()) finish(true);
        }
      });
    }
    cancel.addEventListener('click', () => finish(false));
    ok.addEventListener('click', () => {
      if (matches()) finish(true);
    });
    dlg.addEventListener('cancel', (e) => {
      e.preventDefault();
      finish(false);
    }, { once: true });
    nodes.push(h('div', { class: 'dlg-actions' }, cancel, ok));
    dlg.append(...nodes);
    try {
      dlg.showModal();
    } catch {
      finish(false);
      return;
    }
    cancel.focus();
  });
}
