#!/usr/bin/env node
// Validador de SQL de SOLO LECTURA para scripts/prod/prod-ro.sh.
// Lee el SQL por stdin. Exit 0 = aceptado, 1 = rechazado (motivo por stderr).
//
// Es una defensa en profundidad: la garantia real de solo lectura es que el usuario
// MySQL `themis_ro` en prod solo tiene SELECT + SHOW VIEW (ver scripts/prod/README.md).

const sql = require('fs').readFileSync(0, 'utf8');

function rechazar(motivo) {
  console.error('SQL rechazado (prod es solo lectura): ' + motivo);
  process.exit(1);
}

if (!sql.trim()) rechazar('consulta vacia');

// 1) Enmascarar literales ('..', "..") e identificadores (`..`) para analizar solo la estructura.
let masked = '';
for (let i = 0; i < sql.length; ) {
  const c = sql[i];
  if (c === "'" || c === '"' || c === '`') {
    const q = c;
    i++;
    let cerrada = false;
    while (i < sql.length) {
      if (sql[i] === '\\' && q !== '`') { i += 2; continue; }
      if (sql[i] === q) {
        if (sql[i + 1] === q) { i += 2; continue; } // comilla duplicada = escapada
        cerrada = true;
        i++;
        break;
      }
      i++;
    }
    if (!cerrada) rechazar('comillas sin cerrar');
    masked += ' ? ';
    continue;
  }
  masked += c;
  i++;
}

// 2) Una sola sentencia (se tolera un ';' final).
let s = masked.trim().replace(/;\s*$/, '');
if (s.includes(';')) rechazar('solo se permite una sentencia por consulta');

// 3) Comentarios ejecutables de MySQL (/*! ... */ y /*+ ... */).
if (/\/\*[!+]/.test(s)) rechazar('comentarios ejecutables /*! */ no permitidos');

// 4) Debe empezar con una sentencia de lectura (un comentario inicial hace fallar la regla a proposito).
if (!/^(select|show|describe|desc|explain|with)\b/i.test(s)) {
  rechazar('solo SELECT / SHOW / DESCRIBE / EXPLAIN / WITH');
}

// 5) Palabras prohibidas fuera de literales. Se neutralizan usos legitimos antes de buscar.
let t = s
  .replace(/\bshow\s+create\b/gi, 'show')            // SHOW CREATE TABLE
  .replace(/\bcharacter\s+set\b/gi, ' ')             // CAST(.. CHAR CHARACTER SET ..)
  .replace(/\b(insert|replace)\s*\(/gi, ' fn(');     // funciones INSERT()/REPLACE()

const prohibidas = [
  'insert', 'replace', 'update', 'delete', 'drop', 'alter', 'create', 'truncate', 'grant', 'revoke',
  'call', 'set', 'load', 'lock', 'unlock', 'handler', 'rename', 'do', 'kill', 'shutdown', 'install',
  'uninstall', 'flush', 'reset', 'purge', 'optimize', 'repair', 'into', 'outfile', 'dumpfile',
  'load_file', 'sleep', 'benchmark', 'get_lock', 'release_lock',
];
const re = new RegExp('\\b(' + prohibidas.join('|') + ')\\b', 'i');
const m = t.match(re);
if (m) rechazar('palabra no permitida: ' + m[1].toUpperCase());

process.exit(0);
