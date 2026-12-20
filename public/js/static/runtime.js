// Runtime php-wasm du build statique. Chargé paresseusement par shim.js.
// Bundlé par tools/build_static.mjs (esbuild) : cet import nu n'est PAS servi tel quel.
import { PHP, loadPHPRuntime } from '@php-wasm/universal';
import * as phpLoader from 'php-wasm-loader';

const ENTRY = '/app/src/Static/entry.php';
const ENVELOPE = '/tmp/mg_in.json';
// php-wasm laisse des descripteurs ouverts à chaque exécution (plantage définitif vers 2000 requêtes) :
// on repart d'une instance neuve bien avant. L'état du jeu vit dans l'enveloppe, rien n'est perdu.
const MAX_RUNS = 500;

function mkdirp(php, dir) {
  let cur = '';
  for (const part of dir.split('/').filter(Boolean)) {
    cur += '/' + part;
    if (!php.isDir(cur)) php.mkdir(cur);
  }
}

/**
 * @param {{base?: string, fetchFn?: typeof fetch, maxRuns?: number}} opts base = URL de la racine du site (défaut : document.baseURI)
 */
export async function createRuntime(opts = {}) {
  const base = opts.base || (typeof document !== 'undefined' ? document.baseURI : 'http://localhost/');
  const f = opts.fetchFn || ((...a) => fetch(...a));
  const [wasmRes, bundleRes] = await Promise.all([
    f(new URL(__WASM__, base).href), // chemins versionnés, écrits par tools/build_static.mjs
    f(new URL(__BUNDLE__, base).href),
  ]);
  if (!wasmRes.ok || !bundleRes.ok) throw new Error('static assets unavailable');
  const [wasmBinary, files] = await Promise.all([wasmRes.arrayBuffer(), bundleRes.json()]);

  const maxRuns = opts.maxRuns || MAX_RUNS;
  let php = null;
  let runs = 0;

  async function boot() {
    const id = await loadPHPRuntime(phpLoader, { wasmBinary: new Uint8Array(wasmBinary) });
    const p = new PHP(id);
    for (const [path, content] of Object.entries(files)) {
      const full = '/app/' + path;
      mkdirp(p, full.slice(0, full.lastIndexOf('/')));
      p.writeFile(full, content);
    }
    mkdirp(p, '/tmp');
    return p;
  }

  function drop() {
    const old = php;
    php = null;
    runs = 0;
    try {
      if (old) old.exit();
    } catch {
      // instance déjà morte
    }
  }

  async function exec(envelope) {
    if (php && runs >= maxRuns) drop();
    if (!php) php = await boot();
    runs++;
    php.writeFile(ENVELOPE, JSON.stringify(envelope));
    const r = await php.run({ scriptPath: ENTRY, env: { MG_IN: ENVELOPE } });
    const lines = String(r.text).trim().split('\n');
    const out = JSON.parse(lines[lines.length - 1]);
    if (!out || typeof out.status !== 'number' || typeof out.body !== 'object') throw new Error('bad entry output');
    return out;
  }

  php = await boot();

  return {
    /** @returns {Promise<{status:number, body:object, game:(string|null)}>} */
    async run(envelope) {
      try {
        return await exec(envelope);
      } catch {
        // Instance plantée : une seule reprise sur une neuve (l'échec n'a rien enregistré, rejouer est sans risque).
        drop();
        return exec(envelope);
      }
    },
  };
}
