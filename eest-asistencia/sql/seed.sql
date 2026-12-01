-- =====================================================================
-- sql/seed.sql — Datos de prueba FICTICIOS (temporales)
-- =====================================================================
-- Importar después de sql/database.sql y antes de sql/updates.sql.
-- Todos los nombres, emails, DNI y teléfonos son inventados. No contiene
-- datos personales reales. Contraseña de todos los usuarios: password
--
-- Usuarios de prueba (uno por rol):
--   admin@eest1.edu.ar              Administrador
--   directivo@eest1.edu.ar          Directivo
--   preceptor@eest1.edu.ar          Preceptor (1° 1ª y 4° 1ª)
--   preceptor2@eest1.edu.ar         Preceptor (5° 2ª)
--   lucas.alumno@eest1.edu.ar       Alumno (4° 1ª Programación, doble turno)
--   carlos.padre@eest1.edu.ar       Padre/Tutor de Lucas
-- Para probar flujos especiales:
--   preceptor.nuevo@eest1.edu.ar    contraseña provisoria: debe cambiarla al entrar
--   sofia.pendiente@eest1.edu.ar    alumna con solicitud de acceso pendiente (no puede entrar)
-- =====================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;
START TRANSACTION;

INSERT INTO instituciones (id, nombre, nombre_corto, cue, direccion, activo) VALUES
(1, 'Escuela de Educación Secundaria Técnica N°1 Eduardo Ader', 'EEST N°1', '060000-00', 'Provincia de Buenos Aires', 1);

INSERT INTO especialidades (id, nombre, codigo, ciclo, activo) VALUES
(1, 'Ciclo Básico', 'CB', 'basico', 1),
(2, 'Programación', 'PRG', 'superior', 1),
(3, 'Electrónica', 'ELE', 'superior', 1);

INSERT INTO bloques_horarios (id, turno, bloque_horario, hora_inicio, hora_fin, descripcion, estado) VALUES
(1, 'mañana', 'primera_hora', '07:35:00', '09:35:00', '1ra hora turno mañana', 'activo'),
(2, 'mañana', 'segunda_hora', '09:55:00', '11:55:00', '2da hora turno mañana', 'activo'),
(3, 'tarde', 'primera_hora', '12:55:00', '14:55:00', '1ra hora turno tarde', 'activo'),
(4, 'tarde', 'segunda_hora', '15:15:00', '17:15:00', '2da hora turno tarde', 'activo'),
(5, 'vespertino', 'primera_hora', '17:35:00', '19:35:00', '1ra hora turno vespertino', 'activo'),
(6, 'vespertino', 'segunda_hora', '19:45:00', '21:45:00', '2da hora turno vespertino', 'activo');

INSERT INTO configuracion_sistema (id, clave, valor, descripcion, tipo) VALUES
(1, 'ciclo_lectivo_actual', '2026', 'Año lectivo en curso', 'numero'),
(2, 'maximo_faltas', '28', 'Máximo total de faltas', 'numero'),
(3, 'maximo_tardanzas', '3', 'Tardanzas antes de equivaler falta', 'numero'),
(4, 'email_smtp_host', '', 'Host SMTP para envío de emails', 'texto'),
(5, 'email_smtp_port', '587', 'Puerto SMTP', 'numero'),
(6, 'email_smtp_user', '', 'Usuario SMTP', 'texto'),
(7, 'email_smtp_pass', '', 'Contraseña SMTP (encriptada)', 'texto'),
(8, 'email_from', 'no-reply@eest1.edu.ar', 'Email remitente', 'texto'),
(9, 'version_sistema', '3.1.0', 'Versión actual del sistema', 'texto'),
(10, 'estado_sistema', 'operativo', 'Estado del sistema', 'texto'),
(11, 'mantenimiento_modo', '0', 'Modo mantenimiento activo', 'booleano'),
(12, 'regla_15_minutos', '1', 'Aplicar regla de 15 minutos para llegadas tarde', 'booleano');
-- (maximo_tardanzas la borra sql/updates.sql: se deja acá solo para que
--  el seed tenga las mismas claves que la base anterior.)

INSERT INTO usuarios (id, institucion_id, nombre, apellido, dni, email, password_hash, rol, estado, telefono, primer_acceso) VALUES
(1, 1, 'Ana', 'Administradora', '20111111', 'admin@eest1.edu.ar', '$2y$10$BSHS2/q6ZcKKtbcFwaR/1uDyjJ6xbNHJb8SL/zhKC2XEiry2737ii', 'admin', 'activo', '1140000001', 0),
(2, 1, 'Julio', 'Directivo', '20222222', 'directivo@eest1.edu.ar', '$2y$10$BSHS2/q6ZcKKtbcFwaR/1uDyjJ6xbNHJb8SL/zhKC2XEiry2737ii', 'directivo', 'activo', '1140000002', 0),
(3, 1, 'Paula', 'Preceptora', '20333333', 'preceptor@eest1.edu.ar', '$2y$10$BSHS2/q6ZcKKtbcFwaR/1uDyjJ6xbNHJb8SL/zhKC2XEiry2737ii', 'preceptor', 'activo', '1140000003', 0),
(4, 1, 'Lucas', 'Fernández', NULL, 'lucas.alumno@eest1.edu.ar', '$2y$10$BSHS2/q6ZcKKtbcFwaR/1uDyjJ6xbNHJb8SL/zhKC2XEiry2737ii', 'alumno', 'activo', NULL, 0),
(5, 1, 'Carlos', 'Fernández', '20555555', 'carlos.padre@eest1.edu.ar', '$2y$10$BSHS2/q6ZcKKtbcFwaR/1uDyjJ6xbNHJb8SL/zhKC2XEiry2737ii', 'padre_tutor', 'activo', '1140000005', 0),
(6, 1, 'Martín', 'Preceptor', '20666666', 'preceptor2@eest1.edu.ar', '$2y$10$BSHS2/q6ZcKKtbcFwaR/1uDyjJ6xbNHJb8SL/zhKC2XEiry2737ii', 'preceptor', 'activo', '1140000006', 0),
(7, 1, 'Nora', 'Nueva', '20777777', 'preceptor.nuevo@eest1.edu.ar', '$2y$10$BSHS2/q6ZcKKtbcFwaR/1uDyjJ6xbNHJb8SL/zhKC2XEiry2737ii', 'preceptor', 'activo', '1140000007', 1),
(10, 1, 'Valentina', 'Acosta', NULL, 'valentina.acosta@alumnos.eest1.edu.ar', '$2y$10$BSHS2/q6ZcKKtbcFwaR/1uDyjJ6xbNHJb8SL/zhKC2XEiry2737ii', 'alumno', 'activo', NULL, 0),
(11, 1, 'Mateo', 'Benítez', NULL, 'mateo.benitez@alumnos.eest1.edu.ar', '$2y$10$BSHS2/q6ZcKKtbcFwaR/1uDyjJ6xbNHJb8SL/zhKC2XEiry2737ii', 'alumno', 'activo', NULL, 0),
(12, 1, 'Camila', 'Díaz', NULL, 'camila.diaz@alumnos.eest1.edu.ar', '$2y$10$BSHS2/q6ZcKKtbcFwaR/1uDyjJ6xbNHJb8SL/zhKC2XEiry2737ii', 'alumno', 'activo', NULL, 0),
(13, 1, 'Tomás', 'Gutiérrez', NULL, 'tomás.gutierrez@alumnos.eest1.edu.ar', '$2y$10$BSHS2/q6ZcKKtbcFwaR/1uDyjJ6xbNHJb8SL/zhKC2XEiry2737ii', 'alumno', 'activo', NULL, 0),
(14, 1, 'Martina', 'López', NULL, 'martina.lópez@alumnos.eest1.edu.ar', '$2y$10$BSHS2/q6ZcKKtbcFwaR/1uDyjJ6xbNHJb8SL/zhKC2XEiry2737ii', 'alumno', 'activo', NULL, 0),
(15, 1, 'Joaquín', 'Méndez', NULL, 'joaquín.mendez@alumnos.eest1.edu.ar', '$2y$10$BSHS2/q6ZcKKtbcFwaR/1uDyjJ6xbNHJb8SL/zhKC2XEiry2737ii', 'alumno', 'activo', NULL, 0),
(16, 1, 'Lola', 'Navarro', NULL, 'lola.navarro@alumnos.eest1.edu.ar', '$2y$10$BSHS2/q6ZcKKtbcFwaR/1uDyjJ6xbNHJb8SL/zhKC2XEiry2737ii', 'alumno', 'activo', NULL, 0),
(17, 1, 'Bruno', 'Ortiz', NULL, 'bruno.ortiz@alumnos.eest1.edu.ar', '$2y$10$BSHS2/q6ZcKKtbcFwaR/1uDyjJ6xbNHJb8SL/zhKC2XEiry2737ii', 'alumno', 'activo', NULL, 0),
(18, 1, 'Emma', 'Paz', NULL, 'emma.paz@alumnos.eest1.edu.ar', '$2y$10$BSHS2/q6ZcKKtbcFwaR/1uDyjJ6xbNHJb8SL/zhKC2XEiry2737ii', 'alumno', 'activo', NULL, 0),
(20, 1, 'Sofía', 'Pendiente', NULL, 'sofia.pendiente@eest1.edu.ar', '$2y$10$BSHS2/q6ZcKKtbcFwaR/1uDyjJ6xbNHJb8SL/zhKC2XEiry2737ii', 'alumno', 'pendiente', NULL, 0);

INSERT INTO cursos (id, institucion_id, anio, division, turno, especialidad_id, aula, ciclo_lectivo, estado) VALUES
(1, 1, 1, 1, 'mañana', 1, 'Aula 1', 2026, 'activo'),
(2, 1, 4, 1, 'mañana', 2, 'Laboratorio 2', 2026, 'activo'),
(3, 1, 5, 2, 'tarde', 3, 'Taller 3', 2026, 'activo');

-- 4° 1ª es de doble turno (mañana + tarde): tope 0,5 falta por turno.
INSERT INTO curso_turnos (id, curso_id, turno, es_turno_principal) VALUES
(1, 1, 'mañana', 1),
(2, 2, 'mañana', 1),
(3, 2, 'tarde', 0),
(4, 3, 'tarde', 1);

INSERT INTO materias (id, institucion_id, nombre, codigo, especialidad_id, anio_correspondiente, activo) VALUES
(1, 1, 'Matemática', 'MAT', NULL, NULL, 1),
(2, 1, 'Prácticas del Lenguaje', 'LEN', NULL, NULL, 1),
(3, 1, 'Ciencias Naturales', 'CNA', 1, 1, 1),
(4, 1, 'Educación Física', 'EFI', NULL, NULL, 1),
(5, 1, 'Programación', 'PRO', 2, 4, 1),
(6, 1, 'Bases de Datos', 'BDD', 2, 4, 1),
(7, 1, 'Laboratorio de Programación', 'LAB', 2, 4, 1),
(8, 1, 'Electrónica Analógica', 'EAN', 3, 5, 1),
(9, 1, 'Electrónica Digital', 'EDI', 3, 5, 1),
(10, 1, 'Inglés Técnico', 'ING', NULL, NULL, 1);

INSERT INTO preceptor_cursos (id, preceptor_id, curso_id, es_titular, ciclo_lectivo, activo) VALUES
(1, 3, 1, 1, 2026, 1),
(2, 3, 2, 1, 2026, 1),
(3, 6, 3, 1, 2026, 1);

INSERT INTO asignaciones_materias (id, curso_id, materia_id, preceptor_id, modulo_horario, hora_inicio, hora_fin, dia_semana, ciclo_lectivo, activo) VALUES
(1, 1, 2, 3, 'Mañana', '07:35:00', '09:35:00', 1, 2026, 1),
(2, 1, 3, 3, 'Mañana', '09:55:00', '11:55:00', 1, 2026, 1),
(3, 1, 3, 3, 'Mañana', '07:35:00', '09:35:00', 2, 2026, 1),
(4, 1, 4, 3, 'Mañana', '09:55:00', '11:55:00', 2, 2026, 1),
(5, 1, 4, 3, 'Mañana', '07:35:00', '09:35:00', 3, 2026, 1),
(6, 1, 10, 3, 'Mañana', '09:55:00', '11:55:00', 3, 2026, 1),
(7, 1, 10, 3, 'Mañana', '07:35:00', '09:35:00', 4, 2026, 1),
(8, 1, 1, 3, 'Mañana', '09:55:00', '11:55:00', 4, 2026, 1),
(9, 1, 1, 3, 'Mañana', '07:35:00', '09:35:00', 5, 2026, 1),
(10, 1, 2, 3, 'Mañana', '09:55:00', '11:55:00', 5, 2026, 1),
(11, 2, 5, 3, 'Mañana', '07:35:00', '09:35:00', 1, 2026, 1),
(12, 2, 6, 3, 'Mañana', '09:55:00', '11:55:00', 1, 2026, 1),
(13, 2, 7, 3, 'Tarde', '12:55:00', '14:55:00', 1, 2026, 1),
(14, 2, 10, 3, 'Tarde', '15:15:00', '17:15:00', 1, 2026, 1),
(15, 2, 6, 3, 'Mañana', '07:35:00', '09:35:00', 2, 2026, 1),
(16, 2, 7, 3, 'Mañana', '09:55:00', '11:55:00', 2, 2026, 1),
(17, 2, 10, 3, 'Tarde', '12:55:00', '14:55:00', 2, 2026, 1),
(18, 2, 1, 3, 'Tarde', '15:15:00', '17:15:00', 2, 2026, 1),
(19, 2, 7, 3, 'Mañana', '07:35:00', '09:35:00', 3, 2026, 1),
(20, 2, 10, 3, 'Mañana', '09:55:00', '11:55:00', 3, 2026, 1),
(21, 2, 1, 3, 'Tarde', '12:55:00', '14:55:00', 3, 2026, 1),
(22, 2, 5, 3, 'Tarde', '15:15:00', '17:15:00', 3, 2026, 1),
(23, 2, 10, 3, 'Mañana', '07:35:00', '09:35:00', 4, 2026, 1),
(24, 2, 1, 3, 'Mañana', '09:55:00', '11:55:00', 4, 2026, 1),
(25, 2, 5, 3, 'Tarde', '12:55:00', '14:55:00', 4, 2026, 1),
(26, 2, 6, 3, 'Tarde', '15:15:00', '17:15:00', 4, 2026, 1),
(27, 2, 1, 3, 'Mañana', '07:35:00', '09:35:00', 5, 2026, 1),
(28, 2, 5, 3, 'Mañana', '09:55:00', '11:55:00', 5, 2026, 1),
(29, 2, 6, 3, 'Tarde', '12:55:00', '14:55:00', 5, 2026, 1),
(30, 2, 7, 3, 'Tarde', '15:15:00', '17:15:00', 5, 2026, 1),
(31, 3, 8, 6, 'Tarde', '12:55:00', '14:55:00', 1, 2026, 1),
(32, 3, 9, 6, 'Tarde', '15:15:00', '17:15:00', 1, 2026, 1),
(33, 3, 9, 6, 'Tarde', '12:55:00', '14:55:00', 2, 2026, 1),
(34, 3, 10, 6, 'Tarde', '15:15:00', '17:15:00', 2, 2026, 1),
(35, 3, 10, 6, 'Tarde', '12:55:00', '14:55:00', 3, 2026, 1),
(36, 3, 2, 6, 'Tarde', '15:15:00', '17:15:00', 3, 2026, 1),
(37, 3, 2, 6, 'Tarde', '12:55:00', '14:55:00', 4, 2026, 1),
(38, 3, 1, 6, 'Tarde', '15:15:00', '17:15:00', 4, 2026, 1),
(39, 3, 1, 6, 'Tarde', '12:55:00', '14:55:00', 5, 2026, 1),
(40, 3, 8, 6, 'Tarde', '15:15:00', '17:15:00', 5, 2026, 1);

INSERT INTO alumno_cursos (id, alumno_id, curso_id, ciclo_lectivo, estado, fecha_matricula) VALUES
(1, 4, 2, 2026, 'activo', '2026-03-02'),
(2, 10, 1, 2026, 'activo', '2026-03-02'),
(3, 11, 1, 2026, 'activo', '2026-03-02'),
(4, 12, 1, 2026, 'activo', '2026-03-02'),
(5, 13, 2, 2026, 'activo', '2026-03-02'),
(6, 14, 2, 2026, 'activo', '2026-03-02'),
(7, 15, 2, 2026, 'activo', '2026-03-02'),
(8, 16, 3, 2026, 'activo', '2026-03-02'),
(9, 17, 3, 2026, 'activo', '2026-03-02'),
(10, 18, 3, 2026, 'activo', '2026-03-02');

INSERT INTO vinculaciones (id, padre_tutor_id, alumno_id, relacion, estado, aprobado_por, fecha_aprobacion) VALUES
(1, 5, 4, 'padre', 'aprobado', 2, '2026-03-05 10:00:00');

INSERT INTO solicitudes_acceso (id, usuario_id, tipo, datos_extra, estado, revisado_por, fecha_revision) VALUES
(1, 4, 'alumno', '{"curso_id":2}', 'aprobado', 2, '2026-03-02 09:00:00'),
(2, 5, 'vinculacion_padre', '{"alumno_id":4,"relacion":"padre","nombre":"Carlos","apellido":"Fernández","dni":"20555555","email":"carlos.padre@eest1.edu.ar","telefono":"1140000005"}', 'aprobado', 2, '2026-03-05 10:00:00'),
(3, 20, 'alumno', '{"curso_id":1}', 'pendiente', NULL, NULL);

INSERT INTO notificaciones (id, institucion_id, creado_por, titulo, contenido, tipo, prioridad, rol_destino, curso_id, activo, fecha_expiracion) VALUES
(1, 1, 1, 'Bienvenidos al sistema de asistencia', 'Este es un comunicado de prueba para todos los usuarios.', 'comunicado', 'normal', 'todos', NULL, 1, NULL),
(2, 1, 2, 'Reunión de preceptores', 'Aviso de prueba: reunión de coordinación el viernes a las 12:00.', 'recordatorio', 'normal', 'directivo,preceptor', NULL, 1, NULL);

COMMIT;
SET FOREIGN_KEY_CHECKS = 1;
