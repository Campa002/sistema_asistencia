<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../models/Usuario.php';
require_once __DIR__ . '/../models/RetiroAnticipado.php';
require_once __DIR__ . '/../models/Curso.php';
require_once __DIR__ . '/../models/Reporte.php';
require_once __DIR__ . '/../models/Comunicado.php';
require_once __DIR__ . '/../models/ConfiguracionSistema.php';
require_once __DIR__ . '/../models/NotificacionFaltas.php';
require_once __DIR__ . '/../models/DetalleDia.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';

/**
 * Datos reales para el portal (SPA) de Estudiante. El sistema no maneja
 * notas: en el Panel, en lugar de calificaciones, se muestran las faltas
 * del alumno por materia en el ciclo lectivo.
 */
class AlumnoController {

    public static function portalData(int $alumnoId): array {
        $db = Database::getConnection();
        $usuario = Usuario::getById($alumnoId);
        require_once __DIR__ . '/../models/Matricula.php';
        $cicloActual = Matricula::cicloLectivoActual();

        $stmtC = $db->prepare("SELECT ac.curso_id, ac.estado AS matricula_estado
                                FROM alumno_cursos ac WHERE ac.alumno_id = ? AND ac.ciclo_lectivo = ?");
        $stmtC->execute([$alumnoId, $cicloActual]);
        $matricula = $stmtC->fetch(PDO::FETCH_ASSOC);
        $curso = $matricula ? Curso::getById($matricula['curso_id']) : null;

        $faltasTotales = Reporte::getFaltasTotalAlumno($alumnoId);
        // Días con clase, faltas y porcentaje del ciclo lectivo vigente
        // (misma fuente que el tutor, el preceptor y Reportes).
        $asistencia = Reporte::asistenciaAlumno($alumnoId, $cicloActual);

        // Calendario: color de cada día con tomas del alumno (prioridad
        // ausente > tarde > justificado > presente, solo para el color) y
        // "sin toma" en los días con clase en que no figura. El detalle de
        // cada día (clase por clase) lo da DetalleDia, igual que los
        // registros recientes.
        $stmtH = $db->prepare("SELECT reg.fecha, det.estado
                                FROM detalles_asistencia det
                                JOIN registros_asistencia reg ON reg.id = det.registro_id
                                WHERE det.alumno_id = ? AND reg.estado != 'anulada'");
        $stmtH->execute([$alumnoId]);
        $estadosPorDia = [];
        foreach ($stmtH->fetchAll(PDO::FETCH_ASSOC) as $r) $estadosPorDia[$r['fecha']][] = $r['estado'];
        $calendario = [];
        foreach (DetalleDia::fechasConClase($alumnoId) as $fecha) $calendario[$fecha] = 'sin-toma';
        foreach ($estadosPorDia as $fecha => $estados) {
            if (array_intersect(['ausente', 'ausente_con_presente'], $estados)) $calendario[$fecha] = 'ausente';
            elseif (array_intersect(['llegada_tarde', 'retirado_anticipado'], $estados)) $calendario[$fecha] = 'tarde';
            elseif (in_array('justificado', $estados, true)) $calendario[$fecha] = 'justificado';
            else $calendario[$fecha] = 'presente';
        }

        // Bloques sin toma del ciclo (turno principal o contraturno con
        // clases pero sin asistencia tomada).
        $bloquesSinToma = Reporte::bloquesSinTomaAlumno($alumnoId, "$cicloActual-01-01", "$cicloActual-12-31");

        // Registros recientes: los últimos 10 días con clase, clase por clase.
        $historialReciente = DetalleDia::recientesDelAlumno($alumnoId, 10);

        // Avisos / Notificaciones (dirigidos a alumno o a todos)
        $avisos = Comunicado::vigentesPara('alumno');

        require_once __DIR__ . '/../models/Notificacion.php';
        $notificaciones = Notificacion::visiblesPara($alumnoId, 'alumno', null, 30);
        $notifNoLeidas = Notificacion::contarNoLeidas($alumnoId, 'alumno');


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

        // Horario semanal del curso del alumno (sección Horarios). El curso
        // sale siempre de su propia matrícula activa del ciclo vigente: la
        // vista no recibe ningún curso por parámetro, así que un alumno no
        // puede ver el horario de otro curso.
        $horario = null;
        $clasesHoy = [];
        $hoyNumero = (int) date('N');
        if ($curso && ($matricula['matricula_estado'] ?? '') === 'activo') {
            $horario = Curso::horarioSemanal((int) $curso['id']);
            $clasesHoy = $horario['por_dia'][$hoyNumero] ?? [];
        }

        return [
            'usuario' => $usuario,
            'curso' => $curso,
            'matricula' => $matricula,
            'faltasTotales' => $faltasTotales,
            'porcentajeAsistencia' => $asistencia['porcentaje'],
            'presentes' => $asistencia['presentes'],
            'ausentes' => $asistencia['ausentes'],
            'retirosDetalle' => RetiroAnticipado::porAlumno($alumnoId, 20),
            'llegadasTarde' => $asistencia['llegadas_tarde'],
            'justificados' => $asistencia['justificados'],
            'retiros' => $asistencia['retiros'],
            'diasConClase' => $asistencia['dias_con_clase'],
            'maximoFaltas' => (float) ConfiguracionSistema::getValor('maximo_faltas', 28),
            'advertenciaFaltas' => NotificacionFaltas::advertencia($faltasTotales),
            'historialReciente' => $historialReciente,
            'faltasPorMateria' => Reporte::faltasPorMateriaAlumno($alumnoId, "$cicloActual-01-01", "$cicloActual-12-31"),
            'bloquesSinToma' => count($bloquesSinToma),
            'calendario' => $calendario,
            'avisos' => $avisos,
            'notificaciones' => $notificaciones,
            'notifNoLeidas' => $notifNoLeidas,
            'tutor' => $tutor,
            'tutores' => $tutores,
            'solicitudesTutor' => $solicitudesTutor,
            'horario' => $horario,
            'clasesHoy' => $clasesHoy,
            'hoyNumero' => $hoyNumero,
            'fechaHoyLarga' => format_date_long_argentina(),
        ];
    }

    /**
     * GET alumno/detalle_dia_ajax?fecha=AAAA-MM-DD: detalle del día clase por
     * clase (calendario del historial). Siempre del alumno logueado: no
     * recibe ningún id, así que no se puede pedir el día de otro alumno.
     */
    public static function detalleDiaAjax(): void {
        require_role('alumno');
        header('Content-Type: application/json');
        $fecha = (string) ($_GET['fecha'] ?? '');
        if (!DetalleDia::fechaValida($fecha)) {
            http_response_code(422);
            echo json_encode(['ok' => false, 'error' => 'Fecha inválida: usá el formato AAAA-MM-DD.']);
            return;
        }
        echo json_encode(['ok' => true, 'dia' => DetalleDia::delAlumno((int) $_SESSION['usuario_id'], $fecha)]);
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
}
