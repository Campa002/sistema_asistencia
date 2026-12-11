<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../models/Curso.php';
require_once __DIR__ . '/../models/Asistencia.php';
require_once __DIR__ . '/../models/CalculadoraFaltas.php';
require_once __DIR__ . '/../models/RetiroAnticipado.php';
require_once __DIR__ . '/../models/Notificacion.php';
require_once __DIR__ . '/../models/Reporte.php';
require_once __DIR__ . '/../models/Matricula.php';
require_once __DIR__ . '/../models/Mensaje.php';
require_once __DIR__ . '/../models/Comunicado.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';

/**
 * Datos reales para el portal (SPA) de Preceptor. Reutiliza los modelos
 * existentes (Curso, Asistencia, Mensaje, Comunicado) — no duplica lógica de
 * cálculo de faltas ni toca ninguna de las funciones protegidas de
 * Asistencia.php. La fuente de "cursos a cargo" es `preceptor_cursos`
 * (relación real preceptor↔curso), no el preceptor_id de
 * `asignaciones_materias` (que para 12 cursos es un placeholder documentado).
 */
class PreceptorController {

    public static function portalData(int $preceptorId): array {
        $db = Database::getConnection();
        $cicloActual = Matricula::cicloLectivoActual();
        $hoy = self::hoyArgentina();

        $cursosCargo = self::cursosACargo($preceptorId, $cicloActual);

        $cursosData = [];
        $alumnosData = [];
        $cursoIds = [];
        foreach ($cursosCargo as $c) {
            $cursoId = (int) $c['curso_id'];
            $cursoIds[] = $cursoId;
            // Solo alumnos activos (matrícula y usuario): los trasladados o dados
            // de baja no aparecen en la toma, pero siguen en historial y reportes.
            $alumnosCurso = Curso::getAlumnosByCursoId($cursoId, $cicloActual, true);
            $nombreCurso = $c['anio'] . '° ' . $c['division'] . '°';
            $asistenciaAlumnos = Reporte::asistenciaAlumnosCurso($cursoId, $cicloActual);
            $cursosData[] = self::datosCurso($c, $cicloActual, $hoy, count($alumnosCurso));

            foreach ($alumnosCurso as $al) {
                $alumnosData[] = [
                    'id' => (int) $al['id'],
                    'last' => mb_strtoupper($al['apellido']),
                    'first' => $al['nombre'],
                    // Los alumnos NO cargan DNI al registrarse (reglas_del_sistema.md
                    // §4); si la BD no tiene un DNI real cargado, se deja vacío
                    // en vez de inventar o mostrar un placeholder.
                    'dni' => $al['dni'] ?? '',
                    'email' => $al['email'],
                    'course' => $nombreCurso,
                    'courseId' => $cursoId,
                    // Para sugerir mayor/menor de edad en el modal del retiro.
                    'nacimiento' => !empty($al['fecha_nacimiento']) ? $al['fecha_nacimiento'] : null,
                    'diasConClase' => $asistenciaAlumnos[(int) $al['id']]['dias_con_clase'] ?? 0,
                    // Presentes = días con clase − faltas.
                    'presentes' => $asistenciaAlumnos[(int) $al['id']]['presentes'] ?? 0,
                    'faltas' => $asistenciaAlumnos[(int) $al['id']]['faltas'] ?? 0,
                    'asistencia' => $asistenciaAlumnos[(int) $al['id']]['porcentaje'] ?? null,
                ];
            }
        }
        usort($alumnosData, fn($a, $b) => $a['last'] <=> $b['last']);

        // Asistencia de hoy (%) sobre todos los cursos a cargo
        $asistenciaHoyPct = self::asistenciaHoyPct($cursoIds, $hoy);

        // Historial: registros reales tomados por este preceptor
        $historial = [];
        $totalFinalizadas = 0;
        $totalModificadas = 0;
        $historialTotal = 0;
        $historialHorarios = [];
        if (!empty($cursoIds)) {
            ['finalizadas' => $totalFinalizadas, 'modificadas' => $totalModificadas] = self::totalesHistorial($preceptorId, $cicloActual);

            $paginaHistorial = self::paginaHistorial($preceptorId, $cicloActual, [], 1);
            $historial = $paginaHistorial['items'];
            $historialTotal = $paginaHistorial['total'];
            $historialHorarios = self::horariosHistorial($preceptorId, $cicloActual);
        }

        // Materias/horario reales por curso a cargo (asignaciones_materias)
        $horariosPorCurso = [];
        foreach ($cursoIds as $cid) {
            $horariosPorCurso[$cid] = self::asignacionesDeCurso($cid, $cicloActual);
        }

        // Mensajes: conversaciones reales del preceptor
        $conversaciones = Mensaje::getAllConversations($preceptorId);
        $msgsData = [];
        $mensajesPorConv = Mensaje::getMensajesDeConversaciones(array_column($conversaciones, 'id'));
        foreach ($conversaciones as $conv) {
            $otro = $conv['otroParticipante'];
            $mensajes = $mensajesPorConv[(int) $conv['id']] ?? [];
            $msgsData[] = [
                'id' => (int) $conv['id'],
                'from' => $otro ? ($otro['apellido'] . ', ' . $otro['nombre'] . ' (' . ucfirst(str_replace('_', ' ', $otro['rol'])) . ')') : ($conv['titulo'] ?? 'Conversación'),
                'alumno' => $conv['titulo'] ?? '',
                'preview' => $conv['ultimo_mensaje'] ?? '(sin mensajes)',
                'time' => $conv['ultimo_mensaje_fecha'] ? date('H:i', strtotime($conv['ultimo_mensaje_fecha'])) : '',
                'unread' => (int) $conv['no_leidos'],
                'conversation' => array_map(fn($m) => [
                    'id' => (int) $m['id'],
                    'dir' => (int) $m['remitente_id'] === $preceptorId ? 'out' : 'in',
                    'text' => $m['contenido'],
                    'time' => date('H:i', strtotime($m['created_at'])),
                ], $mensajes),
            ];
        }

        // Comunicados de la Dirección vigentes para preceptores (o para todos)
        require_once __DIR__ . '/../models/Notificacion.php';
        $avisos = Notificacion::avisosVigentes((int) $preceptorId, 'preceptor', 3);

        // Datos del propio preceptor
        $stmtU = $db->prepare("SELECT * FROM usuarios WHERE id = ?");
        $stmtU->execute([$preceptorId]);
        $usuario = $stmtU->fetch(PDO::FETCH_ASSOC);

        $turnos = array_values(array_unique(array_column($cursosData, 'turnoRaw')));
        $turnoResumen = count($turnos) === 1 ? $turnos[0] : (count($turnos) > 1 ? 'Múltiples turnos' : '');

        // Destinatarios permitidos para "Nuevo mensaje" (reglas §17, decisión
        // 3.5): padres/tutores vinculados y aprobados de alumnos de MIS
        // cursos, y Administración. Ya no Directivo. Misma lógica que
        // valida destinatarioPermitido() en enviarMensajeAjax().
        $contactos = [];
        if (!empty($cursoIds)) {
            $in = implode(',', array_fill(0, count($cursoIds), '?'));
            $stmtCont = $db->prepare("SELECT DISTINCT u.id, u.nombre, u.apellido,
                                              a.nombre AS alumno_nombre, a.apellido AS alumno_apellido
                                       FROM vinculaciones v
                                       JOIN usuarios u ON u.id = v.padre_tutor_id AND u.estado = 'activo'
                                       JOIN usuarios a ON a.id = v.alumno_id
                                       JOIN alumno_cursos ac ON ac.alumno_id = v.alumno_id AND ac.ciclo_lectivo = ?
                                       WHERE v.estado = 'aprobado' AND ac.curso_id IN ($in)
                                       ORDER BY u.apellido, u.nombre");
            $stmtCont->execute([$cicloActual, ...$cursoIds]);
            foreach ($stmtCont->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $contactos[] = [
                    'id' => (int) $row['id'],
                    'nombre' => $row['apellido'] . ', ' . $row['nombre'] . ' (Padre/Tutor de ' . $row['alumno_apellido'] . ', ' . $row['alumno_nombre'] . ')',
                    'rol' => 'padre_tutor',
                ];
            }
        }
        $stmtInst = $db->prepare("SELECT id, nombre, apellido, rol FROM usuarios
                                   WHERE rol = 'admin' AND estado = 'activo'
                                   ORDER BY rol, apellido, nombre");
        $stmtInst->execute();
        foreach ($stmtInst->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $contactos[] = [
                'id' => (int) $row['id'],
                'nombre' => $row['apellido'] . ', ' . $row['nombre'] . ' (' . ucfirst($row['rol']) . ')',
                'rol' => $row['rol'],
            ];
        }

        // Justificaciones reales de alumnos de MIS cursos (justificaciones.detalle_id
        // -> detalles_asistencia -> registros_asistencia -> curso). Reutiliza
        // la tabla existente tal cual, sin joins inventados.
        $justificaciones = [];
        if (!empty($cursoIds)) {
            $in = implode(',', array_fill(0, count($cursoIds), '?'));
            $stmtJ = $db->prepare("SELECT j.*, u.nombre AS alumno_nombre, u.apellido AS alumno_apellido,
                                          reg.fecha, reg.curso_id, c.anio, c.division, m.nombre AS materia_nombre,
                                          ev.nombre AS enviado_por_nombre, ev.apellido AS enviado_por_apellido, ev.rol AS enviado_por_rol
                                   FROM justificaciones j
                                   JOIN detalles_asistencia da ON da.id = j.detalle_id
                                   JOIN registros_asistencia reg ON reg.id = da.registro_id
                                   JOIN cursos c ON c.id = reg.curso_id
                                   JOIN materias m ON m.id = reg.materia_id
                                   JOIN usuarios u ON u.id = j.alumno_id
                                   JOIN usuarios ev ON ev.id = j.enviado_por
                                   WHERE reg.curso_id IN ($in)
                                   ORDER BY (j.estado = 'pendiente') DESC, j.created_at DESC
                                   LIMIT 50");
            $stmtJ->execute($cursoIds);
            $justificaciones = $stmtJ->fetchAll(PDO::FETCH_ASSOC);
        }

        return [
            'usuario' => $usuario,
            'turnoResumen' => $turnoResumen,
            'cursos' => $cursosData,
            'alumnos' => $alumnosData,
            'horariosPorCurso' => $horariosPorCurso,
            'historial' => $historial,
            'historialTotal' => $historialTotal,
            'historialHorarios' => $historialHorarios,
            'historialPorPagina' => self::HISTORIAL_POR_PAGINA,
            'totalFinalizadas' => $totalFinalizadas,
            'totalModificadas' => $totalModificadas,
            'asistenciaHoyPct' => $asistenciaHoyPct,
            'msgs' => $msgsData,
            'avisos' => $avisos,
            'contactos' => $contactos,
            'justificaciones' => $justificaciones,
            // Notificaciones por rol/curso o dirigidas a este preceptor (H13).
            'notificaciones' => Notificacion::visiblesPara($preceptorId, 'preceptor', null, 30),
            'notifNoLeidas' => Notificacion::contarNoLeidas($preceptorId, 'preceptor'),
            // Bloques (turno principal u otro turno) con clases según el
            // horario pero sin asistencia tomada, últimos 30 días.
            'bloquesSinToma' => Reporte::bloquesSinTomaCursos($cursoIds, (new DateTimeImmutable('-30 days'))->format('Y-m-d'), 20),
            'fechaHoyLarga' => self::fechaLarga($hoy),
            'hoy' => $hoy,
            'cicloLectivo' => $cicloActual,
        ];
    }

    /** Cursos activos a cargo del preceptor en el ciclo (preceptor_cursos). Con $cursoId, solo ese. */
    private static function cursosACargo(int $preceptorId, int $cicloActual, ?int $cursoId = null): array {
        $stmt = Database::getConnection()->prepare("SELECT pc.curso_id, pc.es_titular, c.anio, c.division, c.turno, c.aula,
                                      esp.nombre AS especialidad_nombre
                               FROM preceptor_cursos pc
                               JOIN cursos c ON c.id = pc.curso_id
                               LEFT JOIN especialidades esp ON esp.id = c.especialidad_id
                               WHERE pc.preceptor_id = ? AND pc.activo = 1 AND pc.ciclo_lectivo = ? AND c.estado = 'activo'"
                               . ($cursoId !== null ? " AND pc.curso_id = ?" : '') . "
                               ORDER BY c.anio, c.division");
        $stmt->execute($cursoId !== null ? [$preceptorId, $cicloActual, $cursoId] : [$preceptorId, $cicloActual]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Un curso a cargo como lo usa el panel (tarjetas de Asistencia y tabla
     * "Cursos a Cargo"): materias de hoy con su estado, estado general, días
     * con clase y % de asistencia del ciclo. Lo usan portalData() y la
     * respuesta de guardarAsistenciaAjax(), así la pantalla se actualiza sin
     * recargar.
     */
    private static function datosCurso(array $c, int $cicloActual, string $hoy, int $cantidadAlumnos): array {
        $cursoId = (int) $c['curso_id'];
        $diaSemanaHoy = (int) (new DateTimeImmutable($hoy))->format('N'); // 1=Lunes...7=Domingo
        // Días con clase y asistencia del ciclo (misma fuente que el
        // alumno, el tutor y Reportes).
        $asistenciaCurso = Reporte::asistenciaPorCurso(['curso_id' => $cursoId] + Reporte::filtrosCiclo($cicloActual))[0] ?? null;

        // Estado del día POR MATERIA/MÓDULO agendado hoy para este curso
        // (reglas_del_sistema.md §5 + tu ejemplo: Química 07:35-09:35
        // puede quedar COMPLETA mientras Historia 09:55-11:55 sigue
        // PENDIENTE, el mismo curso, el mismo día). Antes acá se calculaba
        // un único estado para todo el curso, así que en cuanto se tomaba
        // UNA materia, el curso entero pasaba a "Completa" y ocultaba que
        // todavía quedaban módulos pendientes.
        $modulosHoy = self::modulosDeHoy($cursoId, $cicloActual, $hoy, $diaSemanaHoy);
        $totalModulos = count($modulosHoy);
        $completados = count(array_filter($modulosHoy, fn($m) => $m['status'] === 'completa'));

        if ($totalModulos === 0) {
            $statusGeneral = 'sin_clases'; // no hay materias agendadas hoy para este curso
        } elseif ($completados === $totalModulos) {
            $statusGeneral = 'completa';
        } elseif ($completados > 0) {
            $statusGeneral = 'parcial';
        } else {
            $statusGeneral = 'pendiente';
        }
        $ultimaActualizacion = null;
        foreach ($modulosHoy as $m) {
            if ($m['updated'] !== null) {
                $ultimaActualizacion = $m['updated'];
            }
        }

        return [
            'id' => $cursoId,
            'name' => $c['anio'] . '° ' . $c['division'] . '°',
            'spec' => $c['especialidad_nombre'] ?? 'General',
            'turno' => 'Turno ' . ucfirst($c['turno']),
            'turnoRaw' => $c['turno'],
            'alumnos' => $cantidadAlumnos,
            'status' => $statusGeneral, // 'completa' | 'parcial' | 'pendiente' | 'sin_clases'
            'updated' => $ultimaActualizacion,
            'esTitular' => (bool) $c['es_titular'],
            'modulosHoy' => $modulosHoy,
            'totalModulosHoy' => $totalModulos,
            'completadosHoy' => $completados,
            'diasConClase' => $asistenciaCurso['dias_con_clase'] ?? 0,
            'asistencia' => $asistenciaCurso['porcentaje'] ?? null,
        ];
    }

    /** % de asistencia de hoy (tomas en que el alumno asistió sobre el total) de los cursos a cargo. */
    private static function asistenciaHoyPct(array $cursoIds, string $hoy): ?float {
        if (empty($cursoIds)) return null;
        $in = implode(',', array_fill(0, count($cursoIds), '?'));
        $stmtHoy = Database::getConnection()->prepare("SELECT det.estado, COUNT(*) n
                                  FROM detalles_asistencia det
                                  JOIN registros_asistencia reg ON reg.id = det.registro_id
                                  WHERE reg.curso_id IN ($in) AND reg.fecha = ? AND reg.estado != 'anulada'
                                  GROUP BY det.estado");
        $stmtHoy->execute([...$cursoIds, $hoy]);
        $porEstado = [];
        $total = 0;
        foreach ($stmtHoy->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $porEstado[$r['estado']] = (int) $r['n'];
            $total += (int) $r['n'];
        }
        if ($total === 0) return null;
        return round((CalculadoraFaltas::asistieronDeConteo($porEstado) / $total) * 100, 1);
    }

    /**
     * Contadores del Historial en el ciclo lectivo (no solo de los 30 que se
     * listan). Una toma guardada ya está finalizada; modificada = corregida
     * por Dirección o con algún alumno cambiado después de tomarla
     * (detalles.modificado).
     */
    private static function totalesHistorial(int $preceptorId, int $cicloActual): array {
        $stmtTot = Database::getConnection()->prepare("SELECT COUNT(*) AS total,
                                        COALESCE(SUM(ra.estado = 'modificada' OR EXISTS (
                                            SELECT 1 FROM detalles_asistencia d WHERE d.registro_id = ra.id AND d.modificado = 1)), 0) AS modificadas
                                 FROM registros_asistencia ra
                                 WHERE ra.preceptor_id = ? AND ra.estado != 'anulada' AND ra.ciclo_lectivo = ?");
        $stmtTot->execute([$preceptorId, $cicloActual]);
        $tot = $stmtTot->fetch(PDO::FETCH_ASSOC) ?: [];
        return ['finalizadas' => (int) ($tot['total'] ?? 0), 'modificadas' => (int) ($tot['modificadas'] ?? 0)];
    }

    /** Registros del Historial que se traen por página (filtros y "Ver más"). */
    private const HISTORIAL_POR_PAGINA = 30;

    /**
     * Una página del Historial del preceptor con los filtros de la pantalla
     * (curso/división, horario, turno, fecha y materia). Se filtra en SQL
     * sobre todo el ciclo lectivo, no sobre los registros ya cargados.
     */
    private static function paginaHistorial(int $preceptorId, int $cicloActual, array $filtros, int $pagina): array {
        $filtros = array_merge($filtros, ['preceptor_id' => $preceptorId, 'ciclo_lectivo' => $cicloActual]);
        $res = Asistencia::getAll($filtros, $pagina, self::HISTORIAL_POR_PAGINA);
        $ids = array_map('intval', array_column($res['registros'], 'id'));
        $conteos = Asistencia::conteoEstadosPorRegistro($ids);
        $conCambios = [];
        if ($ids) {
            $inIds = implode(',', array_fill(0, count($ids), '?'));
            $stmtMod = Database::getConnection()->prepare("SELECT DISTINCT registro_id FROM detalles_asistencia WHERE modificado = 1 AND registro_id IN ($inIds)");
            $stmtMod->execute($ids);
            $conCambios = array_flip(array_map('intval', $stmtMod->fetchAll(PDO::FETCH_COLUMN)));
        }
        $items = [];
        foreach ($res['registros'] as $reg) {
            $items[] = self::itemHistorial($reg, $conteos[(int) $reg['id']] ?? [], isset($conCambios[(int) $reg['id']]));
        }
        return ['items' => $items, 'total' => (int) $res['total'], 'pagina' => (int) $res['page_num'], 'paginas' => (int) $res['total_pages']];
    }

    /** Horarios (bloques) en que el preceptor tomó asistencia en el ciclo, para el filtro. */
    private static function horariosHistorial(int $preceptorId, int $cicloActual): array {
        $stmt = Database::getConnection()->prepare("SELECT DISTINCT TIME_FORMAT(hora_inicio, '%H:%i') AS inicio, TIME_FORMAT(hora_fin, '%H:%i') AS fin
                                                    FROM registros_asistencia
                                                    WHERE preceptor_id = ? AND ciclo_lectivo = ? AND hora_inicio IS NOT NULL AND hora_fin IS NOT NULL
                                                    ORDER BY inicio, fin");
        $stmt->execute([$preceptorId, $cicloActual]);
        return array_map(fn($h) => ['valor' => $h['inicio'] . '-' . $h['fin'], 'texto' => $h['inicio'] . ' a ' . $h['fin']], $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /**
     * GET preceptor/historial_ajax: página filtrada del Historial. Solo se
     * aceptan cursos a cargo; un filtro con formato inválido se ignora.
     */
    public static function historialAjax(): void {
        require_role('preceptor');
        header('Content-Type: application/json');
        $preceptorId = (int) $_SESSION['usuario_id'];
        $cicloActual = Matricula::cicloLectivoActual();

        $filtros = [];
        $cursoId = (int) input('curso_id', 0);
        if ($cursoId > 0) {
            if (!self::cursosACargo($preceptorId, $cicloActual, $cursoId)) {
                http_response_code(403);
                echo json_encode(['ok' => false, 'error' => 'No tenés ese curso asignado.']);
                return;
            }
            $filtros['curso_id'] = $cursoId;
        }
        $turno = trim((string) input('turno', ''));
        if (in_array($turno, ['mañana', 'tarde', 'vespertino'], true)) {
            $filtros['turno'] = $turno;
        }
        $horario = trim((string) input('horario', ''));
        if (preg_match('/^(\d{2}:\d{2})-(\d{2}:\d{2})$/', $horario, $m)) {
            $filtros['hora_inicio'] = $m[1];
            $filtros['hora_fin'] = $m[2];
        }
        $fecha = trim((string) input('fecha', ''));
        $fechaObj = DateTimeImmutable::createFromFormat('!Y-m-d', $fecha);
        if ($fechaObj && $fechaObj->format('Y-m-d') === $fecha) {
            $filtros['fecha_desde'] = $fecha;
            $filtros['fecha_hasta'] = $fecha;
        }
        $materia = mb_substr(trim((string) input('materia', '')), 0, 60);
        if ($materia !== '') {
            $filtros['materia'] = $materia;
        }
        $pagina = max(1, (int) input('pagina', 1));

        echo json_encode(['ok' => true] + self::paginaHistorial($preceptorId, $cicloActual, $filtros, $pagina));
    }

    /** Un registro como lo muestra el Historial del Preceptor. */
    private static function itemHistorial(array $reg, array $conteo, bool $conCambios): array {
        // Presentes = asistieron (presente, tarde o retiro); ausentes =
        // ausentes, justificados o no (mismo criterio que en todo el sistema).
        $presentes = CalculadoraFaltas::asistieronDeConteo($conteo);
        $horario = self::formatHorario($reg['hora_inicio'], $reg['hora_fin']);
        return [
            'registroId' => (int) $reg['id'],
            'cursoId' => (int) $reg['curso_id'],
            'course' => $reg['anio'] . '° ' . $reg['division'] . '° – ' . $reg['materia_nombre'],
            'date' => self::fechaCorta($reg['fecha']),
            // Turno de la clase (el otro turno muestra el suyo, no el del curso).
            'turno' => mb_convert_case($reg['turno'] ?: $reg['curso_turno'], MB_CASE_TITLE, 'UTF-8') . ' (' . $horario . ')',
            'presentes' => $presentes,
            'ausentes' => ($conteo['ausente'] ?? 0) + ($conteo['justificado'] ?? 0),
            'status' => $reg['estado'] !== 'anulada' ? 'completa' : 'anulada',
            'modified' => $reg['estado'] === 'modificada' || $conCambios,
            // editable_normal viene de Asistencia::decorateRegistro(): true
            // si el registro no está anulado y no es de una fecha futura
            // (ver Asistencia::editablePorPreceptor; no hay cierre mensual).
            'editable' => (bool) $reg['editable_normal'],
        ];
    }

    /**
     * Formateo de fechas 100% autocontenido (sin depender de
     * includes/helpers.php): la copia real de ese archivo en el servidor no
     * tiene format_date_short_argentina()/format_date_long_argentina() —ver
     * error "Call to undefined function"—, así que Preceptor deja de usarlas
     * en vez de arriesgar tocar un archivo compartido con el resto del sistema.
     */
    private static function fechaCorta(string $fecha): string {
        try {
            return (new DateTimeImmutable($fecha))->format('d/m/Y');
        } catch (Exception $e) {
            return $fecha;
        }
    }

    private static function fechaLarga(string $fecha): string {
        try {
            $dt = new DateTimeImmutable($fecha, new DateTimeZone('America/Argentina/Buenos_Aires'));
            $dias = ['Domingo', 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado'];
            $meses = ['', 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
            $diaSemana = $dias[(int) $dt->format('w')];
            $dia = (int) $dt->format('j');
            $mes = $meses[(int) $dt->format('n')];
            $anio = $dt->format('Y');
            return "{$diaSemana}, {$dia} de {$mes} de {$anio}";
        } catch (Exception $e) {
            return $fecha;
        }
    }

    private static function hoyArgentina(): string {
        return (new DateTimeImmutable('now', new DateTimeZone('America/Argentina/Buenos_Aires')))->format('Y-m-d');
    }

    /**
     * Horario real de materias de un curso (tabla asignaciones_materias),
     * consultado directamente por SQL en vez de Materia::getAsignaciones()
     * —esa copia real de models/Materia.php en el servidor no tiene ese
     * método, ver error "Call to undefined method"—. Evita tocar un modelo
     * compartido con Admin; se resuelve acá, solo para Preceptor.
     */
    private static function asignacionesDeCurso(int $cursoId, int $cicloLectivo): array {
        $db = Database::getConnection();
        $stmt = $db->prepare("SELECT am.materia_id, m.nombre AS materia_nombre,
                                      am.dia_semana, am.hora_inicio, am.hora_fin, am.modulo_horario
                               FROM asignaciones_materias am
                               JOIN materias m ON m.id = am.materia_id
                               WHERE am.curso_id = ? AND am.ciclo_lectivo = ? AND am.activo = 1
                               ORDER BY am.dia_semana, am.hora_inicio");
        $stmt->execute([$cursoId, $cicloLectivo]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Estado REAL de cada materia/módulo agendado hoy para un curso (una
     * entrada por cada fila de asignaciones_materias que caiga en el día de
     * la semana de hoy), consultando si existe un registro no anulado para
     * ESE curso + ESA materia + hoy + ESE módulo puntual. Esto es lo que
     * permite que, el mismo día, Química quede COMPLETA e Historia
     * PENDIENTE al mismo tiempo para el mismo curso (antes se calculaba un
     * único estado por curso, sin distinguir materia/módulo).
     */
    private static function modulosDeHoy(int $cursoId, int $cicloLectivo, string $hoy, int $diaSemanaHoy): array {
        $db = Database::getConnection();
        $asignaciones = self::asignacionesDeCurso($cursoId, $cicloLectivo);
        $modulos = [];

        // Hora real de "ahora" (huso Argentina) — solo se usa para decidir si
        // ya se puede tomar un módulo que todavía está pendiente. Una vez que
        // "ahora" alcanza la hora de inicio, el módulo queda habilitado para
        // el resto del día aunque después pase más tiempo (nunca se vuelve a
        // deshabilitar): reglas_del_sistema.md — "antes del horario: no
        // habilitar; durante/después: habilitar hasta que se complete".
        $horaActual = (new DateTimeImmutable('now', new DateTimeZone('America/Argentina/Buenos_Aires')))->format('H:i');
        $esHoyReal = ($hoy === self::hoyArgentina());

        foreach ($asignaciones as $a) {
            if ((int) $a['dia_semana'] !== $diaSemanaHoy) {
                continue;
            }

            $stmt = $db->prepare("SELECT id, estado, updated_at FROM registros_asistencia
                                   WHERE curso_id = ? AND materia_id = ? AND fecha = ? AND modulo_horario = ?
                                     AND estado != 'anulada'
                                   LIMIT 1");
            $stmt->execute([$cursoId, $a['materia_id'], $hoy, $a['modulo_horario']]);
            $reg = $stmt->fetch(PDO::FETCH_ASSOC);

            $horaInicioModulo = substr($a['hora_inicio'], 0, 5);
            // Solo se evalúa "todavía no llegó la hora" cuando modulosDeHoy se
            // está calculando para el día de HOY real; si en algún momento se
            // reutilizara para otra fecha, no tendría sentido bloquear por
            // horario de reloj.
            $habilitado = $reg || !$esHoyReal || $horaActual >= $horaInicioModulo;

            if ($reg) {
                $status = 'completa';
            } elseif ($habilitado) {
                $status = 'pendiente';
            } else {
                $status = 'no_habilitado';
            }

            $modulos[] = [
                'materiaId' => (int) $a['materia_id'],
                'materiaNombre' => $a['materia_nombre'],
                'moduloHorario' => $a['modulo_horario'],
                'horario' => $horaInicioModulo . ' - ' . substr($a['hora_fin'], 0, 5),
                'status' => $status,
                'registroId' => $reg ? (int) $reg['id'] : null,
                'updated' => ($reg && $reg['updated_at']) ? date('H:i', strtotime($reg['updated_at'])) : null,
            ];
        }

        return $modulos;
    }

    /** Códigos cortos de la UI del preceptor → estado de detalles_asistencia. */
    private const MAPA_ESTADOS = [
        'p' => 'presente',
        'a' => 'ausente',
        't' => 'llegada_tarde',
        'ra' => 'retirado_anticipado',
        'j' => 'justificado',
    ];

    /**
     * Normaliza el estado de un alumno con su hora de llegada.
     * - 't': exige hora (si $horaObligatoria) y guarda los minutos de
     *   atraso contra $horaInicioClase. Una llegada tarde es siempre
     *   llegada tarde, llegue a la hora que llegue.
     * - cualquier otro estado: hora y minutos quedan en NULL.
     * Devuelve ['codigo', 'hora_llegada', 'minutos_tarde'] o ['error' => ...].
     */
    private static function procesarLlegada(string $codigo, $hora, ?string $horaInicioClase, bool $horaObligatoria): array {
        $resultado = ['codigo' => $codigo, 'hora_llegada' => null, 'minutos_tarde' => null];
        if ($codigo !== 't') {
            return $resultado;
        }
        $hora = trim((string) ($hora ?? ''));
        if ($hora === '') {
            if ($horaObligatoria) {
                return ['error' => 'Indicá la hora de llegada de cada alumno que llegó tarde'];
            }
            return $resultado;
        }
        if (CalculadoraFaltas::aMinutos($hora) === null || !$horaInicioClase || CalculadoraFaltas::aMinutos($horaInicioClase) === null) {
            return ['error' => 'Hora de llegada inválida'];
        }
        $minutos = min(CalculadoraFaltas::minutosTarde($horaInicioClase, $hora), 600);
        $resultado['hora_llegada'] = substr($hora, 0, 5) . ':00';
        $resultado['minutos_tarde'] = $minutos;
        return $resultado;
    }

    /**
     * Datos del retiro anticipado de cada alumno marcado RA en la toma o en
     * la edición del Historial (el botón RA abre el modal del retiro y sus
     * datos viajan con la planilla en retiro[alumnoId][...]).
     * - RA con datos enviados: se validan con RetiroAnticipado::validar() y
     *   la hora no puede ser anterior al inicio de la clase.
     * - RA que ya estaba guardado y no se reenvía: se conserva como estaba.
     * - RA nuevo sin datos: error.
     * $codigos: [alumnoId => código]; $actuales: [alumnoId => detalle guardado].
     * Devuelve [[alumnoId => datos validados | null (conservar)], error | null].
     */
    private static function datosRetiros(array $codigos, $retirosPost, array $actuales, ?string $horaInicioClase, array $nombres): array {
        $retirosPost = is_array($retirosPost) ? $retirosPost : [];
        $datos = [];
        foreach ($codigos as $alumnoId => $codigo) {
            if ($codigo !== 'ra') continue;
            $enviado = $retirosPost[$alumnoId] ?? $retirosPost[(string) $alumnoId] ?? null;
            $nombre = $nombres[$alumnoId] ?? "alumno #$alumnoId";
            if (!is_array($enviado)) {
                if (($actuales[$alumnoId]['estado'] ?? null) === 'retirado_anticipado') {
                    $datos[$alumnoId] = null;
                    continue;
                }
                return [[], "Completá los datos del retiro anticipado de $nombre (botón RA)."];
            }
            [$d, $error] = RetiroAnticipado::validar($enviado);
            if ($error !== null) {
                return [[], "$error ($nombre)"];
            }
            if ($horaInicioClase && $d['hora_retiro'] < substr($horaInicioClase, 0, 5) . ':00') {
                return [[], 'La hora del retiro no puede ser anterior al inicio de la clase (' . substr($horaInicioClase, 0, 5) . "): $nombre."];
            }
            $datos[$alumnoId] = $d;
        }
        return [$datos, null];
    }

    /**
     * Hora de retiro que se guarda en el detalle: la del modal, la que ya
     * tenía si el retiro se conserva, o NULL si el alumno no es RA.
     */
    private static function horaRetiroDetalle(string $codigo, ?array $datosRetiro, ?array $actual): ?string {
        if ($codigo !== 'ra') return null;
        if ($datosRetiro) return $datosRetiro['hora_retiro'];
        return $actual['hora_retiro'] ?? null;
    }

    /**
     * Guarda en retiros_anticipados lo que se confirmó en el modal, después
     * de guardar la planilla: crea el retiro (y avisa a los tutores) o
     * corrige el que ya estaba; si un alumno dejó de ser RA, se borra su
     * retiro.
     */
    private static function guardarRetiros(int $registroId, string $fecha, array $codigos, array $datosRetiros, int $preceptorId): void {
        $db = Database::getConnection();
        $detalles = [];
        foreach (Asistencia::getDetallesByRegistroId($registroId) as $d) $detalles[(int) $d['alumno_id']] = $d;
        $guardados = RetiroAnticipado::porDetalles(array_column($detalles, 'id'));
        require_once __DIR__ . '/../models/AvisoAutomatico.php';
        require_once __DIR__ . '/../models/LogActividad.php';

        foreach ($codigos as $alumnoId => $codigo) {
            $detalle = $detalles[$alumnoId] ?? null;
            if (!$detalle) continue;
            $detalleId = (int) $detalle['id'];
            $guardado = $guardados[$detalleId] ?? null;

            if ($codigo !== 'ra') {
                if ($guardado) {
                    RetiroAnticipado::eliminar($db, (int) $guardado['id']);
                    try {
                        LogActividad::registrar($preceptorId, 'QUITAR_RETIRO', "Quitó el retiro anticipado del detalle #$detalleId", 'retiros_anticipados', (int) $guardado['id'], null, null);
                    } catch (Exception $e) {
                        // Best-effort.
                    }
                }
                continue;
            }
            $datos = $datosRetiros[$alumnoId] ?? null;
            if ($datos === null) continue; // se conserva el retiro guardado

            if ($guardado) {
                if (!RetiroAnticipado::cambio($guardado, $datos)) continue;
                RetiroAnticipado::actualizar($db, (int) $guardado['id'], $datos, $preceptorId);
                $retiroId = (int) $guardado['id'];
                $accion = 'EDITAR_RETIRO';
            } else {
                $retiroId = RetiroAnticipado::crear($db, $detalleId, $alumnoId, $registroId, $fecha, $datos, $preceptorId);
                AvisoAutomatico::retiro($retiroId, $preceptorId);
                $accion = 'REGISTRAR_RETIRO';
            }
            try {
                LogActividad::registrar($preceptorId, $accion, "Retiro anticipado (detalle #$detalleId): {$datos['motivo']}", 'retiros_anticipados', $retiroId, null,
                    array_diff_key($datos, ['adulto_dni' => null]));
            } catch (Exception $e) {
                // Best-effort.
            }
        }
    }

    /** [alumnoId => datos del retiro para el modal] de los RA de un registro. */
    private static function retirosParaModal(array $alumnos): array {
        $porDetalle = [];
        foreach ($alumnos as $a) {
            if (($a['estado'] ?? null) === 'retirado_anticipado' && !empty($a['detalle_id'])) $porDetalle[(int) $a['detalle_id']] = (int) $a['id'];
        }
        $out = [];
        foreach (RetiroAnticipado::porDetalles(array_keys($porDetalle)) as $detalleId => $r) {
            $out[$porDetalle[$detalleId]] = RetiroAnticipado::paraModal($r);
        }
        return $out;
    }

    /**
     * Turno real de una clase agendada. asignaciones_materias.modulo_horario
     * guarda el turno ("Mañana", "Tarde", "Vespertino"); si tuviera otro
     * valor, se deduce de la hora de inicio con los bloques institucionales.
     * En un curso de doble turno las clases de la tarde tienen que quedar
     * con turno 'tarde' para que el cálculo por turno sea correcto (N6).
     */
    private static function turnoDeAsignacion(array $asignacion): string {
        return CalculadoraFaltas::turnoDeClase($asignacion['modulo_horario'] ?? null, $asignacion['hora_inicio'] ?? null);
    }

    /**
     * Crea la toma de asistencia del preceptor, o la actualiza si ya hay una
     * abierta para el mismo curso + materia + fecha + módulo. La
     * actualización usa Asistencia::actualizarDetallesPreceptor(), que no
     * pasa el registro a 'modificada' (reservado al Admin, hallazgos H6/N1).
     */
    private static function registrarTomaPreceptorLocal(
        int $cursoId,
        int $materiaId,
        int $preceptorId,
        string $fecha,
        string $turno,
        string $moduloHorario,
        string $horaInicio,
        string $horaFin,
        int $cicloLectivo,
        array $estadosPorAlumno
    ): array {
        $turno = in_array($turno, ['mañana', 'tarde', 'vespertino'], true) ? $turno : 'mañana';
        $estados = [];
        foreach ($estadosPorAlumno as $alumnoId => $entrada) {
            $estados[(int) $alumnoId] = [
                'estado' => self::MAPA_ESTADOS[$entrada['codigo']] ?? 'ausente',
                'hora_llegada' => $entrada['hora_llegada'],
                'minutos_tarde' => $entrada['minutos_tarde'],
                'hora_retiro' => $entrada['hora_retiro'] ?? null,
            ];
        }
        $db = Database::getConnection();

        // ¿Ya existe una toma para este contexto exacto? (mismo índice único
        // que ya protege la tabla: curso_id + materia_id + fecha + modulo_horario)
        $existenteId = self::tomaExistente($cursoId, $materiaId, $fecha, $moduloHorario)['id'] ?? null;

        if ($existenteId) {
            $registroExistente = Asistencia::getById((int) $existenteId);
            if (!$registroExistente || !$registroExistente['editable_normal']) {
                return ['ok' => false, 'error' => 'Ya existe una toma de asistencia anulada para este curso, materia, fecha y módulo. No se puede volver a cargar.'];
            }

            // Edición "de preceptor": no pasa el registro a 'modificada'
            // (ese estado marca registros corregidos por Administración en
            // versiones anteriores).
            $res = Asistencia::actualizarDetallesPreceptor((int) $existenteId, $estados, $preceptorId, 'Actualización de toma de asistencia desde el portal de Preceptor.');
            if (!$res['ok']) {
                return ['ok' => false, 'error' => 'No se pudo actualizar la toma existente.'];
            }
            return ['ok' => true, 'accion' => 'actualizado', 'registroId' => (int) $existenteId];
        }

        try {
            $registroId = Asistencia::crearToma($cursoId, $materiaId, $preceptorId, $fecha, $turno, $moduloHorario,
                $horaInicio, $horaFin, $cicloLectivo, $estados);
        } catch (Exception $e) {
            // Condición de carrera (doble clic / dos pestañas): otra petición
            // ganó la inserción entre el SELECT y el INSERT — el índice único
            // de la tabla es la última línea de defensa contra el duplicado.
            if (str_contains($e->getMessage(), 'uq_curso_materia_fecha_modulo')) {
                return ['ok' => false, 'error' => 'Ya se registró una toma para este mismo curso, materia, fecha y módulo justo ahora. Recargá la pantalla antes de reintentar.'];
            }
            error_log('[PreceptorController] Error guardando toma de asistencia: ' . $e->getMessage());
            return ['ok' => false, 'error' => 'No se pudo guardar la toma de asistencia.'];
        }

        try {
            require_once __DIR__ . '/../models/NotificacionFaltas.php';
            foreach (array_keys($estadosPorAlumno) as $alumnoIdAfectado) {
                NotificacionFaltas::verificarYNotificar((int) $alumnoIdAfectado, (int) $preceptorId);
            }
        } catch (Exception $e) {
            // No interrumpe el flujo: la toma ya quedó guardada.
        }

        return ['ok' => true, 'accion' => 'creado', 'registroId' => $registroId];
    }

    /**
     * Arma el horario a mostrar directamente desde hora_inicio/hora_fin del
     * propio registro, SIN depender de Asistencia::getHorarioMostrable().
     * (Ese método no está presente en la copia real de models/Asistencia.php
     * del servidor — ver error "Call to undefined method" — por eso se evita
     * tocar ese archivo compartido con Admin y se resuelve acá, solo para
     * Preceptor, de forma autocontenida.)
     */
    private static function formatHorario(?string $horaInicio, ?string $horaFin): string {
        $inicio = $horaInicio ? substr($horaInicio, 0, 5) : '';
        $fin = $horaFin ? substr($horaFin, 0, 5) : '';
        $texto = trim($inicio . ' - ' . $fin, " -");
        return $texto !== '' ? $texto : '-';
    }

    /**
     * Envío real de un mensaje desde el portal de Preceptor (AJAX). Reutiliza
     * exactamente Mensaje::enviarMensaje()/crearConversacion(), igual que
     * AdminMensajesController, con la misma verificación de CSRF.
     */
    public static function enviarMensajeAjax(): void {
        require_role('preceptor');
        header('Content-Type: application/json');
        $userId = (int) $_SESSION['usuario_id'];

        if (!verify_csrf_token(input('csrf_token', ''))) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'Token de seguridad inválido.']);
            return;
        }

        $conversacionId = (int) input('conversacion_id', 0);
        $destinatarioId = (int) input('destinatario_id', 0);
        $contenido = trim((string) input('contenido', ''));

        if ($contenido === '') {
            http_response_code(422);
            echo json_encode(['ok' => false, 'error' => 'El mensaje no puede estar vacío.']);
            return;
        }

        if (!$conversacionId && $destinatarioId) {
            // Solo se permite iniciar conversación con un padre/tutor de un
            // alumno propio o con Administración.
            $permitido = self::destinatarioPermitido($userId, $destinatarioId);
            if (!$permitido) {
                http_response_code(403);
                echo json_encode(['ok' => false, 'error' => 'Destinatario no permitido.']);
                return;
            }
            $conversacionId = Mensaje::crearConversacion([$userId, $destinatarioId]);
        }

        if (!$conversacionId || !Mensaje::getConversacionById($conversacionId, $userId)) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'Conversación no encontrada.']);
            return;
        }

        // También al responder: todos los demás participantes tienen que
        // seguir siendo destinatarios permitidos (p. ej. no un directivo).
        foreach (Mensaje::otrosParticipantes((int) $conversacionId, $userId) as $otroId) {
            if (!self::destinatarioPermitido($userId, $otroId)) {
                http_response_code(403);
                echo json_encode(['ok' => false, 'error' => 'Esta conversación ya no está permitida para el rol Preceptor.']);
                return;
            }
        }

        $mensajeId = Mensaje::enviarMensaje($conversacionId, $userId, $contenido);
        try {
            require_once __DIR__ . '/../models/LogActividad.php';
            LogActividad::registrar($userId, 'ENVIAR_MENSAJE', "Envió un mensaje en la conversación #$conversacionId", 'mensajes', $conversacionId, null, null);
        } catch (Exception $e) {
            // El log de actividad es best-effort: si falla, el mensaje ya
            // quedó guardado y el preceptor no debe ver un error falso.
        }

        echo json_encode(['ok' => true, 'conversacionId' => (int) $conversacionId, 'mensajeId' => (int) $mensajeId, 'hora' => date('H:i')]);
    }

    /**
     * Guardado real de una toma de asistencia desde "Tomar Asistencia"
     * (AJAX), vía registrarTomaPreceptorLocal() — no duplica lógica de
     * faltas ni de resumen (Asistencia::calcularResumenDiario). Nunca confía en datos que
     * vienen del navegador sin verificarlos contra la BD real: curso propio,
     * materia realmente agendada para ese curso/día/horario, y alumnos
     * realmente matriculados en ese curso.
     */
    public static function guardarAsistenciaAjax(): void {
        require_role('preceptor');
        header('Content-Type: application/json');
        $preceptorId = (int) $_SESSION['usuario_id'];
        $cicloActual = Matricula::cicloLectivoActual();

        if (!verify_csrf_token(input('csrf_token', ''))) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'Token de seguridad inválido. Recargá la página e intentá de nuevo.']);
            return;
        }

        $cursoId = (int) input('curso_id', 0);
        $materiaId = (int) input('materia_id', 0);
        $diaSemana = (int) input('dia_semana', 0);
        $fecha = trim((string) input('fecha', ''));
        $estados = $_POST['estados'] ?? [];

        // 1) Curso realmente asignado a ESTE preceptor (nunca se confía en el
        // curso_id que llega del navegador sin este chequeo).
        $db = Database::getConnection();
        $stmtPC = $db->prepare("SELECT c.turno, c.estado AS curso_estado
                                 FROM preceptor_cursos pc
                                 JOIN cursos c ON c.id = pc.curso_id
                                 WHERE pc.preceptor_id = ? AND pc.curso_id = ? AND pc.activo = 1 AND pc.ciclo_lectivo = ?
                                 LIMIT 1");
        $stmtPC->execute([$preceptorId, $cursoId, $cicloActual]);
        $curso = $stmtPC->fetch(PDO::FETCH_ASSOC);
        if (!$curso) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'No tenés ese curso asignado.']);
            return;
        }
        if ($curso['curso_estado'] !== 'activo') {
            http_response_code(422);
            echo json_encode(['ok' => false, 'error' => 'Ese curso no está activo.']);
            return;
        }

        // 2) Hoy o un día anterior del ciclo lectivo (hora de Argentina):
        // nunca una fecha futura ni de otro ciclo.
        $hoy = self::hoyArgentina();
        if (!CalculadoraFaltas::fechaTomable($fecha, $hoy, $cicloActual)) {
            http_response_code(422);
            echo json_encode(['ok' => false, 'error' => 'La fecha tiene que ser hoy o un día anterior del ciclo lectivo ' . $cicloActual . '.']);
            return;
        }

        // 3) La materia/horario elegidos deben corresponder realmente al
        // horario agendado de ese curso ese día (asignaciones_materias),
        // nunca a un materia_id/horario inventado desde el navegador.
        $asignaciones = self::asignacionesDeCurso($cursoId, $cicloActual);
        $asignacion = null;
        foreach ($asignaciones as $a) {
            if ((int) $a['materia_id'] === $materiaId && (int) $a['dia_semana'] === $diaSemana) {
                $asignacion = $a;
                break;
            }
        }
        if (!$asignacion) {
            http_response_code(422);
            echo json_encode(['ok' => false, 'error' => 'Esa materia no está agendada para ese curso en el día seleccionado.']);
            return;
        }
        // Hoy, una clase que todavía no empezó no se puede tomar.
        $horaInicioClase = substr((string) $asignacion['hora_inicio'], 0, 5);
        $horaActual = (new DateTimeImmutable('now', new DateTimeZone('America/Argentina/Buenos_Aires')))->format('H:i');
        if ($fecha === $hoy && $horaActual < $horaInicioClase) {
            http_response_code(422);
            echo json_encode(['ok' => false, 'error' => "Esa clase todavía no empezó: se puede tomar desde las $horaInicioClase."]);
            return;
        }

        // 4) Set de alumnos válido: SIEMPRE el real (BD), nunca el que venga
        // del navegador. Se exige que estados cubra exactamente ese conjunto.
        require_once __DIR__ . '/../models/Curso.php';
        $alumnosCurso = Curso::getAlumnosByCursoId($cursoId, $cicloActual, true);
        $idsValidos = array_map(fn($a) => (int) $a['id'], $alumnosCurso);

        if (empty($idsValidos)) {
            http_response_code(422);
            echo json_encode(['ok' => false, 'error' => 'Ese curso no tiene alumnos matriculados.']);
            return;
        }

        // Si esa clase ya tiene una toma, se edita esa misma (no se crea otra
        // ni se borra la anterior): sus alumnos justificados conservan el
        // estado ('j' solo se acepta para ellos).
        $existente = self::tomaExistente($cursoId, $materiaId, $fecha, $asignacion['modulo_horario']);
        $justificados = [];
        $detallesActuales = [];
        if ($existente) {
            foreach (Asistencia::getDetallesByRegistroId((int) $existente['id']) as $d) {
                $detallesActuales[(int) $d['alumno_id']] = $d;
                if ($d['estado'] === 'justificado') $justificados[(int) $d['alumno_id']] = true;
            }
        }

        // Estados: p (presente), a (ausente), t (llegada tarde) y ra
        // (retirado anticipado). Para las llegadas tarde se exige la hora de
        // llegada y se guardan los minutos contra el inicio real del módulo.
        $estadosPermitidos = ['p', 'a', 't', 'ra', 'j'];
        $horasLlegada = is_array($_POST['hora_llegada'] ?? null) ? $_POST['hora_llegada'] : [];
        $horaInicioClase = substr($asignacion['hora_inicio'], 0, 5);
        $nombres = [];
        foreach ($alumnosCurso as $a) $nombres[(int) $a['id']] = trim($a['apellido'] . ', ' . $a['nombre'], ', ');

        $estadosValidados = [];
        foreach ($idsValidos as $alumnoId) {
            if (!array_key_exists((string) $alumnoId, $estados) && !array_key_exists($alumnoId, $estados)) {
                http_response_code(422);
                echo json_encode(['ok' => false, 'error' => 'Falta marcar el estado de uno o más alumnos del curso.']);
                return;
            }
            $codigo = $estados[$alumnoId] ?? $estados[(string) $alumnoId];
            if (!in_array($codigo, $estadosPermitidos, true) || ($codigo === 'j' && !isset($justificados[$alumnoId]))) {
                http_response_code(422);
                echo json_encode(['ok' => false, 'error' => 'Estado de asistencia inválido.']);
                return;
            }
            if ($codigo === 'j') {
                continue; // justificado: se conserva tal cual
            }
            $llegada = self::procesarLlegada($codigo, $horasLlegada[$alumnoId] ?? $horasLlegada[(string) $alumnoId] ?? null, $horaInicioClase, true);
            if (isset($llegada['error'])) {
                http_response_code(422);
                echo json_encode(['ok' => false, 'error' => $llegada['error'] . ' (' . ($nombres[$alumnoId] ?? "alumno #$alumnoId") . ').']);
                return;
            }
            $estadosValidados[$alumnoId] = $llegada;
        }
        // Cualquier ID enviado que no sea un alumno real de este curso se
        // descarta silenciosamente: no se procesa, no rompe el guardado.

        // Retiros anticipados (RA): sus datos vienen del modal del retiro.
        $codigos = array_map(fn($e) => $e['codigo'], $estadosValidados);
        [$datosRetiros, $errorRetiro] = self::datosRetiros($codigos, $_POST['retiro'] ?? null, $detallesActuales, $horaInicioClase, $nombres);
        if ($errorRetiro !== null) {
            http_response_code(422);
            echo json_encode(['ok' => false, 'error' => $errorRetiro]);
            return;
        }
        foreach ($estadosValidados as $alumnoId => &$entrada) {
            $entrada['hora_retiro'] = self::horaRetiroDetalle($entrada['codigo'], $datosRetiros[$alumnoId] ?? null, $detallesActuales[$alumnoId] ?? null);
        }
        unset($entrada);

        $resultado = self::registrarTomaPreceptorLocal(
            $cursoId,
            $materiaId,
            $preceptorId,
            $fecha,
            self::turnoDeAsignacion($asignacion),
            $asignacion['modulo_horario'],
            substr($asignacion['hora_inicio'], 0, 5),
            substr($asignacion['hora_fin'], 0, 5),
            $cicloActual,
            $estadosValidados
        );

        if (!$resultado['ok']) {
            http_response_code(409);
            echo json_encode($resultado);
            return;
        }
        self::guardarRetiros((int) $resultado['registroId'], $fecha, $codigos, $datosRetiros, $preceptorId);

        try {
            require_once __DIR__ . '/../models/LogActividad.php';
            LogActividad::registrar(
                $preceptorId,
                $resultado['accion'] === 'creado' ? 'CREAR_ASISTENCIA' : 'EDITAR_ASISTENCIA',
                "Preceptor tomó asistencia real del curso #$cursoId, materia #$materiaId, fecha $fecha (registro #{$resultado['registroId']})",
                'registros_asistencia',
                $resultado['registroId'],
                null,
                null
            );
        } catch (Exception $e) {
            // El log de actividad es best-effort: si falla, no debe tirar
            // abajo una asistencia que ya quedó guardada correctamente.
        }

        // Lo que antes se refrescaba recargando la página: el curso (materias
        // de hoy PENDIENTE → COMPLETA), el registro en el Historial y los
        // contadores del panel.
        Reporte::limpiarMemo();
        $registro = Asistencia::getById((int) $resultado['registroId']);
        $conteo = Asistencia::conteoEstadosPorRegistro([(int) $resultado['registroId']])[(int) $resultado['registroId']] ?? [];
        $stmtMod = $db->prepare("SELECT 1 FROM detalles_asistencia WHERE registro_id = ? AND modificado = 1 LIMIT 1");
        $stmtMod->execute([(int) $resultado['registroId']]);
        $cursoFila = self::cursosACargo($preceptorId, $cicloActual, $cursoId)[0] ?? null;

        echo json_encode([
            'ok' => true,
            'accion' => $resultado['accion'],
            'registroId' => $resultado['registroId'],
            'total' => count($estadosValidados) + count($justificados),
            'presentes' => count(array_filter($estadosValidados, fn($c) => in_array($c['codigo'], ['p', 't', 'ra'], true))),
            'curso' => $cursoFila ? self::datosCurso($cursoFila, $cicloActual, $hoy, count($idsValidos)) : null,
            'historial' => $registro ? self::itemHistorial($registro, $conteo, (bool) $stmtMod->fetchColumn()) : null,
            'totales' => self::totalesHistorial($preceptorId, $cicloActual)
                + ['asistenciaHoyPct' => self::asistenciaHoyPct(array_column(self::cursosACargo($preceptorId, $cicloActual), 'curso_id'), $hoy)],
        ]);
    }

    /** Toma no anulada o anulada (la que ocupa el índice único) de esa clase, o null. */
    private static function tomaExistente(int $cursoId, int $materiaId, string $fecha, string $moduloHorario): ?array {
        $stmt = Database::getConnection()->prepare("SELECT id, estado FROM registros_asistencia
                                                     WHERE curso_id = ? AND materia_id = ? AND fecha = ? AND modulo_horario = ? LIMIT 1");
        $stmt->execute([$cursoId, $materiaId, $fecha, $moduloHorario]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /**
     * Planilla ya guardada de una clase (curso + materia + fecha), para
     * editarla desde "Tomar Asistencia": al elegir una materia y fecha que ya
     * tienen asistencia, la pantalla carga las marcas existentes. Mismos
     * controles que el guardado: curso a cargo, fecha tomable y materia
     * agendada ese día de la semana. Si no hay toma, devuelve registroId null.
     */
    public static function tomaGuardadaAjax(): void {
        require_role('preceptor');
        header('Content-Type: application/json');
        $preceptorId = (int) $_SESSION['usuario_id'];
        $cicloActual = Matricula::cicloLectivoActual();
        $cursoId = (int) input('curso_id', 0);
        $materiaId = (int) input('materia_id', 0);
        $fecha = trim((string) input('fecha', ''));

        if (!self::cursosACargo($preceptorId, $cicloActual, $cursoId)) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'No tenés ese curso asignado.']);
            return;
        }
        if (!CalculadoraFaltas::fechaTomable($fecha, self::hoyArgentina(), $cicloActual)) {
            http_response_code(422);
            echo json_encode(['ok' => false, 'error' => 'La fecha tiene que ser hoy o un día anterior del ciclo lectivo ' . $cicloActual . '.']);
            return;
        }
        $diaSemana = (int) (new DateTimeImmutable($fecha))->format('N');
        $asignacion = null;
        foreach (self::asignacionesDeCurso($cursoId, $cicloActual) as $a) {
            if ((int) $a['materia_id'] === $materiaId && (int) $a['dia_semana'] === $diaSemana) {
                $asignacion = $a;
                break;
            }
        }
        if (!$asignacion) {
            http_response_code(422);
            echo json_encode(['ok' => false, 'error' => 'Esa materia no está agendada para ese curso en el día seleccionado.']);
            return;
        }

        $toma = self::tomaExistente($cursoId, $materiaId, $fecha, $asignacion['modulo_horario']);
        if (!$toma) {
            echo json_encode(['ok' => true, 'registroId' => null, 'alumnos' => []]);
            return;
        }
        $registro = Asistencia::getById((int) $toma['id']);
        $alumnosToma = Asistencia::getEditDataByRegistroId((int) $toma['id'])['alumnos'] ?? [];
        $retiros = self::retirosParaModal($alumnosToma);
        $alumnos = [];
        foreach ($alumnosToma as $a) {
            if ($a['detalle_id'] === null) continue; // sin marca en esa toma
            $alumnos[] = [
                'id' => (int) $a['id'],
                'estado' => self::codigoCortoEstado($a['estado']),
                'horaLlegada' => !empty($a['hora_llegada']) ? substr($a['hora_llegada'], 0, 5) : '',
                'retiro' => $retiros[(int) $a['id']] ?? null,
            ];
        }
        echo json_encode([
            'ok' => true,
            'registroId' => (int) $toma['id'],
            'editable' => (bool) ($registro['editable_normal'] ?? false),
            'alumnos' => $alumnos,
        ]);
    }

    /**
     * Datos reales de un registro para los modales "Ver Detalle" / "Editar"
     * del Historial (antes esos enlaces no hacían nada o abrían "Tomar
     * Asistencia" en blanco). Reutiliza Asistencia::getEditDataByRegistroId(),
     * que ya arma el estado guardado de cada alumno — no duplica esa lógica.
     * Solo se expone el registro si pertenece a ESTE preceptor (mismo alcance
     * que ya usa portalData() para listar el historial).
     */
    public static function detalleAsistenciaAjax(): void {
        require_role('preceptor');
        header('Content-Type: application/json');
        $preceptorId = (int) $_SESSION['usuario_id'];
        $registroId = (int) input('registro_id', 0);

        $registro = Asistencia::getById($registroId);
        if (!$registro || (int) $registro['preceptor_id'] !== $preceptorId) {
            http_response_code(404);
            echo json_encode(['ok' => false, 'error' => 'Registro no encontrado.']);
            return;
        }

        $editData = Asistencia::getEditDataByRegistroId($registroId);
        $horario = self::formatHorario($registro['hora_inicio'], $registro['hora_fin']);
        $retiros = self::retirosParaModal($editData['alumnos'] ?? []);

        echo json_encode([
            'ok' => true,
            'registroId' => $registroId,
            'curso' => $registro['anio'] . '° ' . $registro['division'] . '°',
            'materia' => $registro['materia_nombre'],
            'fecha' => self::fechaCorta($registro['fecha']),
            'turno' => ucfirst($registro['turno'] ?: $registro['curso_turno']) . ' (' . $horario . ')',
            // editable_normal = el mes del registro sigue abierto para el
            // preceptor (ver Asistencia::editablePorPreceptor).
            // Fuera de ese plazo, el modal se muestra en modo solo lectura.
            'editable' => (bool) $registro['editable_normal'],
            'alumnos' => array_map(fn($a) => [
                'id' => $a['id'],
                'nombre' => $a['apellido'] . ', ' . $a['nombre'],
                'dni' => $a['dni'] ?: '',
                'estado' => self::codigoCortoEstado($a['estado']),
                'estadoLabel' => self::estadoLabel($a['estado']),
                'horaLlegada' => !empty($a['hora_llegada']) ? substr($a['hora_llegada'], 0, 5) : '',
                'minutosTarde' => isset($a['minutos_tarde']) ? (int) $a['minutos_tarde'] : null,
                'nacimiento' => !empty($a['fecha_nacimiento']) ? $a['fecha_nacimiento'] : null,
                'retiro' => $retiros[(int) $a['id']] ?? null,
            ], $editData['alumnos'] ?? []),
            'fechaIso' => $registro['fecha'],
            'horaInicio' => $registro['hora_inicio'] ? substr($registro['hora_inicio'], 0, 5) : '',
        ]);
    }

    /**
     * Edición real de un registro ya existente desde el Historial del
     * Preceptor (reglas_del_sistema.md §3: "Puede modificar asistencias solo
     * dentro del mes activo"). Usa Asistencia::actualizarDetallesPreceptor():
     * audita y recalcula igual que el Admin, pero sin pasar el registro a
     * 'modificada'.
     */
    public static function editarAsistenciaAjax(): void {
        require_role('preceptor');
        header('Content-Type: application/json');
        $preceptorId = (int) $_SESSION['usuario_id'];

        if (!verify_csrf_token(input('csrf_token', ''))) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'Token de seguridad inválido. Recargá la página e intentá de nuevo.']);
            return;
        }

        $registroId = (int) input('registro_id', 0);
        $estados = $_POST['estados'] ?? [];

        $registro = Asistencia::getById($registroId);
        if (!$registro || (int) $registro['preceptor_id'] !== $preceptorId) {
            http_response_code(404);
            echo json_encode(['ok' => false, 'error' => 'Registro no encontrado.']);
            return;
        }

        if (!$registro['editable_normal']) {
            http_response_code(422);
            echo json_encode(['ok' => false, 'error' => 'Este registro no se puede editar: está anulado o es de una fecha futura.']);
            return;
        }

        // Set de alumnos válido: SIEMPRE el real (BD) del curso de este
        // registro, nunca el que venga del navegador.
        $alumnosCurso = Curso::getAlumnosByCursoId((int) $registro['curso_id'], (int) $registro['ciclo_lectivo']);
        $actuales = [];
        foreach (Asistencia::getDetallesByRegistroId($registroId) as $d) $actuales[(int) $d['alumno_id']] = $d;
        // Los que ya figuran en el registro y los activos (un trasladado
        // después de la toma sigue apareciendo en ese registro).
        $alumnosCurso = array_values(array_filter($alumnosCurso, fn($a) => isset($actuales[(int) $a['id']]) || Curso::esAlumnoActivo($a)));
        $idsValidos = array_map(fn($a) => (int) $a['id'], $alumnosCurso);

        $mapaEstados = self::MAPA_ESTADOS;
        $horasLlegada = is_array($_POST['hora_llegada'] ?? null) ? $_POST['hora_llegada'] : [];
        $horaInicioClase = $registro['hora_inicio'] ? substr($registro['hora_inicio'], 0, 5) : null;

        $estadosValidados = [];
        $codigos = [];
        foreach ($idsValidos as $alumnoId) {
            $codigo = $estados[$alumnoId] ?? $estados[(string) $alumnoId] ?? null;
            if ($codigo === null || !isset($mapaEstados[$codigo])) {
                continue; // el preceptor puede estar corrigiendo solo algunos alumnos
            }
            $estadoActual = $actuales[$alumnoId]['estado'] ?? null;
            // 'justificado' solo se asigna aprobando una justificación: en la
            // edición se conserva si ya estaba, nunca se pone a mano.
            if ($codigo === 'j') {
                continue;
            }
            $horaEnviada = $horasLlegada[$alumnoId] ?? $horasLlegada[(string) $alumnoId] ?? null;
            // Si sigue como llegada tarde sin hora nueva, se conserva la guardada.
            if ($codigo === 't' && trim((string) $horaEnviada) === '' && $estadoActual === 'llegada_tarde') {
                continue;
            }
            $llegada = self::procesarLlegada($codigo, $horaEnviada, $horaInicioClase, false);
            if (isset($llegada['error'])) {
                http_response_code(422);
                echo json_encode(['ok' => false, 'error' => $llegada['error'] . '.']);
                return;
            }
            $estadosValidados[$alumnoId] = [
                'estado' => $mapaEstados[$llegada['codigo']],
                'hora_llegada' => $llegada['hora_llegada'],
                'minutos_tarde' => $llegada['minutos_tarde'],
            ];
            $codigos[$alumnoId] = $llegada['codigo'];
        }

        // Retiros anticipados (RA): sus datos vienen del modal del retiro.
        $nombres = [];
        foreach ($alumnosCurso as $a) $nombres[(int) $a['id']] = trim($a['apellido'] . ', ' . $a['nombre'], ', ');
        [$datosRetiros, $errorRetiro] = self::datosRetiros($codigos, $_POST['retiro'] ?? null, $actuales, $horaInicioClase, $nombres);
        if ($errorRetiro !== null) {
            http_response_code(422);
            echo json_encode(['ok' => false, 'error' => $errorRetiro]);
            return;
        }
        foreach ($codigos as $alumnoId => $codigo) {
            $estadosValidados[$alumnoId]['hora_retiro'] = self::horaRetiroDetalle($codigo, $datosRetiros[$alumnoId] ?? null, $actuales[$alumnoId] ?? null);
        }

        if (empty($estadosValidados)) {
            http_response_code(422);
            echo json_encode(['ok' => false, 'error' => 'No se recibió ningún estado válido para actualizar.']);
            return;
        }

        $res = Asistencia::actualizarDetallesPreceptor($registroId, $estadosValidados, $preceptorId, 'Edición de asistencia desde el portal de Preceptor.');
        if (!$res['ok']) {
            http_response_code(409);
            echo json_encode(['ok' => false, 'error' => 'No se pudo guardar la edición.']);
            return;
        }
        self::guardarRetiros($registroId, $registro['fecha'], $codigos, $datosRetiros, $preceptorId);

        require_once __DIR__ . '/../models/LogActividad.php';
        try {
            LogActividad::registrar(
                $preceptorId,
                'EDITAR_ASISTENCIA',
                "Preceptor editó la asistencia del registro #$registroId",
                'registros_asistencia',
                $registroId,
                null,
                null
            );
        } catch (Exception $e) {
            // Best-effort: la edición ya quedó guardada aunque el log falle.
        }

        echo json_encode(['ok' => true, 'registroId' => $registroId]);
    }

    private static function codigoCortoEstado(string $estado): string {
        return match ($estado) {
            'presente' => 'p',
            'llegada_tarde' => 't',
            'retirado_anticipado' => 'ra',
            'justificado' => 'j',
            default => 'a',
        };
    }

    private static function estadoLabel(string $estado): string {
        return match ($estado) {
            'presente' => 'Presente',
            'ausente' => 'Ausente',
            'llegada_tarde' => 'Llegada tarde',
            'justificado' => 'Justificado',
            'retirado_anticipado' => 'Retirado anticipado',
            default => ucfirst($estado),
        };
    }

    /**
     * "Indicar ausencia" (Perfil del Preceptor): detecta, para la fecha
     * indicada, qué materias/módulos de SUS cursos quedan sin cobertura (no
     * tienen ya una asistencia tomada ese día) y genera un pedido de
     * reemplazo por cada una en `reemplazos_preceptores` — la misma tabla
     * que ya lee DirectivoController::portalData() para "Reemplazos
     * pendientes" (estado 'sin_asignar'). No se toca Directivo: alcanza con
     * insertar en la tabla que ya consulta.
     */
    public static function indicarAusenciaAjax(): void {
        require_role('preceptor');
        header('Content-Type: application/json');
        $preceptorId = (int) $_SESSION['usuario_id'];

        if (!verify_csrf_token(input('csrf_token', ''))) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'Token de seguridad inválido. Recargá la página e intentá de nuevo.']);
            return;
        }

        $fecha = trim((string) input('fecha', ''));
        $motivo = trim((string) input('motivo', ''));

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) {
            http_response_code(422);
            echo json_encode(['ok' => false, 'error' => 'Fecha inválida.']);
            return;
        }

        try {
            $fechaObj = new DateTimeImmutable($fecha);
        } catch (Exception $e) {
            http_response_code(422);
            echo json_encode(['ok' => false, 'error' => 'Fecha inválida.']);
            return;
        }

        // Una ausencia se avisa para hoy o un día próximo del ciclo lectivo
        // vigente (los reemplazos son para clases que todavía no se dieron).
        $cicloLectivo = Matricula::cicloLectivoActual();
        if ($fecha < self::hoyArgentina() || (int) $fechaObj->format('Y') !== $cicloLectivo) {
            http_response_code(422);
            echo json_encode(['ok' => false, 'error' => 'La ausencia tiene que ser de hoy o de un día próximo del ciclo lectivo ' . $cicloLectivo . '.']);
            return;
        }
        $diaSemana = (int) $fechaObj->format('N'); // 1=Lunes...7=Domingo

        $db = Database::getConnection();
        $stmt = $db->prepare("SELECT pc.curso_id, c.turno FROM preceptor_cursos pc
                               JOIN cursos c ON c.id = pc.curso_id
                               WHERE pc.preceptor_id = ? AND pc.activo = 1 AND pc.ciclo_lectivo = ? AND c.estado = 'activo'");
        $stmt->execute([$preceptorId, $cicloLectivo]);
        $cursos = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $generados = 0;
        foreach ($cursos as $c) {
            $cursoId = (int) $c['curso_id'];
            $asignaciones = self::asignacionesDeCurso($cursoId, $cicloLectivo);

            foreach ($asignaciones as $a) {
                if ((int) $a['dia_semana'] !== $diaSemana) {
                    continue;
                }

                // ¿Ya se tomó esta materia/módulo ese día? Si ya está
                // cubierta, no genera un pedido de reemplazo.
                $stmtReg = $db->prepare("SELECT id FROM registros_asistencia
                                          WHERE curso_id = ? AND materia_id = ? AND fecha = ? AND modulo_horario = ?
                                            AND estado != 'anulada'
                                          LIMIT 1");
                $stmtReg->execute([$cursoId, $a['materia_id'], $fecha, $a['modulo_horario']]);
                if ($stmtReg->fetchColumn()) {
                    continue;
                }

                // Evitar duplicar el mismo pedido si ya existe uno activo.
                $stmtDup = $db->prepare("SELECT id FROM reemplazos_preceptores
                                          WHERE preceptor_titular_id = ? AND curso_id = ? AND materia_id = ? AND fecha = ?
                                            AND estado != 'cancelado'
                                          LIMIT 1");
                $stmtDup->execute([$preceptorId, $cursoId, $a['materia_id'], $fecha]);
                if ($stmtDup->fetchColumn()) {
                    continue;
                }

                $stmtIns = $db->prepare("INSERT INTO reemplazos_preceptores
                    (preceptor_titular_id, curso_id, materia_id, fecha, turno, motivo, prioridad, estado)
                    VALUES (?, ?, ?, ?, ?, ?, 'normal', 'sin_asignar')");
                $stmtIns->execute([
                    $preceptorId,
                    $cursoId,
                    $a['materia_id'],
                    $fecha,
                    $c['turno'],
                    $motivo !== '' ? $motivo : 'Ausencia de preceptor',
                ]);
                $generados++;
            }
        }

        try {
            require_once __DIR__ . '/../models/LogActividad.php';
            LogActividad::registrar(
                $preceptorId,
                'INDICAR_AUSENCIA',
                "Preceptor indicó ausencia para el $fecha ($generados reemplazo(s) generado(s))",
                'reemplazos_preceptores',
                null,
                null,
                null
            );
        } catch (Exception $e) {
            // Best-effort: la ausencia ya quedó registrada aunque el log falle.
        }

        // Aviso a los directivos para que asignen quién cubre esas clases.
        if ($generados > 0) {
            require_once __DIR__ . '/../models/AvisoAutomatico.php';
            AvisoAutomatico::pedidoReemplazo($preceptorId, $fecha);
        }

        echo json_encode(['ok' => true, 'generados' => $generados, 'fecha' => $fecha]);
    }

    private static function destinatarioPermitido(int $preceptorId, int $destinatarioId): bool {
        $db = Database::getConnection();
        $stmt = $db->prepare("SELECT rol FROM usuarios WHERE id = ? AND estado = 'activo'");
        $stmt->execute([$destinatarioId]);
        $destRol = $stmt->fetchColumn();
        // Reglas §17: Preceptor ↔ Admin y Preceptor ↔ Padre/Tutor de sus
        // cursos. Preceptor ↔ Directivo se quitó (decisión 3.5).
        if ($destRol === 'admin') return true;
        if ($destRol !== 'padre_tutor') return false;

        // El destinatario debe ser tutor de un alumno de alguno de los cursos del preceptor
        $stmt2 = $db->prepare("SELECT 1
            FROM vinculaciones v
            JOIN alumno_cursos ac ON ac.alumno_id = v.alumno_id
            JOIN preceptor_cursos pc ON pc.curso_id = ac.curso_id
            WHERE v.padre_tutor_id = ? AND v.estado = 'aprobado' AND pc.preceptor_id = ? AND pc.activo = 1
            LIMIT 1");
        $stmt2->execute([$destinatarioId, $preceptorId]);
        return (bool) $stmt2->fetchColumn();
    }

    /**
     * Verifica que un registro_asistencia (por su curso_id) sea realmente de
     * un curso a cargo de ESTE preceptor. Nunca se confía en el curso_id que
     * pueda venir implícito en un ID enviado desde el navegador.
     */
    private static function cursoEsDelPreceptor(PDO $db, int $preceptorId, int $cursoId): bool {
        $stmt = $db->prepare("SELECT 1 FROM preceptor_cursos WHERE preceptor_id = ? AND curso_id = ? AND activo = 1 LIMIT 1");
        $stmt->execute([$preceptorId, $cursoId]);
        return (bool) $stmt->fetchColumn();
    }

    /**
     * Aprueba una justificación real (reglas_del_sistema.md §14: "El
     * Preceptor aprueba/rechaza. El justificado suma falta pero queda
     * marcado."). Pasa el detalle a 'justificado' con
     * Asistencia::actualizarDetallesPreceptor(). La falta NO desaparece
     * (CalculadoraFaltas suma 1.0 para 'justificado', igual que para
     * 'ausente' — solo cambia que queda marcada).
     */
    public static function aprobarJustificacionAjax(): void {
        require_role('preceptor');
        header('Content-Type: application/json');
        $preceptorId = (int) $_SESSION['usuario_id'];

        if (!verify_csrf_token(input('csrf_token', ''))) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'Token de seguridad inválido. Recargá la página e intentá de nuevo.']);
            return;
        }

        $justificacionId = (int) input('justificacion_id', 0);
        $comentario = trim((string) input('comentario', ''));

        $db = Database::getConnection();
        $stmt = $db->prepare("SELECT j.*, da.registro_id, da.alumno_id AS detalle_alumno_id, reg.curso_id, reg.fecha AS registro_fecha, reg.estado AS registro_estado
                               FROM justificaciones j
                               JOIN detalles_asistencia da ON da.id = j.detalle_id
                               JOIN registros_asistencia reg ON reg.id = da.registro_id
                               WHERE j.id = ?");
        $stmt->execute([$justificacionId]);
        $just = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$just || !self::cursoEsDelPreceptor($db, $preceptorId, (int) $just['curso_id'])) {
            http_response_code(404);
            echo json_encode(['ok' => false, 'error' => 'Justificación no encontrada.']);
            return;
        }
        if ($just['estado'] !== 'pendiente') {
            http_response_code(409);
            echo json_encode(['ok' => false, 'error' => 'Esta justificación ya fue revisada.']);
            return;
        }

        if (!Asistencia::registroEditablePorPreceptor(['estado' => $just['registro_estado'], 'fecha' => $just['registro_fecha']])) {
            http_response_code(422);
            echo json_encode(['ok' => false, 'error' => 'La clase de esa inasistencia fue anulada: la justificación no se puede aprobar.']);
            return;
        }

        // Aprobar la justificación y marcar el detalle como 'justificado' en
        // una sola transacción. Edición "de preceptor": el registro no pasa a
        // 'modificada' (H6).
        require_once __DIR__ . '/../models/Asistencia.php';
        $db->beginTransaction();
        try {
            $db->prepare("UPDATE justificaciones SET estado = 'aprobada', revisado_por = ?, fecha_revision = NOW(), comentario_revisor = ? WHERE id = ?")
               ->execute([$preceptorId, $comentario ?: null, $justificacionId]);
            $res = Asistencia::actualizarDetallesPreceptor(
                (int) $just['registro_id'],
                [(int) $just['detalle_alumno_id'] => 'justificado'],
                $preceptorId,
                "Justificación #$justificacionId aprobada."
            );
            if (!$res['ok']) throw new RuntimeException($res['error'] ?? 'Error al justificar');
            $db->commit();
        } catch (Exception $e) {
            if ($db->inTransaction()) $db->rollBack();
            http_response_code(409);
            echo json_encode(['ok' => false, 'error' => 'No se pudo aprobar la justificación.']);
            return;
        }
        try {
            NotificacionFaltas::verificarYNotificar((int) $just['detalle_alumno_id'], $preceptorId);
        } catch (Exception $e) {
            // Best-effort.
        }

        require_once __DIR__ . '/../models/LogActividad.php';
        try {
            LogActividad::registrar($preceptorId, 'APROBAR_JUSTIFICACION', "Aprobó la justificación #$justificacionId", 'justificaciones', $justificacionId, null, null);
        } catch (Exception $e) {
            // Best-effort.
        }
        require_once __DIR__ . '/../models/AvisoAutomatico.php';
        AvisoAutomatico::justificacionResuelta($justificacionId, $preceptorId);

        echo json_encode(['ok' => true]);
    }

    /**
     * Rechaza una justificación real. A diferencia de aprobar, NO toca
     * detalles_asistencia — el detalle sigue 'ausente' tal como estaba.
     */
    public static function rechazarJustificacionAjax(): void {
        require_role('preceptor');
        header('Content-Type: application/json');
        $preceptorId = (int) $_SESSION['usuario_id'];

        if (!verify_csrf_token(input('csrf_token', ''))) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'Token de seguridad inválido. Recargá la página e intentá de nuevo.']);
            return;
        }

        $justificacionId = (int) input('justificacion_id', 0);
        $comentario = trim((string) input('comentario', ''));
        if ($comentario === '') {
            http_response_code(422);
            echo json_encode(['ok' => false, 'error' => 'Ingresá un motivo de rechazo.']);
            return;
        }

        $db = Database::getConnection();
        $stmt = $db->prepare("SELECT j.*, reg.curso_id
                               FROM justificaciones j
                               JOIN detalles_asistencia da ON da.id = j.detalle_id
                               JOIN registros_asistencia reg ON reg.id = da.registro_id
                               WHERE j.id = ?");
        $stmt->execute([$justificacionId]);
        $just = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$just || !self::cursoEsDelPreceptor($db, $preceptorId, (int) $just['curso_id'])) {
            http_response_code(404);
            echo json_encode(['ok' => false, 'error' => 'Justificación no encontrada.']);
            return;
        }
        if ($just['estado'] !== 'pendiente') {
            http_response_code(409);
            echo json_encode(['ok' => false, 'error' => 'Esta justificación ya fue revisada.']);
            return;
        }

        $db->prepare("UPDATE justificaciones SET estado = 'rechazada', revisado_por = ?, fecha_revision = NOW(), comentario_revisor = ? WHERE id = ?")
           ->execute([$preceptorId, $comentario, $justificacionId]);

        require_once __DIR__ . '/../models/LogActividad.php';
        try {
            LogActividad::registrar($preceptorId, 'RECHAZAR_JUSTIFICACION', "Rechazó la justificación #$justificacionId: $comentario", 'justificaciones', $justificacionId, null, null);
        } catch (Exception $e) {
            // Best-effort.
        }
        require_once __DIR__ . '/../models/AvisoAutomatico.php';
        AvisoAutomatico::justificacionResuelta($justificacionId, $preceptorId);

        echo json_encode(['ok' => true]);
    }
}
