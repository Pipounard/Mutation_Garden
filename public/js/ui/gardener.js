// Petit personnage de jardinier en SVG (createElementNS, aucune chaîne HTML). L'équipement évolue avec le niveau :
// 1 = casquette + arrosoir, 2 = chapeau de paille + râteau, 3 = chapeau à ruban + sacoche + insigne doré.
const NS = 'http://www.w3.org/2000/svg';

function el(tag, attrs) {
  const e = document.createElementNS(NS, tag);
  for (const [k, v] of Object.entries(attrs)) e.setAttribute(k, String(v));
  return e;
}

export function gardenerSprite(level) {
  if (typeof document === 'undefined' || typeof document.createElementNS !== 'function') return null;
  const svg = el('svg', { viewBox: '0 0 32 32', class: 'gardener-svg', 'aria-hidden': 'true', focusable: 'false' });
  const parts = [
    el('ellipse', { cx: 16, cy: 30, rx: 9, ry: 1.8, class: 'g-shadow' }),
    el('rect', { x: 12, y: 23, width: 3, height: 6, rx: 1, class: 'g-boots' }),
    el('rect', { x: 17, y: 23, width: 3, height: 6, rx: 1, class: 'g-boots' }),
    el('rect', { x: 10, y: 14, width: 12, height: 11, rx: 3, class: 'g-body' }),
    el('rect', { x: 12, y: 16, width: 8, height: 9, rx: 1.5, class: 'g-apron' }),
    el('circle', { cx: 16, cy: 10, r: 4.6, class: 'g-skin' }),
  ];
  if (level >= 2) {
    parts.push(
      el('path', { d: 'M27 7 L27 29', class: 'g-tool-stroke' }),
      el('path', { d: 'M24 7 H30 M24.5 7 V9.5 M27 7 V9.5 M29.5 7 V9.5', class: 'g-tool-stroke' }),
      el('ellipse', { cx: 16, cy: 7, rx: 8.5, ry: 1.9, class: 'g-hat' }),
      el('rect', { x: 12, y: 2.5, width: 8, height: 5, rx: 2, class: 'g-hat' }),
    );
  } else {
    parts.push(el('rect', { x: 11.2, y: 4.6, width: 9.6, height: 3.4, rx: 1.6, class: 'g-hat' }), el('rect', { x: 16, y: 6.8, width: 6.5, height: 1.4, rx: 0.7, class: 'g-hat' }));
  }
  if (level >= 3) {
    parts.push(
      el('rect', { x: 12, y: 5.6, width: 8, height: 1.3, class: 'g-band' }),
      el('path', { d: 'M11 15 L22 22', class: 'g-strap' }),
      el('rect', { x: 18.5, y: 19, width: 6, height: 5, rx: 1, class: 'g-bag' }),
      el('circle', { cx: 13.6, cy: 18, r: 1.4, class: 'g-star' }),
    );
  }
  // arrosoir (tous niveaux)
  parts.push(el('rect', { x: 2, y: 18, width: 7, height: 6, rx: 1.2, class: 'g-can' }), el('path', { d: 'M9 19.5 L13 16.5', class: 'g-can-stroke' }), el('path', { d: 'M3.5 18 Q5.5 14.5 7.5 18', class: 'g-can-stroke' }));
  for (const p of parts) svg.append(p);
  return svg;
}
