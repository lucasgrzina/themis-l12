-- =============================================================================
-- Catalogo de categorias de abogado del Time con FK
-- (equivale a la migracion 2026_11_18_000001; ABM en Sistema > Categorias de abogados (Time))
-- -----------------------------------------------------------------------------
-- 1) Crea time_categorias_abogado y la siembra con las categorias YA en uso
--    (users.categoria_abogado y time_tarifas.categoria) + Semi Sr, Sr, Director, Abono.
-- 2) users.categoria_abogado (texto)  -> users.categoria_abogado_id (FK)
--    time_tarifas.categoria (texto)   -> time_tarifas.categoria_id (FK)
--    Backfill por nombre (sin distinguir mayusculas/espacios) y se ELIMINAN las
--    columnas de texto.
-- 3) Crea modulo y permisos time-categorias-abogados:C/R/U/D -> Superadmin
--    (si el rol no existe aun, correr despues crear_rol_superadmin.sql).
--
-- IMPORTANTE: el codigo nuevo YA NO usa las columnas de texto: desplegar el codigo
-- junto con este script. Hacer backup de users y time_tarifas antes de correrlo.
-- Idempotente: si las columnas de texto ya no existen, no repite el paso 2.
-- Uso: seleccionar la base (USE <base>;) y ejecutar este script.
-- =============================================================================

-- 1) Tabla + siembra ----------------------------------------------------------
CREATE TABLE IF NOT EXISTS time_categorias_abogado (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    nombre VARCHAR(50) NOT NULL,
    created_at TIMESTAMP NULL DEFAULT NULL,
    updated_at TIMESTAMP NULL DEFAULT NULL,
    deleted_at TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP PROCEDURE IF EXISTS tmp_categorias_abogado;
DELIMITER //
CREATE PROCEDURE tmp_categorias_abogado()
BEGIN
    DECLARE tiene_users INT DEFAULT 0;
    DECLARE tiene_tarifas INT DEFAULT 0;

    SELECT COUNT(*) INTO tiene_users FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'categoria_abogado';
    SELECT COUNT(*) INTO tiene_tarifas FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'time_tarifas' AND COLUMN_NAME = 'categoria';

    -- Siembra (sin duplicar)
    INSERT INTO time_categorias_abogado (nombre, created_at, updated_at)
    SELECT c.nombre, NOW(), NOW() FROM (
        SELECT 'Semi Sr' AS nombre UNION SELECT 'Sr' UNION SELECT 'Director' UNION SELECT 'Abono'
    ) c
    WHERE NOT EXISTS (SELECT 1 FROM time_categorias_abogado t WHERE t.deleted_at IS NULL AND t.nombre = c.nombre);

    IF tiene_users > 0 THEN
        INSERT INTO time_categorias_abogado (nombre, created_at, updated_at)
        SELECT DISTINCT TRIM(u.categoria_abogado), NOW(), NOW() FROM users u
        WHERE u.categoria_abogado IS NOT NULL AND TRIM(u.categoria_abogado) <> ''
          AND NOT EXISTS (SELECT 1 FROM time_categorias_abogado t WHERE t.deleted_at IS NULL AND t.nombre = TRIM(u.categoria_abogado));
    END IF;
    IF tiene_tarifas > 0 THEN
        INSERT INTO time_categorias_abogado (nombre, created_at, updated_at)
        SELECT DISTINCT TRIM(x.categoria), NOW(), NOW() FROM time_tarifas x
        WHERE x.categoria IS NOT NULL AND TRIM(x.categoria) <> ''
          AND NOT EXISTS (SELECT 1 FROM time_categorias_abogado t WHERE t.deleted_at IS NULL AND t.nombre = TRIM(x.categoria));
    END IF;

    -- 2) Columnas FK
    IF (SELECT COUNT(*) FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'categoria_abogado_id') = 0 THEN
        ALTER TABLE users ADD COLUMN categoria_abogado_id INT UNSIGNED NULL AFTER time_level,
            ADD CONSTRAINT users_categoria_abogado_id_foreign FOREIGN KEY (categoria_abogado_id) REFERENCES time_categorias_abogado (id);
    END IF;
    IF (SELECT COUNT(*) FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'time_tarifas' AND COLUMN_NAME = 'categoria_id') = 0 THEN
        ALTER TABLE time_tarifas ADD COLUMN categoria_id INT UNSIGNED NULL AFTER cliente_id,
            ADD CONSTRAINT time_tarifas_categoria_id_foreign FOREIGN KEY (categoria_id) REFERENCES time_categorias_abogado (id);
    END IF;

    -- Backfill y baja de las columnas de texto
    IF tiene_users > 0 THEN
        UPDATE users u JOIN time_categorias_abogado c ON c.deleted_at IS NULL AND LOWER(TRIM(u.categoria_abogado)) = LOWER(c.nombre)
            SET u.categoria_abogado_id = c.id;
        ALTER TABLE users DROP COLUMN categoria_abogado;
    END IF;
    IF tiene_tarifas > 0 THEN
        UPDATE time_tarifas t JOIN time_categorias_abogado c ON c.deleted_at IS NULL AND LOWER(TRIM(t.categoria)) = LOWER(c.nombre)
            SET t.categoria_id = c.id;
        ALTER TABLE time_tarifas DROP INDEX time_tarifas_lookup_idx, DROP COLUMN categoria,
            ADD INDEX time_tarifas_lookup_idx (cliente_id, categoria_id, vigencia_desde);
    END IF;
END//
DELIMITER ;
CALL tmp_categorias_abogado();
DROP PROCEDURE tmp_categorias_abogado;

-- 3) Modulo + permisos ---------------------------------------------------------
INSERT INTO acciones_controladas (nombre, nombre_permiso, created_at, updated_at)
SELECT 'Time: Categorias de abogados', 'time-categorias-abogados', NOW(), NOW()
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM acciones_controladas WHERE nombre_permiso = 'time-categorias-abogados');

INSERT INTO permissions (name, guard_name, display_name, created_at, updated_at)
SELECT CONCAT('time-categorias-abogados:', op.c), 'web', CONCAT(op.c, ' Time: Categorias de abogados'), NOW(), NOW()
FROM (SELECT 'C' AS c UNION SELECT 'R' UNION SELECT 'U' UNION SELECT 'D') op
WHERE NOT EXISTS (
    SELECT 1 FROM permissions
    WHERE name = CONCAT('time-categorias-abogados:', op.c) AND guard_name = 'web'
);

INSERT INTO role_has_permissions (permission_id, role_id)
SELECT p.id, r.id
FROM permissions p
JOIN roles r ON r.name = 'Superadmin' AND r.guard_name = 'web'
WHERE p.name LIKE 'time-categorias-abogados:%' AND p.guard_name = 'web'
  AND NOT EXISTS (
      SELECT 1 FROM role_has_permissions rhp
      WHERE rhp.permission_id = p.id AND rhp.role_id = r.id
  );

-- 4) Verificacion --------------------------------------------------------------
SELECT c.id, c.nombre,
       (SELECT COUNT(*) FROM users u WHERE u.categoria_abogado_id = c.id) AS abogados,
       (SELECT COUNT(*) FROM time_tarifas t WHERE t.categoria_id = c.id) AS tarifas
FROM time_categorias_abogado c WHERE c.deleted_at IS NULL ORDER BY c.nombre;

SELECT p.name, GROUP_CONCAT(r.name ORDER BY r.name SEPARATOR ', ') AS roles_asignados
FROM permissions p
LEFT JOIN role_has_permissions rhp ON rhp.permission_id = p.id
LEFT JOIN roles r ON r.id = rhp.role_id
WHERE p.name LIKE 'time-categorias-abogados:%' AND p.guard_name = 'web'
GROUP BY p.name;
