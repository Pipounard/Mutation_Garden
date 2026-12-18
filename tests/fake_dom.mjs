// DOM factice minimal partage (extrait de js_unit.mjs + extensions v7)
class FakeNode { constructor() { this.parentNode = null; } }
class FakeText extends FakeNode {
  constructor(t) { super(); this.t = String(t); }
  get textContent() { return this.t; }
}
const MIRROR = ['value', 'min', 'max', 'step', 'type'];
class FakeEl extends FakeNode {
  constructor(tag) {
    super(); this.tag = tag; this.children = []; this.attrs = {}; this.dataset = {}; this.listeners = {};
    this.className = ''; this._open = false; this.hidden = false; this.disabled = false; this._text = null; this.style = { setProperty(k, v) { this[k] = v; } };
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



export { FakeNode, FakeText, FakeEl };
/** Installe document/Node/window factices ; renvoie {byId, doc}. Les elements ont id, focus, showModal, close. */
export function installDom() {
  const registry = new Map();
  FakeEl.prototype.focus = function () { globalThis.__focused = this; };
  FakeEl.prototype.select = function () { this.selected = true; };
  FakeEl.prototype.dispatch = function (t, ev = {}) { const f = this.listeners[t]; if (f) f({ preventDefault() { ev.prevented = true; }, key: ev.key, target: this, ...ev }); };
  const orig = FakeEl.prototype.setAttribute;
  FakeEl.prototype.setAttribute = function (k, v) { orig.call(this, k, v); if (k === 'id') registry.set(String(v), this); };
  globalThis.Node = FakeNode;
  const docEl = new FakeEl('html');
  globalThis.document = {
    documentElement: docEl, title: '',
    createElement: (t) => { const e = new FakeEl(t); if (t === 'input' || t === 'textarea') e.value = ''; return e; }, createTextNode: (t) => new FakeText(t),
    getElementById: (id) => registry.get(id) ?? null,
    querySelectorAll: () => [],
  };
  return { registry, docEl };
}
