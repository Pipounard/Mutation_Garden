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
  if (unit === 'gardener') return T.gardenerRank(v);
  if (unit === 'bonus_pct') return T.fmtBonus(v);
  if (unit === 'bp') return T.fmtPct(Number((v / 100).toFixed(2)));
  return T.fmtPct(v);
}

// Gain de vente indicatif : même formule entière que le serveur.
export function sellGain(base, qty, bonusPct) {
  return Math.floor((base * qty * (100 + bonusPct) + 50) / 100);
}
