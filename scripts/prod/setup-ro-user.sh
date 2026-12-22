#!/usr/bin/env bash
# UNICA accion con ESCRITURA de este kit. La corre una PERSONA (o el orquestador con
# aprobacion explicita), NUNCA el agente prod-readonly.
#
# Crea (o rota la clave de) el usuario MySQL `themis_ro` en prod con SOLO
# SELECT + SHOW VIEW sobre la base, y deja ~ubuntu/.themis_ro.cnf (chmod 600)
# con la credencial. La clave se genera en el servidor y no se imprime.
#
# Uso:  bash scripts/prod/setup-ro-user.sh <nombre_base_de_datos_de_prod>
#       (el nombre esta en DB_DATABASE del .env de prod)
#
# Requiere que ubuntu tenga sudo para `sudo mysql` (auth_socket de root).

set -euo pipefail

DB="${1:-}"
[[ "$DB" =~ ^[A-Za-z0-9_]+$ ]] || { echo "Uso: $0 <nombre_base_de_datos>" >&2; exit 2; }

HOST="${THEMIS_PROD_HOST:-ubuntu@168.205.94.185}"
KEY="${THEMIS_PROD_KEY:-C:\\AmazonKeys\\baehost.ppk}"

read -r -p "Se creara/rotara el usuario 'themis_ro' (SELECT, SHOW VIEW) sobre '$DB' en $HOST. Escribi SI: " r
[[ "$r" == "SI" ]] || { echo "Cancelado."; exit 1; }

plink -batch -i "$KEY" "$HOST" '
set -e
DB='"'$DB'"'
PW=$(openssl rand -base64 24 | tr -d "/+=" | cut -c1-24)
sudo mysql -e "CREATE USER IF NOT EXISTS \"themis_ro\"@\"localhost\" IDENTIFIED BY \"$PW\"; ALTER USER \"themis_ro\"@\"localhost\" IDENTIFIED BY \"$PW\"; REVOKE ALL PRIVILEGES, GRANT OPTION FROM \"themis_ro\"@\"localhost\"; GRANT SELECT, SHOW VIEW ON \`$DB\`.* TO \"themis_ro\"@\"localhost\"; FLUSH PRIVILEGES;"
umask 077
printf "[client]\nuser=themis_ro\npassword=%s\nhost=localhost\n[mysql]\ndatabase=%s\n" "$PW" "$DB" > "$HOME/.themis_ro.cnf"
chmod 600 "$HOME/.themis_ro.cnf"
echo "--- privilegios de themis_ro:"
sudo mysql -e "SHOW GRANTS FOR \"themis_ro\"@\"localhost\""
echo "--- prueba de login:"
mysql --defaults-extra-file="$HOME/.themis_ro.cnf" -e "SELECT CURRENT_USER() AS usuario, DATABASE() AS base"
' </dev/null
echo "Listo. Verificar con: bash scripts/prod/prod-ro.sh ping"
