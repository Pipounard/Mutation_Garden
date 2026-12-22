// Tests JS v8/v9 : cartes de graines, barre Show Maxed / Hide Maxed, preference jdm.view.v1 (DOM factice).
// Sortie : "FAIL ..." par echec puis "JSv8: n ok, m echec(s)".
import { pathToFileURL, fileURLToPath } from 'node:url';
import path from 'node:path';
import fs from 'node:fs';
import { execFileSync } from 'node:child_process';
import { installDom, FakeEl } from './fake_dom.mjs';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
let pass = 0, fail = 0;
const ok = (c, m) => { if (c) pass++; else { fail++; console.log('FAIL ' + m); } };
const eq = (e, a, m) => ok(Object.is(e, a) || JSON.stringify(e) === JSON.stringify(a), `${m} attendu=${JSON.stringify(e)} obtenu=${JSON.stringify(a)}`);
const imp = (f, q = '') => import(pathToFileURL(path.join(root, f)).href + q);
const src = (f) => fs.readFileSync(path.join(root, f), 'utf8');

installDom();
const i18n = await imp('public/js/ui/i18n.js');
const EN = JSON.parse(execFileSync(process.env.QA_PHP || 'php', [path.join(root, 'tests', 'dump_v8.php'), 'en'], { encoding: 'utf8', maxBuffer: 1 << 24 }));
i18n.setLang('en');

const mkStorage = (init = {}) => { const m = new Map(Object.entries(init)); return { _m: m, getItem: (k) => (m.has(k) ? m.get(k) : null), setItem: (k, v) => m.set(k, String(v)) }; };
let inst = 0;
const freshShop = async (storage = mkStorage(), hostile = false) => {
  const win = { localStorage: hostile ? { getItem() { throw new Error('denied'); }, setItem() { throw new Error('denied'); } } : storage };
  globalThis.window = win;
  const m = await imp('public/js/ui/shop.js', '?v8=' + (++inst));
  const el = document.createElement('div');
  const calls = [];
  const acts = { sell() {}, sellAll: (id) => calls.push('all:' + id), buyUpgrade() {}, buySeed: (id) => calls.push(id) };
  return { el, win, calls, render: (s) => m.renderShop(el, s, acts) };
};
const bar = (el) => el.querySelector('.viewbar');
const barBox = (el) => bar(el).querySelectorAll('input')[0];
const setShow = (el, v) => { const b = barBox(el); b.checked = v; b.dispatch('change'); };
const upCards = (el) => el.querySelectorAll('.upgrade');
const hiddenUp = (c) => { for (let n = c; n; n = n.parentNode) if (n.hidden === true) return true; return false; };
const visibleCards = (el) => upCards(el).filter((c) => !hiddenUp(c));
const secs = (el) => el.querySelectorAll('details');
const sec = (el, id) => secs(el).find((d) => d.dataset.section === id);

// ---------- cartes de graines ----------
{
  const sh = await freshShop(); sh.render(EN.seeds);
  const cards = sh.el.querySelectorAll('.seed-card');
  const lp = EN.seeds.plants_catalog.lucky_clover.sell_price_effective ?? EN.seeds.plants_catalog.lucky_clover.sell_price;
  const st = structuredClone(EN.seeds); st.plants.lucky_clover = 2500; st.plants.clover = 3; const sa = await freshShop(); sa.render(st);
  const alls = sa.el.querySelectorAll('.sell-all'); eq(2, alls.length, 'un bouton Sell all par plante en stock'); eq('Sell all', alls[1].textContent, 'libelle Sell all');
  const ro = sa.el.querySelectorAll('.sell-row')[1]; const q = ro.querySelector('.qty'); const sl = ro.querySelector('.slider');
  q.value = '1500'; q.dispatch('input'); eq('1500', sl.value, 'saisie => curseur'); ok(ro.querySelector('.gain').textContent.includes((await imp('public/js/ui/format.js')).formatNum(1500 * lp)), 'gain suit la saisie');
  q.value = '99999'; q.dispatch('input'); q.dispatch('change'); eq('2500', q.value, 'borne au stock'); q.value = ''; q.dispatch('input'); q.dispatch('change'); eq('2500', q.value, 'vide => derniere valeur');
  sl.value = '7'; sl.dispatch('input'); eq('7', q.value, 'curseur => saisie');
  ok(alls[1].getAttribute('title').includes((await imp('public/js/ui/format.js')).formatNum(2500 * lp)), 'gain total annonce'); alls[1].dispatch('click'); eq(['all:lucky_clover'], sa.calls, 'clic => sellAll(lucky_clover)');
  eq(1, cards.length, 'une seule carte : lucky_clover (decouverte, non gratuite)');
  ok(!/Sunflower|Moon Lily|Golden Orchid/.test(sh.el.textContent), 'aucune plante non decouverte dans le shop');
  const btn = cards[0].querySelector('button'); ok(btn.disabled === false, 'achat possible avec fonds');
  btn.dispatch('click'); eq(['lucky_clover'], sh.calls, 'clic => buySeed(lucky_clover)');
  {
    const bq = await freshShop(); const qs = []; const st = structuredClone(EN.seeds); const pr = st.plants_catalog.lucky_clover.seed_price; st.money = 30 * pr;
    const m2 = await imp('public/js/ui/shop.js', '?bulk=' + (++inst)); const acts2 = { sell() {}, sellAll() {}, buyUpgrade() {}, buySeed: (id, q) => qs.push([id, q ?? 1]) }; m2.renderShop(bq.el, st, acts2);
    const qb = bq.el.querySelector('.seed-qty'); ok(!!qb && /has-extra/.test(qb.parentNode.className), 'bouton de quantite dans l en-tete Graines');
    const card = () => bq.el.querySelector('.seed-card'); const buy = () => card().querySelector('button'); const price = () => card().querySelector('.seed-price').textContent;
    const seen = []; for (let i = 0; i < 6; i++) { seen.push([qb.textContent, price(), buy().disabled]); qb.dispatch('click'); }
    eq(['×1', '×10', '×25', '×100', 'Max', '×1'], seen.map((x) => x[0]), 'cycle 1 -> 10 -> 25 -> 100 -> max -> 1');
    eq(['$' + pr, '$' + 10 * pr, '$' + 25 * pr, '$' + 100 * pr, '$' + 30 * pr, '$' + pr], seen.map((x) => x[1]), 'prix = quantite x prix (max = 30)');
    eq([false, false, false, true, false, false], seen.map((x) => x[2]), 'x100 non payable => desactive');
    qb.dispatch('click'); buy().dispatch('click'); qb.dispatch('click'); qb.dispatch('click'); buy().dispatch('click');
    eq([['lucky_clover', 25], ['lucky_clover', 'max']], qs, 'achat avec la quantite choisie');
    eq('"max"', bq.win.localStorage._m.get('jdm.seedqty.v1'), 'quantite memorisee');
  }
  const p = await freshShop(); p.render(EN.seeds_poor); ok(p.el.querySelector('.seed-card').querySelector('button').disabled === true, 'fonds insuffisants => desactive');
  const x = await freshShop(); x.render(EN.seeds_exact); ok(x.el.querySelector('.seed-card').querySelector('button').disabled === false, 'fonds exacts => actif');
  const f = await freshShop(); f.render(EN.seeds_full); ok(f.el.querySelector('.seed-card').querySelector('button').disabled === true, 'stock max => desactive');
  const n = await freshShop(); n.render(EN.fresh); eq(0, n.el.querySelectorAll('.seed-card').length, 'partie neuve : aucune carte');
  ok(!/innerHTML/.test(src('public/js/ui/shop.js')), 'shop.js sans innerHTML');
}

// ---------- detail d'une amelioration ----------
{
  const sh = await freshShop(); sh.render(EN.partial);
  document.body ??= document.createElement('body');
  const card = upCards(sh.el).find((c) => /Clover Price/.test(c.textContent)); const u = EN.partial.upgrades.clover_price;
  card.dispatch('click', { target: card.querySelector('.btn') }); eq(null, document.body.querySelector('.upgrade-dialog') ?? null, 'le bouton Upgrade n ouvre pas le detail');
  card.dispatch('click', { target: card }); const d = document.body.querySelector('.upgrade-dialog'); ok(!!d, 'clic sur la carte => detail');
  const rows = d.querySelectorAll('.updet-row'); eq(u.max_level + 1, rows.length, 'depart + tous les niveaux');
  eq(1, d.querySelectorAll('.current').length, 'un niveau actuel'); ok(rows[u.level].classList.contains('current'), 'bon niveau actuel'); eq(u.max_level - u.level, d.querySelectorAll('.todo').length, 'niveaux non possedes assombris'); eq(u.level, d.querySelectorAll('.owned').length, 'niveaux possedes');
  ok(rows[u.max_level].textContent.includes('$' + u.levels[u.max_level].cost.money), 'cout du dernier niveau');
  sh.render(EN.allmax); ok(d.querySelectorAll('.updet-row').at(-1).classList.contains('current'), 'la fenetre suit l etat'); ok(d.querySelector('.updet-buy').disabled === true, 'max : achat coupe');
  d.querySelector('.updet-close').dispatch('click');
}

// ---------- barre d'affichage v9 : Show Maxed / Hide Maxed ----------
{
  const sh = await freshShop(); sh.render(EN.partial);
  const bb = bar(sh.el); eq('group', bb.getAttribute('role'), 'role=group'); eq('Shop display', bb.getAttribute('aria-label'), 'aria-label traduit');
  const box = barBox(sh.el); eq('checkbox', box.getAttribute('type'), 'case a cocher'); ok(/Show Maxed/.test(bar(sh.el).textContent), 'libelle Show Maxed');
  ok(bar(sh.el).querySelectorAll('button').length === 0, 'plus de boutons Show/Hide'); eq(true, box.checked, 'maximisees visibles au depart');
  ok(!/Collapse All|Show All/.test(bb.textContent), 'plus de Collapse All / Show All');
  ok(!sh.el.querySelector('.hidden-note') && !/\d+ hidden/.test(sh.el.textContent), 'aucun indicateur ni compteur "hidden"');
  const total = upCards(sh.el).length; ok(total >= 4, 'cartes presentes : ' + total); eq(total, visibleCards(sh.el).length, 'tout visible par defaut');
  setShow(sh.el, false);
  eq(false, barBox(sh.el).checked, 'case decochee');
  const maxedN = Object.values(EN.partial.upgrades).filter((u) => u.next_cost === null).length; ok(maxedN >= 1, 'scenario : au moins une amelioration maxee');
  eq(total - maxedN, visibleCards(sh.el).length, 'seules les maximisees sont cachees');
  for (const c of upCards(sh.el)) {
    const name = c.querySelector('.label').textContent; const maxed = /\(Lv\. (\d+)\/\1\)/.test(name);
    ok(hiddenUp(c) === maxed, `carte ${name} : cachee ssi niveau max`);
  }
  ok(!/\d+ hidden/.test(sh.el.textContent) && !sh.el.querySelector('.hidden-note'), 'Hide : aucune trace des cachees');
  eq({ hide_maxed: true }, JSON.parse(sh.win.localStorage._m.get('jdm.view.v1')), 'preference enregistree');
  sh.render(EN.partial); eq(total - maxedN, visibleCards(sh.el).length, 'filtre conserve apres re-rendu');
  sh.render(EN.clover_maxed);
  ok(sec(sh.el, 'shop_up_clover').hidden === true, 'groupe clover tout au max : masque'); ok(sec(sh.el, 'shop_up_lucky_clover').hidden === false, 'groupe lucky (non max) visible');
  sh.render(EN.allmax);
  ok(secs(sh.el).filter((d) => /^shop_up_/.test(d.dataset.section)).every((d) => d.hidden), 'tout max : groupes masques');
  eq(0, visibleCards(sh.el).length, 'tout max : aucune carte visible');
  setShow(sh.el, true);
  eq(true, barBox(sh.el).checked, 'case cochee');
  eq(upCards(sh.el).length, visibleCards(sh.el).length, 'Show : tout visible'); eq({ hide_maxed: false }, JSON.parse(sh.win.localStorage._m.get('jdm.view.v1')), 'Show persiste hide_maxed=false');
  setShow(sh.el, false);
  for (const [k, sc] of Object.entries(EN)) {
    sh.render(sc);
    for (const [id, u] of Object.entries(sc.upgrades)) {
      const lbl = new RegExp(u.name.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'));
      const card = upCards(sh.el).find((c) => lbl.test(c.querySelector('.label').textContent) && c.querySelector('.label').textContent.includes(`Lv. ${u.level}/`));
      ok(!!card, `${k}/${id} : carte presente`);
      if (card && u.next_cost !== null) ok(!hiddenUp(card), `${k}/${id} : amelioration achetable jamais cachee`);
      if (card && u.next_cost === null) ok(hiddenUp(card), `${k}/${id} : maxee cachee`);
    }
  }
}

// ---------- preference : persistance et localStorage hostile ----------
{
  let sh = await freshShop(mkStorage({ 'jdm.view.v1': '{"hide_maxed":true}' })); sh.render(EN.partial);
  eq(false, barBox(sh.el).checked, 'preference restauree : case decochee');
  ok(visibleCards(sh.el).length < upCards(sh.el).length, 'preference restauree : maxees cachees des le premier rendu');
  for (const bad of ['', 'x', '[]', 'null', '{"hide_maxed":"yes"}', '{"hide_maxed":1}', '{"hide_maxed":null}']) {
    sh = await freshShop(mkStorage({ 'jdm.view.v1': bad })); sh.render(EN.partial);
    eq(true, barBox(sh.el).checked, `valeur hostile ${bad} => Show par defaut`);
    eq(upCards(sh.el).length, visibleCards(sh.el).length, `valeur hostile ${bad} => tout visible`);
  }
  sh = await freshShop(undefined, true); sh.render(EN.partial);
  eq(true, barBox(sh.el).checked, 'localStorage qui jette => defaut');
  setShow(sh.el, false); eq(false, barBox(sh.el).checked, 'clic fonctionne sans stockage');
}

console.log(`JSv8: ${pass} ok, ${fail} echec(s)`);
process.exit(fail ? 1 : 0);
