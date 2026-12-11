<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/Reporte.php';
require_once __DIR__ . '/CalculadoraFaltas.php';
require_once __DIR__ . '/NotificacionFaltas.php';
require_once __DIR__ . '/DetalleDia.php';
require_once __DIR__ . '/Matricula.php';

/**
 * Indicadores, gráficos y rankings de Admin → Reportes.
 *
 * No calcula faltas por su cuenta: todo sale del núcleo de Reporte
 * (Reporte::tablaDias y Reporte::faltasPorCursoYAlumno sobre
 * resumen_asistencia_diaria, y Reporte::diasConClasePorCurso), el mismo
 * que usan los paneles del Alumno, del Tutor, del Preceptor y del
 * Directivo. Así un alumno o un curso tiene las mismas cifras acá que en
 * su panel.
 *
 * Filtros (todos opcionales): fecha_desde, fecha_hasta, anio,
 * especialidad_id, curso_id, turno_tipo (principal | contraturno),
 * materia_id, preceptor_id, alumno_id.
 */
class Estadisticas {
    public const DIAS_SEMANA = [2 => 'Lunes', 3 => 'Martes', 4 => 'Miércoles', 5 => 'Jueves', 6 => 'Viernes'];

    // ------------------------------------------------------------------
    // Indicadores
    // ------------------------------------------------------------------

    /**
     * Tarjetas: días con clase, % de asistencia, faltas, llegadas tarde,
     * retiros, % de faltas justificadas y alumnos que llegaron a cada umbral
     * de alerta (por defecto 10, 20 y 28 faltas) dentro del período.
     */
    public static function indicadores(array $f): array {
        $porAlumno = self::faltasPorAlumno($f);
        $faltas = array_sum(array_column($porAlumno, 'faltas'));
        $justificadas = array_sum(array_column($porAlumno, 'justificadas'));
        $alumnoDias = array_sum(array_column(Reporte::asistenciaPorCurso($f), 'alumno_dias'));
        $conteos = Reporte::conteosPorEstado($f);

        $umbrales = [];
        foreach (NotificacionFaltas::umbrales() as $nivel => $valor) {
            $umbrales[$nivel] = [
                'umbral' => (float) $valor,
                'alumnos' => count(array_filter($porAlumno, fn($a) => $a['faltas'] >= (float) $valor)),
            ];
        }

        return [
            'dias_con_clase' => self::diasConClase($f),
            'presentes' => Reporte::presentesTotales($f)['presentes'],
            'porcentaje' => CalculadoraFaltas::porcentajeAsistencia($alumnoDias, $faltas),
            'faltas' => round($faltas, 2),
            'tardes' => (int) $conteos['llegadas_tarde'],
            'retiros' => (int) $conteos['retiros_anticipados'],
            'porcentaje_justificadas' => $faltas > 0 ? round($justificadas / $faltas * 100, 1) : null,
            'alumnos' => count($porAlumno),
            'umbrales' => $umbrales,
        ];
    }

    /**
     * Totales de asistencia del período (por defecto, tarjetas del panel del
     * Directivo con el ciclo lectivo): días con clase de la escuela,
     * presentes y días ausente (suma de los de cada alumno, contados por
     * día) y llegadas tarde (tomas con llegada tarde, como en Reportes).
     */
    public static function totalesAsistencia(array $f): array {
        $presentes = Reporte::presentesTotales($f);
        return [
            'dias_con_clase' => self::diasConClase($f),
            'presentes' => $presentes['presentes'],
            'ausentes' => $presentes['ausentes'],
            'llegadas_tarde' => (int) Reporte::conteosPorEstado($f)['llegadas_tarde'],
        ];
    }

    /**
     * Días con clase del período: fechas, hasta hoy, con al menos una toma
     * no anulada que cumple los filtros. Con un alumno, los de su curso
     * (como en su panel).
     */
    public static function diasConClase(array $f): int {
        if (!empty($f['alumno_id'])) {
            $cursos = array_keys(array_filter(Reporte::faltasPorCursoYAlumno($f), fn($a) => isset($a[(int) $f['alumno_id']])));
            $dias = Reporte::diasConClasePorCurso($cursos, $f);
            return $dias ? max($dias) : 0;
        }
        $filtros = array_diff_key($f, array_flip(['alumno_id', 'alumno_busqueda', 'tipo_registro']));
        $hoy = date('Y-m-d');
        $filtros['fecha_hasta'] = min($filtros['fecha_hasta'] ?? $hoy, $hoy);
        $params = [];
        $sql = "SELECT DISTINCT reg.fecha FROM registros_asistencia reg
                JOIN cursos cur ON cur.id = reg.curso_id WHERE 1=1";
        $sql = Reporte::aplicarFiltrosComunes($sql, $filtros, $params, false);
        $stmt = Database::getConnection()->prepare($sql);
        $stmt->execute($params);
        return CalculadoraFaltas::contarDiasConClase($stmt->fetchAll(PDO::FETCH_COLUMN), $hoy);
    }

    /**
     * Período anterior para comparar las tarjetas, o null si no hay uno
     * comparable (ciclo lectivo completo o sin fechas).
     * Mes, mes anterior → el mes previo; semana → la semana previa (si el
     * período está en curso, solo hasta el mismo día); hoy → el último día
     * con tomas antes; rango libre → los mismos días corridos
     * inmediatamente antes.
     *
     * @return array{desde: string, hasta: string}|null
     */
    public static function periodoAnterior(string $periodo, string $desde, string $hasta): ?array {
        if ($desde === '' || $hasta === '' || $periodo === 'ciclo') return null;
        $d = new DateTimeImmutable($desde);
        $h = new DateTimeImmutable($hasta);
        // Un período en curso (este mes, esta semana) se compara con el mismo
        // tramo del anterior: del 1 al 4 de diciembre contra del 1 al 4 de
        // noviembre, no contra noviembre completo.
        $hoy = new DateTimeImmutable(date('Y-m-d'));
        $enCurso = $h > $hoy && $d <= $hoy;
        switch ($periodo) {
            case 'mes':
            case 'mes_anterior':
                $ini = $d->modify('first day of previous month');
                $fin = $ini->modify('last day of this month');
                if ($enCurso) {
                    $dia = min((int) $hoy->format('j'), (int) $fin->format('j'));
                    $fin = $ini->setDate((int) $ini->format('Y'), (int) $ini->format('n'), $dia);
                }
                return ['desde' => $ini->format('Y-m-d'), 'hasta' => $fin->format('Y-m-d')];
            case 'semana':
                $fin = $enCurso ? $hoy : $h;
                return ['desde' => $d->modify('-7 days')->format('Y-m-d'), 'hasta' => $fin->modify('-7 days')->format('Y-m-d')];
            case 'hoy':
                $ultima = Reporte::ultimaFechaConTomas($desde);
                return $ultima ? ['desde' => $ultima, 'hasta' => $ultima] : null;
            default:
                $dias = (int) $d->diff($h)->days + 1;
                return ['desde' => $d->modify("-$dias days")->format('Y-m-d'), 'hasta' => $d->modify('-1 day')->format('Y-m-d')];
        }
    }

    /**
     * Diferencia de cada tarjeta con el período anterior. Para los
     * porcentajes, en puntos; para el resto, en cantidad.
     */
    public static function variaciones(array $actual, ?array $anterior): array {
        if (!$anterior) return [];
        $claves = ['dias_con_clase', 'presentes', 'porcentaje', 'faltas', 'tardes', 'retiros', 'porcentaje_justificadas'];
        $var = [];
        foreach ($claves as $k) {
            if (($actual[$k] ?? null) === null || ($anterior[$k] ?? null) === null) continue;
            $var[$k] = ['anterior' => $anterior[$k], 'diferencia' => round($actual[$k] - $anterior[$k], 2)];
        }
        foreach ($actual['umbrales'] as $nivel => $u) {
            $prev = $anterior['umbrales'][$nivel]['alumnos'] ?? null;
            if ($prev !== null) $var['umbral_' . $nivel] = ['anterior' => $prev, 'diferencia' => $u['alumnos'] - $prev];
        }
        return $var;
    }

    // ------------------------------------------------------------------
    // Gráficos
    // ------------------------------------------------------------------

    /**
     * Evolución del % de asistencia: por día (hasta 31 días), por semana
     * (hasta 4 meses) o por mes. Base: alumnos con toma de cada día.
     * @return list<array{etiqueta: string, desde: string, porcentaje: ?float, faltas: float}>
     */
    public static function evolucion(array $f): array {
        $filas = Reporte::agregarDias($f, 'x.fecha, COUNT(DISTINCT x.alumno_id, x.curso_id) AS alumnos, COALESCE(SUM(x.faltas), 0) AS faltas', 'x.fecha');
        if (!$filas) return [];
        usort($filas, fn($a, $b) => strcmp($a['fecha'], $b['fecha']));
        $primera = new DateTimeImmutable($filas[0]['fecha']);
        $ultima = new DateTimeImmutable(end($filas)['fecha']);
        $rango = (int) $primera->diff($ultima)->days + 1;
        $modo = $rango <= 31 ? 'dia' : ($rango <= 122 ? 'semana' : 'mes');
        $meses = ['', 'Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun', 'Jul', 'Ago', 'Sep', 'Oct', 'Nov', 'Dic'];

        $grupos = [];
        foreach ($filas as $r) {
            $d = new DateTimeImmutable($r['fecha']);
            if ($modo === 'dia') {
                $clave = $r['fecha'];
                $etiqueta = $d->format('d/m');
            } elseif ($modo === 'semana') {
                $lunes = $d->modify('monday this week');
                $clave = $lunes->format('Y-m-d');
                $etiqueta = 'Sem. ' . $lunes->format('d/m');
            } else {
                $clave = $d->format('Y-m');
                $etiqueta = $meses[(int) $d->format('n')];
            }
            $grupos[$clave] ??= ['etiqueta' => $etiqueta, 'desde' => $clave, 'base' => 0, 'faltas' => 0.0];
            $grupos[$clave]['base'] += (int) $r['alumnos'];
            $grupos[$clave]['faltas'] += (float) $r['faltas'];
        }
        return array_values(array_map(fn($g) => [
            'etiqueta' => $g['etiqueta'],
            'desde' => $g['desde'],
            'porcentaje' => CalculadoraFaltas::porcentajeAsistencia($g['base'], $g['faltas']),
            'faltas' => round($g['faltas'], 2),
        ], $grupos));
    }

    /**
     * Faltas por día de la semana: total, días con clase de ese día y
     * promedio de faltas por día de clase.
     */
    public static function faltasPorDiaSemana(array $f): array {
        $filas = Reporte::agregarDias($f, 'DAYOFWEEK(x.fecha) AS dow, COALESCE(SUM(x.faltas), 0) AS faltas, COUNT(DISTINCT x.fecha) AS dias', 'DAYOFWEEK(x.fecha)');
        $porDia = [];
        foreach ($filas as $r) $porDia[(int) $r['dow']] = $r;
        $resultado = [];
        foreach (self::DIAS_SEMANA as $dow => $nombre) {
            $faltas = (float) ($porDia[$dow]['faltas'] ?? 0);
            $dias = (int) ($porDia[$dow]['dias'] ?? 0);
            $resultado[] = ['dia' => $nombre, 'faltas' => round($faltas, 2), 'dias' => $dias,
                            'promedio' => $dias > 0 ? round($faltas / $dias, 2) : 0];
        }
        return $resultado;
    }

    /**
     * Faltas por materia: cada clase suma según su estado (mismos pesos que
     * "Mis faltas por materia" del alumno, CalculadoraFaltas::PESOS).
     * @return list<array{materia: string, clases: int, faltas: float, porcentaje: ?float}>
     */
    public static function faltasPorMateria(array $f, int $limite = 12): array {
        $params = [];
        $sql = "SELECT m.nombre AS materia, det.estado, COUNT(*) AS n
                FROM detalles_asistencia det
                JOIN registros_asistencia reg ON det.registro_id = reg.id"
                . Reporte::joinsDeFiltros($f) . "
                JOIN materias m ON m.id = reg.materia_id
                WHERE 1=1";
        $sql = Reporte::aplicarFiltrosComunes($sql, $f, $params, false);
        $sql .= " GROUP BY m.nombre, det.estado";
        $stmt = Database::getConnection()->prepare($sql);
        $stmt->execute($params);
        $porMateria = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $m = $r['materia'];
            $porMateria[$m] ??= ['materia' => $m, 'clases' => 0, 'faltas' => 0.0];
            $porMateria[$m]['clases'] += (int) $r['n'];
            $porMateria[$m]['faltas'] += (int) $r['n'] * (CalculadoraFaltas::PESOS[$r['estado']] ?? 1.0);
        }
        $filas = array_map(fn($m) => $m + ['porcentaje' => CalculadoraFaltas::porcentajeAsistencia($m['clases'], $m['faltas'])], array_values($porMateria));
        foreach ($filas as &$m) $m['faltas'] = round($m['faltas'], 2);
        unset($m);
        usort($filas, fn($a, $b) => [$b['faltas'], $a['materia']] <=> [$a['faltas'], $b['materia']]);
        return array_slice($filas, 0, $limite);
    }

    /**
     * Faltas en el turno principal del curso y en el contraturno, con la
     * cantidad de jornadas (alumno y día) con toma de cada uno.
     */
    public static function principalVsContraturno(array $f): array {
        $filas = Reporte::agregarDias($f,
            '(x.turno = c.turno) AS principal, COALESCE(SUM(x.faltas), 0) AS faltas, COUNT(*) AS jornadas',
            '(x.turno = c.turno)', 'JOIN cursos c ON c.id = x.curso_id');
        $res = ['principal' => ['faltas' => 0.0, 'jornadas' => 0], 'contraturno' => ['faltas' => 0.0, 'jornadas' => 0]];
        foreach ($filas as $r) {
            if ($r['principal'] === null) continue;
            $k = (int) $r['principal'] === 1 ? 'principal' : 'contraturno';
            $res[$k] = ['faltas' => round((float) $r['faltas'], 2), 'jornadas' => (int) $r['jornadas']];
        }
        return $res;
    }

    /**
     * Alumnos por tramo de faltas en el período (0–9, 10–19, 20–27, 28 o
     * más, según los umbrales configurados).
     * @return list<array{tramo: string, desde: float, alumnos: int}>
     */
    public static function tramos(array $f): array {
        $u = array_values(array_map('floatval', NotificacionFaltas::umbrales()));
        sort($u);
        $limites = array_merge([0.0], $u);
        $tramos = [];
        foreach ($limites as $i => $desde) {
            $hasta = $limites[$i + 1] ?? null;
            $etiqueta = $hasta === null ? self::num($desde) . ' o más' : self::num($desde) . '–' . self::num($hasta - 1);
            $tramos[] = ['tramo' => $etiqueta, 'desde' => $desde, 'hasta' => $hasta, 'alumnos' => 0];
        }
        foreach (self::faltasPorAlumno($f) as $a) {
            foreach (array_reverse(array_keys($tramos)) as $i) {
                if ($a['faltas'] >= $tramos[$i]['desde']) { $tramos[$i]['alumnos']++; break; }
            }
        }
        return array_map(fn($t) => ['tramo' => $t['tramo'], 'desde' => $t['desde'], 'alumnos' => $t['alumnos']], $tramos);
    }

    // ------------------------------------------------------------------
    // Rankings
    // ------------------------------------------------------------------

    public const ORDENES_ALUMNOS = ['faltas', 'porcentaje', 'alumno', 'curso', 'tardes', 'retiros', 'justificadas', 'dias', 'presentes'];

    /**
     * Todos los alumnos con tomas en el período, con días con clase de su
     * curso, presentes (días que asistió), faltas, % de asistencia, faltas
     * justificadas, llegadas tarde y retiros, ordenados por $orden ($dir:
     * asc | desc).
     */
    public static function rankingAlumnos(array $f, string $orden = 'faltas', string $dir = 'desc'): array {
        $porCurso = Reporte::faltasPorCursoYAlumno($f);
        if (!$porCurso) return [];
        $diasCurso = Reporte::diasConClasePorCurso(array_keys($porCurso), $f);
        $conteos = self::conteosAgrupados($f, 'det.alumno_id');
        $presentes = Reporte::presentesPorAlumno($f);

        // Un alumno que cambió de curso en el período suma ambos; se
        // muestra el curso donde tuvo más días con toma.
        $alumnos = [];
        foreach ($porCurso as $cursoId => $lista) {
            foreach ($lista as $alumnoId => $d) {
                $a = &$alumnos[$alumnoId];
                $a ??= ['alumno_id' => $alumnoId, 'faltas' => 0.0, 'justificadas' => 0.0, 'dias_toma' => 0, 'curso_id' => $cursoId, 'dias_curso' => 0];
                $a['faltas'] += $d['faltas'];
                $a['justificadas'] += $d['justificadas'];
                if ($d['dias'] > $a['dias_toma']) $a['curso_id'] = $cursoId;
                $a['dias_toma'] = max($a['dias_toma'], $d['dias']);
                $a['dias_curso'] = max($a['dias_curso'], $diasCurso[$cursoId] ?? 0);
                unset($a);
            }
        }

        $ids = array_keys($alumnos);
        $in = implode(',', array_fill(0, count($ids), '?'));
        $stmt = Database::getConnection()->prepare("SELECT id, nombre, apellido, dni FROM usuarios WHERE id IN ($in)");
        $stmt->execute($ids);
        $personas = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $p) $personas[(int) $p['id']] = $p;
        $cursos = self::etiquetasCursos();

        $filas = [];
        foreach ($alumnos as $id => $a) {
            $p = $personas[$id] ?? ['nombre' => '', 'apellido' => '', 'dni' => ''];
            $c = $cursos[$a['curso_id']] ?? ['etiqueta' => '-', 'anio' => 0, 'division' => 0, 'especialidad' => null];
            $filas[] = [
                'alumno_id' => $id,
                'alumno' => trim($p['apellido'] . ', ' . $p['nombre'], ', '),
                'dni' => $p['dni'],
                'curso_id' => $a['curso_id'],
                'curso' => $c['etiqueta'],
                'curso_orden' => sprintf('%02d-%02d', $c['anio'], $c['division']),
                'especialidad' => $c['especialidad'],
                'dias' => $a['dias_curso'],
                'presentes' => $presentes[$id]['presentes'] ?? 0,
                'faltas' => round($a['faltas'], 2),
                'porcentaje' => CalculadoraFaltas::porcentajeAsistencia($a['dias_curso'], $a['faltas']),
                'justificadas' => round($a['justificadas'], 2),
                'tardes' => $conteos[$id]['tardes'] ?? 0,
                'retiros' => $conteos[$id]['retiros'] ?? 0,
            ];
        }
        return self::ordenar($filas, $orden, $dir);
    }

    /** Cursos con tomas en el período: asistencia, presentes, faltas, tardes, retiros y alumnos en cada umbral. */
    public static function rankingCursos(array $f): array {
        $conteos = self::conteosAgrupados($f, 'reg.curso_id');
        $porCurso = Reporte::faltasPorCursoYAlumno($f);
        $presentes = Reporte::presentesPorCursoYAlumno($f);
        $umbrales = NotificacionFaltas::umbrales();
        $segundoAviso = (float) ($umbrales['segundo_aviso'] ?? 20);
        $filas = [];
        foreach (Reporte::asistenciaPorCurso($f) as $c) {
            $id = $c['curso_id'];
            $filas[] = $c + [
                'presentes' => array_sum(array_column($presentes[$id] ?? [], 'presentes')),
                'tardes' => $conteos[$id]['tardes'] ?? 0,
                'retiros' => $conteos[$id]['retiros'] ?? 0,
                'alumnos_segundo_aviso' => count(array_filter($porCurso[$id] ?? [], fn($a) => $a['faltas'] >= $segundoAviso)),
            ];
        }
        usort($filas, fn($a, $b) => [$b['porcentaje_ausentismo'], $a['division']] <=> [$a['porcentaje_ausentismo'], $b['division']]);
        return $filas;
    }

    // ------------------------------------------------------------------
    // Detalle de un alumno
    // ------------------------------------------------------------------

    /**
     * Todo lo que muestra el detalle del alumno en Reportes, dentro del
     * período filtrado: resumen, calendario, faltas por materia,
     * justificaciones, retiros y alertas. null si el alumno no existe.
     */
    public static function detalleAlumno(int $alumnoId, array $f): ?array {
        $db = Database::getConnection();
        $ciclo = Matricula::cicloLectivoActual();
        $stmt = $db->prepare("SELECT u.id, u.nombre, u.apellido, u.dni, u.email, u.estado,
                                     c.id AS curso_id, c.anio, c.division, c.turno, esp.nombre AS especialidad
                              FROM usuarios u
                              LEFT JOIN alumno_cursos ac ON ac.alumno_id = u.id AND ac.ciclo_lectivo = ?
                              LEFT JOIN cursos c ON c.id = ac.curso_id
                              LEFT JOIN especialidades esp ON esp.id = c.especialidad_id
                              WHERE u.id = ? AND u.rol = 'alumno' LIMIT 1");
        $stmt->execute([$ciclo, $alumnoId]);
        $alumno = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$alumno) return null;

        $f['alumno_id'] = $alumnoId;
        $desde = $f['fecha_desde'] ?: "$ciclo-01-01";
        $hasta = $f['fecha_hasta'] ?: "$ciclo-12-31";

        $fila = self::rankingAlumnos($f)[0] ?? null;
        $resumen = [
            'dias' => $fila['dias'] ?? 0,
            'presentes' => $fila['presentes'] ?? 0,
            'faltas' => $fila['faltas'] ?? 0.0,
            'porcentaje' => $fila['porcentaje'] ?? null,
            'justificadas' => $fila['justificadas'] ?? 0.0,
            'tardes' => $fila['tardes'] ?? 0,
            'retiros' => $fila['retiros'] ?? 0,
            'faltas_ciclo' => Reporte::getFaltasTotalAlumno($alumnoId, $ciclo),
        ];

        $stmt = $db->prepare("SELECT j.id, j.tipo, j.motivo, j.estado, j.created_at, j.fecha_revision, j.comentario_revisor,
                                     reg.fecha, m.nombre AS materia,
                                     ev.nombre AS enviado_nombre, ev.apellido AS enviado_apellido, ev.rol AS enviado_rol,
                                     rv.nombre AS revisor_nombre, rv.apellido AS revisor_apellido
                              FROM justificaciones j
                              JOIN detalles_asistencia det ON det.id = j.detalle_id
                              JOIN registros_asistencia reg ON reg.id = det.registro_id
                              JOIN materias m ON m.id = reg.materia_id
                              LEFT JOIN usuarios ev ON ev.id = j.enviado_por
                              LEFT JOIN usuarios rv ON rv.id = j.revisado_por
                              WHERE j.alumno_id = ? AND reg.fecha BETWEEN ? AND ?
                              ORDER BY reg.fecha DESC, reg.hora_inicio");
        $stmt->execute([$alumnoId, $desde, $hasta]);
        $justificaciones = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $stmt = $db->prepare("SELECT ra.fecha, ra.hora_retiro, ra.motivo, ra.es_mayor_edad, ra.adulto_nombre, ra.adulto_apellido,
                                     ra.adulto_dni, ra.observaciones, m.nombre AS materia
                              FROM retiros_anticipados ra
                              LEFT JOIN registros_asistencia reg ON reg.id = ra.registro_id
                              LEFT JOIN materias m ON m.id = reg.materia_id
                              WHERE ra.alumno_id = ? AND ra.fecha BETWEEN ? AND ?
                              ORDER BY ra.fecha DESC, ra.hora_retiro DESC");
        $stmt->execute([$alumnoId, $desde, $hasta]);
        $retiros = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return [
            'alumno' => $alumno,
            'periodo' => ['desde' => $desde, 'hasta' => $hasta],
            'resumen' => $resumen,
            'calendario' => DetalleDia::calendarioAlumno($alumnoId),
            'faltas_por_materia' => Reporte::faltasPorMateriaAlumno($alumnoId, $desde, $hasta),
            'justificaciones' => $justificaciones,
            'retiros' => $retiros,
            'alertas' => self::alertasAlumno($alumnoId, $ciclo),
        ];
    }

    /** Umbrales de faltas avisados en el ciclo y cuándo se avisó. */
    private static function alertasAlumno(int $alumnoId, int $ciclo): array {
        $db = Database::getConnection();
        $stmt = $db->prepare("SELECT clave_dedup, MIN(created_at) AS fecha FROM notificaciones
                              WHERE alumno_id = ? AND clave_dedup LIKE ? GROUP BY clave_dedup");
        $stmt->execute([$alumnoId, "faltas:$alumnoId:$ciclo:%"]);
        $avisos = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $umbral = (float) substr($r['clave_dedup'], strrpos($r['clave_dedup'], ':') + 1);
            $avisos[(string) $umbral] = $r['fecha'];
        }
        $lista = [];
        foreach (NotificacionFaltas::umbrales() as $nivel => $valor) {
            $k = (string) (float) $valor;
            if (!isset($avisos[$k])) continue;
            $lista[] = ['nivel' => $nivel, 'umbral' => (float) $valor, 'avisado' => $avisos[$k]];
        }
        return $lista;
    }

    // ------------------------------------------------------------------
    // Auxiliares
    // ------------------------------------------------------------------

    /** [alumno_id => ['faltas' => float, 'justificadas' => float]] sumando todos sus cursos. */
    public static function faltasPorAlumno(array $f): array {
        $mapa = [];
        foreach (Reporte::faltasPorCursoYAlumno($f) as $lista) {
            foreach ($lista as $alumnoId => $d) {
                $mapa[$alumnoId] ??= ['faltas' => 0.0, 'justificadas' => 0.0];
                $mapa[$alumnoId]['faltas'] += $d['faltas'];
                $mapa[$alumnoId]['justificadas'] += $d['justificadas'];
            }
        }
        return $mapa;
    }

    /** Llegadas tarde y retiros agrupados por alumno (det.alumno_id) o curso (reg.curso_id). */
    private static function conteosAgrupados(array $f, string $grupo): array {
        $params = [];
        $sql = "SELECT $grupo AS id,
                       COALESCE(SUM(det.estado = 'llegada_tarde'), 0) AS tardes,
                       COALESCE(SUM(det.estado = 'retirado_anticipado'), 0) AS retiros
                FROM detalles_asistencia det
                JOIN registros_asistencia reg ON det.registro_id = reg.id"
                . Reporte::joinsDeFiltros($f) . "
                WHERE 1=1";
        $sql = Reporte::aplicarFiltrosComunes($sql, $f, $params, false);
        $stmt = Database::getConnection()->prepare($sql . " GROUP BY $grupo");
        $stmt->execute($params);
        $mapa = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $mapa[(int) $r['id']] = ['tardes' => (int) $r['tardes'], 'retiros' => (int) $r['retiros']];
        }
        return $mapa;
    }

    /** [curso_id => ['etiqueta' => '4° 1°', 'anio', 'division', 'especialidad']] */
    public static function etiquetasCursos(): array {
        static $cache = null;
        if ($cache !== null) return $cache;
        $filas = Database::getConnection()->query("SELECT c.id, c.anio, c.division, c.turno, esp.nombre AS especialidad
                FROM cursos c LEFT JOIN especialidades esp ON esp.id = c.especialidad_id")->fetchAll(PDO::FETCH_ASSOC);
        $cache = [];
        foreach ($filas as $c) {
            $cache[(int) $c['id']] = ['etiqueta' => $c['anio'] . '° ' . $c['division'] . '°', 'anio' => (int) $c['anio'],
                                     'division' => (int) $c['division'], 'turno' => $c['turno'], 'especialidad' => $c['especialidad']];
        }
        return $cache;
    }

    /** Ordena filas por una clave; a igual valor, por alumno o curso. */
    public static function ordenar(array $filas, string $orden, string $dir): array {
        $orden = in_array($orden, self::ORDENES_ALUMNOS, true) ? $orden : 'faltas';
        $campo = $orden === 'curso' ? 'curso_orden' : $orden;
        $signo = $dir === 'asc' ? 1 : -1;
        usort($filas, function ($a, $b) use ($campo, $signo) {
            $va = $a[$campo] ?? null;
            $vb = $b[$campo] ?? null;
            $cmp = is_string($va) ? strcoll((string) $va, (string) $vb) : ($va <=> $vb);
            return $cmp !== 0 ? $cmp * $signo : strcoll($a['alumno'] ?? '', $b['alumno'] ?? '');
        });
        return $filas;
    }

    /** 10 → "10", 2.5 → "2,5". */
    public static function num(float $n): string {
        return rtrim(rtrim(number_format($n, 2, ',', '.'), '0'), ',');
    }
}
