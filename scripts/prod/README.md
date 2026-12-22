# Acceso de solo lectura a prod (agente `prod-readonly`)

Permite que un agente traiga datos de producción (dump, consultas, informes) **sin poder modificar nada**.

## Capas de seguridad (de más fuerte a más débil)

| Capa | Qué impide | Dónde |
|---|---|---|
| **Usuario MySQL `themis_ro`** con solo `SELECT, SHOW VIEW` | Que cualquier SQL escriba, aunque se cuelen todas las demás capas | Servidor (lo crea `setup-ro-user.sh`) |
| Sesión `READ ONLY` + `MAX_EXECUTION_TIME=60s` | Escrituras accidentales y consultas desbocadas | `prod-ro.sh` |
| `sql-guard.js` | SQL que no sea SELECT/SHOW/DESCRIBE/EXPLAIN/WITH, multi-sentencia, `INTO OUTFILE`, `FOR UPDATE`, etc. | local, antes de enviar |
| `prod-ro.sh` con subcomandos fijos | Comandos remotos arbitrarios; `.env`, claves y `.git` bloqueados; rutas con `..` | local |
| Hook `.claude/hooks/prod-ro-guard.js` | Que el agente use `plink/ssh/mysql` directo o escriba fuera de `prod-data/` | agente `prod-readonly` |

La clave SSH (`baehost.ppk`) sigue siendo la del usuario `ubuntu` (con sudo). Por eso el control está en el wrapper, el hook y el usuario MySQL, no en la clave. Endurecimiento opcional futuro: una clave SSH dedicada con `command="..."` en `authorized_keys` que solo admita estos subcomandos.

## Puesta en marcha (una sola vez, la hace una persona)

```bash
bash scripts/prod/setup-ro-user.sh <DB_DATABASE de prod>
bash scripts/prod/prod-ro.sh ping
```

`setup-ro-user.sh` es lo **único con escritura** del kit: crea el usuario `themis_ro`, genera la clave en el servidor y deja `~/.themis_ro.cnf` (chmod 600). Volver a correrlo rota la clave. Nada de esto se sube a git.

## Uso

El orquestador invoca al agente (`prod-readonly`). Ejemplos de pedidos:

- "Hacé un dump de prod" → `prod-data/dumps/themis_prod_<fecha>.sql`
- "¿Cuántas horas cargadas por abogado en noviembre en prod?" → consulta + resumen
- "Informe de trámites por estado con datos reales" → `prod-data/informes/...`

También se puede usar a mano: `bash scripts/prod/prod-ro.sh sql "SELECT COUNT(*) FROM clientes"`.

## Salidas

Todo cae en `prod-data/` (ignorado por git, contiene datos reales de clientes):
`dumps/`, `consultas/`, `informes/`.

Para llevar un dump a la base local: `database/scripts/actualizar_desde_prod.ps1 -Dump prod-data\dumps\<archivo>.sql`.

## Limitaciones conocidas

- El dump omite triggers y rutinas (el usuario RO no los necesita; Themis no usa).
- `sql-guard.js` rechaza `;` dentro de la consulta fuera de comillas y palabras como `SET`, `DO`, `LOCK` aunque sean nombres de columna (se pueden entrecomillar con backticks).
- Si el hook del agente no se aplicara en tu versión de Claude Code, siguen vigentes el wrapper y el usuario MySQL RO.
