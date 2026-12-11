<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../models/Usuario.php';
require_once __DIR__ . '/../models/Asistencia.php';
require_once __DIR__ . '/../models/RetiroAnticipado.php';
require_once __DIR__ . '/../models/Reporte.php';
require_once __DIR__ . '/../models/NotificacionFaltas.php';
require_once __DIR__ . '/../models/Notificacion.php';
require_once __DIR__ . '/../models/Mensaje.php';
require_once __DIR__ . '/../models/DetalleDia.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';

/**
 * Datos reales para el portal (SPA) de Padre/Tutor. El alumno mostrado sale
 * SIEMPRE de `vinculaciones` con estado='aprobado' para el usuario logueado
 * — nunca de un ID fijo — así ningún tutor puede ver datos de un alumno que
 * no le corresponde.
 */
class PadreTutorController {
    /** Tipos de justificación que puede elegir el Padre/Tutor: Médica (con certificado) y Personal (con motivo escrito). */
    public const TIPOS_JUSTIFICACION = ['medica', 'personal'];


    /**
     * $alumnoIdSeleccionado: para tutores con más de un alumno vinculado
     * (reglas del sistema permite varias vinculaciones aprobadas por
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
                'notificaciones' => Notificacion::visiblesPara($padreTutorId, 'padre_tutor', null, 30),
                'avisos' => Notificacion::avisosVigentes($padreTutorId, 'padre_tutor', 3),
                'notifNoLeidas' => Notificacion::contarNoLeidas($padreTutorId, 'padre_tutor'),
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

        // Días con clase, porcentaje y conteos del ciclo lectivo: misma
        // fuente que el panel del alumno, el preceptor y Reportes.
        $asistencia = Reporte::asistenciaAlumno($alumnoId, $cicloActual);
        $porcentajeAsistencia = $asistencia['porcentaje'];
        $inasistencias = $asistencia['ausentes'];
        $llegadasTarde = $asistencia['llegadas_tarde'];

        // Días con clase del alumno, cada uno con el detalle por clase
        // (models/DetalleDia.php, igual que el panel del alumno): los 10
        // más recientes para el Resumen y todos, agrupados por mes, para
        // la vista "Registro".
        $diasConClaseDetalle = array_values(DetalleDia::deFechas($alumnoId, DetalleDia::fechasConClase($alumnoId)));
        $registrosRecientes = array_slice($diasConClaseDetalle, 0, 10);
        $porMes = [];
        foreach ($diasConClaseDetalle as $d) {
            $fecha = new DateTimeImmutable($d['fecha']);
            $clave = $fecha->format('Y') . '-' . (int) $fecha->format('n');
            $porMes[$clave][] = [
                'fecha' => $d['fecha'],
                'dia' => mb_strtoupper(mb_substr($d['dia_semana'], 0, 3)),
                'num' => (int) $fecha->format('j'),
                'tipo' => $d['tipo'],
                'mensaje' => $d['mensaje'],
                'falta' => $d['falta'],
                'faltaTexto' => $d['falta_texto'],
                'resumen' => $d['resumen'],
                'resumenTexto' => $d['resumen_texto'],
                'lineas' => $d['lineas'],
                'sinToma' => $d['sin_toma'],
            ];
        }
        // El mes más reciente con datos reales (para no arrancar en un mes vacío)
        // ($porMes ya viene del día más nuevo al más viejo.)
        $mesInicial = array_key_first($porMes) ?? (date('Y') . '-' . (int) date('n'));
        [$anioInicial, $mesNumInicial] = array_map('intval', explode('-', $mesInicial));

        // Avisos recientes: los 3 comunicados vigentes más nuevos para
        // padres/todos, con su estado de leído (Notificacion::avisosVigentes).
        $avisos = Notificacion::avisosVigentes($padreTutorId, 'padre_tutor', 3);

        // Mensajes reales
        $conversaciones = Mensaje::getAllConversations($padreTutorId);
        $msgsData = [];
        $mensajesPorConv = Mensaje::getMensajesDeConversaciones(array_column($conversaciones, 'id'));
        foreach ($conversaciones as $conv) {
            $otro = $conv['otroParticipante'];
            $mensajes = $mensajesPorConv[(int) $conv['id']] ?? [];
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

        // Notificaciones (campana) con estado real de lectura por usuario
        // (notificaciones_leidas). Por rol o dirigidas a este tutor, de todos
        // sus hijos vinculados: así la lista coincide con el contador.
        $notificaciones = Notificacion::visiblesPara($padreTutorId, 'padre_tutor', null, 30);
        $notifNoLeidas = Notificacion::contarNoLeidas($padreTutorId, 'padre_tutor');

        // Ausencias reales del alumno que todavía se pueden justificar: estado
        // 'ausente', sin ninguna justificación pendiente/aprobada ya cargada
        // para ese detalle puntual (evita duplicados) y dentro del plazo para
        // justificar: mes actual o anterior
        // (Asistencia::dentroDelPlazoDeJustificacion).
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
            fn($a) => Asistencia::dentroDelPlazoDeJustificacion($a['fecha'])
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
            'diasConClase' => $asistencia['dias_con_clase'],
            // Días que asistió (presente, tarde o retiro), ver Reporte::presentesPorCursoYAlumno.
            'presentes' => $asistencia['presentes'],
            // Días ausente (todo el día) y, de esos, los justificados.
            'diasAusente' => $asistencia['dias_ausente'],
            'diasJustificado' => $asistencia['dias_justificado'],
            'retiros' => $asistencia['retiros'],
            'advertenciaFaltas' => NotificacionFaltas::advertencia($faltasTotales),
            'inasistencias' => $inasistencias,
            'retirosDetalle' => RetiroAnticipado::porAlumno($alumnoId, 20),
            'llegadasTarde' => $llegadasTarde,
            'registrosRecientes' => $registrosRecientes,
            'porMes' => $porMes,
            'anioInicial' => $anioInicial,
            'mesInicial' => $mesNumInicial,
            'avisos' => $avisos,
            'notifNoLeidas' => $notifNoLeidas,
            'msgs' => $msgsData,
            'contactosPreceptores' => self::preceptoresDeHijos($db, $vinculados),
            'notificaciones' => $notificaciones,
            'ausenciasJustificables' => $ausenciasJustificables,
            'justificacionesEnviadas' => $justificacionesEnviadas,
            'fechaHoyLarga' => format_date_long_argentina(),
        ];
    }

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
    /**
     * Detalle de un día de asistencia de un hijo (vista "Registro").
     * GET fecha=AAAA-MM-DD & alumno_id: solo de alumnos vinculados y
     * aprobados de este tutor (403 si no); fecha inválida → 422.
     */
    public static function detalleDiaAjax(): void {
        require_role('padre_tutor');
        header('Content-Type: application/json');
        $fecha = (string) ($_GET['fecha'] ?? '');
        if (!DetalleDia::fechaValida($fecha)) {
            http_response_code(422);
            echo json_encode(['ok' => false, 'error' => 'Fecha inválida: usá el formato AAAA-MM-DD.']);
            return;
        }
        $alumnoId = (int) ($_GET['alumno_id'] ?? 0);
        $stmt = Database::getConnection()->prepare("SELECT 1 FROM vinculaciones
                                                     WHERE padre_tutor_id = ? AND alumno_id = ? AND estado = 'aprobado' LIMIT 1");
        $stmt->execute([(int) $_SESSION['usuario_id'], $alumnoId]);
        if ($alumnoId <= 0 || !$stmt->fetchColumn()) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'No tenés acceso a la asistencia de ese alumno.']);
            return;
        }
        echo json_encode(['ok' => true, 'dia' => DetalleDia::delAlumno($alumnoId, $fecha)]);
    }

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
        Notificacion::marcarLeidaAjax('padre_tutor');
    }

    /**
     * Envía una justificación real (reglas del sistema §14: "El
     * Padre/Tutor puede enviar justificaciones"). Nunca confía en el
     * alumno_id/detalle_id del navegador: el detalle elegido tiene que
     * pertenecer a un alumno realmente vinculado y aprobado para ESTE tutor.
     */
    public static function enviarJustificacionAjax(): void {
        require_role('padre_tutor');
        header('Content-Type: application/json');
        $padreTutorId = (int) $_SESSION['usuario_id'];
        require_once __DIR__ . '/../models/ArchivoJustificacion.php';

        // Un envío más grande que post_max_size llega sin datos: se avisa
        // el tamaño en vez de "token inválido".
        if (empty($_POST) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
            http_response_code(422);
            echo json_encode(['ok' => false, 'error' => 'El archivo supera el tamaño máximo de ' . ArchivoJustificacion::tamanioLegible(ArchivoJustificacion::maxBytes()) . '.']);
            return;
        }

        if (!verify_csrf_token(input('csrf_token', ''))) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'Token de seguridad inválido. Recargá la página e intentá de nuevo.']);
            return;
        }

        $detalleId = (int) input('detalle_id', 0);
        // Dos tipos: Médica (con el certificado adjunto: PDF, JPG o PNG) y
        // Personal (con el motivo escrito, sin archivo). Todo se valida antes
        // de tocar la base; el archivo se guarda recién cuando la ausencia
        // pasó todos los controles.
        $tipo = (string) input('tipo', '');
        if (!in_array($tipo, self::TIPOS_JUSTIFICACION, true)) {
            http_response_code(422);
            echo json_encode(['ok' => false, 'error' => 'Elegí el tipo de justificación: Médica o Personal.']);
            return;
        }
        $motivoEscrito = '';
        if ($tipo === 'medica') {
            $archivoSubido = $_FILES['archivo'] ?? null;
            [, $errorArchivo] = ArchivoJustificacion::validar(
                (string) ($archivoSubido['tmp_name'] ?? ''),
                (int) ($archivoSubido['size'] ?? 0),
                is_array($archivoSubido) ? (int) $archivoSubido['error'] : UPLOAD_ERR_NO_FILE,
                ArchivoJustificacion::maxBytes()
            );
            if ($errorArchivo !== null) {
                http_response_code(422);
                echo json_encode(['ok' => false, 'error' => $errorArchivo]);
                return;
            }
        } else {
            $motivoEscrito = trim((string) input('motivo', ''));
            if (mb_strlen($motivoEscrito) < 5) {
                http_response_code(422);
                echo json_encode(['ok' => false, 'error' => 'Escribí el motivo de la ausencia.']);
                return;
            }
            $motivoEscrito = mb_substr($motivoEscrito, 0, 500);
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
        // Plazo para justificar desde el sistema: mes actual o anterior.
        if (!Asistencia::dentroDelPlazoDeJustificacion($detalle['fecha'])) {
            http_response_code(422);
            $mes = CalculadoraFaltas::nombreMes((int) date('n', strtotime($detalle['fecha']))) . ' de ' . date('Y', strtotime($detalle['fecha']));
            echo json_encode(['ok' => false, 'error' => "La ausencia del " . date('d/m/Y', strtotime($detalle['fecha'])) . " es de $mes: el plazo para justificarla desde el sistema ya venció (mes actual y anterior). Comunicate con el preceptor del curso."]);
            return;
        }

        $stmtDup = $db->prepare("SELECT id FROM justificaciones WHERE detalle_id = ? AND estado IN ('pendiente', 'aprobada') LIMIT 1");
        $stmtDup->execute([$detalleId]);
        if ($stmtDup->fetchColumn()) {
            http_response_code(409);
            echo json_encode(['ok' => false, 'error' => 'Ya existe una justificación activa para esa ausencia.']);
            return;
        }

        if ($tipo === 'medica') {
            $archivo = ArchivoJustificacion::guardarSubido('archivo');
            if (!$archivo['ok']) {
                http_response_code(422);
                echo json_encode(['ok' => false, 'error' => $archivo['error']]);
                return;
            }
            // "motivo" queda con el nombre del archivo para los listados y las
            // exportaciones (CSV/PDF) que ya lo muestran.
            $motivo = 'Archivo adjunto: ' . $archivo['nombre'];
        } else {
            $archivo = ['path' => null, 'nombre' => null, 'tipo' => null];
            $motivo = $motivoEscrito;
        }
        try {
            $db->prepare("INSERT INTO justificaciones (alumno_id, detalle_id, enviado_por, tipo, motivo, archivo_path, archivo_nombre, archivo_tipo, estado)
                          VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'pendiente')")
               ->execute([(int) $detalle['alumno_id'], $detalleId, $padreTutorId, $tipo, $motivo, $archivo['path'], $archivo['nombre'], $archivo['tipo']]);
        } catch (Throwable $e) {
            if ($archivo['path'] !== null) ArchivoJustificacion::borrar($archivo['path']);
            throw $e;
        }
        $nuevoId = (int) $db->lastInsertId();

        require_once __DIR__ . '/../models/LogActividad.php';
        try {
            LogActividad::registrar($padreTutorId, 'ENVIAR_JUSTIFICACION', "Envió la justificación #$nuevoId", 'justificaciones', $nuevoId, null, null);
        } catch (Exception $e) {
            // Best-effort.
        }
        require_once __DIR__ . '/../models/AvisoAutomatico.php';
        AvisoAutomatico::justificacionPendiente($nuevoId, $padreTutorId);

        echo json_encode([
            'ok' => true,
            'justificacionId' => $nuevoId,
            'motivo' => $motivo,
            'archivoUrl' => $archivo['path'] !== null ? ArchivoJustificacion::url(['id' => $nuevoId, 'archivo_path' => $archivo['path']]) : null,
            'archivoNombre' => $archivo['nombre'],
        ]);
    }
}
