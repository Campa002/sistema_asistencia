<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/Curso.php';
require_once __DIR__ . '/NotificacionFaltas.php';
require_once __DIR__ . '/CalculadoraFaltas.php';

class Asistencia {
    // Horarios institucionales de cada bloque, tal como figuran en los
    // Excel oficiales (Horarios ciclo básico / ciclo superior). Uso
    // exclusivo de presentación (getBloqueHorarioInfo/getHorarioMostrable):
    // no interviene en calcularResumenDiario/CalculadoraFaltas ni en
    // ninguna otra función de cálculo de faltas.
    private static $bloques_horarios = [
        'mañana' => [
            'primera_hora' => ['inicio' => '07:35', 'fin' => '09:35', 'display' => '1ra Hora'],
            'segunda_hora' => ['inicio' => '09:55', 'fin' => '11:55', 'display' => '2da Hora'],
        ],
        'tarde' => [
            'primera_hora' => ['inicio' => '12:55', 'fin' => '14:55', 'display' => '1ra Hora'],
            'segunda_hora' => ['inicio' => '15:15', 'fin' => '17:15', 'display' => '2da Hora'],
        ],
        'vespertino' => [
            'primera_hora' => ['inicio' => '17:35', 'fin' => '19:35', 'display' => '1ra Hora'],
            'segunda_hora' => ['inicio' => '19:45', 'fin' => '21:45', 'display' => '2da Hora'],
        ],
    ];

    private static function getArgentinaToday(): DateTimeImmutable {
        return new DateTimeImmutable('now', new DateTimeZone('America/Argentina/Buenos_Aires'));
    }

    public static function normalizeTurno(?string $turno): string {
        return match ($turno) {
            'noche' => 'vespertino',
            default => $turno ?: 'mañana',
        };
    }

    private static function normalizeRegistroEstado(?string $estado): string {
        return match ($estado) {
            'abierto' => 'abierta',
            'cerrado', 'cerrada' => 'abierta',
            'modificado' => 'modificada',
            'anulado' => 'anulada',
            default => $estado ?: 'abierta',
        };
    }

    private static function normalizeDetalleEstado(?string $estado): string {
        return match ($estado) {
            'tarde' => 'llegada_tarde',
            'retiro_anticipado' => 'retirado_anticipado',
            default => $estado ?: 'ausente',
        };
    }

    /**
     * ¿El Preceptor puede editar un registro de esta fecha? Sí, de cualquier
     * día hasta hoy (huso Argentina): no hay cierre mensual y ningún mes
     * queda bloqueado. Único lugar donde se decide: lo usan la toma, la
     * edición del historial, los retiros y las justificaciones.
     */
    public static function editablePorPreceptor(string $fecha, ?DateTimeImmutable $today = null): bool {
        $today = $today ?: self::getArgentinaToday();
        return CalculadoraFaltas::fechaEditablePorPreceptor($fecha, $today->format('Y-m-d'));
    }

    /**
     * ¿El Preceptor puede editar este registro? Si no está anulado y su
     * fecha es editable (editablePorPreceptor). Un registro 'modificada'
     * también se edita.
     */
    public static function registroEditablePorPreceptor(array $registro, ?DateTimeImmutable $today = null): bool {
        return self::resolveEstadoRegistro($registro) !== 'anulada'
            && self::editablePorPreceptor($registro['fecha'], $today);
    }

    /**
     * ¿La ausencia de esta fecha está dentro del plazo para justificarla
     * (mes actual o anterior)? Fuera de ese plazo el Padre/Tutor ya no la
     * justifica desde el sistema, y las justificaciones pendientes se
     * muestran al Preceptor como "fuera de término".
     */
    public static function dentroDelPlazoDeJustificacion(string $fecha, ?DateTimeImmutable $today = null): bool {
        $today = $today ?: self::getArgentinaToday();
        $f = new DateTimeImmutable(substr($fecha, 0, 10), new DateTimeZone('America/Argentina/Buenos_Aires'));
        return CalculadoraFaltas::dentroDelPlazoDeJustificacion(
            (int) $f->format('Y'), (int) $f->format('n'),
            (int) $today->format('Y'), (int) $today->format('n')
        );
    }

    /**
     * Estado a mostrar: 'anulada' y 'modificada' se respetan; el resto es
     * 'abierta' (ya no hay registros cerrados).
     */
    public static function resolveEstadoRegistro(array $registro, ?DateTimeImmutable $today = null): string {
        $estadoBase = self::normalizeRegistroEstado($registro['estado'] ?? null);
        return ($estadoBase === 'anulada' || $estadoBase === 'modificada') ? $estadoBase : 'abierta';
    }

    private static function decorateRegistro(array $registro, ?DateTimeImmutable $today = null): array {
        $registro['turno'] = self::normalizeTurno($registro['turno'] ?? null);
        $registro['curso_turno'] = self::normalizeTurno($registro['curso_turno'] ?? $registro['turno']);
        $registro['estado_db'] = self::normalizeRegistroEstado($registro['estado'] ?? null);
        $registro['estado_calculado'] = self::resolveEstadoRegistro($registro, $today);
        $registro['editable_normal'] = $registro['estado_calculado'] !== 'anulada'
            && self::editablePorPreceptor($registro['fecha'], $today);
        $registro['editable_admin'] = $registro['estado_calculado'] !== 'anulada';
        return $registro;
    }

    private static function getByIdRaw(int $id): ?array {
        $db = Database::getConnection();
        $sql = "SELECT ra.*, 
                       c.anio, c.division, c.turno as curso_turno, c.aula,
                       m.nombre as materia_nombre, 
                       u.nombre as preceptor_nombre, u.apellido as preceptor_apellido
                FROM registros_asistencia ra
                JOIN cursos c ON ra.curso_id = c.id
                JOIN materias m ON ra.materia_id = m.id
                JOIN usuarios u ON ra.preceptor_id = u.id
                WHERE ra.id = ? LIMIT 1";
        $stmt = $db->prepare($sql);
        $stmt->execute([$id]);
        $registro = $stmt->fetch(PDO::FETCH_ASSOC);
        return $registro ?: null;
    }

    public static function getAll($filters = [], $page_num = 1, $per_page = 10) {
        $db = Database::getConnection();
        $sql = "SELECT ra.*, 
                       c.anio, c.division, c.turno as curso_turno, 
                       m.nombre as materia_nombre, 
                       u.nombre as preceptor_nombre, u.apellido as preceptor_apellido
                FROM registros_asistencia ra
                JOIN cursos c ON ra.curso_id = c.id
                JOIN materias m ON ra.materia_id = m.id
                JOIN usuarios u ON ra.preceptor_id = u.id
                WHERE 1=1";
        $params = [];

        if (!empty($filters['curso_id'])) {
            $sql .= " AND ra.curso_id = ?";
            $params[] = $filters['curso_id'];
        }

        if (!empty($filters['anio'])) {
            $sql .= " AND c.anio = ?";
            $params[] = $filters['anio'];
        }

        if (!empty($filters['division'])) {
            $sql .= " AND c.division = ?";
            $params[] = $filters['division'];
        }

        if (!empty($filters['turno'])) {
            $sql .= " AND ra.turno = ?";
            $params[] = self::normalizeTurno($filters['turno']);
        }

        if (!empty($filters['preceptor_id'])) {
            $sql .= " AND ra.preceptor_id = ?";
            $params[] = $filters['preceptor_id'];
        }

        if (!empty($filters['fecha_desde'])) {
            $sql .= " AND ra.fecha >= ?";
            $params[] = $filters['fecha_desde'];
        }

        if (!empty($filters['fecha_hasta'])) {
            $sql .= " AND ra.fecha <= ?";
            $params[] = $filters['fecha_hasta'];
        }

        if (!empty($filters['ciclo_lectivo'])) {
            $sql .= " AND ra.ciclo_lectivo = ?";
            $params[] = (int) $filters['ciclo_lectivo'];
        }

        // Horario de la clase (bloque "HH:MM" de inicio y fin).
        if (!empty($filters['hora_inicio'])) {
            $sql .= " AND TIME_FORMAT(ra.hora_inicio, '%H:%i') = ?";
            $params[] = $filters['hora_inicio'];
        }

        if (!empty($filters['hora_fin'])) {
            $sql .= " AND TIME_FORMAT(ra.hora_fin, '%H:%i') = ?";
            $params[] = $filters['hora_fin'];
        }

        if (!empty($filters['materia'])) {
            $sql .= " AND m.nombre LIKE ?";
            $params[] = '%' . $filters['materia'] . '%';
        }

        $sql .= " ORDER BY ra.fecha DESC, ra.created_at DESC";
        $today = self::getArgentinaToday();

        // Sin filtro por estado (que se calcula en PHP) se pagina en SQL:
        // con el ciclo lectivo completo no se traen miles de registros para
        // mostrar 20.
        if (empty($filters['estado']) && $per_page !== 'all') {
            $per_page = max(1, (int) $per_page);
            $page_num = max(1, (int) $page_num);
            $stmtT = $db->prepare("SELECT COUNT(*) FROM (" . $sql . ") t");
            $stmtT->execute($params);
            $total = (int) $stmtT->fetchColumn();
            $stmt = $db->prepare($sql . " LIMIT " . $per_page . " OFFSET " . (($page_num - 1) * $per_page));
            $stmt->execute($params);
            return [
                'registros' => array_map(fn($r) => self::decorateRegistro($r, $today), $stmt->fetchAll(PDO::FETCH_ASSOC)),
                'total' => $total,
                'page_num' => $page_num,
                'per_page' => $per_page,
                'total_pages' => (int) ceil($total / $per_page),
            ];
        }

        $stmt = $db->prepare($sql);
        $stmt->execute($params);

        $all_registros = array_map(
            fn($registro) => self::decorateRegistro($registro, $today),
            $stmt->fetchAll(PDO::FETCH_ASSOC)
        );

        if (!empty($filters['estado'])) {
            $estadoFiltro = self::normalizeRegistroEstado($filters['estado']);
            $all_registros = array_values(array_filter(
                $all_registros,
                fn($registro) => $registro['estado_calculado'] === $estadoFiltro
            ));
        }

        $total = count($all_registros);
        
        if ($per_page === 'all') {
            $registros = $all_registros;
            $final_page_num = 1;
            $total_pages = 1;
        } else {
            $per_page = max(1, (int) $per_page);
            $page_num = max(1, (int) $page_num);
            $offset = ($page_num - 1) * $per_page;
            $registros = array_slice($all_registros, $offset, $per_page);
            $final_page_num = $page_num;
            $total_pages = (int)ceil($total / $per_page);
        }

        return [
            'registros' => $registros,
            'total' => $total,
            'page_num' => $final_page_num,
            'per_page' => $per_page,
            'total_pages' => $total_pages
        ];
    }

    public static function getById($id) {
        $registro = self::getByIdRaw((int) $id);
        return $registro ? self::decorateRegistro($registro) : null;
    }

    /**
     * Cantidad de alumnos por estado en cada registro, en una sola
     * consulta: [registro_id => [estado => cantidad]].
     */
    public static function conteoEstadosPorRegistro(array $registroIds): array {
        $ids = array_values(array_unique(array_map('intval', $registroIds)));
        if (!$ids) return [];
        $db = Database::getConnection();
        $stmt = $db->prepare("SELECT registro_id, estado, COUNT(*) AS n FROM detalles_asistencia
                              WHERE registro_id IN (" . implode(',', array_fill(0, count($ids), '?')) . ")
                              GROUP BY registro_id, estado");
        $stmt->execute($ids);
        $conteos = array_fill_keys($ids, []);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $conteos[(int) $r['registro_id']][self::normalizeDetalleEstado($r['estado'])] = (int) $r['n'];
        }
        return $conteos;
    }

    public static function getDetallesByRegistroId($registroId) {
        $db = Database::getConnection();
        $sql = "SELECT da.*, u.nombre, u.apellido, u.dni
                FROM detalles_asistencia da
                JOIN usuarios u ON da.alumno_id = u.id
                WHERE da.registro_id = ?
                ORDER BY u.apellido, u.nombre";
        $stmt = $db->prepare($sql);
        $stmt->execute([$registroId]);
        $detalles = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($detalles as &$detalle) {
            $detalle['estado'] = self::normalizeDetalleEstado($detalle['estado'] ?? null);
        }
        unset($detalle);

        return $detalles;
    }

    public static function getBloqueHorarioInfo($turno, $bloque) {
        $turno = self::normalizeTurno($turno);
        if (isset(self::$bloques_horarios[$turno][$bloque])) {
            return self::$bloques_horarios[$turno][$bloque];
        }
        return null;
    }

    /**
     * A qué bloque institucional ('primera_hora'/'segunda_hora') del turno
     * pertenece una hora de inicio real de asignaciones_materias. Solo
     * clasificación por horario de INICIO (igual criterio que ya usa
     * getHorarioMostrable para decidir "materia extendida" comparando contra
     * el fin oficial del bloque): una materia que arranca dentro de la
     * primera mitad del turno se registra como 'primera_hora' aunque después
     * se extienda más allá del recreo hacia la segunda.
     */
    public static function inferirBloqueHorario(string $turno, string $horaInicio): string {
        $turno = self::normalizeTurno($turno);
        $segunda = self::$bloques_horarios[$turno]['segunda_hora']['inicio'] ?? null;
        if ($segunda !== null && substr($horaInicio, 0, 5) >= $segunda) {
            return 'segunda_hora';
        }
        return 'primera_hora';
    }

    /**
     * Horario a mostrar para un registro de asistencia puntual: el
     * institucional del bloque (turno+bloque_horario) para una materia
     * normal, o el horario real guardado en el registro cuando se trata de
     * una materia extendida (ocupa más de un bloque, ej. 17:35–20:45).
     *
     * No reemplaza ciegamente hora_inicio/hora_fin: los compara contra el
     * horario oficial de SU PROPIO bloque. Si hora_fin real no supera el fin
     * oficial de ese bloque, es una materia "normal" y se muestra el
     * horario institucional (corrige datos genéricos/semilla que no
     * reflejan el turno real, ej. tarde mostrando horarios de mañana). Si
     * hora_fin real supera el fin oficial del bloque, se conserva el
     * horario real del registro sin recortarlo.
     */
    public static function getHorarioMostrable($turno, $bloque, ?string $horaInicioReg, ?string $horaFinReg): string {
        $oficial = self::getBloqueHorarioInfo($turno, $bloque);

        if (!$oficial) {
            $texto = trim(($horaInicioReg ?? '') . ' - ' . ($horaFinReg ?? ''), " -");
            return $texto !== '' ? $texto : '-';
        }

        if ($horaInicioReg === null || $horaFinReg === null || $horaInicioReg === '' || $horaFinReg === '') {
            return $oficial['inicio'] . ' - ' . $oficial['fin'];
        }

        $finRegistro = substr($horaFinReg, 0, 5);
        if ($finRegistro > $oficial['fin']) {
            // Materia extendida: se respeta el horario real guardado.
            return substr($horaInicioReg, 0, 5) . ' - ' . $finRegistro;
        }

        // Materia normal dentro de su propio bloque: horario institucional.
        return $oficial['inicio'] . ' - ' . $oficial['fin'];
    }

    public static function getEditDataByRegistroId(int $registroId): ?array {
        $registro = self::getById($registroId);
        if (!$registro) {
            return null;
        }

        $detalles = self::getDetallesByRegistroId($registroId);
        $detallesMap = [];
        foreach ($detalles as $detalle) {
            $detallesMap[(int) $detalle['alumno_id']] = $detalle;
        }

        $alumnosCurso = Curso::getAlumnosByCursoId($registro['curso_id'], (int) $registro['ciclo_lectivo']);
        $alumnos = [];

        foreach ($alumnosCurso as $alumno) {
            $detalle = $detallesMap[(int) $alumno['id']] ?? null;
            // Un alumno trasladado o dado de baja solo aparece si ya figura
            // en este registro (historial); no se lo agrega a uno nuevo.
            if ($detalle === null && !Curso::esAlumnoActivo($alumno)) {
                continue;
            }
            $alumnos[] = [
                'id' => (int) $alumno['id'],
                'dni' => $alumno['dni'] ?? null,
                'apellido' => $alumno['apellido'],
                'nombre' => $alumno['nombre'],
                'estado' => self::normalizeDetalleEstado($detalle['estado'] ?? null),
                'detalle_id' => $detalle['id'] ?? null,
                'modificado' => (int) ($detalle['modificado'] ?? 0),
                'hora_llegada' => $detalle['hora_llegada'] ?? null,
                'minutos_tarde' => isset($detalle['minutos_tarde']) ? (int) $detalle['minutos_tarde'] : null,
                'hora_retiro' => $detalle['hora_retiro'] ?? null,
                'fecha_nacimiento' => $alumno['fecha_nacimiento'] ?? null,
            ];
        }

        return [
            'registro' => $registro,
            'alumnos' => $alumnos,
        ];
    }

    public static function getEditDataMap(array $registros): array {
        $map = [];
        foreach ($registros as $registro) {
            $editData = self::getEditDataByRegistroId((int) $registro['id']);
            if ($editData) {
                $map[(string) $registro['id']] = $editData;
            }
        }
        return $map;
    }

    /**
     * Edición de detalles hecha por el PRECEPTOR (toma repetida, edición
     * desde el Historial, retiro anticipado, justificación aprobada).
     *
     * NO cambia registros_asistencia.estado a 'modificada': ese estado
     * marca los registros que corrigió Administración en versiones
     * anteriores (reglas_del_sistema.md §9); el preceptor los edita igual.
     *
     * Sí: actualiza los detalles, marca detalles_asistencia.modificado = 1
     * cuando cambia algo ya cargado, guarda el cambio en
     * historial_cambios_asistencia y en auditoria_asistencias, recalcula el
     * resumen diario y dispara las alertas (después del commit).
     *
     * $cambios: [alumno_id => 'estado'] o
     *           [alumno_id => ['estado' => ..., 'hora_llegada' => 'HH:MM'|null,
     *                          'minutos_tarde' => int|null, 'hora_retiro' => 'HH:MM:SS'|null]]
     * Solo se tocan las columnas presentes en cada array.
     *
     * @return array{ok: bool, cambios: int, detalles: array<int,int>, error?: string}
     *         detalles = [alumno_id => detalle_id] de los alumnos procesados.
     */
    public static function actualizarDetallesPreceptor(int $registroId, array $cambios, int $usuarioId, string $motivo = ''): array {
        $db = Database::getConnection();
        $enTransaccionExterna = $db->inTransaction();
        if (!$enTransaccionExterna) $db->beginTransaction();

        try {
            $registro = self::getByIdRaw($registroId);
            if (!$registro || self::normalizeRegistroEstado($registro['estado']) === 'anulada') {
                if (!$enTransaccionExterna) $db->rollBack();
                return ['ok' => false, 'cambios' => 0, 'detalles' => [], 'error' => 'El registro no existe o está anulado.'];
            }

            $actuales = [];
            foreach (self::getDetallesByRegistroId($registroId) as $d) {
                $actuales[(int) $d['alumno_id']] = $d;
            }

            $ip = $_SERVER['REMOTE_ADDR'] ?? null;
            $stmtHist = $db->prepare("INSERT INTO historial_cambios_asistencia
                (detalle_id, registro_id, alumno_id, estado_anterior, estado_nuevo, modificado_por, motivo, ip_address)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)");

            $totalCambios = 0;
            $detalleIds = [];
            $afectados = [];
            foreach ($cambios as $alumnoId => $cambio) {
                $alumnoId = (int) $alumnoId;
                if (!is_array($cambio)) $cambio = ['estado' => $cambio];
                $estadoNuevo = self::normalizeDetalleEstado($cambio['estado'] ?? null);
                $extras = array_intersect_key($cambio, array_flip(['hora_llegada', 'minutos_tarde', 'hora_retiro']));

                if (!isset($actuales[$alumnoId])) {
                    $cols = ['registro_id', 'alumno_id', 'estado', 'modificado'];
                    $vals = [$registroId, $alumnoId, $estadoNuevo, 1];
                    foreach ($extras as $col => $val) { $cols[] = $col; $vals[] = $val; }
                    $db->prepare("INSERT INTO detalles_asistencia (" . implode(', ', $cols) . ") VALUES (" . implode(', ', array_fill(0, count($cols), '?')) . ")")
                       ->execute($vals);
                    $detalleId = (int) $db->lastInsertId();
                    $stmtHist->execute([$detalleId, $registroId, $alumnoId, null, $estadoNuevo, $usuarioId, $motivo ?: null, $ip]);
                    self::registrarAuditoria($registroId, $alumnoId, $usuarioId, 'editar_preceptor', 'estado', null, $estadoNuevo, $motivo);
                    $detalleIds[$alumnoId] = $detalleId;
                    $afectados[] = $alumnoId;
                    $totalCambios++;
                    continue;
                }

                $actual = $actuales[$alumnoId];
                $detalleId = (int) $actual['id'];
                $detalleIds[$alumnoId] = $detalleId;
                $estadoAnterior = self::normalizeDetalleEstado($actual['estado']);

                $sets = [];
                $params = [];
                if ($estadoAnterior !== $estadoNuevo) {
                    $sets[] = 'estado = ?';
                    $params[] = $estadoNuevo;
                }
                foreach ($extras as $col => $val) {
                    if ((string) ($actual[$col] ?? '') !== (string) ($val ?? '')) {
                        $sets[] = "$col = ?";
                        $params[] = $val;
                    }
                }
                if (!$sets) continue;

                $sets[] = 'modificado = 1';
                $sets[] = 'updated_at = NOW()';
                $params[] = $detalleId;
                $db->prepare("UPDATE detalles_asistencia SET " . implode(', ', $sets) . " WHERE id = ?")->execute($params);

                if ($estadoAnterior !== $estadoNuevo) {
                    $stmtHist->execute([$detalleId, $registroId, $alumnoId, $estadoAnterior, $estadoNuevo, $usuarioId, $motivo ?: null, $ip]);
                    self::registrarAuditoria($registroId, $alumnoId, $usuarioId, 'editar_preceptor', 'estado', $estadoAnterior, $estadoNuevo, $motivo);
                }
                foreach ($extras as $col => $val) {
                    if ((string) ($actual[$col] ?? '') !== (string) ($val ?? '')) {
                        self::registrarAuditoria($registroId, $alumnoId, $usuarioId, 'editar_preceptor', $col, $actual[$col] ?? null, $val, $motivo);
                    }
                }
                $afectados[] = $alumnoId;
                $totalCambios++;
            }

            if ($totalCambios > 0) {
                self::calcularResumenDiario((int) $registro['curso_id'], $registro['fecha']);
            }

            if (!$enTransaccionExterna) $db->commit();
        } catch (Exception $e) {
            if (!$enTransaccionExterna && $db->inTransaction()) $db->rollBack();
            if ($enTransaccionExterna) throw $e;
            return ['ok' => false, 'cambios' => 0, 'detalles' => [], 'error' => 'No se pudo guardar la edición.'];
        }

        // Alertas "best effort", fuera de la transacción.
        if (!$enTransaccionExterna) {
            foreach (array_unique($afectados) as $alumnoIdAfectado) {
                try {
                    NotificacionFaltas::verificarYNotificar((int) $alumnoIdAfectado, $usuarioId);
                } catch (Exception $e) {
                    // La edición ya quedó guardada.
                }
            }
        }

        return ['ok' => true, 'cambios' => $totalCambios, 'detalles' => $detalleIds];
    }

    /**
     * Crea una toma de asistencia: el registro de la clase, un detalle por
     * alumno y la auditoría de creación; después recalcula el resumen del
     * día del curso. La usan la toma del Preceptor y el generador de datos
     * demo (scripts/generar_datos_demo.php).
     *
     * $estados: [alumno_id => ['estado' => 'presente'|'ausente'|...,
     *            'hora_llegada' => 'HH:MM:SS'|null, 'minutos_tarde' => int|null]]
     * $recalcularResumen = false deja el resumen para después (quien llama
     * lo recalcula una vez por curso y día con calcularResumenDiario()).
     *
     * Si ya hay una transacción abierta, participa de ella; si no, abre la
     * suya. Lanza la excepción de PDO si falla (por ejemplo, el índice
     * único uq_curso_materia_fecha_modulo ante una toma duplicada).
     * @return int id del registro creado
     */
    public static function crearToma(int $cursoId, int $materiaId, int $preceptorId, string $fecha, string $turno,
                                     string $moduloHorario, string $horaInicio, string $horaFin, int $cicloLectivo,
                                     array $estados, bool $recalcularResumen = true): int {
        $turno = in_array($turno, ['mañana', 'tarde', 'vespertino'], true) ? $turno : 'mañana';
        // El bloque (1ra/2da hora) sale del horario real de la clase dentro
        // de su turno (hallazgo N6: modulo_horario guarda el turno).
        $bloqueHorario = self::inferirBloqueHorario($turno, $horaInicio);

        $db = Database::getConnection();
        $externa = $db->inTransaction();
        if (!$externa) $db->beginTransaction();
        try {
            $db->prepare("INSERT INTO registros_asistencia
                (curso_id, materia_id, preceptor_id, fecha, modulo_horario, bloque_horario, hora_inicio, hora_fin, turno, estado, ciclo_lectivo)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'abierta', ?)")
               ->execute([$cursoId, $materiaId, $preceptorId, $fecha, $moduloHorario, $bloqueHorario, $horaInicio, $horaFin, $turno, $cicloLectivo]);
            $registroId = (int) $db->lastInsertId();

            $stmtDet = $db->prepare("INSERT INTO detalles_asistencia (registro_id, alumno_id, estado, hora_llegada, minutos_tarde, hora_retiro) VALUES (?, ?, ?, ?, ?, ?)");
            foreach ($estados as $alumnoId => $e) {
                $stmtDet->execute([$registroId, (int) $alumnoId, self::normalizeDetalleEstado($e['estado'] ?? null),
                                   $e['hora_llegada'] ?? null, $e['minutos_tarde'] ?? null, $e['hora_retiro'] ?? null]);
            }

            self::registrarAuditoria($registroId, null, $preceptorId, 'crear', 'estado', null, 'abierta',
                'Toma de asistencia creada desde el portal de Preceptor.');

            if ($recalcularResumen) {
                self::calcularResumenDiario($cursoId, $fecha);
            }
            if (!$externa) $db->commit();
        } catch (Exception $e) {
            if (!$externa && $db->inTransaction()) $db->rollBack();
            throw $e;
        }
        return $registroId;
    }

    private static function registrarAuditoria($registroId, $alumnoId, $usuarioId, $accion, $campoModificado, $valorAnterior, $valorNuevo, $observaciones = '') {
        $db = Database::getConnection();
        $sql = "INSERT INTO auditoria_asistencias (registro_id, alumno_id, usuario_id, accion, campo_modificado, valor_anterior, valor_nuevo, observaciones)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
        $stmt = $db->prepare($sql);
        $stmt->execute([$registroId, $alumnoId, $usuarioId, $accion, $campoModificado, $valorAnterior, $valorNuevo, $observaciones]);
    }

    /**
     * Recalcula resumen_asistencia_diaria de un curso en una fecha.
     *
     * Regla (reglas_del_sistema.md §8): el día se divide en TURNO PRINCIPAL y
     * CONTRATURNO, según el horario de ese día (asignaciones_materias del día
     * de la semana, ciclo lectivo del curso, activo = 1), no según
     * curso_turnos. Si ese día hay clases de los dos, es día de doble turno
     * (tope 0,5 por bloque); si no, turno único (tope 1). La agrupación y el
     * cálculo son puros (CalculadoraFaltas::armarBloquesDia / calcularDia).
     *
     * Se guarda una fila por bloque: el principal con su turno y el
     * contraturno con el primer turno horario que ocupa. Las filas de ese
     * curso y fecha en otros turnos (de cálculos anteriores) se borran.
     */
    public static function calcularResumenDiario($cursoId, $fecha) {
        $db = Database::getConnection();
        $curso = Curso::getById($cursoId);
        if (!$curso) {
            return false;
        }

        // Ordenadas por horario: así el detalle del cálculo siempre lista
        // la 1ra hora antes que la 2da.
        $stmt = $db->prepare("SELECT id, bloque_horario, turno, hora_inicio FROM registros_asistencia
                              WHERE curso_id = ? AND fecha = ? AND estado != 'anulada'
                              ORDER BY hora_inicio, id");
        $stmt->execute([$cursoId, $fecha]);
        $registros = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Estados de todos los alumnos en esos registros, en una sola consulta.
        $estados = [];
        if ($registros) {
            $ids = array_column($registros, 'id');
            $in = implode(',', array_fill(0, count($ids), '?'));
            $stmtD = $db->prepare("SELECT registro_id, alumno_id, estado FROM detalles_asistencia WHERE registro_id IN ($in)");
            $stmtD->execute($ids);
            foreach ($stmtD->fetchAll(PDO::FETCH_ASSOC) as $d) {
                $estados[(int) $d['alumno_id']][(int) $d['registro_id']] = self::normalizeDetalleEstado($d['estado']);
            }
        }

        $turnoPrincipal = self::turnoPrincipalCurso((int) $cursoId, $curso);
        $turnosHorario = self::turnosDelHorario((int) $cursoId, $fecha, (int) $curso['ciclo_lectivo']);

        $turnosGuardados = [];
        $alumnos = Curso::getAlumnosByCursoId($cursoId, (int) $curso['ciclo_lectivo']);
        foreach ($alumnos as $alumno) {
            $alumnoId = (int) $alumno['id'];
            $regsAlumno = [];
            foreach ($registros as $reg) {
                if (!isset($estados[$alumnoId][(int) $reg['id']])) continue;
                $regsAlumno[] = [
                    'turno' => self::normalizeTurno($reg['turno'] ?? null),
                    'bloque_horario' => $reg['bloque_horario'],
                    'hora_inicio' => $reg['hora_inicio'],
                    'estado' => $estados[$alumnoId][(int) $reg['id']],
                ];
            }

            $armado = CalculadoraFaltas::armarBloquesDia($turnoPrincipal, $turnosHorario, $regsAlumno);
            $estadosPorClave = array_map(fn($b) => $b['estados'], $armado['bloques']);
            $dia = CalculadoraFaltas::calcularDia($estadosPorClave, $armado['doble']);

            foreach ($armado['bloques'] as $clave => $bloque) {
                $partes = [];
                foreach ($bloque['estados'] as $hora => $lista) {
                    $partes[] = "$hora: " . implode(', ', $lista);
                }
                $detalle = ($clave === 'principal' ? 'Turno principal' : 'Contraturno') . " ({$bloque['turno']})"
                    . ($armado['doble'] ? ', doble turno' : ', turno único')
                    . ($partes ? ' — ' . implode(' | ', $partes) : ' — sin tomas');
                $r = $dia['porTurno'][$clave];
                self::guardarResumenDiario($alumnoId, $cursoId, $fecha, $bloque['turno'], $r['faltas'], $r['justificado'], $detalle, $r['sinToma']);
                $turnosGuardados[$bloque['turno']] = true;
            }
        }

        // Borrar filas de este curso y fecha en turnos que ya no corresponden
        // (por ejemplo, el "vespertino" de un contraturno que ahora se guarda
        // junto con la "tarde").
        if ($turnosGuardados) {
            $tg = array_keys($turnosGuardados);
            $in = implode(',', array_fill(0, count($tg), '?'));
            $db->prepare("DELETE FROM resumen_asistencia_diaria WHERE curso_id = ? AND fecha = ? AND turno NOT IN ($in)")
               ->execute([$cursoId, $fecha, ...$tg]);
        }

        // Los cálculos de Reportes memorizados en este pedido ya no valen.
        if (class_exists('Reporte', false)) Reporte::limpiarMemo();

        return true;
    }

    /**
     * Pares (curso, fecha) a recalcular en un rango: los que tienen tomas de
     * asistencia (incluidas anuladas) o un resumen guardado.
     * @return array<int, array{curso_id: int, fecha: string}>
     */
    public static function paresARecalcular(string $desde, string $hasta, ?int $cursoId = null): array {
        $db = Database::getConnection();
        $filtro = $cursoId ? ' AND curso_id = ?' : '';
        $params = $cursoId ? [$desde, $hasta, $cursoId, $desde, $hasta, $cursoId] : [$desde, $hasta, $desde, $hasta];
        $stmt = $db->prepare("SELECT curso_id, fecha FROM registros_asistencia WHERE fecha BETWEEN ? AND ?$filtro
                              UNION
                              SELECT curso_id, fecha FROM resumen_asistencia_diaria WHERE fecha BETWEEN ? AND ?$filtro
                              ORDER BY fecha, curso_id");
        $stmt->execute($params);
        return array_map(fn($r) => ['curso_id' => (int) $r['curso_id'], 'fecha' => $r['fecha']], $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /**
     * Recalcula resumen_asistencia_diaria de un rango de fechas (por ejemplo
     * después de aplicar sql/updates.sql o de cambiar el horario). No dispara
     * alertas. Cada curso + fecha va en su propia transacción.
     * $alAvanzar(int $hechos, int $total) se llama después de cada día.
     * @return array{pares: int, errores: int}
     */
    public static function recalcularRango(string $desde, string $hasta, ?int $cursoId = null, ?callable $alAvanzar = null): array {
        $db = Database::getConnection();
        $pares = self::paresARecalcular($desde, $hasta, $cursoId);
        $errores = 0;
        foreach ($pares as $i => $p) {
            $db->beginTransaction();
            try {
                self::calcularResumenDiario($p['curso_id'], $p['fecha']);
                $db->commit();
            } catch (Throwable $e) {
                $db->rollBack();
                $errores++;
                error_log("[Asistencia] Error recalculando curso {$p['curso_id']} {$p['fecha']}: " . $e->getMessage());
            }
            if ($alAvanzar) $alAvanzar($i + 1, count($pares));
        }
        return ['pares' => count($pares), 'errores' => $errores];
    }

    /** Turno principal del curso: curso_turnos.es_turno_principal = 1, o cursos.turno. */
    public static function turnoPrincipalCurso(int $cursoId, array $curso): string {
        $db = Database::getConnection();
        $stmt = $db->prepare("SELECT turno FROM curso_turnos WHERE curso_id = ? AND es_turno_principal = 1 ORDER BY id LIMIT 1");
        $stmt->execute([$cursoId]);
        $turno = $stmt->fetchColumn();
        return self::normalizeTurno($turno ?: ($curso['turno'] ?? null));
    }

    /** Turnos horarios con clases ese día según el horario del curso. */
    private static function turnosDelHorario(int $cursoId, string $fecha, int $ciclo): array {
        $dia = (int) (new DateTimeImmutable($fecha))->format('N');
        $db = Database::getConnection();
        $stmt = $db->prepare("SELECT modulo_horario, hora_inicio FROM asignaciones_materias
                              WHERE curso_id = ? AND dia_semana = ? AND ciclo_lectivo = ? AND activo = 1");
        $stmt->execute([$cursoId, $dia, $ciclo]);
        $turnos = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $a) {
            $turnos[CalculadoraFaltas::turnoDeClase($a['modulo_horario'], $a['hora_inicio'])] = true;
        }
        return array_keys($turnos);
    }

    private static function guardarResumenDiario($alumnoId, $cursoId, $fecha, $turno, $faltas, $tieneJustificacion, $detalleCalculo, bool $sinToma = false) {
        $db = Database::getConnection();
        // PDO sin emulación manda el bool false como '' y MySQL/MariaDB en
        // modo estricto (el default en servidores Linux) rechaza '' en una
        // columna tinyint: se normaliza a 0/1 y la falta a número.
        $tieneJustificacion = $tieneJustificacion ? 1 : 0;
        $sinToma = $sinToma ? 1 : 0;
        $faltas = round((float) $faltas, 2);
        $stmt = $db->prepare("SELECT id FROM resumen_asistencia_diaria WHERE alumno_id = ? AND curso_id = ? AND fecha = ? AND turno = ? LIMIT 1");
        $stmt->execute([$alumnoId, $cursoId, $fecha, $turno]);
        $existe = $stmt->fetch();

        if ($existe) {
            $db->prepare("UPDATE resumen_asistencia_diaria
                          SET faltas_total = ?, tiene_justificacion = ?, sin_toma = ?, detalle_calculo = ?, updated_at = NOW()
                          WHERE id = ?")
               ->execute([$faltas, $tieneJustificacion, $sinToma, $detalleCalculo, $existe['id']]);
        } else {
            $db->prepare("INSERT INTO resumen_asistencia_diaria
                          (alumno_id, curso_id, fecha, turno, faltas_total, tiene_justificacion, sin_toma, detalle_calculo)
                          VALUES (?, ?, ?, ?, ?, ?, ?, ?)")
               ->execute([$alumnoId, $cursoId, $fecha, $turno, $faltas, $tieneJustificacion, $sinToma, $detalleCalculo]);
        }
    }

    public static function getResumenDiario($alumnoId, $cursoId, $fecha, $turno) {
        $db = Database::getConnection();
        $stmt = $db->prepare("SELECT * FROM resumen_asistencia_diaria 
                              WHERE alumno_id = ? AND curso_id = ? AND fecha = ? AND turno = ? LIMIT 1");
        $stmt->execute([$alumnoId, $cursoId, $fecha, self::normalizeTurno($turno)]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }
}
