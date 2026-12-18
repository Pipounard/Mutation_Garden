// Construit dist/ : jeu PHP exécuté dans le navigateur via php-wasm (GitHub Pages).
// Usage : node tools/build_static.mjs   (php 8.3 et npm ci requis)
import { execFileSync } from 'node:child_process';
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

// 1. Shell pré-rendu (CSP meta + shim).
const html = execFileSync('php', [join(root, 'tools/render_shell.php')], { encoding: 'utf8', maxBuffer: 1 << 24 });
writeFileSync(join(dist, 'index.html'), html);

// 2. Statique : css et js (copie de public/).
cpSync(join(root, 'public/css'), join(dist, 'css'), { recursive: true });
cpSync(join(root, 'public/js'), join(dist, 'js'), { recursive: true });

// 3. Bundle du runtime (remplace js/static/runtime.js copié ci-dessus).
await build({
  entryPoints: [join(root, 'public/js/static/runtime.js')],
  outfile: join(dist, 'js/static/runtime.js'),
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
const vendor = join(dist, 'vendor/php-wasm');
mkdirSync(vendor, { recursive: true });
const wasmSrc = join(wasmDir, readdirSync(wasmDir).find((d) => /^\d/.test(d)), 'php_8_3.wasm');
cpSync(wasmSrc, join(vendor, 'php_8_3.wasm'));

// 5. Bundle des sources PHP : chemin (src/...) -> contenu, monté dans MEMFS.
const files = {};
(function walk(dir) {
  for (const name of readdirSync(dir).sort()) {
    const p = join(dir, name);
    if (statSync(p).isDirectory()) walk(p);
    else if (name.endsWith('.php')) files[relative(root, p).split(sep).join('/')] = readFileSync(p, 'utf8');
  }
})(join(root, 'src'));
mkdirSync(join(dist, 'app'), { recursive: true });
writeFileSync(join(dist, 'app/bundle.json'), JSON.stringify(files));

writeFileSync(join(dist, '.nojekyll'), '');
console.log(`dist/ prêt : ${Object.keys(files).length} fichiers PHP`);
