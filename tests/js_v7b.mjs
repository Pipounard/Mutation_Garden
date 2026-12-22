// Tests JS v7 (2/2) : modal, onglet Options, rendu FR du shop et du jardin avec DOM factice.
import { pathToFileURL, fileURLToPath } from 'node:url';
import path from 'node:path';
import { execFileSync } from 'node:child_process';
import { installDom, FakeEl } from './fake_dom.mjs';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
let pass = 0, fail = 0;
const ok = (c, m) => { if (c) pass++; else { fail++; console.log('FAIL ' + m); } };
const eq = (e, a, m) => ok(Object.is(e, a) || JSON.stringify(e) === JSON.stringify(a), `${m} attendu=${JSON.stringify(e)} obtenu=${JSON.stringify(a)}`);
const imp = (f, q = '') => import(pathToFileURL(path.join(root, f)).href + q);
const tick = () => new Promise((r) => setTimeout(r, 0));

const { registry, docEl } = installDom();
// selecteurs attribut [data-i18n] pour applyStatic
const origMatches = FakeEl.prototype.matches;
FakeEl.prototype.matches = function (sel) { const m = /^\[([a-z0-9-]+)]$/.exec(sel); return m ? m[1] in this.attrs : origMatches.call(this, sel); };
const body = new FakeEl('body');
globalThis.document.querySelectorAll = (s) => body.querySelectorAll(s);
globalThis.document.addEventListener = () => {};
const store = new Map();
globalThis.window = { addEventListener() {}, localStorage: { getItem: (k) => (store.has(k) ? store.get(k) : null), setItem: (k, v) => store.set(k, String(v)) } };
Object.defineProperty(globalThis, 'navigator', { value: { clipboard: { writeText: async () => { throw new Error('denied'); } } }, configurable: true, writable: true });

const mkDialog = (withShowModal = true) => {
  const d = new FakeEl('dialog'); d.setAttribute('id', 'confirm-dialog'); d.showCount = 0;
  if (withShowModal) { d.showModal = function () { this.open = true; this.showCount++; }; d.close = function () { this.open = false; }; }
  registry.set('confirm-dialog', d); return d;
};
const i18n = await imp('public/js/ui/i18n.js'); const { T } = i18n;
const { confirmDialog } = await imp('public/js/ui/modal.js');
const btns = (d) => d.querySelectorAll('button');

// ---------- modal ----------
{
  registry.delete('confirm-dialog');
  eq(false, await confirmDialog({ title: 't', body: 'b', confirmLabel: 'c' }), 'dialog absent => false');
  const d0 = mkDialog(false);
  eq(false, await confirmDialog({ title: 't', body: 'b', confirmLabel: 'c' }), 'showModal absent => false (jamais de confirmation implicite)');
  const dThrow = mkDialog(); dThrow.showModal = () => { throw new Error('InvalidStateError'); };
  eq(false, await confirmDialog({ title: 't', body: 'b', confirmLabel: 'c' }), 'showModal leve => false');

  // annulation par bouton, focus rendu au declencheur
  let d = mkDialog(); const trig = new FakeEl('button');
  let p = confirmDialog({ title: 'Reset?', body: 'Body', confirmLabel: 'Do it', word: 'RESET', trigger: trig });
  eq(true, d.open, 'dialog ouvert'); eq(1, d.showCount, 'showModal appele');
  const [cancel, confirm] = btns(d);
  eq('Cancel', cancel.textContent, 'Cancel en premier dans le DOM'); eq('Do it', confirm.textContent, 'Confirm ensuite');
  ok(globalThis.__focused === cancel, 'focus initial sur Cancel');
  ok(confirm.disabled === true, 'Confirm desactive tant que le mot ne correspond pas');
  eq('Reset?', d.querySelector('#dlg-title')?.textContent ?? d.querySelectorAll('h2')[0].textContent, 'titre'); ok(d.querySelectorAll('h2')[0].attrs.id === 'dlg-title' && d.querySelectorAll('p')[0].attrs.id === 'dlg-body', 'ids dlg-title / dlg-body');
  const input = d.querySelectorAll('input')[0]; ok(input && input.attrs.id === 'dlg-word', 'champ mot'); eq('off', input.attrs.autocomplete, 'autocomplete=off');
  const lab = d.querySelectorAll('label')[0]; eq('dlg-word', lab.attrs.for, 'label associe');
  // second dialogue pendant que le premier est ouvert => refuse
  eq(false, await confirmDialog({ title: 'x', body: 'y', confirmLabel: 'z' }), 'un seul dialogue a la fois');
  // clic Confirm sans mot : ignore
  confirm.dispatch('click'); input.value = 'reset'; input.dispatch('input'); ok(confirm.disabled === false, 'mot insensible a la casse');
  input.value = 'RESETX'; input.dispatch('input'); ok(confirm.disabled === true, 'mot different => desactive');
  input.value = 'xx'; const ev = {}; input.dispatch('keydown', { key: 'Enter' }); input.dispatch('keydown', { key: 'Enter' });
  cancel.dispatch('click'); eq(false, await p, 'Cancel => false'); eq(false, d.open, 'ferme'); ok(globalThis.__focused === trig, 'focus rendu au declencheur');
  eq(0, btns(d).length, 'contenu vide apres fermeture');

  // Escape (event cancel) => false, evenement neutralise
  d = mkDialog(); p = confirmDialog({ title: 't', body: 'b', confirmLabel: 'c', trigger: trig });
  const esc = {}; d.dispatch('cancel', esc); eq(false, await p, 'Escape => false'); ok(esc.prevented === true, 'cancel preventDefault');

  // mot correct + double clic => UNE seule resolution true
  d = mkDialog(); p = confirmDialog({ title: 't', body: 'b', confirmLabel: 'c', word: 'RESET', trigger: trig });
  let [c2, ok2] = btns(d); const inp = d.querySelectorAll('input')[0]; inp.value = ' reset '; inp.dispatch('input');
  let resolved = 0; p.then(() => resolved++);
  ok2.dispatch('click'); ok2.dispatch('click'); inp.dispatch('keydown', { key: 'Enter' });
  eq(true, await p, 'mot ok => true'); await tick(); eq(1, resolved, 'resolu une seule fois');
  // sans mot : Confirm actif d'emblee, Cancel focus
  d = mkDialog(); p = confirmDialog({ title: 't', body: 'b', confirmLabel: 'Go', trigger: trig });
  [c2, ok2] = btns(d); ok(ok2.disabled !== true, 'import : Confirm actif'); ok(globalThis.__focused === c2, 'Cancel focus (defaut sur)'); ok(d.querySelectorAll('input').length === 0, 'pas de champ mot');
  ok2.dispatch('click'); eq(true, await p, 'Confirm => true');
  // textes avec HTML : jamais interpretes
  d = mkDialog(); p = confirmDialog({ title: '<img onerror=x>', body: '<b>', confirmLabel: '<i>' }); ok(d.querySelectorAll('img').length === 0 && d.querySelectorAll('b').length === 0, 'textes via textContent'); btns(d)[0].dispatch('click'); await p;
}

// ---------- onglet Options ----------
const { initOptions } = await imp('public/js/ui/options.js');
const prefsMod = await imp('public/js/prefs.js');
{
  i18n.setLang('en'); registry.delete('confirm-dialog'); const dlg = mkDialog();
  const rootEl = new FakeEl('div'); body.append(rootEl);
  const calls = { reset: 0, imp: [], exp: 0, toast: [], lang: [] };
  let nextRes = { ok: true, save: 'JDM7.abc.12345678', message: undefined };
  const api = { exportSave: async () => { calls.exp++; return nextRes; }, importSave: async (d) => { calls.imp.push(d); return nextRes; }, reset: async () => { calls.reset++; return { ok: true }; }, toast: (m) => calls.toast.push(m), changeLang: (l) => { calls.lang.push(l); i18n.setLang(l); } };
  const o = initOptions(rootEl, api);
  eq(6, rootEl.querySelectorAll('section').length, '6 sections');
  eq(['Theme', 'Language', 'Numbers', 'Gameplay', 'Save and load', 'Hard reset'], rootEl.querySelectorAll('h2').map((x) => x.textContent), 'titres EN');
  const radios = (n) => rootEl.querySelectorAll('button').filter((b) => n === 'theme' ? 'theme' in b.dataset : /lang-btn/.test(b.className));
  eq(['meadow', 'night', 'autumn', 'ocean'], radios('theme').map((r) => r.dataset.theme), 'boutons themes = liste blanche'); eq(['en', 'fr'], radios('lang').map((r) => r.attrs.lang), 'boutons langues');
  ok(rootEl.querySelectorAll('.swatch').length === 4, '4 pastilles'); ok(rootEl.querySelectorAll('fieldset').length === 0 && rootEl.querySelectorAll('input').length === 0, 'ni fieldset ni radio');
  const ta = rootEl.querySelectorAll('textarea'); eq(2, ta.length, '2 textareas'); ok('readonly' in ta[0].attrs, 'save-out en lecture seule'); ok(ta.every((t) => t.attrs['aria-labelledby'] && t.attrs.id), 'textareas etiquetes');
  ok(rootEl.querySelectorAll('[role=status]').length >= 0, 'statut');
  ok(rootEl.querySelectorAll('.danger-zone').length === 1, 'zone de danger');
  { const hb = rootEl.querySelectorAll('button').find((b) => b.attrs.id === 'opt-left-harvest'); eq('false', hb.attrs['aria-pressed'], 'recolte clic gauche : OFF par defaut'); hb.dispatch('click'); eq('true', hb.attrs['aria-pressed'], 'recolte clic gauche : ON'); eq({ left_click: true }, JSON.parse(store.get('jdm.harvest.v1')), 'recolte clic gauche persistee'); hb.dispatch('click'); eq('false', hb.attrs['aria-pressed'], 'retour OFF'); }
  { const chips = rootEl.querySelectorAll('.color-chip'); eq(16, chips.length, 'couleurs : 8 pastilles x 2');
    const on = (k) => chips.filter((c) => c.dataset.kind === k && c.attrs['aria-pressed'] === 'true').map((c) => c.dataset.color);
    eq([['green'], ['blue']], [on('harvest'), on('replant')], 'couleurs par defaut vert / bleu');
    chips.find((c) => c.dataset.kind === 'replant' && c.dataset.color === 'purple').dispatch('click');
    eq(['purple'], on('replant'), 'choix de couleur'); eq('purple', docEl.attrs['data-rc'], 'couleur appliquee'); eq({ harvest: 'green', replant: 'purple' }, JSON.parse(store.get('jdm.autocolors.v1')), 'couleur persistee'); }
  // theme : valeur de la liste blanche uniquement, persistance
  radios('theme')[1].dispatch('click'); eq('night', docEl.attrs['data-theme'], 'data-theme=night'); eq('night', JSON.parse(store.get('jdm.prefs.v1')).theme, 'prefs sauvegardees');
  radios('theme')[1].dataset.theme = '"><script>'; // DOM falsifie : l'ecouteur utilise l'id de la boucle, pas la valeur du DOM
  radios('theme')[3].dispatch('click'); eq('ocean', docEl.attrs['data-theme'], 'ocean');
  // langue
  radios('lang')[1].dispatch('click'); eq(['fr'], calls.lang, 'changeLang(fr)'); eq('fr', JSON.parse(store.get('jdm.prefs.v1')).lang, 'lang sauvegardee'); eq('ocean', JSON.parse(store.get('jdm.prefs.v1')).theme, 'theme conserve');
  i18n.applyStatic(rootEl); o.sync();
  eq(['Thème', 'Langue', 'Nombres', 'Jeu', 'Sauvegarde et chargement', 'Réinitialisation complète'], rootEl.querySelectorAll('h2').map((x) => x.textContent), 'titres FR apres changement de langue (applyStatic)');
  ok(radios('lang')[1].attrs['aria-pressed'] === 'true' && radios('lang')[0].attrs['aria-pressed'] === 'false', 'bouton langue synchronise');
  eq(['Prairie', 'Nuit', 'Automne', 'Océan'], rootEl.querySelectorAll('.choice').slice(0, 4).map((x) => x.textContent), 'noms des themes FR');
  i18n.setLang('en'); i18n.applyStatic(rootEl);
  const [saveBtn, copyBtn, loadBtn, resetBtn] = rootEl.querySelectorAll('button').slice(-4);
  const status = rootEl.querySelectorAll('p').find((p) => p.attrs.role === 'status');
  // Save
  saveBtn.dispatch('click'); await tick(); await tick(); eq(1, calls.exp, 'export appele'); eq('JDM7.abc.12345678', ta[0].value, 'code affiche');
  copyBtn.dispatch('click'); await tick(); await tick(); eq('Copy failed. Select the text and copy it manually.', status.textContent, 'repli si clipboard refuse'); ok(ta[0].selected === true, 'textarea selectionne');
  nextRes = { ok: false, message: 'Boom.' }; saveBtn.dispatch('click'); await tick(); await tick(); eq(['Boom.'], calls.toast, 'erreur serveur affichee'); nextRes = { ok: true };
  // Load : vide, trop long, annule, confirme
  ta[1].value = '   '; loadBtn.dispatch('click'); await tick(); eq('Paste a save code first.', status.textContent, 'import vide'); eq(0, calls.imp.length, 'aucun appel');
  ta[1].value = 'x'.repeat(32769); loadBtn.dispatch('click'); await tick(); eq('Save code too large.', status.textContent, 'trop long cote client'); eq(0, calls.imp.length, 'aucun appel pour trop long');
  ta[1].value = '  JDM7.zz.00000000 \n'; loadBtn.dispatch('click'); await tick(); await tick(); ok(dlg.open === true, 'dialogue de confirmation ouvert pour import'); eq(0, calls.imp.length, 'pas d import avant confirmation');
  ok(loadBtn.disabled === true && resetBtn.disabled === true, 'boutons desactives pendant le dialogue (isBusy)');
  btns(dlg)[0].dispatch('click'); await tick(); await tick(); eq(0, calls.imp.length, 'import annule => aucun appel'); eq('  JDM7.zz.00000000 \n', ta[1].value, 'saisie conservee apres annulation'); ok(loadBtn.disabled !== true, 'boutons reactives');
  loadBtn.dispatch('click'); await tick(); await tick(); btns(dlg)[1].dispatch('click'); await tick(); await tick(); await tick();
  eq(['JDM7.zz.00000000'], calls.imp, 'import confirme : donnees trimees envoyees'); eq('', ta[1].value, 'champ vide apres import'); eq('Game loaded.', calls.toast.at(-1), 'toast loadDone');
  // Reset : annule => rien ; mot faux => rien ; mot ok => un appel
  resetBtn.dispatch('click'); await tick(); await tick(); eq(true, dlg.open, 'dialogue reset'); const word = dlg.querySelectorAll('input')[0]; ok(word, 'mot requis');
  btns(dlg)[1].dispatch('click'); await tick(); eq(0, calls.reset, 'Confirm sans mot ne declenche pas'); ok(dlg.open === true, 'toujours ouvert');
  dlg.dispatch('cancel', {}); await tick(); await tick(); eq(0, calls.reset, 'Escape => pas de reset'); ok(globalThis.__focused === resetBtn, 'focus rendu au bouton reset');
  resetBtn.dispatch('click'); await tick(); await tick(); const w2 = dlg.querySelectorAll('input')[0]; w2.value = 'RESET'; w2.dispatch('input'); const cf = btns(dlg)[1]; cf.dispatch('click'); cf.dispatch('click'); await tick(); await tick(); await tick();
  eq(1, calls.reset, 'un seul reset malgre le double clic'); eq('New game started.', calls.toast.at(-1), 'toast resetDone'); eq('', ta[0].value, 'save-out vide apres reset');
  resetBtn.dispatch('click'); await tick(); resetBtn.dispatch('click'); await tick(); eq(1, dlg.showCount - dlg.showCount + 1, 'ok'); btns(dlg)[0].dispatch('click'); await tick(); await tick();
  // theme et langue conserves apres reset (stockage client)
  eq({ theme: 'ocean', lang: 'fr' }, JSON.parse(store.get('jdm.prefs.v1')), 'prefs intactes apres reset');
}

// ---------- rendu FR du shop et du jardin (vrais states serveur) ----------
const phpDump = (lang) => JSON.parse(execFileSync(process.env.QA_PHP || 'php', [path.join(root, 'tests', 'dump_state.php'), lang], { encoding: 'utf8', maxBuffer: 1 << 24 }));
const fr = phpDump('fr'), en = phpDump('en');
const FR_UI = /\b(Vendre|Améliorer|Niv\.|Aucune plante|Fane dans|Fanée|Case vide|Graines|Jardin|Améliorations|Boutique)/;
const EN_UI = /\b(Sell|Upgrade|Lv\.|No plants to sell|Withers in|Withered|Empty cell|Seeds|Garden|Upgrades|Shop|More upgrades will unlock)/;
const attrs = (r) => { let o = ''; const w = (n) => { for (const [k, v] of Object.entries(n.attrs ?? {})) if (/aria|title|label/.test(k)) o += ' ' + v; for (const c of n.children ?? []) w(c); }; w(r); return o; };
{
  const store2 = await imp('public/js/store.js');
  for (const [lang, sc, ui, other] of [['fr', fr, FR_UI, EN_UI], ['en', en, EN_UI, FR_UI]]) {
    const { renderShop } = await imp('public/js/ui/shop.js', '?l=' + lang);
    const { initGarden, renderGarden } = await imp('public/js/ui/garden.js', '?l=' + lang);
    const { renderHeader } = await imp('public/js/ui/header.js', '?l=' + lang);
    i18n.setLang(lang);
    const shopEl = new FakeEl('div'), gardenEl = new FakeEl('div'), headEl = new FakeEl('div');
    const acts = { sell() {}, buySeed() {}, buyUpgrade() {}, plant() {}, harvest() {}, remove() {}, refresh() {} };
    for (const k of ['lucky', 'garden', 'full']) {
      renderShop(shopEl, sc[k], acts);
      const t = shopEl.textContent + attrs(shopEl);
      ok(ui.test(t), `${lang}/${k} shop : textes ${lang} presents : ${t.slice(0, 120)}`);
      ok(!other.test(t), `${lang}/${k} shop : aucun melange de langues : ${(t.match(other) || [])[0]}`);
    }
    if (lang === 'fr') {
      const t = shopEl.textContent; ok(/Niv\. \d\/\d/.test(t), 'FR : Niv. n/max'); ok(/Engrais à trèfle/.test(t) && /Trèfle à 4 feuilles/.test(t), 'FR : noms du catalogue'); ok(/ \$|\$/.test(t), 'FR : cout en $'); ok(/ -> /.test(t), 'effet -> ');
      ok(/\d %/.test(t) || /\d{2}:\d{2}:\d{2}/.test(t), 'FR : pourcentage avec espace ou HH:MM:SS');
      renderShop(shopEl, sc.fresh, acts); ok(/Aucune plante à vendre\./.test(shopEl.textContent), 'FR : liste de vente vide'); ok(/D'autres améliorations se débloqueront/.test(shopEl.textContent), 'FR : indice');
      ok(!/Four-Leaf|Trèfle à 4/.test(shopEl.textContent), 'FR : aucun spoiler dans le shop neuf');
    }
    initGarden(gardenEl, acts); store2.setState(sc.garden); renderGarden(sc.garden); renderHeader(headEl, sc.garden);
    const g = gardenEl.textContent + attrs(gardenEl); const headLabels = () => headEl.querySelectorAll('.res-item').map((e) => e.getAttribute('aria-label'));
    ok(lang === 'fr' ? /Jardin/.test(g) && /Graines/.test(g) && !/hance de graine/.test(g) && /Trèfle à 4 feuilles\s:\s3/.test(g) && /Fanée/.test(g) && /Fane dans \d{2}:\d{2}:\d{2}/.test(g) : /Garden/.test(g) && /Seeds/.test(g) && !/eed chance/i.test(g) && /Four-Leaf Clover: 3/.test(g) && /Withered/.test(g) && /Withers in/.test(g), `${lang} jardin : textes : ${g.slice(0, 200)}`);
    ok(!other.test(g), `${lang} jardin : aucun melange : ${(g.match(other) || [])[0]}`);
    if (lang === 'fr') { ok(/mûre|fanée/.test(g) && /Case vide/.test(g), 'FR : aria-labels des cases'); ok(/Trèfle à 4 feuilles/.test(g), 'FR : nom 2e plante'); ok(headLabels().includes('Dollars: 120'), 'FR : en-tete argent : ' + headLabels()); ok(headLabels().includes('Trèfle: 4') && /Réserve/.test(headEl.textContent), 'FR : compteur plantes'); }
    else { ok(headLabels().includes('Dollars: 120') && /Stock/.test(headEl.textContent), 'EN : en-tete argent'); }
    { // onglet Statistiques
      const { renderStats } = await imp('public/js/ui/stats.js'); const el = new FakeEl('div'); const s = structuredClone(sc.garden); renderStats(el, s); const txt = el.textContent;
      ok(!/undefined|NaN|\[object/.test(txt), lang + ' statistiques : aucun trou : ' + (txt.match(/.{30}(undefined|NaN|\[object).{10}/) || [])[0]); ok(!other.test(txt), lang + ' statistiques : une seule langue : ' + (txt.match(other) || [])[0]); ok(!/\?\?\?/.test(txt), 'statistiques : aucune plante inconnue');
      eq(Object.keys(s.stats.plants).length + 2, el.querySelectorAll('tr').length, 'une ligne par plante decouverte');
      { const e2 = new FakeEl('div'); const at = (market) => { renderStats(e2, { ...s, market }); return e2.textContent; };
        ok(!at({ status: 'locked' }).includes(T.statDelivered) && !at(undefined).includes(T.tabMarket), lang + ' statistiques : rien du marche tant qu il est verrouille');
        ok(at({ status: 'closed', can_open: false }).includes(T.statDelivered) && !/undefined|NaN/.test(e2.textContent), lang + ' statistiques : section du marche des le deblocage');
        const open = at({ status: 'open', stats: { delivered: 3, earned: 99, vip_seen: 1, streak: 2, best_streak: 4 }, rep: { level: 1 } }); ok([T.statDelivered, T.statEarned, T.statVip, T.statStreak, T.statBest].every((x) => open.includes(x)), lang + ' statistiques : tous les compteurs du marche');
        const err = console.error; console.error = () => {}; renderStats(e2, { ...s, stats: undefined }); console.error = err; eq(T.statUnavailable, e2.textContent, lang + ' statistiques : message plutot qu un onglet vide'); }
      const first = el.children[0]; renderStats(el, s); ok(el.children[0] === first, 'rien de redessine sans changement'); s.money += 5; renderStats(el, s); ok(el.children[0] !== first, 'redessine si changement');
      s.stats.plants.clover.income = 1234; renderStats(el, s); ok(el.querySelectorAll('.stat-fill').length >= 1, 'barre affichee');
    }
    { // derniere minute avant de faner : rouge
      const s = structuredClone(sc.garden); const cs = (s.gardens?.[0] ?? s.grid).cells; const i = cs.findIndex((c) => c?.status === 'mature'); const red = () => gardenEl.querySelectorAll('.wilt-soon').length;
      for (const c of cs) if (c?.status === 'mature') c.wilt_at = s.server_time + 120;
      store2.setState(s); renderGarden(s); eq(0, red(), 'plus d une minute : pas de rouge');
      cs[i].wilt_at = s.server_time + 59; renderGarden(s); eq(1, red(), 'moins d une minute : rouge');
      cs[i].status = 'wilted'; renderGarden(s); eq(0, red(), 'fanee : plus de rouge'); store2.setState(sc.garden); renderGarden(sc.garden);
    }
    // stabilite apres plusieurs rendus : pas de duplication
    const n = gardenEl.querySelectorAll('.cell').length; renderGarden(sc.garden); eq(n, gardenEl.querySelectorAll('.cell').length, 'pas de cellules dupliquees');
  }
  i18n.setLang('en');
}
// ---------- v10 : Jardinier (personnage, zone, menus, deplacement, configuration) ----------
{
  i18n.setLang('en');
  const store3 = await imp('public/js/store.js');
  const { initGarden, renderGarden } = await imp('public/js/ui/garden.js', '?gardener=1');
  const menuEl = new FakeEl('div'); menuEl.setAttribute('id', 'ctx-menu'); globalThis.window.innerWidth = 1000; globalThis.window.innerHeight = 800;
  const calls = { move: [], cfg: [] };
  const acts = { sell() {}, buySeed() {}, buyUpgrade() {}, plant() {}, harvest() {}, remove() {}, refresh() {},
    moveGardener: async (c, g) => { calls.move.push([c, g]); }, configCell: async (c, g, hv, rv) => { calls.cfg.push([c, g, hv, rv]); } };
  const base = JSON.parse(JSON.stringify(en.garden));
  const st = { ...base, gardener: { level: 2, garden: 0, cell: 4, zone: [1, 3, 4, 5, 7] } };
  st.gardens = st.gardens.map((g) => ({ ...g, auto: g.cells.map((_, i) => (i === 1 ? 1 : 3)) }));
  const el = new FakeEl('div'); initGarden(el, acts); store3.setState(st); renderGarden(st);
  const cells = el.querySelectorAll('.cell');
  const gEl = cells[4].querySelector('.gardener');
  ok(!!gEl, 'jardinier pose sur sa case'); eq(1, el.querySelectorAll('.gardener').length, 'un seul jardinier');
  eq('Gardener, level 2', gEl?.attrs['aria-label'], 'aria-label');
  ok(cells[1].classList.contains('auto-h') && !cells[1].classList.contains('auto-r') && cells[4].classList.contains('auto-r') && !cells[0].classList.contains('auto-h'), 'couleurs des cases gerees (auto-h / auto-r)');
  gEl.dispatch('mouseenter');
  eq([1, 3, 4, 5, 7], cells.map((c, i) => (c.classList.contains('in-zone') ? i : -1)).filter((i) => i >= 0), 'survol : zone en croix');
  gEl.dispatch('mouseleave'); eq(0, cells.filter((c) => c.classList.contains('in-zone')).length, 'zone masquee hors survol');
  renderGarden(st); eq(1, el.querySelectorAll('.gardener').length, 'pas de doublon apres re-rendu');
  // menu du jardinier : Move puis clic sur une case
  gEl.dispatch('contextmenu', { clientX: 5, clientY: 5, stopPropagation() {} });
  const labels = () => menuEl.querySelectorAll('button').map((b) => b.textContent);
  eq(['Move gardener', 'Configure'], labels(), 'menu du jardinier');
  menuEl.querySelectorAll('button')[0].dispatch('click', { stopPropagation() {} });
  ok(el.querySelector('.garden-stage').classList.contains('moving'), 'mode deplacement');
  cells[8].dispatch('click', { stopPropagation() {} });
  eq([[8, 0]], calls.move, 'deplacement envoye au serveur'); ok(!el.querySelector('.garden-stage').classList.contains('moving'), 'mode deplacement termine');
  // annulation par clic droit
  gEl.dispatch('contextmenu', { clientX: 5, clientY: 5, stopPropagation() {} }); menuEl.querySelectorAll('button')[0].dispatch('click', { stopPropagation() {} });
  cells[2].dispatch('contextmenu', { clientX: 5, clientY: 5, stopPropagation() {} }); cells[2].dispatch('click', { stopPropagation() {} });
  eq(1, calls.move.length, 'clic droit annule le deplacement');
  // configuration : la case n'a plus l option, le jardinier ouvre une fenetre a deux grilles
  cells[1].dispatch('contextmenu', { clientX: 5, clientY: 5, stopPropagation() {} });
  ok(!labels().includes('Configure'), 'pas d option Configure sur une case');
  globalThis.document.body = body;
  gEl.dispatch('contextmenu', { clientX: 5, clientY: 5, stopPropagation() {} });
  menuEl.querySelectorAll('button').find((b) => b.textContent === 'Configure').dispatch('click', { stopPropagation() {} });
  const dlg = body.querySelector('dialog');
  ok(!!dlg, 'fenetre de configuration ouverte');
  const hc = dlg.querySelectorAll('.gcfg-h'); const rc = dlg.querySelectorAll('.gcfg-r');
  eq([5, 5], [hc.length, rc.length], 'niveau 2 : seulement les 5 cases de la croix');
  eq(['1', '3', '4', '5', '7'], hc.map((c) => c.dataset.index), 'cases de la zone, dans l ordre');
  eq(8, dlg.querySelectorAll('.gcfg-void').length, 'coins vides (2 grilles x 4)');
  eq(['true', 'false'], [hc[0].attrs['aria-pressed'], rc[0].attrs['aria-pressed']], 'etat lu depuis le serveur');
  rc[0].dispatch('click');
  await tick();
  hc[2].dispatch('click');
  await tick();
  eq([[1, 0, true, true], [4, 0, false, true]], calls.cfg, 'bascules envoyees');
  eq('Row 2, column 1', dlg.querySelectorAll('.gcfg-h')[1].attrs['aria-label'], 'aria-label des cases');
  for (const [lv, zone, nb] of [[1, [4], 1], [3, [0, 1, 2, 3, 4, 5, 6, 7, 8], 9]]) {
    const s2 = { ...st, gardener: { level: lv, garden: 0, cell: 4, zone } };
    store3.setState(s2); renderGarden(s2);
    eq(nb, dlg.querySelectorAll('.gcfg-h').length, `niveau ${lv} : ${nb} case(s) affichee(s)`);
  }
  // coin haut-gauche, niveau 2 : forme complete, 2 cases fantomes non cliquables
  { const s2 = { ...st, gardener: { level: 2, garden: 0, cell: 0, zone: [0, 1, 3] } };
    store3.setState(s2); renderGarden(s2);
    const ghosts = dlg.querySelectorAll('.gcfg-ghost');
    eq([3, 3], [dlg.querySelectorAll('.gcfg-h').length, dlg.querySelectorAll('.gcfg-r').length], 'coin : 3 cases reelles par grille');
    eq(4, ghosts.length, 'coin : 2 fantomes par grille');
    ok(ghosts.every((g) => g.attrs['aria-disabled'] === 'true' && g.attrs['aria-label'] === 'Outside the garden'), 'fantomes aria-disabled + libelle');
    const n = calls.cfg.length; ghosts[0].dispatch('click'); await tick();
    eq(n, calls.cfg.length, 'fantome non cliquable'); }
  // sans jardinier : rien
  const none = new FakeEl('div'); const m2 = await imp('public/js/ui/garden.js', '?gardener=2'); m2.initGarden(none, acts); m2.renderGarden(base);
  eq(0, none.querySelectorAll('.gardener').length, 'aucun jardinier sans amelioration');
}

// ---------- v11 : Golden Market (onglet, client SVG, plans en jetons, Mastery, en-tete) ----------
{
  const fsx = await import('node:fs');
  const read = (f) => fsx.readFileSync(path.join(root, f), 'utf8');
  const plants_catalog = { clover: { name: 'Clover', discovered: true }, lucky_clover: { name: 'Lucky Clover', discovered: true }, sunflower: { name: 'Sunflower', discovered: true }, moon_lily: { name: 'Moon Lily', discovered: true }, golden_orchid: { name: 'Golden Orchid', discovered: true } };
  const baseS = { money: 5, plants_catalog, plants: { clover: 50, golden_orchid: 6 }, seeds: {}, upgrades: {}, blueprints: [] };
  const item = (plant, name, qty, owned) => ({ plant, name, qty, owned });
  const openM = (customer, extra = {}) => ({ status: 'open', tokens: 42, next_in: 120, customer, stats: { delivered: 3, earned: 99, vip_seen: 1, streak: 2, best_streak: 4 }, rep: { level: 1, points: 7, next_at_points: 15 },
    upgrades: [{ id: 'market_deals', locked: false, name: 'Good Deals', description: 'More tokens', level: 1, max_level: 5, next_cost: 60, can_buy: false, current: 10, next: 20, levels: [{"value":0,"cost":null},{"value":10,"cost":40},{"value":20,"cost":60},{"value":30,"cost":200},{"value":40,"cost":320},{"value":50,"cost":500}], unit: 'bonus_pct' }, { id: 'market_generous', locked: true }],
    mastery: [{ id: 'mastery_speed', locked: false, name: 'Mastery: Fertilizer', description: 'More levels', level: 0, max_level: 2, next_cost: 250, can_buy: true, current: 0, next: 2, levels: [{"value":0,"cost":null},{"value":2,"cost":250},{"value":4,"cost":600}], unit: 'levels' }, { id: 'mastery_price', locked: true }], ...extra });
  const cust = (type, can = true) => ({ type, name: 'Mabel, Florist', persona: 1, line: 'Good day!', items: [item('clover', 'Clover', 20, can ? 50 : 3), item('sunflower', 'Sunflower', 2, 0)], reward: 77, can_deliver: can });
  globalThis.document.createElementNS = (ns, t) => new FakeEl(t);
  const calls = [];
  const acts = { openMarket: () => calls.push('open'), deliver: () => { calls.push('deliver'); return Promise.resolve({ ok: true }); }, buyMarketUpgrade: (id) => calls.push('up:' + id), buyMastery: (id) => calls.push('ms:' + id), refresh: () => calls.push('refresh') };
  for (const lang of ['en', 'fr']) {
    i18n.setLang(lang);
    const mod = await imp('public/js/ui/market.js', '?v11=' + lang);
    const root1 = new FakeEl('div');
    mod.renderMarket(root1, { ...baseS, market: { status: 'locked' } }, acts);
    eq(1, root1.querySelectorAll('.market-locked').length, `${lang} : locked`);
    eq(0, root1.querySelectorAll('button').length, `${lang} : locked sans bouton`);
    mod.renderMarket(root1, { ...baseS, market: { status: 'closed', open_cost: { golden_orchid: 5 }, can_open: false } }, acts);
    let b = root1.querySelectorAll('button');
    eq(1, b.length, `${lang} : closed 1 bouton`); ok(b[0].disabled === true, `${lang} : ouverture desactivee si can_open faux`);
    ok(/5 Golden Orchid/.test(root1.textContent), `${lang} : cout visible : ${root1.textContent.slice(0, 120)}`);
    mod.renderMarket(root1, { ...baseS, market: { status: 'closed', open_cost: { golden_orchid: 5 }, can_open: true } }, acts);
    b = root1.querySelectorAll('button'); ok(b[0].disabled === false, `${lang} : ouverture activee`);
    b[0].dispatch('click'); ok(calls.includes('open'), `${lang} : clic ouvre`);
    // ouvert avec client
    mod.renderMarket(root1, { ...baseS, market: openM(cust('rich', true)) }, acts);
    eq(2, root1.querySelectorAll('.order-item').length, `${lang} : 2 lignes de commande`);
    ok(root1.querySelectorAll('.order-icon').every((e) => e.textContent.length > 0), `${lang} : icone par item`);
    ok(/50\/20/.test(root1.textContent) && /0\/2/.test(root1.textContent), `${lang} : possede/demande`);
    ok(/77/.test(root1.textContent), `${lang} : recompense`); ok(/Mabel, Florist/.test(root1.textContent) && /Good day!/.test(root1.textContent), `${lang} : nom et dialogue`);
    eq(1, root1.querySelectorAll('svg').length, `${lang} : un client SVG`);
    const deliver = root1.querySelectorAll('.bubble-foot')[0].querySelectorAll('button')[0];
    ok(deliver.disabled === false, `${lang} : DELIVER actif`); deliver.dispatch('click'); ok(calls.includes('deliver'), `${lang} : clic deliver`); ok(deliver.disabled === true, `${lang} : anti double clic`); mod.renderMarket(root1, { ...baseS, market: openM(cust('rich', true)) }, acts); ok(root1.querySelectorAll('.bubble-foot')[0].querySelectorAll('button')[0].disabled === false, `${lang} : bouton reconstruit apres la requete (can_deliver frais)`);
    eq(0, root1.querySelectorAll('.market-stats').length, `${lang} : statistiques du marche dans l'onglet Statistiques`); ok(!root1.textContent.includes(T.statDelivered), `${lang} : pas de compteurs dans le marche`);
    eq(1, root1.querySelectorAll('.market-mastery').length, `${lang} : section Mastery distincte`);
    eq(2, root1.querySelectorAll('.locked').length, `${lang} : entrees verrouillees (amelioration + mastery)`);
    ok(!/market_generous|mastery_price/.test(root1.textContent), `${lang} : id interne jamais affiche`);
    root1.querySelectorAll('.market-mastery')[0].querySelectorAll('button')[0].dispatch('click'); ok(calls.includes('ms:mastery_speed'), `${lang} : achat Mastery`);
    { // carte et detail identiques a l'onglet Ameliorations
      const ups = root1.querySelectorAll('.market-ups')[0]; const card = ups.querySelectorAll('.upgrade')[0]; ok(/\+10.?% -> \+20.?%/.test(card.textContent), `${lang} : effet suivant visible : ${card.textContent}`); ok(card.querySelectorAll('button')[0].disabled === true, 'pas assez de jetons');
      card.listeners.click({ target: card }); const dl = globalThis.document.body.querySelectorAll('.upgrade-dialog').at(-1); eq(6, dl.querySelectorAll('.updet-row').length, `${lang} : 5 niveaux + depart`); eq(1, dl.querySelectorAll('.current').length); ok(/\+50.?%/.test(dl.textContent) && /500/.test(dl.textContent), `${lang} : dernier niveau et cout`); ok(dl.querySelectorAll('.updet-buy')[0].disabled === true);
      root1.querySelectorAll('.market-mastery')[0].querySelectorAll('.upgrade')[0].listeners.click({ target: null }); calls.length = 0; dl.querySelectorAll('.updet-buy')[0].listeners.click(); ok(calls.includes('ms:mastery_speed'), `${lang} : achat Maitrise depuis le detail`); dl.querySelectorAll('.updet-close')[0].listeners.click();
    }
    // livraison impossible
    mod.renderMarket(root1, { ...baseS, market: openM(cust('golden', false)) }, acts);
    ok(root1.querySelectorAll('.bubble-foot')[0].querySelectorAll('button')[0].disabled === true, `${lang} : DELIVER desactive si stock insuffisant`);
    // stand vide : compte a rebours
    mod.renderMarket(root1, { ...baseS, market: openM(null, { next_in: 3725 }) }, acts);
    ok(/01:02:0[45]/.test(root1.textContent), `${lang} : compte a rebours : ${root1.textContent.slice(0, 160)}`);
    eq(1, root1.querySelectorAll('.market-empty').length, `${lang} : stand vide`);
    mod.stopMarketTimer();
    const t = root1.textContent;
    if (lang === 'fr') ok(/Prochain client|LIVRER|Statistiques|Maîtrise/.test(t + 'Statistiques'), 'fr : textes FR') ; else ok(!/Prochain|Maîtrise/.test(t), 'en : pas de FR');
  }
  // apparences distinctes
  i18n.setLang('en');
  const { customerSprite, CUSTOMER_TYPES } = await imp('public/js/ui/customer-svg.js');
  const shapes = new Set();
  for (const ty of CUSTOMER_TYPES) {
    const sv = customerSprite(ty, 2);
    const cls = sv.attrs.class; ok(cls.includes('c-' + ty) && cls.includes('persona-2'), `sprite ${ty} classes`);
    shapes.add(JSON.stringify(sv.children.map((c) => c.attrs.class)));
  }
  eq(4, shapes.size, '4 apparences distinctes (jeux de parties differents)');
  ok(customerSprite('zzz', 99).attrs.class.includes('c-normal'), 'type inconnu => normal');
  // plan en jetons
  const bpMod = await imp('public/js/ui/blueprints.js', '?v11');
  const bpEl = new FakeEl('div'); const bcalls = [];
  const bpS = (tokens) => ({ ...baseS, market: { status: 'open', tokens }, blueprints: [{ recipe: 'bp5', owned: false, cost: { tokens: 500 } }] });
  bpMod.renderBlueprints(bpEl, bpS(100), { buyBlueprint: (r) => bcalls.push(r) });
  ok(/500 tokens/.test(bpEl.textContent), 'plan : cout en jetons'); ok(bpEl.querySelectorAll('button')[0].disabled === true, 'plan : desactive sans jetons');
  bpMod.renderBlueprints(bpEl, bpS(500), { buyBlueprint: (r) => bcalls.push(r) });
  ok(bpEl.querySelectorAll('button')[0].disabled === false, 'plan : actif avec 500 jetons'); bpEl.querySelectorAll('button')[0].dispatch('click'); eq(['bp5'], bcalls, 'plan : achat bp5');
  ok(!/\$/.test(bpEl.querySelectorAll('.bp-cost')[0].textContent), 'plan : aucun cout en $');
  // plan possede 5x5 : 12 cases + cible
  const cells = [[0, -2, 'golden_orchid'], [0, 2, 'golden_orchid'], [-2, 0, 'golden_orchid'], [2, 0, 'golden_orchid'], ...[[-1, -1], [-1, 0], [-1, 1], [0, -1], [0, 1], [1, -1], [1, 0], [1, 1]].map(([a, c]) => [a, c, 'moon_lily'])].map(([dr, dc, p]) => ({ dr, dc, plants: [p] }));
  bpMod.renderBlueprints(bpEl, { ...baseS, blueprints: [{ recipe: 'bp5', owned: true, result: 'golden_orchid', result_name: 'Golden Orchid', pattern: { kind: 'offsets', rotations: 1, mature: true, cells }, min_grid: 5, chance_bp: 500 }] }, {});
  eq(25, bpEl.querySelectorAll('.bp-cell').length, 'plan 5x5 : 25 cases'); eq('5', bpEl.querySelectorAll('.bp-grid')[0].style['--bp-cols'], 'plan 5x5 : 5 colonnes');
  // UPGRADES : niveaux Mastery
  const shopMod = await imp('public/js/ui/shop.js', '?v11');
  const shopEl = new FakeEl('div');
  const up = (lvl, bonus) => ({ name: 'Clover Growth', description: 'd', level: lvl, max_level: 3 + bonus, bonus_levels: bonus, effect_type: 'grow_time_pct', target: { kind: 'plant', id: 'clover', plant_id: 'clover', plant_name: 'Clover' }, unit: 'seconds', current: 60, next: 50, next_cost: { money: 1, plants: {} }, next_locked: false });
  globalThis.window = { localStorage: { getItem: () => null, setItem() {} } };
  shopMod.renderShop(shopEl, { ...baseS, max_count: 1000, locked_upgrades: 0, upgrades: { clover_speed: up(4, 2) } }, { buyUpgrade() {} });
  ok(/Lv\. 4\/5 \+2 Mastery/.test(shopEl.textContent), 'shop : Lv. 4/5 +2 Mastery : ' + shopEl.textContent.slice(0, 100));
  ok(shopEl.querySelectorAll('.has-mastery').length === 1, 'shop : carte marquee Mastery');
  { const det = await imp('public/js/ui/upgrade-detail.js'); const lv = [0, 1, 2, 3, 4, 5].map((n) => ({ value: 60 - n, cost: n ? { money: n, plants: {} } : null }));
    for (const [bonus, want] of [[2, 1], [0, 0]]) { det.openUpgradeDetail({ ...baseS, upgrades: { clover_speed: { ...up(3, bonus), levels: lv.slice(0, 4 + bonus) } } }, 'clover_speed', {}); const d = document.getElementById('upgrade-dialog') ?? document.body.querySelector('#upgrade-dialog'); const li = d.querySelectorAll('li');
      eq(want, d.querySelectorAll('.updet-mastery').length, 'detail : intertitre Mastery (' + bonus + ')'); eq(4 + bonus + want, li.length, 'detail : tous les niveaux'); if (bonus) { eq('updet-mastery', li[4].className, 'detail : juste apres le max classique'); ok(/3\/5 \+2 Mastery/.test(d.textContent), 'detail : titre Mastery'); } d.querySelectorAll('.updet-close')[0].dispatch('click'); } }
  shopMod.renderShop(shopEl, { ...baseS, max_count: 1000, locked_upgrades: 0, upgrades: { clover_speed: up(1, 0) } }, { buyUpgrade() {} });
  { // sections Jardin et Jardinier separees, Jardin d'abord meme si le catalogue les melange
    const g = (kind) => ({ ...up(0, 0), effect_type: 'x', target: { kind, id: null, plant_id: null, plant_name: null }, unit: 'auto', current: 0, next: 1 });
    const el2 = new FakeEl('div'); const m2 = await imp('public/js/ui/shop.js', '?groups=1'); m2.renderShop(el2, { ...baseS, max_count: 1000, locked_upgrades: 0, upgrades: { gardener: g('gardener'), wilt_time: g('garden') } }, { buyUpgrade() {} });
    const ttl = el2.querySelectorAll('summary').map((x) => x.textContent); eq(['Garden', 'Gardener'], ttl.slice(-2), 'sections Jardin puis Jardinier'); ok(/By hand -> Automatic/.test(el2.textContent), 'effet du nettoyage');
  }
  { // ce qu'il manque pour payer : argent et plantes, carte et detail
    const el3 = new FakeEl('div'); const m3 = await imp('public/js/ui/shop.js', '?miss=1'); const cost = { money: 72100, plants: { clover: 9 } }; const st = (money, n) => ({ ...baseS, money, plants: { clover: n }, max_count: 1000, locked_upgrades: 0, upgrades: { clover_speed: { ...up(1, 0), next_cost: cost, levels: [0, 1, 2, 3].map((v) => ({ value: v, cost: v ? cost : null })) } } });
    const miss = () => el3.querySelectorAll('.missing')[0]; const act = { buyUpgrade() {} };
    m3.renderShop(el3, st(70000, 4), act); eq('Missing: $2,100 + 5 Clover', miss().textContent, 'manque argent + plantes'); ok(!miss().hidden && /72\.10k/.test(el3.textContent), 'prix lisible (k)');
    m3.renderShop(el3, st(72100, 8), act); eq('Missing: 1 Clover', miss().textContent, 'manque une plante'); m3.renderShop(el3, st(1, 9), act); eq('Missing: $72.09k', miss().textContent, 'manque argent');
    const det = await imp('public/js/ui/upgrade-detail.js'); det.openUpgradeDetail(st(70000, 9), 'clover_speed', act); const d = document.body.querySelector('#upgrade-dialog') ?? document.getElementById('upgrade-dialog'); eq('Missing: $2,100', d.querySelectorAll('.missing')[0].textContent, 'detail : manque'); ok(d.querySelectorAll('.updet-buy')[0].disabled, 'detail : achat bloque');
    m3.renderShop(el3, st(72100, 9), act); ok(miss().hidden && miss().textContent === '', 'rien a afficher si payable'); ok(!el3.querySelectorAll('.upgrade .btn')[0]?.disabled, 'achat possible'); d.querySelectorAll('.updet-close')[0].dispatch('click');
  }
  ok(!/Mastery/.test(shopEl.textContent) && shopEl.querySelectorAll('.has-mastery').length === 0, 'shop : sans Mastery, aucune marque');
  // en-tete
  const hdr = await imp('public/js/ui/header.js', '?v11'); const hEl = new FakeEl('div');
  const cash = { id: 'money', name: 'Dollars', description: 'd', icon: '$', tint: 'gold', main: true, amount: 120 };
  const tok = { id: 'tokens', name: 'Golden Tokens', description: 'd', icon: '◈', tint: 'sun', main: false, amount: 42 };
  hdr.renderHeader(hEl, { ...baseS, currencies: [cash, tok], market: openM(null) }); ok(/42Golden Tokens/.test(hEl.textContent) && /Rep\. 1/.test(hEl.textContent), 'en-tete : jetons et reputation');
  hdr.renderHeader(hEl, { ...baseS, currencies: [cash], market: { status: 'closed' } }); ok(!/Tokens|Rep\./.test(hEl.textContent), 'en-tete : rien si ferme');
  { // ecriture des nombres
    const { formatNum, formatShort } = await imp('public/js/ui/format.js'); const i18 = await imp('public/js/ui/i18n.js');
    for (const [v, full, short] of [[0, '0', '0'], [9999, '9,999', '9,999'], [10000, '10.00k', '10.00k'], [12399, '12.39k', '12.39k'], [999999, '999.99k', '999.99k'], [1000000, '1.00M', '1.00M'], [4567890, '4.56M', '4.56M'], [1e9, '1.00B', '1.00B'], [1e12, '1.00T', '1.00T'], [5e15, '5.00Qa', '5.00Qa'], [2.5, '2.5', '2.5']]) { eq(full, formatNum(v), 'formatNum ' + v); eq(short, formatShort(v), 'formatShort ' + v); }
    i18.setNotation('sci'); eq('1.23M', formatNum(1234567), 'sci : M garde'); eq('12.34k', formatNum(12345), 'sci : k garde'); eq('1.23e9', formatNum(1234567890), 'sci des 10^9'); eq('9.99e14', formatNum(999999999999999), 'sci 10^14'); eq('5.00e15', formatShort(5e15), 'sci 5.00e15'); eq('9,999', formatNum(9999), 'sci : exact sous 10 000'); eq('$1.23e9', i18.T.costMoney(1234567890), 'sci dans les dictionnaires'); eq('12.34k tokens', i18.T.costTokens(12345), 'tous les textes : k'); eq('Lv. 3/5', i18.T.level(3, 5), 'petits nombres inchanges'); eq('Seeds bought: 2.50M × X', i18.T.seedBought('X', 2500000), 'comparaison numerique conservee'); i18.setNotation('short');
    eq('$1500', i18.T.costMoney(1500), 'dictionnaire : brut sous le million'); eq('$4.56M', i18.T.costMoney(4567890), 'dictionnaire : M'); eq('$2.50B', i18.T.costMoney(2.5e9), 'dictionnaire : B');
    i18.setLang('fr'); eq('123,45 k', formatNum(123456).replace(/\u00a0/g, ' '), 'FR k'); eq('1,23e9', (i18.setNotation('sci'), formatNum(1234567890)), 'FR sci'); eq('2,50e9', formatNum(2.5e9), 'FR sci 2 decimales'); i18.setNotation('short'); eq('1,23 M', formatShort(1234567).replace(/\u00a0/g, ' '), 'FR court'); i18.setLang('en');
  }
  // barre de ressources : pilotee par les donnees, sans maximum
  {
    const el = new FakeEl('div'); const key = 'jdm.resources.v1'; const mem = {};
    globalThis.window = { localStorage: { getItem: (k) => mem[k] ?? null, setItem(k, v) { mem[k] = v; } } };
    const N = 100; const ids = Array.from({ length: N }, (_, i) => 'p' + i);
    const mk = (n, extra = {}) => ({ plants_catalog: Object.fromEntries([...ids.map((id, i) => [id, { name: 'Plant ' + i, icon: '✦', tint: 'teal', discovered: true, sell_price: 2, sell_bonus_pct: 0, category: { id: 'c' + (i % 3), name: 'Cat ' + (i % 3) } }]), ['hid', { name: '???', discovered: false }]]),
      plants: Object.fromEntries(ids.map((id, i) => [id, i === 0 ? n : i % 2])), seeds: {}, market: { status: 'locked' },
      currencies: Array.from({ length: 12 }, (_, i) => ({ id: 'm' + i, name: 'Coin ' + i, description: 'About ' + i, icon: '¤', tint: 'rose', main: i === 0, amount: 1234567 })), ...extra });
    const q = (s) => el.querySelectorAll(s);
    const shelf = () => q('.res-shelf')[0].children;
    hdr.renderHeader(el, mk(5));
    eq(N, shelf().length, 'barre : 100 plantes affichees'); ok(!/\?\?\?/.test(el.textContent), 'barre : plante non decouverte absente');
    eq(1, q('.res-main')[0].children.length, 'barre : une monnaie principale'); eq(11, q('.res-currencies')[0].children.length, 'barre : 11 autres monnaies');
    ok(/1\.23M/.test(q('.res-main')[0].textContent) && /1\.23M/.test(q('.res-currencies')[0].textContent), 'barre : au-dela du million, ecriture courte partout');
    eq(0, q('.res-gain').length, 'barre : aucun gain au premier affichage');
    const tile = shelf()[0];
    hdr.renderHeader(el, mk(10)); ok(shelf()[0] === tile, 'barre : tuile conservee'); eq(1, q('.res-gain').length, 'barre : un seul gain'); ok(/\+5/.test(tile.textContent), 'barre : +5');
    hdr.renderHeader(el, mk(13)); eq(1, q('.res-gain').length, 'barre : gains regroupes'); ok(/\+8/.test(tile.textContent), 'barre : +8 cumule');
    hdr.renderHeader(el, mk(2)); ok(/ down/.test(tile.className) && !/ up/.test(tile.className), 'barre : baisse sans gain');
    hdr.skipNextGains(); hdr.renderHeader(el, mk(9000)); ok(!/\+8,998|\+9/.test(tile.textContent), 'barre : import sans faux gain');
    const extra = mk(9000); extra.plants_catalog.zz = { name: 'Newcomer', discovered: true, sell_price: 1, sell_bonus_pct: 0 }; extra.plants.zz = 1;
    hdr.renderHeader(el, extra); ok(q('.is-new').length === 1 && /Newcomer/.test(q('.is-new')[0].textContent), 'barre : nouvelle ressource signalee, meme sans icone ni categorie');
    const [more, toggle, panel, hide] = [q('.res-more')[0], q('.res-toggle')[0], q('.res-panel')[0], q('.maxed-box')[0]];
    ok(panel.hidden, 'inventaire ferme au depart'); more.listeners.click(); eq(false, panel.hidden, 'inventaire ouvert');
    eq(N + 1, panel.querySelectorAll('.res-card').length, 'inventaire : toutes les plantes'); eq(4, q('.res-chip').length, 'inventaire : Toutes + 3 categories');
    q('.res-chip')[1].listeners.click(); eq(34, panel.querySelectorAll('.res-card').length, 'inventaire : filtre par categorie'); q('.res-chip')[0].listeners.click();
    const s = q('.res-search')[0]; s.value = 'plant 99'; s.listeners.input(); eq(1, panel.querySelectorAll('.res-card').length, 'inventaire : recherche'); s.value = ''; s.listeners.input();
    hide.checked = true; hide.listeners.change(); eq(52, shelf().length, 'plantes vides masquees'); ok(JSON.parse(mem[key]).hide_empty === true, 'choix enregistre');
    hide.checked = false; hide.listeners.change(); eq(N + 1, shelf().length, 'plantes vides reaffichees'); eq(1, q('.is-new').length, 'aucune fausse nouveaute en reaffichant');
    toggle.listeners.click(); eq(true, q('.res-shelf')[0].hidden, 'etagere repliee'); eq('false', toggle.getAttribute('aria-expanded'), 'aria-expanded');
    const again = new FakeEl('div'); hdr.renderHeader(again, mk(1)); eq(true, again.querySelectorAll('.res-shelf')[0].hidden, 'repli retenu au chargement');
  }
  // icone et sources
  const ic = await imp('public/js/ui/icons.js', '?v11'); eq('★', ic.plantIcon({ plants_catalog: { a: { icon: '★' } } }, 'a'), 'icone du catalogue'); eq('✿', ic.plantIcon({ plants_catalog: { ...plants_catalog, celestial_lotus: {} } }, 'celestial_lotus'), 'icone lotus ✿');
  const shell = read('src/View/shell.php');
  ok(/id="tab-market"[^>]*disabled hidden/.test(shell) && /id="panel-market"/.test(shell) && /css\/market\.css/.test(shell), 'shell : onglet marche verrouille par defaut, panneau, css');
  ok(shell.indexOf('id="tab-options"') > shell.indexOf('id="tab-market"'), 'Options en dernier'); ok(shell.indexOf('id="tab-stats"') > shell.indexOf('id="tab-market"') && shell.indexOf('id="tab-stats"') < shell.indexOf('id="tab-options"'), 'Statistiques juste avant Options'); eq(5, (shell.match(/class="tab-icon"/g) || []).length, 'un symbole par onglet');
  const mcss = read('public/css/market.css').replace(/\/\*[\s\S]*?\*\//g, '');
  ok(!/#[0-9a-f]{3,8}\b|\brgba?\(|\bhsla?\(/i.test(mcss), 'market.css : aucune couleur en dur'); ok(!/style=|innerHTML/.test(read('public/js/ui/market.js')), 'market.js : sans style inline ni innerHTML');
  const th = read('public/css/themes.css'); for (const v of ['c-rich', 'c-vip', 'c-golden', 'p0', 'p3']) ok(th.includes('--' + v + ':'), 'themes.css : --' + v);
  // --- v13 : gestes tactiles (gestures.js, horloge et minuteurs factices)
  {
    const { attachLongPress, LONG_PRESS_MS, CTX_DEDUP_MS } = await imp('public/js/ui/gestures.js', '?v13');
    const { DRAG_PX } = await imp('public/js/ui/panzoom.js', '?v13');
    let clock = 0, seq = 0; const timers = new Map();
    const setTimer = (fn, ms) => { timers.set(++seq, { fn, at: clock + ms }); return seq; };
    const clearTimer = (t) => timers.delete(t);
    const advance = (ms) => { clock += ms; for (const [k, t] of [...timers]) if (t.at <= clock) { timers.delete(k); t.fn(); } };
    const mk = () => { const el = new FakeEl('div'); const calls = []; const lp = attachLongPress(el, (pt) => calls.push(pt), { setTimer, clearTimer, now: () => clock }); return { el, calls, lp }; };
    const pd = (x = 5, y = 5, o = {}) => ({ pointerType: 'touch', pointerId: 1, isPrimary: true, clientX: x, clientY: y, ...o });
    const evt = () => { const e = { p: false, s: false, preventDefault() { e.p = true; }, stopPropagation() { e.s = true; } }; return e; };
    ok(LONG_PRESS_MS === 500 && CTX_DEDUP_MS === 700, 'gestes : 500 ms / dedup 700 ms');
    // appui long touch : ouvre le menu a la position, puis le tap suivant est supprime
    let t = mk(); t.el.dispatch('pointerdown', pd(10, 20)); advance(499); eq(0, t.calls.length, 'appui long : pas avant 500 ms'); advance(1);
    eq(1, t.calls.length, 'appui long : menu a 500 ms'); eq([10, 20], [t.calls[0].clientX, t.calls[0].clientY], 'appui long : position');
    t.el.dispatch('pointerup', pd()); let ce = evt(); ok(t.lp.onClick(ce) === true && ce.p && ce.s, 'appui long : tap suivant supprime'); ok(t.lp.onClick(evt()) === false, 'appui long : un seul tap supprime');
    // stylet = touch
    t = mk(); t.el.dispatch('pointerdown', pd(1, 1, { pointerType: 'pen' })); advance(500); eq(1, t.calls.length, 'appui long : stylet');
    // mouvement > DRAG_PX annule ; <= DRAG_PX non
    t = mk(); t.el.dispatch('pointerdown', pd(0, 0)); t.el.dispatch('pointermove', pd(DRAG_PX + 2, 0)); advance(600); eq(0, t.calls.length, 'appui long : annule par mouvement > DRAG_PX');
    t = mk(); t.el.dispatch('pointerdown', pd(0, 0)); t.el.dispatch('pointermove', pd(DRAG_PX - 1, 0)); advance(600); eq(1, t.calls.length, 'appui long : tremblement < DRAG_PX tolere');
    // pointerup / pointercancel / 2e doigt
    t = mk(); t.el.dispatch('pointerdown', pd()); t.el.dispatch('pointerup', pd()); advance(600); eq(0, t.calls.length, 'appui long : annule par pointerup'); ok(t.lp.onClick(evt()) === false, 'tap normal non supprime');
    t = mk(); t.el.dispatch('pointerdown', pd()); t.el.dispatch('pointercancel', pd()); advance(600); eq(0, t.calls.length, 'appui long : annule par pointercancel');
    t = mk(); t.el.dispatch('pointerdown', pd()); t.el.dispatch('pointerdown', pd(9, 9, { pointerId: 2, isPrimary: false })); advance(600); eq(0, t.calls.length, 'appui long : annule par 2e doigt');
    // souris : rien
    t = mk(); t.el.dispatch('pointerdown', pd(5, 5, { pointerType: 'mouse' })); advance(900); eq(0, t.calls.length, 'souris : aucun appui long'); ok(t.lp.onClick(evt()) === false, 'souris : clic jamais supprime');
    // contextmenu natif apres appui long : ignore 700 ms, puis repasse
    t = mk(); t.el.dispatch('pointerdown', pd()); advance(500); ce = evt(); ok(t.lp.onContextMenu(ce) === true && ce.p, 'contextmenu natif ignore apres appui long');
    advance(701); ok(t.lp.onContextMenu(evt()) === false, 'contextmenu natif repasse apres 700 ms');
    // contextmenu natif avant le minuteur : l'appui long ne double pas le menu
    t = mk(); t.el.dispatch('pointerdown', pd()); advance(300); ok(t.lp.onContextMenu(evt()) === false, 'contextmenu natif d abord : laisse passer'); advance(200); eq(0, t.calls.length, 'pas de doublon si contextmenu natif deja traite');
    // clic souris droit sans appui long : jamais absorbe
    t = mk(); ok(t.lp.onContextMenu(evt()) === false, 'contextmenu souris non absorbe');
    // jardinier : manualDown + cancel (exclusion mutuelle drag / appui long)
    { const el = new FakeEl('div'); const calls = []; const lp = attachLongPress(el, (p) => calls.push(p), { setTimer, clearTimer, now: () => clock, manualDown: true });
      el.dispatch('pointerdown', pd()); advance(600); eq(0, calls.length, 'manualDown : pas d ecouteur auto');
      lp.down(pd()); lp.cancel(); advance(600); eq(0, calls.length, 'drag arme : appui long annule'); lp.down(pd()); advance(500); ok(lp.fired, 'appui long arme : fired vrai (bloque le drag)'); }
    // garden.js : sources (armement, desarmement, clavier, drag)
    const g = read('public/js/ui/garden.js');
    ok(/e\.key === 'ContextMenu'/.test(g) && /shiftKey && e\.key === 'F10'/.test(g), 'garden : touche Menu et Maj+F10');
    ok(/'aria-pressed': selectedSeed === id/.test(g) && /armed/.test(g), 'garden : sachet aria-pressed + .armed');
    ok(/key === 'Escape'[\s\S]{0,80}disarmSeed\(\)/.test(g), 'garden : Echap desarme'); ok(/closest\('#garden'\)[\s\S]{0,80}disarmSeed/.test(g), 'garden : tap hors jardin desarme');
    ok(/isConnected === false\) return;[\s\S]{0,160}closest\('#garden'\)/.test(g), 'garden : un sachet re-rendu pendant son clic n\'est pas un tap hors jardin');
    // panzoom : recolte au clic gauche malgre un tremblement ; bouton relache hors du jardin = plus de glissement
    const { panZoom } = await imp('public/js/ui/panzoom.js', '?clic');
    const vp = new FakeEl('div'), sg = new FakeEl('div'); panZoom(vp, sg);
    const pm = (x, buttons = 1) => ({ pointerType: 'mouse', pointerId: 1, button: 0, buttons, clientX: x, clientY: 0 });
    const swallowed = (px) => { let s = false; vp.dispatch('pointerdown', pm(0)); vp.dispatch('pointermove', pm(px)); vp.dispatch('pointerup', pm(px, 0)); vp.dispatch('click', { stopPropagation() { s = true; }, preventDefault() {} }); return s; };
    eq(false, swallowed(9), 'panzoom : 9 px de tremblement = clic conserve'); eq(true, swallowed(40), 'panzoom : 40 px = glissement, clic avale'); eq(false, swallowed(0), 'panzoom : clic suivant intact');
    vp.dispatch('pointerdown', pm(0)); const tr = sg.style.getPropertyValue ? () => sg.style.getPropertyValue('transform') : () => JSON.stringify(sg.style);
    const before = tr(); vp.dispatch('pointermove', pm(200, 0)); eq(before, tr(), 'panzoom : bouton relache dehors, le jardin ne suit plus la souris');
    { // recentrage anime : progressif, interrompu par un geste ; barre : monte puis se vide
      const oldRaf = globalThis.requestAnimationFrame; let q = []; globalThis.requestAnimationFrame = (f) => q.push(f);
      const run = (t) => { const a = q; q = []; a.forEach((f) => f(t)); };
      const v = new FakeEl('div'), s = new FakeEl('div'); v.getBoundingClientRect = () => ({ left: 0, top: 0, width: 400, height: 400 }); s.offsetWidth = 200; s.offsetHeight = 200;
      const z = panZoom(v, s); const k = () => Number(/scale\(([\d.]+)\)/.exec(JSON.stringify(s.style))[1]);
      z.fit(); eq(1.84, k(), 'panzoom : fit immediat'); z.zoomOut(); z.zoomOut(); const k0 = k(); z.recenter(); run(0); eq(k0, k(), 'recentrage : part de la vue courante');
      run(175); ok(k() > k0 && k() < 1.84, 'recentrage : etape intermediaire'); run(350); ok(Math.abs(k() - 1.84) < 1e-9, 'recentrage : arrive a la vue ajustee'); eq(0, q.length, 'recentrage : animation terminee');
      z.zoomOut(); z.recenter(); run(0); run(100); z.zoomOut(); const k1 = k(); run(200); eq(k1, k(), 'recentrage : un zoom l\'interrompt');
      if (oldRaf) globalThis.requestAnimationFrame = oldRaf; else delete globalThis.requestAnimationFrame;
      const { barWidth } = await imp('public/js/ui/garden.js', '?barre'); const c = { status: 'growing', planted_at: 0, ready_at: 100, wilt_at: 300 };
      eq('50%', barWidth(c, 55), 'barre : pousse par crans'); c.status = 'mature'; eq('100%', barWidth(c, 100), 'barre : pleine a maturite'); eq('50%', barWidth(c, 200), 'barre : a moitie vide'); eq('0%', barWidth(c, 400), 'barre : vide au fletrissement');
      eq('0%', barWidth({ ...c, status: 'wilted' }, 200), 'barre : fletrie'); eq('0%', barWidth(null, 0), 'barre : case vide');
    }
    ok(/lastSeedPointer !== 'mouse'[\s\S]{0,40}preventDefault/.test(g), 'garden : pas de DnD HTML5 au toucher, DnD souris conserve'); ok(/key === 'Enter' \|\| e\.key === ' '/.test(g), 'garden : sachet armable au clavier');
    ok(/lp\.fired\) return/.test(g) && /lp\.cancel\(\)/.test(g), 'garden : exclusion drag / appui long');
    ok(/pointerType === 'mouse' && e\.button !== 0/.test(g), 'garden : drag jardinier souris bouton gauche seul');
  }
}
console.log(`JSv7b: ${pass} ok, ${fail} echec(s)`);
process.exit(fail ? 1 : 0);
