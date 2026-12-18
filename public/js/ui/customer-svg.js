// Client du stand en SVG (createElementNS, aucune chaîne HTML). Quatre apparences distinctes selon le type :
// normal = tablier simple, rich = haut-de-forme + bourse, vip = couronne + écharpe, golden = auréole dorée + étoile.
// Le persona (0..3) ne change que la teinte de la peau et des cheveux (classes CSS).
const NS = 'http://www.w3.org/2000/svg';

function el(tag, attrs) {
  const e = document.createElementNS(NS, tag);
  for (const [k, v] of Object.entries(attrs)) e.setAttribute(k, String(v));
  return e;
}

export const CUSTOMER_TYPES = ['normal', 'rich', 'vip', 'golden'];

export function customerSprite(type, persona) {
  if (typeof document === 'undefined' || typeof document.createElementNS !== 'function') return null;
  const t = CUSTOMER_TYPES.includes(type) ? type : 'normal';
  const p = Number.isInteger(persona) && persona >= 0 && persona <= 3 ? persona : 0;
  const svg = el('svg', { viewBox: '0 0 32 32', class: `customer-svg c-${t} persona-${p}`, 'aria-hidden': 'true', focusable: 'false' });
  const parts = [];
  if (t === 'golden') parts.push(el('circle', { cx: 16, cy: 16, r: 15, class: 'c-halo' }));
  parts.push(
    el('ellipse', { cx: 16, cy: 30, rx: 9, ry: 1.8, class: 'c-shadow' }),
    el('rect', { x: 12, y: 23, width: 3, height: 6, rx: 1, class: 'c-boots' }),
    el('rect', { x: 17, y: 23, width: 3, height: 6, rx: 1, class: 'c-boots' }),
    el('rect', { x: 10, y: 14, width: 12, height: 11, rx: 3, class: 'c-body' }),
    el('circle', { cx: 16, cy: 10, r: 4.6, class: 'c-skin' }),
    el('path', { d: 'M11.6 9 Q16 3.5 20.4 9 Q16 7 11.6 9 Z', class: 'c-hair' }),
  );
  if (t === 'normal') {
    parts.push(el('rect', { x: 12, y: 16, width: 8, height: 9, rx: 1.5, class: 'c-apron' }));
  } else if (t === 'rich') {
    parts.push(
      el('rect', { x: 11.5, y: 2, width: 9, height: 5, class: 'c-hat' }),
      el('rect', { x: 9.5, y: 6.5, width: 13, height: 1.6, class: 'c-hat' }),
      el('circle', { cx: 24, cy: 22, r: 3, class: 'c-purse' }),
    );
  } else if (t === 'vip') {
    parts.push(
      el('path', { d: 'M11.5 6.5 L12.5 2.5 L14.5 5 L16 2 L17.5 5 L19.5 2.5 L20.5 6.5 Z', class: 'c-crown' }),
      el('path', { d: 'M10.5 15 L21.5 24 L21.5 21 L12.5 14.5 Z', class: 'c-sash' }),
    );
  } else {
    parts.push(
      el('path', { d: 'M11.5 6.5 L12.5 2.5 L14.5 5 L16 2 L17.5 5 L19.5 2.5 L20.5 6.5 Z', class: 'c-crown' }),
      el('path', { d: 'M16 15 L17.2 18 L20.4 18.2 L17.9 20.2 L18.8 23.3 L16 21.5 L13.2 23.3 L14.1 20.2 L11.6 18.2 L14.8 18 Z', class: 'c-star' }),
    );
  }
  for (const part of parts) svg.append(part);
  return svg;
}
