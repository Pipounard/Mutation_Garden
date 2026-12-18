// Runtime php-wasm du build statique. Chargé paresseusement par shim.js.
// Bundlé par tools/build_static.mjs (esbuild) : cet import nu n'est PAS servi tel quel.
import { PHP, loadPHPRuntime } from '@php-wasm/universal';
import * as phpLoader from 'php-wasm-loader';

const ENTRY = '/app/src/Static/entry.php';
const ENVELOPE = '/tmp/mg_in.json';

function mkdirp(php, dir) {
  let cur = '';
  for (const part of dir.split('/').filter(Boolean)) {
    cur += '/' + part;
    if (!php.isDir(cur)) php.mkdir(cur);
  }
}

/**
 * @param {{base?: string, fetchFn?: typeof fetch}} opts base = URL de la racine du site (défaut : document.baseURI)
 */
export async function createRuntime(opts = {}) {
  const base = opts.base || (typeof document !== 'undefined' ? document.baseURI : 'http://localhost/');
  const f = opts.fetchFn || ((...a) => fetch(...a));
  const [wasmRes, bundleRes] = await Promise.all([
    f(new URL('vendor/php-wasm/php_8_3.wasm', base).href),
    f(new URL('app/bundle.json', base).href),
  ]);
  if (!wasmRes.ok || !bundleRes.ok) throw new Error('static assets unavailable');
  const [wasmBinary, files] = await Promise.all([wasmRes.arrayBuffer(), bundleRes.json()]);

  const id = await loadPHPRuntime(phpLoader, { wasmBinary: new Uint8Array(wasmBinary) });
  const php = new PHP(id);
  for (const [path, content] of Object.entries(files)) {
    const full = '/app/' + path;
    mkdirp(php, full.slice(0, full.lastIndexOf('/')));
    php.writeFile(full, content);
  }
  mkdirp(php, '/tmp');

  return {
    /** @returns {Promise<{status:number, body:object, game:(string|null)}>} */
    async run(envelope) {
      php.writeFile(ENVELOPE, JSON.stringify(envelope));
      const r = await php.run({ scriptPath: ENTRY, env: { MG_IN: ENVELOPE } });
      const lines = String(r.text).trim().split('\n');
      const out = JSON.parse(lines[lines.length - 1]);
      if (!out || typeof out.status !== 'number' || typeof out.body !== 'object') throw new Error('bad entry output');
      return out;
    },
  };
}
