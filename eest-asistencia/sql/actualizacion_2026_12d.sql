-- =====================================================================
-- Sistema de Gestión de Asistencia - EEST N°1 "Eduardo Ader"
-- actualizacion_2026_12d.sql: cuarta tanda de cambios de diciembre de 2026
-- =====================================================================
--
-- Para una base YA INSTALADA (con sus datos): aplica los cambios de datos
-- sin reimportar sql/eest_asistencia.sql, que ya los trae incluidos. Una
-- instalación nueva no necesita este archivo. Va DESPUÉS de
-- sql/actualizacion_2026_12.sql, sql/actualizacion_2026_12b.sql y
-- sql/actualizacion_2026_12c.sql.
--
-- Cómo aplicarlo:
--   phpMyAdmin: elegir la base eest_asistencia → Importar → este archivo.
--   Consola:    mysql -u root eest_asistencia < sql/actualizacion_2026_12d.sql
--
-- Se puede correr más de una vez: cada paso se saltea si ya está hecho.
-- No cambia la estructura ni ninguna falta: solo textos guardados.
-- =====================================================================

SET NAMES utf8mb4;

-- ---------------------------------------------------------------------
-- 1. Sin la palabra "contraturno"
-- ---------------------------------------------------------------------
-- El detalle del cálculo de cada día nombraba "Contraturno (tarde)" al
-- bloque de clases fuera del turno principal; ahora dice "Otro turno
-- (tarde)". El cálculo no cambia. Se conserva updated_at.
UPDATE resumen_asistencia_diaria
   SET detalle_calculo = CONCAT('Otro turno (', SUBSTRING(detalle_calculo, CHAR_LENGTH('Contraturno (') + 1)),
       updated_at = updated_at
 WHERE detalle_calculo LIKE 'Contraturno (%';

-- Comunicado de los datos de demostración que nombraba el contraturno.
UPDATE notificaciones
   SET titulo = 'Horarios de taller',
       contenido = 'Desde esta semana empiezan las clases de taller. Los horarios de cada curso están publicados en el sistema.'
 WHERE titulo = 'Horarios de contraturno';
