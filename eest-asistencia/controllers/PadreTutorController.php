<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../models/Usuario.php';
require_once __DIR__ . '/../models/Asistencia.php';
require_once __DIR__ . '/../models/RetiroAnticipado.php';
require_once __DIR__ . '/../models/Reporte.php';
require_once __DIR__ . '/../models/Comunicado.php';
require_once __DIR__ . '/../models/Mensaje.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';

/**
 * Datos reales para el portal (SPA) de Padre/Tutor. El alumno mostrado sale
 * SIEMPRE de `vinculaciones` con estado='aprobado' para el usuario logueado
 * — nunca de un ID fijo — así ningún tutor puede ver datos de un alumno que
 * no le corresponde.
 */
class PadreTutorController {

    /**
     * $alumnoIdSeleccionado: para tutores con más de un alumno vinculado
     * (reglas_del_sistema.md permite varias vinculaciones aprobadas por
     * tutor). Nunca se confía en el valor que llega de la URL: si no está
     * realmente entre los vinculados y aprobados de ESTE tutor, se ignora y
     * se usa el primero — así ningún tutor puede ver a un alumno ajeno
     * cambiando el parámetro a mano.
     */
    public static function portalData(int $padreTutorId, ?int $alumnoIdSeleccionado = null): array {
        $db = Database::getConnection();
        $usuario = Usuario::getById($padreTutorId);

        $stmtV = $db->prepare("SELECT v.alumno_id, v.relacion, u.nombre, u.apellido
                                FROM vinculaciones v JOIN usuarios u ON u.id = v.alumno_id
                                WHERE v.padre_tutor_id = ? AND v.estado = 'aprobado'
                                ORDER BY v.created_at ASC");
        $stmtV->execute([$padreTutorId]);
        $vinculados = $stmtV->fetchAll(PDO::FETCH_ASSOC);

        if (empty($vinculados)) {
            return [
                'usuario' => $usuario,
                'sinAlumnoVinculado' => true,
                'vinculados' => [],
                'notificaciones' => [],
                'msgs' => [],
                'fechaHoyLarga' => format_date_long_argentina(),
            ];
        }

        $idsVinculados = array_map(fn($v) => (int) $v['alumno_id'], $vinculados);
        $alumnoId = ($alumnoIdSeleccionado !== null && in_array($alumnoIdSeleccionado, $idsVinculados, true))
            ? $alumnoIdSeleccionado
            : $idsVinculados[0];

        $stmtA = $db->prepare("SELECT u.*, ac.curso_id, ac.estado AS matricula_estado
                                FROM usuarios u
                                LEFT JOIN alumno_cursos ac ON ac.alumno_id = u.id AND ac.ciclo_lectivo = ?
                                WHERE u.id = ?");
        require_once __DIR__ . '/../models/Matricula.php';
        $cicloActual = Matricula::cicloLectivoActual();
        $stmtA->execute([$cicloActual, $alumnoId]);
        $alumno = $stmtA->fetch(PDO::FETCH_ASSOC);

        $curso = null;
        if (!empty($alumno['curso_id'])) {
            require_once __DIR__ . '/../models/Curso.php';
            $curso = Curso::getById($alumno['curso_id']);
        }

        // Faltas totales reales (misma fuente que los checkpoints de regresión)
        $faltasTotales = Reporte::getFaltasTotalAlumno($alumnoId);

        // Resumen (presentes/ausentes/tarde/porcentaje) vía el mismo camino que Admin → Reportes
        // Mismo período y fuente que el panel del alumno y las alertas.
        $resumen = Reporte::getResumenPorAlumno(['alumno_id' => $alumnoId, 'fecha_desde' => "$cicloActual-01-01", 'fecha_hasta' => "$cicloActual-12-31"], 1, 1);
        $resumenAlumno = $resumen['alumnos'][0] ?? null;
        $porcentajeAsistencia = $resumenAlumno['porcentaje_asistencia'] ?? null;
        $inasistencias = $resumenAlumno['ausentes'] ?? 0;
        $llegadasTarde = $resumenAlumno['llegadas_tarde'] ?? 0;

        // Registros recientes (últimos 3, para el resumen)
        $registrosRecientes = self::historialAlumno($db, $alumnoId, 3);

        // Historial completo agrupado por mes (para la vista "Registro")
        $historialCompleto = self::historialAlumno($db, $alumnoId, 200);
        // Bloques sin toma: clases según el horario sin asistencia tomada.
        $sinTomaPorDia = [];
        $bloquesSinToma = Reporte::bloquesSinTomaAlumno($alumnoId, "$cicloActual-01-01", "$cicloActual-12-31");
        foreach ($bloquesSinToma as $b) $sinTomaPorDia[$b['fecha']][] = $b['turno'];
        $porMes = [];
        foreach ($historialCompleto as $r) {
            $fecha = new DateTimeImmutable($r['fecha']);
            $clave = $fecha->format('Y') . '-' . (int) $fecha->format('n');
            $porMes[$clave][] = [
                'dia' => mb_strtoupper(mb_substr(self::diaSemanaEsp($fecha), 0, 3)),
                'num' => (int) $fecha->format('j'),
                'tipo' => 'Jornada registrada',
                'ingreso' => $r['hora_llegada'] ? date('h:i A', strtotime($r['hora_llegada'])) : null,
                'estado' => $r['estadoDia'],
                'sinToma' => $sinTomaPorDia[$r['fecha']] ?? [],
            ];
        }
        // El mes más reciente con datos reales (para no arrancar en un mes vacío)
        $mesesConDatos = array_keys($porMes);
        rsort($mesesConDatos);
        $mesInicial = $mesesConDatos[0] ?? (date('Y') . '-' . (int) date('n'));
        [$anioInicial, $mesNumInicial] = array_map('intval', explode('-', $mesInicial));

        // Aviso importante: el comunicado activo más reciente dirigido a padres/todos
        $comunicados = Comunicado::getAll(['estado' => 'activo']);
        $avisoImportante = null;
        foreach ($comunicados as $c) {
            if (in_array($c['rol_destino'], ['todos', 'padre_tutor'], true)) { $avisoImportante = $c; break; }
        }

        // Mensajes reales
        $conversaciones = Mensaje::getAllConversations($padreTutorId);
        $msgsData = [];
        foreach ($conversaciones as $conv) {
            $otro = $conv['otroParticipante'];
            $mensajes = Mensaje::getMensajesByConversacionId($conv['id']);
            $msgsData[] = [
                'id' => (int) $conv['id'],
                'from' => $otro ? ($otro['apellido'] . ', ' . $otro['nombre'] . ' (' . ucfirst(str_replace('_', ' ', $otro['rol'])) . ')') : ($conv['titulo'] ?? 'Conversación'),
                'role' => $otro ? ucfirst(str_replace('_', ' ', $otro['rol'])) : '',
                'time' => $conv['ultimo_mensaje_fecha'] ? date('H:i', strtotime($conv['ultimo_mensaje_fecha'])) : '',
                'unread' => (int) $conv['no_leidos'] > 0,
                'preview' => $conv['ultimo_mensaje'] ?? '(sin mensajes)',
                'conversation' => array_map(fn($m) => [
                    'id' => (int) $m['id'],
                    'dir' => (int) $m['remitente_id'] === $padreTutorId ? 'out' : 'in',
                    'text' => $m['contenido'],
                    'time' => date('H:i', strtotime($m['created_at'])),
                    'hasFile' => false,
                ], $mensajes),
            ];
        }

        // Notificaciones (panel de campana) — con estado real de lectura
        // por-usuario (notificaciones_leidas), mismo criterio que ya usa
        // Directivo.
        // Por rol o dirigidas a este tutor; solo de sus alumnos vinculados y,
        // si tiene varios hijos, las del alumno seleccionado (o generales).
        require_once __DIR__ . '/../models/Notificacion.php';
        $notificaciones = Notificacion::visiblesPara($padreTutorId, 'padre_tutor', null, 30, $alumnoId);

        // Ausencias reales del alumno que todavía se pueden justificar: estado
        // 'ausente', sin ninguna justificación pendiente/aprobada ya cargada
        // para ese detalle puntual (evita duplicados) y de un mes que el
        // Preceptor todavía puede editar (mes actual o anterior sin cierre;
        // mismo criterio que Asistencia::editablePorPreceptor).
        $stmtAus = $db->prepare("SELECT da.id AS detalle_id, reg.fecha, m.nombre AS materia_nombre
                                  FROM detalles_asistencia da
                                  JOIN registros_asistencia reg ON reg.id = da.registro_id
                                  JOIN materias m ON m.id = reg.materia_id
                                  WHERE da.alumno_id = ? AND da.estado = 'ausente' AND reg.estado != 'anulada'
                                    AND reg.fecha >= ?
                                    AND NOT EXISTS (
                                      SELECT 1 FROM justificaciones j
                                      WHERE j.detalle_id = da.id AND j.estado IN ('pendiente', 'aprobada')
                                    )
                                  ORDER BY reg.fecha DESC LIMIT 60");
        $stmtAus->execute([$alumnoId, date('Y-m-01', strtotime('first day of last month'))]);
        $ausenciasJustificables = array_slice(array_values(array_filter(
            $stmtAus->fetchAll(PDO::FETCH_ASSOC),
            fn($a) => Asistencia::editablePorPreceptor($a['fecha'])
        )), 0, 30);

        // Justificaciones ya enviadas por este tutor para este alumno (para
        // que vea el estado de lo que ya mandó, no solo poder mandar nuevas).
        $stmtJEnv = $db->prepare("SELECT j.*, reg.fecha, m.nombre AS materia_nombre
                                   FROM justificaciones j
                                   JOIN detalles_asistencia da ON da.id = j.detalle_id
                                   JOIN registros_asistencia reg ON reg.id = da.registro_id
                                   JOIN materias m ON m.id = reg.materia_id
                                   WHERE j.alumno_id = ? AND j.enviado_por = ?
                                   ORDER BY j.created_at DESC LIMIT 20");
        $stmtJEnv->execute([$alumnoId, $padreTutorId]);
        $justificacionesEnviadas = $stmtJEnv->fetchAll(PDO::FETCH_ASSOC);

        return [
            'usuario' => $usuario,
            'sinAlumnoVinculado' => false,
            'vinculados' => $vinculados,
            'alumno' => $alumno,
            'curso' => $curso,
            'faltasTotales' => $faltasTotales,
            'porcentajeAsistencia' => $porcentajeAsistencia,
            'inasistencias' => $inasistencias,
            'retirosDetalle' => RetiroAnticipado::porAlumno($alumnoId, 20),
            'llegadasTarde' => $llegadasTarde,
            'registrosRecientes' => $registrosRecientes,
            'porMes' => $porMes,
            'bloquesSinToma' => count($bloquesSinToma),
            'anioInicial' => $anioInicial,
            'mesInicial' => $mesNumInicial,
            'avisoImportante' => $avisoImportante,
            'msgs' => $msgsData,
            'contactosPreceptores' => self::preceptoresDeHijos($db, $vinculados),
            'notificaciones' => $notificaciones,
            'ausenciasJustificables' => $ausenciasJustificables,
            'justificacionesEnviadas' => $justificacionesEnviadas,
            'fechaHoyLarga' => format_date_long_argentina(),
        ];
    }

    /**
     * Historial de un alumno agregado por día (un detalle puede tener varias
     * materias/bloques en el mismo día; se colapsa a un solo estado por día
     * con prioridad ausente > llegada_tarde > presente, solo para esta
     * presentación — no altera ni recalcula faltas_total real).
     */
    private static function historialAlumno(PDO $db, int $alumnoId, int $limite): array {
        $stmt = $db->prepare("SELECT reg.fecha, det.estado, det.hora_llegada
                               FROM detalles_asistencia det
                               JOIN registros_asistencia reg ON reg.id = det.registro_id
                               WHERE det.alumno_id = ? AND reg.estado != 'anulada'
                               ORDER BY reg.fecha DESC");
        $stmt->execute([$alumnoId]);
        $porDia = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $f = $r['fecha'];
            if (!isset($porDia[$f])) $porDia[$f] = ['fecha' => $f, 'estados' => [], 'hora_llegada' => null];
            $porDia[$f]['estados'][] = $r['estado'];
            if ($r['hora_llegada'] && !$porDia[$f]['hora_llegada']) $porDia[$f]['hora_llegada'] = $r['hora_llegada'];
        }
        $result = [];
        foreach ($porDia as $dia) {
            $estados = $dia['estados'];
            if (in_array('ausente', $estados, true)) $estadoDia = 'ausente';
            elseif (in_array('llegada_tarde', $estados, true)) $estadoDia = 'tarde';
            elseif (in_array('retirado_anticipado', $estados, true) || in_array('justificado', $estados, true)) $estadoDia = 'ausente';
            else $estadoDia = 'presente';
            $result[] = ['fecha' => $dia['fecha'], 'estadoDia' => $estadoDia, 'hora_llegada' => $dia['hora_llegada']];
        }
        usort($result, fn($a, $b) => strcmp($b['fecha'], $a['fecha']));
        return array_slice($result, 0, $limite);
    }

    private static function diaSemanaEsp(DateTimeImmutable $fecha): string {
        $dias = ['Sunday' => 'Domingo', 'Monday' => 'Lunes', 'Tuesday' => 'Martes', 'Wednesday' => 'Miércoles', 'Thursday' => 'Jueves', 'Friday' => 'Viernes', 'Saturday' => 'Sábado'];
        return $dias[$fecha->format('l')] ?? $fecha->format('l');
    }

    /**
     * Preceptores a los que el tutor puede escribir: los de los cursos (ciclo
     * actual) de cada hijo vinculado y aprobado.
     * @return array<int, array{alumnoId: int, alumno: string, preceptores: array<int, array{id: int, nombre: string}>}>
     */
    private static function preceptoresDeHijos(PDO $db, array $vinculados): array {
        require_once __DIR__ . '/../models/Matricula.php';
        $ciclo = Matricula::cicloLectivoActual();
        $stmt = $db->prepare("SELECT DISTINCT u.id, u.nombre, u.apellido
                              FROM alumno_cursos ac
                              JOIN preceptor_cursos pc ON pc.curso_id = ac.curso_id AND pc.activo = 1
                              JOIN usuarios u ON u.id = pc.preceptor_id AND u.rol = 'preceptor' AND u.estado = 'activo'
                              WHERE ac.alumno_id = ? AND ac.ciclo_lectivo = ? AND ac.estado = 'activo'
                              ORDER BY u.apellido, u.nombre");
        $lista = [];
        foreach ($vinculados as $v) {
            $stmt->execute([(int) $v['alumno_id'], $ciclo]);
            $lista[] = [
                'alumnoId' => (int) $v['alumno_id'],
                'alumno' => trim($v['nombre'] . ' ' . $v['apellido']),
                'preceptores' => array_map(fn($p) => ['id' => (int) $p['id'], 'nombre' => $p['apellido'] . ', ' . $p['nombre']], $stmt->fetchAll(PDO::FETCH_ASSOC)),
            ];
        }
        return $lista;
    }

    /**
     * El tutor inicia (o retoma) una conversación con un preceptor de un curso
     * de un hijo vinculado y aprobado (N10). Si ya existe una conversación
     * entre los dos, se usa esa en vez de crear otra.
     */
    public static function nuevoMensajeAjax(): void {
        require_role('padre_tutor');
        header('Content-Type: application/json');
        $userId = (int) $_SESSION['usuario_id'];

        if (!verify_csrf_token((string) input('csrf_token', ''))) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'Token de seguridad inválido.']);
            return;
        }

        $alumnoId = (int) input('alumno_id', 0);
        $preceptorId = (int) input('preceptor_id', 0);
        $contenido = trim((string) input('contenido', ''));
        if ($contenido === '' || mb_strlen($contenido) > 5000) {
            http_response_code(422);
            echo json_encode(['ok' => false, 'error' => 'Escribí el mensaje (máximo 5000 caracteres).']);
            return;
        }

        $db = Database::getConnection();
        $stmtV = $db->prepare("SELECT u.nombre, u.apellido FROM vinculaciones v JOIN usuarios u ON u.id = v.alumno_id
                               WHERE v.padre_tutor_id = ? AND v.alumno_id = ? AND v.estado = 'aprobado'");
        $stmtV->execute([$userId, $alumnoId]);
        $alumno = $stmtV->fetch(PDO::FETCH_ASSOC);
        $permitidos = [];
        if ($alumno) {
            foreach (self::preceptoresDeHijos($db, [['alumno_id' => $alumnoId, 'nombre' => $alumno['nombre'], 'apellido' => $alumno['apellido']]])[0]['preceptores'] as $p) {
                $permitidos[$p['id']] = $p;
            }
        }
        if (!$alumno || !isset($permitidos[$preceptorId])) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'Solo podés escribir a un preceptor de un curso de tus hijos vinculados.']);
            return;
        }

        $existente = null;
        foreach (Mensaje::getAllConversations($userId) as $c) {
            if ($c['otroParticipante'] && (int) $c['otroParticipante']['id'] === $preceptorId) { $existente = (int) $c['id']; break; }
        }
        $conversacionId = $existente ?: (int) Mensaje::crearConversacion([$userId, $preceptorId], trim($alumno['nombre'] . ' ' . $alumno['apellido']));
        $mensajeId = Mensaje::enviarMensaje($conversacionId, $userId, $contenido);

        require_once __DIR__ . '/../models/LogActividad.php';
        try {
            LogActividad::registrar($userId, 'ENVIAR_MENSAJE', ($existente ? 'Escribió' : 'Inició una conversación') . " con el preceptor #$preceptorId (conversación #$conversacionId)", 'mensajes', $conversacionId, null, null);
        } catch (Exception $e) { /* best effort */ }

        echo json_encode([
            'ok' => true,
            'nueva' => !$existente,
            'conversacionId' => $conversacionId,
            'mensajeId' => (int) $mensajeId,
            'hora' => date('H:i'),
            'from' => $permitidos[$preceptorId]['nombre'] . ' (Preceptor)',
            'role' => 'Preceptor',
        ]);
    }

    public static function enviarMensajeAjax(): void {
        require_role('padre_tutor');
        header('Content-Type: application/json');
        $userId = (int) $_SESSION['usuario_id'];

        if (!verify_csrf_token(input('csrf_token', ''))) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'Token de seguridad inválido.']);
            return;
        }

        $conversacionId = (int) input('conversacion_id', 0);
        $contenido = trim((string) input('contenido', ''));

        if ($contenido === '') {
            http_response_code(422);
            echo json_encode(['ok' => false, 'error' => 'El mensaje no puede estar vacío.']);
            return;
        }

        if (!$conversacionId || !Mensaje::getConversacionById($conversacionId, $userId)) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'Conversación no encontrada.']);
            return;
        }

        $mensajeId = Mensaje::enviarMensaje($conversacionId, $userId, $contenido);
        require_once __DIR__ . '/../models/LogActividad.php';
        LogActividad::registrar($userId, 'ENVIAR_MENSAJE', "Envió un mensaje en la conversación #$conversacionId", 'mensajes', $conversacionId, null, null);

        echo json_encode(['ok' => true, 'conversacionId' => $conversacionId, 'mensajeId' => (int) $mensajeId, 'hora' => date('H:i')]);
    }

    /**
     * Marca una notificación institucional como leída para ESTE tutor
     * (notificaciones_leidas es por-usuario) — mismo criterio que ya usa
     * Directivo. INSERT IGNORE por la UNIQUE(notificacion_id, usuario_id):
     * un segundo click no duplica nada.
     */
    public static function marcarNotificacionLeidaAjax(): void {
        require_once __DIR__ . '/../models/Notificacion.php';
        Notificacion::marcarLeidaAjax('padre_tutor');
    }

    /**
     * Envía una justificación real (reglas_del_sistema.md §14: "El
     * Padre/Tutor puede enviar justificaciones"). Nunca confía en el
     * alumno_id/detalle_id del navegador: el detalle elegido tiene que
     * pertenecer a un alumno realmente vinculado y aprobado para ESTE tutor.
     */
    public static function enviarJustificacionAjax(): void {
        require_role('padre_tutor');
        header('Content-Type: application/json');
        $padreTutorId = (int) $_SESSION['usuario_id'];

        if (!verify_csrf_token(input('csrf_token', ''))) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'Token de seguridad inválido. Recargá la página e intentá de nuevo.']);
            return;
        }

        $detalleId = (int) input('detalle_id', 0);
        $tipo = input('tipo', 'personal');
        $motivo = trim((string) input('motivo', ''));
        if (!in_array($tipo, ['medica', 'personal', 'academica', 'otro'], true)) $tipo = 'otro';
        if ($motivo === '') {
            http_response_code(422);
            echo json_encode(['ok' => false, 'error' => 'Ingresá el motivo de la justificación.']);
            return;
        }

        $db = Database::getConnection();

        // El detalle elegido tiene que ser una ausencia real de un alumno
        // realmente vinculado y aprobado para este tutor.
        $stmt = $db->prepare("SELECT da.id, da.alumno_id, da.estado, reg.fecha, reg.estado AS registro_estado
                               FROM detalles_asistencia da
                               JOIN registros_asistencia reg ON reg.id = da.registro_id
                               JOIN vinculaciones v ON v.alumno_id = da.alumno_id AND v.padre_tutor_id = ? AND v.estado = 'aprobado'
                               WHERE da.id = ?");
        $stmt->execute([$padreTutorId, $detalleId]);
        $detalle = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$detalle) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'Esa asistencia no corresponde a un alumno vinculado a tu cuenta.']);
            return;
        }
        if ($detalle['estado'] !== 'ausente') {
            http_response_code(422);
            echo json_encode(['ok' => false, 'error' => 'Solo se pueden justificar ausencias.']);
            return;
        }
        if ($detalle['registro_estado'] === 'anulada') {
            http_response_code(422);
            echo json_encode(['ok' => false, 'error' => 'Esa clase fue anulada: no hay nada que justificar.']);
            return;
        }
        // Mismo criterio que el Preceptor (mes actual o anterior, sin cierre
        // mensual): si el mes ya está cerrado, nadie podría aprobarla.
        if (!Asistencia::editablePorPreceptor($detalle['fecha'])) {
            http_response_code(422);
            $mes = CierreMensual::nombreMes((int) date('n', strtotime($detalle['fecha']))) . ' ' . date('Y', strtotime($detalle['fecha']));
            echo json_encode(['ok' => false, 'error' => "La ausencia del " . date('d/m/Y', strtotime($detalle['fecha'])) . " es de $mes, un mes ya cerrado: no se puede justificar desde el sistema. Comunicate con la escuela."]);
            return;
        }

        $stmtDup = $db->prepare("SELECT id FROM justificaciones WHERE detalle_id = ? AND estado IN ('pendiente', 'aprobada') LIMIT 1");
        $stmtDup->execute([$detalleId]);
        if ($stmtDup->fetchColumn()) {
            http_response_code(409);
            echo json_encode(['ok' => false, 'error' => 'Ya existe una justificación activa para esa ausencia.']);
            return;
        }

        $db->prepare("INSERT INTO justificaciones (alumno_id, detalle_id, enviado_por, tipo, motivo, estado) VALUES (?, ?, ?, ?, ?, 'pendiente')")
           ->execute([(int) $detalle['alumno_id'], $detalleId, $padreTutorId, $tipo, $motivo]);
        $nuevoId = (int) $db->lastInsertId();

        require_once __DIR__ . '/../models/LogActividad.php';
        try {
            LogActividad::registrar($padreTutorId, 'ENVIAR_JUSTIFICACION', "Envió la justificación #$nuevoId", 'justificaciones', $nuevoId, null, null);
        } catch (Exception $e) {
            // Best-effort.
        }

        echo json_encode(['ok' => true, 'justificacionId' => $nuevoId]);
    }
}
