import { h, clear } from './dom.js';
import { T } from './i18n.js';
import { TOKEN_ICON } from './icons.js';

export function renderHeader(root, s) {
  clear(root);
  root.append(h('span', { class: 'money', text: T.money(s.money) }));
  if (s.market?.status === 'open') {
    root.append(h('span', { class: 'tokens', text: `${TOKEN_ICON} ${T.marketTokens(s.market.tokens)}` }));
    root.append(h('span', { class: 'rep', text: T.marketRepShort(s.market.rep.level) }));
  }
  for (const [id, p] of Object.entries(s.plants_catalog)) {
    if (!p.discovered) continue;
    root.append(h('span', { class: 'count', text: T.count(p.name, s.plants[id] ?? 0) }));
  }
}
