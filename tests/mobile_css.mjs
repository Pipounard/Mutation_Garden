// Tests statiques v13 : responsive / tactile (CSS + shell). Aucune dependance.
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
let pass = 0, fail = 0;
const ok = (c, m) => { if (c) pass++; else { fail++; console.log('FAIL ' + m); } };
const rd = (f) => fs.readFileSync(path.join(root, f), 'utf8');
const strip = (s) => s.replace(/\/\*[\s\S]*?\*\//g, '');
const files = ['base', 'layout', 'resources', 'garden', 'shop', 'market', 'options', 'stats', 'themes'];
const css = Object.fromEntries(files.map((f) => [f, strip(rd(`public/css/${f}.css`))]));
const all = Object.values(css).join('\n');
// bloc @media complet (accolades equilibrees)
const blocks = (src, head) => { const out = []; let i = 0; while ((i = src.indexOf(head, i)) >= 0) { let d = 0, j = src.indexOf('{', i); const st = j; for (; j < src.length; j++) { if (src[j] === '{') d++; else if (src[j] === '}' && --d === 0) break; } out.push(src.slice(st, j + 1)); i = j; } return out; };

const shell = rd('src/View/shell.php');
ok((shell.match(/viewport-fit=cover/g) || []).length === 2, 'shell : viewport-fit=cover sur les 2 meta viewport');
ok(!/user-scalable\s*=\s*no|maximum-scale/.test(shell), 'shell : zoom utilisateur non bloque');
ok(/@media \(max-width: ?600px\)/.test(all), 'css : breakpoint 600px');
ok(/@media \(max-width: ?900px\)/.test(css.layout), 'css : breakpoint 900px conserve');
ok(/@media \(pointer: ?coarse\)/.test(all), 'css : pointer:coarse');
ok(/@media \(hover: ?none\)/.test(all), 'css : hover:none');
ok(/100dvh/.test(all) && /@supports/.test(all), 'css : dvh avec @supports');
ok(/env\(safe-area-inset-bottom\)/.test(all) && /env\(safe-area-inset-top\)/.test(all), 'css : safe-area');
ok(/prefers-reduced-motion/.test(css.layout), 'css : reduced-motion conserve');
// cibles 44 px sous pointer:coarse
const coarse = blocks(all, '@media (pointer: coarse)').join('\n');
for (const sel of ['.btn', '.tabs button', '.ctx-item', '.sachet']) ok(new RegExp(sel.replace('.', '\\.') + '[^{}]*\\{[^}]*min-height: ?(44px|2\\.75rem)').test(coarse), `coarse : ${sel} >= 44px`);
ok(/\.zoom-btn/.test(all) && /\.zoom-btn[^{}]*\{[^}]*(min-height|height): ?(44px|2\.75rem)/.test(all), 'css : .zoom-btn 44px');
// anti-selection / callout iOS sur cellules et jardinier
ok(/-webkit-touch-callout: ?none/.test(css.garden), 'garden.css : -webkit-touch-callout:none');
ok(/user-select: ?none/.test(css.garden), 'garden.css : user-select:none');
ok(/\.cell\b[^{}]*\{[^}]*user-select: ?none/.test(css.garden) || /\.cell\b[^{}]*[,{][^}]*-webkit-touch-callout/.test(css.garden), 'garden.css : .cell sans selection');
ok(/touch-action: ?none/.test(css.garden), 'garden.css : touch-action:none (jardin) conserve');
// aucune couleur litterale hors themes.css
for (const f of files.filter((x) => x !== 'themes')) ok(!/#[0-9a-f]{3,8}\b|\brgba?\(|\bhsla?\(/i.test(css[f]), `${f}.css : aucune couleur en dur`);
ok(/\.armed|\.sachet\.selected/.test(all), 'css : etat arme/selectionne style');
// pas de debordement bureau : les regles mobiles sont dans des media ; le bureau garde ses regles de base
ok(/\.tray\s*\{[^}]*62vh|\.tray\s*\{[^}]*height: ?62/.test(css.layout), 'bureau : .tray 62vh intact hors media');
ok(/\.notebook-page\s*\{[^}]*72vh/.test(css.layout), 'bureau : .notebook-page 72vh intact hors media');
const m600 = blocks(css.layout, '@media (max-width: 600px)').join('\n');
ok(/\.tabs/.test(m600) && /(position: ?sticky|position: ?fixed)/.test(m600), 'mobile : barre d onglets basse dans media 600');
ok(/^\.tabs \{ position: absolute; top: 0;/m.test(css.layout), 'bureau : .tabs absolute en haut intact (regle de base)');
// sources JS sans inline
for (const f of ['gestures', 'garden', 'panzoom', 'menu']) { const s = strip(rd(`public/js/ui/${f}.js`)); ok(!/innerHTML|insertAdjacentHTML|\.style\.cssText|setAttribute\(['"]style/.test(s), `${f}.js : sans innerHTML ni style inline`); }
// i18n : parite des cles
const keys = (f) => new Set([...rd(`public/js/i18n/${f}.js`).matchAll(/^\s*([A-Za-z_][\w]*)\s*[:(]/gm)].map((m) => m[1]));
const en = keys('en'), fr = keys('fr'); ok([...en].every((k) => fr.has(k)) && [...fr].every((k) => en.has(k)), 'i18n : parite des cles EN/FR');
console.log(`MobileCSS: ${pass} ok, ${fail} echec(s)`);
process.exit(fail ? 1 : 0);
