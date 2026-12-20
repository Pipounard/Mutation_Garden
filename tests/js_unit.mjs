// Tests JS purs (node) : node tests/js_unit.mjs  — sortie : "FAIL ..." par echec, puis "JS: n ok, m echec(s)"
import { pathToFileURL } from 'node:url';
import { fileURLToPath } from 'node:url';
import path from 'node:path';
import fs from 'node:fs';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
let pass = 0, fail = 0;
const ok = (c, m) => { if (c) pass++; else { fail++; console.log('FAIL ' + m); } };
const eq = (e, a, m) => ok(Object.is(e, a) || JSON.stringify(e) === JSON.stringify(a), `${m} attendu=${JSON.stringify(e)} obtenu=${JSON.stringify(a)}`);

// ---- formatHMS ----
const { formatHMS } = await import(pathToFileURL(path.join(root, 'public/js/ui/format.js')).href);
eq('00:00:00', formatHMS(0), '0');
eq('00:00:01', formatHMS(1), '1');
eq('00:00:01', formatHMS(0.2), '0.2 arrondi au superieur');
eq('00:01:00', formatHMS(59.2), '59.2 => 00:01:00');
eq('00:00:59', formatHMS(59), '59');
eq('00:01:00', formatHMS(60), '60');
eq('00:10:00', formatHMS(600), '600');
eq('01:01:01', formatHMS(3661), '3661');
eq('100:00:00', formatHMS(360000), 'heures non plafonnees');
eq('00:00:00', formatHMS(-5), 'negatif => 0');
eq('00:00:00', formatHMS(-0.0001), 'petit negatif');
for (const bad of [NaN, Infinity, -Infinity, undefined, null, 'abc', {}]) eq('00:00:00', formatHMS(bad), 'non fini ' + String(bad));
eq('00:00:05', formatHMS('5'), 'chaine numerique');
// pas de derive : un compte a rebours decroit de 1 par seconde de temps serveur
for (let t = 0; t <= 200; t += 0.5) {
  const a = formatHMS(200 - t), b = formatHMS(200 - t - 1);
  const sec = (x) => x.split(':').reduce((m, v) => m * 60 + Number(v), 0);
  ok(sec(a) - sec(b) === 1 || sec(b) === 0, 'monotone a ' + t);
}

// ---- collapsible : localStorage hostile ----
// ---- DOM factice : arbre minimal (assez pour rendre le shop pour de vrai) ----
class FakeNode { constructor() { this.parentNode = null; } }
class FakeText extends FakeNode {
  constructor(t) { super(); this.t = String(t); }
  get textContent() { return this.t; }
}
const MIRROR = ['value', 'min', 'max', 'step', 'type'];
class FakeEl extends FakeNode {
  constructor(tag) {
    super(); this.tag = tag; this.children = []; this.attrs = {}; this.dataset = {}; this.listeners = {};
    this.className = ''; this._open = false; this.hidden = false; this.disabled = false; this._text = null; this.style = {};
  }
  _adopt(x) { if (x.parentNode) x.remove(); x.parentNode = this; this.children.push(x); }
  setAttribute(k, v) {
    this.attrs[k] = String(v);
    if (k === 'open') this._open = true;
    if (k === 'hidden') this.hidden = true;
    if (k === 'disabled') this.disabled = true;
    if (k === 'class') this.className = String(v);
    if (MIRROR.includes(k)) this[k] = String(v);
  }
  removeAttribute(k) { delete this.attrs[k]; if (k === 'hidden') this.hidden = false; if (k === 'disabled') this.disabled = false; }
  getAttribute(k) { return k in this.attrs ? this.attrs[k] : null; }
  hasAttribute(k) { return k in this.attrs; }
  addEventListener(t, f) { this.listeners[t] = f; }
  append(...c) { for (const x of c) this._adopt(typeof x === 'string' ? new FakeText(x) : x); }
  appendChild(x) { this._adopt(x); return x; }
  insertBefore(n, ref) {
    if (n.parentNode) n.remove();
    n.parentNode = this;
    const i = ref ? this.children.indexOf(ref) : -1;
    if (i < 0) this.children.push(n); else this.children.splice(i, 0, n);
    return n;
  }
  remove() { const p = this.parentNode; if (p) { p.children.splice(p.children.indexOf(this), 1); this.parentNode = null; } }
  replaceChildren(...c) { for (const x of this.children) x.parentNode = null; this.children = []; this._text = null; this.append(...c); }
  get childNodes() { return this.children; }
  get firstChild() { return this.children[0] ?? null; }
  get nextSibling() { const p = this.parentNode; if (!p) return null; return p.children[p.children.indexOf(this) + 1] ?? null; }
  get open() { return this._open; }
  set open(v) { this._open = v; }
  get textContent() { return (this._text ?? '') + this.children.map((c) => c.textContent).join(''); }
  set textContent(v) { for (const x of this.children) x.parentNode = null; this.children = []; this._text = String(v); }
  get classList() {
    const self = this;
    const list = () => self.className.split(/\s+/).filter(Boolean);
    return {
      add: (c) => { if (!list().includes(c)) self.className = [...list(), c].join(' '); },
      remove: (c) => { self.className = list().filter((x) => x !== c).join(' '); },
      contains: (c) => list().includes(c),
      toggle: (c, f) => { const has = list().includes(c); const want = f === undefined ? !has : !!f; if (want && !has) self.className = [...list(), c].join(' '); else if (!want && has) self.className = list().filter((x) => x !== c).join(' '); return want; },
    };
  }
  matches(sel) {
    if (sel.startsWith('.')) return this.className.split(/\s+/).includes(sel.slice(1));
    return this.tag === sel;
  }
  querySelectorAll(sel) {
    const out = [];
    const walk = (n) => { for (const c of n.children) if (c instanceof FakeEl) { if (c.matches(sel)) out.push(c); walk(c); } };
    walk(this);
    return out;
  }
  querySelector(sel) { return this.querySelectorAll(sel)[0] ?? null; }
}
globalThis.Node = FakeNode;
globalThis.document = { createElement: (t) => new FakeEl(t), createTextNode: (t) => new FakeText(t) };
const { collapsible } = await import(pathToFileURL(path.join(root, 'public/js/ui/collapse.js')).href);

function withStorage(impl, fn) {
  Object.defineProperty(globalThis, 'window', { value: impl, configurable: true, writable: true });
  try { fn(); } finally { delete globalThis.window; }
}
const store = (init) => { const m = new Map(Object.entries(init)); return { localStorage: { getItem: (k) => m.has(k) ? m.get(k) : null, setItem: (k, v) => { m.set(k, String(v)); }, _m: m } }; };

let threw = false;
try {
  // le GETTER window.localStorage lui-meme leve (cookies bloques)
  withStorage({ get localStorage() { throw new DOMException('denied', 'SecurityError'); } }, () => {
    const c = collapsible('shop_sell', 'Vendre');
    ok(c.el.open === true, 'getter qui leve => ouvert par defaut');
    c.el.listeners.toggle && c.el.listeners.toggle(); // ecriture : ne doit pas lever non plus
  });
  // getItem leve / setItem leve (quota)
  withStorage({ localStorage: { getItem() { throw new Error('x'); }, setItem() { throw new Error('quota'); } } }, () => {
    const c = collapsible('a', 'A'); ok(c.el.open === true, 'getItem leve => ouvert');
    c.el.open = false; c.el.listeners.toggle();
  });
  // window.localStorage undefined
  withStorage({}, () => { const c = collapsible('a', 'A'); ok(c.el.open === true, 'localStorage absent'); c.el.listeners.toggle(); });
  // JSON invalide / types inattendus
  for (const raw of ['{bad json', 'null', '[1,2]', '5', '"x"', 'true', '{"a":"x","b":1,"c":null}', '']) {
    withStorage(store({ 'jdm.collapse.v1': raw }), () => { const c = collapsible('a', 'A'); ok(c.el.open === true, 'valeur hostile ignoree : ' + raw); });
  }
  // valeurs valides respectees + ecriture
  const s = store({ 'jdm.collapse.v1': '{"a":false,"b":true,"c":"x"}' });
  withStorage(s, () => {
    ok(collapsible('a', 'A').el.open === false, 'a ferme restaure');
    ok(collapsible('b', 'B').el.open === true, 'b ouvert');
    ok(collapsible('c', 'C').el.open === true, 'c non booleen => defaut ouvert');
    const d = collapsible('d', 'D'); d.el.open = false; d.el.listeners.toggle();
    const saved = JSON.parse(s.localStorage._m.get('jdm.collapse.v1'));
    eq(false, saved.d, 'ecriture de d'); eq(false, saved.a, 'a conserve'); ok(!('c' in saved), 'valeur invalide non reecrite');
  });
} catch (e) { threw = true; fail++; console.log('FAIL collapse leve : ' + e.message); }
ok(!threw, 'collapse ne doit jamais lever');

// ---- sources : garde-fous statiques ----
const src = (f) => fs.readFileSync(path.join(root, f), 'utf8');
const col = src('public/js/ui/collapse.js');
ok(!/localStorage/.test(col.replace(/try\s*\{[\s\S]*?\}\s*catch/g, '')), 'tout acces a localStorage est dans un try/catch');
for (const f of ['public/js/ui/garden.js', 'public/js/ui/shop.js', 'public/js/main.js', 'public/js/store.js']) {
  ok(!/localStorage/.test(src(f)), f + ' n accede pas directement a localStorage');
}
const gar = src('public/js/ui/garden.js');
ok(!/if \(dragging\) return;\s*\n\s*const size/.test(gar), 'renderGarden ne retourne plus tot pendant un drag');
ok(/dragend/.test(gar) && /visibilitychange/.test(gar), 'dragging rearmable (dragend, visibilitychange)');
const shop = src('public/js/ui/shop.js');
ok(/type: 'range'/.test(shop) && /min: '1'/.test(shop), 'slider min=1');
ok(/Math\.min\(stock, 1000\)/.test(shop), 'slider max = min(stock,1000)');

// ---- v5 : formatEffect / sellGain ----
const { formatEffect, sellGain } = await import(pathToFileURL(path.join(root, 'public/js/ui/format.js')).href);
eq('00:01:00', formatEffect('seconds', 60), 'seconds'); eq('00:00:54', formatEffect('seconds', 54), 'seconds 54');
eq('+10%', formatEffect('bonus_pct', 10), 'bonus_pct'); eq('+0%', formatEffect('bonus_pct', 0), 'bonus 0');
eq('5%', formatEffect('bp', 500), 'bp 500'); eq('6%', formatEffect('bp', 600), 'bp 600'); eq('5.25%', formatEffect('bp', 525), 'bp 2 decimales');
eq('5.5%', formatEffect('bp', 550), 'bp sans zero inutile'); eq('10%', formatEffect('bp', 1000), 'bp 1000'); eq('0.01%', formatEffect('bp', 1), 'bp 1');
eq('80%', formatEffect('pct', 80), 'pct'); eq('100%', formatEffect('pct', 100), 'pct 100');
eq(6, sellGain(5, 1, 10), 'sellGain 5.5 -> 6'); eq(17, sellGain(5, 3, 10), 'sellGain lot 16.5 -> 17'); eq(15, sellGain(5, 3, 0), 'sans bonus');
eq(8, sellGain(5, 1, 50), '7.5 -> 8'); eq(750, sellGain(5, 100, 50), 'lot'); eq(0, sellGain(0, 5, 50), 'prix 0');
const mainSrc = src('public/js/main.js');
ok(/\$\('toast'\)|getElementById\('toast'\)/.test(mainSrc) || /toast/.test(mainSrc), 'toast present');
ok(!/innerHTML/.test(mainSrc), 'toast sans innerHTML');
ok(/textContent/.test(mainSrc.slice(mainSrc.indexOf('function toast'), mainSrc.indexOf('function toast') + 300)), 'toast via textContent');
ok(/buy_seed/.test(src('public/js/main.js')) && /buySeed/.test(src('public/js/ui/shop.js')), 'v8 : achat de graines cote JS (main.js -> buy_seed, shop.js -> buySeed)');
ok(!/buy_seed|buySeed/.test(src('public/js/ui/garden.js')), 'le jardin n achete pas de graines');
ok(!/seed_chance|[Ss]eed chance|Chance de graine/.test(src('public/js/ui/garden.js') + src('public/js/i18n/en.js').replace(/lucky_seed/g, '') ), 'v8 : plus de chance de graine dans garden.js / dictionnaire EN');

// ---- v6 : rendu REEL du shop a partir des vrais states du serveur (StateView + vrai catalogue) ----
import { execFileSync } from 'node:child_process';
const FR_WORDS = /\b(vendre|ameliorer|amelioration|ameliorations|graine|graines|recolter|recolte|enlever|fanee|fane|jardin|trefle|piece|plante|plantes|niveau|niv|quantite|erreur|boutique|aucune|requete|inventaire|assez|cette|vide|mure|decouverte|argent|rechargez|jeton|methode|invalide|vous|encore|chance de|pas assez)\b/i;
const frenchHits = (t) => {
  const hits = [];
  if (/[À-ÖØ-öø-ÿŒœ]/.test(t)) hits.push('accent');
  const plain = t.normalize('NFD').replace(/[\u0300-\u036f]/g, '');
  const m = plain.match(FR_WORDS);
  if (m) hits.push(m[0]);
  return hits;
};
const dumpFile = path.join(root, 'tests', 'dump_state.php');
let scen = null;
try {
  scen = JSON.parse(execFileSync(process.env.QA_PHP || 'php', [dumpFile], { encoding: 'utf8', maxBuffer: 1 << 24 }));
} catch (e) { fail++; console.log('FAIL dump_state.php illisible : ' + String(e.message).slice(0, 200)); }

if (scen) {
  let inst = 0;
  const fresh = async () => {
    const m = await import(pathToFileURL(path.join(root, 'public/js/ui/shop.js')).href + '?i=' + (++inst));
    const rootEl = document.createElement('div');
    return { render: (s) => m.renderShop(rootEl, s, { sell() {}, buyUpgrade() {} }), rootEl };
  };
  const cards = (r) => r.querySelectorAll('.upgrade');
  const sections = (r) => r.querySelectorAll('details').map((d) => d.dataset.section);
  const upGroups = (r) => sections(r).filter((x) => /^shop_up_/.test(x)).sort();
  const isHidden = (el) => { for (let n = el; n; n = n.parentNode) if (n.hidden === true || (n.attrs && 'hidden' in n.attrs)) return true; return false; };
  const hintVisible = (r) => {
    const all = []; const walk = (n) => { for (const c of n.children ?? []) { all.push(c); walk(c); } }; walk(r);
    const hint = all.filter((n) => n.children && /More upgrades will unlock/.test(n.textContent) && !n.children.some((c) => c.children && /More upgrades will unlock/.test(c.textContent)));
    return hint.length > 0 && hint.some((n) => !isHidden(n));
  };
  const attrText = (r) => { let o = ''; const walk = (n) => { for (const [k, v] of Object.entries(n.attrs ?? {})) if (/aria|title|label|placeholder/.test(k)) o += ' ' + v; for (const c of n.children ?? []) walk(c); }; walk(r); return o; };
  const LUCKY = /Four-Leaf|Seed Chance|Mutation Chance/;

  // Scenario central : trefle a 4 feuilles NON decouvert
  {
    const sh = await fresh(); sh.render(scen.fresh);
    const txt = sh.rootEl.textContent;
    eq(['shop_up_clover'], upGroups(sh.rootEl), 'fresh : seul le groupe du trefle');
    eq(1, cards(sh.rootEl).length, 'fresh : une seule carte (Clover Fertilizer)');
    ok(/Clover Fertilizer/.test(txt), 'fresh : Clover Fertilizer affichee');
    ok(!LUCKY.test(txt) && !/Clover Price/.test(txt), 'fresh : aucune amelioration verrouillee dans le DOM : ' + txt.slice(0, 200));
    ok(!/lucky/i.test(txt), 'fresh : aucune trace de lucky dans le texte');
    ok(hintVisible(sh.rootEl), 'fresh : indice "More upgrades will unlock" visible');
    eq([], frenchHits(txt + attrText(sh.rootEl)), 'fresh : aucun francais dans le shop rendu');
    // frontiere clover_speed 1 -> 2
    sh.render(scen.speed1);
    eq(1, cards(sh.rootEl).length, 'speed1 : clover_price toujours masquee'); ok(!/Clover Price/.test(sh.rootEl.textContent), 'speed1 : pas de Clover Price');
    sh.render(scen.speed2);
    eq(2, cards(sh.rootEl).length, 'speed2 : clover_price apparait en place'); ok(/Clover Price/.test(sh.rootEl.textContent), 'speed2 : Clover Price');
    sh.render(scen.speed1);
    eq(1, cards(sh.rootEl).length, 'speed2 -> speed1 : carte clover_price retiree du groupe survivant');
    ok(!/Clover Price/.test(sh.rootEl.textContent), 'speed2 -> speed1 : plus de Clover Price');
    sh.render(scen.speed2);
    // decouverte en cours de partie : le groupe lucky apparait, puis (retour arriere artificiel) disparait
    sh.render(scen.lucky);
    eq(['shop_up__garden', 'shop_up_clover', 'shop_up_lucky_clover'], upGroups(sh.rootEl), 'lucky : groupes (dont Terreau durable)');
    eq(6, cards(sh.rootEl).length, 'lucky : clover_speed + lucky_speed/seed/mutation + vente de graines + terreau');
    ok(!/Four-Leaf Clover Price/.test(sh.rootEl.textContent), 'lucky : lucky_price encore masquee (lucky_speed 0)');
    ok(hintVisible(sh.rootEl), 'lucky : indice encore visible (2 verrouillees)');
    sh.render(scen.fresh);
    eq(['shop_up_clover'], upGroups(sh.rootEl), 'retour fresh : groupe lucky retire du DOM');
    eq(1, cards(sh.rootEl).length, 'retour fresh : cartes lucky retirees');
    ok(!LUCKY.test(sh.rootEl.textContent), 'retour fresh : plus de texte lucky');
  }
  // lucky_price : frontiere lucky_speed 1 -> 2
  {
    const sh = await fresh();
    sh.render(scen.lucky_speed1);
    ok(!/Four-Leaf Clover Price/.test(sh.rootEl.textContent), 'lucky_speed 1 : lucky_price masquee');
    eq(6, cards(sh.rootEl).length, 'lucky_speed 1 : 6 cartes');
    sh.render(scen.lucky_speed2);
    ok(/Four-Leaf Clover Price/.test(sh.rootEl.textContent), 'lucky_speed 2 : lucky_price visible');
    eq(7, cards(sh.rootEl).length, 'lucky_speed 2 : 7 cartes (clover_price encore verrouillee)');
    ok(hintVisible(sh.rootEl), 'lucky_speed 2 : indice visible');
    sh.render(scen.full);
    eq(8, cards(sh.rootEl).length, 'full : 8 cartes');
    ok(hintVisible(sh.rootEl), 'full : indice visible (ameliorations v9 verrouillees jusqu au tournesol)');
    eq([], frenchHits(sh.rootEl.textContent + attrText(sh.rootEl)), 'full : aucun francais');
    // textes de cartes : effet "a -> b", niveau anglais
    ok(/Lv\. \d\/\d/.test(sh.rootEl.textContent), 'niveau "Lv. n/max"');
    ok(/ -> /.test(sh.rootEl.textContent), 'effet current -> next');
  }
  // partie v5 migree : amelioration achetee visible meme sans prerequis et sans decouverte (B1)
  {
    const sh = await fresh(); sh.render(scen.migrated);
    const txt = sh.rootEl.textContent;
    ok(/Clover Price/.test(txt), 'migree : clover_price (niv 3, clover_speed 0) visible');
    ok(/Four-Leaf Clover Price/.test(txt), 'migree : lucky_price (niv 2) visible meme si le trefle a 4 feuilles n est pas decouvert');
    ok(/Lv\. 2\//.test(txt) && /Lv\. 3\//.test(txt), 'migree : niveaux conserves affiches');
    ok(!/Mutation Chance|Seed Chance/.test(txt), 'migree : les autres lucky (niveau 0, verrouillees) restent masquees');
  }
  // les modules rendus ne contiennent plus de francais (source JS, hors commentaires)
  for (const f of ['public/js/ui/shop.js', 'public/js/ui/garden.js', 'public/js/ui/header.js', 'public/js/ui/menu.js', 'public/js/ui/format.js', 'public/js/main.js', 'public/js/api.js', 'public/js/store.js', 'public/js/ui/collapse.js', 'public/js/ui/i18n.js']) {
    const code = src(f).replace(/\/\*[\s\S]*?\*\//g, '').replace(/(^|[^:'"`\\])\/\/[^\n]*/g, '$1');
    const lits = [...code.matchAll(/'((?:[^'\\\n]|\\.)*)'|"((?:[^"\\\n]|\\.)*)"|`((?:[^`\\]|\\.)*)`/g)].map((m) => m[1] ?? m[2] ?? m[3]);
    eq([], lits.flatMap((l) => frenchHits(l).map((x) => x + ' dans ' + JSON.stringify(l))), f + ' : chaines sans francais');
  }
}
// i18n : texte joueur centralise
const i18n = await import(pathToFileURL(path.join(root, 'public/js/ui/i18n.js')).href);
const T = i18n.T;
eq('Garden', T.garden, 'T.garden'); eq('Sell', T.sell, 'T.sell'); eq('Upgrades', T.upgrades, 'T.upgrades'); eq('Seeds', T.seeds, 'T.seeds');
eq('Withers in 00:01:00', T.withersIn('00:01:00'), 'T.withersIn'); eq('Withered', T.withered, 'T.withered');
eq('+1 seed', T.seedGained, 'toast'); eq('No seed', T.noSeed, 'toast sans graine');
eq('More upgrades will unlock as you progress.', T.moreUpgrades, 'indice');
eq('Session expired. Reload the page.', T.sessionExpired, '403'); eq('Network error. Please try again.', T.networkError, 'reseau'); eq('Unexpected server response.', T.badResponse, 'reponse invalide');
ok(Object.isFrozen(T), 'T gele');

console.log(`JS: ${pass} ok, ${fail} echec(s)`);
process.exit(fail ? 1 : 0);
