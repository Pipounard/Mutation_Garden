import { T } from './i18n.js';

// Formate une durée en secondes en HH:MM:SS (arrondi supérieur, jamais négatif, heures non plafonnées).
export function formatHMS(seconds) {
  const n = Number(seconds);
  const s = Number.isFinite(n) ? Math.max(0, Math.ceil(n)) : 0;
  const hh = Math.floor(s / 3600);
  const mm = Math.floor((s % 3600) / 60);
  const ss = s % 60;
  const p = (v) => String(v).padStart(2, '0');
  return `${p(hh)}:${p(mm)}:${p(ss)}`;
}

// Formate une valeur d'effet d'amélioration selon son unité (seconds|bonus_pct|bp|pct).
export function formatEffect(unit, value) {
  const v = Number(value);
  if (unit === 'seconds') return formatHMS(v);
  if (unit === 'size') return `${v}x${v}`;
  if (unit === 'count') return String(v);
  if (unit === 'lock') return v > 0 ? T.unitOpen : T.unitLocked;
  if (unit === 'auto') return v > 0 ? T.unitAuto : T.unitManual;
  if (unit === 'contracts') return T.contractLevel(v);
  if (unit === 'levels') return T.bonusLevels(v);
  if (unit === 'gardener') return T.gardenerRank(v);
  if (unit === 'bonus_pct') return T.fmtBonus(v);
  if (unit === 'bp') return T.fmtPct(Number((v / 100).toFixed(2)));
  return T.fmtPct(v);
}

// Nombre avec séparateurs de milliers.
export function formatNum(n) {
  const [int, dec] = String(Math.round(Number(n) * 100) / 100).split('.');
  return T.numFull(int, dec);
}

// Écriture courte : 9 999, puis 12,3 k, 4,56 M… Arrondie vers le bas, pour ne jamais annoncer trop.
export function formatShort(n) {
  const v = Number(n);
  if (v < 10000) return formatNum(v);
  const e = Math.min(4, Math.floor((String(Math.floor(v)).length - 1) / 3));
  const x = v / 1000 ** e;
  const pow = x >= 100 ? 1 : x >= 10 ? 10 : 100;
  return T.numShort(formatNum(Math.floor(x * pow + 1e-6) / pow), e);
}

// Gain de vente indicatif : même formule entière que le serveur.
export function sellGain(base, qty, bonusPct) {
  return Math.floor((base * qty * (100 + bonusPct) + 50) / 100);
}
