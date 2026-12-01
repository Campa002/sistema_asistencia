<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../models/Asistencia.php';
require_once __DIR__ . '/../models/Curso.php';
require_once __DIR__ . '/../models/Usuario.php';
require_once __DIR__ . '/../models/Materia.php';
require_once __DIR__ . '/../models/LogActividad.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';

class AdminAsistenciasController {
    public static function index() {
        require_role('admin');
        
        $filters = [
            'curso_id' => input('curso_id', ''),
            'turno' => input('turno', ''),
            'preceptor_id' => input('preceptor_id', ''),
            'fecha_desde' => input('fecha_desde', ''),
            'fecha_hasta' => input('fecha_hasta', ''),
            'estado' => input('estado', '')
        ];

        $page_num = intval(input('page_num', 1));
        $per_page = input('per_page', 10);
        if ($per_page !== 'all') {
            $per_page = intval($per_page);
            if (!in_array($per_page, [10, 25, 50])) {
                $per_page = 10;
            }
        }

        $result = Asistencia::getAll($filters, $page_num, $per_page);
        $registros = $result['registros'];
        $pagination = [
            'total' => $result['total'],
            'page_num' => $result['page_num'],
            'per_page' => $result['per_page'],
            'total_pages' => $result['total_pages']
        ];

        $cursos = Curso::getAll([]); // all courses
        $preceptores = self::getPreceptores();
        $materias = self::getMaterias();
        
        // Build editDataMap only with VISIBLE (paginated) registros first
        $editDataMap = [];
        foreach ($registros as $registro) {
            $registroId = (int)$registro['id'];
            $editDataMap[(string)$registroId] = Asistencia::getEditDataByRegistroId($registroId);
        }
        
        $registroSeleccionado = null;
        $detallesSeleccionados = [];
        $auditoriaSeleccionada = [];

        if (isset($_GET['registro_id'])) {
            $registroSeleccionado = Asistencia::getById(intval($_GET['registro_id']));
            if ($registroSeleccionado) {
                $detallesSeleccionados = Asistencia::getDetallesByRegistroId($registroSeleccionado['id']);
                // Datos del retiro anticipado (motivo, adulto que retira) por detalle.
                require_once __DIR__ . '/../models/RetiroAnticipado.php';
                $retiros = RetiroAnticipado::porDetalles(array_column($detallesSeleccionados, 'id'));
                foreach ($detallesSeleccionados as &$det) {
                    $det['retiro'] = $retiros[(int) $det['id']] ?? null;
                }
                unset($det);
                $auditoriaSeleccionada = Asistencia::getAuditoriaByRegistroId($registroSeleccionado['id']);
                $key = (string) $registroSeleccionado['id'];
                if (!isset($editDataMap[$key])) {
                    $editDataMap[$key] = Asistencia::getEditDataByRegistroId((int) $registroSeleccionado['id']);
                }
            }
        }

        return [
            'registros' => $registros,
            'cursos' => $cursos,
            'preceptores' => $preceptores,
            'materias' => $materias,
            'filters' => $filters,
            'editDataMap' => $editDataMap,
            'registroSeleccionado' => $registroSeleccionado,
            'detallesSeleccionados' => $detallesSeleccionados,
            'auditoriaSeleccionada' => $auditoriaSeleccionada,
            'pagination' => $pagination,
            'justificacionesMesCerrado' => Asistencia::justificacionesPendientesMesCerrado(),
        ];
    }

    public static function handlePost() {
        require_role('admin');
        $action = input('action', '');
        $adminId = $_SESSION['usuario_id'];
        
        // Build redirect query
        $queryParams = [];
        foreach (['curso_id', 'turno', 'preceptor_id', 'fecha_desde', 'fecha_hasta', 'estado', 'page_num', 'per_page'] as $key) {
            if (isset($_GET[$key]) && $_GET[$key] !== '') {
                $queryParams[$key] = $_GET[$key];
            }
        }
        $queryString = !empty($queryParams) ? '&' . http_build_query($queryParams) : '';

        if (!verify_csrf_token(input('csrf_token', ''))) {
            flash('errors', ['Token de seguridad inválido. Recargue la página e intente nuevamente.']);
            redirect('index.php?page=admin/asistencias' . $queryString);
            return;
        }

        switch ($action) {
            case 'editar_asistencia':
                $registroId = intval(input('registro_id', 0));
                $data = [
                    'curso_id' => intval(input('curso_id', 0)),
                    'materia_id' => intval(input('materia_id', 0)),
                    'preceptor_id' => intval(input('preceptor_id', 0)),
                    'fecha' => input('fecha', ''),
                    'bloque_horario' => input('bloque_horario', ''),
                    'observaciones' => input('observaciones', ''),
                    'alumnos' => $_POST['alumnos'] ?? []
                ];
                $observaciones = input('observaciones_auditoria', '');
                
                if (Asistencia::updateRegistro($registroId, $data, $adminId, $observaciones)) {
                    // auditoria_asistencias ya guarda el detalle campo por
                    // campo (Asistencia::registrarAuditoria); acá solo se dej
                    // a un puntero liviano para que aparezca en Actividad
                    // Reciente, sin duplicar datos de alumnos.
                    LogActividad::registrar(
                        $adminId,
                        'EDITAR_ASISTENCIA',
                        "Editó el registro de asistencia #$registroId (curso {$data['curso_id']}, fecha {$data['fecha']})",
                        'registros_asistencia',
                        $registroId,
                        null,
                        null
                    );
                    flash('success', 'Asistencia actualizada correctamente');
                } else {
                    flash('error', 'Error al actualizar la asistencia');
                }
                redirect('index.php?page=admin/asistencias&registro_id=' . $registroId . $queryString);
                break;

            case 'anular_asistencia':
                $registroId = intval(input('registro_id', 0));
                $observaciones = input('observaciones', '');

                if (Asistencia::anularRegistro($registroId, $adminId, $observaciones)) {
                    LogActividad::registrar(
                        $adminId,
                        'ANULAR_ASISTENCIA',
                        "Anuló el registro de asistencia #$registroId",
                        'registros_asistencia',
                        $registroId,
                        null,
                        null
                    );
                    flash('success', 'Asistencia anulada correctamente');
                } else {
                    flash('error', 'Error al anular la asistencia');
                }
                redirect('index.php?page=admin/asistencias' . $queryString);
                break;

            case 'aprobar_justificacion':
            case 'rechazar_justificacion':
                self::resolverJustificacion($action === 'aprobar_justificacion', (int) $adminId);
                redirect('index.php?page=admin/asistencias' . $queryString . '#justificaciones-mes-cerrado');
                break;
        }
    }

    /**
     * Aprueba o rechaza una justificación pendiente de un mes que el
     * Preceptor ya no puede editar. Al aprobar, la ausencia pasa a
     * 'justificado' como corrección de Admin (queda en la auditoría y el
     * registro pasa a 'modificada').
     */
    private static function resolverJustificacion(bool $aprobar, int $adminId): void {
        $justificacionId = (int) input('justificacion_id', 0);
        $comentario = trim((string) input('comentario', ''));
        $db = Database::getConnection();
        $stmt = $db->prepare("SELECT j.id, j.estado, da.alumno_id, da.estado AS detalle_estado, reg.id AS registro_id, reg.fecha
                              FROM justificaciones j
                              JOIN detalles_asistencia da ON da.id = j.detalle_id
                              JOIN registros_asistencia reg ON reg.id = da.registro_id
                              WHERE j.id = ?");
        $stmt->execute([$justificacionId]);
        $just = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$just || $just['estado'] !== 'pendiente') {
            flash('error', 'La justificación no existe o ya fue revisada.');
            return;
        }

        if ($aprobar && $just['detalle_estado'] === 'ausente') {
            $ok = Asistencia::updateRegistro((int) $just['registro_id'],
                ['alumnos' => [(int) $just['alumno_id'] => 'justificado']],
                $adminId, "Justificación #$justificacionId aprobada por Administración (mes cerrado)");
            if (!$ok) {
                flash('error', 'No se pudo marcar la ausencia como justificada.');
                return;
            }
        }
        $db->prepare("UPDATE justificaciones SET estado = ?, revisado_por = ?, fecha_revision = NOW(), comentario_revisor = ? WHERE id = ? AND estado = 'pendiente'")
           ->execute([$aprobar ? 'aprobada' : 'rechazada', $adminId, $comentario ?: null, $justificacionId]);
        LogActividad::registrar($adminId, $aprobar ? 'APROBAR_JUSTIFICACION' : 'RECHAZAR_JUSTIFICACION',
            ($aprobar ? 'Aprobó' : 'Rechazó') . " la justificación #$justificacionId (ausencia del {$just['fecha']}, mes cerrado)",
            'justificaciones', $justificacionId, ['estado' => 'pendiente'], ['estado' => $aprobar ? 'aprobada' : 'rechazada']);
        flash('success', $aprobar ? 'Justificación aprobada: la ausencia quedó justificada.' : 'Justificación rechazada.');
    }

    private static function getPreceptores() {
        $db = Database::getConnection();
        $stmt = $db->prepare("SELECT id, nombre, apellido FROM usuarios WHERE rol = 'preceptor' ORDER BY apellido, nombre");
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    private static function getMaterias() {
        $db = Database::getConnection();
        $stmt = $db->prepare("SELECT id, nombre FROM materias ORDER BY nombre");
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
