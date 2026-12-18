// Build statique : remplace window.fetch pour api.php uniquement. Le jeu PHP
// tourne dans le navigateur (php-wasm). Aucun serveur : l'horloge et le
// stockage sont locaux (tricher est possible, assumé).
(() => {
  'use strict';
  const KEY = 'mg.static.v1';
  const realFetch = window.fetch.bind(window);
  let chain = Promise.resolve();
  let runtimeP = null;
  let mem = null;

  function readStore() {
    try {
      const raw = window.localStorage.getItem(KEY);
      if (raw === null) return null;
      const o = JSON.parse(raw);
      if (!o || typeof o !== 'object') return null;
      return {
        game: typeof o.game === 'string' ? o.game : null,
        last: typeof o.last === 'number' && Number.isFinite(o.last) ? o.last : 0,
      };
    } catch {
      return null;
    }
  }

  function writeStore(v) {
    try {
      window.localStorage.setItem(KEY, JSON.stringify(v));
      return true;
    } catch {
      return false;
    }
  }

  function getRuntime() {
    if (!runtimeP) {
      runtimeP = import('./runtime.js').then((m) => m.createRuntime());
      runtimeP.catch(() => {
        runtimeP = null; // nouvelle tentative à la requête suivante
      });
    }
    return runtimeP;
  }

  function json(status, body) {
    return new Response(JSON.stringify(body), { status, headers: { 'Content-Type': 'application/json' } });
  }

  function headerOf(headers, name) {
    if (!headers) return null;
    if (typeof headers.get === 'function') return headers.get(name);
    const k = Object.keys(headers).find((x) => x.toLowerCase() === name.toLowerCase());
    return k ? String(headers[k]) : null;
  }

  async function handle(method, init) {
    const lang = headerOf(init && init.headers, 'X-Lang') || 'en';
    try {
      // Relecture juste avant chaque requête (multi-onglets : dernier écrit gagne).
      const cur = readStore() || mem || { game: null, last: 0 };
      const now = Math.max(Date.now() / 1000, cur.last);
      const rt = await getRuntime();
      const out = await rt.run({
        method,
        lang,
        ctype: headerOf(init && init.headers, 'Content-Type'),
        body: typeof (init && init.body) === 'string' ? init.body : '',
        now,
        game: cur.game,
      });
      mem = { game: out.game, last: now };
      if (!writeStore(mem)) out.body.save_failed = true;
      return json(out.status, out.body);
    } catch {
      return json(500, { ok: false, error: 'server_error' });
    }
  }

  window.fetch = function (input, init) {
    let url = '';
    try {
      url = typeof input === 'string' ? input : input && input.url ? input.url : String(input);
    } catch {
      url = '';
    }
    const path = url.split('?')[0].split('#')[0];
    if (!/(^|\/)api\.php$/.test(path)) return realFetch(input, init);
    const method = String((init && init.method) || 'GET').toUpperCase();
    if (method === 'HEAD') return Promise.resolve(new Response(null, { status: 200 }));
    const p = chain.then(() => handle(method, init));
    chain = p.then(() => {}, () => {});
    return p;
  };
})();
