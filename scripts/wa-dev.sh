#!/usr/bin/env bash
#
# wa-dev.sh — Levanta el entorno de desarrollo de WhatsApp para Themis:
#   1. Túnel cloudflared hacia el vhost de Laragon (URL pública para el webhook de Meta).
#   2. Re-registra el webhook en Meta con esa URL (artisan whatsapp:webhook).
#   3. Reverb (websockets, push en vivo) con PHP 8.3.
#   4. queue:work (worker de colas) con PHP 8.3.
#
# Pensado para correr en Git Bash (Windows / Laragon). Dejá esta terminal abierta:
# Ctrl+C corta el túnel, Reverb y el worker juntos.
#
# Uso:   bash scripts/wa-dev.sh
#
set -uo pipefail

PROJ="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
VHOST="${THEMIS_VHOST:-themis-l12.test}"   # overridable: THEMIS_VHOST=otro.test bash scripts/wa-dev.sh
PORT="${THEMIS_PORT:-80}"
LOGDIR="$PROJ/storage/logs"
mkdir -p "$LOGDIR"

# --- Localizar binarios -------------------------------------------------------
PHP83="${PHP83:-}"
if [ -z "$PHP83" ]; then
  PHP83="$(ls -d /c/laragon/bin/php/php-8.3*/php.exe 2>/dev/null | head -1)"
fi
if [ -z "$PHP83" ] || [ ! -x "$PHP83" ]; then
  echo "ERROR: no encontré el binario de PHP 8.3. Definí PHP83=/ruta/a/php.exe y reintentá." >&2
  exit 1
fi

CF="$(command -v cloudflared 2>/dev/null || true)"
[ -z "$CF" ] && [ -x "/c/Program Files (x86)/cloudflared/cloudflared" ] && CF="/c/Program Files (x86)/cloudflared/cloudflared"
if [ -z "$CF" ]; then
  echo "ERROR: no encontré 'cloudflared' en el PATH." >&2
  exit 1
fi

cd "$PROJ"
echo "PHP 8.3:    $PHP83"
echo "cloudflared: $CF"
echo "vhost:       $VHOST  (puerto $PORT)"
echo

# --- Limpieza al salir --------------------------------------------------------
PIDS=()
cleanup() {
  echo
  echo "Deteniendo procesos..."
  for pid in "${PIDS[@]:-}"; do
    [ -z "$pid" ] && continue
    # En Git Bash, kill sobre el PID de msys puede dejar huerfano al .exe nativo:
    # se mata tambien por su PID de Windows.
    if [ -r "/proc/$pid/winpid" ]; then
      taskkill //F //T //PID "$(cat "/proc/$pid/winpid")" >/dev/null 2>&1
    fi
    kill "$pid" 2>/dev/null
  done
  exit 0
}
trap cleanup INT TERM

# --- 1) Túnel cloudflared -----------------------------------------------------
CF_LOG="$LOGDIR/cloudflared.log"
: > "$CF_LOG"
echo "[1/4] Iniciando túnel cloudflared..."

# trycloudflare limita la creacion de quick tunnels (HTTP 429). Se reintenta con espera.
URL=""
for intento in 1 2 3 4 5; do
  : > "$CF_LOG"
  "$CF" tunnel --url "http://localhost:$PORT" --http-host-header "$VHOST" > "$CF_LOG" 2>&1 &
  CF_PID="$!"

  for i in $(seq 1 30); do
    URL="$(grep -oE 'https://[a-z0-9-]+\.trycloudflare\.com' "$CF_LOG" | head -1)"
    [ -n "$URL" ] && break
    # Si cloudflared ya murio o informo un error de provisioning, no tiene sentido seguir esperando.
    grep -q 'provisioning failed' "$CF_LOG" && break
    kill -0 "$CF_PID" 2>/dev/null || break
    sleep 1
  done
  [ -n "$URL" ] && break

  if grep -q 'status 429' "$CF_LOG"; then
    ESPERA=$((intento * 30))
    echo "      trycloudflare limitó la creación de túneles (429). Reintento $intento/5 en ${ESPERA}s..."
    [ -r "/proc/$CF_PID/winpid" ] && taskkill //F //T //PID "$(cat "/proc/$CF_PID/winpid")" >/dev/null 2>&1
    kill "$CF_PID" 2>/dev/null
    sleep "$ESPERA"
  else
    break
  fi
done
if [ -z "$URL" ]; then
  echo "ERROR: el túnel no devolvió una URL. Revisá $CF_LOG" >&2
  PIDS+=("$CF_PID")
  cleanup
fi
PIDS+=("$CF_PID")
echo "      URL del túnel: $URL"

# --- 2) Registrar el webhook en Meta -----------------------------------------
echo "[2/4] Registrando el webhook en Meta..."
if ! "$PHP83" artisan whatsapp:webhook "$URL/api/webhooks/whatsapp"; then
  echo "ERROR: no se pudo registrar el webhook. Revisá credenciales WHATSAPP_* en .env." >&2
  cleanup
fi

# --- 3) Reverb (websockets) ---------------------------------------------------
echo "[3/4] Iniciando Reverb (websockets) en :8080..."
"$PHP83" artisan reverb:start --host=0.0.0.0 --port=8080 > "$LOGDIR/reverb.log" 2>&1 &
PIDS+=("$!")

# --- 4) Worker de colas -------------------------------------------------------
# Nota: hoy QUEUE_CONNECTION=sync procesa el webhook inline (el worker no es imprescindible),
# pero queda levantado para jobs en cola (p.ej. si se pasa a QUEUE_CONNECTION=database).
echo "[4/4] Iniciando queue:work..."
"$PHP83" artisan queue:work --tries=3 > "$LOGDIR/worker.log" 2>&1 &
PIDS+=("$!")

echo
echo "================================================================"
echo " Entorno WhatsApp listo."
echo "   Webhook:  $URL/api/webhooks/whatsapp"
echo "   Reverb:   ws://localhost:8080   (log: storage/logs/reverb.log)"
echo "   Worker:   queue:work            (log: storage/logs/worker.log)"
echo "   Túnel:    storage/logs/cloudflared.log"
echo
echo " Dejá esta terminal abierta. Ctrl+C detiene todo."
echo "================================================================"

# Mantener vivo hasta Ctrl+C.
wait
