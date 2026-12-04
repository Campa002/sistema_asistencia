<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../models/Usuario.php';
require_once __DIR__ . '/../models/Reporte.php';
require_once __DIR__ . '/../models/Asistencia.php';
require_once __DIR__ . '/../models/Matricula.php';
require_once __DIR__ . '/../models/Notificacion.php';
require_once __DIR__ . '/../models/NotificacionFaltas.php';
require_once __DIR__ . '/../controllers/ComunicadosController.php';
require_once __DIR__ . '/../models/Mensaje.php';
require_once __DIR__ . '/../models/ConfiguracionSistema.php';
require_once __DIR__ . '/../models/LogActividad.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/auth.php';

/**
 * Datos reales para el portal (SPA server-rendered) de Directivo. Reutiliza
 * Reporte.php (mismas consultas que ya usa Admin → Reportes/Dashboard) y
 * Asistencia.php — no duplica lógica de cálculo de faltas.
 */
class DirectivoController {

    public static function portalData(int $directivoId): array {
        $db = Database::getConnection();
        $usuario = Usuario::getById($directivoId);

        // Tarjetas del ciclo lectivo vigente (no de todo el histórico).
        $stats = Reporte::getReportStats(Reporte::filtrosCiclo(Matricula::cicloLectivoActual()));

        $stmtP = $db->query("SELECT estado, COUNT(*) n FROM detalles_asistencia GROUP BY estado");
        $porEstado = [];
        foreach ($stmtP->fetchAll(PDO::FETCH_ASSOC) as $r) $porEstado[$r['estado']] = (int) $r['n'];
        $presentes = ($porEstado['presente'] ?? 0) + ($porEstado['llegada_tarde'] ?? 0) + ($porEstado['ausente_con_presente'] ?? 0);
        $ausentes = $porEstado['ausente'] ?? 0;

        $solicitudesPendientes = (int) $db->query("SELECT COUNT(*) FROM solicitudes_acceso WHERE estado = 'pendiente'")->fetchColumn();
        $solicitudesTotal = (int) $db->query("SELECT COUNT(*) FROM solicitudes_acceso")->fetchColumn();
        $reemplazosSinAsignar = (int) $db->query("SELECT COUNT(*) FROM reemplazos_preceptores WHERE estado = 'sin_asignar'")->fetchColumn();
        $reemplazosAsignadosHoy = (int) $db->query("SELECT COUNT(*) FROM reemplazos_preceptores WHERE estado IN ('asignado','realizado') AND fecha = CURDATE()")->fetchColumn();
        $reemplazosTotal = (int) $db->query("SELECT COUNT(*) FROM reemplazos_preceptores")->fetchColumn();
        $reemplazosRealizados = (int) $db->query("SELECT COUNT(*) FROM reemplazos_preceptores WHERE estado = 'realizado'")->fetchColumn();
        $efectividadCobertura = $reemplazosTotal > 0 ? round($reemplazosRealizados / $reemplazosTotal * 100, 1) : 0;

        $preceptoresActivos = count(Usuario::getAll(['rol' => 'preceptor', 'estado' => 'activo']));
        $preceptoresTotal = count(Usuario::getAll(['rol' => 'preceptor']));
        $preceptoresDisponibles = max(0, $preceptoresActivos - self::preceptoresConReemplazoHoy($db));

        $ultimaCarga = $db->query("SELECT MAX(created_at) FROM registros_asistencia")->fetchColumn();

        // Gráfico: presentes/ausentes reales por curso, mañana vs. tarde
        $porTurno = self::presentesAusentesPorCurso($db, ['mañana', 'tarde']);
        $graficoManana = $porTurno['mañana'];
        $graficoTarde = $porTurno['tarde'];

        // Avisos recientes (los más nuevos, dirigidos a directivo o a todos)
        $avisos = self::notificacionesPara($db, $directivoId, ['aviso', 'alerta', 'recordatorio'], 2);

        // Solicitudes de acceso reales
        // Últimas 50 de cada tipo: solicitudes de alumnos y vinculaciones de
        // padres/tutores se muestran en secciones separadas (H15).
        $solicitudes = [];
        foreach (['alumno', 'vinculacion_padre'] as $tipoSol) {
            $stmtS = $db->prepare("SELECT sa.*, u.nombre, u.apellido, u.dni, u.email, u.telefono
                                  FROM solicitudes_acceso sa
                                  JOIN usuarios u ON u.id = sa.usuario_id
                                  WHERE sa.tipo = ?
                                  ORDER BY sa.estado = 'pendiente' DESC, sa.created_at DESC LIMIT 50");
            $stmtS->execute([$tipoSol]);
            $solicitudes = array_merge($solicitudes, $stmtS->fetchAll(PDO::FETCH_ASSOC));
        }

        // Curso pedido por el alumno al registrarse (datos_extra.curso_id),
        // para mostrarlo y poder corregirlo antes de aprobar (H4).
        $cursosActivos = Matricula::cursosActivos();
        $etiquetasCurso = [];
        foreach ($cursosActivos as $c) $etiquetasCurso[(int) $c['id']] = $c['etiqueta'];
        foreach ($solicitudes as &$sol) {
            $extra = json_decode((string) ($sol['datos_extra'] ?? ''), true) ?: [];
            $sol['extra'] = $extra;
            $sol['curso_solicitado_id'] = (int) ($extra['curso_id'] ?? 0);
            $sol['curso_solicitado_label'] = $etiquetasCurso[$sol['curso_solicitado_id']] ?? null;
            $sol['alumno_nombre'] = null;
            $sol['tutor_pendiente_password'] = false;
            if ($sol['tipo'] === 'vinculacion_padre') {
                $alu = Usuario::getById((int) ($extra['alumno_id'] ?? 0));
                $sol['alumno_nombre'] = $alu ? trim($alu['apellido'] . ', ' . $alu['nombre'], ', ') : null;
                $sol['relacion'] = $extra['relacion'] ?? 'tutor';
                $tut = Usuario::getById((int) $sol['usuario_id']);
                $sol['tutor_pendiente_password'] = $tut && (int) $tut['primer_acceso'] === 1 && $tut['estado'] === 'activo';
            }
        }
        unset($sol);

        // Reemplazos reales
        $stmtR = $db->query("SELECT rp.*, c.anio, c.division, esp.nombre AS especialidad_nombre,
                                     ut.nombre AS titular_nombre, ut.apellido AS titular_apellido,
                                     ur.nombre AS reemplazante_nombre, ur.apellido AS reemplazante_apellido,
                                     m.nombre AS materia_nombre
                              FROM reemplazos_preceptores rp
                              JOIN cursos c ON c.id = rp.curso_id
                              LEFT JOIN especialidades esp ON esp.id = c.especialidad_id
                              JOIN usuarios ut ON ut.id = rp.preceptor_titular_id
                              LEFT JOIN usuarios ur ON ur.id = rp.preceptor_reemplazante_id
                              LEFT JOIN materias m ON m.id = rp.materia_id
                              ORDER BY rp.fecha DESC LIMIT 60");
        $reemplazos = $stmtR->fetchAll(PDO::FETCH_ASSOC);

        // Prioridad dinámica: cuánto falta (o cuánto pasó) para el horario
        // REAL de la clase que necesita cobertura, calculado desde
        // asignaciones_materias (o, si el reemplazo no tiene materia
        // puntual, el horario institucional de su turno). Nunca hardcodeado.
        foreach ($reemplazos as &$r) {
            $urgencia = self::calcularUrgenciaReemplazo($db, $r);
            $r['urgenciaMinutos'] = $urgencia['minutos'];
            $r['urgenciaTexto'] = $urgencia['texto'];
            $r['horaClase'] = $urgencia['horaClase'];
        }
        unset($r);

        // Grupo 0 = necesita acción (sin_asignar), 1 = ya cubierto (asignado),
        // 2 = resuelto/cerrado (realizado/cancelado) — dentro de cada grupo
        // activo se ordena por urgencia real; el grupo resuelto se mantiene
        // por fecha más reciente primero (como ya estaba).
        usort($reemplazos, function ($a, $b) {
            $grupo = fn($r) => match ($r['estado']) {
                'sin_asignar' => 0,
                'asignado' => 1,
                default => 2,
            };
            $ga = $grupo($a);
            $gb = $grupo($b);
            if ($ga !== $gb) return $ga <=> $gb;
            if ($ga <= 1) return $a['urgenciaMinutos'] <=> $b['urgenciaMinutos'];
            return strcmp($b['fecha'], $a['fecha']);
        });

        // Asistencia institucional: registros recientes de todos los cursos
        $registrosAsistencia = self::buildRegistrosAsistencia([]);

        // Notificaciones (todo tipo salvo comunicado, ya cubierto en Admin)
        $notificaciones = self::notificacionesPara($db, $directivoId, ['aviso', 'alerta', 'recordatorio'], 30);

        // Justificaciones pendientes de meses cerrados (las resuelve el Directivo).
        $justificacionesFueraDeTermino = Asistencia::justificacionesPendientesMesCerrado();

        // Cursos reales para el selector de "Nuevo Reemplazo".
        $cursosTodos = $db->query("SELECT c.id, c.anio, c.division
                                    FROM cursos c WHERE c.estado = 'activo'
                                    ORDER BY c.anio, c.division")->fetchAll(PDO::FETCH_ASSOC);

        $solicitudesAlumnos = array_values(array_filter($solicitudes, fn($x) => $x['tipo'] === 'alumno'));
        $solicitudesVinculacion = array_values(array_filter($solicitudes, fn($x) => $x['tipo'] === 'vinculacion_padre'));
        $contarPendientes = fn(array $l) => count(array_filter($l, fn($x) => $x['estado'] === 'pendiente'));

        return [
            'solicitudesAlumnos' => $solicitudesAlumnos,
            'solicitudesVinculacion' => $solicitudesVinculacion,
            'pendientesAlumnos' => (int) $db->query("SELECT COUNT(*) FROM solicitudes_acceso WHERE estado = 'pendiente' AND tipo = 'alumno'")->fetchColumn(),
            'pendientesVinculacion' => (int) $db->query("SELECT COUNT(*) FROM solicitudes_acceso WHERE estado = 'pendiente' AND tipo = 'vinculacion_padre'")->fetchColumn(),
            'alertas' => self::alertasInasistencia($db),
            'comunicados' => ComunicadosController::listar(),
            'umbralActa' => (float) ConfiguracionSistema::getValor('alerta_faltas_acta', 20),
            'conversaciones' => $conversaciones = self::conversacionesInstitucionales($directivoId),
            'msgsNoLeidos' => array_sum(array_column($conversaciones, 'noLeidos')),
            'adminsContacto' => $db->query("SELECT id, nombre, apellido FROM usuarios WHERE rol = 'admin' AND estado = 'activo' ORDER BY apellido, nombre")->fetchAll(PDO::FETCH_ASSOC),
            'notifNoLeidas' => Notificacion::contarNoLeidas($directivoId, 'directivo'),
            'bloquesSinToma' => Reporte::bloquesSinTomaCursos(null, (new DateTimeImmutable('-30 days'))->format('Y-m-d'), 50),
            'usuario' => $usuario,
            'statsGenerales' => $stats,
            // Asistencia por curso del ciclo lectivo, con días con clase
            // (misma fórmula que el alumno, el tutor, el preceptor y Reportes).
            'asistenciaCursos' => Reporte::asistenciaPorCurso(Reporte::filtrosCiclo(Matricula::cicloLectivoActual())),
            'presentes' => $presentes,
            'ausentes' => $ausentes,
            'llegadasTarde' => (int) $stats['llegadas_tarde'],
            'justificaciones' => (int) $stats['justificaciones_total'],
            'solicitudesPendientes' => $solicitudesPendientes,
            'solicitudesTotal' => $solicitudesTotal,
            'reemplazosSinAsignar' => $reemplazosSinAsignar,
            'reemplazosAsignadosHoy' => $reemplazosAsignadosHoy,
            'reemplazosTotal' => $reemplazosTotal,
            'efectividadCobertura' => $efectividadCobertura,
            'preceptoresActivos' => $preceptoresActivos,
            'preceptoresTotal' => $preceptoresTotal,
            'preceptoresDisponibles' => $preceptoresDisponibles,
            'ultimaCarga' => $ultimaCarga,
            'graficoManana' => $graficoManana,
            'graficoTarde' => $graficoTarde,
            'avisos' => $avisos,
            'solicitudes' => $solicitudes,
            'reemplazos' => $reemplazos,
            'registrosAsistencia' => $registrosAsistencia,
            'notificaciones' => $notificaciones,
            'cursosTodos' => $cursosTodos,
            'justificacionesFueraDeTermino' => $justificacionesFueraDeTermino,
            'cursosActivos' => $cursosActivos,
            'fechaHoyLarga' => format_date_long_argentina(),
        ];
    }

    /**
     * Presentes/ausentes reales por curso para un turno, usados en el
     * gráfico de barras apiladas del dashboard (antes con datos inventados).
     */
    private static function presentesAusentesPorCurso(PDO $db, array $turnos): array {
        // Una sola pasada para todos los turnos, en el ciclo lectivo vigente.
        $filtros = Reporte::filtrosCiclo(Matricula::cicloLectivoActual());
        $in = implode(',', array_fill(0, count($turnos), '?'));
        $stmt = $db->prepare("SELECT t.turno, CONCAT(cur.anio, '° ', cur.division) AS division, t.presentes, t.ausentes
                FROM (SELECT reg.turno, reg.curso_id,
                             SUM(det.estado != 'ausente') AS presentes,
                             SUM(det.estado = 'ausente') AS ausentes
                      FROM detalles_asistencia det
                      JOIN registros_asistencia reg ON det.registro_id = reg.id
                      WHERE reg.turno IN ($in) AND reg.estado != 'anulada' AND reg.fecha BETWEEN ? AND ?
                      GROUP BY reg.turno, reg.curso_id) t
                JOIN cursos cur ON cur.id = t.curso_id
                ORDER BY cur.anio, cur.division");
        $stmt->execute([...$turnos, $filtros['fecha_desde'], $filtros['fecha_hasta']]);
        $resultado = array_fill_keys($turnos, []);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $resultado[$r['turno']][] = ['division' => $r['division'], 'presentes' => $r['presentes'], 'ausentes' => $r['ausentes']];
        }
        return $resultado;
    }

    /**
     * Minutos reales hasta que arranca la clase que un reemplazo necesita
     * cubrir (negativo = ya arrancó y sigue sin cobertura → más urgente
     * cuanto más negativo). Horario real desde asignaciones_materias; si el
     * reemplazo no tiene materia puntual (9 de 18 filas actuales no la
     * tienen), se usa el horario institucional de su turno
     * (Asistencia::getBloqueHorarioInfo, la misma fuente que ya usan
     * Preceptor y Admin) — nunca un horario escrito a mano acá.
     */
    private static function calcularUrgenciaReemplazo(PDO $db, array $reemplazo): array {
        $horaInicio = null;
        if (!empty($reemplazo['materia_id'])) {
            $diaSemana = (int) (new DateTimeImmutable($reemplazo['fecha']))->format('N');
            $stmt = $db->prepare("SELECT hora_inicio FROM asignaciones_materias
                                   WHERE curso_id = ? AND materia_id = ? AND dia_semana = ? AND activo = 1
                                   ORDER BY hora_inicio LIMIT 1");
            $stmt->execute([$reemplazo['curso_id'], $reemplazo['materia_id'], $diaSemana]);
            $horaInicio = $stmt->fetchColumn() ?: null;
        }
        if (!$horaInicio) {
            $bloque = Asistencia::getBloqueHorarioInfo($reemplazo['turno'], 'primera_hora');
            $horaInicio = $bloque ? $bloque['inicio'] . ':00' : '00:00:00';
        }

        $horaClase = substr($horaInicio, 0, 5);
        $momentoClase = new DateTimeImmutable($reemplazo['fecha'] . ' ' . $horaInicio, new DateTimeZone('America/Argentina/Buenos_Aires'));
        $ahora = new DateTimeImmutable('now', new DateTimeZone('America/Argentina/Buenos_Aires'));
        $minutos = (int) round(($momentoClase->getTimestamp() - $ahora->getTimestamp()) / 60);

        if ($minutos < 0) {
            $atraso = abs($minutos);
            $texto = $atraso < 60 ? "Ya empezó, hace {$atraso} min" : 'Ya empezó, hace ' . intdiv($atraso, 60) . 'h ' . ($atraso % 60) . 'min';
        } elseif ($minutos === 0) {
            $texto = 'Empieza ahora';
        } elseif ($minutos < 60) {
            $texto = "Empieza en {$minutos} min";
        } else {
            $texto = 'Empieza en ' . intdiv($minutos, 60) . 'h ' . ($minutos % 60) . 'min';
        }

        return ['minutos' => $minutos, 'texto' => $texto, 'horaClase' => $horaClase];
    }

    private static function preceptoresConReemplazoHoy(PDO $db): int {
        $stmt = $db->query("SELECT COUNT(DISTINCT preceptor_titular_id) FROM reemplazos_preceptores WHERE fecha = CURDATE() AND estado != 'cancelado'");
        return (int) $stmt->fetchColumn();
    }

    /**
     * Alertas de inasistencias (10/20/28) agrupadas por alumno y umbral, con
     * curso, faltas actuales del ciclo y si ya se labró el acta (umbral de
     * acta). Sale de las alertas que generó NotificacionFaltas
     * (clave_dedup 'faltas:ALUMNO:CICLO:UMBRAL').
     */
    private static function alertasInasistencia(PDO $db): array {
        $ciclo = Matricula::cicloLectivoActual();
        $stmt = $db->prepare("SELECT n.alumno_id, n.clave_dedup, MIN(n.created_at) AS fecha
                              FROM notificaciones n
                              WHERE n.clave_dedup LIKE ? AND n.alumno_id IS NOT NULL
                              GROUP BY n.alumno_id, n.clave_dedup
                              ORDER BY fecha DESC");
        $stmt->execute(["faltas:%:$ciclo:%"]);
        $filas = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if (!$filas) return [];

        $umbrales = NotificacionFaltas::umbrales();
        $niveles = [];
        foreach ($umbrales as $nivel => $valor) $niveles[(string) (float) $valor] = $nivel;

        $actas = [];
        $stmtA = $db->prepare("SELECT a.alumno_id, a.umbral, a.realizada_en, a.observaciones, u.nombre, u.apellido
                               FROM actas_inasistencia a JOIN usuarios u ON u.id = a.realizada_por
                               WHERE a.ciclo_lectivo = ?");
        $stmtA->execute([$ciclo]);
        foreach ($stmtA->fetchAll(PDO::FETCH_ASSOC) as $a) $actas[(int) $a['alumno_id'] . ':' . (float) $a['umbral']] = $a;

        // Datos y faltas de todos los alumnos de las alertas, en dos consultas.
        $ids = array_values(array_unique(array_map(fn($f) => (int) $f['alumno_id'], $filas)));
        $in = implode(',', array_fill(0, count($ids), '?'));
        $stmtAl = $db->prepare("SELECT u.id, u.nombre, u.apellido, c.id AS curso_id, c.anio, c.division
                                FROM usuarios u
                                LEFT JOIN alumno_cursos ac ON ac.alumno_id = u.id AND ac.ciclo_lectivo = ?
                                LEFT JOIN cursos c ON c.id = ac.curso_id
                                WHERE u.id IN ($in)");
        $stmtAl->execute([$ciclo, ...$ids]);
        $alumnos = [];
        foreach ($stmtAl->fetchAll(PDO::FETCH_ASSOC) as $a) $alumnos[(int) $a['id']] ??= $a;
        $faltasCache = Reporte::faltasTotalesAlumnos($ids, $ciclo);
        $resultado = [];
        foreach ($filas as $f) {
            $umbral = (float) substr($f['clave_dedup'], strrpos($f['clave_dedup'], ':') + 1);
            $alumnoId = (int) $f['alumno_id'];
            $al = $alumnos[$alumnoId] ?? [];
            $nivel = $niveles[(string) $umbral] ?? 'aviso';
            $acta = $actas[$alumnoId . ':' . $umbral] ?? null;
            $resultado[] = [
                'alumno_id' => $alumnoId,
                'alumno' => trim(($al['apellido'] ?? '') . ', ' . ($al['nombre'] ?? ''), ', '),
                'curso_id' => isset($al['curso_id']) ? (int) $al['curso_id'] : null,
                'curso' => isset($al['anio']) ? $al['anio'] . '° ' . $al['division'] . '°' : 'Sin curso',
                'umbral' => $umbral,
                'nivel' => $nivel,
                'faltas' => $faltasCache[$alumnoId],
                'fecha' => $f['fecha'],
                'acta' => $acta,
            ];
        }
        return $resultado;
    }

    /** Conversaciones del Directivo con Administración, con sus mensajes. */
    private static function conversacionesInstitucionales(int $directivoId): array {
        $lista = [];
        $conversaciones = Mensaje::getAllConversations($directivoId);
        $mensajesPorConv = Mensaje::getMensajesDeConversaciones(array_column($conversaciones, 'id'));
        foreach ($conversaciones as $conv) {
            $otro = $conv['otroParticipante'];
            $mensajes = $mensajesPorConv[(int) $conv['id']] ?? [];
            $lista[] = [
                'id' => (int) $conv['id'],
                'nombre' => $otro ? trim($otro['nombre'] . ' ' . $otro['apellido']) : ($conv['titulo'] ?? 'Conversación'),
                'rol' => $otro ? get_role_name($otro['rol']) : '',
                'noLeidos' => (int) ($conv['no_leidos'] ?? 0),
                'ultimoId' => $mensajes ? (int) end($mensajes)['id'] : 0,
                'mensajes' => array_map(fn($m) => [
                    'id' => (int) $m['id'],
                    'propio' => (int) $m['remitente_id'] === $directivoId,
                    'texto' => $m['contenido'],
                    'hora' => date('d/m H:i', strtotime($m['created_at'])),
                ], $mensajes),
            ];
        }
        return $lista;
    }

    /**
     * Marca como labrada el acta formal de inasistencias de un alumno (alerta
     * del umbral de acta). Solo si existe esa alerta en el ciclo actual.
     */
    public static function marcarActaAjax(): void {
        require_role('directivo');
        header('Content-Type: application/json');
        $directivoId = (int) $_SESSION['usuario_id'];

        if (!verify_csrf_token((string) input('csrf_token', ''))) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'Token de seguridad inválido. Recargá la página e intentá de nuevo.']);
            return;
        }

        $alumnoId = (int) input('alumno_id', 0);
        $umbral = (float) input('umbral', 0);
        $observaciones = mb_substr(trim((string) input('observaciones', '')), 0, 500);
        $ciclo = Matricula::cicloLectivoActual();
        $umbralActa = (float) ConfiguracionSistema::getValor('alerta_faltas_acta', 20);

        if ($umbral !== $umbralActa) {
            http_response_code(422);
            echo json_encode(['ok' => false, 'error' => 'Solo se registra acta para la alerta de acta formal.']);
            return;
        }

        $db = Database::getConnection();
        $clave = "faltas:$alumnoId:$ciclo:" . (fmod($umbral, 1.0) == 0.0 ? (string) (int) $umbral : rtrim(rtrim(number_format($umbral, 2, '.', ''), '0'), '.'));
        $stmt = $db->prepare("SELECT 1 FROM notificaciones WHERE alumno_id = ? AND clave_dedup = ? LIMIT 1");
        $stmt->execute([$alumnoId, $clave]);
        if (!$stmt->fetchColumn()) {
            http_response_code(404);
            echo json_encode(['ok' => false, 'error' => 'No hay una alerta de acta para ese alumno en este ciclo.']);
            return;
        }

        try {
            $db->prepare("INSERT INTO actas_inasistencia (alumno_id, ciclo_lectivo, umbral, realizada_por, observaciones) VALUES (?, ?, ?, ?, ?)")
               ->execute([$alumnoId, $ciclo, $umbral, $directivoId, $observaciones !== '' ? $observaciones : null]);
        } catch (PDOException $e) {
            http_response_code(409);
            echo json_encode(['ok' => false, 'error' => 'El acta de ese alumno ya estaba registrada.']);
            return;
        }

        require_once __DIR__ . '/../models/LogActividad.php';
        try {
            LogActividad::registrar($directivoId, 'REGISTRAR_ACTA', "Registró el acta de inasistencias del alumno #$alumnoId (ciclo $ciclo)", 'actas_inasistencia', (int) $db->lastInsertId(), null, ['observaciones' => $observaciones]);
        } catch (Exception $e) { /* best effort */ }

        echo json_encode(['ok' => true, 'fecha' => date('d/m/Y')]);
    }

    /**
     * Mensajería institucional del Directivo (reglas §17: Administrador ↔
     * Directivo). Responde en una conversación propia cuyos demás
     * participantes son admins, o inicia una nueva con un admin activo.
     */
    public static function enviarMensajeAjax(): void {
        require_role('directivo');
        header('Content-Type: application/json');
        $userId = (int) $_SESSION['usuario_id'];

        if (!verify_csrf_token((string) input('csrf_token', ''))) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'Token de seguridad inválido.']);
            return;
        }

        $conversacionId = (int) input('conversacion_id', 0);
        $destinatarioId = (int) input('destinatario_id', 0);
        $contenido = trim((string) input('contenido', ''));
        if ($contenido === '' || mb_strlen($contenido) > 5000) {
            http_response_code(422);
            echo json_encode(['ok' => false, 'error' => 'El mensaje no puede estar vacío (máximo 5000 caracteres).']);
            return;
        }

        $db = Database::getConnection();
        $esAdmin = function (int $id) use ($db): bool {
            $st = $db->prepare("SELECT 1 FROM usuarios WHERE id = ? AND rol = 'admin' AND estado = 'activo'");
            $st->execute([$id]);
            return (bool) $st->fetchColumn();
        };

        if (!$conversacionId) {
            if (!$destinatarioId || !$esAdmin($destinatarioId)) {
                http_response_code(403);
                echo json_encode(['ok' => false, 'error' => 'Solo se puede escribir a Administración.']);
                return;
            }
            $conversacionId = (int) Mensaje::crearConversacion([$userId, $destinatarioId]);
        }

        if (!Mensaje::getConversacionById($conversacionId, $userId)) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'Conversación no encontrada.']);
            return;
        }
        foreach (Mensaje::otrosParticipantes($conversacionId, $userId) as $otroId) {
            if (!$esAdmin($otroId)) {
                http_response_code(403);
                echo json_encode(['ok' => false, 'error' => 'El Directivo solo conversa con Administración.']);
                return;
            }
        }

        $mensajeId = Mensaje::enviarMensaje($conversacionId, $userId, $contenido);
        require_once __DIR__ . '/../models/LogActividad.php';
        try {
            LogActividad::registrar($userId, 'ENVIAR_MENSAJE', "Envió un mensaje en la conversación #$conversacionId", 'mensajes', $conversacionId, null, null);
        } catch (Exception $e) { /* best effort */ }

        echo json_encode(['ok' => true, 'conversacionId' => $conversacionId, 'mensajeId' => (int) $mensajeId, 'hora' => date('d/m H:i')]);
    }

    /** Marca como leída una conversación propia (al abrirla en la bandeja). */
    public static function leerConversacionAjax(): void {
        require_role('directivo');
        header('Content-Type: application/json');
        $userId = (int) $_SESSION['usuario_id'];
        if (!verify_csrf_token((string) input('csrf_token', ''))) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'Token de seguridad inválido.']);
            return;
        }
        $conversacionId = (int) input('conversacion_id', 0);
        if (!$conversacionId || !Mensaje::getConversacionById($conversacionId, $userId)) {
            http_response_code(404);
            echo json_encode(['ok' => false, 'error' => 'Conversación no encontrada.']);
            return;
        }
        Mensaje::marcarComoLeido($conversacionId, $userId);
        echo json_encode(['ok' => true]);
    }

    /** Notificaciones visibles para el Directivo (por rol o dirigidas a él). */
    private static function notificacionesPara(PDO $db, int $usuarioId, array $tipos, int $limite): array {
        require_once __DIR__ . '/../models/Notificacion.php';
        return Notificacion::visiblesPara($usuarioId, 'directivo', $tipos, $limite);
    }

    /**
     * Aprueba una solicitud de acceso real (reglas_del_sistema.md: "Puede
     * aprobar o rechazar solicitudes de alumnos" / "...vinculaciones de
     * padres/tutores"). Desbloquea la cuenta (usuarios.estado) solo si
     * seguía en 'pendiente' — nunca pisa un estado distinto. Para
     * vinculacion_padre, además aprueba/crea la fila real en `vinculaciones`
     * (sin esa fila, aprobar la solicitud no tendría ningún efecto real).
     * No crea tablas nuevas, reutiliza solicitudes_acceso/usuarios/vinculaciones.
     */
    public static function aprobarSolicitudAjax(): void {
        require_role('directivo');
        header('Content-Type: application/json');
        $directivoId = (int) $_SESSION['usuario_id'];

        if (!verify_csrf_token(input('csrf_token', ''))) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'Token de seguridad inválido. Recargá la página e intentá de nuevo.']);
            return;
        }

        $solicitudId = (int) input('solicitud_id', 0);
        $db = Database::getConnection();
        $stmt = $db->prepare("SELECT * FROM solicitudes_acceso WHERE id = ?");
        $stmt->execute([$solicitudId]);
        $sol = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$sol) {
            http_response_code(404);
            echo json_encode(['ok' => false, 'error' => 'Solicitud no encontrada.']);
            return;
        }
        if ($sol['estado'] !== 'pendiente') {
            http_response_code(409);
            echo json_encode(['ok' => false, 'error' => 'Esta solicitud ya fue revisada anteriormente.']);
            return;
        }

        // Alumno: aprobar = matricularlo en un curso (H4). El Directivo puede
        // corregir el curso pedido en el registro; si no manda ninguno se usa
        // el de datos_extra. El curso tiene que existir y estar activo.
        $cursoAprobado = null;
        $matricula = null;
        if ($sol['tipo'] === 'alumno') {
            $extra = json_decode((string) $sol['datos_extra'], true) ?: [];
            $cursoId = (int) input('curso_id', 0) ?: (int) ($extra['curso_id'] ?? 0);
            $cursoAprobado = Matricula::cursoActivo($cursoId, $db);
            if (!$cursoAprobado) {
                http_response_code(422);
                echo json_encode(['ok' => false, 'error' => 'Elegí un curso activo para matricular al alumno antes de aprobar.']);
                return;
            }
        }

        // Vinculación: el alumno tiene que existir y estar activo.
        $alumnoVinculado = null;
        $tutor = null;
        if ($sol['tipo'] === 'vinculacion_padre') {
            $extra = json_decode((string) $sol['datos_extra'], true) ?: [];
            $alumnoVinculado = Usuario::getById((int) ($extra['alumno_id'] ?? 0));
            if (!$alumnoVinculado || $alumnoVinculado['rol'] !== 'alumno' || $alumnoVinculado['estado'] !== 'activo') {
                http_response_code(422);
                echo json_encode(['ok' => false, 'error' => 'El alumno de esta solicitud no existe o no está activo.']);
                return;
            }
            $tutor = Usuario::getById((int) $sol['usuario_id']);
            if (!$tutor || $tutor['rol'] !== 'padre_tutor') {
                http_response_code(422);
                echo json_encode(['ok' => false, 'error' => 'La cuenta del Padre/Tutor de esta solicitud no es válida.']);
                return;
            }
        }

        $codigoAcceso = null;
        $db->beginTransaction();
        try {
            $db->prepare("UPDATE solicitudes_acceso SET estado = 'aprobado', revisado_por = ?, fecha_revision = NOW() WHERE id = ?")
               ->execute([$directivoId, $solicitudId]);

            // Tutor nuevo (todavía sin contraseña): código de primer acceso.
            if ($tutor && (int) $tutor['primer_acceso'] === 1) {
                require_once __DIR__ . '/../models/CodigoAcceso.php';
                $codigoAcceso = CodigoAcceso::generar((int) $tutor['id'], $db);
            }

            if ($cursoAprobado) {
                $matricula = Matricula::matricular($db, (int) $sol['usuario_id'], (int) $cursoAprobado['id']);
            }

            $db->prepare("UPDATE usuarios SET estado = 'activo' WHERE id = ? AND estado = 'pendiente'")
               ->execute([$sol['usuario_id']]);

            if ($sol['tipo'] === 'vinculacion_padre') {
                $extra = json_decode((string) $sol['datos_extra'], true) ?: [];
                $alumnoId = (int) ($extra['alumno_id'] ?? 0);
                $relacion = in_array($extra['relacion'] ?? '', ['padre', 'madre', 'tutor', 'otro'], true) ? $extra['relacion'] : 'tutor';
                if ($alumnoId > 0) {
                    $chk = $db->prepare("SELECT id FROM vinculaciones WHERE padre_tutor_id = ? AND alumno_id = ?");
                    $chk->execute([$sol['usuario_id'], $alumnoId]);
                    $vinculacionId = $chk->fetchColumn();
                    if ($vinculacionId) {
                        $db->prepare("UPDATE vinculaciones SET estado = 'aprobado', relacion = ?, aprobado_por = ?, fecha_aprobacion = NOW() WHERE id = ?")
                           ->execute([$relacion, $directivoId, $vinculacionId]);
                    } else {
                        $db->prepare("INSERT INTO vinculaciones (padre_tutor_id, alumno_id, relacion, estado, aprobado_por, fecha_aprobacion) VALUES (?, ?, ?, 'aprobado', ?, NOW())")
                           ->execute([$sol['usuario_id'], $alumnoId, $relacion, $directivoId]);
                    }
                }
            }

            $db->commit();
        } catch (Exception $e) {
            $db->rollBack();
            http_response_code(500);
            echo json_encode(['ok' => false, 'error' => 'No se pudo aprobar la solicitud.']);
            return;
        }

        require_once __DIR__ . '/../models/LogActividad.php';
        try {
            $detalleCurso = $cursoAprobado ? ' y matriculó al alumno en ' . Matricula::etiqueta($cursoAprobado) : '';
            LogActividad::registrar($directivoId, 'APROBAR_SOLICITUD', "Aprobó la solicitud de acceso #$solicitudId" . $detalleCurso, 'solicitudes_acceso', $solicitudId, null,
                $cursoAprobado ? ['curso_id' => (int) $cursoAprobado['id'], 'matricula' => $matricula['accion'] ?? null] : null);
        } catch (Exception $e) {
            // Best-effort.
        }

        if ($sol['tipo'] === 'vinculacion_padre' && $alumnoVinculado && $tutor) {
            require_once __DIR__ . '/../models/AvisoAutomatico.php';
            AvisoAutomatico::vinculacion($solicitudId, (int) $alumnoVinculado['id'], (int) $tutor['id'], true, '', $directivoId);
        }

        // Email "best effort" con el código (solo si Resend está configurado).
        $emailEnviado = false;
        if ($codigoAcceso !== null) {
            $emailEnviado = CodigoAcceso::enviarPorEmail($tutor, $codigoAcceso, trim($alumnoVinculado['nombre'] . ' ' . $alumnoVinculado['apellido']));
        }

        echo json_encode([
            'ok' => true,
            'curso' => $cursoAprobado ? Matricula::etiqueta($cursoAprobado) : null,
            'codigo' => $codigoAcceso,
            'codigo_vence_dias' => $codigoAcceso !== null ? CodigoAcceso::DIAS_VIGENCIA : null,
            'tutor_email' => $tutor['email'] ?? null,
            'email_enviado' => $emailEnviado,
        ]);
    }

    /**
     * Rechaza una solicitud de acceso real. Igual que aprobar, pero además
     * exige un motivo (se guarda en motivo_rechazo, ya previsto en el
     * esquema). Si estaba 'pendiente', la cuenta pasa a 'rechazado' — no
     * puede iniciar sesión (mismo criterio que usa AuthController::login()
     * para el estado 'inactivo'/'rechazado').
     */
    public static function rechazarSolicitudAjax(): void {
        require_role('directivo');
        header('Content-Type: application/json');
        $directivoId = (int) $_SESSION['usuario_id'];

        if (!verify_csrf_token(input('csrf_token', ''))) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'Token de seguridad inválido. Recargá la página e intentá de nuevo.']);
            return;
        }

        $solicitudId = (int) input('solicitud_id', 0);
        $motivo = trim((string) input('motivo', ''));
        if ($motivo === '') {
            http_response_code(422);
            echo json_encode(['ok' => false, 'error' => 'Ingresá un motivo de rechazo.']);
            return;
        }

        $db = Database::getConnection();
        $stmt = $db->prepare("SELECT * FROM solicitudes_acceso WHERE id = ?");
        $stmt->execute([$solicitudId]);
        $sol = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$sol) {
            http_response_code(404);
            echo json_encode(['ok' => false, 'error' => 'Solicitud no encontrada.']);
            return;
        }
        if ($sol['estado'] !== 'pendiente') {
            http_response_code(409);
            echo json_encode(['ok' => false, 'error' => 'Esta solicitud ya fue revisada anteriormente.']);
            return;
        }

        $db->beginTransaction();
        try {
            $db->prepare("UPDATE solicitudes_acceso SET estado = 'rechazado', motivo_rechazo = ?, revisado_por = ?, fecha_revision = NOW() WHERE id = ?")
               ->execute([$motivo, $directivoId, $solicitudId]);

            if ($sol['tipo'] === 'vinculacion_padre') {
                $extra = json_decode((string) $sol['datos_extra'], true) ?: [];
                $alumnoId = (int) ($extra['alumno_id'] ?? 0);
                if ($alumnoId > 0) {
                    $db->prepare("UPDATE vinculaciones SET estado = 'rechazado' WHERE padre_tutor_id = ? AND alumno_id = ? AND estado = 'pendiente'")
                       ->execute([$sol['usuario_id'], $alumnoId]);
                }
                // El tutor queda 'rechazado' solo si no le queda ninguna otra
                // vinculación pendiente o aprobada (puede tener otros hijos).
                $vivas = $db->prepare("SELECT COUNT(*) FROM vinculaciones WHERE padre_tutor_id = ? AND estado IN ('pendiente','aprobado')");
                $vivas->execute([$sol['usuario_id']]);
                if ((int) $vivas->fetchColumn() === 0) {
                    $db->prepare("UPDATE usuarios SET estado = 'rechazado', token_recuperacion = NULL, token_expiracion = NULL WHERE id = ? AND estado = 'pendiente'")
                       ->execute([$sol['usuario_id']]);
                }
            } else {
                $db->prepare("UPDATE usuarios SET estado = 'rechazado' WHERE id = ? AND estado = 'pendiente'")
                   ->execute([$sol['usuario_id']]);
            }

            $db->commit();
        } catch (Exception $e) {
            $db->rollBack();
            http_response_code(500);
            echo json_encode(['ok' => false, 'error' => 'No se pudo rechazar la solicitud.']);
            return;
        }

        require_once __DIR__ . '/../models/LogActividad.php';
        try {
            LogActividad::registrar($directivoId, 'RECHAZAR_SOLICITUD', "Rechazó la solicitud de acceso #$solicitudId: $motivo", 'solicitudes_acceso', $solicitudId, null, null);
        } catch (Exception $e) {
            // Best-effort.
        }
        if ($sol['tipo'] === 'vinculacion_padre') {
            $extra = json_decode((string) $sol['datos_extra'], true) ?: [];
            if ((int) ($extra['alumno_id'] ?? 0) > 0) {
                require_once __DIR__ . '/../models/AvisoAutomatico.php';
                AvisoAutomatico::vinculacion($solicitudId, (int) $extra['alumno_id'], (int) $sol['usuario_id'], false, $motivo, $directivoId);
            }
        }

        echo json_encode(['ok' => true]);
    }

    /**
     * Genera un código de primer acceso nuevo para un Padre/Tutor con una
     * vinculación ya aprobada que todavía no creó su contraseña (el código
     * anterior venció, se perdió o se bloqueó por intentos). Invalida el
     * código anterior.
     */
    public static function regenerarCodigoTutorAjax(): void {
        require_role('directivo');
        header('Content-Type: application/json');
        $directivoId = (int) $_SESSION['usuario_id'];

        if (!verify_csrf_token((string) input('csrf_token', ''))) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'Token de seguridad inválido. Recargá la página e intentá de nuevo.']);
            return;
        }

        $solicitudId = (int) input('solicitud_id', 0);
        $db = Database::getConnection();
        $stmt = $db->prepare("SELECT * FROM solicitudes_acceso WHERE id = ? AND tipo = 'vinculacion_padre' AND estado = 'aprobado'");
        $stmt->execute([$solicitudId]);
        $sol = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$sol) {
            http_response_code(404);
            echo json_encode(['ok' => false, 'error' => 'Vinculación aprobada no encontrada.']);
            return;
        }
        $tutor = Usuario::getById((int) $sol['usuario_id']);
        if (!$tutor || $tutor['rol'] !== 'padre_tutor' || (int) $tutor['primer_acceso'] !== 1 || $tutor['estado'] !== 'activo') {
            http_response_code(409);
            echo json_encode(['ok' => false, 'error' => 'Este Padre/Tutor ya creó su contraseña o su cuenta no está activa.']);
            return;
        }

        require_once __DIR__ . '/../models/CodigoAcceso.php';
        $codigo = CodigoAcceso::generar((int) $tutor['id'], $db);

        $extra = json_decode((string) $sol['datos_extra'], true) ?: [];
        $alumno = Usuario::getById((int) ($extra['alumno_id'] ?? 0));
        $emailEnviado = CodigoAcceso::enviarPorEmail($tutor, $codigo, $alumno ? trim($alumno['nombre'] . ' ' . $alumno['apellido']) : 'tu hijo/a');

        require_once __DIR__ . '/../models/LogActividad.php';
        try {
            LogActividad::registrar($directivoId, 'REGENERAR_CODIGO_TUTOR', "Generó un nuevo código de primer acceso para {$tutor['apellido']}, {$tutor['nombre']}", 'usuarios', (int) $tutor['id'], null, null);
        } catch (Exception $e) { /* best effort */ }

        echo json_encode([
            'ok' => true,
            'codigo' => $codigo,
            'codigo_vence_dias' => CodigoAcceso::DIAS_VIGENCIA,
            'tutor_email' => $tutor['email'],
            'email_enviado' => $emailEnviado,
        ]);
    }

    /**
     * Rango horario real (inicio/fin) que un reemplazo necesita cubrir, y su
     * día de la semana — misma fuente que calcularUrgenciaReemplazo() (real,
     * desde asignaciones_materias, con el bloque institucional del turno
     * como respaldo si no hay materia puntual). Se reutiliza tanto para la
     * lista de preceptores disponibles como para el chequeo final al asignar.
     */
    private static function horarioDeReemplazo(PDO $db, array $reemplazo): array {
        $diaSemana = (int) (new DateTimeImmutable($reemplazo['fecha']))->format('N');
        $horaInicio = null;
        $horaFin = null;
        if (!empty($reemplazo['materia_id'])) {
            $stmt = $db->prepare("SELECT hora_inicio, hora_fin FROM asignaciones_materias
                                   WHERE curso_id = ? AND materia_id = ? AND dia_semana = ? AND activo = 1
                                   ORDER BY hora_inicio LIMIT 1");
            $stmt->execute([$reemplazo['curso_id'], $reemplazo['materia_id'], $diaSemana]);
            $fila = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($fila) { $horaInicio = $fila['hora_inicio']; $horaFin = $fila['hora_fin']; }
        }
        if (!$horaInicio) {
            $bloque = Asistencia::getBloqueHorarioInfo($reemplazo['turno'], 'primera_hora');
            $horaInicio = $bloque ? $bloque['inicio'] . ':00' : '00:00:00';
            $horaFin = $bloque ? $bloque['fin'] . ':00' : '23:59:00';
        }
        return ['diaSemana' => $diaSemana, 'horaInicio' => $horaInicio, 'horaFin' => $horaFin];
    }

    /**
     * Preceptores que realmente se pueden asignar como reemplazante de un
     * reemplazo puntual (reglas_del_sistema.md §9 del pedido: no puede ser
     * el propio ausente, no puede ya tener una clase propia en ese horario,
     * no puede estar ya cubriendo otro reemplazo incompatible ese mismo
     * horario). Todo calculado contra horarios reales, nunca hardcodeado.
     */
    public static function preceptoresDisponiblesAjax(): void {
        require_role('directivo');
        header('Content-Type: application/json');

        $reemplazoId = (int) input('reemplazo_id', 0);
        $db = Database::getConnection();
        $stmt = $db->prepare("SELECT * FROM reemplazos_preceptores WHERE id = ?");
        $stmt->execute([$reemplazoId]);
        $reemplazo = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$reemplazo) {
            http_response_code(404);
            echo json_encode(['ok' => false, 'error' => 'Reemplazo no encontrado.']);
            return;
        }

        $horario = self::horarioDeReemplazo($db, $reemplazo);

        // Candidatos base: preceptores activos, sin contar al titular ausente
        // ni a quien ya cubre otro reemplazo ese mismo turno/fecha.
        $stmt2 = $db->prepare("SELECT id, nombre, apellido FROM usuarios
                               WHERE rol = 'preceptor' AND estado = 'activo' AND id != ?
                                 AND id NOT IN (
                                   SELECT preceptor_reemplazante_id FROM reemplazos_preceptores
                                   WHERE fecha = ? AND turno = ? AND estado != 'cancelado' AND preceptor_reemplazante_id IS NOT NULL
                                 )
                               ORDER BY apellido, nombre");
        $stmt2->execute([(int) $reemplazo['preceptor_titular_id'], $reemplazo['fecha'], $reemplazo['turno']]);
        $candidatos = $stmt2->fetchAll(PDO::FETCH_ASSOC);

        // Filtrar a quienes ya tienen UNA CLASE PROPIA (como preceptor de
        // curso) que se cruza en horario real ese mismo día — no pueden
        // estar en dos lugares a la vez.
        $stmtConflicto = $db->prepare("SELECT 1
            FROM preceptor_cursos pc
            JOIN asignaciones_materias am ON am.curso_id = pc.curso_id
            WHERE pc.preceptor_id = ? AND pc.activo = 1
              AND am.activo = 1 AND am.dia_semana = ?
              AND am.hora_inicio < ? AND ? < am.hora_fin
            LIMIT 1");

        $disponibles = [];
        foreach ($candidatos as $c) {
            $stmtConflicto->execute([$c['id'], $horario['diaSemana'], $horario['horaFin'], $horario['horaInicio']]);
            if (!$stmtConflicto->fetchColumn()) {
                $disponibles[] = $c;
            }
        }

        echo json_encode(['ok' => true, 'preceptores' => $disponibles]);
    }

    /**
     * Asigna quién cubre un reemplazo (reglas_del_sistema.md §15: "Los
     * reemplazos los asigna el Directivo. Registra quién cubrió a quién.").
     * Reutiliza reemplazos_preceptores tal cual está — no crea tablas.
     */
    public static function asignarReemplazoAjax(): void {
        require_role('directivo');
        header('Content-Type: application/json');
        $directivoId = (int) $_SESSION['usuario_id'];

        if (!verify_csrf_token(input('csrf_token', ''))) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'Token de seguridad inválido. Recargá la página e intentá de nuevo.']);
            return;
        }

        $reemplazoId = (int) input('reemplazo_id', 0);
        $preceptorId = (int) input('preceptor_id', 0);

        $db = Database::getConnection();
        $stmt = $db->prepare("SELECT * FROM reemplazos_preceptores WHERE id = ?");
        $stmt->execute([$reemplazoId]);
        $reemplazo = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$reemplazo) {
            http_response_code(404);
            echo json_encode(['ok' => false, 'error' => 'Reemplazo no encontrado.']);
            return;
        }
        if ($reemplazo['estado'] !== 'sin_asignar') {
            http_response_code(409);
            echo json_encode(['ok' => false, 'error' => 'Este reemplazo ya fue asignado o ya no está disponible.']);
            return;
        }
        if ($preceptorId === (int) $reemplazo['preceptor_titular_id']) {
            http_response_code(422);
            echo json_encode(['ok' => false, 'error' => 'El preceptor titular no puede cubrirse a sí mismo.']);
            return;
        }

        $stmtP = $db->prepare("SELECT id FROM usuarios WHERE id = ? AND rol = 'preceptor' AND estado = 'activo'");
        $stmtP->execute([$preceptorId]);
        if (!$stmtP->fetchColumn()) {
            http_response_code(422);
            echo json_encode(['ok' => false, 'error' => 'El preceptor elegido no es válido.']);
            return;
        }

        // Re-chequeo final (no confiar solo en la lista que ya se filtró en
        // el navegador): ¿el reemplazante elegido tiene una clase propia que
        // se cruza en horario real ese mismo día?
        $horario = self::horarioDeReemplazo($db, $reemplazo);
        $stmtConflicto = $db->prepare("SELECT 1 FROM preceptor_cursos pc
            JOIN asignaciones_materias am ON am.curso_id = pc.curso_id
            WHERE pc.preceptor_id = ? AND pc.activo = 1
              AND am.activo = 1 AND am.dia_semana = ?
              AND am.hora_inicio < ? AND ? < am.hora_fin
            LIMIT 1");
        $stmtConflicto->execute([$preceptorId, $horario['diaSemana'], $horario['horaFin'], $horario['horaInicio']]);
        if ($stmtConflicto->fetchColumn()) {
            http_response_code(422);
            echo json_encode(['ok' => false, 'error' => 'Ese preceptor ya tiene una clase propia en ese horario.']);
            return;
        }

        $db->prepare("UPDATE reemplazos_preceptores SET preceptor_reemplazante_id = ?, estado = 'asignado', asignado_por = ? WHERE id = ?")
           ->execute([$preceptorId, $directivoId, $reemplazoId]);

        require_once __DIR__ . '/../models/LogActividad.php';
        try {
            LogActividad::registrar($directivoId, 'ASIGNAR_REEMPLAZO', "Asignó el reemplazo #$reemplazoId al preceptor #$preceptorId", 'reemplazos_preceptores', $reemplazoId, null, null);
        } catch (Exception $e) {
            // Best-effort.
        }
        require_once __DIR__ . '/../models/AvisoAutomatico.php';
        AvisoAutomatico::reemplazo($reemplazoId, $directivoId);

        echo json_encode(['ok' => true]);
    }

    /**
     * Marca una notificación institucional como leída para ESTE directivo
     * (notificaciones_leidas ya es por-usuario, ver notificacionesPara()).
     */
    public static function marcarNotificacionLeidaAjax(): void {
        require_once __DIR__ . '/../models/Notificacion.php';
        Notificacion::marcarLeidaAjax('directivo');
    }

    /**
     * Actualiza el perfil del propio Directivo. Mismo criterio que
     * AdminPerfilController::actualizarPerfil() (reutilizado, no duplicado
     * como lógica de negocio): whitelist explícito de campos, rol/estado
     * nunca se leen del request.
     */
    public static function actualizarPerfilAjax(): void {
        require_role('directivo');
        header('Content-Type: application/json');
        $directivoId = (int) $_SESSION['usuario_id'];

        if (!verify_csrf_token(input('csrf_token', ''))) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'Token de seguridad inválido. Recargá la página e intentá de nuevo.']);
            return;
        }

        $nombre = trim((string) input('nombre', ''));
        $apellido = trim((string) input('apellido', ''));
        $email = trim((string) input('email', ''));
        $telefono = trim((string) input('telefono', ''));

        $errores = [];
        if ($nombre === '') $errores[] = 'El nombre es obligatorio.';
        if ($apellido === '') $errores[] = 'El apellido es obligatorio.';
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) $errores[] = 'El email no es válido.';

        if (!empty($errores)) {
            http_response_code(422);
            echo json_encode(['ok' => false, 'error' => implode(' ', $errores)]);
            return;
        }

        Usuario::update($directivoId, [
            'nombre' => $nombre,
            'apellido' => $apellido,
            'email' => $email,
            'telefono' => $telefono,
        ]);

        $_SESSION['nombre'] = $nombre;
        $_SESSION['apellido'] = $apellido;
        $_SESSION['email'] = $email;

        require_once __DIR__ . '/../models/LogActividad.php';
        try {
            LogActividad::registrar($directivoId, 'ACTUALIZAR_PERFIL', 'Actualizó su propio perfil', 'usuarios', $directivoId, null, null);
        } catch (Exception $e) {
            // Best-effort.
        }

        echo json_encode(['ok' => true]);
    }

    /**
     * Materias realmente agendadas para un curso en el día de la semana de
     * una fecha (asignaciones_materias) + los preceptores realmente
     * asignados a ese curso (preceptor_cursos) — alimenta el modal "Nuevo
     * Reemplazo": nunca deja elegir una materia/preceptor que no exista de
     * verdad para ese curso.
     */
    public static function materiasDeCursoFechaAjax(): void {
        require_role('directivo');
        header('Content-Type: application/json');

        $cursoId = (int) input('curso_id', 0);
        $fecha = trim((string) input('fecha', ''));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) {
            http_response_code(422);
            echo json_encode(['ok' => false, 'error' => 'Fecha inválida.']);
            return;
        }
        $diaSemana = (int) (new DateTimeImmutable($fecha))->format('N');

        $db = Database::getConnection();
        $stmtC = $db->prepare("SELECT id FROM cursos WHERE id = ? AND estado = 'activo'");
        $stmtC->execute([$cursoId]);
        if (!$stmtC->fetchColumn()) {
            http_response_code(404);
            echo json_encode(['ok' => false, 'error' => 'Curso no encontrado.']);
            return;
        }

        $stmtM = $db->prepare("SELECT am.materia_id, m.nombre AS materia_nombre, am.hora_inicio, am.hora_fin, am.modulo_horario
                                FROM asignaciones_materias am
                                JOIN materias m ON m.id = am.materia_id
                                WHERE am.curso_id = ? AND am.dia_semana = ? AND am.activo = 1
                                ORDER BY am.hora_inicio");
        $stmtM->execute([$cursoId, $diaSemana]);
        $materias = array_map(function ($m) {
            return [
                'materiaId' => (int) $m['materia_id'],
                'materiaNombre' => $m['materia_nombre'],
                'horaInicio' => substr($m['hora_inicio'], 0, 5),
                'horaFin' => substr($m['hora_fin'], 0, 5),
                'turno' => mb_strtolower($m['modulo_horario']),
            ];
        }, $stmtM->fetchAll(PDO::FETCH_ASSOC));

        $stmtP = $db->prepare("SELECT u.id, u.nombre, u.apellido, pc.es_titular
                                FROM preceptor_cursos pc
                                JOIN usuarios u ON u.id = pc.preceptor_id
                                WHERE pc.curso_id = ? AND pc.activo = 1
                                ORDER BY pc.es_titular DESC, u.apellido");
        $stmtP->execute([$cursoId]);
        $preceptores = array_map(fn($p) => ['id' => (int) $p['id'], 'nombre' => $p['nombre'], 'apellido' => $p['apellido'], 'esTitular' => (bool) $p['es_titular']], $stmtP->fetchAll(PDO::FETCH_ASSOC));

        echo json_encode(['ok' => true, 'materias' => $materias, 'preceptores' => $preceptores]);
    }

    /**
     * Crea un pedido de reemplazo real (botón "Nuevo Reemplazo"), con la
     * misma tabla y el mismo estado inicial ('sin_asignar') que ya generan
     * las ausencias reales del Preceptor — no es un flujo paralelo, es la
     * misma fila, solo que la crea el Directivo a mano en vez de que la
     * dispare automáticamente PreceptorController::indicarAusenciaAjax().
     */
    public static function crearReemplazoAjax(): void {
        require_role('directivo');
        header('Content-Type: application/json');
        $directivoId = (int) $_SESSION['usuario_id'];

        if (!verify_csrf_token(input('csrf_token', ''))) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'Token de seguridad inválido. Recargá la página e intentá de nuevo.']);
            return;
        }

        $fecha = trim((string) input('fecha', ''));
        $cursoId = (int) input('curso_id', 0);
        $materiaId = (int) input('materia_id', 0);
        $preceptorTitularId = (int) input('preceptor_titular_id', 0);
        $motivo = trim((string) input('motivo', ''));
        $prioridad = input('prioridad', 'normal');
        if (!in_array($prioridad, ['normal', 'alta', 'urgente'], true)) $prioridad = 'normal';

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) {
            http_response_code(422);
            echo json_encode(['ok' => false, 'error' => 'Fecha inválida.']);
            return;
        }
        if ($motivo === '') {
            http_response_code(422);
            echo json_encode(['ok' => false, 'error' => 'Ingresá un motivo.']);
            return;
        }

        $db = Database::getConnection();

        $stmtC = $db->prepare("SELECT id FROM cursos WHERE id = ? AND estado = 'activo'");
        $stmtC->execute([$cursoId]);
        if (!$stmtC->fetchColumn()) {
            http_response_code(422);
            echo json_encode(['ok' => false, 'error' => 'El curso elegido no es válido.']);
            return;
        }

        // La materia debe estar realmente agendada para ESE curso ese día
        // de la semana — de ahí sale también el turno real (nunca se acepta
        // un turno escrito a mano desde el navegador).
        $diaSemana = (int) (new DateTimeImmutable($fecha))->format('N');
        $stmtM = $db->prepare("SELECT modulo_horario FROM asignaciones_materias
                                WHERE curso_id = ? AND materia_id = ? AND dia_semana = ? AND activo = 1 LIMIT 1");
        $stmtM->execute([$cursoId, $materiaId, $diaSemana]);
        $modulo = $stmtM->fetchColumn();
        if (!$modulo) {
            http_response_code(422);
            echo json_encode(['ok' => false, 'error' => 'Esa materia no está agendada para ese curso en esa fecha.']);
            return;
        }
        $turno = mb_strtolower($modulo);

        $stmtP = $db->prepare("SELECT 1 FROM preceptor_cursos WHERE preceptor_id = ? AND curso_id = ? AND activo = 1 LIMIT 1");
        $stmtP->execute([$preceptorTitularId, $cursoId]);
        if (!$stmtP->fetchColumn()) {
            http_response_code(422);
            echo json_encode(['ok' => false, 'error' => 'Ese preceptor no está asignado a ese curso.']);
            return;
        }

        $stmtDup = $db->prepare("SELECT id FROM reemplazos_preceptores
                                  WHERE curso_id = ? AND materia_id = ? AND fecha = ? AND estado != 'cancelado' LIMIT 1");
        $stmtDup->execute([$cursoId, $materiaId, $fecha]);
        if ($stmtDup->fetchColumn()) {
            http_response_code(409);
            echo json_encode(['ok' => false, 'error' => 'Ya existe un pedido de reemplazo activo para ese curso, materia y fecha.']);
            return;
        }

        $stmtIns = $db->prepare("INSERT INTO reemplazos_preceptores
            (preceptor_titular_id, curso_id, materia_id, fecha, turno, motivo, prioridad, estado, asignado_por)
            VALUES (?, ?, ?, ?, ?, ?, ?, 'sin_asignar', ?)");
        $stmtIns->execute([$preceptorTitularId, $cursoId, $materiaId, $fecha, $turno, $motivo, $prioridad, $directivoId]);
        $nuevoId = (int) $db->lastInsertId();

        require_once __DIR__ . '/../models/LogActividad.php';
        try {
            LogActividad::registrar($directivoId, 'CREAR_REEMPLAZO', "Creó el pedido de reemplazo #$nuevoId (curso #$cursoId, materia #$materiaId, $fecha)", 'reemplazos_preceptores', $nuevoId, null, null);
        } catch (Exception $e) {
            // Best-effort.
        }

        echo json_encode(['ok' => true, 'reemplazoId' => $nuevoId]);
    }

    /**
     * Cancela un reemplazo real (nunca se borra la fila: reglas_del_sistema
     * exige conservar historial de auditoría). Solo se puede cancelar
     * mientras esté 'sin_asignar' o 'asignado' — uno ya 'realizado' o ya
     * 'cancelado' no se puede volver a tocar desde acá.
     */
    public static function cancelarReemplazoAjax(): void {
        require_role('directivo');
        header('Content-Type: application/json');
        $directivoId = (int) $_SESSION['usuario_id'];

        if (!verify_csrf_token(input('csrf_token', ''))) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'Token de seguridad inválido. Recargá la página e intentá de nuevo.']);
            return;
        }

        $reemplazoId = (int) input('reemplazo_id', 0);
        $db = Database::getConnection();
        $stmt = $db->prepare("SELECT * FROM reemplazos_preceptores WHERE id = ?");
        $stmt->execute([$reemplazoId]);
        $reemplazo = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$reemplazo) {
            http_response_code(404);
            echo json_encode(['ok' => false, 'error' => 'Reemplazo no encontrado.']);
            return;
        }
        if (!in_array($reemplazo['estado'], ['sin_asignar', 'asignado'], true)) {
            http_response_code(409);
            echo json_encode(['ok' => false, 'error' => 'Este reemplazo ya no se puede cancelar (estado: ' . $reemplazo['estado'] . ').']);
            return;
        }

        $usuario = Usuario::getById($directivoId);
        $quien = $usuario ? trim($usuario['apellido'] . ', ' . $usuario['nombre']) : "usuario #$directivoId";
        $nota = 'Cancelado por ' . $quien . ' el ' . (new DateTimeImmutable('now', new DateTimeZone('America/Argentina/Buenos_Aires')))->format('d/m/Y H:i') . '.';
        $notasFinal = trim(($reemplazo['notas'] ?: '') . "\n" . $nota);

        $db->prepare("UPDATE reemplazos_preceptores SET estado = 'cancelado', notas = ? WHERE id = ?")
           ->execute([$notasFinal, $reemplazoId]);

        require_once __DIR__ . '/../models/LogActividad.php';
        try {
            LogActividad::registrar($directivoId, 'CANCELAR_REEMPLAZO', "Canceló el reemplazo #$reemplazoId", 'reemplazos_preceptores', $reemplazoId, null, null);
        } catch (Exception $e) {
            // Best-effort.
        }

        echo json_encode(['ok' => true]);
    }

    /**
     * Marca un reemplazo ya asignado como efectivamente cubierto
     * ('realizado'). Solo aplica sobre reemplazos 'asignado' — no tiene
     * sentido marcar como realizado uno que nunca tuvo reemplazante. No se
     * borra el registro, se conserva todo (titular, reemplazante, curso,
     * materia, fecha, horario, quién asignó) y solo cambia el estado.
     */
    public static function marcarRealizadoReemplazoAjax(): void {
        require_role('directivo');
        header('Content-Type: application/json');
        $directivoId = (int) $_SESSION['usuario_id'];

        if (!verify_csrf_token(input('csrf_token', ''))) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'Token de seguridad inválido. Recargá la página e intentá de nuevo.']);
            return;
        }

        $reemplazoId = (int) input('reemplazo_id', 0);
        $db = Database::getConnection();
        $stmt = $db->prepare("SELECT * FROM reemplazos_preceptores WHERE id = ?");
        $stmt->execute([$reemplazoId]);
        $reemplazo = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$reemplazo) {
            http_response_code(404);
            echo json_encode(['ok' => false, 'error' => 'Reemplazo no encontrado.']);
            return;
        }
        if ($reemplazo['estado'] !== 'asignado') {
            http_response_code(409);
            echo json_encode(['ok' => false, 'error' => 'Solo se puede marcar como realizado un reemplazo que ya tenga un preceptor asignado.']);
            return;
        }

        $db->prepare("UPDATE reemplazos_preceptores SET estado = 'realizado' WHERE id = ?")->execute([$reemplazoId]);

        require_once __DIR__ . '/../models/LogActividad.php';
        try {
            LogActividad::registrar($directivoId, 'MARCAR_REALIZADO_REEMPLAZO', "Marcó como realizado el reemplazo #$reemplazoId", 'reemplazos_preceptores', $reemplazoId, null, null);
        } catch (Exception $e) {
            // Best-effort.
        }

        echo json_encode(['ok' => true]);
    }

    /**
     * Arma la lista de registros de asistencia + conteo de estados para la
     * sección "Asistencia Institucional". Reutilizado por portalData() (sin
     * filtros) y por filtrarAsistenciaAjax() (con filtros reales) para no
     * duplicar la lógica de conteo.
     */
    private static function buildRegistrosAsistencia(array $filtros): array {
        $resAsist = Asistencia::getAll($filtros, 1, 20);
        // Conteo por estado de todos los registros de la página, en una consulta.
        $conteos = Asistencia::conteoEstadosPorRegistro(array_column($resAsist['registros'], 'id'));
        $registrosAsistencia = [];
        foreach ($resAsist['registros'] as $reg) {
            $conteo = ['presente' => 0, 'ausente' => 0, 'llegada_tarde' => 0, 'justificado' => 0];
            foreach ($conteos[(int) $reg['id']] ?? [] as $estado => $n) {
                if (isset($conteo[$estado])) $conteo[$estado] = $n;
            }
            $registrosAsistencia[] = ['reg' => $reg, 'conteo' => $conteo];
        }
        return $registrosAsistencia;
    }

    /**
     * Filtra en vivo la tabla de "Asistencia Institucional" (curso/año,
     * división, fecha) reutilizando Asistencia::getAll() — no duplica la
     * lógica de armado de registros. Devuelve el HTML del <tbody> ya
     * renderizado (mismo partial que usa el render inicial) para que el
     * front no tenga que reimplementar el formateo.
     */
    // ------------------------------------------------------------------
    // Correcciones (antes en Admin → Asistencia): el Directivo corrige
    // registros de meses cerrados, anula registros y resuelve las
    // justificaciones fuera de término. Todo auditado con su usuario.
    // ------------------------------------------------------------------

    private const ESTADOS_CORRECCION = ['presente', 'ausente', 'llegada_tarde', 'ausente_con_presente', 'justificado', 'retirado_anticipado'];

    private static function json(int $codigo, array $datos): void {
        http_response_code($codigo);
        echo json_encode($datos, JSON_UNESCAPED_UNICODE);
    }

    private static function csrfAjaxValido(): bool {
        if (verify_csrf_token((string) input('csrf_token', ''))) return true;
        self::json(403, ['ok' => false, 'error' => 'Token de seguridad inválido. Recargá la página e intentá de nuevo.']);
        return false;
    }

    /** Registros de un curso (y fecha, opcional) para corregir o anular. */
    public static function correccionesRegistrosAjax(): void {
        require_role('directivo');
        header('Content-Type: application/json');
        $cursoId = (int) input('curso_id', 0);
        $fecha = trim((string) input('fecha', ''));
        if ($cursoId <= 0) {
            self::json(422, ['ok' => false, 'error' => 'Elegí un curso.']);
            return;
        }
        if ($fecha !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) {
            self::json(422, ['ok' => false, 'error' => 'La fecha no es válida.']);
            return;
        }
        $filtros = ['curso_id' => $cursoId];
        if ($fecha !== '') {
            $filtros['fecha_desde'] = $fecha;
            $filtros['fecha_hasta'] = $fecha;
        }
        $resultado = Asistencia::getAll($filtros, 1, 60);
        $registros = array_map(fn($r) => [
            'id' => (int) $r['id'],
            'fecha' => date('d/m/Y', strtotime($r['fecha'])),
            'materia' => $r['materia_nombre'],
            'horario' => $r['hora_inicio'] ? substr($r['hora_inicio'], 0, 5) . ($r['hora_fin'] ? ' – ' . substr($r['hora_fin'], 0, 5) : '') : '',
            'preceptor' => trim($r['preceptor_apellido'] . ', ' . $r['preceptor_nombre'], ', '),
            'estado' => $r['estado_calculado'],
            'mesAbierto' => Asistencia::editablePorPreceptor($r['fecha']),
        ], $resultado['registros']);
        self::json(200, ['ok' => true, 'registros' => $registros, 'total' => (int) $resultado['total']]);
    }

    /** Alumnos y estados de un registro, para el modal de corrección. */
    public static function detalleCorreccionAjax(): void {
        require_role('directivo');
        header('Content-Type: application/json');
        $registroId = (int) input('registro_id', 0);
        $data = Asistencia::getEditDataByRegistroId($registroId);
        if (!$data) {
            self::json(404, ['ok' => false, 'error' => 'Registro no encontrado.']);
            return;
        }
        $reg = $data['registro'];
        self::json(200, [
            'ok' => true,
            'registroId' => $registroId,
            'fecha' => date('d/m/Y', strtotime($reg['fecha'])),
            'estado' => Asistencia::resolveEstadoRegistro($reg),
            'mesAbierto' => Asistencia::editablePorPreceptor($reg['fecha']),
            'alumnos' => array_map(fn($a) => [
                'id' => (int) $a['id'],
                'nombre' => $a['apellido'] . ', ' . $a['nombre'],
                'estado' => $a['estado'],
            ], $data['alumnos']),
        ]);
    }

    /**
     * Corrige el estado de alumnos en un registro de un mes cerrado (o que
     * el preceptor ya no puede editar). Motivo obligatorio; el registro
     * queda 'modificada', se audita y se recalcula el resumen.
     */
    public static function corregirRegistroAjax(): void {
        require_role('directivo');
        header('Content-Type: application/json');
        if (!self::csrfAjaxValido()) return;
        $directivoId = (int) $_SESSION['usuario_id'];
        $registroId = (int) input('registro_id', 0);
        $motivo = trim((string) input('motivo', ''));
        if (mb_strlen($motivo) < 5) {
            self::json(422, ['ok' => false, 'error' => 'Escribí el motivo de la corrección (al menos 5 caracteres).']);
            return;
        }
        $data = Asistencia::getEditDataByRegistroId($registroId);
        if (!$data) {
            self::json(404, ['ok' => false, 'error' => 'Registro no encontrado.']);
            return;
        }
        $reg = $data['registro'];
        $estadoActual = Asistencia::resolveEstadoRegistro($reg);
        if ($estadoActual === 'anulada') {
            self::json(422, ['ok' => false, 'error' => 'El registro está anulado: no se puede corregir.']);
            return;
        }
        if (Asistencia::editablePorPreceptor($reg['fecha'])) {
            self::json(422, ['ok' => false, 'error' => 'Este mes todavía está abierto: lo corrige el preceptor desde su panel.']);
            return;
        }
        $estados = is_array($_POST['estados'] ?? null) ? $_POST['estados'] : [];
        $actuales = [];
        foreach ($data['alumnos'] as $a) $actuales[(int) $a['id']] = $a['estado'];
        $cambios = [];
        foreach ($estados as $alumnoId => $estado) {
            $alumnoId = (int) $alumnoId;
            if (!array_key_exists($alumnoId, $actuales)) {
                self::json(422, ['ok' => false, 'error' => 'Uno de los alumnos no pertenece a este registro.']);
                return;
            }
            if (!in_array($estado, self::ESTADOS_CORRECCION, true)) {
                self::json(422, ['ok' => false, 'error' => 'Estado no válido.']);
                return;
            }
            if ($actuales[$alumnoId] !== $estado) $cambios[$alumnoId] = $estado;
        }
        if (!$cambios) {
            self::json(422, ['ok' => false, 'error' => 'No hay cambios para guardar.']);
            return;
        }
        if (!Asistencia::updateRegistro($registroId, ['alumnos' => $cambios], $directivoId, $motivo)) {
            self::json(500, ['ok' => false, 'error' => 'No se pudo guardar la corrección.']);
            return;
        }
        LogActividad::registrar($directivoId, 'CORREGIR_ASISTENCIA',
            "Corrigió el registro de asistencia #$registroId del {$reg['fecha']} (" . count($cambios) . " alumno/s): $motivo",
            'registros_asistencia', $registroId, null, ['alumnos' => $cambios]);
        self::json(200, ['ok' => true, 'cambios' => count($cambios), 'estado' => 'modificada']);
    }

    /** Anula un registro de asistencia (motivo obligatorio, auditado). */
    public static function anularRegistroAjax(): void {
        require_role('directivo');
        header('Content-Type: application/json');
        if (!self::csrfAjaxValido()) return;
        $directivoId = (int) $_SESSION['usuario_id'];
        $registroId = (int) input('registro_id', 0);
        $motivo = trim((string) input('motivo', ''));
        if (mb_strlen($motivo) < 5) {
            self::json(422, ['ok' => false, 'error' => 'Escribí el motivo de la anulación (al menos 5 caracteres).']);
            return;
        }
        $reg = Asistencia::getById($registroId);
        if (!$reg) {
            self::json(404, ['ok' => false, 'error' => 'Registro no encontrado.']);
            return;
        }
        if (($reg['estado_calculado'] ?? $reg['estado']) === 'anulada') {
            self::json(422, ['ok' => false, 'error' => 'El registro ya está anulado.']);
            return;
        }
        if (!Asistencia::anularRegistro($registroId, $directivoId, $motivo)) {
            self::json(500, ['ok' => false, 'error' => 'No se pudo anular el registro.']);
            return;
        }
        LogActividad::registrar($directivoId, 'ANULAR_ASISTENCIA',
            "Anuló el registro de asistencia #$registroId del {$reg['fecha']}: $motivo",
            'registros_asistencia', $registroId, null, null);
        self::json(200, ['ok' => true, 'estado' => 'anulada']);
    }

    /** Aprueba o rechaza una justificación fuera de término (mes cerrado). */
    public static function resolverJustificacionAjax(): void {
        require_role('directivo');
        header('Content-Type: application/json');
        if (!self::csrfAjaxValido()) return;
        $decision = (string) input('decision', '');
        if (!in_array($decision, ['aprobar', 'rechazar'], true)) {
            self::json(422, ['ok' => false, 'error' => 'Decisión no válida.']);
            return;
        }
        $comentario = trim((string) input('comentario', ''));
        $r = Asistencia::resolverJustificacionFueraDeTermino((int) input('justificacion_id', 0), $decision === 'aprobar', (int) $_SESSION['usuario_id'], $comentario);
        self::json($r['ok'] ? 200 : 422, $r + ['estado' => $decision === 'aprobar' ? 'aprobada' : 'rechazada']);
    }

    public static function filtrarAsistenciaAjax(): void {
        require_role('directivo');
        header('Content-Type: application/json');

        if (!verify_csrf_token(input('csrf_token', ''))) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'Token de seguridad inválido. Recargá la página e intentá de nuevo.']);
            return;
        }

        $filtros = [];
        $anio = input('anio', '');
        $division = input('division', '');
        $fecha = input('fecha', '');
        if ($anio !== '') $filtros['anio'] = (int) $anio;
        if ($division !== '') $filtros['division'] = (int) $division;
        if ($fecha !== '') {
            $filtros['fecha_desde'] = $fecha;
            $filtros['fecha_hasta'] = $fecha;
        }

        $registrosAsistencia = self::buildRegistrosAsistencia($filtros);

        ob_start();
        require __DIR__ . '/../views/directivo/_partial_asistencia_rows.php';
        $html = ob_get_clean();

        echo json_encode(['ok' => true, 'html' => $html, 'total' => count($registrosAsistencia)]);
    }
}
