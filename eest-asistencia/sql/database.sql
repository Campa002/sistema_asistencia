-- =====================================================================
-- sql/database.sql — Esquema base del Sistema de Asistencia (EEST N°1)
-- =====================================================================
-- Solo estructura (28 tablas), sin datos. Es el esquema de la versión
-- anterior a esta entrega; las tablas y columnas nuevas las agrega
-- sql/updates.sql.
--
-- Instalación nueva, en este orden:
--   1. CREATE DATABASE eest_asistencia CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
--   2. sql/database.sql   (esta estructura)
--   3. sql/seed.sql       (datos de prueba ficticios)
--   4. sql/updates.sql    (migraciones: tablas y columnas nuevas)
--
-- Compatible con MariaDB 10.4+ (XAMPP) y MySQL 5.7+/8.
-- =====================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;
SET SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO';

/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `alumno_cursos` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `alumno_id` int(10) unsigned NOT NULL,
  `curso_id` int(10) unsigned NOT NULL,
  `ciclo_lectivo` year(4) NOT NULL,
  `estado` enum('activo','inactivo','egresado','trasladado') NOT NULL DEFAULT 'activo',
  `fecha_matricula` date DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_alumno_curso_ciclo` (`alumno_id`,`ciclo_lectivo`),
  KEY `idx_curso` (`curso_id`),
  CONSTRAINT `fk_ac_alumno` FOREIGN KEY (`alumno_id`) REFERENCES `usuarios` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_ac_curso` FOREIGN KEY (`curso_id`) REFERENCES `cursos` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `asignaciones_materias` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `curso_id` int(10) unsigned NOT NULL,
  `materia_id` int(10) unsigned NOT NULL,
  `preceptor_id` int(10) unsigned NOT NULL,
  `modulo_horario` varchar(50) NOT NULL COMMENT 'Ej: 1ra Hora, 2da Hora',
  `hora_inicio` time NOT NULL,
  `hora_fin` time NOT NULL,
  `dia_semana` tinyint(3) unsigned NOT NULL COMMENT '1=Lunes, 2=Martes, ..., 7=Domingo',
  `ciclo_lectivo` year(4) NOT NULL,
  `activo` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_curso` (`curso_id`),
  KEY `idx_materia` (`materia_id`),
  KEY `idx_preceptor` (`preceptor_id`),
  CONSTRAINT `fk_am_curso` FOREIGN KEY (`curso_id`) REFERENCES `cursos` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_am_materia` FOREIGN KEY (`materia_id`) REFERENCES `materias` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_am_preceptor` FOREIGN KEY (`preceptor_id`) REFERENCES `usuarios` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `auditoria_asistencias` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `registro_id` int(10) unsigned NOT NULL,
  `alumno_id` int(10) unsigned DEFAULT NULL,
  `usuario_id` int(10) unsigned NOT NULL,
  `accion` varchar(100) NOT NULL,
  `campo_modificado` varchar(100) DEFAULT NULL,
  `valor_anterior` text DEFAULT NULL,
  `valor_nuevo` text DEFAULT NULL,
  `observaciones` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_auditoria_registro` (`registro_id`),
  KEY `idx_auditoria_alumno` (`alumno_id`),
  KEY `idx_auditoria_usuario` (`usuario_id`),
  CONSTRAINT `fk_aa_alumno` FOREIGN KEY (`alumno_id`) REFERENCES `usuarios` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_aa_registro` FOREIGN KEY (`registro_id`) REFERENCES `registros_asistencia` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_aa_usuario` FOREIGN KEY (`usuario_id`) REFERENCES `usuarios` (`id`) ON DELETE NO ACTION
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `backups_registro` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `archivo` varchar(255) NOT NULL,
  `tamano` bigint(20) unsigned DEFAULT NULL COMMENT 'en bytes',
  `tipo` enum('manual','automatico') NOT NULL DEFAULT 'manual',
  `creado_por` int(10) unsigned DEFAULT NULL,
  `estado` enum('completado','fallido','en_proceso') NOT NULL DEFAULT 'completado',
  `notas` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `fk_bk_usuario` (`creado_por`),
  CONSTRAINT `fk_bk_usuario` FOREIGN KEY (`creado_por`) REFERENCES `usuarios` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `bloques_horarios` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `turno` enum('mañana','tarde','vespertino') NOT NULL,
  `bloque_horario` enum('primera_hora','segunda_hora') NOT NULL,
  `hora_inicio` time NOT NULL,
  `hora_fin` time NOT NULL,
  `descripcion` varchar(255) DEFAULT NULL,
  `estado` enum('activo','inactivo') NOT NULL DEFAULT 'activo',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_bloques_turno_bloque` (`turno`,`bloque_horario`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `cierres_mensuales` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `institucion_id` int(10) unsigned NOT NULL DEFAULT 1,
  `anio` year(4) NOT NULL,
  `mes` tinyint(3) unsigned NOT NULL COMMENT '1=Enero, ..., 12=Diciembre',
  `cerrado_por` int(10) unsigned NOT NULL,
  `fecha_cierre` timestamp NOT NULL DEFAULT current_timestamp(),
  `observaciones` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_anio_mes_institucion` (`anio`,`mes`,`institucion_id`),
  KEY `idx_cerrador` (`cerrado_por`),
  KEY `fk_cm_institucion` (`institucion_id`),
  CONSTRAINT `fk_cm_cerrador` FOREIGN KEY (`cerrado_por`) REFERENCES `usuarios` (`id`),
  CONSTRAINT `fk_cm_institucion` FOREIGN KEY (`institucion_id`) REFERENCES `instituciones` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `configuracion_sistema` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `clave` varchar(100) NOT NULL,
  `valor` text DEFAULT NULL,
  `descripcion` varchar(255) DEFAULT NULL,
  `tipo` enum('texto','numero','booleano','json') NOT NULL DEFAULT 'texto',
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_clave` (`clave`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `conversacion_participantes` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `conversacion_id` int(10) unsigned NOT NULL,
  `usuario_id` int(10) unsigned NOT NULL,
  `ultimo_leido` datetime DEFAULT NULL,
  `activo` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_conv_user` (`conversacion_id`,`usuario_id`),
  KEY `idx_usuario` (`usuario_id`),
  CONSTRAINT `fk_cp_conv` FOREIGN KEY (`conversacion_id`) REFERENCES `conversaciones` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_cp_user` FOREIGN KEY (`usuario_id`) REFERENCES `usuarios` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `conversaciones` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `titulo` varchar(255) DEFAULT NULL,
  `tipo` enum('directo','grupal') NOT NULL DEFAULT 'directo',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `curso_turnos` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `curso_id` int(10) unsigned NOT NULL,
  `turno` enum('mañana','tarde','vespertino') NOT NULL,
  `es_turno_principal` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_curso_turno` (`curso_id`,`turno`),
  KEY `idx_curso_turnos_curso` (`curso_id`),
  CONSTRAINT `fk_ct_curso` FOREIGN KEY (`curso_id`) REFERENCES `cursos` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `cursos` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `institucion_id` int(10) unsigned NOT NULL DEFAULT 1,
  `anio` tinyint(3) unsigned NOT NULL COMMENT '1 al 7',
  `division` tinyint(3) unsigned NOT NULL COMMENT '1ra=1, 2da=2, etc.',
  `turno` enum('mañana','tarde','vespertino') NOT NULL DEFAULT 'mañana',
  `especialidad_id` int(10) unsigned NOT NULL,
  `aula` varchar(50) DEFAULT NULL,
  `ciclo_lectivo` year(4) NOT NULL,
  `estado` enum('activo','inactivo','archivado') NOT NULL DEFAULT 'activo',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_anio_division` (`anio`,`division`),
  KEY `idx_turno` (`turno`),
  KEY `idx_ciclo` (`ciclo_lectivo`),
  KEY `fk_cursos_especialidad` (`especialidad_id`),
  KEY `fk_cursos_institucion` (`institucion_id`),
  CONSTRAINT `fk_cursos_especialidad` FOREIGN KEY (`especialidad_id`) REFERENCES `especialidades` (`id`),
  CONSTRAINT `fk_cursos_institucion` FOREIGN KEY (`institucion_id`) REFERENCES `instituciones` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `detalles_asistencia` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `registro_id` int(10) unsigned NOT NULL,
  `alumno_id` int(10) unsigned NOT NULL,
  `estado` enum('presente','ausente','llegada_tarde','ausente_con_presente','justificado','retirado_anticipado') NOT NULL DEFAULT 'ausente',
  `hora_llegada` time DEFAULT NULL,
  `minutos_tarde` smallint(5) unsigned DEFAULT NULL,
  `hora_retiro` time DEFAULT NULL,
  `observaciones` varchar(500) DEFAULT NULL,
  `modificado` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_registro_alumno` (`registro_id`,`alumno_id`),
  KEY `idx_alumno` (`alumno_id`),
  KEY `idx_estado` (`estado`),
  CONSTRAINT `fk_da_alumno` FOREIGN KEY (`alumno_id`) REFERENCES `usuarios` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_da_registro` FOREIGN KEY (`registro_id`) REFERENCES `registros_asistencia` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `especialidades` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `nombre` varchar(100) NOT NULL,
  `codigo` varchar(20) NOT NULL,
  `ciclo` enum('basico','superior') NOT NULL DEFAULT 'superior',
  `activo` tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_codigo` (`codigo`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `historial_cambios_asistencia` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `detalle_id` int(10) unsigned NOT NULL,
  `registro_id` int(10) unsigned NOT NULL,
  `alumno_id` int(10) unsigned NOT NULL,
  `estado_anterior` enum('presente','ausente','llegada_tarde','ausente_con_presente','justificado','retirado_anticipado') DEFAULT NULL,
  `estado_nuevo` enum('presente','ausente','llegada_tarde','ausente_con_presente','justificado','retirado_anticipado') NOT NULL,
  `modificado_por` int(10) unsigned NOT NULL,
  `motivo` text DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_detalle` (`detalle_id`),
  KEY `idx_registro` (`registro_id`),
  KEY `idx_alumno` (`alumno_id`),
  KEY `idx_modificador` (`modificado_por`),
  CONSTRAINT `fk_hca_alumno` FOREIGN KEY (`alumno_id`) REFERENCES `usuarios` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_hca_detalle` FOREIGN KEY (`detalle_id`) REFERENCES `detalles_asistencia` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_hca_modificador` FOREIGN KEY (`modificado_por`) REFERENCES `usuarios` (`id`),
  CONSTRAINT `fk_hca_registro` FOREIGN KEY (`registro_id`) REFERENCES `registros_asistencia` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `instituciones` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `nombre` varchar(150) NOT NULL,
  `nombre_corto` varchar(50) NOT NULL,
  `cue` varchar(20) DEFAULT NULL COMMENT 'Código Único de Establecimiento',
  `direccion` varchar(255) DEFAULT NULL,
  `telefono` varchar(30) DEFAULT NULL,
  `email_institucional` varchar(150) DEFAULT NULL,
  `logo_path` varchar(255) DEFAULT NULL,
  `activo` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `justificaciones` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `alumno_id` int(10) unsigned NOT NULL,
  `detalle_id` int(10) unsigned DEFAULT NULL COMMENT 'Asistencia específica que se justifica',
  `enviado_por` int(10) unsigned NOT NULL COMMENT 'padre_tutor_id o alumno_id',
  `tipo` enum('medica','personal','academica','otro') NOT NULL DEFAULT 'personal',
  `motivo` text NOT NULL,
  `archivo_path` varchar(500) DEFAULT NULL,
  `archivo_nombre` varchar(255) DEFAULT NULL,
  `archivo_tipo` varchar(50) DEFAULT NULL COMMENT 'pdf, png, jpeg',
  `estado` enum('pendiente','aprobada','rechazada') NOT NULL DEFAULT 'pendiente',
  `revisado_por` int(10) unsigned DEFAULT NULL,
  `fecha_revision` datetime DEFAULT NULL,
  `comentario_revisor` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_alumno` (`alumno_id`),
  KEY `idx_estado` (`estado`),
  KEY `idx_enviado_por` (`enviado_por`),
  KEY `fk_jus_detalle` (`detalle_id`),
  KEY `fk_jus_revisor` (`revisado_por`),
  CONSTRAINT `fk_jus_alumno` FOREIGN KEY (`alumno_id`) REFERENCES `usuarios` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_jus_detalle` FOREIGN KEY (`detalle_id`) REFERENCES `detalles_asistencia` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_jus_enviado` FOREIGN KEY (`enviado_por`) REFERENCES `usuarios` (`id`),
  CONSTRAINT `fk_jus_revisor` FOREIGN KEY (`revisado_por`) REFERENCES `usuarios` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `log_actividad` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `usuario_id` int(10) unsigned DEFAULT NULL,
  `accion` varchar(100) NOT NULL,
  `descripcion` text DEFAULT NULL,
  `tabla_afectada` varchar(100) DEFAULT NULL,
  `registro_id` int(10) unsigned DEFAULT NULL,
  `datos_anteriores` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`datos_anteriores`)),
  `datos_nuevos` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`datos_nuevos`)),
  `ip_address` varchar(45) DEFAULT NULL,
  `user_agent` varchar(500) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_usuario` (`usuario_id`),
  KEY `idx_accion` (`accion`),
  KEY `idx_created` (`created_at`),
  CONSTRAINT `fk_log_usuario` FOREIGN KEY (`usuario_id`) REFERENCES `usuarios` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `materias` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `institucion_id` int(10) unsigned NOT NULL DEFAULT 1,
  `nombre` varchar(150) NOT NULL COMMENT 'Matemática, Programación, etc.',
  `codigo` varchar(20) DEFAULT NULL,
  `especialidad_id` int(10) unsigned DEFAULT NULL COMMENT 'NULL = para todas las especialidades',
  `anio_correspondiente` tinyint(3) unsigned DEFAULT NULL COMMENT '1-7, NULL = para varios años',
  `activo` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `fk_materias_especialidad` (`especialidad_id`),
  KEY `fk_materias_institucion` (`institucion_id`),
  CONSTRAINT `fk_materias_especialidad` FOREIGN KEY (`especialidad_id`) REFERENCES `especialidades` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_materias_institucion` FOREIGN KEY (`institucion_id`) REFERENCES `instituciones` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `mensajes` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `conversacion_id` int(10) unsigned NOT NULL,
  `remitente_id` int(10) unsigned NOT NULL,
  `contenido` text NOT NULL,
  `tipo` enum('texto','archivo','imagen') NOT NULL DEFAULT 'texto',
  `archivo_path` varchar(500) DEFAULT NULL,
  `archivo_nombre` varchar(255) DEFAULT NULL,
  `archivo_tipo` varchar(50) DEFAULT NULL,
  `archivo_tamano` int(10) unsigned DEFAULT NULL COMMENT 'en bytes',
  `leido` tinyint(1) NOT NULL DEFAULT 0,
  `eliminado` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_conversacion` (`conversacion_id`),
  KEY `idx_remitente` (`remitente_id`),
  KEY `idx_created` (`created_at`),
  CONSTRAINT `fk_msg_conv` FOREIGN KEY (`conversacion_id`) REFERENCES `conversaciones` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_msg_remitente` FOREIGN KEY (`remitente_id`) REFERENCES `usuarios` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `notificaciones` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `institucion_id` int(10) unsigned NOT NULL DEFAULT 1,
  `creado_por` int(10) unsigned NOT NULL,
  `titulo` varchar(255) NOT NULL,
  `contenido` text NOT NULL,
  `tipo` enum('aviso','comunicado','alerta','recordatorio') NOT NULL DEFAULT 'aviso',
  `prioridad` enum('normal','alta','urgente') NOT NULL DEFAULT 'normal',
  `rol_destino` set('admin','directivo','preceptor','alumno','padre_tutor','todos') NOT NULL DEFAULT 'todos',
  `curso_id` int(10) unsigned DEFAULT NULL COMMENT 'NULL = para toda la institución',
  `activo` tinyint(1) NOT NULL DEFAULT 1,
  `fecha_expiracion` date DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_creador` (`creado_por`),
  KEY `idx_tipo` (`tipo`),
  KEY `idx_activo` (`activo`),
  KEY `fk_not_curso` (`curso_id`),
  CONSTRAINT `fk_not_creador` FOREIGN KEY (`creado_por`) REFERENCES `usuarios` (`id`),
  CONSTRAINT `fk_not_curso` FOREIGN KEY (`curso_id`) REFERENCES `cursos` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `notificaciones_leidas` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `notificacion_id` int(10) unsigned NOT NULL,
  `usuario_id` int(10) unsigned NOT NULL,
  `leida_en` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_notif_user` (`notificacion_id`,`usuario_id`),
  KEY `idx_usuario` (`usuario_id`),
  CONSTRAINT `fk_nl_notif` FOREIGN KEY (`notificacion_id`) REFERENCES `notificaciones` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_nl_user` FOREIGN KEY (`usuario_id`) REFERENCES `usuarios` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `preceptor_cursos` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `preceptor_id` int(10) unsigned NOT NULL,
  `curso_id` int(10) unsigned NOT NULL,
  `es_titular` tinyint(1) NOT NULL DEFAULT 1,
  `ciclo_lectivo` year(4) NOT NULL,
  `activo` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_preceptor_curso_ciclo` (`preceptor_id`,`curso_id`,`ciclo_lectivo`),
  KEY `idx_curso` (`curso_id`),
  CONSTRAINT `fk_pc_curso` FOREIGN KEY (`curso_id`) REFERENCES `cursos` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_pc_preceptor` FOREIGN KEY (`preceptor_id`) REFERENCES `usuarios` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `reemplazos_preceptores` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `preceptor_titular_id` int(10) unsigned NOT NULL,
  `preceptor_reemplazante_id` int(10) unsigned DEFAULT NULL,
  `curso_id` int(10) unsigned NOT NULL,
  `materia_id` int(10) unsigned DEFAULT NULL,
  `fecha` date NOT NULL,
  `turno` enum('mañana','tarde','vespertino') NOT NULL,
  `motivo` text DEFAULT NULL,
  `prioridad` enum('normal','alta','urgente') NOT NULL DEFAULT 'normal',
  `estado` enum('sin_asignar','asignado','realizado','cancelado') NOT NULL DEFAULT 'sin_asignar',
  `asignado_por` int(10) unsigned DEFAULT NULL,
  `notas` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_titular` (`preceptor_titular_id`),
  KEY `idx_fecha` (`fecha`),
  KEY `idx_estado` (`estado`),
  KEY `idx_materia` (`materia_id`),
  KEY `fk_rp_reemplazante` (`preceptor_reemplazante_id`),
  KEY `fk_rp_curso` (`curso_id`),
  KEY `fk_rp_asignador` (`asignado_por`),
  CONSTRAINT `fk_rp_asignador` FOREIGN KEY (`asignado_por`) REFERENCES `usuarios` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_rp_curso` FOREIGN KEY (`curso_id`) REFERENCES `cursos` (`id`),
  CONSTRAINT `fk_rp_materia` FOREIGN KEY (`materia_id`) REFERENCES `materias` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_rp_reemplazante` FOREIGN KEY (`preceptor_reemplazante_id`) REFERENCES `usuarios` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_rp_titular` FOREIGN KEY (`preceptor_titular_id`) REFERENCES `usuarios` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `registros_asistencia` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `curso_id` int(10) unsigned NOT NULL,
  `materia_id` int(10) unsigned NOT NULL,
  `preceptor_id` int(10) unsigned NOT NULL,
  `fecha` date NOT NULL,
  `modulo_horario` varchar(50) NOT NULL COMMENT 'Ej: 1ra Hora, 2da Hora',
  `bloque_horario` enum('primera_hora','segunda_hora') NOT NULL DEFAULT 'primera_hora',
  `hora_inicio` time DEFAULT NULL,
  `hora_fin` time DEFAULT NULL,
  `turno` enum('mañana','tarde','vespertino') NOT NULL,
  `cierre_mensual_id` int(10) unsigned DEFAULT NULL,
  `estado` enum('abierta','cerrada','modificada','anulada') NOT NULL DEFAULT 'abierta',
  `observaciones` text DEFAULT NULL,
  `cerrado_en` datetime DEFAULT NULL,
  `ciclo_lectivo` year(4) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_curso_materia_fecha_modulo` (`curso_id`,`materia_id`,`fecha`,`modulo_horario`),
  KEY `idx_fecha` (`fecha`),
  KEY `idx_preceptor` (`preceptor_id`),
  KEY `idx_materia` (`materia_id`),
  KEY `idx_cierre_mensual` (`cierre_mensual_id`),
  KEY `idx_estado` (`estado`),
  CONSTRAINT `fk_ra_cierre` FOREIGN KEY (`cierre_mensual_id`) REFERENCES `cierres_mensuales` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_ra_curso` FOREIGN KEY (`curso_id`) REFERENCES `cursos` (`id`),
  CONSTRAINT `fk_ra_materia` FOREIGN KEY (`materia_id`) REFERENCES `materias` (`id`),
  CONSTRAINT `fk_ra_preceptor` FOREIGN KEY (`preceptor_id`) REFERENCES `usuarios` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `resumen_asistencia_diaria` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `alumno_id` int(10) unsigned NOT NULL,
  `curso_id` int(10) unsigned NOT NULL,
  `fecha` date NOT NULL,
  `turno` enum('mañana','tarde','vespertino') NOT NULL,
  `faltas_total` decimal(3,2) NOT NULL DEFAULT 0.00,
  `tiene_justificacion` tinyint(1) NOT NULL DEFAULT 0,
  `detalle_calculo` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_resumen_asistencia` (`alumno_id`,`curso_id`,`fecha`,`turno`),
  KEY `idx_resumen_curso_fecha` (`curso_id`,`fecha`),
  CONSTRAINT `fk_rad_alumno` FOREIGN KEY (`alumno_id`) REFERENCES `usuarios` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_rad_curso` FOREIGN KEY (`curso_id`) REFERENCES `cursos` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `solicitudes_acceso` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `usuario_id` int(10) unsigned NOT NULL,
  `tipo` enum('alumno','vinculacion_padre') NOT NULL DEFAULT 'alumno',
  `datos_extra` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL COMMENT 'Info adicional de la solicitud' CHECK (json_valid(`datos_extra`)),
  `estado` enum('pendiente','aprobado','rechazado') NOT NULL DEFAULT 'pendiente',
  `revisado_por` int(10) unsigned DEFAULT NULL,
  `fecha_revision` datetime DEFAULT NULL,
  `motivo_rechazo` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_usuario` (`usuario_id`),
  KEY `idx_tipo_estado` (`tipo`,`estado`),
  KEY `fk_sa_revisor` (`revisado_por`),
  CONSTRAINT `fk_sa_revisor` FOREIGN KEY (`revisado_por`) REFERENCES `usuarios` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_sa_usuario` FOREIGN KEY (`usuario_id`) REFERENCES `usuarios` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `usuarios` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `institucion_id` int(10) unsigned NOT NULL DEFAULT 1,
  `nombre` varchar(100) NOT NULL,
  `apellido` varchar(100) NOT NULL,
  `dni` varchar(15) DEFAULT NULL COMMENT 'Solo para adultos: NULL para alumnos',
  `email` varchar(150) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `rol` enum('admin','directivo','preceptor','alumno','padre_tutor') NOT NULL,
  `estado` enum('activo','inactivo','pendiente','rechazado') NOT NULL DEFAULT 'pendiente',
  `foto_perfil` varchar(255) DEFAULT NULL,
  `telefono` varchar(30) DEFAULT NULL,
  `fecha_nacimiento` date DEFAULT NULL,
  `domicilio` varchar(255) DEFAULT NULL,
  `primer_acceso` tinyint(1) NOT NULL DEFAULT 1 COMMENT '1=debe cambiar contraseña',
  `token_recuperacion` varchar(255) DEFAULT NULL,
  `token_expiracion` datetime DEFAULT NULL,
  `ultimo_acceso` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_email` (`email`),
  KEY `idx_rol` (`rol`),
  KEY `idx_estado` (`estado`),
  KEY `fk_usuarios_institucion` (`institucion_id`),
  CONSTRAINT `fk_usuarios_institucion` FOREIGN KEY (`institucion_id`) REFERENCES `instituciones` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `vinculaciones` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `padre_tutor_id` int(10) unsigned NOT NULL,
  `alumno_id` int(10) unsigned NOT NULL,
  `relacion` enum('padre','madre','tutor','otro') NOT NULL DEFAULT 'tutor',
  `estado` enum('pendiente','aprobado','rechazado') NOT NULL DEFAULT 'pendiente',
  `aprobado_por` int(10) unsigned DEFAULT NULL,
  `fecha_aprobacion` datetime DEFAULT NULL,
  `token_vinculacion` varchar(255) DEFAULT NULL COMMENT 'Para opción 1: link por email',
  `token_expiracion` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_padre_alumno` (`padre_tutor_id`,`alumno_id`),
  KEY `idx_alumno` (`alumno_id`),
  KEY `idx_estado` (`estado`),
  KEY `fk_vin_aprobador` (`aprobado_por`),
  CONSTRAINT `fk_vin_alumno` FOREIGN KEY (`alumno_id`) REFERENCES `usuarios` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_vin_aprobador` FOREIGN KEY (`aprobado_por`) REFERENCES `usuarios` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_vin_padre` FOREIGN KEY (`padre_tutor_id`) REFERENCES `usuarios` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

SET FOREIGN_KEY_CHECKS = 1;
