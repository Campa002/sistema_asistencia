-- =====================================================================
-- sql/updates.sql — Migraciones idempotentes del Sistema de Asistencia
-- =====================================================================
--
-- Se puede correr las veces que haga falta sobre la base actual (o sobre
-- una base nueva creada con database.sql + seed.sql) sin perder datos:
-- cada cambio comprueba antes si ya está aplicado.
--
-- Cómo aplicarlo:
--   * phpMyAdmin: seleccionar la base eest_asistencia → Importar → este archivo.
--   * Consola:    mysql -u USUARIO -p eest_asistencia < sql/updates.sql
--
-- Compatible con MariaDB 10.4+ y MySQL 5.7+/8: no usa "ADD COLUMN IF NOT
-- EXISTS" (que MySQL no soporta); en su lugar arma el ALTER solo si la
-- columna/índice no existe, consultando information_schema.
--
-- Las secciones "DIAGNÓSTICO" solo LEEN datos: listan casos a revisar a
-- mano y no modifican nada.
-- =====================================================================

-- ---------------------------------------------------------------------
-- 1.1 Primer acceso seguro
-- ---------------------------------------------------------------------
-- usuarios.intentos_codigo: cantidad de intentos fallidos con el código de
-- primer acceso del Padre/Tutor. Al llegar a 5 el código se invalida y el
-- Directivo tiene que generar uno nuevo (evita adivinar el código de 6
-- dígitos por fuerza bruta, aunque se borren las cookies). El código en sí
-- se guarda hasheado en usuarios.token_recuperacion (columna existente) y
-- su vencimiento en usuarios.token_expiracion (columna existente).
SET @sql := (SELECT IF(COUNT(*) = 0,
    'ALTER TABLE usuarios ADD COLUMN intentos_codigo TINYINT UNSIGNED NOT NULL DEFAULT 0 COMMENT ''Intentos fallidos del código de primer acceso'' AFTER token_expiracion',
    'SELECT 1')
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'usuarios' AND COLUMN_NAME = 'intentos_codigo');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
