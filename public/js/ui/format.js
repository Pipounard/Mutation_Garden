import { T, getNotation } from './i18n.js';
import { setFormatter, SHORT_FROM } from '../numfmt.js';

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
  if (unit === 'count') return formatNum(v);
  if (unit === 'lock') return v > 0 ? T.unitOpen : T.unitLocked;
  if (unit === 'auto') return v > 0 ? T.unitAuto : T.unitManual;
  if (unit === 'contracts') return T.contractLevel(v);
  if (unit === 'levels') return T.bonusLevels(v);
  if (unit === 'gardener') return T.gardenerRank(v);
  if (unit === 'bonus_pct') return T.fmtBonus(v);
  if (unit === 'bp') return T.fmtPct(Number((v / 100).toFixed(2)));
  return T.fmtPct(v);
}

// Nombre avec séparateurs de milliers ; au-delà du million : écriture courte (ou scientifique).
export function formatNum(n) {
  return formatShort(n);
}

function formatExact(n) {
  const [int, dec] = String(Math.round(Number(n) * 100) / 100).split('.');
  return T.numFull(int, dec);
}

// Écriture scientifique tronquée : 1.23e6 (3 chiffres significatifs, jamais arrondie vers le haut).
// Toujours 2 décimales, tronquées, lues dans les chiffres de l'entier (aucune erreur d'arrondi flottant).
// intLen : nombre de chiffres avant la virgule.
function digits2(v, intLen) {
  const d = String(Math.floor(v)).padEnd(intLen + 2, '0');
  return T.numFull(d.slice(0, intLen), d.slice(intLen, intLen + 2));
}

function formatSci(v) {
  const e = String(Math.floor(v)).length - 1;
  return T.numSci(digits2(v, 1), e);
}

// Écriture courte : 9 999, puis 12.34k, 4.56M… ; en notation scientifique, 1.23e9 dès le milliard.
export function formatShort(n) {
  if (typeof n === 'string') return n;
  const v = Number(n);
  if (!(v >= SHORT_FROM)) return formatExact(v);
  if (getNotation() === 'sci' && v >= 1e9) return formatSci(v); // k et M restent ; scientifique dès 10^9
  const len = String(Math.floor(v)).length;
  const e = Math.min(6, Math.floor((len - 1) / 3));
  return T.numShort(digits2(v, len - 3 * e), e);
}

// Gain de vente indicatif : même formule entière que le serveur.
export function sellGain(base, qty, bonusPct) {
  return Math.floor((base * qty * (100 + bonusPct) + 50) / 100);
}

// Montants des dictionnaires : bruts sous le million, puis écriture courte ou scientifique.
setFormatter((n) => (typeof n === 'number' && Math.abs(n) >= SHORT_FROM ? formatShort(n) : String(n)));
