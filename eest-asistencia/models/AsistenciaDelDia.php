<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/DetalleDia.php';
require_once __DIR__ . '/CalculadoraFaltas.php';
require_once __DIR__ . '/Matricula.php';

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
        'ausente_con_presente' => ['texto' => 'Ausente con presente', 'clase' => 'ausente-con-presente'],
        'retirado_anticipado' => ['texto' => 'Retiro anticipado', 'clase' => 'retiro'],
        'justificado' => ['texto' => 'Justificado', 'clase' => 'justificado'],
        'sin_toma' => ['texto' => 'Sin toma', 'clase' => 'sin-toma'],
    ];

    /**
     * Cuenta los estados del día (función pura). $estadosDia: un estado del
     * día por alumno con toma. Los cuatro números del Panel agrupan así:
     * Presentes = presente; Ausentes = ausente + justificado; Llegadas tarde
     * = llegada tarde + ausente con presente (llegó, pero con más de 15
     * minutos); Retiros anticipados = retirado anticipado. Cada alumno
     * cuenta una sola vez.
     */
    public static function contar(array $estadosDia): array {
        $n = array_fill_keys(['presente', 'ausente', 'justificado', 'llegada_tarde', 'ausente_con_presente', 'retirado_anticipado'], 0);
        foreach ($estadosDia as $estado) {
            if (isset($n[$estado])) $n[$estado]++;
        }
        return [
            'alumnos' => array_sum($n),
            'porEstado' => $n,
            'presentes' => $n['presente'],
            'ausentes' => $n['ausente'] + $n['justificado'],
            'ausentesSinJustificar' => $n['ausente'],
            'justificados' => $n['justificado'],
            'tarde' => $n['llegada_tarde'] + $n['ausente_con_presente'],
            'retiros' => $n['retirado_anticipado'],
        ];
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
        $sql = "SELECT det.alumno_id, det.estado, det.hora_llegada, det.hora_retiro,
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
            ];
        }
        return $filas;
    }
}
