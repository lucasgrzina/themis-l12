-- =============================================================================
-- Permiso "Nivel en Time" (usuarios:NT)
-- -----------------------------------------------------------------------------
-- Habilita el combo "Time: Nivel" en el alta/modificacion de usuarios.
-- Sin este permiso, el combo no se muestra: en el alta queda null y en la
-- modificacion se conserva el nivel actual del usuario.
--
-- El modulo "Usuarios" (acciones_controladas.nombre_permiso = 'usuarios') ya
-- existe en prod, por eso aca solo se crea el permiso y se asigna al rol
-- Administrador. El resto de los roles se habilitan desde el ABM de Roles.
--
-- Idempotente: se puede correr varias veces sin duplicar. No hardcodea IDs.
-- Uso: seleccionar la base (USE <base>;) y ejecutar este script.
-- =============================================================================

-- 1) Crear el permiso si no existe -------------------------------------------
INSERT INTO permissions (name, guard_name, display_name, created_at, updated_at)
SELECT 'usuarios:NT', 'web', 'Nivel en Time Usuarios', NOW(), NOW()
FROM DUAL
WHERE NOT EXISTS (
    SELECT 1 FROM permissions
    WHERE name = 'usuarios:NT' AND guard_name = 'web'
);

-- 2) Asignarlo al rol Administrador si todavia no lo tiene --------------------
INSERT INTO role_has_permissions (permission_id, role_id)
SELECT p.id, r.id
FROM permissions p
JOIN roles r ON r.name = 'Administrador' AND r.guard_name = 'web'
WHERE p.name = 'usuarios:NT' AND p.guard_name = 'web'
  AND NOT EXISTS (
      SELECT 1 FROM role_has_permissions rhp
      WHERE rhp.permission_id = p.id AND rhp.role_id = r.id
  );

-- 3) Verificacion ------------------------------------------------------------
SELECT p.id AS permission_id, p.name, p.display_name,
       GROUP_CONCAT(r.name ORDER BY r.name SEPARATOR ', ') AS roles_asignados
FROM permissions p
LEFT JOIN role_has_permissions rhp ON rhp.permission_id = p.id
LEFT JOIN roles r ON r.id = rhp.role_id
WHERE p.name = 'usuarios:NT' AND p.guard_name = 'web'
GROUP BY p.id, p.name, p.display_name;
