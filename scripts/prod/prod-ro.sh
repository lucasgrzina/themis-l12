#!/usr/bin/env bash
# Acceso de SOLO LECTURA al servidor de produccion de Themis.
# Es la UNICA puerta que usa el agente `prod-readonly`. Ver scripts/prod/README.md.
#
# Uso:  bash scripts/prod/prod-ro.sh <subcomando> [args]
#
#   ping                          prueba de conexion SSH + credencial MySQL RO
#   info                          disco, uptime, commit desplegado
#   sql "<SELECT ...>" [opciones] consulta de solo lectura
#         --tabla                 salida en formato tabla (por defecto TSV)
#         --out nombre            guarda TODO el resultado en prod-data/consultas/<nombre>.tsv
#         --max N                 filas a mostrar por pantalla (def. 200)
#   sql -f archivo.sql [...]      igual, leyendo el SQL de un archivo local
#   tablas                        lista de tablas con filas aprox. y tamano
#   describe <tabla>              columnas de una tabla
#   dump [--tablas a,b] [--sin-datos] [--gz]
#                                 mysqldump a prod-data/dumps/ (verificado)
#   log [N]                       ultimas N lineas (def. 100, max 500) del laravel.log
#   ls <ruta-relativa>            lista un directorio de la app
#   cat <ruta-relativa> [bytes]   muestra un archivo de texto de la app (max 200000 bytes)
#
# Nada de esto escribe en el servidor. La BD se accede con el usuario `themis_ro`
# (solo SELECT/SHOW VIEW) y la sesion se abre en modo READ ONLY.

set -euo pipefail

HOST="${THEMIS_PROD_HOST:-ubuntu@168.205.94.185}"
KEY="${THEMIS_PROD_KEY:-C:\\AmazonKeys\\baehost.ppk}"
APP="/var/www/html/themis"
DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
ROOT="$(cd "$DIR/../.." && pwd)"
OUT_DIR="$ROOT/prod-data"

die() { echo "ERROR: $*" >&2; exit 1; }

# Ejecuta un comando remoto. stdin se pasa tal cual (se usa para el SQL).
remote() { plink -batch -i "$KEY" "$HOST" "$1"; }

# Fragmentos remotos (comillas simples a proposito: $HOME se expande en el servidor).
R_CNF_CHECK='test -r "$HOME/.themis_ro.cnf" || { echo "Falta ~/.themis_ro.cnf en prod: ejecutar scripts/prod/setup-ro-user.sh (ver README)" >&2; exit 4; }'
R_MYSQL='mysql --defaults-extra-file="$HOME/.themis_ro.cnf" --default-character-set=utf8mb4 --init-command="SET SESSION TRANSACTION READ ONLY"'

# Prefijo de sesion que se antepone al SQL (limita a 60 s cada SELECT).
SQL_PREAMBLE='SET SESSION MAX_EXECUTION_TIME=60000;'

validar_relativa() {
  local p="$1"
  [[ "$p" =~ ^[A-Za-z0-9._/@+-]+$ ]]            || die "ruta invalida (solo A-Z a-z 0-9 . _ / @ + -): $p"
  [[ "$p" != /* ]]                              || die "la ruta debe ser relativa a $APP"
  [[ "$p" != *..* ]]                            || die "no se permite '..'"
  if [[ "$p" =~ (^|/)\.env || "$p" =~ (^|/)\.git(/|$) || "$p" =~ \.(key|pem|ppk|p12|pfx)$ || "$p" =~ (^|/)id_(rsa|ed25519) ]]; then
    die "ruta bloqueada por contener secretos: $p"
  fi
}

cmd_ping() {
  remote 'echo "ssh ok: $(whoami)@$(hostname)"; '"$R_CNF_CHECK"'; echo "SELECT CONCAT(\"mysql ok: \", CURRENT_USER(), \" db=\", DATABASE());" | '"$R_MYSQL"' --batch --skip-column-names' </dev/null
}

cmd_info() {
  remote 'uptime; df -h / | tail -1; echo "--- commit desplegado:"; git -c safe.directory='"$APP"' -C '"$APP"' log -1 --format="%h %ad %s" --date=short 2>&1; echo "--- estado de la BD:"; '"$R_CNF_CHECK"'; echo "SELECT VERSION(), NOW(), @@global.time_zone;" | '"$R_MYSQL"' --batch' </dev/null
}

cmd_sql() {
  local sql="" tabla=0 out="" max=200
  while [[ $# -gt 0 ]]; do
    case "$1" in
      -f)      [[ -n "${2:-}" && -f "$2" ]] || die "-f requiere un archivo existente"; sql="$(cat "$2")"; shift 2 ;;
      --tabla) tabla=1; shift ;;
      --out)   out="${2:-}"; [[ "$out" =~ ^[A-Za-z0-9._-]+$ ]] || die "--out: nombre invalido"; shift 2 ;;
      --max)   max="${2:-}"; [[ "$max" =~ ^[0-9]+$ ]] || die "--max debe ser numerico"; shift 2 ;;
      *)       [[ -z "$sql" ]] || die "argumento inesperado: $1"; sql="$1"; shift ;;
    esac
  done
  [[ -n "$sql" ]] || die "falta la consulta SQL"

  printf '%s' "$sql" | node "$DIR/sql-guard.js" || exit 1

  local flags="--batch"
  [[ $tabla -eq 1 ]] && flags="--table"

  local tmp; tmp="$(mktemp)"
  trap "rm -f '$tmp'" EXIT
  { printf '%s\n' "$SQL_PREAMBLE"; printf '%s\n' "$sql"; } | remote "$R_CNF_CHECK; $R_MYSQL $flags" >"$tmp"

  local total; total="$(wc -l <"$tmp" | tr -d ' ')"
  if [[ -n "$out" ]]; then
    mkdir -p "$OUT_DIR/consultas"
    local dest="$OUT_DIR/consultas/$out.tsv"
    cp "$tmp" "$dest"
    head -n 20 "$tmp"
    echo "[guardado completo: $dest ($total lineas incl. encabezado)]" >&2
  else
    head -n "$((max + 1))" "$tmp"
    if (( total > max + 1 )); then
      echo "[mostradas $((max + 1)) de $total lineas; usar --out nombre para guardar todo]" >&2
    fi
  fi
}

cmd_tablas() {
  cmd_sql "SELECT table_name, table_rows AS filas_aprox, ROUND((data_length+index_length)/1024/1024,1) AS mb FROM information_schema.tables WHERE table_schema = DATABASE() ORDER BY table_name" --max 1000
}

cmd_describe() {
  local t="${1:-}"
  [[ "$t" =~ ^[A-Za-z0-9_]+$ ]] || die "nombre de tabla invalido"
  cmd_sql "DESCRIBE \`$t\`" --tabla
}

cmd_dump() {
  local tablas="" sindatos="" gz=0
  while [[ $# -gt 0 ]]; do
    case "$1" in
      --tablas)     tablas="${2:-}"; [[ "$tablas" =~ ^[A-Za-z0-9_,]+$ ]] || die "--tablas: lista invalida"; tablas="${tablas//,/ }"; shift 2 ;;
      --sin-datos)  sindatos="--no-data"; shift ;;
      --gz)         gz=1; shift ;;
      *)            die "opcion desconocida: $1" ;;
    esac
  done
  mkdir -p "$OUT_DIR/dumps"
  local ts; ts="$(date +%Y%m%d_%H%M%S)"
  local base="$OUT_DIR/dumps/themis_prod_${ts}"
  [[ -n "$tablas" ]] && base="${base}_parcial"
  [[ -n "$sindatos" ]] && base="${base}_estructura"
  local part="${base}.sql.gz.part"

  echo "Dump de prod -> ${base}.sql$([[ $gz -eq 1 ]] && echo .gz)" >&2
  # --single-transaction: lectura consistente sin bloquear tablas. --skip-triggers/rutinas: el usuario RO no los necesita.
  remote 'set -o pipefail; '"$R_CNF_CHECK"'; DB=$(sed -n "s/^database *= *//p" "$HOME/.themis_ro.cnf" | head -1); [ -n "$DB" ] || { echo "falta database= en ~/.themis_ro.cnf" >&2; exit 5; }; mysqldump --defaults-extra-file="$HOME/.themis_ro.cnf" --single-transaction --quick --no-tablespaces --skip-triggers --set-gtid-purged=OFF --default-character-set=utf8mb4 '"$sindatos"' "$DB" '"$tablas"' | gzip -c' </dev/null >"$part"

  [[ -s "$part" ]] || { rm -f "$part"; die "el dump salio vacio (ver error de mysqldump arriba)"; }
  gzip -t "$part" || { rm -f "$part"; die "el dump llego corrupto (gzip -t fallo); se descarto"; }
  if [[ $gz -eq 1 ]]; then
    mv "$part" "${base}.sql.gz"
    ls -lh "${base}.sql.gz" >&2
  else
    gzip -dc "$part" >"${base}.sql"; rm -f "$part"
    grep -q -- '-- Dump completed' "${base}.sql" || { rm -f "${base}.sql"; die "el dump no termina con '-- Dump completed' (incompleto); se descarto"; }
    ls -lh "${base}.sql" >&2
  fi
  echo "OK dump verificado." >&2
}

cmd_log() {
  local n="${1:-100}"
  [[ "$n" =~ ^[0-9]+$ ]] || die "N debe ser numerico"
  (( n > 500 )) && n=500
  remote 'f=$(ls -t '"$APP"'/storage/logs/*.log 2>/dev/null | head -1); [ -n "$f" ] || { echo "sin logs"; exit 0; }; echo "== $f"; tail -n '"$n"' "$f"' </dev/null
}

cmd_ls() {
  local p="${1:-.}"
  [[ "$p" == "." ]] || validar_relativa "$p"
  remote 'p=$(realpath -e -- '"$APP/$p"') && case "$p" in '"$APP"'|'"$APP"'/*) ls -la --time-style=long-iso -- "$p" ;; *) echo "fuera de la app" >&2; exit 3 ;; esac' </dev/null
}

cmd_cat() {
  local p="${1:-}" max="${2:-200000}"
  [[ -n "$p" ]] || die "falta la ruta"
  validar_relativa "$p"
  [[ "$max" =~ ^[0-9]+$ ]] || die "bytes debe ser numerico"
  (( max > 200000 )) && max=200000
  remote 'p=$(realpath -e -- '"$APP/$p"') && case "$p" in '"$APP"'/*) ;; *) echo "fuera de la app" >&2; exit 3 ;; esac; case "$p" in */.env*|*/.git/*|*.key|*.pem|*.ppk) echo "bloqueado" >&2; exit 3 ;; esac; [ -f "$p" ] || { echo "no es un archivo" >&2; exit 3; }; head -c '"$max"' -- "$p"' </dev/null
}

sub="${1:-}"; shift || true
case "$sub" in
  ping)     cmd_ping ;;
  info)     cmd_info ;;
  sql)      cmd_sql "$@" ;;
  tablas)   cmd_tablas ;;
  describe) cmd_describe "$@" ;;
  dump)     cmd_dump "$@" ;;
  log)      cmd_log "$@" ;;
  ls)       cmd_ls "$@" ;;
  cat)      cmd_cat "$@" ;;
  *)        sed -n '2,28p' "${BASH_SOURCE[0]}" | sed 's/^# \{0,1\}//'; exit 2 ;;
esac
