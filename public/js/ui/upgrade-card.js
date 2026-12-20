import { h } from './dom.js';
import { T } from './i18n.js';
import { formatEffect } from './format.js';

// Carte d'amélioration commune aux onglets Améliorations et Marché doré : toute la carte ouvre le détail, le bouton achète.

/** @param {{ open: () => void, buy: (btn: HTMLElement) => void }} on */
export function createUpgradeCard(on) {
  const c = {
    el: h('div', { class: 'row upgrade has-detail' }),
    label: h('span', { class: 'label', role: 'button', tabindex: '0', 'aria-haspopup': 'dialog' }),
    name: h('span', { class: 'up-name' }),
    lv: h('span', { class: 'up-level' }),
    desc: h('span', { class: 'muted' }),
    effect: h('span', { class: 'effect' }),
    cost: h('span', { class: 'cost' }),
    miss: h('span', { class: 'missing' }),
    btn: h('button', { type: 'button', class: 'btn', text: T.upgrade, 'data-i18n': 'upgrade' }),
  };
  c.btn.addEventListener('click', () => on.buy(c.btn));
  c.el.addEventListener('click', (e) => { if (e.target !== c.btn) on.open(); });
  // au clavier, c'est le nom qui ouvre le détail
  c.label.addEventListener('keydown', (e) => {
    if (e.key !== 'Enter' && e.key !== ' ') return;
    e.preventDefault();
    on.open();
  });
  c.label.append(c.name, c.lv);
  c.el.append(c.label, c.desc, c.effect, c.cost, c.miss, c.btn);
  return c;
}

/** @param {{ costText: string, affordable: boolean, missing?: string }} price texte du coût suivant, possibilité de payer, ce qui manque */
export function updateUpgradeCard(c, u, { costText, affordable, missing = '' }) {
  const locked = u.next_locked === true;
  const maxed = u.next_cost === null && !locked;
  const can = !maxed && !locked && affordable;
  const bonus = u.bonus_levels ?? 0;
  c.name.textContent = u.name;
  c.lv.textContent = ` (${bonus > 0 ? T.levelMastery(u.level, u.max_level, bonus) : T.level(u.level, u.max_level)})`;
  c.label.setAttribute('aria-label', T.upgradeDetails(u.name));
  c.el.classList.toggle('has-mastery', bonus > 0);
  c.desc.textContent = u.description;
  const now = formatEffect(u.unit, u.current);
  c.effect.textContent = locked ? now : maxed ? T.effectMax(now) : T.effectNext(now, formatEffect(u.unit, u.next));
  c.cost.textContent = costText;
  c.miss.textContent = missing === '' ? '' : T.missing(missing);
  c.miss.hidden = missing === '';
  // texte coupé par « … » : complet au survol
  c.name.setAttribute('title', u.name);
  for (const e of [c.desc, c.effect, c.cost, c.miss]) e.setAttribute('title', e.textContent);
  c.btn.disabled = !can;
  c.btn.classList.toggle('ready', can);
}
