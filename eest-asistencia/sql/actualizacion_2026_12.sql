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

-- ---------------------------------------------------------------------
-- 3. Sin registro público: los usuarios los crea el Admin sin contraseña
-- ---------------------------------------------------------------------
-- password_hash acepta NULL: una cuenta sin contraseña la crea el propio
-- usuario la primera vez que pone su email en el login ("Creá tu
-- contraseña").
ALTER TABLE usuarios
  MODIFY password_hash varchar(255) DEFAULT NULL COMMENT 'NULL = todavía no creó su contraseña';

-- Ya no existe el código de 6 dígitos de "Primer acceso" del Padre/Tutor.
-- Los tutores que lo estaban esperando (nunca entraron y tenían una
-- contraseña aleatoria) quedan sin contraseña: cuando su vinculación esté
-- aprobada, la crean al poner su email en el login.
UPDATE usuarios
   SET password_hash = NULL, primer_acceso = 0,
       token_recuperacion = NULL, token_expiracion = NULL, intentos_codigo = 0,
       updated_at = updated_at
 WHERE rol = 'padre_tutor' AND primer_acceso = 1 AND ultimo_acceso IS NULL;
-- Las solicitudes de alumnos que se habían registrado solos
-- (solicitudes_acceso.tipo = 'alumno') se conservan como historial. Si
-- quedó alguna pendiente, el Admin la resuelve desde Usuarios (filtro
-- Estado: Pendiente): activar la cuenta y asignarle el curso, o borrarla.

-- ---------------------------------------------------------------------
-- 4. "¿Olvidaste tu clave?": solicitudes de restablecimiento
-- ---------------------------------------------------------------------
-- pendiente → el Admin la acepta → aprobada → el usuario elige la nueva
-- contraseña → completada. Una sola pendiente por usuario (lo controla
-- models/SolicitudPassword.php).
CREATE TABLE IF NOT EXISTS solicitudes_password (
  id int(10) unsigned NOT NULL AUTO_INCREMENT,
  usuario_id int(10) unsigned NOT NULL,
  estado enum('pendiente','aprobada','completada') NOT NULL DEFAULT 'pendiente',
  creada_en timestamp NOT NULL DEFAULT current_timestamp(),
  resuelta_por int(10) unsigned DEFAULT NULL COMMENT 'Admin que aceptó la solicitud',
  resuelta_en datetime DEFAULT NULL COMMENT 'Cuándo la aceptó el Admin',
  PRIMARY KEY (id),
  KEY idx_solpass_usuario_estado (usuario_id, estado),
  KEY idx_solpass_estado (estado),
  KEY fk_solpass_resuelta_por (resuelta_por),
  CONSTRAINT fk_solpass_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE CASCADE,
  CONSTRAINT fk_solpass_resuelta_por FOREIGN KEY (resuelta_por) REFERENCES usuarios (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
