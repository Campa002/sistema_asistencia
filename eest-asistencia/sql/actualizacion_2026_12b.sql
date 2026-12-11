-- =====================================================================
-- Sistema de Gestión de Asistencia - EEST N°1 "Eduardo Ader"
-- actualizacion_2026_12b.sql: segunda tanda de cambios de diciembre de 2026
-- =====================================================================
--
-- Para una base YA INSTALADA (con sus datos): aplica los cambios de
-- estructura y de datos sin reimportar sql/eest_asistencia.sql, que ya
-- los trae incluidos. Una instalación nueva no necesita este archivo.
-- Va DESPUÉS de sql/actualizacion_2026_12.sql.
--
-- Cómo aplicarlo:
--   phpMyAdmin: elegir la base eest_asistencia → Importar → este archivo.
--   Consola:    mysql -u root eest_asistencia < sql/actualizacion_2026_12b.sql
--
-- Se puede correr más de una vez: cada paso se saltea si ya está hecho.
-- Hacer una copia de la base antes de aplicarlo.
-- =====================================================================

SET NAMES utf8mb4;

-- ---------------------------------------------------------------------
-- 1. Las 20 faltas son un segundo aviso, sin actas de inasistencia
-- ---------------------------------------------------------------------
-- El umbral alerta_faltas_acta (20) avisa igual que el de 10: a los
-- tutores vinculados, al alumno y a los preceptores del curso, con
-- prioridad normal. La Dirección ya no lo recibe (sí el de 28). La clave
-- conserva su nombre; cambia solo la descripción.
UPDATE configuracion_sistema
   SET descripcion = 'Faltas para el segundo aviso de inasistencias'
 WHERE clave = 'alerta_faltas_acta';

UPDATE configuracion_sistema
   SET descripcion = 'Faltas para el primer aviso de inasistencias (tutor, alumno y preceptores)'
 WHERE clave = 'alerta_faltas_aviso';

-- Las alertas de 20 ya enviadas a la Dirección se borran (sus lecturas se
-- borran solas por la clave foránea).
DELETE FROM notificaciones
 WHERE titulo LIKE 'Alerta de inasistencias para acta formal:%'
   AND usuario_destino_id IN (SELECT id FROM usuarios WHERE rol = 'directivo');

-- Las del resto de los destinatarios pasan al texto del aviso:
-- "Aviso de inasistencias: <nombre>" / "<nombre> lleva X faltas en el
-- ciclo <año> (se alcanzó el aviso de 20)."
UPDATE notificaciones
   SET contenido = CONCAT(
         SUBSTRING(titulo, CHAR_LENGTH('Alerta de inasistencias para acta formal: ') + 1),
         ' lleva ', SUBSTRING_INDEX(SUBSTRING_INDEX(contenido, '(total: ', -1), ')', 1),
         ' faltas en el ciclo ', SUBSTRING_INDEX(SUBSTRING_INDEX(contenido, ' en el ciclo ', -1), ' ', 1),
         ' (se alcanzó el aviso de ', SUBSTRING_INDEX(clave_dedup, ':', -1), ').'),
       titulo = CONCAT('Aviso de inasistencias: ',
         SUBSTRING(titulo, CHAR_LENGTH('Alerta de inasistencias para acta formal: ') + 1)),
       prioridad = 'normal'
 WHERE titulo LIKE 'Alerta de inasistencias para acta formal:%'
   AND contenido LIKE '%(total: %'
   AND clave_dedup LIKE 'faltas:%';

-- Ya no se registran actas de inasistencia.
DROP TABLE IF EXISTS actas_inasistencia;

-- ---------------------------------------------------------------------
-- 2. Sin cierre mensual ni Correcciones: ningún mes queda bloqueado
-- ---------------------------------------------------------------------
-- El Preceptor edita la asistencia de cualquier día hasta hoy y resuelve
-- todas las justificaciones (las de antes del mes pasado las ve marcadas
-- "fuera de término"). Los registros 'cerrada' vuelven a 'abierta'; los
-- 'modificada' y 'anulada' se conservan.
UPDATE registros_asistencia SET estado = 'abierta' WHERE estado = 'cerrada';

-- Se quita la clave foránea, el índice y la columna que unían cada
-- registro con su cierre. Cada paso se saltea si ya no existe.
SET @existe := (SELECT COUNT(*) FROM information_schema.table_constraints
                 WHERE table_schema = DATABASE() AND table_name = 'registros_asistencia'
                   AND constraint_name = 'fk_ra_cierre' AND constraint_type = 'FOREIGN KEY');
SET @sql := IF(@existe > 0, 'ALTER TABLE registros_asistencia DROP FOREIGN KEY fk_ra_cierre', 'DO 0');
PREPARE paso FROM @sql;
EXECUTE paso;
DEALLOCATE PREPARE paso;

SET @existe := (SELECT COUNT(*) FROM information_schema.statistics
                 WHERE table_schema = DATABASE() AND table_name = 'registros_asistencia' AND index_name = 'idx_cierre_mensual');
SET @sql := IF(@existe > 0, 'ALTER TABLE registros_asistencia DROP INDEX idx_cierre_mensual', 'DO 0');
PREPARE paso FROM @sql;
EXECUTE paso;
DEALLOCATE PREPARE paso;

SET @existe := (SELECT COUNT(*) FROM information_schema.columns
                 WHERE table_schema = DATABASE() AND table_name = 'registros_asistencia' AND column_name = 'cierre_mensual_id');
SET @sql := IF(@existe > 0, 'ALTER TABLE registros_asistencia DROP COLUMN cierre_mensual_id', 'DO 0');
PREPARE paso FROM @sql;
EXECUTE paso;
DEALLOCATE PREPARE paso;

SET @existe := (SELECT COUNT(*) FROM information_schema.columns
                 WHERE table_schema = DATABASE() AND table_name = 'registros_asistencia' AND column_name = 'cerrado_en');
SET @sql := IF(@existe > 0, 'ALTER TABLE registros_asistencia DROP COLUMN cerrado_en', 'DO 0');
PREPARE paso FROM @sql;
EXECUTE paso;
DEALLOCATE PREPARE paso;

-- El estado 'cerrada' deja de existir.
ALTER TABLE registros_asistencia
  MODIFY estado enum('abierta','modificada','anulada') NOT NULL DEFAULT 'abierta';

DROP TABLE IF EXISTS cierres_mensuales;
