<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/CalculadoraFaltas.php';

class Reporte {
    private static $estados_validos = ['presente', 'ausente', 'llegada_tarde', 'justificado', 'retirado_anticipado'];
    private static $ordenamientos_validos = ['fecha_desc', 'fecha_asc', 'alumno_asc', 'curso_asc', 'faltas_desc'];

    public static function getReporteDetallado($filters = [], $page_num = 1, $per_page = 10, $ordenamiento = 'fecha_desc') {
        $db = Database::getConnection();
        $params = [];

        // Build base query for data
        $sql = "SELECT det.id as detalle_id,
                    reg.id as registro_id,
                    reg.fecha,
                    alu.nombre as alumno_nombre,
                    alu.apellido as alumno_apellido,
                    cur.anio,
                    cur.division,
                    esp.nombre as especialidad_nombre,
                    reg.turno,
                    mat.nombre as materia_nombre,
                    reg.bloque_horario,
                    reg.hora_inicio,
                    reg.hora_fin,
                    pre.nombre as preceptor_nombre,
                    pre.apellido as preceptor_apellido,
                    det.estado,
                    det.hora_llegada,
                    det.hora_retiro,
                    reg.estado as registro_estado,
                    det.observaciones as detalle_observaciones,
                    j.estado as justificacion_estado,
                    j.tipo as justificacion_tipo,
                    j.motivo as justificacion_motivo,
                    det.minutos_tarde,
                    ra.motivo as retiro_motivo,
                    ra.es_mayor_edad as retiro_mayor_edad,
                    ra.adulto_nombre as retiro_adulto_nombre,
                    ra.adulto_apellido as retiro_adulto_apellido,
                    ra.adulto_dni as retiro_adulto_dni,
                    res.faltas_total
                FROM detalles_asistencia det
                JOIN registros_asistencia reg ON det.registro_id = reg.id
                JOIN usuarios alu ON det.alumno_id = alu.id
                JOIN cursos cur ON reg.curso_id = cur.id
                JOIN materias mat ON reg.materia_id = mat.id
                JOIN usuarios pre ON reg.preceptor_id = pre.id
                LEFT JOIN especialidades esp ON cur.especialidad_id = esp.id
                LEFT JOIN justificaciones j ON j.detalle_id = det.id
                LEFT JOIN retiros_anticipados ra ON ra.detalle_id = det.id
                LEFT JOIN (
                    SELECT alumno_id, curso_id, fecha, turno, faltas_total
                    FROM resumen_asistencia_diaria
                    GROUP BY alumno_id, curso_id, fecha, turno
                ) res ON res.alumno_id = alu.id
                    AND res.curso_id = cur.id
                    AND res.fecha = reg.fecha
                    AND res.turno = reg.turno
                WHERE 1=1";

        // Build total query separately
        $total_sql = "SELECT COUNT(DISTINCT det.id) as total
                FROM detalles_asistencia det
                JOIN registros_asistencia reg ON det.registro_id = reg.id
                JOIN usuarios alu ON det.alumno_id = alu.id
                JOIN cursos cur ON reg.curso_id = cur.id
                JOIN materias mat ON reg.materia_id = mat.id
                JOIN usuarios pre ON reg.preceptor_id = pre.id
                LEFT JOIN especialidades esp ON cur.especialidad_id = esp.id
                LEFT JOIN (
                    SELECT alumno_id, curso_id, fecha, turno, faltas_total
                    FROM resumen_asistencia_diaria
                    GROUP BY alumno_id, curso_id, fecha, turno
                ) res ON res.alumno_id = alu.id 
                    AND res.curso_id = cur.id 
                    AND res.fecha = reg.fecha 
                    AND res.turno = reg.turno
                WHERE 1=1";
        
        $total_params = [];
        
        // Apply filters to both queries
        $sql = self::aplicarFiltrosComunes($sql, $filters, $params);
        $total_sql = self::aplicarFiltrosComunes($total_sql, $filters, $total_params);

        // Ordenamiento
        $sql .= self::buildOrdenamientoSQL($ordenamiento);

        // Execute total query first
        $total_stmt = $db->prepare($total_sql);
        $total_stmt->execute($total_params);
        $total = intval($total_stmt->fetch(PDO::FETCH_ASSOC)['total']);

        if ($per_page !== 'all') {
            $offset = ($page_num - 1) * $per_page;
            $sql .= " LIMIT ? OFFSET ?";
            $params[] = $per_page;
            $params[] = $offset;
        }

        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $registros = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $total_pages = $per_page !== 'all' ? ceil($total / $per_page) : 1;

        return [
            'registros' => $registros,
            'total' => $total,
            'page_num' => $page_num,
            'per_page' => $per_page,
            'total_pages' => $total_pages
        ];
    }

    public static function getResumenPorAlumno($filters = [], $page_num = 1, $per_page = 10, $ordenamiento = 'alumno_asc') {
        $db = Database::getConnection();
        $params = [];
        $total_params = [];

        // Build base queries. Las faltas NO se traen acá: se calculan aparte
        // (ver self::getFaltasPorAlumno) para evitar inflarlas cuando un
        // alumno tiene más de un detalle (materia/bloque) el mismo día+turno
        // — el join directo a resumen_asistencia_diaria duplicaría esa fila
        // una vez por cada detalle de ese día, multiplicando el SUM.
        $sql = "SELECT alu.id as alumno_id,
                    alu.nombre,
                    alu.apellido,
                    cur.anio,
                    cur.division,
                    esp.nombre as especialidad_nombre,
                    cur.turno,
                    SUM(CASE WHEN det.estado = 'ausente' THEN 1 ELSE 0 END) as ausentes,
                    SUM(CASE WHEN det.estado = 'llegada_tarde' THEN 1 ELSE 0 END) as llegadas_tarde,
                    SUM(CASE WHEN det.estado = 'justificado' THEN 1 ELSE 0 END) as justificados,
                    SUM(CASE WHEN det.estado = 'retirado_anticipado' THEN 1 ELSE 0 END) as retiros_anticipados,
                    reg.curso_id
                FROM detalles_asistencia det
                JOIN registros_asistencia reg ON det.registro_id = reg.id
                JOIN usuarios alu ON det.alumno_id = alu.id
                JOIN cursos cur ON reg.curso_id = cur.id
                LEFT JOIN especialidades esp ON cur.especialidad_id = esp.id
                WHERE 1=1";

        $total_sql = "SELECT COUNT(DISTINCT alu.id) as total FROM detalles_asistencia det
                JOIN registros_asistencia reg ON det.registro_id = reg.id
                JOIN usuarios alu ON det.alumno_id = alu.id
                JOIN cursos cur ON reg.curso_id = cur.id
                LEFT JOIN especialidades esp ON cur.especialidad_id = esp.id
                WHERE 1=1";

        // Apply filters to both queries
        $sql = self::aplicarFiltrosComunes($sql, $filters, $params);
        $total_sql = self::aplicarFiltrosComunes($total_sql, $filters, $total_params, false);

        // Group and order
        $sql .= " GROUP BY alu.id, alu.nombre, alu.apellido, reg.curso_id, cur.anio, cur.division, esp.nombre, cur.turno";
        if ($ordenamiento === 'alumno_asc' || $ordenamiento !== 'faltas_desc') {
            $sql .= " ORDER BY alu.apellido ASC, alu.nombre ASC";
        }
        // 'faltas_desc' se ordena en PHP más abajo, porque faltas_total ya no
        // es una columna de esta consulta (ver nota arriba).

        // Los filtros de rango de faltas/asistencia, y el ordenamiento por
        // faltas, dependen de un valor (faltas_total) que se calcula en PHP
        // después de fusionar la consulta de faltas real — por lo que en
        // esos casos hace falta traer TODOS los alumnos que cumplen el resto
        // de los filtros y recién ahí paginar en PHP. En el caso simple se
        // pagina directamente en SQL (más eficiente) y el total real sale de
        // $total_sql.
        $requierePosprocesoPHP = !empty($filters['rango_faltas']) || !empty($filters['rango_asistencia']) || $ordenamiento === 'faltas_desc';

        if ($requierePosprocesoPHP) {
            $stmt = $db->prepare($sql);
            $stmt->execute($params);
            $alumnos = $stmt->fetchAll(PDO::FETCH_ASSOC);

            self::mergeFaltasPorAlumno($alumnos, $filters);

            if ($ordenamiento === 'faltas_desc') {
                usort($alumnos, fn($a, $b) => $b['faltas_total'] <=> $a['faltas_total']);
            }

            $alumnos = array_values(self::filtrarAlumnosPorRangos($alumnos, $filters));

            $total = count($alumnos);
            $total_pages = $per_page !== 'all' ? max(1, (int) ceil($total / $per_page)) : 1;

            if ($per_page !== 'all') {
                $offset = ($page_num - 1) * $per_page;
                $alumnos = array_slice($alumnos, $offset, $per_page);
            }
        } else {
            // Total real (sin recortar) desde la query de conteo dedicada
            $total_stmt = $db->prepare($total_sql);
            $total_stmt->execute($total_params);
            $total = intval($total_stmt->fetch(PDO::FETCH_ASSOC)['total']);

            if ($per_page !== 'all') {
                $offset = ($page_num - 1) * $per_page;
                $sql .= " LIMIT ? OFFSET ?";
                $params[] = $per_page;
                $params[] = $offset;
            }

            $stmt = $db->prepare($sql);
            $stmt->execute($params);
            $alumnos = $stmt->fetchAll(PDO::FETCH_ASSOC);

            self::mergeFaltasPorAlumno($alumnos, $filters);

            $total_pages = $per_page !== 'all' ? max(1, (int) ceil($total / $per_page)) : 1;
        }

        return [
            'alumnos' => $alumnos,
            'total' => $total,
            'page_num' => $page_num,
            'per_page' => $per_page,
            'total_pages' => $total_pages
        ];
    }

    /**
     * Calcula faltas_total real por alumno (sin fan-out), los días con
     * clase de su curso, el porcentaje de asistencia (fórmula única,
     * CalculadoraFaltas::porcentajeAsistencia) y los PRESENTES por día
     * (presentesPorCursoYAlumno). Modifica $alumnos por referencia
     * agregando 'faltas_total', 'dias_con_clase' (también como
     * 'dias_total'), 'porcentaje_asistencia', 'presentes' y 'dias_ausente'.
     */
    private static function mergeFaltasPorAlumno(array &$alumnos, array $filters): void {
        $faltasPorAlumno = self::getFaltasPorAlumno($filters);
        $diasPorCurso = self::diasConClasePorCurso(array_column($alumnos, 'curso_id'), $filters);
        $presentes = $alumnos ? self::presentesPorCursoYAlumno($filters) : [];

        foreach ($alumnos as &$alumno) {
            $p = $presentes[(int) $alumno['curso_id']][(int) $alumno['alumno_id']] ?? ['presentes' => 0, 'ausentes' => 0, 'justificados' => 0];
            $alumno['presentes'] = $p['presentes'];
            $alumno['dias_ausente'] = $p['ausentes'];
            $alumno['dias_justificado'] = $p['justificados'];
            $faltas_total = $faltasPorAlumno[$alumno['alumno_id']] ?? 0.0;
            $dias = $diasPorCurso[(int) $alumno['curso_id']] ?? 0;
            $alumno['faltas_total'] = $faltas_total;
            $alumno['dias_con_clase'] = $dias;
            $alumno['dias_total'] = $dias;
            $alumno['porcentaje_asistencia'] = CalculadoraFaltas::porcentajeAsistencia($dias, $faltas_total) ?? 0;
        }
        unset($alumno);
    }

    /**
     * DÍAS CON CLASE (único lugar donde se calculan): días, hasta hoy, en
     * que el curso tuvo al menos un registro de asistencia no anulado. Con
     * los filtros de Reportes se respetan el rango de fechas y los filtros
     * del registro (turno, materia, preceptor, bloque, estado); los filtros
     * del alumno no cambian los días del curso.
     *
     * @return array<int, int> curso_id => días con clase
     */
    public static function diasConClasePorCurso(array $cursoIds, array $filters = []): array {
        $cursoIds = array_values(array_unique(array_filter(array_map('intval', $cursoIds))));
        if (!$cursoIds) return [];
        sort($cursoIds);
        return self::memo('dias', $filters + ['__cursos' => $cursoIds], fn() => self::calcularDiasConClase($cursoIds, $filters));
    }

    private static function calcularDiasConClase(array $cursoIds, array $filters): array {
        $filtrosRegistro = array_diff_key($filters, array_flip(['alumno_busqueda', 'alumno_id', 'tipo_registro', 'rango_faltas', 'rango_asistencia']));
        $hoy = date('Y-m-d');
        $filtrosRegistro['fecha_hasta'] = min($filtrosRegistro['fecha_hasta'] ?? $hoy, $hoy);

        $params = $cursoIds;
        $sql = "SELECT DISTINCT reg.curso_id, reg.fecha
                FROM registros_asistencia reg
                JOIN cursos cur ON cur.id = reg.curso_id
                WHERE reg.curso_id IN (" . implode(',', array_fill(0, count($cursoIds), '?')) . ")";
        $sql = self::aplicarFiltrosComunes($sql, $filtrosRegistro, $params, false);
        $stmt = Database::getConnection()->prepare($sql);
        $stmt->execute($params);
        $fechasPorCurso = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $fechasPorCurso[(int) $r['curso_id']][] = $r['fecha'];
        }
        return array_map(fn($fechas) => CalculadoraFaltas::contarDiasConClase($fechas, $hoy), $fechasPorCurso);
    }

    /**
     * Asistencia de un alumno en un ciclo lectivo (por defecto el vigente),
     * hasta hoy: días con clase, faltas, porcentaje y conteos por estado.
     * Es lo que muestran los paneles del Alumno, del Padre/Tutor y del
     * Preceptor; sale de getResumenPorAlumno, así coincide con Reportes
     * filtrado por el mismo ciclo.
     */
    public static function asistenciaAlumno(int $alumnoId, ?int $ciclo = null): array {
        require_once __DIR__ . '/Matricula.php';
        $ciclo = $ciclo ?: Matricula::cicloLectivoActual();
        $fila = self::getResumenPorAlumno(['alumno_id' => $alumnoId] + self::filtrosCiclo($ciclo), 1, 1)['alumnos'][0] ?? null;
        return self::asistenciaDeFila($fila);
    }

    /**
     * Asistencia de todos los alumnos de un curso en el ciclo (para el
     * Preceptor): alumno_id => misma estructura que asistenciaAlumno().
     */
    public static function asistenciaAlumnosCurso(int $cursoId, ?int $ciclo = null): array {
        require_once __DIR__ . '/Matricula.php';
        $ciclo = $ciclo ?: Matricula::cicloLectivoActual();
        $filas = self::getResumenPorAlumno(['curso_id' => $cursoId] + self::filtrosCiclo($ciclo), 1, 'all')['alumnos'];
        $mapa = [];
        foreach ($filas as $f) {
            $mapa[(int) $f['alumno_id']] = self::asistenciaDeFila($f);
        }
        return $mapa;
    }

    /** Rango del ciclo lectivo hasta hoy, en el formato de los filtros de Reportes. */
    public static function filtrosCiclo(int $ciclo): array {
        return ['fecha_desde' => "$ciclo-01-01", 'fecha_hasta' => min("$ciclo-12-31", date('Y-m-d'))];
    }

    private static function asistenciaDeFila(?array $fila): array {
        if (!$fila) {
            return ['dias_con_clase' => 0, 'faltas' => 0.0, 'porcentaje' => null, 'presentes' => 0, 'dias_ausente' => 0, 'dias_justificado' => 0, 'ausentes' => 0,
                    'llegadas_tarde' => 0, 'justificados' => 0, 'retiros' => 0];
        }
        return [
            'dias_con_clase' => (int) $fila['dias_con_clase'],
            'faltas' => (float) $fila['faltas_total'],
            'porcentaje' => CalculadoraFaltas::porcentajeAsistencia((int) $fila['dias_con_clase'], (float) $fila['faltas_total']),
            // Días que asistió (presente, tarde o retiro) y días ausente.
            'presentes' => (int) $fila['presentes'],
            'dias_ausente' => (int) $fila['dias_ausente'],
            // De esos días ausente, los que tienen todas sus clases justificadas.
            'dias_justificado' => (int) ($fila['dias_justificado'] ?? 0),
            // Clases (tomas) ausente.
            'ausentes' => (int) $fila['ausentes'],
            'llegadas_tarde' => (int) $fila['llegadas_tarde'],
            'justificados' => (int) $fila['justificados'],
            'retiros' => (int) $fila['retiros_anticipados'],
        ];
    }

    /**
     * Filtros que miran cada toma (materia, preceptor, estado del detalle,
     * bloque, estado del registro): con alguno de ellos los días de cada
     * alumno salen de los detalles; sin ellos, directo del resumen diario.
     */
    private const FILTROS_DE_TOMA = ['materia_id', 'preceptor_id', 'tipo_registro', 'registro_estado', 'bloque_horario'];

    /** Resultados ya calculados en este pedido (los paneles piden lo mismo varias veces). */
    private static array $memo = [];

    /** Vacía los resultados memorizados (después de guardar tomas, en scripts y tests). */
    public static function limpiarMemo(): void {
        self::$memo = [];
    }

    private static function memo(string $tipo, array $clave, callable $calcular) {
        ksort($clave);
        $k = $tipo . '|' . md5(serialize($clave));
        if (!array_key_exists($k, self::$memo)) self::$memo[$k] = $calcular();
        return self::$memo[$k];
    }

    /**
     * NÚCLEO del cálculo de faltas de Reportes y de los paneles: los días
     * con toma de cada alumno que cumplen los filtros, como tabla derivada
     * con una fila por alumno, curso, día y turno del resumen diario:
     *   alumno_id, curso_id, fecha, turno, faltas, justificada.
     * Las faltas salen de resumen_asistencia_diaria (la misma tabla que usa
     * el panel del alumno) y se toma el día completo (turno principal y
     * contraturno), así un día con tomas de tarde y vespertino no pierde
     * la falta del contraturno.
     *
     * @return array{0: string, 1: array} [SQL de la tabla derivada, parámetros]
     */
    public static function tablaDias(array $filters): array {
        $params = [];
        $porToma = !empty($filters['incluir_anuladas']) && $filters['incluir_anuladas'] === 'si';
        foreach (self::FILTROS_DE_TOMA as $f) {
            if (!empty($filters[$f])) $porToma = true;
        }

        if (!$porToma) {
            // Una fila del resumen sin "sin_toma" = el alumno tuvo al menos
            // una toma no anulada ese día y turno.
            $sql = "SELECT res.alumno_id, res.curso_id, res.fecha, res.turno,
                           res.faltas_total AS faltas, res.tiene_justificacion AS justificada
                    FROM resumen_asistencia_diaria res"
                    . (!empty($filters['alumno_busqueda']) ? " JOIN usuarios alu ON alu.id = res.alumno_id" : '')
                    . (self::usaCurso($filters) ? " JOIN cursos cur ON cur.id = res.curso_id" : '') . "
                    WHERE res.sin_toma = 0";
            $sql = self::aplicarFiltrosResumen($sql, $filters, $params);
            return [$sql, $params];
        }

        $sub = "SELECT DISTINCT det.alumno_id, reg.curso_id, reg.fecha
                FROM detalles_asistencia det
                JOIN registros_asistencia reg ON det.registro_id = reg.id"
                . self::joinsDeFiltros($filters) . "
                WHERE 1=1";
        $sub = self::aplicarFiltrosComunes($sub, $filters, $params, false);
        $turno = '';
        if (!empty($filters['turno'])) {
            $turno = " AND res.turno = ?";
            $params[] = $filters['turno'];
        }
        $tipo = $filters['turno_tipo'] ?? '';
        if ($tipo === 'principal' || $tipo === 'contraturno') {
            $turno .= " AND res.turno " . ($tipo === 'principal' ? '=' : '<>') . " (SELECT c2.turno FROM cursos c2 WHERE c2.id = dias.curso_id)";
        }
        $sql = "SELECT dias.alumno_id, dias.curso_id, dias.fecha, res.turno,
                       COALESCE(res.faltas_total, 0) AS faltas, COALESCE(res.tiene_justificacion, 0) AS justificada
                FROM ($sub) dias
                LEFT JOIN resumen_asistencia_diaria res
                    ON res.alumno_id = dias.alumno_id AND res.curso_id = dias.curso_id
                   AND res.fecha = dias.fecha$turno";
        return [$sql, $params];
    }

    /**
     * Agrega la tabla de días (tablaDias, alias x) con el SELECT y GROUP BY
     * indicados. $join puede sumar tablas unidas a x (por ejemplo cursos).
     */
    public static function agregarDias(array $filters, string $select, string $groupBy = '', string $join = ''): array {
        return self::memo('agregado', $filters + ['__q' => [$select, $groupBy, $join]], function () use ($filters, $select, $groupBy, $join) {
            [$sql, $params] = self::tablaDias($filters);
            $stmt = Database::getConnection()->prepare("SELECT $select FROM ($sql) x $join" . ($groupBy !== '' ? " GROUP BY $groupBy" : ''));
            $stmt->execute($params);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        });
    }

    /**
     * Para cada curso y alumno: días con toma, faltas y faltas de días con
     * justificación, según tablaDias.
     *
     * @return array<int, array<int, array{dias: int, faltas: float, justificadas: float}>> curso_id => alumno_id => datos
     */
    public static function faltasPorCursoYAlumno(array $filters, string $anio = ''): array {
        if ($anio !== '') $filters['anio'] = $anio;
        return self::memo('faltas', $filters, function () use ($filters) {
            $mapa = [];
            $filas = self::agregarDias($filters,
                "x.curso_id, x.alumno_id, COUNT(DISTINCT x.fecha) AS dias, COALESCE(SUM(x.faltas), 0) AS faltas,
                 COALESCE(SUM(CASE WHEN x.justificada = 1 THEN x.faltas ELSE 0 END), 0) AS justificadas",
                'x.curso_id, x.alumno_id');
            foreach ($filas as $r) {
                $mapa[(int) $r['curso_id']][(int) $r['alumno_id']] = [
                    'dias' => (int) $r['dias'], 'faltas' => (float) $r['faltas'], 'justificadas' => (float) $r['justificadas'],
                ];
            }
            return $mapa;
        });
    }

    /**
     * PRESENTES (único lugar donde se calculan): para cada curso y alumno,
     * los días con toma en los que asistió (al menos una toma presente,
     * llegada tarde o retiro anticipado, CalculadoraFaltas::ESTADOS_ASISTIO)
     * y los días que estuvo ausente todo el día (justificado o no). Es un
     * conteo de días, independiente de las faltas fraccionarias. Para un
     * curso o la escuela se suman los de cada alumno.
     *
     * @return array<int, array<int, array{presentes: int, ausentes: int}>> curso_id => alumno_id => días
     */
    public static function presentesPorCursoYAlumno(array $filters): array {
        // El estado de la toma filtra tomas, no días: no se aplica acá.
        $filters = array_diff_key($filters, ['tipo_registro' => true]);
        $hoy = date('Y-m-d');
        $filters['fecha_hasta'] = min($filters['fecha_hasta'] ?? $hoy, $hoy);
        return self::memo('presentes', $filters, function () use ($filters) {
            $params = [];
            $asistio = implode(',', array_map(fn($e) => "'$e'", CalculadoraFaltas::ESTADOS_ASISTIO));
            $dias = "SELECT reg.curso_id, det.alumno_id, reg.fecha, MAX(det.estado IN ($asistio)) AS asistio,
                            MIN(det.estado = 'justificado') AS justificado
                     FROM detalles_asistencia det
                     JOIN registros_asistencia reg ON det.registro_id = reg.id"
                     . self::joinsDeFiltros($filters) . "
                     WHERE 1=1";
            $dias = self::aplicarFiltrosComunes($dias, $filters, $params, false);
            $dias .= " GROUP BY reg.curso_id, det.alumno_id, reg.fecha";
            $stmt = Database::getConnection()->prepare(
                "SELECT d.curso_id, d.alumno_id, SUM(d.asistio) AS presentes, SUM(1 - d.asistio) AS ausentes,
                        SUM(d.justificado) AS justificados
                 FROM ($dias) d GROUP BY d.curso_id, d.alumno_id");
            $stmt->execute($params);
            $mapa = [];
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $mapa[(int) $r['curso_id']][(int) $r['alumno_id']] = [
                    'presentes' => (int) $r['presentes'], 'ausentes' => (int) $r['ausentes'],
                    'justificados' => (int) $r['justificados'],
                ];
            }
            return $mapa;
        });
    }

    /** [alumno_id => ['presentes' => días, 'ausentes' => días]] (suma de todos sus cursos). */
    public static function presentesPorAlumno(array $filters): array {
        $mapa = [];
        foreach (self::presentesPorCursoYAlumno($filters) as $alumnos) {
            foreach ($alumnos as $alumnoId => $d) {
                $mapa[$alumnoId]['presentes'] = ($mapa[$alumnoId]['presentes'] ?? 0) + $d['presentes'];
                $mapa[$alumnoId]['ausentes'] = ($mapa[$alumnoId]['ausentes'] ?? 0) + $d['ausentes'];
                $mapa[$alumnoId]['justificados'] = ($mapa[$alumnoId]['justificados'] ?? 0) + $d['justificados'];
            }
        }
        return $mapa;
    }

    /** Presentes y días ausente de toda la población filtrada (suma de los alumnos). */
    public static function presentesTotales(array $filters): array {
        $tot = ['presentes' => 0, 'ausentes' => 0];
        foreach (self::presentesPorCursoYAlumno($filters) as $alumnos) {
            $tot['presentes'] += array_sum(array_column($alumnos, 'presentes'));
            $tot['ausentes'] += array_sum(array_column($alumnos, 'ausentes'));
        }
        return $tot;
    }

    /** ¿Algún filtro necesita la tabla cursos (cur)? */
    private static function usaCurso(array $filters): bool {
        foreach (['division', 'especialidad_id', 'anio', 'turno_tipo'] as $k) {
            if (!empty($filters[$k])) return true;
        }
        return false;
    }

    /**
     * JOIN a usuarios (alu) y cursos (cur) solo si algún filtro los usa:
     * sobre los detalles de todo el ciclo, unir tablas que no filtran nada
     * cuesta más que la consulta misma.
     */
    public static function joinsDeFiltros(array $filters, bool $conCurso = false): string {
        $joins = '';
        if (!empty($filters['alumno_busqueda']) || !empty($filters['alumno_id'])) {
            $joins .= " JOIN usuarios alu ON det.alumno_id = alu.id";
        }
        if ($conCurso || self::usaCurso($filters)) {
            $joins .= " JOIN cursos cur ON reg.curso_id = cur.id";
        }
        return $joins;
    }

    /** Los filtros de Reportes aplicados a resumen_asistencia_diaria (alias res, alu, cur). */
    private static function aplicarFiltrosResumen(string $sql, array $filters, array &$params): string {
        $mapa = [
            'fecha_desde' => 'res.fecha >= ?', 'fecha_hasta' => 'res.fecha <= ?',
            'curso_id' => 'res.curso_id = ?', 'division' => 'cur.division = ?',
            'turno' => 'res.turno = ?', 'especialidad_id' => 'cur.especialidad_id = ?',
            'alumno_id' => 'res.alumno_id = ?',
        ];
        foreach ($mapa as $clave => $condicion) {
            if (!empty($filters[$clave])) {
                $sql .= " AND $condicion";
                $params[] = $filters[$clave];
            }
        }
        if (!empty($filters['alumno_busqueda'])) {
            $sql .= " AND (alu.nombre LIKE ? OR alu.apellido LIKE ?)";
            $busqueda = '%' . $filters['alumno_busqueda'] . '%';
            $params[] = $busqueda;
            $params[] = $busqueda;
        }
        if (!empty($filters['anio'])) {
            $sql .= " AND cur.anio = ?";
            $params[] = $filters['anio'];
        }
        $tipo = $filters['turno_tipo'] ?? '';
        if ($tipo === 'principal' || $tipo === 'contraturno') {
            $sql .= $tipo === 'principal' ? " AND res.turno = cur.turno" : " AND res.turno <> cur.turno";
        }
        return $sql;
    }

    /** [alumno_id => faltas] para los filtros (suma de todos sus cursos). */
    private static function getFaltasPorAlumno(array $filters): array {
        $mapa = [];
        foreach (self::faltasPorCursoYAlumno($filters) as $alumnos) {
            foreach ($alumnos as $alumnoId => $d) {
                $mapa[$alumnoId] = ($mapa[$alumnoId] ?? 0.0) + $d['faltas'];
            }
        }
        return $mapa;
    }

    private static function filtrarAlumnosPorRangos($alumnos, $filters) {
        if (empty($filters['rango_faltas']) && empty($filters['rango_asistencia'])) {
            return $alumnos;
        }

        return array_filter($alumnos, function($alumno) use ($filters) {
            $pasa_faltas = true;
            if (!empty($filters['rango_faltas'])) {
                $faltas = $alumno['faltas_total'];
                switch ($filters['rango_faltas']) {
                    case 'sin_faltas':
                        $pasa_faltas = ($faltas == 0);
                        break;
                    case '1-9':
                        $pasa_faltas = ($faltas >= 1 && $faltas <= 9);
                        break;
                    case '10-19':
                        $pasa_faltas = ($faltas >= 10 && $faltas <= 19);
                        break;
                    case '20-27':
                        $pasa_faltas = ($faltas >= 20 && $faltas <= 27);
                        break;
                    case '28+':
                        $pasa_faltas = ($faltas >= 28);
                        break;
                }
            }

            $pasa_asistencia = true;
            if (!empty($filters['rango_asistencia'])) {
                $asistencia = $alumno['porcentaje_asistencia'];
                switch ($filters['rango_asistencia']) {
                    case '90+':
                        $pasa_asistencia = ($asistencia >= 90);
                        break;
                    case '80-89.99':
                        $pasa_asistencia = ($asistencia >= 80 && $asistencia < 90);
                        break;
                    case '70-79.99':
                        $pasa_asistencia = ($asistencia >= 70 && $asistencia < 80);
                        break;
                    case 'menos70':
                        $pasa_asistencia = ($asistencia < 70);
                        break;
                }
            }

            return $pasa_faltas && $pasa_asistencia;
        });
    }

    public static function aplicarFiltrosComunes($sql, $filters, &$params, $incluir_rangos = true) {
        if (!empty($filters['fecha_desde'])) {
            $sql .= " AND reg.fecha >= ?";
            $params[] = $filters['fecha_desde'];
        }
        if (!empty($filters['fecha_hasta'])) {
            $sql .= " AND reg.fecha <= ?";
            $params[] = $filters['fecha_hasta'];
        }
        if (!empty($filters['curso_id'])) {
            $sql .= " AND reg.curso_id = ?";
            $params[] = $filters['curso_id'];
        }
        if (!empty($filters['division'])) {
            $sql .= " AND cur.division = ?";
            $params[] = $filters['division'];
        }
        if (!empty($filters['turno'])) {
            $sql .= " AND reg.turno = ?";
            $params[] = $filters['turno'];
        }
        if (!empty($filters['especialidad_id'])) {
            $sql .= " AND cur.especialidad_id = ?";
            $params[] = $filters['especialidad_id'];
        }
        if (!empty($filters['materia_id'])) {
            $sql .= " AND reg.materia_id = ?";
            $params[] = $filters['materia_id'];
        }
        if (!empty($filters['preceptor_id'])) {
            $sql .= " AND reg.preceptor_id = ?";
            $params[] = $filters['preceptor_id'];
        }
        if (!empty($filters['alumno_busqueda'])) {
            $busqueda = '%' . $filters['alumno_busqueda'] . '%';
            $sql .= " AND (alu.nombre LIKE ? OR alu.apellido LIKE ?)";
            $params[] = $busqueda;
            $params[] = $busqueda;
        }
        if (!empty($filters['alumno_id'])) {
            $sql .= " AND alu.id = ?";
            $params[] = $filters['alumno_id'];
        }
        if (!empty($filters['tipo_registro'])) {
            $sql .= " AND det.estado = ?";
            $params[] = $filters['tipo_registro'];
        }
        if (!empty($filters['registro_estado'])) {
            $sql .= " AND reg.estado = ?";
            $params[] = $filters['registro_estado'];
        }
        if (!empty($filters['bloque_horario'])) {
            $sql .= " AND reg.bloque_horario = ?";
            $params[] = $filters['bloque_horario'];
        }
        if (!empty($filters['anio'])) {
            $sql .= " AND cur.anio = ?";
            $params[] = $filters['anio'];
        }
        // Turno principal del curso (cursos.turno) o contraturno.
        $tipo = $filters['turno_tipo'] ?? '';
        if ($tipo === 'principal' || $tipo === 'contraturno') {
            $sql .= $tipo === 'principal' ? " AND reg.turno = cur.turno" : " AND reg.turno <> cur.turno";
        }
        if (empty($filters['incluir_anuladas']) || $filters['incluir_anuladas'] !== 'si') {
            $sql .= " AND reg.estado != 'anulada'";
        }

        return $sql;
    }

    public static function getStats($filters = []) {
        $stats = self::conteosPorEstado($filters);
        $stats['faltas_total'] = self::getFaltasTotalPoblacion($filters);
        return $stats;
    }

    /**
     * Conteos de detalles por estado para los filtros (una sola pasada,
     * sin COUNT DISTINCT), más las justificaciones de esos detalles.
     */
    public static function conteosPorEstado(array $filters): array {
        return self::memo('estados', $filters, function () use ($filters) {
            $db = Database::getConnection();
            $params = [];
            $sql = "SELECT COUNT(*) AS registros,
                        COUNT(DISTINCT det.alumno_id) AS alumnos,
                        COALESCE(SUM(det.estado = 'presente'), 0) AS presentes,
                        COALESCE(SUM(det.estado = 'ausente'), 0) AS ausentes,
                        COALESCE(SUM(det.estado = 'llegada_tarde'), 0) AS llegadas_tarde,
                        COALESCE(SUM(det.estado = 'retirado_anticipado'), 0) AS retiros_anticipados
                    FROM detalles_asistencia det
                    JOIN registros_asistencia reg ON det.registro_id = reg.id"
                    . self::joinsDeFiltros($filters) . "
                    WHERE 1=1";
            $sql = self::aplicarFiltrosComunes($sql, $filters, $params, false);
            $stmt = $db->prepare($sql);
            $stmt->execute($params);
            $stats = array_map('intval', $stmt->fetch(PDO::FETCH_ASSOC));

            $params = [];
            $sql = "SELECT COUNT(*) FROM justificaciones j
                    JOIN detalles_asistencia det ON det.id = j.detalle_id
                    JOIN registros_asistencia reg ON det.registro_id = reg.id"
                    . self::joinsDeFiltros($filters) . "
                    WHERE 1=1";
            $sql = self::aplicarFiltrosComunes($sql, $filters, $params, false);
            $stmt = $db->prepare($sql);
            $stmt->execute($params);
            $stats['justificaciones_total'] = (int) $stmt->fetchColumn();
            return $stats;
        });
    }

    private static function buildOrdenamientoSQL($ordenamiento) {
        $ordenamientos_permitidos = [
            'fecha_desc' => ' ORDER BY reg.fecha DESC',
            'fecha_asc' => ' ORDER BY reg.fecha ASC',
            'alumno_asc' => ' ORDER BY alu.apellido ASC, alu.nombre ASC',
            'curso_asc' => ' ORDER BY cur.anio ASC, cur.division ASC',
            'faltas_desc' => ' ORDER BY faltas_total DESC'
        ];

        return $ordenamientos_permitidos[$ordenamiento] ?? $ordenamientos_permitidos['fecha_desc'];
    }

    public static function getCursos() {
        $db = Database::getConnection();
        $stmt = $db->prepare("SELECT c.id, c.anio, c.division, c.turno, e.nombre as especialidad_nombre 
                             FROM cursos c 
                             LEFT JOIN especialidades e ON c.especialidad_id = e.id 
                             ORDER BY c.anio, c.division");
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function getEspecialidades() {
        $db = Database::getConnection();
        $stmt = $db->prepare("SELECT id, nombre FROM especialidades ORDER BY nombre");
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function getMaterias() {
        $db = Database::getConnection();
        $stmt = $db->prepare("SELECT id, nombre FROM materias ORDER BY nombre");
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function getPreceptores() {
        $db = Database::getConnection();
        $stmt = $db->prepare("SELECT id, nombre, apellido FROM usuarios WHERE rol = 'preceptor' AND estado = 'activo' ORDER BY apellido, nombre");
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function getAniosDisponibles() {
        $db = Database::getConnection();
        $stmt = $db->prepare("SELECT DISTINCT anio FROM cursos ORDER BY anio");
        $stmt->execute();
        $result = $stmt->fetchAll(PDO::FETCH_COLUMN);
        return $result;
    }

    public static function getAlumnosDisponibles($filters = [], $search = '') {
        $db = Database::getConnection();
        $params = [];

        require_once __DIR__ . '/Matricula.php';
        $params[] = Matricula::cicloLectivoActual();
        $sql = "SELECT DISTINCT alu.id, alu.nombre, alu.apellido, alu.dni,
                       cur.anio, cur.division, esp.nombre as especialidad
                FROM usuarios alu
                JOIN alumno_cursos ac ON alu.id = ac.alumno_id AND ac.ciclo_lectivo = ?
                JOIN cursos cur ON ac.curso_id = cur.id
                LEFT JOIN especialidades esp ON cur.especialidad_id = esp.id
                WHERE alu.rol = 'alumno' AND alu.estado = 'activo'";

        if (!empty($filters['curso_id'])) {
            $sql .= " AND cur.id = ?";
            $params[] = $filters['curso_id'];
        }

        if (!empty($search)) {
            $searchTerm = '%' . $search . '%';
            // Nombre, apellido, "apellido nombre", "nombre apellido" o DNI.
            $sql .= " AND (CONCAT(alu.apellido, ' ', alu.nombre) LIKE ? OR CONCAT(alu.nombre, ' ', alu.apellido) LIKE ? OR alu.dni LIKE ?)";
            $searchTerm = '%' . str_replace(',', '', $search) . '%';
            $params[] = $searchTerm;
            $params[] = $searchTerm;
            $params[] = $searchTerm;
        }

        $sql .= " ORDER BY alu.apellido, alu.nombre LIMIT 20";

        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function getReportStats($filters = []) {
        // Mismos filtros que el resto de Reportes (aplicarFiltrosComunes),
        // así las tarjetas y la tabla responden siempre a la misma población.
        $stats = self::conteosPorEstado($filters);
        $faltas_total = self::getFaltasTotalPoblacion($filters);
        $alumnoDias = self::alumnoDias($filters);

        return [
            'asistencia_general' => self::porcentajeAsistencia($alumnoDias, $faltas_total) ?? 0,
            'llegadas_tarde' => $stats['llegadas_tarde'],
            'justificaciones_total' => $stats['justificaciones_total'],
            'retiros_anticipados' => $stats['retiros_anticipados'],
            'faltas_total' => $faltas_total
        ];
    }

    /**
     * Suma total de faltas (resumen_asistencia_diaria) para toda la
     * población filtrada, deduplicando primero los pares
     * (alumno, curso, fecha, turno) — mismo criterio que getFaltasPorAlumno,
     * pero sin agrupar por alumno (para las KPI cards de Reportes).
     */
    private static function getFaltasTotalPoblacion(array $filters): float {
        $total = 0.0;
        foreach (self::faltasPorCursoYAlumno($filters) as $alumnos) {
            $total += array_sum(array_column($alumnos, 'faltas'));
        }
        return $total;
    }


    // ------------------------------------------------------------------
    // Asistencia e inasistencias con UN solo criterio (el del resto del
    // sistema): las faltas salen de resumen_asistencia_diaria (turno
    // principal y contraturno, tope 1 por día) y la base son los días con
    // clase (diasConClasePorCurso). Para un alumno:
    //   Asistencia % = (días con clase − faltas) / días con clase.
    // Para un curso o la escuela se suman los de cada alumno: la base es
    // días con clase del curso × alumnos con tomas en ese curso.
    // Lo usan las tarjetas y gráficos de Reportes, el panel del Directivo y
    // el panel del Admin, así todos muestran las mismas cifras.
    // ------------------------------------------------------------------

    /** Porcentaje de asistencia, o null si no hubo tomas. */
    public static function porcentajeAsistencia(int $alumnoDias, float $faltas): ?float {
        return CalculadoraFaltas::porcentajeAsistencia($alumnoDias, $faltas);
    }

    /**
     * Base del porcentaje para los filtros de Reportes: suma, por curso, de
     * días con clase × alumnos con tomas en ese curso.
     */
    private static function alumnoDias(array $filters): int {
        return array_sum(array_column(self::asistenciaPorCurso($filters), 'alumno_dias'));
    }

    /**
     * Asistencia de un día: alumno-días con toma, faltas y porcentaje.
     * Devuelve null si ese día no hubo ninguna toma.
     */
    public static function asistenciaDelDia(string $fecha): ?array {
        $filtros = ['fecha_desde' => $fecha, 'fecha_hasta' => $fecha];
        $alumnoDias = self::alumnoDias($filtros);
        if ($alumnoDias === 0) return null;
        $faltas = self::getFaltasTotalPoblacion($filtros);
        return [
            'fecha' => $fecha,
            'alumnos' => $alumnoDias,
            'faltas' => $faltas,
            'porcentaje' => self::porcentajeAsistencia($alumnoDias, $faltas),
        ];
    }

    /** Última fecha con alguna toma no anulada (opcionalmente, anterior a $antesDe). */
    public static function ultimaFechaConTomas(?string $antesDe = null): ?string {
        $db = Database::getConnection();
        if ($antesDe !== null) {
            $stmt = $db->prepare("SELECT MAX(fecha) FROM registros_asistencia WHERE estado != 'anulada' AND fecha < ?");
            $stmt->execute([$antesDe]);
        } else {
            $stmt = $db->query("SELECT MAX(fecha) FROM registros_asistencia WHERE estado != 'anulada'");
        }
        $fecha = $stmt->fetchColumn();
        return $fecha ?: null;
    }

    /**
     * Asistencia por curso para los filtros de Reportes (más el año del
     * curso, opcional). Una fila por curso con tomas: días con clase,
     * alumnos, alumno-días (días con clase × alumnos), faltas, % de
     * asistencia y % de ausentismo.
     */
    public static function asistenciaPorCurso(array $filters = [], string $anio = ''): array {
        return self::memo('cursos', $filters + ['__anio' => $anio], function () use ($filters, $anio) {
            $porCurso = self::faltasPorCursoYAlumno($filters, $anio);
            if (!$porCurso) return [];
            $ids = array_keys($porCurso);
            $in = implode(',', array_fill(0, count($ids), '?'));
            $stmt = Database::getConnection()->prepare("SELECT c.id, c.anio, c.division, c.turno, esp.nombre AS especialidad
                    FROM cursos c LEFT JOIN especialidades esp ON esp.id = c.especialidad_id
                    WHERE c.id IN ($in) ORDER BY c.anio, c.division");
            $stmt->execute($ids);
            $diasPorCurso = self::diasConClasePorCurso($ids, $filters);
            return array_map(function ($r) use ($diasPorCurso, $porCurso) {
                $alumnos = $porCurso[(int) $r['id']];
                $dias = $diasPorCurso[(int) $r['id']] ?? 0;
                $cantidad = count($alumnos);
                $faltas = (float) array_sum(array_column($alumnos, 'faltas'));
                $asistencia = CalculadoraFaltas::porcentajeCurso($dias, $cantidad, $faltas) ?? 0;
                return [
                    'curso_id' => (int) $r['id'],
                    'division' => $r['anio'] . '° ' . $r['division'],
                    'especialidad' => $r['especialidad'],
                    'turno' => $r['turno'],
                    'dias_con_clase' => $dias,
                    'alumnos' => $cantidad,
                    'alumno_dias' => $dias * $cantidad,
                    'faltas' => $faltas,
                    'porcentaje' => $asistencia,
                    'porcentaje_ausentismo' => round(100 - $asistencia, 1),
                ];
            }, $stmt->fetchAll(PDO::FETCH_ASSOC));
        });
    }

    /** % de asistencia por división (gráfico de Reportes y del Directivo). */
    public static function getPresentismoPorDivision($filters = [], $anio_grafico = '') {
        return array_map(fn($c) => [
            'division' => $c['division'],
            'especialidad' => $c['especialidad'],
            'porcentaje' => $c['porcentaje'],
        ], self::asistenciaPorCurso($filters, (string) $anio_grafico));
    }

    /** Los 6 cursos con más ausentismo, y el de mayor y menor (tarjetas de Reportes). */
    public static function getInasistenciasPorCurso($filters = []) {
        $cursos = self::asistenciaPorCurso($filters);
        usort($cursos, fn($a, $b) => $b['porcentaje_ausentismo'] <=> $a['porcentaje_ausentismo']);
        $inasistencias = array_map(fn($c) => [
            'division' => $c['division'],
            'especialidad' => $c['especialidad'],
            'turno' => $c['turno'],
            'dias_con_clase' => $c['dias_con_clase'],
            'alumnos' => $c['alumnos'],
            'porcentaje_ausentismo' => $c['porcentaje_ausentismo'],
        ], array_slice($cursos, 0, 6));
        $mayor = $inasistencias[0] ?? null;
        $mejor = null;
        foreach ($inasistencias as $c) {
            if (!$mejor || $c['porcentaje_ausentismo'] < $mejor['porcentaje_ausentismo']) $mejor = $c;
        }
        return [
            'cursos' => $inasistencias,
            'mayor_ausentismo' => $mayor,
            'mejor_asistencia' => $mejor,
        ];
    }

    /**
     * Total de faltas acumuladas de UN alumno, sin filtro de fecha (todo el
     * histórico en resumen_asistencia_diaria). Es una simple SUMA sobre esa
     * tabla — no hay riesgo de fan-out porque ya tiene una sola fila por
     * (alumno, curso, fecha, turno). Usado para el límite institucional de
     * faltas (Configuración); no modifica ninguna consulta existente.
     */
    /**
     * Faltas del alumno en un ciclo lectivo (por defecto el vigente), según
     * resumen_asistencia_diaria. Es la única fuente de "faltas del alumno"
     * para los paneles de alumno, tutor y directivo y para las alertas, así
     * las cifras coinciden en todos lados (3.5).
     */
    public static function getFaltasTotalAlumno(int $alumnoId, ?int $ciclo = null): float {
        require_once __DIR__ . '/Matricula.php';
        $ciclo = $ciclo ?: Matricula::cicloLectivoActual();
        $db = Database::getConnection();
        $stmt = $db->prepare("SELECT COALESCE(SUM(faltas_total), 0) as total FROM resumen_asistencia_diaria
                              WHERE alumno_id = ? AND fecha BETWEEN ? AND ?");
        $stmt->execute([$alumnoId, "$ciclo-01-01", "$ciclo-12-31"]);
        return (float) $stmt->fetch(PDO::FETCH_ASSOC)['total'];
    }

    /**
     * getFaltasTotalAlumno para varios alumnos en una sola consulta:
     * [alumno_id => faltas] (los que no tienen faltas quedan en 0).
     */
    public static function faltasTotalesAlumnos(array $alumnoIds, ?int $ciclo = null): array {
        require_once __DIR__ . '/Matricula.php';
        $alumnoIds = array_values(array_unique(array_filter(array_map('intval', $alumnoIds))));
        if (!$alumnoIds) return [];
        $ciclo = $ciclo ?: Matricula::cicloLectivoActual();
        $in = implode(',', array_fill(0, count($alumnoIds), '?'));
        $stmt = Database::getConnection()->prepare("SELECT alumno_id, COALESCE(SUM(faltas_total), 0) AS total
                FROM resumen_asistencia_diaria
                WHERE alumno_id IN ($in) AND fecha BETWEEN ? AND ?
                GROUP BY alumno_id");
        $stmt->execute([...$alumnoIds, "$ciclo-01-01", "$ciclo-12-31"]);
        $mapa = array_fill_keys($alumnoIds, 0.0);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) $mapa[(int) $r['alumno_id']] = (float) $r['total'];
        return $mapa;
    }

    /**
     * "Mis faltas por materia" del alumno: sus clases con toma (registros
     * no anulados) entre $desde y $hasta, sin pasar de hoy, resumidas por
     * materia con CalculadoraFaltas::resumenPorMateria.
     */
    public static function faltasPorMateriaAlumno(int $alumnoId, string $desde, string $hasta): array {
        $hasta = min($hasta, date('Y-m-d'));
        $db = Database::getConnection();
        $stmt = $db->prepare("SELECT mat.nombre AS materia, det.estado
                              FROM detalles_asistencia det
                              JOIN registros_asistencia reg ON reg.id = det.registro_id
                              JOIN materias mat ON mat.id = reg.materia_id
                              WHERE det.alumno_id = ? AND reg.estado != 'anulada'
                                AND reg.fecha BETWEEN ? AND ?");
        $stmt->execute([$alumnoId, $desde, $hasta]);
        return CalculadoraFaltas::resumenPorMateria($stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /**
     * Bloques "sin toma" de un alumno entre dos fechas: turno principal o
     * contraturno con clases según el horario pero sin toma de asistencia
     * (resumen_asistencia_diaria.sin_toma = 1). No son presentes ni 0 faltas:
     * los paneles los muestran como "Sin toma".
     * @return array<int, array{fecha: string, turno: string}>
     */
    public static function bloquesSinTomaAlumno(int $alumnoId, string $desde, string $hasta): array {
        $db = Database::getConnection();
        $stmt = $db->prepare("SELECT fecha, turno FROM resumen_asistencia_diaria
                              WHERE alumno_id = ? AND sin_toma = 1 AND fecha BETWEEN ? AND ?
                              ORDER BY fecha DESC, turno");
        $stmt->execute([$alumnoId, $desde, $hasta]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Bloques sin toma por curso y fecha desde $desde (para preceptor y
     * directivo). $cursoIds null = todos los cursos.
     * @return array<int, array{curso_id: int, anio: int, division: int, fecha: string, turno: string, alumnos: int}>
     */
    public static function bloquesSinTomaCursos(?array $cursoIds, string $desde, int $limite = 50): array {
        $db = Database::getConnection();
        $params = [$desde];
        $filtro = '';
        if ($cursoIds !== null) {
            $cursoIds = array_values(array_map('intval', $cursoIds));
            if (!$cursoIds) return [];
            $filtro = ' AND r.curso_id IN (' . implode(',', array_fill(0, count($cursoIds), '?')) . ')';
            array_push($params, ...$cursoIds);
        }
        $stmt = $db->prepare("SELECT r.curso_id, c.anio, c.division, r.fecha, r.turno, COUNT(*) AS alumnos
                              FROM resumen_asistencia_diaria r
                              JOIN cursos c ON c.id = r.curso_id
                              WHERE r.sin_toma = 1 AND r.fecha >= ?$filtro
                              GROUP BY r.curso_id, c.anio, c.division, r.fecha, r.turno
                              ORDER BY r.fecha DESC, c.anio, c.division
                              LIMIT " . max(1, min(500, $limite)));
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
