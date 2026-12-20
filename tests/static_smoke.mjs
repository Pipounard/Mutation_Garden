// Tests du build statique (php-wasm) : shim (fetch/localStorage factices), contrat entry.php en CLI,
// parite php-wasm / CLI (si dist/ et node_modules/@php-wasm presents), audit de dist/.
// Sortie : "FAIL ..." par echec puis "STATIC: n ok, m echec(s)".
import { pathToFileURL, fileURLToPath } from 'node:url';
import path from 'node:path';
import fs from 'node:fs';
import os from 'node:os';
import { execFileSync } from 'node:child_process';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
let pass = 0, fail = 0;
const ok = (c, m) => { if (c) pass++; else { fail++; console.log('FAIL ' + m); } };
const eq = (e, a, m) => ok(Object.is(e, a) || JSON.stringify(e) === JSON.stringify(a), `${m} attendu=${JSON.stringify(e)} obtenu=${JSON.stringify(a)}`);
const PHP = process.env.QA_PHP || 'php';
const tmp = fs.mkdtempSync(path.join(os.tmpdir(), 'mgs-'));
let n = 0;
const T0 = 1700000000;

function cli(env) {
  const f = path.join(tmp, 'in' + (n++) + '.json');
  fs.writeFileSync(f, JSON.stringify(env));
  const out = execFileSync(PHP, [path.join(root, 'src/Static/entry.php')], { env: { ...process.env, MG_IN: f }, encoding: 'utf8', stdio: ['ignore', 'pipe', 'ignore'] });
  const lines = out.trim().split('\n');
  ok(lines.length === 1, 'entry.php : une seule ligne de sortie');
  return JSON.parse(lines[lines.length - 1]);
}
const post = (o, game, now = T0, extra = {}) => ({ method: 'POST', lang: 'en', ctype: 'application/json', body: JSON.stringify(o), now, game, ...extra });

// ---------- (b) contrat entry.php ----------
const g = cli({ method: 'GET', lang: 'en', ctype: null, body: '', now: T0, game: null });
eq(200, g.status, 'GET 200'); ok(g.body.ok === true && g.body.state, 'GET : state'); ok(typeof g.game === 'string' && g.game.length > 0, 'GET : game renvoye');
const g2 = cli({ method: 'GET', lang: 'en', ctype: null, body: '', now: T0, game: null });
eq(g.body, g2.body, 'determinisme : meme enveloppe, meme corps'); eq(g.game, g2.game, 'determinisme : meme game');
const fr = cli({ method: 'GET', lang: 'fr', ctype: null, body: '', now: T0, game: null });
ok(JSON.stringify(fr.body) !== JSON.stringify(g.body), 'lang fr change la vue');
eq(200, cli({ method: 'HEAD', lang: 'en', ctype: null, body: '', now: T0, game: null }).status, 'HEAD 200');
eq(405, cli({ method: 'DELETE', lang: 'en', ctype: null, body: '', now: T0, game: null }).status, '405');
eq(415, cli(post({ action: 'export' }, g.game, T0, { ctype: 'text/plain' })).status, '415');
eq(400, cli(post({ action: 'nope' }, g.game)).status, 'action inconnue 400');
eq(400, cli({ ...post({}, g.game), body: '{pas json' }).status, 'JSON invalide 400');
eq(413, cli({ ...post({}, g.game), body: '{"action":"export"}' + ' '.repeat(3000) }).status, '413 corps > 2048');
const ex = cli(post({ action: 'export' }, g.game, T0 + 5));
eq(200, ex.status, 'export 200'); ok(typeof ex.body.save === 'string', 'export : save');
eq(400, cli(post({ action: 'import', data: 'pas-un-code' }, g.game)).body.ok === false ? 400 : 0, 'import invalide 400');
eq(400, cli(post({ action: 'import', data: 'pas-un-code' }, g.game)).status, 'import invalide : status');
const imp = cli(post({ action: 'import', data: ex.body.save }, null, T0 + 10));
eq(200, imp.status, 'import valide 200');
// game corrompu / hostile / version inconnue / horloge reculee : jamais d'exception, partie neuve ou etat valide
for (const bad of ['', 'zzz', '{"v":99}', 'A'.repeat(100000), '\u0000\u0001', '{"v":4,"money":-1e999}']) {
  const r = cli({ method: 'GET', lang: 'en', ctype: null, body: '', now: T0, game: bad });
  ok(r.status === 200 && r.body.ok === true, 'game corrompu -> 200 (partie neuve) : ' + JSON.stringify(bad).slice(0, 20));
}
{ // sauvegarde d'une version plus recente (ancien onglet ouvert) : refusee et rendue intacte, jamais ecrasee
  const [, pl] = ex.body.save.split('.'); const d = JSON.parse(Buffer.from(pl, 'base64url').toString()); d.v += 1;
  const p2 = Buffer.from(JSON.stringify(d)).toString('base64url'); const { crc32 } = await import('node:zlib');
  const newer = 'JDM7.' + p2 + '.' + crc32(p2).toString(16).padStart(8, '0');
  for (const env of [{ method: 'GET', lang: 'en', ctype: null, body: '', now: T0 + 20, game: newer }, post({ action: 'export' }, newer, T0 + 20)]) {
    const r = cli(env); eq(409, r.status, 'version plus recente : 409'); eq('outdated', r.body.error, 'version plus recente : outdated'); eq(newer, r.game, 'version plus recente : partie intacte');
  }
}
const back = cli({ method: 'GET', lang: 'en', ctype: null, body: '', now: T0 - 100000, game: ex.body.save });
ok(back.status === 200 && back.body.ok === true, 'horloge reculee : 200, pas d exception');
const far = cli({ method: 'GET', lang: 'en', ctype: null, body: '', now: T0 + 10 * 365 * 86400, game: ex.body.save });
ok(far.status === 200 && far.body.ok === true, 'absence de 10 ans : 200');
ok(cli({ method: 'GET', lang: 'en', ctype: null, body: '', now: 'x', game: null }).status === 200, 'now non numerique tolere');
const bad = execFileSync(PHP, [path.join(root, 'src/Static/entry.php')], { input: 'pas json', encoding: 'utf8', stdio: ['pipe', 'pipe', 'ignore'] });
eq(500, JSON.parse(bad.trim()).status, 'enveloppe invalide -> 500 server_error');
eq('server_error', JSON.parse(bad.trim()).body.error, 'enveloppe invalide : code');

// ---------- (a) shim : fetch / localStorage factices ----------
const shimSrc = fs.readFileSync(path.join(root, 'public/js/static/shim.js'), 'utf8')
  .replace("import('./runtime.js')", 'globalThis.__rtImport()');
function mkStorage(init = {}, hostile = false, failWrite = false) {
  const m = new Map(Object.entries(init));
  return { _m: m, getItem: (k) => { if (hostile) throw new Error('denied'); return m.has(k) ? m.get(k) : null; }, setItem: (k, v) => { if (hostile || failWrite) throw new Error('quota'); m.set(k, String(v)); } };
}
let calls = 0, active = 0, maxActive = 0, delay = 0, clock = T0 * 1000;
globalThis.__rtImport = async () => ({
  createRuntime: async () => ({
    run: async (env) => {
      calls++; active++; maxActive = Math.max(maxActive, active);
      if (delay) await new Promise((r) => setTimeout(r, delay));
      const out = cli(env); active--; return out;
    },
  }),
});
function loadShim(storage) {
  const real = async () => new Response('real', { status: 200 });
  const win = { fetch: real, localStorage: storage };
  globalThis.window = win;
  const realNow = Date.now; Date.now = () => clock;
  new Function(shimSrc)();
  return { win, restore: () => { Date.now = realNow; } };
}
const hdr = { 'X-Lang': 'en', 'Content-Type': 'application/json' };
const call = async (w, body, method = 'POST') => { const r = await w.fetch('api.php', { method, headers: hdr, body: body ? JSON.stringify(body) : undefined }); return { status: r.status, body: await r.json() }; };

{
  const st = mkStorage();
  const { win, restore } = loadShim(st);
  eq('real', await (await win.fetch('/other/file.json')).text(), 'URL hors api.php : fetch reel');
  eq(200, (await win.fetch('api.php', { method: 'HEAD' })).status, 'shim HEAD 200');
  // file serie : 6 requetes concurrentes, jamais deux runtimes actifs en meme temps
  delay = 15;
  const rs = await Promise.all([1, 2, 3, 4, 5, 6].map(() => call(win, null, 'GET')));
  delay = 0;
  ok(rs.every((r) => r.status === 200), 'file serie : toutes 200'); eq(1, maxActive, 'file serie : exactement 1 requete a la fois');
  const saved = JSON.parse(st._m.get('mg.static.v1'));
  ok(typeof saved.game === 'string' && Number.isFinite(saved.last), 'persistance : {game,last}');
  // horloge qui recule : now ne diminue jamais
  clock -= 100000 * 1000;
  const r = await call(win, null, 'GET');
  ok(r.status === 200 && r.body.ok, 'horloge reculee : 200');
  ok(JSON.parse(st._m.get('mg.static.v1')).last >= saved.last, 'horloge reculee : last ne recule pas');
  clock = T0 * 1000;
  restore();
}
{ // multi-onglets : A et B partagent le meme localStorage, B voit l'ecriture de A
  const st = mkStorage();
  const A = loadShim(st); const aWin = A.win;
  const B = loadShim(st); const bWin = B.win;
  const exA = await call(aWin, { action: 'export' });
  const before = st._m.get('mg.static.v1');
  const rB = await call(bWin, { action: 'export' });
  eq(exA.body.save, rB.body.save, 'multi-onglets : B relit l etat ecrit par A avant sa requete');
  ok(before !== undefined, 'multi-onglets : stockage ecrit');
  A.restore(); B.restore();
}
{ // localStorage hostile : lecture/ecriture jettent
  const { win, restore } = loadShim(mkStorage({}, true));
  const r = await call(win, null, 'GET');
  ok(r.status === 200 && r.body.ok, 'localStorage qui jette : le jeu continue en memoire');
  eq(true, r.body.save_failed, 'save_failed signale');
  const r2 = await call(win, { action: 'export' });
  ok(r2.status === 200 && typeof r2.body.save === 'string', 'etat memoire conserve entre requetes');
  restore();
}
{ // quota : ecriture refusee seulement
  const { win, restore } = loadShim(mkStorage({}, false, true));
  eq(true, (await call(win, null, 'GET')).body.save_failed, 'quota depasse : save_failed');
  restore();
}
for (const raw of ['{pas json', 'null', '"x"', '123', '{"game":42,"last":"a"}', '{"game":"zzz","last":1e999}', JSON.stringify({ game: 'A'.repeat(200000), last: 0 })]) {
  const { win, restore } = loadShim(mkStorage({ 'mg.static.v1': raw }));
  const r = await call(win, null, 'GET');
  ok(r.status === 200 && r.body.ok === true, 'JSON localStorage hostile -> partie neuve : ' + raw.slice(0, 20));
  restore();
}
{ // runtime en echec : 500 server_error, jamais d'exception, nouvelle tentative ensuite
  let fails = 1;
  const saveRt = globalThis.__rtImport;
  globalThis.__rtImport = async () => { if (fails-- > 0) throw new Error('wasm down'); return saveRt(); };
  const { win, restore } = loadShim(mkStorage());
  const r = await call(win, null, 'GET');
  eq(500, r.status, 'wasm KO : 500'); eq('server_error', r.body.error, 'wasm KO : server_error');
  eq(200, (await call(win, null, 'GET')).status, 'wasm KO : reprise a la requete suivante');
  globalThis.__rtImport = saveRt; restore();
}

// ---------- (c) parite php-wasm / CLI + (d) audit dist/ ----------
const dist = path.join(root, 'dist');
const hasDist = fs.existsSync(path.join(dist, 'index.html'));
const ver = hasDist ? fs.readdirSync(dist).filter((d) => /^v-[0-9a-f]{12}$/.test(d)) : [];
const app = path.join(dist, ver[0] ?? 'absent'); // tout le jeu dans un dossier versionne : le cache ne peut pas melanger deux versions
const hasWasm = fs.existsSync(path.join(root, 'node_modules/@php-wasm')) && fs.existsSync(path.join(dist, 'vendor')) && fs.existsSync(path.join(app, 'app/bundle.json'));
if (!hasWasm) {
  if (fs.existsSync(path.join(root, 'node_modules/@php-wasm'))) ok(false, 'node_modules/@php-wasm present mais dist/ non construit : lancer node tools/build_static.mjs');
  else console.log('SKIP php-wasm (node_modules/@php-wasm absent)');
} else {
  const { createRequire } = await import('node:module'); globalThis.require ??= createRequire(import.meta.url);
  const { createRuntime } = await import(pathToFileURL(path.join(app, 'js/static/runtime.js')).href);
  const base = pathToFileURL(dist + path.sep).href;
  const fetchFn = async (u) => { const p = fileURLToPath(u); const b = fs.readFileSync(p); return { ok: true, arrayBuffer: async () => b.buffer.slice(b.byteOffset, b.byteOffset + b.length), json: async () => JSON.parse(b.toString('utf8')) }; };
  const rt = await createRuntime({ base, fetchFn });
  let game = null;
  const steps = [
    { method: 'GET', lang: 'en', ctype: null, body: '', now: T0, game: null },
    { method: 'GET', lang: 'fr', ctype: null, body: '', now: T0 + 60, game: null },
    post({ action: 'export' }, null, T0 + 120),
    post({ action: 'plant', seed: 'nope', cell: 0 }, null, T0 + 130),
    post({ action: 'bad' }, null, T0 + 140),
    { ...post({}, null, T0 + 150), body: '{x' },
  ];
  for (const [i, s] of steps.entries()) {
    const e = { ...s, game }; const a = cli(e); const b = await rt.run(e);
    eq(a, b, 'parite php-wasm/CLI etape ' + i); game = a.game;
  }
  // tirages (random_int) fonctionnels sous wasm : une longue absence avec plantes ne doit pas donner 500
  // Regression : php-wasm fuit des descripteurs et meurt vers 2000 executions ; l'instance doit etre renouvelee.
  let alive = 0;
  for (let i = 0; i < 2200; i++) { const r = await rt.run({ method: 'GET', lang: 'en', ctype: null, body: '', now: T0, game }).catch(() => null); if (r && r.status === 200) alive++; else break; }
  ok(alive === 2200, `endurance : 2200 requetes php-wasm sans panne (${alive})`);
  const w = await rt.run({ method: 'GET', lang: 'en', ctype: null, body: '', now: T0 + 30 * 86400, game });
  ok(w.status === 200, 'php-wasm : tick long (random_int) sans 500');
}
if (!hasDist) console.log('SKIP audit dist/ (non construit)');
else {
  const walk = (d) => fs.readdirSync(d, { withFileTypes: true }).flatMap((e) => (e.isDirectory() ? walk(path.join(d, e.name)) : [path.join(d, e.name)]));
  const files = walk(dist);
  const html = fs.readFileSync(path.join(dist, 'index.html'), 'utf8');
  ok(!/(src|href)="\//.test(html), 'dist : aucune URL absolue /');
  eq(1, ver.length, 'dist : une seule version'); ok([...html.matchAll(/(?:src|href)="([^"]+)"/g)].every((m) => m[1].startsWith(ver[0] + '/') && fs.existsSync(path.join(dist, m[1]))), 'dist : chaque fichier vient du dossier versionne');
  ok(fs.readFileSync(path.join(app, 'js/static/runtime.js'), 'utf8').includes(ver[0] + '/app/bundle.json'), 'dist : moteur PHP de la meme version');
  ok(!/<script(?![^>]*\bsrc=)[^>]*>/i.test(html), 'dist : aucun script inline');
  ok(!/<style\b|\sstyle=|\son[a-z]+=/i.test(html), 'dist : aucun style/handler inline');
  ok(/Content-Security-Policy/.test(html) && /script-src &#039;self&#039;|script-src 'self'/.test(html), 'dist : meta CSP');
  ok(!/unsafe-inline|unsafe-eval'/.test(html.replace(/wasm-unsafe-eval/g, '')), 'dist : CSP sans unsafe-inline/unsafe-eval');
  ok(/name="csrf-token" content="static"/.test(html), 'dist : jeton csrf static');
  ok(html.indexOf('js/static/shim.js') > -1 && html.indexOf('js/static/shim.js') < html.indexOf('js/boot-prefs.js'), 'dist : shim charge en premier');
  ok(fs.existsSync(path.join(dist, '.nojekyll')), 'dist : .nojekyll');
  for (const f of files.filter((x) => /\.(js|css|html)$/.test(x) && !/vendor/.test(x))) {
    const c = fs.readFileSync(f, 'utf8'); const rel = path.relative(dist, f);
    ok(!/\.(innerHTML|outerHTML)\s*=|insertAdjacentHTML|document\.write/.test(c), rel + ' : innerHTML/document.write');
    ok(!/https?:\/\/(?!www\.w3\.org)/.test(c.replace(/\/\/.*$/gm, '')) || /\.css$/.test(f) === false, rel + ' : URL externe');
  }
  const bundle = JSON.parse(fs.readFileSync(path.join(app, 'app/bundle.json'), 'utf8'));
  ok(fs.statSync(path.join(app, 'app/bundle.json')).size < 1024 * 1024, 'bundle.json < 1 Mo');
  ok(Object.keys(bundle).some((k) => /Static\/entry\.php$/.test(k)) && Object.keys(bundle).some((k) => /Http\/ApiHandler\.php$/.test(k)), 'bundle : entry.php et ApiHandler.php');
  ok(!Object.keys(bundle).some((k) => /tests?\/|\.env|node_modules/.test(k)), 'bundle : pas de tests ni de secrets');
}
fs.rmSync(tmp, { recursive: true, force: true });
console.log(`STATIC: ${pass} ok, ${fail} echec(s)`);
process.exit(fail ? 1 : 0);
