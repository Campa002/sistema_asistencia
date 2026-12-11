-- =====================================================================
-- Sistema de Gestión de Asistencia - EEST N°1 "Eduardo Ader"
-- actualizacion_2026_12c.sql: tercera tanda de cambios de diciembre de 2026
-- =====================================================================
--
-- Para una base YA INSTALADA (con sus datos): aplica los cambios de
-- estructura y de datos sin reimportar sql/eest_asistencia.sql, que ya
-- los trae incluidos. Una instalación nueva no necesita este archivo.
-- Va DESPUÉS de sql/actualizacion_2026_12.sql y de
-- sql/actualizacion_2026_12b.sql.
--
-- Cómo aplicarlo:
--   phpMyAdmin: elegir la base eest_asistencia → Importar → este archivo.
--   Consola:    mysql -u root eest_asistencia < sql/actualizacion_2026_12c.sql
--
-- Se puede correr más de una vez: cada paso se saltea si ya está hecho.
-- Hacer una copia de la base antes de aplicarlo.
-- =====================================================================

SET NAMES utf8mb4;

-- ---------------------------------------------------------------------
-- 1. Sin "Ausente con presente": una llegada tarde es siempre llegada tarde
-- ---------------------------------------------------------------------
-- Ya no hay margen de 15 minutos ni estado "ausente con presente". Las
-- tomas guardadas con ese estado pasan a "llegada tarde" (conservan la
-- hora de llegada y los minutos de atraso) y sus faltas se recalculan.

-- 1.a Faltas del día de los bloques que tenían un "ausente con presente".
-- El detalle del cálculo de cada fila de resumen_asistencia_diaria lista
-- los estados del bloque ("Turno principal (mañana), turno único —
-- primera_hora: ... | segunda_hora: ..."), así que se recalcula desde ahí
-- con las mismas reglas de CalculadoraFaltas::calcularTurno():
--   - ausente y justificado suman 1, retirado anticipado 0,5 y las
--     llegadas tarde 0,25 una sola vez por bloque;
--   - 1ra hora presente (o llegada tarde) y 2da ausente = 0,5 (o 0,75);
--   - tope 0,5 por bloque en un día de doble turno y 1 en turno único.
-- Solo toca las filas que todavía nombran ese estado: al correrlo otra
-- vez no encuentra ninguna.
DROP TEMPORARY TABLE IF EXISTS tmp_resumen_ap;
CREATE TEMPORARY TABLE tmp_resumen_ap AS
SELECT id,
       detalle,
       IF(detalle LIKE '%, doble turno%', 0.5, 1.0) AS tope,
       IF(LOCATE('primera_hora: ', lista) > 0,
          SUBSTRING_INDEX(SUBSTRING_INDEX(lista, 'primera_hora: ', -1), ' | ', 1), '') AS primera,
       IF(LOCATE('segunda_hora: ', lista) > 0,
          SUBSTRING_INDEX(SUBSTRING_INDEX(lista, 'segunda_hora: ', -1), ' | ', 1), '') AS segunda,
       (CHAR_LENGTH(lista) - CHAR_LENGTH(REPLACE(lista, 'ausente', ''))) / CHAR_LENGTH('ausente')
     + (CHAR_LENGTH(lista) - CHAR_LENGTH(REPLACE(lista, 'justificado', ''))) / CHAR_LENGTH('justificado')
     + 0.5 * (CHAR_LENGTH(lista) - CHAR_LENGTH(REPLACE(lista, 'retirado_anticipado', ''))) / CHAR_LENGTH('retirado_anticipado')
     + IF(LOCATE('llegada_tarde', lista) > 0, 0.25, 0) AS suma
  FROM (SELECT id,
               REPLACE(detalle_calculo, 'ausente_con_presente', 'llegada_tarde') AS detalle,
               SUBSTRING_INDEX(REPLACE(detalle_calculo, 'ausente_con_presente', 'llegada_tarde'), ' — ', -1) AS lista
          FROM resumen_asistencia_diaria
         WHERE detalle_calculo LIKE '%ausente_con_presente%') r;

UPDATE resumen_asistencia_diaria rad
  JOIN tmp_resumen_ap t ON t.id = rad.id
   SET rad.faltas_total = ROUND(LEAST(t.tope,
         IF((t.primera <> '' AND (REPLACE(REPLACE(t.primera, 'presente', ''), ', ', '') = ''
                               OR REPLACE(REPLACE(t.primera, 'llegada_tarde', ''), ', ', '') = ''))
            AND t.segunda <> '' AND REPLACE(REPLACE(t.segunda, 'ausente', ''), ', ', '') = '',
            IF(REPLACE(REPLACE(t.primera, 'presente', ''), ', ', '') = '', 0, 0.25) + 0.5,
            t.suma)), 2),
       rad.detalle_calculo = t.detalle,
       rad.updated_at = NOW();

DROP TEMPORARY TABLE IF EXISTS tmp_resumen_ap;

-- 1.b Las tomas y el historial de cambios pasan a "llegada tarde". Se
-- conserva updated_at de cada detalle para que no se vuelva a avisar a
-- los tutores por llegadas tarde viejas.
UPDATE detalles_asistencia
   SET estado = 'llegada_tarde', updated_at = updated_at
 WHERE estado = 'ausente_con_presente';

UPDATE historial_cambios_asistencia
   SET estado_anterior = 'llegada_tarde'
 WHERE estado_anterior = 'ausente_con_presente';

UPDATE historial_cambios_asistencia
   SET estado_nuevo = 'llegada_tarde'
 WHERE estado_nuevo = 'ausente_con_presente';

-- 1.c Se quita el valor de las columnas de estado (cada una se saltea si
-- ya no lo tiene).
SET @existe := (SELECT COUNT(*) FROM information_schema.columns
                 WHERE table_schema = DATABASE() AND table_name = 'detalles_asistencia'
                   AND column_name = 'estado' AND column_type LIKE '%ausente_con_presente%');
SET @sql := IF(@existe > 0,
  'ALTER TABLE detalles_asistencia MODIFY estado ENUM(''presente'',''ausente'',''llegada_tarde'',''justificado'',''retirado_anticipado'') NOT NULL DEFAULT ''ausente''',
  'DO 0');
PREPARE paso FROM @sql;
EXECUTE paso;
DEALLOCATE PREPARE paso;

SET @existe := (SELECT COUNT(*) FROM information_schema.columns
                 WHERE table_schema = DATABASE() AND table_name = 'historial_cambios_asistencia'
                   AND column_name = 'estado_anterior' AND column_type LIKE '%ausente_con_presente%');
SET @sql := IF(@existe > 0,
  'ALTER TABLE historial_cambios_asistencia MODIFY estado_anterior ENUM(''presente'',''ausente'',''llegada_tarde'',''justificado'',''retirado_anticipado'') DEFAULT NULL',
  'DO 0');
PREPARE paso FROM @sql;
EXECUTE paso;
DEALLOCATE PREPARE paso;

SET @existe := (SELECT COUNT(*) FROM information_schema.columns
                 WHERE table_schema = DATABASE() AND table_name = 'historial_cambios_asistencia'
                   AND column_name = 'estado_nuevo' AND column_type LIKE '%ausente_con_presente%');
SET @sql := IF(@existe > 0,
  'ALTER TABLE historial_cambios_asistencia MODIFY estado_nuevo ENUM(''presente'',''ausente'',''llegada_tarde'',''justificado'',''retirado_anticipado'') NOT NULL',
  'DO 0');
PREPARE paso FROM @sql;
EXECUTE paso;
DEALLOCATE PREPARE paso;

-- 1.d Los avisos de llegada tarde ya enviados a los tutores con el texto
-- del margen de 15 minutos quedan como cualquier llegada tarde:
-- "Llegada tarde: <nombre>" / "<nombre> llegó tarde a las HH:MM (N min
-- tarde) a <materia> el <fecha>."
UPDATE notificaciones
   SET titulo = CONCAT('Llegada tarde: ', SUBSTRING(titulo, CHAR_LENGTH('Llegada tarde (más de 15 min): ') + 1)),
       contenido = REPLACE(
         CONCAT(SUBSTRING_INDEX(contenido, ' llegó', 1), ' llegó tarde',
                SUBSTRING(contenido, CHAR_LENGTH(SUBSTRING_INDEX(contenido, ' llegó', 1)) + CHAR_LENGTH(' llegó') + 1)),
         '. Superó el margen de 15 minutos: queda como ausente con presente.', '.')
 WHERE titulo LIKE 'Llegada tarde (más de 15 min): %'
   AND clave_dedup LIKE 'tarde:%';

-- 1.e Ya no existe la regla de los 15 minutos en Configuración.
DELETE FROM configuracion_sistema WHERE clave = 'regla_15_minutos';

-- ---------------------------------------------------------------------
-- 2. Avisos de faltas sin leer para alumnos y padres/tutores
-- ---------------------------------------------------------------------
-- Los avisos de 10, 20 y 28 faltas (clave_dedup "faltas:...") de los
-- alumnos y de sus padres/tutores quedan sin leer: vuelven a aparecer en
-- la campana y en la pestaña "No leídas" de Notificaciones. Los avisos
-- de los demás roles no cambian. Correrlo de nuevo vuelve a dejarlos sin
-- leer.
DELETE nl
  FROM notificaciones_leidas nl
  JOIN notificaciones n ON n.id = nl.notificacion_id
  JOIN usuarios u ON u.id = nl.usuario_id
 WHERE n.clave_dedup LIKE 'faltas:%'
   AND u.rol IN ('alumno', 'padre_tutor');
