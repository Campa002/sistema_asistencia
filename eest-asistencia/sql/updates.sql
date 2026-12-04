-- =====================================================================
-- sql/updates.sql — Migraciones idempotentes del Sistema de Asistencia
-- =====================================================================
--
-- Sirve para actualizar una base existente con datos. Se puede correr las
-- veces que haga falta sin perder datos: cada cambio comprueba antes si ya
-- está aplicado. sql/eest_asistencia.sql ya lo trae aplicado (correrlo
-- encima no cambia nada).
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

-- Texto en UTF-8 aunque se corra por consola (sin esto, el cliente mysql
-- usa latin1 y los acentos quedan como "Ã³").
SET NAMES utf8mb4;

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

-- ---------------------------------------------------------------------
-- 1.2 DIAGNÓSTICO (solo lectura): alumnos activos sin curso en el ciclo actual
-- ---------------------------------------------------------------------
-- Antes de esta versión, aprobar un alumno NO lo matriculaba (hallazgo H4).
-- Esta consulta lista los alumnos activos que no tienen fila en
-- alumno_cursos para el ciclo lectivo vigente, junto con el curso que
-- pidieron al registrarse (si lo hay). NO los matricula: hay que revisarlos
-- y asignarles el curso desde Admin → Usuarios → Editar.
SELECT u.id, u.apellido, u.nombre, u.email,
       JSON_UNQUOTE(JSON_EXTRACT(sa.datos_extra, '$.curso_id')) AS curso_pedido_id
FROM usuarios u
LEFT JOIN alumno_cursos ac
       ON ac.alumno_id = u.id
      AND ac.ciclo_lectivo = (SELECT CAST(valor AS UNSIGNED) FROM configuracion_sistema WHERE clave = 'ciclo_lectivo_actual' LIMIT 1)
LEFT JOIN solicitudes_acceso sa ON sa.usuario_id = u.id AND sa.tipo = 'alumno'
WHERE u.rol = 'alumno' AND u.estado = 'activo' AND ac.id IS NULL
ORDER BY u.apellido, u.nombre;

-- ---------------------------------------------------------------------
-- 2.1 DIAGNÓSTICO (solo lectura): registros "modificada" sin auditoría de Admin
-- ---------------------------------------------------------------------
-- Antes de esta versión, las ediciones del Preceptor (editar desde el
-- Historial, repetir la toma, registrar retiro, aprobar justificación)
-- pasaban el registro a 'modificada', estado reservado a las correcciones
-- del Administrador (hallazgo H6). Esta consulta lista los registros
-- 'modificada' en los que ningún usuario admin dejó auditoría: casi seguro
-- fueron editados solo por un preceptor. NO se cambian: decidir a mano si
-- vuelven a 'abierta' (o 'cerrada' si su mes ya está cerrado).
SELECT ra.id, ra.fecha, ra.curso_id, ra.materia_id, ra.preceptor_id,
       (SELECT GROUP_CONCAT(DISTINCT u2.rol) FROM auditoria_asistencias a2
          JOIN usuarios u2 ON u2.id = a2.usuario_id WHERE a2.registro_id = ra.id) AS roles_que_auditaron
FROM registros_asistencia ra
WHERE ra.estado = 'modificada'
  AND NOT EXISTS (
        SELECT 1 FROM auditoria_asistencias a
        JOIN usuarios u ON u.id = a.usuario_id
        WHERE a.registro_id = ra.id AND u.rol = 'admin')
ORDER BY ra.fecha DESC, ra.id;

-- ---------------------------------------------------------------------
-- 2.3 Retiros anticipados con todos los datos obligatorios
-- ---------------------------------------------------------------------
-- retiros_anticipados: un registro por retiro (reglas_del_sistema.md §13).
-- detalles_asistencia sigue guardando el estado 'retirado_anticipado'
-- (0,5 falta) y la hora_retiro; esta tabla guarda el resto: motivo, si el
-- alumno es mayor de edad y, si es menor, el adulto autorizado que lo
-- retira (nombre, apellido y DNI), observaciones y quién lo registró.
--   id               PK
--   detalle_id       detalle de asistencia retirado (único: un retiro por detalle)
--   alumno_id        alumno (redundante con el detalle, para consultas rápidas)
--   registro_id      registro de asistencia (materia/módulo) del retiro
--   fecha            fecha del retiro
--   hora_retiro      hora en que se retiró
--   motivo           obligatorio
--   es_mayor_edad    1 = mayor de 18; 0 = menor (exige adulto_*)
--   adulto_nombre / adulto_apellido / adulto_dni   adulto que lo retira (si es menor)
--   observaciones    opcional
--   registrado_por   usuario (preceptor) que lo cargó
--   created_at       alta
CREATE TABLE IF NOT EXISTS retiros_anticipados (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  detalle_id INT UNSIGNED NOT NULL,
  alumno_id INT UNSIGNED NOT NULL,
  registro_id INT UNSIGNED NOT NULL,
  fecha DATE NOT NULL,
  hora_retiro TIME NOT NULL,
  motivo VARCHAR(500) NOT NULL,
  es_mayor_edad TINYINT(1) NOT NULL DEFAULT 0,
  adulto_nombre VARCHAR(100) DEFAULT NULL,
  adulto_apellido VARCHAR(100) DEFAULT NULL,
  adulto_dni VARCHAR(15) DEFAULT NULL,
  observaciones VARCHAR(500) DEFAULT NULL,
  registrado_por INT UNSIGNED NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_retiro_detalle (detalle_id),
  KEY idx_retiro_alumno_fecha (alumno_id, fecha),
  KEY idx_retiro_registro (registro_id),
  CONSTRAINT fk_retiro_detalle FOREIGN KEY (detalle_id) REFERENCES detalles_asistencia (id) ON DELETE CASCADE,
  CONSTRAINT fk_retiro_alumno FOREIGN KEY (alumno_id) REFERENCES usuarios (id),
  CONSTRAINT fk_retiro_registro FOREIGN KEY (registro_id) REFERENCES registros_asistencia (id) ON DELETE CASCADE,
  CONSTRAINT fk_retiro_usuario FOREIGN KEY (registrado_por) REFERENCES usuarios (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 2.5 Alertas por faltas (10 / 20 / 28) y por llegada tarde
-- ---------------------------------------------------------------------
-- Se agregan columnas a `notificaciones` en lugar de crear otra tabla:
-- así siguen funcionando notificaciones_leidas (marcar como leída) y todas
-- las pantallas que ya listan notificaciones.
--   usuario_destino_id  NULL = notificación por rol (como hasta ahora);
--                       con valor = dirigida a ese usuario puntual.
--   alumno_id           alumno al que se refiere la alerta (NULL si no aplica).
--   clave_dedup         clave para no repetir la misma alerta al mismo
--                       destinatario, p. ej. 'faltas:ALUMNO:CICLO:UMBRAL' o
--                       'tarde:DETALLE'. Índice único con usuario_destino_id.
SET @sql := (SELECT IF(COUNT(*) = 0,
    'ALTER TABLE notificaciones ADD COLUMN usuario_destino_id INT UNSIGNED NULL DEFAULT NULL COMMENT ''NULL = por rol; con valor = destinatario puntual'' AFTER curso_id',
    'SELECT 1') FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'notificaciones' AND COLUMN_NAME = 'usuario_destino_id');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := (SELECT IF(COUNT(*) = 0,
    'ALTER TABLE notificaciones ADD COLUMN alumno_id INT UNSIGNED NULL DEFAULT NULL COMMENT ''Alumno al que se refiere la alerta'' AFTER usuario_destino_id',
    'SELECT 1') FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'notificaciones' AND COLUMN_NAME = 'alumno_id');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := (SELECT IF(COUNT(*) = 0,
    'ALTER TABLE notificaciones ADD COLUMN clave_dedup VARCHAR(150) NULL DEFAULT NULL COMMENT ''Evita repetir la misma alerta al mismo destinatario'' AFTER alumno_id',
    'SELECT 1') FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'notificaciones' AND COLUMN_NAME = 'clave_dedup');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := (SELECT IF(COUNT(*) = 0,
    'ALTER TABLE notificaciones ADD UNIQUE KEY uq_notif_destino_dedup (usuario_destino_id, clave_dedup)',
    'SELECT 1') FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'notificaciones' AND INDEX_NAME = 'uq_notif_destino_dedup');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := (SELECT IF(COUNT(*) = 0,
    'ALTER TABLE notificaciones ADD KEY idx_notif_destino (usuario_destino_id, activo)',
    'SELECT 1') FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'notificaciones' AND INDEX_NAME = 'idx_notif_destino');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Umbrales de alerta editables desde Gestión Técnica (28 sigue siendo
-- maximo_faltas). Solo se insertan si no existen.
INSERT INTO configuracion_sistema (clave, valor, descripcion, tipo)
SELECT 'alerta_faltas_aviso', '10', 'Faltas para aviso de inasistencias (tutor, alumno y preceptores)', 'numero'
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM configuracion_sistema WHERE clave = 'alerta_faltas_aviso');

INSERT INTO configuracion_sistema (clave, valor, descripcion, tipo)
SELECT 'alerta_faltas_acta', '20', 'Faltas para alerta de acta formal (suma al Directivo)', 'numero'
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM configuracion_sistema WHERE clave = 'alerta_faltas_acta');

-- ---------------------------------------------------------------------
-- 2.9 Actas de inasistencia (alerta de 20 faltas)
-- ---------------------------------------------------------------------
-- actas_inasistencia: el Directivo marca que labró el acta formal cuando
-- un alumno llegó al umbral de acta (alerta_faltas_acta, 20 por defecto).
-- Una fila por alumno, ciclo lectivo y umbral.
--   alumno_id, ciclo_lectivo, umbral   qué alerta se resolvió
--   realizada_por                      directivo que la marcó
--   realizada_en                       cuándo
--   observaciones                      opcional (n° de acta, etc.)
CREATE TABLE IF NOT EXISTS actas_inasistencia (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  alumno_id INT UNSIGNED NOT NULL,
  ciclo_lectivo YEAR NOT NULL,
  umbral DECIMAL(5,2) NOT NULL,
  realizada_por INT UNSIGNED NOT NULL,
  realizada_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  observaciones VARCHAR(500) DEFAULT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_acta_alumno_ciclo_umbral (alumno_id, ciclo_lectivo, umbral),
  CONSTRAINT fk_acta_alumno FOREIGN KEY (alumno_id) REFERENCES usuarios (id),
  CONSTRAINT fk_acta_usuario FOREIGN KEY (realizada_por) REFERENCES usuarios (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 3.3 Backup en Linux: ruta opcional de mysqldump
-- ---------------------------------------------------------------------
-- mysqldump_path: ruta completa a mysqldump/mariadb-dump si no está en
-- las rutas típicas ni en el PATH del servidor (vacío = buscar solo).
INSERT INTO configuracion_sistema (clave, valor, descripcion, tipo)
SELECT 'mysqldump_path', '', 'Ruta completa de mysqldump (vacío = buscar automáticamente)', 'texto'
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM configuracion_sistema WHERE clave = 'mysqldump_path');

-- ---------------------------------------------------------------------
-- 3.4 Se elimina maximo_tardanzas (decisión 9)
-- ---------------------------------------------------------------------
-- Decía "tardanzas antes de equivaler falta", lo que contradice la regla
-- de 0,25 falta por cada llegada tarde (reglas_del_sistema.md §8). Ningún
-- código la usaba.
DELETE FROM configuracion_sistema WHERE clave = 'maximo_tardanzas';

-- Avisos de llegada tarde: la primera vez que se aplica este archivo se
-- guarda "ahora menos 7 días". Las llegadas tarde del historial anterior no
-- se avisan; desde ahí se avisa cada una nueva aunque se cargue tarde.
-- Si la clave ya existe no se toca.
INSERT INTO configuracion_sistema (clave, valor, descripcion, tipo)
SELECT 'alertas_tarde_desde', DATE_FORMAT(NOW() - INTERVAL 7 DAY, '%Y-%m-%d %H:%i:%s'),
       'Desde cuándo se avisan llegadas tarde (uso interno)', 'texto'
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM configuracion_sistema WHERE clave = 'alertas_tarde_desde');

-- ---------------------------------------------------------------------
-- Etapa 2 · B — DIAGNÓSTICO (solo lectura): cursos con clases en 3 turnos el mismo día
-- ---------------------------------------------------------------------
-- El día se divide en turno principal y contraturno; las clases de
-- contraturno cuentan como un solo bloque aunque ocupen dos turnos
-- horarios. Esta consulta lista curso + día de la semana con clases en los
-- TRES turnos (mañana, tarde y vespertino) del ciclo lectivo vigente, para
-- que la escuela revise si el horario es correcto. No modifica nada.
SELECT am.curso_id, c.anio, c.division, am.dia_semana,
       GROUP_CONCAT(DISTINCT LOWER(am.modulo_horario) ORDER BY am.hora_inicio SEPARATOR ', ') AS turnos,
       COUNT(*) AS clases
FROM asignaciones_materias am
JOIN cursos c ON c.id = am.curso_id
WHERE am.activo = 1
  AND am.ciclo_lectivo = (SELECT CAST(valor AS UNSIGNED) FROM configuracion_sistema WHERE clave = 'ciclo_lectivo_actual' LIMIT 1)
GROUP BY am.curso_id, c.anio, c.division, am.dia_semana
HAVING COUNT(DISTINCT LOWER(am.modulo_horario)) >= 3
ORDER BY am.curso_id, am.dia_semana;

-- ---------------------------------------------------------------------
-- Etapa 2 · B.1 — Bloques sin toma
-- ---------------------------------------------------------------------
-- resumen_asistencia_diaria.sin_toma: 1 = ese bloque (turno principal o
-- contraturno) tenía clases según el horario pero no se tomó asistencia.
-- Así los paneles y reportes muestran "Sin toma" en lugar de "presente" o
-- "0 faltas". Las filas existentes quedan en 0 hasta recalcular (ver
-- docs/DEPLOY.md: recalcular el ciclo lectivo después de aplicar este archivo).
SET @sql := (SELECT IF(COUNT(*) = 0,
    'ALTER TABLE resumen_asistencia_diaria ADD COLUMN sin_toma TINYINT(1) NOT NULL DEFAULT 0 COMMENT ''1 = bloque con clases pero sin toma de asistencia'' AFTER tiene_justificacion',
    'SELECT 1') FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'resumen_asistencia_diaria' AND COLUMN_NAME = 'sin_toma');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- ---------------------------------------------------------------------
-- Etapa 4 — Reparar acentos guardados con la codificación equivocada
-- ---------------------------------------------------------------------
-- Si este archivo se corrió por consola antes de tener SET NAMES, algunas
-- descripciones y el comentario de usuarios.intentos_codigo quedaron con
-- "Ã¡", "Ã³", etc. Solo toca filas dañadas: correrlo de nuevo no cambia nada.
UPDATE configuracion_sistema
   SET descripcion = CONVERT(CAST(CONVERT(descripcion USING latin1) AS BINARY) USING utf8mb4)
 WHERE descripcion LIKE BINARY '%Ã%';

SET @sql := (SELECT IF(COUNT(*) = 1,
    'ALTER TABLE usuarios MODIFY intentos_codigo TINYINT UNSIGNED NOT NULL DEFAULT 0 COMMENT ''Intentos fallidos del código de primer acceso''',
    'SELECT 1') FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'usuarios' AND COLUMN_NAME = 'intentos_codigo'
    AND COLUMN_COMMENT LIKE BINARY '%Ã%');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- ---------------------------------------------------------------------
-- Etapa 6 — Comunicados de demostración repetidos
-- ---------------------------------------------------------------------
-- La carga de demostración dejó cada uno de sus 6 comunicados repetido 5
-- veces (ids 100 a 129: mismo título y texto). Se deja el de menor id de
-- cada uno y se borran las copias con sus lecturas. Solo toca ese rango de
-- ids de la demo: los comunicados publicados por la escuela no se tocan.
-- Solo mira comunicados generales (tipo 'comunicado', sin destinatario
-- puntual): las alertas por alumno repiten título y texto a propósito,
-- una por destinatario. Correrlo de nuevo no cambia nada.
DELETE nl FROM notificaciones_leidas nl
  JOIN notificaciones n ON n.id = nl.notificacion_id
  JOIN notificaciones m ON m.titulo = n.titulo AND m.contenido = n.contenido AND m.tipo = n.tipo AND m.id < n.id
 WHERE n.id BETWEEN 100 AND 129 AND m.id BETWEEN 100 AND 129
   AND n.tipo = 'comunicado' AND n.usuario_destino_id IS NULL AND m.usuario_destino_id IS NULL;

DELETE n FROM notificaciones n
  JOIN notificaciones m ON m.titulo = n.titulo AND m.contenido = n.contenido AND m.tipo = n.tipo AND m.id < n.id
 WHERE n.id BETWEEN 100 AND 129 AND m.id BETWEEN 100 AND 129
   AND n.tipo = 'comunicado' AND n.usuario_destino_id IS NULL AND m.usuario_destino_id IS NULL;

-- ---------------------------------------------------------------------
-- Etapa 7 — Índices para el volumen de un ciclo lectivo completo
-- ---------------------------------------------------------------------
-- Con todo el año cargado (~150.000 detalles y ~90.000 resúmenes), las
-- tarjetas y gráficos de Reportes y de los paneles del Directivo y del
-- Admin recorrían las tablas enteras. Estos índices "cubren" esas
-- consultas (se responden sin leer las filas). Solo se crean si no
-- existen: correrlo de nuevo no cambia nada.
-- idx_resumen_reporte: si existe con menos columnas (versión anterior de
-- este archivo), se reemplaza por la definición completa.
SET @sql := (SELECT CASE
      WHEN COUNT(*) = 0 THEN
        'ALTER TABLE resumen_asistencia_diaria ADD KEY idx_resumen_reporte (curso_id, fecha, sin_toma, alumno_id, faltas_total, tiene_justificacion, turno)'
      WHEN SUM(COLUMN_NAME = 'turno') = 0 THEN
        'ALTER TABLE resumen_asistencia_diaria DROP KEY idx_resumen_reporte, ADD KEY idx_resumen_reporte (curso_id, fecha, sin_toma, alumno_id, faltas_total, tiene_justificacion, turno)'
      ELSE 'SELECT 1' END
  FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'resumen_asistencia_diaria' AND INDEX_NAME = 'idx_resumen_reporte');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := (SELECT IF(COUNT(*) = 0,
    'ALTER TABLE detalles_asistencia ADD KEY idx_det_registro_estado (registro_id, estado, alumno_id)',
    'SELECT 1') FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'detalles_asistencia' AND INDEX_NAME = 'idx_det_registro_estado');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- ---------------------------------------------------------------------
-- Etapa 8 — Los comunicados llegan como notificación
-- ---------------------------------------------------------------------
-- Un comunicado sigue siendo UNA fila de `notificaciones` (tipo
-- 'comunicado', por rol). Alumno, Padre/Tutor y Preceptor lo ven ahora
-- en su pantalla de Notificaciones y en el contador; el leído es por
-- usuario (notificaciones_leidas), así que no se crea una copia por
-- destinatario y editarlo no duplica nada.
--   fecha_inicio  desde qué día se muestra (NULL = desde que se publica).
--   publicado_en  cuándo se publicó o se reactivó por última vez: ordena
--                 la lista y, al reactivarlo, vuelve a llegar como nuevo.
SET @sql := (SELECT IF(COUNT(*) = 0,
    'ALTER TABLE notificaciones ADD COLUMN fecha_inicio DATE NULL DEFAULT NULL COMMENT ''Comunicados: desde qué día se muestran (NULL = desde que se publican)'' AFTER activo',
    'SELECT 1') FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'notificaciones' AND COLUMN_NAME = 'fecha_inicio');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := (SELECT IF(COUNT(*) = 0,
    'ALTER TABLE notificaciones ADD COLUMN publicado_en DATETIME NULL DEFAULT NULL COMMENT ''Comunicados: última publicación o reactivación'' AFTER fecha_expiracion',
    'SELECT 1') FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'notificaciones' AND COLUMN_NAME = 'publicado_en');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

UPDATE notificaciones SET publicado_en = created_at WHERE tipo = 'comunicado' AND publicado_en IS NULL;

SET @sql := (SELECT IF(COUNT(*) = 0,
    'ALTER TABLE notificaciones ADD KEY idx_notif_tipo_activo (tipo, activo, publicado_en)',
    'SELECT 1') FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'notificaciones' AND INDEX_NAME = 'idx_notif_tipo_activo');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
