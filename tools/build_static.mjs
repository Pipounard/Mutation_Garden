// Construit dist/ : jeu PHP exécuté dans le navigateur via php-wasm (GitHub Pages).
// Usage : node tools/build_static.mjs   (php 8.3 et npm ci requis)
import { execFileSync } from 'node:child_process';
import { createHash } from 'node:crypto';
import { cpSync, existsSync, mkdirSync, readdirSync, readFileSync, rmSync, statSync, writeFileSync } from 'node:fs';
import { dirname, join, relative, resolve, sep } from 'node:path';
import { fileURLToPath } from 'node:url';
import { build } from 'esbuild';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const dist = join(root, 'dist');
const loader = join(root, 'node_modules/@php-wasm/web-8-3/asyncify/php_8_3.js');
const wasmDir = join(root, 'node_modules/@php-wasm/web-8-3/asyncify');

if (!existsSync(loader)) {
  console.error('node_modules/@php-wasm/web-8-3 introuvable : lancez npm ci');
  process.exit(1);
}

rmSync(dist, { recursive: true, force: true });
mkdirSync(dist, { recursive: true });

// GitHub Pages laisse chaque fichier 10 min en cache, séparément : après une mise à jour, un navigateur pouvait mélanger
// l'ancien moteur et les nouvelles pages. Tout est donc rangé dans un dossier nommé d'après le contenu : jamais de mélange.
function walk(dir, visit) {
  for (const name of readdirSync(dir).sort()) {
    const p = join(dir, name);
    if (statSync(p).isDirectory()) walk(p, visit);
    else visit(p, relative(root, p).split(sep).join('/'));
  }
}
const digest = createHash('sha256');
for (const dir of ['public/css', 'public/js', 'src', 'tools']) walk(join(root, dir), (p, rel) => digest.update(rel + '\0').update(readFileSync(p)));
const wasmSrc = join(wasmDir, readdirSync(wasmDir).find((d) => /^\d/.test(d)), 'php_8_3.wasm');
const wasm = readFileSync(wasmSrc);
digest.update(readFileSync(loader)).update(wasm).update(readFileSync(join(root, 'package-lock.json')));
const version = 'v-' + digest.digest('hex').slice(0, 12);
const out = join(dist, version);
const wasmPath = `vendor/php-wasm-${createHash('sha256').update(wasm).digest('hex').slice(0, 12)}/php_8_3.wasm`;

// 1. Shell pré-rendu (CSP meta + shim).
const html = execFileSync('php', [join(root, 'tools/render_shell.php')], { encoding: 'utf8', maxBuffer: 1 << 24 });
writeFileSync(join(dist, 'index.html'), html.replace(/(src|href)="(css|js)\//g, `$1="${version}/$2/`));

// 2. Statique : css et js (copie de public/).
cpSync(join(root, 'public/css'), join(out, 'css'), { recursive: true });
cpSync(join(root, 'public/js'), join(out, 'js'), { recursive: true });

// 3. Bundle du runtime (remplace js/static/runtime.js copié ci-dessus).
await build({
  entryPoints: [join(root, 'public/js/static/runtime.js')],
  outfile: join(out, 'js/static/runtime.js'),
  define: { __BUNDLE__: JSON.stringify(`${version}/app/bundle.json`), __WASM__: JSON.stringify(wasmPath) },
  bundle: true,
  format: 'esm',
  platform: 'browser',
  target: 'es2022',
  minify: true,
  legalComments: 'none',
  alias: { 'php-wasm-loader': loader },
  external: ['node:*', 'fs', 'path', 'os', 'crypto', 'child_process', 'net', 'tls', 'http', 'https', 'url', 'util', 'stream', 'zlib', 'events', 'buffer', 'worker_threads', 'module'],
  logLevel: 'warning',
});

// 4. Binaire PHP (asyncify : fonctionne sur tous les navigateurs).
mkdirSync(dirname(join(dist, wasmPath)), { recursive: true });
cpSync(wasmSrc, join(dist, wasmPath));

// 5. Bundle des sources PHP : chemin (src/...) -> contenu, monté dans MEMFS.
const files = {};
walk(join(root, 'src'), (p, rel) => {
  if (rel.endsWith('.php')) files[rel] = readFileSync(p, 'utf8');
});
mkdirSync(join(out, 'app'), { recursive: true });
writeFileSync(join(out, 'app/bundle.json'), JSON.stringify(files));

writeFileSync(join(dist, '.nojekyll'), '');
console.log(`dist/ prêt : ${Object.keys(files).length} fichiers PHP`);
