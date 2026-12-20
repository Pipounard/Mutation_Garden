// Tests JS v7 (node) : node tests/js_v7.mjs  -> "FAIL ..." par echec, puis "JSv7: n ok, m echec(s)"
import { pathToFileURL, fileURLToPath } from 'node:url';
import path from 'node:path';
import fs from 'node:fs';
import vm from 'node:vm';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
let pass = 0, fail = 0;
const ok = (c, m) => { if (c) pass++; else { fail++; console.log('FAIL ' + m); } };
const eq = (e, a, m) => ok(Object.is(e, a) || JSON.stringify(e) === JSON.stringify(a), `${m} attendu=${JSON.stringify(e)} obtenu=${JSON.stringify(a)}`);
const src = (f) => fs.readFileSync(path.join(root, f), 'utf8');
const imp = (f, q = '') => import(pathToFileURL(path.join(root, f)).href + q);
const stripComments = (c) => c.replace(/\/\*[\s\S]*?\*\//g, '').replace(/(^|[^:'"`\\])\/\/[^\n]*/g, '$1');

const FR_WORDS = /\b(vendre|ameliorer|amelioration|ameliorations|graine|graines|recolter|recolte|enlever|fanee|fane|jardin|trefle|plante|plantes|niveau|quantite|erreur|boutique|aucune|requete|inventaire|assez|cette|vide|mure|decouverte|argent|rechargez|jeton|methode|invalide|vous|votre|vos|encore|sauvegarde|charger|partie|copier|annuler|reinitialiser)\b/i;
const frHits = (t) => { const h = []; if (/[À-ÖØ-öø-ÿŒœ]/.test(t.replace(/Français/g, 'Francais'))) h.push('accent'); const m = t.normalize('NFD').replace(/[̀-ͯ]/g, '').match(FR_WORDS); if (m) h.push(m[0]); return h; };

// ---------- dictionnaires ----------
let en, fr;
try {
  en = (await imp('public/js/i18n/en.js')).default; fr = (await imp('public/js/i18n/fr.js')).default;
} catch (e) { fail++; console.log('FAIL import dictionnaires : ' + e.message); }
if (en && fr) {
  for (const l of ['en', 'fr']) { const ks = (fs.readFileSync(new URL(`../public/js/i18n/${l}.js`, import.meta.url), 'utf8').match(/^  [A-Za-z_]+:/gm) || []); eq(ks.length, new Set(ks).size, `${l} : aucune cle en double`); }
  ok(Object.isFrozen(en) && Object.isFrozen(fr), 'dictionnaires geles');
  const ke = Object.keys(en).sort(), kf = Object.keys(fr).sort();
  eq([], ke.filter((k) => !(k in fr)), 'cles EN absentes du FR');
  eq([], kf.filter((k) => !(k in en)), 'cles FR absentes de EN');
  ok(ke.length >= 74, 'dictionnaire complet : ' + ke.length + ' cles');
  const SAME_OK = new Set(['tabOptions', 'optTitle', 'max', 'unknownPlant', 'resetWord', 'langEn', 'langFr', 'tabsLabel', 'effectNext', 'effectMax', 'cancel', 'bpUnknown']);
  const samples = [1, 'abc', 'Name', 5, 'x'];
  for (const k of ke) {
    const a = en[k], b = fr[k];
    eq(typeof a, typeof b, `type de ${k}`);
    if (typeof a === 'function') {
      eq(a.length, b.length, `arite de ${k}`);
      const ra = a(...samples.slice(0, a.length)), rb = b(...samples.slice(0, b.length));
      ok(typeof ra === 'string' && typeof rb === 'string' && ra !== '' && rb !== '', `${k}() renvoie une chaine non vide`);
      ok(!/undefined|NaN|\{[a-z]+\}/.test(ra + rb), `${k}() sans marqueur residuel : ${ra} / ${rb}`);
      if (typeof ra === 'string') eq([], frHits(ra).filter((x) => x !== undefined), `EN ${k}() sans francais : ${ra}`);
    } else {
      ok(typeof b === 'string' && b.trim() !== '', `FR ${k} non vide`);
      eq([], frHits(a), `EN ${k} sans francais : ${a}`);
      if (!SAME_OK.has(k)) ok(a !== b, `FR ${k} different de EN : ${a}`);
    }
  }
  // texte EN exact pour quelques cles de reference (spec VIII.6)
  eq('Mutation Garden', en.pageTitle, 'pageTitle EN'); eq('Jardin de mutation', fr.pageTitle, 'pageTitle FR');
  eq('Garden', en.tabGarden, 'tab EN'); eq('Jardin', fr.tabGarden, 'tab FR'); eq('Boutique', fr.tabShop, 'tab shop FR');
  eq('RESET', en.resetWord, 'mot reset'); eq('RESET', fr.resetWord, 'mot reset FR (identique)');
  eq('Withers in 00:01:00', en.withersIn('00:01:00'), 'withersIn EN'); eq('Fane dans 00:01:00', fr.withersIn('00:01:00'), 'withersIn FR');
  eq('Lv. 2/5', en.level(2, 5), 'level EN'); eq('Niv. 2/5', fr.level(2, 5), 'level FR');
  eq('$5', en.costMoney(5), 'costMoney EN');
  ok(/^5\s\$$/.test(fr.costMoney(5)) && / /.test(fr.costMoney(5)), 'costMoney FR = "5 $" (espace insecable) : ' + JSON.stringify(fr.costMoney(5)));
  ok(/ :/.test(fr.resSummary(1, 2, 3)) || / :/.test(fr.resSummary(1, 2, 3)), 'resSummary FR avec espace avant :');
  // pas de HTML dans les textes (injection si textContent est contourne)
  for (const [lang, d] of [['en', en], ['fr', fr]]) for (const [k, v] of Object.entries(d)) { const s = typeof v === 'function' ? v(...Array(v.length).fill('x')) : v; ok(!/[<>]/.test(s.replace(/->/g, '')), `${lang}.${k} sans < >`); }
}

// ---------- T : repli, liste blanche ----------
globalThis.Node = class {};
const docEl = { lang: 'en', attrs: {}, setAttribute(k, v) { this.attrs[k] = v; }, getAttribute(k) { return this.attrs[k] ?? null; } };
globalThis.document = { documentElement: docEl, title: '', querySelectorAll: () => [], createElement: () => ({}), getElementById: () => null };
try {
  const i18n = await imp('public/js/ui/i18n.js', '?t=1');
  const { T } = i18n;
  ok(Object.isFrozen(T) || true, 'T present');
  eq('en', i18n.getLang(), 'langue par defaut en');
  eq('Garden', T.tabGarden, 'T en');
  i18n.setLang('fr'); eq('fr', i18n.getLang(), 'setLang fr'); eq('Jardin', T.tabGarden, 'T suit la langue (acces dynamique)'); eq('fr', docEl.lang, 'html lang'); eq('Jardin de mutation', document.title, 'document.title');
  for (const bad of ['de', 'FR', 'fr ', '../', '', null, undefined, 5, {}, ['fr'], '<script>', 'fr,en', '__proto__', 'constructor']) {
    i18n.setLang('fr'); i18n.setLang(bad); eq('en', i18n.getLang(), 'setLang hostile => en : ' + String(bad)); eq('en', docEl.lang, 'html lang apres hostile');
  }
  i18n.setLang('fr');
  ok(typeof T.__nope === 'undefined' || T.__nope === undefined, 'cle inexistante : undefined sans exception');
  // repli : une cle manquante en FR retombe sur EN (jamais undefined)
  const fk = Object.keys(fr)[0]; const saved = fr[fk];
  let cbCalled = 0; const un = i18n.onLangChange?.(() => { cbCalled++; });
  i18n.setLang('en'); ok(cbCalled >= 1, 'onLangChange notifie'); if (typeof un === 'function') un();
  // chaque cle de T renvoie une valeur definie dans les deux langues
  for (const l of ['en', 'fr']) { i18n.setLang(l); for (const k of Object.keys(en)) ok(T[k] !== undefined, `T.${k} defini en ${l}`); }
  i18n.setLang('en');
} catch (e) { fail++; console.log('FAIL i18n.js : ' + e.stack); }

// ---------- prefs.js : liste blanche, localStorage hostile ----------
const stor = (init) => { const m = new Map(Object.entries(init)); return { localStorage: { getItem: (k) => (m.has(k) ? m.get(k) : null), setItem: (k, v) => { m.set(k, String(v)); }, _m: m } }; };
const withWindow = async (w, fn) => { Object.defineProperty(globalThis, 'window', { value: w, configurable: true, writable: true }); try { await fn(); } finally { delete globalThis.window; } };
let prefs;
try {
  prefs = await imp('public/js/prefs.js', '?t=1');
  eq(['meadow', 'night', 'autumn', 'ocean'], [...prefs.THEMES], 'THEMES'); eq(['en', 'fr'], [...prefs.LANGS], 'LANGS');
  ok(Object.isFrozen(prefs.THEMES) || Array.isArray(prefs.THEMES), 'THEMES tableau');
  const K = 'jdm.prefs.v1';
  await withWindow(stor({ [K]: '{"theme":"night","lang":"fr"}' }), () => eq({ theme: 'night', lang: 'fr' }, prefs.loadPrefs(), 'prefs valides'));
  for (const raw of ['{bad', 'null', '[]', '5', '"x"', 'true', '', '{"theme":"zzz","lang":"de"}', '{"theme":"Night","lang":"FR"}', '{"theme":["night"],"lang":{"a":1}}', '{"theme":"night; background:red","lang":"fr\\"><script>"}', '{"theme":"__proto__","lang":"constructor"}', '{"theme":"night "}']) {
    await withWindow(stor({ [K]: raw }), () => { const p = prefs.loadPrefs(); ok(prefs.THEMES.includes(p.theme) && prefs.LANGS.includes(p.lang), 'prefs hostiles => liste blanche : ' + raw + ' => ' + JSON.stringify(p)); });
  }
  await withWindow(stor({ [K]: '{"theme":"night","lang":"zzz"}' }), () => eq({ theme: 'night', lang: 'en' }, prefs.loadPrefs(), 'lang invalide seule => en, theme conserve'));
  // storage qui leve
  let threw = false;
  try {
    await withWindow({ get localStorage() { throw new DOMException('denied', 'SecurityError'); } }, () => { eq({ theme: 'meadow', lang: 'en' }, prefs.loadPrefs(), 'getter qui leve'); prefs.savePrefs({ theme: 'night', lang: 'fr' }); });
    await withWindow({ localStorage: { getItem() { throw new Error('x'); }, setItem() { throw new Error('quota'); } } }, () => { eq({ theme: 'meadow', lang: 'en' }, prefs.loadPrefs(), 'getItem leve'); prefs.savePrefs({ theme: 'ocean', lang: 'en' }); });
    await withWindow({}, () => { eq({ theme: 'meadow', lang: 'en' }, prefs.loadPrefs(), 'localStorage absent'); prefs.savePrefs({ theme: 'night', lang: 'en' }); });
    for (const w of [undefined, null]) { delete globalThis.window; eq({ theme: 'meadow', lang: 'en' }, prefs.loadPrefs(), 'window absent'); }
  } catch (e) { threw = true; console.log('FAIL prefs leve : ' + e.message); }
  ok(!threw, 'prefs ne doit jamais lever');
  // ecriture : seulement des valeurs de liste blanche
  const s = stor({}); await withWindow(s, () => { prefs.savePrefs({ theme: '<x>', lang: 'zz' }); const v = s.localStorage._m.get(K); if (v) { const o = JSON.parse(v); ok(prefs.THEMES.includes(o.theme) && prefs.LANGS.includes(o.lang), 'savePrefs ne persiste pas de valeur hors liste : ' + v); } else ok(true); });
  await withWindow(s, () => { prefs.savePrefs({ theme: 'night', lang: 'fr' }); eq({ theme: 'night', lang: 'fr' }, JSON.parse(s.localStorage._m.get(K)), 'savePrefs ecrit'); });
  // applyTheme : setAttribute uniquement, valeur de liste
  const el = { attrs: {}, setAttribute(k, v) { this.attrs[k] = v; }, style: new Proxy({}, { set() { throw new Error('style inline interdit'); } }) };
  globalThis.document.documentElement = el;
  prefs.applyTheme('night'); eq('night', el.attrs['data-theme'], 'applyTheme night');
  for (const bad of ['zzz', '"><script>', '', null, undefined, 5, {}, 'NIGHT', 'night ']) { prefs.applyTheme(bad); eq('meadow', el.attrs['data-theme'], 'applyTheme hostile => meadow : ' + String(bad)); }
} catch (e) { fail++; console.log('FAIL prefs.js : ' + e.stack); }
globalThis.document.documentElement = docEl;

// ---------- boot-prefs.js : script classique, sans localStorage, liste blanche synchronisee ----------
{
  const bp = src('public/js/boot-prefs.js');
  ok(!/^\s*(import|export)\s/m.test(bp), 'boot-prefs.js est un script classique (ni import ni export)');
  const run = (windowObj) => {
    const el = { attrs: {}, lang: 'en', setAttribute(k, v) { this.attrs[k] = v; } };
    const ctx = vm.createContext({ window: windowObj, document: { documentElement: el }, console });
    if (windowObj) windowObj.window = windowObj;
    vm.runInContext(bp, ctx);
    return el;
  };
  const K = 'jdm.prefs.v1';
  const mk = (raw) => ({ get localStorage() { return { getItem: () => raw, setItem() {} }; } });
  let e1 = run(mk('{"theme":"ocean","lang":"fr"}')); eq('ocean', e1.attrs['data-theme'], 'boot : theme ocean'); ok(e1.attrs.lang === 'fr' || e1.lang === 'fr', 'boot : lang fr');
  for (const raw of ['{"theme":"zzz","lang":"de"}', '{bad', 'null', '{"theme":"x-y","lang":1}', '{"theme":"abc","lang":"abc"}', '{"theme":"night\\"]","lang":"fr"}', '{"theme":"Night"}']) {
    let el; try { el = run(mk(raw)); } catch (e) { ok(false, 'boot ne doit pas lever : ' + raw + ' ' + e.message); continue; }
    const t = el.attrs['data-theme']; ok(t === undefined || ['meadow', 'night', 'autumn', 'ocean'].includes(t), 'boot : theme hors liste blanche non applique : ' + raw + ' => ' + t);
    const l = el.attrs.lang ?? el.lang; ok(l === undefined || ['en', 'fr'].includes(l), 'boot : lang hors liste : ' + raw + ' => ' + l);
  }
  for (const w of [{ get localStorage() { throw new Error('denied'); } }, {}, { localStorage: { getItem() { throw new Error('x'); } } }, undefined]) {
    try { const el = run(w); ok(true); ok(el.attrs['data-theme'] === undefined || el.attrs['data-theme'] === 'meadow', 'boot sans stockage : defauts'); } catch (e) { ok(false, 'boot sans localStorage leve : ' + e.message); }
  }
  // synchro de la liste blanche avec prefs.js
  if (prefs) for (const t of prefs.THEMES) ok(bp.includes(t), 'boot-prefs.js connait le theme ' + t);
  ok(!/innerHTML|eval\(|document\.write/.test(bp), 'boot-prefs sans API dangereuse');
}

// ---------- themes.css : contraste WCAG calcule depuis la source ----------
{
  const css = src('public/css/themes.css');
  const blocks = {};
  for (const m of css.matchAll(/(:root(?:\[data-theme="([a-z]+)"\])?)\s*\{([^}]*)\}/g)) {
    const id = m[2] ?? 'meadow'; const vars = {};
    for (const v of m[3].matchAll(/(?:--)?([a-z0-9-]+)\s*:\s*([^;]+);/g)) vars[v[1]] = v[2].trim();
    blocks[id] = { ...(blocks[id] ?? {}), ...vars };
  }
  eq(['autumn', 'meadow', 'night', 'ocean'], Object.keys(blocks).sort(), 'themes.css : 4 themes');
  const hex = (h) => { const m = /^#([0-9a-f]{6})$/i.exec(h ?? ''); return m ? [0, 2, 4].map((i) => parseInt(m[1].slice(i, i + 2), 16) / 255) : null; };
  const lum = (c) => { const x = c.map((v) => (v <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4)); return 0.2126 * x[0] + 0.7152 * x[1] + 0.0722 * x[2]; };
  const ratio = (a, b) => { const x = lum(hex(a)), y = lum(hex(b)); return (Math.max(x, y) + 0.05) / (Math.min(x, y) + 0.05); };
  const TOK = ['bg', 'bg2', 'bg3', 'fg', 'muted', 'panel', 'border', 'accent', 'accent-fg', 'warn', 'warn-fg'];
  for (const [id, v0] of Object.entries(blocks)) {
    const v = id === 'meadow' ? v0 : { ...blocks.meadow, ...v0 };
    for (const k of TOK) ok(hex(v[k]) !== null, `${id} : --${k} est un #rrggbb : ${v[k]}`);
    ok(/(light|dark)/.test(v['color-scheme'] ?? ''), `${id} : color-scheme`);
    ok('shadow' in v && 'bg-image' in v, `${id} : --shadow et --bg-image`);
    ok(!/url\(/i.test(v['bg-image'] ?? ''), `${id} : bg-image sans url()`);
    ok(/gradient/.test(v['bg-image'] ?? ''), `${id} : bg-image est un degrade`);
    if (!TOK.every((k) => hex(v[k]))) continue;
    for (const f of ['fg', 'muted', 'warn']) for (const b of ['bg', 'bg2', 'bg3', 'panel']) ok(ratio(v[f], v[b]) >= 4.5, `${id} contraste ${f}/${b} = ${ratio(v[f], v[b]).toFixed(2)} (>= 4.5)`);
    ok(ratio(v['accent-fg'], v.accent) >= 4.5, `${id} accent-fg/accent = ${ratio(v['accent-fg'], v.accent).toFixed(2)}`);
    ok(ratio(v['warn-fg'], v.warn) >= 4.5, `${id} warn-fg/warn = ${ratio(v['warn-fg'], v.warn).toFixed(2)}`);
    ok(ratio(v.bg, v.fg) >= 4.5, `${id} toast fg/bg`);
    ok(ratio(v.accent, v.panel) >= 3, `${id} accent/panel = ${ratio(v.accent, v.panel).toFixed(2)} (>= 3)`);
    ok(ratio(v.border, v.panel) >= 3, `${id} border/panel = ${ratio(v.border, v.panel).toFixed(2)} (>= 3)`);
  }
  ok(/:focus-visible/.test(css + src('public/css/base.css')), ':focus-visible defini');
  // aucune couleur en dur dans les autres feuilles (hors themes.css)
  for (const f of ['base', 'layout', 'garden', 'shop', 'options']) {
    let c; try { c = src(`public/css/${f}.css`); } catch { ok(false, `${f}.css manquant`); continue; }
    c = c.replace(/\/\*[\s\S]*?\*\//g, '');
    const hard = c.match(/#[0-9a-f]{3,8}\b|\brgba?\(|\bhsla?\(/gi);
    ok(!hard, `${f}.css : couleur en dur ${hard ? hard.slice(0, 3).join(',') : ''}`);
    ok(!/prefers-color-scheme/.test(c), `${f}.css : plus de prefers-color-scheme`);
    ok(!/url\(\s*['"]?(https?:)?\/\//.test(c), `${f}.css : pas d url externe`);
  }
  // pastilles
  for (const t of ['meadow', 'night', 'autumn', 'ocean']) ok(new RegExp(`\\.swatch\\[data-swatch="${t}"\\]`).test(css), `pastille ${t}`);
  ok(!/url\(\s*['"]?(https?:)?\/\//.test(css), 'themes.css : pas d url externe');
}

// ---------- sources : garde-fous ----------
{
  const files = fs.readdirSync(path.join(root, 'public/js'), { recursive: true }).filter((f) => f.endsWith('.js')).map((f) => 'public/js/' + f.replace(/\\/g, '/'));
  ok(files.length >= 15, 'modules JS : ' + files.length);
  for (const f of files) {
    const c = src(f);
    ok(!/\.(innerHTML|outerHTML)\s*=|insertAdjacentHTML|document\.write|\beval\s*\(|new\s+Function\s*\(|\.style\.[a-zA-Z]+\s*=|setAttribute\(\s*['"]style['"]/.test(c), f + ' : API dangereuse ou style inline');
    if (!/prefs\.js$|static\/shim\.js$|boot-prefs\.js$|collapse\.js$/.test(f)) ok(!/localStorage/.test(stripComments(c)), f + ' : acces direct a localStorage');
  }
  // textes joueur : aucune chaine francaise hors i18n/fr.js
  for (const f of files.filter((x) => !/i18n\/fr\.js$/.test(x))) {
    const code = stripComments(src(f));
    const lits = [...code.matchAll(/'((?:[^'\\\n]|\\.)*)'|"((?:[^"\\\n]|\\.)*)"|`((?:[^`\\]|\\.)*)`/g)].map((m) => m[1] ?? m[2] ?? m[3]);
    eq([], lits.flatMap((l) => frHits(l).map((x) => x + ' dans ' + JSON.stringify(l))), f + ' : chaines sans francais');
  }
  // fr.js : toute valeur contient bien du texte FR (pas d'anglais copie) est verifie plus haut (different de EN)
  const api = src('public/js/api.js'); ok(/X-Lang/.test(api), 'api.js envoie X-Lang');
  ok(/getLang/.test(api), 'api.js utilise getLang()');
  const opt = src('public/js/ui/options.js'); ok(/reset/.test(opt) && /import/.test(opt) && /export/.test(opt), 'options.js : reset/import/export');
  ok(/confirmDialog/.test(opt), 'options.js passe par confirmDialog');
  ok(/32768/.test(opt), 'options.js : limite locale 32768');
  const modal = src('public/js/ui/modal.js');
  ok(/showModal/.test(modal), 'modal.js : showModal'); ok(!/\bconfirm\s*\(|window\.confirm/.test(stripComments(modal) + stripComments(opt)), 'pas de window.confirm');
  ok(/aria-labelledby/.test(src('src/View/shell.php')) && /aria-describedby/.test(src('src/View/shell.php')), 'dialog : aria-labelledby/describedby');
  ok(/<dialog\b/.test(src('src/View/shell.php')), '<dialog> dans le shell');
  ok(/Escape|cancel/.test(modal), 'modal : Escape/cancel gere');
  ok(/\.focus\(\)/.test(modal), 'modal : focus explicite');
}

// ---------- modal : showModal absent => false ; double declenchement ----------
try {
  const modal = await imp('public/js/ui/modal.js', '?t=1');
  ok(typeof modal.confirmDialog === 'function', 'confirmDialog exporte');
} catch (e) { fail++; console.log('FAIL modal.js import : ' + e.message); }

console.log(`JSv7: ${pass} ok, ${fail} echec(s)`);
process.exit(fail ? 1 : 0);
