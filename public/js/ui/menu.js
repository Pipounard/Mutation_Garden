import { h, clear } from './dom.js';

const menu = () => document.getElementById('ctx-menu');

export function closeMenu() {
  const m = menu();
  m.hidden = true;
  clear(m);
}

// items : [{label, disabled, onSelect}]
export function openMenu(x, y, items) {
  const m = menu();
  clear(m);
  for (const it of items) {
    m.append(
      h('button', {
        type: 'button',
        role: 'menuitem',
        class: 'ctx-item',
        text: it.label,
        disabled: it.disabled,
        onclick: (e) => {
          e.stopPropagation();
          closeMenu();
          it.onSelect();
        },
      }),
    );
  }
  m.hidden = false;
  const w = m.offsetWidth;
  const hgt = m.offsetHeight;
  // Clamp dans la zone visible (visualViewport si disponible : barre d'URL, clavier, zoom).
  const vv = window.visualViewport;
  const ox = vv ? vv.offsetLeft : 0;
  const oy = vv ? vv.offsetTop : 0;
  const vw = vv ? vv.width : window.innerWidth;
  const vh = vv ? vv.height : window.innerHeight;
  m.style.setProperty('left', `${Math.max(ox, Math.min(x, ox + vw - w - 4))}px`);
  m.style.setProperty('top', `${Math.max(oy, Math.min(y, oy + vh - hgt - 4))}px`);
  const first = m.querySelector('button:not([disabled])');
  if (first) first.focus();
}

export function initMenu() {
  document.addEventListener('click', (e) => {
    if (!menu().contains(e.target)) closeMenu();
  });
  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') closeMenu();
  });
  menu().addEventListener('click', (e) => e.stopPropagation());
}
