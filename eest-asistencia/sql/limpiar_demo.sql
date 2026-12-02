-- =====================================================================
-- Sistema de Gestión de Asistencia - EEST N°1 "Eduardo Ader"
-- limpiar_demo.sql: quita los datos de demostración antes de producción
-- =====================================================================
--
-- Cuándo se usa: en el servidor de la escuela, una sola vez, DESPUÉS de
-- importar sql/eest_asistencia.sql y ANTES de que el sistema se use de
-- verdad. Nunca sobre una base con datos reales cargados: borra todos los
-- alumnos, tutores y asistencias.
--
-- Borra todo lo ficticio:
--   alumnos, padres/tutores y cuentas demo (todas salvo admin@eest1.edu.ar
--   y los preceptores de la escuela), vinculaciones, solicitudes,
--   matrículas, asistencias (registros, detalles, resúmenes, auditoría e
--   historial), justificaciones, retiros, actas, conversaciones, mensajes,
--   notificaciones y sus lecturas, reemplazos, cierres mensuales de prueba,
--   el log de actividad y el registro de backups.
--
-- Conserva lo real:
--   institución, especialidades, bloques horarios, cursos, curso_turnos,
--   materias, asignaciones_materias (horario), configuración, los
--   preceptores de la escuela (ids 999711 a 999726) con sus cursos y el
--   administrador. Por seguridad tampoco borra a ningún usuario que tenga
--   clases en asignaciones_materias, aunque no esté en esa lista.
--
-- Al administrador se le exige cambiar la contraseña en el primer ingreso
-- (la de todos sigue siendo "password" hasta que la cambien).
--
-- Se puede correr más de una vez: la segunda no encuentra nada que borrar.
-- Todo va en una sola transacción y en el orden de las claves foráneas
-- (no se desactiva FOREIGN_KEY_CHECKS).
-- =====================================================================

SET NAMES utf8mb4;
START TRANSACTION;

-- Usuarios que se conservan: el administrador, los preceptores de la
-- escuela y cualquiera que tenga clases asignadas en el horario.
DROP TEMPORARY TABLE IF EXISTS tmp_usuarios_reales;
CREATE TEMPORARY TABLE tmp_usuarios_reales (id INT UNSIGNED PRIMARY KEY);
INSERT IGNORE INTO tmp_usuarios_reales (id)
    SELECT id FROM usuarios WHERE email = 'admin@eest1.edu.ar' AND rol = 'admin';
INSERT IGNORE INTO tmp_usuarios_reales (id)
    SELECT id FROM usuarios WHERE id BETWEEN 999711 AND 999726 AND rol = 'preceptor';
INSERT IGNORE INTO tmp_usuarios_reales (id)
    SELECT DISTINCT preceptor_id FROM asignaciones_materias;

-- 1. Notificaciones y mensajería
DELETE FROM notificaciones_leidas;
DELETE FROM notificaciones;
DELETE FROM mensajes;
DELETE FROM conversacion_participantes;
DELETE FROM conversaciones;

-- 2. Asistencia y todo lo que cuelga de ella
DELETE FROM justificaciones;
DELETE FROM retiros_anticipados;
DELETE FROM historial_cambios_asistencia;
DELETE FROM auditoria_asistencias;
DELETE FROM detalles_asistencia;
DELETE FROM registros_asistencia;
DELETE FROM resumen_asistencia_diaria;
DELETE FROM actas_inasistencia;
DELETE FROM reemplazos_preceptores;
DELETE FROM cierres_mensuales;

-- 3. Alumnos, tutores y solicitudes
DELETE FROM vinculaciones;
DELETE FROM solicitudes_acceso;
DELETE FROM alumno_cursos;

-- 4. Registros técnicos de la demo
DELETE FROM log_actividad;
DELETE FROM backups_registro;

-- 5. Cuentas ficticias (y los cursos asignados a preceptores demo)
DELETE FROM preceptor_cursos
 WHERE preceptor_id NOT IN (SELECT id FROM tmp_usuarios_reales);
DELETE FROM usuarios
 WHERE id NOT IN (SELECT id FROM tmp_usuarios_reales);

-- 6. El administrador cambia la contraseña en el primer ingreso
UPDATE usuarios
   SET primer_acceso = 1, token_recuperacion = NULL, token_expiracion = NULL, ultimo_acceso = NULL
 WHERE email = 'admin@eest1.edu.ar' AND rol = 'admin';

COMMIT;
DROP TEMPORARY TABLE IF EXISTS tmp_usuarios_reales;

-- Resumen de lo que quedó
SELECT 'usuarios' AS tabla, COUNT(*) AS filas FROM usuarios
UNION ALL SELECT 'preceptores', COUNT(*) FROM usuarios WHERE rol = 'preceptor'
UNION ALL SELECT 'cursos', COUNT(*) FROM cursos
UNION ALL SELECT 'materias', COUNT(*) FROM materias
UNION ALL SELECT 'asignaciones_materias', COUNT(*) FROM asignaciones_materias
UNION ALL SELECT 'preceptor_cursos', COUNT(*) FROM preceptor_cursos
UNION ALL SELECT 'registros_asistencia', COUNT(*) FROM registros_asistencia;
