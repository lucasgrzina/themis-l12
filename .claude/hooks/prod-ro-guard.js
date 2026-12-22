#!/usr/bin/env node
// Hook PreToolUse del agente `prod-readonly`.
//  - Bash: solo permite `scripts/prod/prod-ro.sh ...` (con filtros locales via pipe: head, tail, wc...).
//    Bloquea plink/ssh/pscp/mysql directos, encadenados (; && ||), redirecciones y sustituciones.
//  - Write/Edit: solo dentro de <proyecto>/prod-data/.
// Exit 2 = bloquear (el mensaje de stderr vuelve al agente).
// Es una capa mas: la garantia de solo lectura la da el usuario MySQL `themis_ro` (ver scripts/prod/README.md).

const fs = require('fs');
const path = require('path');

function bloquear(msg) {
  console.error('BLOQUEADO por prod-ro-guard: ' + msg);
  process.exit(2);
}

let input;
try { input = JSON.parse(fs.readFileSync(0, 'utf8')); } catch { bloquear('entrada del hook ilegible'); }

const tool = input.tool_name;
const ti = input.tool_input || {};
const proyecto = path.resolve(process.env.CLAUDE_PROJECT_DIR || input.cwd || process.cwd());

if (tool === 'Write' || tool === 'Edit' || tool === 'NotebookEdit') {
  const destino = path.resolve(proyecto, ti.file_path || ti.notebook_path || '');
  const permitido = path.resolve(proyecto, 'prod-data') + path.sep;
  const norm = (p) => (process.platform === 'win32' ? p.toLowerCase() : p);
  if (!norm(destino + path.sep).startsWith(norm(permitido))) {
    bloquear('solo se puede escribir dentro de prod-data/ (pedido: ' + destino + '). Si necesitas cambiar codigo, devolvele el pedido al orquestador.');
  }
  process.exit(0);
}

if (tool !== 'Bash') process.exit(0);

const cmd = String(ti.command || '').trim();
if (!cmd) bloquear('comando vacio');

// Recorrido consciente de comillas: separa en segmentos por '|' y rechaza metacaracteres peligrosos.
const segmentos = [];
let actual = '';
let q = null; // null | "'" | '"'
for (let i = 0; i < cmd.length; i++) {
  const c = cmd[i];
  if (q === "'") {
    actual += c;
    if (c === "'") q = null;
    continue;
  }
  if (q === '"') {
    if (c === '\\') { actual += c + (cmd[i + 1] ?? ''); i++; continue; }
    if (c === '`' || (c === '$' && cmd[i + 1] === '(')) bloquear('sustitucion de comandos no permitida');
    actual += c;
    if (c === '"') q = null;
    continue;
  }
  // fuera de comillas
  if (c === '\\') { actual += c + (cmd[i + 1] ?? ''); i++; continue; }
  if (c === "'" || c === '"') { q = c; actual += c; continue; }
  if (c === '`' || (c === '$' && cmd[i + 1] === '(')) bloquear('sustitucion de comandos no permitida');
  if (c === ';' || c === '&' || c === '>' || c === '<' || c === '\n' || c === '\r') {
    bloquear('no se permite encadenar (; & ||), redirigir (> <) ni multilinea fuera de comillas');
  }
  if (c === '|') {
    if (cmd[i + 1] === '|') bloquear('no se permite ||');
    segmentos.push(actual.trim());
    actual = '';
    continue;
  }
  actual += c;
}
if (q) bloquear('comillas sin cerrar');
segmentos.push(actual.trim());

if (!/^(bash\s+|sh\s+)?(\.\/)?scripts\/prod\/prod-ro\.sh(\s|$)/.test(segmentos[0])) {
  bloquear('el unico comando permitido es: bash scripts/prod/prod-ro.sh <subcomando> ... (no uses plink/ssh/mysql directo)');
}

const filtros = new Set(['head', 'tail', 'wc', 'sort', 'uniq', 'grep', 'cut', 'column', 'tr', 'nl']);
for (const seg of segmentos.slice(1)) {
  const primera = seg.split(/\s+/)[0];
  if (!filtros.has(primera)) bloquear('despues del pipe solo se permiten: ' + [...filtros].join(', '));
}

process.exit(0);
