-- =====================================================================
-- Sistema de Gestión de Asistencia - EEST N°1 "Eduardo Ader"
-- actualizacion_2026_12.sql: cambios de diciembre de 2026
-- =====================================================================
--
-- Para una base YA INSTALADA (con sus datos): aplica los cambios de
-- estructura y de datos sin reimportar sql/eest_asistencia.sql, que ya
-- los trae incluidos. Una instalación nueva no necesita este archivo.
--
-- Cómo aplicarlo:
--   phpMyAdmin: elegir la base eest_asistencia → Importar → este archivo.
--   Consola:    mysql -u root eest_asistencia < sql/actualizacion_2026_12.sql
--
-- Se puede correr más de una vez: cada paso se saltea si ya está hecho.
-- Hacer una copia de la base antes de aplicarlo.
-- =====================================================================

SET NAMES utf8mb4;

-- ---------------------------------------------------------------------
-- 1. Contraseñas demo: de "password" a "1234"
-- ---------------------------------------------------------------------
-- Todas las cuentas que tenían la contraseña "password" (los dos hashes
-- conocidos de esa contraseña) pasan a tener "1234". Las cuentas que ya
-- cambiaron su contraseña no se tocan.
UPDATE usuarios
   SET password_hash = '$2y$10$UqDwKLqW6aQ/HM9vo0cKNeQnl8yvDtnQRiy83RRCsU1VbjSLgnKm2',
       updated_at = updated_at
 WHERE password_hash IN (
       '$2y$10$Z.E6KprO578jArO26Y4G5uQlmb8AXa9jeH6I4gQCy/S.nMm6gXgqe',
       '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi'
 );

-- ---------------------------------------------------------------------
-- 2. Materias: la columna "codigo" pasa a llamarse "abreviatura"
-- ---------------------------------------------------------------------
-- Se renombra solo si todavía existe "codigo" (MySQL 8 no admite
-- CHANGE COLUMN IF EXISTS, por eso se arma la sentencia a mano).
SET @existe := (SELECT COUNT(*) FROM information_schema.columns
                 WHERE table_schema = DATABASE() AND table_name = 'materias' AND column_name = 'codigo');
SET @sql := IF(@existe > 0,
    'ALTER TABLE materias CHANGE COLUMN codigo abreviatura varchar(20) DEFAULT NULL COMMENT ''Abreviatura de la materia (MAT, PROG, etc.)''',
    'DO 0');
PREPARE paso FROM @sql;
EXECUTE paso;
DEALLOCATE PREPARE paso;
