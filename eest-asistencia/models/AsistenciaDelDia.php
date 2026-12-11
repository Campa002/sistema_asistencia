<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/DetalleDia.php';
require_once __DIR__ . '/CalculadoraFaltas.php';
require_once __DIR__ . '/Matricula.php';
require_once __DIR__ . '/Reporte.php';

/**
 * Asistencia de un día contada por ALUMNO (no por planilla ni por materia):
 * cada alumno con toma ese día queda en un solo estado del día
 * (DetalleDia::estadoDelDia, el mismo criterio del calendario del alumno).
 * La usan el Panel del Directivo ("Asistencia de hoy" y sus tarjetas) y la
 * sección Asistencia Institucional (alumno por alumno de un curso).
 */
class AsistenciaDelDia {

    /** Badge y texto de cada estado del día (sin_toma = no se tomó asistencia). */
    public const ESTADOS = [
        'presente' => ['texto' => 'Presente', 'clase' => 'presente'],
        'ausente' => ['texto' => 'Ausente', 'clase' => 'ausente'],
        'llegada_tarde' => ['texto' => 'Llegada tarde', 'clase' => 'tarde'],
        'retirado_anticipado' => ['texto' => 'Retiro anticipado', 'clase' => 'retiro'],
        'justificado' => ['texto' => 'Justificado', 'clase' => 'justificado'],
        'sin_toma' => ['texto' => 'Sin toma', 'clase' => 'sin-toma'],
    ];

    /**
     * Cuenta los estados del día (función pura). $estadosDia: un estado del
     * día por alumno con toma. Cada alumno cuenta una sola vez: Presentes =
     * los que asistieron (presente, llegada tarde o retiro anticipado, la
     * misma regla de los presentes del ciclo); Ausentes = ausente +
     * justificado. Presentes + Ausentes = alumnos. Llegadas tarde y Retiros
     * anticipados son parte de los Presentes.
     */
    public static function contar(array $estadosDia): array {
        $n = array_fill_keys(['presente', 'ausente', 'justificado', 'llegada_tarde', 'retirado_anticipado'], 0);
        foreach ($estadosDia as $estado) {
            if (isset($n[$estado])) $n[$estado]++;
        }
        return [
            'alumnos' => array_sum($n),
            'porEstado' => $n,
            'presentes' => CalculadoraFaltas::asistieronDeConteo($n),
            'ausentes' => $n['ausente'] + $n['justificado'],
            'ausentesSinJustificar' => $n['ausente'],
            'justificados' => $n['justificado'],
            'tarde' => $n['llegada_tarde'],
            'retiros' => $n['retirado_anticipado'],
        ];
    }

    /**
     * Color de las faltas del ciclo (función pura): 'maximo' (rojo) desde el
     * máximo de faltas, 'aviso' (amarillo) desde el primer aviso, '' debajo.
     * $umbrales = NotificacionFaltas::umbrales().
     */
    public static function nivelFaltas(float $faltas, array $umbrales): string {
        if (!empty($umbrales['maximo']) && $faltas >= $umbrales['maximo']) return 'maximo';
        if (!empty($umbrales['aviso']) && $faltas >= $umbrales['aviso']) return 'aviso';
        return '';
    }

    /** Hoy en Argentina (AAAA-MM-DD). */
    public static function hoy(): string {
        return (new DateTimeImmutable('now', new DateTimeZone('America/Argentina/Buenos_Aires')))->format('Y-m-d');
    }

    /**
     * Clases con toma de un día (registros no anulados), por alumno:
     * [alumno_id => [clase, ...]], ordenadas por horario. $cursoId null =
     * toda la escuela.
     */
    public static function clasesPorAlumno(string $fecha, ?int $cursoId = null): array {
        require_once __DIR__ . '/Asistencia.php';
        $db = Database::getConnection();
        $sql = "SELECT det.alumno_id, det.estado, det.hora_llegada, det.hora_retiro, reg.curso_id,
                       reg.turno, reg.bloque_horario, reg.hora_inicio, reg.hora_fin, mat.nombre AS materia
                FROM detalles_asistencia det
                JOIN registros_asistencia reg ON reg.id = det.registro_id
                JOIN materias mat ON mat.id = reg.materia_id
                WHERE reg.fecha = ? AND reg.estado != 'anulada'";
        $params = [$fecha];
        if ($cursoId !== null) {
            $sql .= " AND reg.curso_id = ?";
            $params[] = $cursoId;
        }
        $stmt = $db->prepare($sql . " ORDER BY reg.hora_inicio, mat.nombre");
        $stmt->execute($params);
        $porAlumno = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $turno = Asistencia::normalizeTurno($r['turno']);
            $porAlumno[(int) $r['alumno_id']][] = [
                'curso_id' => (int) $r['curso_id'],
                'materia' => $r['materia'],
                'horario' => str_replace(' - ', '–', Asistencia::getHorarioMostrable($turno, $r['bloque_horario'], $r['hora_inicio'], $r['hora_fin'])),
                'turno' => DetalleDia::TURNOS[$turno] ?? ucfirst($turno),
                'estado' => $r['estado'],
                'estado_texto' => DetalleDia::etiquetaEstado($r['estado'], $r['hora_llegada'], $r['hora_retiro']),
            ];
        }
        return $porAlumno;
    }

    /** ¿Hubo alguna toma (registro no anulado) ese día? $cursoId null = toda la escuela. */
    public static function huboToma(string $fecha, ?int $cursoId = null): bool {
        $db = Database::getConnection();
        $sql = "SELECT 1 FROM registros_asistencia WHERE fecha = ? AND estado != 'anulada'";
        $params = [$fecha];
        if ($cursoId !== null) {
            $sql .= " AND curso_id = ?";
            $params[] = $cursoId;
        }
        $stmt = $db->prepare($sql . " LIMIT 1");
        $stmt->execute($params);
        return (bool) $stmt->fetchColumn();
    }

    /**
     * Resumen de un día (toda la escuela o un curso): los conteos de
     * contar(), 'hayToma' y 'porcentaje' de asistencia del día
     * ((alumnos con toma − faltas del día) / alumnos con toma, con las
     * faltas de resumen_asistencia_diaria).
     */
    public static function resumen(string $fecha, ?int $cursoId = null): array {
        $clases = self::clasesPorAlumno($fecha, $cursoId);
        $estados = array_map(fn($c) => DetalleDia::estadoDelDia(array_column($c, 'estado')), $clases);
        $conteo = self::contar($estados);
        $porcentaje = null;
        if ($conteo['alumnos'] > 0) {
            $db = Database::getConnection();
            $in = implode(',', array_fill(0, count($clases), '?'));
            $sql = "SELECT COALESCE(SUM(faltas_total), 0) FROM resumen_asistencia_diaria WHERE fecha = ? AND alumno_id IN ($in)";
            $params = [$fecha, ...array_keys($clases)];
            if ($cursoId !== null) {
                $sql .= " AND curso_id = ?";
                $params[] = $cursoId;
            }
            $stmt = $db->prepare($sql);
            $stmt->execute($params);
            $porcentaje = CalculadoraFaltas::porcentajeAsistencia((float) $conteo['alumnos'], (float) $stmt->fetchColumn());
        }
        return $conteo + [
            'fecha' => $fecha,
            'hayToma' => $conteo['alumnos'] > 0,
            'porcentaje' => $porcentaje,
        ];
    }

    /**
     * Alumnos de un curso (matriculados activos en el ciclo de la fecha,
     * por apellido) con su estado del día, las clases de ese día y las
     * faltas acumuladas del ciclo lectivo (NotificacionFaltas).
     */
    public static function delCurso(int $cursoId, string $fecha): array {
        require_once __DIR__ . '/NotificacionFaltas.php';
        $db = Database::getConnection();
        $ciclo = (int) substr($fecha, 0, 4);
        $stmt = $db->prepare("SELECT u.id, u.nombre, u.apellido, u.dni
                              FROM alumno_cursos ac
                              JOIN usuarios u ON u.id = ac.alumno_id
                              WHERE ac.curso_id = ? AND ac.ciclo_lectivo = ? AND ac.estado = 'activo'
                              ORDER BY u.apellido, u.nombre");
        $stmt->execute([$cursoId, $ciclo]);
        $alumnos = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $clases = self::clasesPorAlumno($fecha, $cursoId);
        $faltas = NotificacionFaltas::faltasDelCicloDeAlumnos(array_column($alumnos, 'id'), $ciclo);
        $umbrales = NotificacionFaltas::umbrales();
        // Días del ciclo que asistió, en este curso (misma cuenta que los reportes).
        $presentes = Reporte::presentesPorAlumno(Reporte::filtrosCiclo($ciclo) + ['curso_id' => $cursoId]);
        $filas = [];
        foreach ($alumnos as $a) {
            $id = (int) $a['id'];
            $clasesAlumno = $clases[$id] ?? [];
            $estado = DetalleDia::estadoDelDia(array_column($clasesAlumno, 'estado')) ?? 'sin_toma';
            $filas[] = [
                'id' => $id,
                'nombre' => $a['apellido'] . ', ' . $a['nombre'],
                'dni' => (string) ($a['dni'] ?? ''),
                'estado' => $estado,
                'estado_texto' => self::ESTADOS[$estado]['texto'],
                'estado_clase' => self::ESTADOS[$estado]['clase'],
                'clases' => $clasesAlumno,
                'faltas' => (float) ($faltas[$id] ?? 0.0),
                'faltas_nivel' => self::nivelFaltas((float) ($faltas[$id] ?? 0.0), $umbrales),
                'presentes' => (float) ($presentes[$id]['presentes'] ?? 0),
            ];
        }
        return $filas;
    }

    /**
     * Asistencia de un día de toda la escuela, curso por curso (reporte
     * imprimible del Directivo): por cada curso activo, los conteos de
     * contar() y la lista de alumnos ausentes, con llegada tarde y con
     * retiro anticipado. Solo cursos con toma ese día.
     */
    public static function porCurso(string $fecha): array {
        $clases = self::clasesPorAlumno($fecha);
        $nombres = [];
        if ($clases) {
            $db = Database::getConnection();
            $in = implode(',', array_fill(0, count($clases), '?'));
            $stmt = $db->prepare("SELECT id, apellido, nombre FROM usuarios WHERE id IN ($in)");
            $stmt->execute(array_keys($clases));
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $u) $nombres[(int) $u['id']] = $u['apellido'] . ', ' . $u['nombre'];
        }
        $porCurso = [];
        foreach ($clases as $alumnoId => $c) {
            $estado = DetalleDia::estadoDelDia(array_column($c, 'estado'));
            $porCurso[$c[0]['curso_id']][$alumnoId] = $estado;
        }
        $orden = class_exists('Collator') ? new Collator('es_AR') : null;
        $filas = [];
        foreach (Matricula::cursosActivos() as $curso) {
            $estados = $porCurso[(int) $curso['id']] ?? [];
            if (!$estados) continue;
            $novedades = [];
            foreach ($estados as $alumnoId => $estado) {
                if ($estado === 'presente') continue;
                $novedades[] = [
                    'nombre' => $nombres[$alumnoId] ?? ('Alumno #' . $alumnoId),
                    'estado' => $estado,
                    'estado_texto' => self::ESTADOS[$estado]['texto'] ?? $estado,
                ];
            }
            usort($novedades, fn($a, $b) => $orden ? $orden->compare($a['nombre'], $b['nombre']) : strcmp($a['nombre'], $b['nombre']));
            $filas[] = self::contar($estados) + [
                'curso' => $curso['etiqueta'],
                'novedades' => $novedades,
            ];
        }
        return $filas;
    }

    /**
     * Busca alumnos por nombre, apellido o DNI (el DNI solo lo tienen
     * cargado algunos alumnos: usuarios.dni es opcional). Devuelve hasta
     * $limite alumnos con su curso del ciclo, las faltas del ciclo y los
     * tutores vinculados (vinculaciones aprobadas).
     */
    public static function buscarAlumnos(string $texto, int $limite = 15): array {
        require_once __DIR__ . '/NotificacionFaltas.php';
        $texto = trim($texto);
        if (mb_strlen($texto) < 2) return [];
        $db = Database::getConnection();
        $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $texto) . '%';
        $stmt = $db->prepare("SELECT id, nombre, apellido, dni, estado
                              FROM usuarios
                              WHERE rol = 'alumno'
                                AND (nombre LIKE ? OR apellido LIKE ? OR dni LIKE ?
                                     OR CONCAT(apellido, ', ', nombre) LIKE ? OR CONCAT(nombre, ' ', apellido) LIKE ?
                                     OR CONCAT(apellido, ' ', nombre) LIKE ?)
                              ORDER BY apellido, nombre
                              LIMIT " . max(1, $limite));
        $stmt->execute([$like, $like, $like, $like, $like, $like]);
        $alumnos = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if (!$alumnos) return [];

        $ids = array_map('intval', array_column($alumnos, 'id'));
        $ciclo = Matricula::cicloLectivoActual();
        $faltas = NotificacionFaltas::faltasDelCicloDeAlumnos($ids, $ciclo);
        $umbrales = NotificacionFaltas::umbrales();
        $presentes = Reporte::presentesPorAlumno(Reporte::filtrosCiclo($ciclo));
        $in = implode(',', array_fill(0, count($ids), '?'));
        $stmtT = $db->prepare("SELECT v.alumno_id, v.relacion, u.nombre, u.apellido, u.email, u.telefono
                               FROM vinculaciones v JOIN usuarios u ON u.id = v.padre_tutor_id
                               WHERE v.estado = 'aprobado' AND v.alumno_id IN ($in)
                               ORDER BY u.apellido, u.nombre");
        $stmtT->execute($ids);
        $tutores = [];
        foreach ($stmtT->fetchAll(PDO::FETCH_ASSOC) as $t) {
            $tutores[(int) $t['alumno_id']][] = [
                'nombre' => $t['apellido'] . ', ' . $t['nombre'],
                'relacion' => ucfirst((string) $t['relacion']),
                'email' => (string) $t['email'],
                'telefono' => (string) ($t['telefono'] ?? ''),
            ];
        }
        $etiquetas = array_column(Matricula::cursosActivos(), 'etiqueta', 'id');
        $resultado = [];
        foreach ($alumnos as $a) {
            $id = (int) $a['id'];
            $matricula = Matricula::actual($id, $ciclo);
            $curso = null;
            if ($matricula && $matricula['estado'] === 'activo') {
                $curso = $etiquetas[(int) $matricula['curso_id']] ?? Matricula::etiqueta($matricula);
            }
            $resultado[] = [
                'id' => $id,
                'nombre' => $a['apellido'] . ', ' . $a['nombre'],
                'dni' => (string) ($a['dni'] ?? ''),
                'curso' => $curso,
                'faltas' => (float) ($faltas[$id] ?? 0.0),
                'faltas_nivel' => self::nivelFaltas((float) ($faltas[$id] ?? 0.0), $umbrales),
                'presentes' => (float) ($presentes[$id]['presentes'] ?? 0),
                'ciclo' => $ciclo,
                'tutores' => $tutores[$id] ?? [],
            ];
        }
        return $resultado;
    }
}
