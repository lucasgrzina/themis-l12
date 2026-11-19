-- =============================================================================
-- Rol "Superadmin"
-- -----------------------------------------------------------------------------
-- Crea el rol Superadmin y le asigna TODOS los permisos existentes.
-- Superadmin reemplaza en jerarquia al rol Administrador: pasa a ser el rol tope
-- del sistema (el unico que siempre tiene todos los permisos).
--
-- CONVENCION a futuro: todo permiso NUEVO se vincula directo a Superadmin
-- (no a Administrador). Ademas, este script es RE-EJECUTABLE: al correrlo de
-- nuevo engancha a Superadmin cualquier permiso que se haya agregado despues.
-- Conviene correrlo como ULTIMO paso de cada despliegue de permisos.
--
-- NO modifica los permisos de Administrador ni de ningun otro rol.
-- Idempotente: se puede correr varias veces sin duplicar.
-- Uso: seleccionar la base (USE <base>;) y ejecutar este script.
-- =============================================================================

-- 1) Crear el rol Superadmin si no existe ------------------------------------
INSERT INTO roles (name, guard_name, created_at, updated_at)
SELECT 'Superadmin', 'web', NOW(), NOW()
FROM DUAL
WHERE NOT EXISTS (
    SELECT 1 FROM roles WHERE name = 'Superadmin' AND guard_name = 'web'
);

-- 2) Vincular TODOS los permisos (del guard web) a Superadmin -----------------
INSERT INTO role_has_permissions (permission_id, role_id)
SELECT p.id, r.id
FROM permissions p
JOIN roles r ON r.name = 'Superadmin' AND r.guard_name = 'web'
WHERE p.guard_name = 'web'
  AND NOT EXISTS (
      SELECT 1 FROM role_has_permissions rhp
      WHERE rhp.permission_id = p.id AND rhp.role_id = r.id
  );

-- 3) Verificacion: Superadmin debe quedar con el total de permisos web --------
SELECT r.id AS role_id, r.name,
       (SELECT COUNT(*) FROM role_has_permissions rhp WHERE rhp.role_id = r.id) AS permisos_asignados,
       (SELECT COUNT(*) FROM permissions WHERE guard_name = 'web')              AS total_permisos_web
FROM roles r
WHERE r.name = 'Superadmin' AND r.guard_name = 'web';
