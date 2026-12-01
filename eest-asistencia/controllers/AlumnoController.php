<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../models/Usuario.php';
require_once __DIR__ . '/../models/RetiroAnticipado.php';
require_once __DIR__ . '/../models/Curso.php';
require_once __DIR__ . '/../models/Reporte.php';
require_once __DIR__ . '/../models/Comunicado.php';
require_once __DIR__ . '/../models/Mensaje.php';
require_once __DIR__ . '/../models/ConfiguracionSistema.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';

/**
 * Datos reales para el portal (SPA) de Estudiante. El "Panel de
 * calificaciones" del diseño original NO se conecta: el sistema no tiene
 * (ni tuvo nunca) tabla de notas/calificaciones — es explícitamente fuera
 * del alcance del proyecto (ver decisiones previas sobre Materias). Queda
 * documentado como estático en el informe final, no se inventa un origen
 * de datos que no existe.
 */
class AlumnoController {

    public static function portalData(int $alumnoId): array {
        $db = Database::getConnection();
        $usuario = Usuario::getById($alumnoId);
        $cicloActual = (int) date('Y');

        $stmtC = $db->prepare("SELECT ac.curso_id, ac.estado AS matricula_estado
                                FROM alumno_cursos ac WHERE ac.alumno_id = ? AND ac.ciclo_lectivo = ?");
        $stmtC->execute([$alumnoId, $cicloActual]);
        $matricula = $stmtC->fetch(PDO::FETCH_ASSOC);
        $curso = $matricula ? Curso::getById($matricula['curso_id']) : null;

        $faltasTotales = Reporte::getFaltasTotalAlumno($alumnoId);
        $resumen = Reporte::getResumenPorAlumno(['alumno_id' => $alumnoId], 1, 1);
        $resumenAlumno = $resumen['alumnos'][0] ?? null;

        // Historial diario real: un detalle puede tener varias materias el
        // mismo día; se resume a un estado por día (prioridad
        // ausente > llegada_tarde > justificado > presente, solo para esta
        // vista) y se toma la falta real de resumen_asistencia_diaria.
        $stmtH = $db->prepare("SELECT reg.fecha, det.estado, det.hora_llegada, det.hora_retiro
                                FROM detalles_asistencia det
                                JOIN registros_asistencia reg ON reg.id = det.registro_id
                                WHERE det.alumno_id = ? AND reg.estado != 'anulada'
                                ORDER BY reg.fecha DESC");
        $stmtH->execute([$alumnoId]);
        $porDia = [];
        foreach ($stmtH->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $f = $r['fecha'];
            if (!isset($porDia[$f])) $porDia[$f] = ['estados' => [], 'hora_llegada' => null, 'hora_retiro' => null];
            $porDia[$f]['estados'][] = $r['estado'];
            if ($r['hora_llegada'] && !$porDia[$f]['hora_llegada']) $porDia[$f]['hora_llegada'] = $r['hora_llegada'];
            if ($r['hora_retiro']) $porDia[$f]['hora_retiro'] = $r['hora_retiro'];
        }

        $stmtF = $db->prepare("SELECT fecha, SUM(faltas_total) AS faltas FROM resumen_asistencia_diaria WHERE alumno_id = ? GROUP BY fecha");
        $stmtF->execute([$alumnoId]);
        $faltasPorDia = [];
        foreach ($stmtF->fetchAll(PDO::FETCH_ASSOC) as $r) $faltasPorDia[$r['fecha']] = (float) $r['faltas'];

        $historial = [];
        $calendario = [];
        foreach ($porDia as $fecha => $d) {
            $estados = $d['estados'];
            if (in_array('ausente', $estados, true)) $estado = 'ausente';
            elseif (in_array('llegada_tarde', $estados, true)) $estado = 'tarde';
            elseif (in_array('justificado', $estados, true)) $estado = 'justificado';
            else $estado = 'presente';

            $calendario[$fecha] = $estado === 'justificado' ? 'ausente' : $estado; // el calendario solo soporta 3 colores
            $historial[] = [
                'fecha' => $fecha,
                'estado' => $estado,
                'hora_llegada' => $d['hora_llegada'],
                'hora_retiro' => $d['hora_retiro'],
                'falta' => $faltasPorDia[$fecha] ?? 0.0,
            ];
        }
        usort($historial, fn($a, $b) => strcmp($b['fecha'], $a['fecha']));
        $historialReciente = array_slice($historial, 0, 6);

        // Avisos / Notificaciones (dirigidos a alumno o a todos)
        $comunicados = Comunicado::getAll(['estado' => 'activo']);
        $avisos = array_values(array_filter($comunicados, fn($c) => in_array($c['rol_destino'], ['todos', 'alumno'], true)));

        $stmtN = $db->prepare("SELECT * FROM notificaciones
                                WHERE activo = 1 AND tipo != 'comunicado'
                                  AND (FIND_IN_SET('alumno', rol_destino) > 0 OR FIND_IN_SET('todos', rol_destino) > 0)
                                ORDER BY created_at DESC LIMIT 5");
        $stmtN->execute();
        $notificaciones = $stmtN->fetchAll(PDO::FETCH_ASSOC);

        // Compañeros: otros alumnos activos de la institución (nombre + curso, sin datos sensibles)
        $stmtComp = $db->prepare("SELECT u.id, u.nombre, u.apellido, c.anio, c.division, esp.nombre AS especialidad_nombre
                                   FROM alumno_cursos ac
                                   JOIN usuarios u ON u.id = ac.alumno_id
                                   JOIN cursos c ON c.id = ac.curso_id
                                   LEFT JOIN especialidades esp ON esp.id = c.especialidad_id
                                   WHERE ac.ciclo_lectivo = ? AND u.estado = 'activo' AND u.id != ?
                                   ORDER BY u.apellido, u.nombre LIMIT 40");
        $stmtComp->execute([$cicloActual, $alumnoId]);
        $companeros = $stmtComp->fetchAll(PDO::FETCH_ASSOC);

        // Tutor(es) vinculado(s) real(es). $tutor (el primero) se mantiene
        // para la tarjeta del perfil; $tutores tiene todos.
        $stmtT = $db->prepare("SELECT u.nombre, u.apellido, u.email, u.telefono, v.relacion
                                FROM vinculaciones v JOIN usuarios u ON u.id = v.padre_tutor_id
                                WHERE v.alumno_id = ? AND v.estado = 'aprobado'
                                ORDER BY v.fecha_aprobacion, v.id");
        $stmtT->execute([$alumnoId]);
        $tutores = $stmtT->fetchAll(PDO::FETCH_ASSOC);
        $tutor = $tutores[0] ?? null;

        $solicitudesTutor = self::solicitudesVinculacion($db, $alumnoId);

        // Horario semanal y materias reales del curso (asignaciones_materias),
        // reutilizando Materia::getAsignaciones() — el mismo método que ya
        // usan Admin → Horarios y el portal de Preceptor, no se duplica la
        // consulta. Sin curso, no hay horario que mostrar.
        $horarioPorDia = [];
        $materiasCurso = [];
        if ($curso) {
            require_once __DIR__ . '/../models/Materia.php';
            $diasNombre = [1 => 'Lunes', 2 => 'Martes', 3 => 'Miércoles', 4 => 'Jueves', 5 => 'Viernes', 6 => 'Sábado', 7 => 'Domingo'];
            $asignaciones = Materia::getAsignaciones((int) $curso['id']);
            $vistas = [];
            foreach ($asignaciones as $a) {
                $dia = $diasNombre[(int) $a['dia_semana']] ?? '';
                if ($dia === '') continue;
                $horarioPorDia[$dia][] = [
                    'materia' => $a['materia_nombre'],
                    'horaInicio' => substr($a['hora_inicio'], 0, 5),
                    'horaFin' => substr($a['hora_fin'], 0, 5),
                ];
                if (!isset($vistas[$a['materia_id']])) {
                    $vistas[$a['materia_id']] = true;
                    $materiasCurso[] = $a['materia_nombre'];
                }
            }
            foreach ($horarioPorDia as &$filas) {
                usort($filas, fn($x, $y) => strcmp($x['horaInicio'], $y['horaInicio']));
            }
            unset($filas);
            sort($materiasCurso, SORT_STRING | SORT_FLAG_CASE);
        }

        // Mensajes reales
        $conversaciones = Mensaje::getAllConversations($alumnoId);
        $msgsData = [];
        foreach ($conversaciones as $conv) {
            $otro = $conv['otroParticipante'];
            $mensajes = Mensaje::getMensajesByConversacionId($conv['id']);
            $msgsData[] = [
                'id' => (int) $conv['id'],
                'nombre' => $otro ? ($otro['nombre'] . ' ' . $otro['apellido']) : ($conv['titulo'] ?? 'Conversación'),
                'rol' => $otro ? ucfirst(str_replace('_', ' ', $otro['rol'])) : '',
                'preview' => $conv['ultimo_mensaje'] ?? '(sin mensajes)',
                'hora' => $conv['ultimo_mensaje_fecha'] ? date('H:i', strtotime($conv['ultimo_mensaje_fecha'])) : '',
                'conversation' => array_map(fn($m) => [
                    'dir' => (int) $m['remitente_id'] === $alumnoId ? 'enviado' : 'recibido',
                    'text' => $m['contenido'],
                    'time' => date('H:i', strtotime($m['created_at'])),
                ], $mensajes),
            ];
        }

        return [
            'usuario' => $usuario,
            'curso' => $curso,
            'matricula' => $matricula,
            'faltasTotales' => $faltasTotales,
            'porcentajeAsistencia' => $resumenAlumno['porcentaje_asistencia'] ?? null,
            'presentes' => $resumenAlumno['presentes'] ?? 0,
            'ausentes' => $resumenAlumno['ausentes'] ?? 0,
            'retirosDetalle' => RetiroAnticipado::porAlumno($alumnoId, 20),
            'llegadasTarde' => $resumenAlumno['llegadas_tarde'] ?? 0,
            'justificados' => $resumenAlumno['justificados'] ?? 0,
            'retiros' => $resumenAlumno['retiros_anticipados'] ?? 0,
            'diasTotal' => $resumenAlumno['dias_total'] ?? 0,
            'maximoFaltas' => (float) ConfiguracionSistema::getValor('maximo_faltas', 28),
            'historialReciente' => $historialReciente,
            'calendario' => $calendario,
            'avisos' => $avisos,
            'notificaciones' => $notificaciones,
            'companeros' => $companeros,
            'tutor' => $tutor,
            'tutores' => $tutores,
            'solicitudesTutor' => $solicitudesTutor,
            'horarioPorDia' => $horarioPorDia,
            'materiasCurso' => $materiasCurso,
            'msgs' => $msgsData,
            'fechaHoyLarga' => format_date_long_argentina(),
        ];
    }

    /**
     * Solicitudes de vinculación de Padre/Tutor iniciadas para este alumno
     * (más recientes primero), con estado y motivo de rechazo.
     */
    private static function solicitudesVinculacion(PDO $db, int $alumnoId): array {
        $stmt = $db->prepare("SELECT sa.id, sa.estado, sa.motivo_rechazo, sa.created_at, sa.fecha_revision, sa.datos_extra,
                                     u.nombre, u.apellido, u.email
                              FROM solicitudes_acceso sa
                              JOIN usuarios u ON u.id = sa.usuario_id
                              WHERE sa.tipo = 'vinculacion_padre'
                                AND CAST(JSON_UNQUOTE(JSON_EXTRACT(sa.datos_extra, '$.alumno_id')) AS UNSIGNED) = ?
                              ORDER BY sa.created_at DESC, sa.id DESC");
        $stmt->execute([$alumnoId]);
        $filas = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $extra = json_decode((string) $r['datos_extra'], true) ?: [];
            $filas[] = [
                'id' => (int) $r['id'],
                'nombre' => trim($r['nombre'] . ' ' . $r['apellido']),
                'email' => $r['email'],
                'relacion' => $extra['relacion'] ?? 'tutor',
                'estado' => $r['estado'],
                'motivo_rechazo' => $r['motivo_rechazo'],
                'fecha' => $r['created_at'],
            ];
        }
        return $filas;
    }

    /**
     * "Asignar Padre/Tutor" (reglas_del_sistema.md §4, hallazgo H5). El alumno
     * activo carga los datos del adulto y se genera una solicitud de
     * vinculación para el Directivo:
     *  - Si ya existe un usuario padre_tutor con ese email o DNI se reutiliza
     *    (un tutor puede tener varios hijos). Si existe con otro rol, se rechaza.
     *  - Si no existe, se crea pendiente, con primer_acceso = 1 y una
     *    contraseña aleatoria inutilizable: la crea él mismo en "Primer
     *    acceso" con el código que entrega el Directivo al aprobar.
     *  - No se duplica la misma dupla tutor–alumno pendiente o aprobada.
     */
    public static function solicitarVinculacionAjax(): void {
        require_role('alumno');
        header('Content-Type: application/json');
        $alumnoId = (int) $_SESSION['usuario_id'];

        if (!verify_csrf_token((string) input('csrf_token', ''))) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'Token de seguridad inválido. Recargá la página e intentá de nuevo.']);
            return;
        }

        $db = Database::getConnection();
        $alumno = Usuario::getById($alumnoId);
        if (!$alumno || $alumno['rol'] !== 'alumno' || $alumno['estado'] !== 'activo') {
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'Tu cuenta tiene que estar activa para vincular a un Padre/Tutor.']);
            return;
        }

        $nombre   = trim((string) input('nombre', ''));
        $apellido = trim((string) input('apellido', ''));
        $dni      = preg_replace('/[\s.]/', '', (string) input('dni', ''));
        $email    = strtolower(trim((string) input('email', '')));
        $telefono = trim((string) input('telefono', ''));
        $relacion = (string) input('relacion', '');

        $errores = [];
        if ($nombre === '' || mb_strlen($nombre) > 100) $errores[] = 'Ingresá el nombre del Padre/Tutor.';
        if ($apellido === '' || mb_strlen($apellido) > 100) $errores[] = 'Ingresá el apellido del Padre/Tutor.';
        if (!preg_match('/^\d{7,8}$/', $dni)) $errores[] = 'El DNI tiene que tener 7 u 8 números, sin puntos.';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 150) $errores[] = 'El correo electrónico no es válido.';
        if ($telefono === '' || !preg_match('/^[0-9+()\-\s]{6,30}$/', $telefono)) $errores[] = 'Ingresá un teléfono válido.';
        if (!in_array($relacion, ['padre', 'madre', 'tutor'], true)) $errores[] = 'Elegí la relación: padre, madre o tutor.';
        if ($email === strtolower((string) $alumno['email'])) $errores[] = 'El correo del Padre/Tutor no puede ser el tuyo.';
        if ($errores) {
            http_response_code(422);
            echo json_encode(['ok' => false, 'error' => implode(' ', $errores)]);
            return;
        }

        // ¿Existe ya alguien con ese email o ese DNI?
        $stmt = $db->prepare("SELECT * FROM usuarios WHERE email = ? OR dni = ?");
        $stmt->execute([$email, $dni]);
        $coincidencias = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $tutorExistente = null;
        if (count($coincidencias) > 1) {
            http_response_code(409);
            echo json_encode(['ok' => false, 'error' => 'El correo y el DNI corresponden a personas distintas ya registradas. Revisá los datos o consultá en Dirección.']);
            return;
        }
        if (count($coincidencias) === 1) {
            $tutorExistente = $coincidencias[0];
            if ($tutorExistente['rol'] !== 'padre_tutor') {
                http_response_code(409);
                echo json_encode(['ok' => false, 'error' => 'Ese correo o DNI ya pertenece a otra cuenta del sistema que no es de Padre/Tutor. Consultá en Dirección.']);
                return;
            }
            $dniGuardado = preg_replace('/\D/', '', (string) $tutorExistente['dni']);
            if (strtolower($tutorExistente['email']) !== $email || ($dniGuardado !== '' && $dniGuardado !== $dni)) {
                http_response_code(409);
                echo json_encode(['ok' => false, 'error' => 'Ya hay un Padre/Tutor registrado con ese correo o DNI, pero el otro dato no coincide. Revisá los datos.']);
                return;
            }
            if ($tutorExistente['estado'] === 'inactivo') {
                http_response_code(409);
                echo json_encode(['ok' => false, 'error' => 'La cuenta de ese Padre/Tutor está dada de baja. Consultá en Dirección.']);
                return;
            }
        }

        if ($tutorExistente) {
            $stmtV = $db->prepare("SELECT estado FROM vinculaciones WHERE padre_tutor_id = ? AND alumno_id = ?");
            $stmtV->execute([$tutorExistente['id'], $alumnoId]);
            $estadoVinc = $stmtV->fetchColumn();
            if ($estadoVinc === 'pendiente' || $estadoVinc === 'aprobado') {
                http_response_code(409);
                echo json_encode(['ok' => false, 'error' => $estadoVinc === 'aprobado'
                    ? 'Ese Padre/Tutor ya está vinculado con vos.'
                    : 'Ya hay una solicitud pendiente para ese Padre/Tutor.']);
                return;
            }
        }

        $db->beginTransaction();
        try {
            if ($tutorExistente) {
                $tutorId = (int) $tutorExistente['id'];
                // Un tutor que había quedado rechazado vuelve a pendiente
                // mientras se revisa esta nueva solicitud.
                $db->prepare("UPDATE usuarios SET estado = 'pendiente' WHERE id = ? AND estado = 'rechazado'")->execute([$tutorId]);
                // Cuentas viejas sin DNI: se completa con el dato cargado.
                $db->prepare("UPDATE usuarios SET dni = ? WHERE id = ? AND (dni IS NULL OR dni = '')")->execute([$dni, $tutorId]);
            } else {
                $db->prepare("INSERT INTO usuarios (nombre, apellido, dni, email, telefono, password_hash, rol, estado, primer_acceso)
                              VALUES (?, ?, ?, ?, ?, ?, 'padre_tutor', 'pendiente', 1)")
                   ->execute([$nombre, $apellido, $dni, $email, $telefono, password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT)]);
                $tutorId = (int) $db->lastInsertId();
            }

            // vinculaciones tiene índice único (padre_tutor_id, alumno_id):
            // si quedó una rechazada, se reabre en lugar de insertar otra.
            $db->prepare("INSERT INTO vinculaciones (padre_tutor_id, alumno_id, relacion, estado)
                          VALUES (?, ?, ?, 'pendiente')
                          ON DUPLICATE KEY UPDATE relacion = VALUES(relacion), estado = 'pendiente', aprobado_por = NULL, fecha_aprobacion = NULL")
               ->execute([$tutorId, $alumnoId, $relacion]);

            $datosExtra = [
                'alumno_id' => $alumnoId,
                'relacion' => $relacion,
                'nombre' => $nombre,
                'apellido' => $apellido,
                'dni' => $dni,
                'email' => $email,
                'telefono' => $telefono,
                'tutor_existente' => (bool) $tutorExistente,
            ];
            $db->prepare("INSERT INTO solicitudes_acceso (usuario_id, tipo, estado, datos_extra) VALUES (?, 'vinculacion_padre', 'pendiente', ?)")
               ->execute([$tutorId, json_encode($datosExtra, JSON_UNESCAPED_UNICODE)]);
            $solicitudId = (int) $db->lastInsertId();

            $db->commit();
        } catch (Exception $e) {
            $db->rollBack();
            http_response_code(500);
            echo json_encode(['ok' => false, 'error' => 'No se pudo registrar la solicitud. Intentá de nuevo.']);
            return;
        }

        require_once __DIR__ . '/../models/LogActividad.php';
        try {
            LogActividad::registrar($alumnoId, 'SOLICITAR_VINCULACION', "Solicitó vincular a $apellido, $nombre ($relacion)", 'solicitudes_acceso', $solicitudId, null,
                ['tutor_id' => $tutorId, 'relacion' => $relacion, 'tutor_existente' => (bool) $tutorExistente]);
        } catch (Exception $e) { /* best effort */ }

        echo json_encode([
            'ok' => true,
            'solicitud' => [
                'id' => $solicitudId,
                'nombre' => "$nombre $apellido",
                'email' => $email,
                'relacion' => $relacion,
                'estado' => 'pendiente',
                'motivo_rechazo' => null,
                'fecha' => date('Y-m-d H:i:s'),
            ],
        ]);
    }

    public static function enviarMensajeAjax(): void {
        require_role('alumno');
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

        Mensaje::enviarMensaje($conversacionId, $userId, $contenido);
        require_once __DIR__ . '/../models/LogActividad.php';
        LogActividad::registrar($userId, 'ENVIAR_MENSAJE', "Envió un mensaje en la conversación #$conversacionId", 'mensajes', $conversacionId, null, null);

        echo json_encode(['ok' => true, 'conversacionId' => $conversacionId, 'hora' => date('H:i')]);
    }
}
