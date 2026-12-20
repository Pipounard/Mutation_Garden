import { T, getLang } from './ui/i18n.js';

const meta =document.querySelector('meta[name="csrf-token"]');
const token = meta ? meta.content : '';
let chain = Promise.resolve();
let pending = 0;
let fatalHandler = () => {};

export function onFatal(fn) {
  fatalHandler = fn;
}

export function isBusy() {
  return pending > 0;
}

async function send(method, body) {
  try {
    const opts = { method, credentials: 'same-origin', headers: { Accept: 'application/json', 'X-Lang': getLang() } };
    if (method === 'POST') {
      opts.headers['Content-Type'] = 'application/json';
      opts.headers['X-CSRF-Token'] = token;
      opts.body = JSON.stringify(body);
    }
    const res = await fetch('api.php', opts);
    let data = null;
    try {
      data = await res.json();
    } catch {
      data = null;
    }
    if (res.status === 403) fatalHandler(T.sessionExpired);
    if (data?.error === 'outdated') fatalHandler(data.message);
    if (!data || typeof data !== 'object') {
      return { ok: false, error: 'server_error', message: T.badResponse, status: res.status };
    }
    return { ok: data.ok === true, state: data.state, error: data.error, message: data.message || (data.ok === true ? undefined : T.badResponse), seed_gained: data.seed_gained, save: data.save, save_failed: data.save_failed === true, status: res.status };
  } catch {
    return { ok: false, error: 'network', message: T.networkError, status: 0 };
  }
}

// File séquentielle : une requête à la fois.
function enqueue(fn) {
  pending++;
  const p = chain.then(fn, fn);
  chain = p.then(() => {}, () => {});
  return p.finally(() => {
    pending--;
  });
}

export function fetchState() {
  return enqueue(() => send('GET'));
}

export function act(action, payload = {}) {
  return enqueue(() => send('POST', { action, ...payload }));
}
