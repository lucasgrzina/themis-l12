-- =============================================================================
-- Campo "activo" en usuarios (baja logica)
-- -----------------------------------------------------------------------------
-- Permite marcar usuarios que ya no trabajan en el estudio como inactivos sin
-- borrarlos, para conservar el historial. Es independiente de "visible".
--
-- Efectos de la baja logica (activo = 0):
--   * No aparece como seleccionable en los combos de asignacion de nuevos
--     requerimientos/tramites (si sigue disponible en filtros de informes).
--   * No puede iniciar sesion ni renovar su token.
--   * En el listado se ve solo si se filtra por "Inactivos" o "Todos".
--
-- La columna se crea NOT NULL DEFAULT 1, por lo que todos los usuarios
-- existentes quedan activos automaticamente.
--
-- Idempotente: se puede correr varias veces sin error (verifica si la columna
-- ya existe). No hardcodea IDs.
-- Uso: seleccionar la base (USE <base>;) y ejecutar este script.
-- =============================================================================

SET @col_exists := (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'users'
      AND COLUMN_NAME = 'activo'
);

SET @ddl := IF(@col_exists = 0,
    'ALTER TABLE users ADD COLUMN activo TINYINT(1) NOT NULL DEFAULT 1',
    'SELECT ''La columna users.activo ya existe'' AS info');

PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Verificacion ----------------------------------------------------------------
SELECT
    COUNT(*)                          AS total_usuarios,
    SUM(activo = 1)                   AS activos,
    SUM(activo = 0)                   AS inactivos
FROM users;
