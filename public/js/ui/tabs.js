// Onglets du carnet. Quand ils ne tiennent plus sur la ligne, ils se réduisent à leur symbole :
// d'abord tous sauf l'onglet ouvert (.tabs-compact), puis tous (.tabs-icons).
const $ = (id) => document.getElementById(id);
let nav = null;

/** À rappeler quand un onglet apparaît ou quand la langue change. */
export function fitTabs() {
  if (!nav) return;
  for (const tab of nav.querySelectorAll('[role="tab"]')) {
    const text = tab.querySelector('.tab-text').textContent;
    if (tab.title !== text) tab.title = text; // infobulle, utile quand seul le symbole est visible
  }
  nav.classList.remove('tabs-compact', 'tabs-icons');
  for (const step of ['tabs-compact', 'tabs-icons']) {
    if (nav.scrollWidth <= nav.clientWidth + 1) return;
    nav.classList.add(step);
  }
}

export function initTabs(onOpen) {
  nav = document.querySelector('.tabs');
  const tabs = nav.querySelectorAll('[role="tab"]');
  for (const tab of tabs) {
    tab.addEventListener('click', () => {
      for (const t of tabs) {
        const on = t === tab;
        t.setAttribute('aria-selected', String(on));
        $(t.getAttribute('aria-controls')).hidden = !on;
      }
      fitTabs();
      onOpen(tab.dataset.tab);
    });
  }
  let width = 0;
  new ResizeObserver(() => {
    if (nav.clientWidth === width) return; // seule la largeur compte
    width = nav.clientWidth;
    fitTabs();
  }).observe(nav);
  document.fonts?.ready.then(fitTabs);
}
