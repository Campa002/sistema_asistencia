<?php
require_once __DIR__ . '/CalculadoraFaltas.php';

/**
 * Detalle de un día de asistencia de un alumno, clase por clase: horario,
 * turno (principal o contraturno), materia, estado y la falta que sumó
 * cada bloque. Es la única función que arma ese detalle: la usan el
 * calendario del Alumno (alumno/detalle_dia_ajax), los "Registros
 * recientes" del Alumno, el Registro del Padre/Tutor y el detalle del
 * alumno en Reportes del Admin (admin/reportes/detalle_dia).
 *
 * Un día se clasifica con la misma definición que "días con clase":
 *  - con_clases: el alumno tiene tomas ese día.
 *  - sin_toma:   el curso tuvo tomas pero el alumno no figura, o hay
 *                bloques del día con clases y sin toma.
 *  - sin_clase:  el curso no tuvo ningún registro ese día.
 *  - futuro:     el día todavía no llegó.
 *
 * Las funciones puras (armar, lineaClase, etiquetaEstado) no usan la base
 * y se testean en tests/run.php; delAlumno y recientesDelAlumno leen la
 * base por lotes.
 */
class DetalleDia {

    public const TURNOS = ['mañana' => 'Mañana', 'tarde' => 'Tarde', 'vespertino' => 'Vespertino'];
    public const DIAS = [1 => 'Lunes', 2 => 'Martes', 3 => 'Miércoles', 4 => 'Jueves', 5 => 'Viernes', 6 => 'Sábado', 7 => 'Domingo'];
    public const MESES = [1 => 'enero', 2 => 'febrero', 3 => 'marzo', 4 => 'abril', 5 => 'mayo', 6 => 'junio',
        7 => 'julio', 8 => 'agosto', 9 => 'septiembre', 10 => 'octubre', 11 => 'noviembre', 12 => 'diciembre'];

    public const MENSAJES = [
        'sin_clase' => 'No hubo clase este día',
        'sin_toma' => 'Sin toma de asistencia',
        'futuro' => 'Este día todavía no llegó',
    ];

    /** "AAAA-MM-DD" válida (fecha real del calendario). */
    public static function fechaValida(string $fecha): bool {
        $d = DateTimeImmutable::createFromFormat('!Y-m-d', $fecha);
        return $d !== false && $d->format('Y-m-d') === $fecha && (int) $d->format('Y') >= 2000;
    }

    /**
     * Estado de UN día de un alumno a partir de los estados de sus clases
     * de ese día (función pura). Es el mismo criterio que el color del
     * calendario (calendarioAlumno): un ausente pesa más que una llegada
     * tarde o un retiro, y estos más que un justificado.
     *  - 'ausente' si faltó (sin justificar) a alguna clase;
     *  - 'ausente_con_presente' si llegó con más de 15 minutos de atraso;
     *  - 'retirado_anticipado' si se retiró antes;
     *  - 'llegada_tarde' si llegó tarde (hasta 15 minutos);
     *  - 'justificado' si sus ausencias están justificadas;
     *  - 'presente' si estuvo en todas.
     * null si no hay clases con toma.
     */
    public static function estadoDelDia(array $estados): ?string {
        if (!$estados) return null;
        foreach (['ausente', 'ausente_con_presente', 'retirado_anticipado', 'llegada_tarde', 'justificado'] as $estado) {
            if (in_array($estado, $estados, true)) return $estado;
        }
        return 'presente';
    }

    /** Clase CSS del calendario para un estado del día. */
    public const COLOR_CALENDARIO = [
        'ausente' => 'ausente', 'ausente_con_presente' => 'ausente',
        'retirado_anticipado' => 'tarde', 'llegada_tarde' => 'tarde',
        'justificado' => 'justificado', 'presente' => 'presente',
    ];

    /** "Llegó tarde 07:52", "Se retiró 11:20", "Ausente", ... */
    public static function etiquetaEstado(string $estado, ?string $horaLlegada = null, ?string $horaRetiro = null): string {
        $llegada = $horaLlegada ? substr($horaLlegada, 0, 5) : null;
        $retiro = $horaRetiro ? substr($horaRetiro, 0, 5) : null;
        switch ($estado) {
            case 'presente': return 'Presente';
            case 'llegada_tarde': return 'Llegó tarde' . ($llegada ? " $llegada" : '');
            case 'ausente_con_presente': return 'Ausente con presente' . ($llegada ? " (llegó $llegada)" : '');
            case 'retirado_anticipado': return 'Se retiró' . ($retiro ? " $retiro" : ' antes');
            case 'justificado': return 'Ausente justificado';
            case 'sin_toma': return 'Sin toma de asistencia';
            default: return 'Ausente';
        }
    }

    /**
     * Línea de una clase para los registros recientes:
     * "08:35–11:55 · Mañana · Física · Ausente" o, si llegó tarde,
     * "Llegó tarde 07:52 · Mañana · AEA".
     */
    public static function lineaClase(array $c): string {
        $turno = self::TURNOS[$c['turno']] ?? ucfirst((string) $c['turno']);
        if ($c['estado'] === 'llegada_tarde') {
            return $c['estado_texto'] . ' · ' . $turno . ' · ' . $c['materia'];
        }
        return $c['horario'] . ' · ' . $turno . ' · ' . $c['materia'] . ' · ' . $c['estado_texto'];
    }

    /**
     * Arma el detalle de un día (función pura).
     *
     * $clases: tomas del alumno ese día, cada una con turno, horario
     *   ("07:35–09:35"), materia, estado, hora_llegada, hora_retiro.
     * $resumen: filas de resumen_asistencia_diaria del día
     *   [['turno' => ..., 'faltas' => float, 'sin_toma' => bool], ...].
     * $horarioDia: clases del horario del curso para ese día de la semana
     *   (turno, horario, materia), para mostrar qué había en los bloques sin toma.
     */
    public static function armar(string $fecha, string $hoy, bool $cursoTuvoClase, string $turnoPrincipal,
                                 array $clases, array $resumen, array $horarioDia = []): array {
        $d = new DateTimeImmutable($fecha);
        $base = [
            'fecha' => $fecha,
            'dia_semana' => self::DIAS[(int) $d->format('N')],
            'fecha_texto' => (int) $d->format('j') . ' de ' . self::MESES[(int) $d->format('n')],
            'tipo' => 'con_clases',
            'mensaje' => null,
            'falta' => 0.0,
            'falta_texto' => '0',
            'resumen' => null,
            'resumen_texto' => null,
            'bloques' => [],
            'lineas' => [],
            'sin_toma' => [],
            'previstas' => [],
        ];

        if ($fecha > $hoy) {
            return ['tipo' => 'futuro', 'mensaje' => self::MENSAJES['futuro']] + $base;
        }

        $falta = round(min(1.0, array_sum(array_map(fn($r) => (float) $r['faltas'], $resumen))), 2);
        $base['falta'] = $falta;
        $base['falta_texto'] = self::numero($falta);

        // Turnos horarios con bloque sin toma, según el resumen diario.
        $turnosSinToma = [];
        foreach ($resumen as $r) {
            if (!empty($r['sin_toma'])) $turnosSinToma[] = $r['turno'];
        }

        if (!$clases) {
            if (!$cursoTuvoClase && !$turnosSinToma) {
                return ['tipo' => 'sin_clase', 'mensaje' => self::MENSAJES['sin_clase']] + $base;
            }
            // Clases que había según el horario (si las hay), como "Sin toma".
            return ['tipo' => 'sin_toma', 'mensaje' => self::MENSAJES['sin_toma'],
                    'previstas' => self::clasesSinToma($horarioDia)] + $base;
        }

        // Clases con toma, ordenadas por horario, con su texto de estado.
        usort($clases, fn($a, $b) => strcmp($a['horario'], $b['horario']));
        foreach ($clases as &$c) {
            $c['bloque'] = $c['turno'] === $turnoPrincipal ? 'principal' : 'contraturno';
            $c['turno_texto'] = self::TURNOS[$c['turno']] ?? ucfirst((string) $c['turno']);
            $c['estado_texto'] = self::etiquetaEstado($c['estado'], $c['hora_llegada'] ?? null, $c['hora_retiro'] ?? null);
            $c['linea'] = self::lineaClase($c);
        }
        unset($c);

        // Bloques: turno principal y contraturno, con la falta que sumó cada uno.
        $faltaPorBloque = ['principal' => 0.0, 'contraturno' => 0.0];
        foreach ($resumen as $r) {
            $faltaPorBloque[$r['turno'] === $turnoPrincipal ? 'principal' : 'contraturno'] += (float) $r['faltas'];
        }
        $bloques = [];
        foreach (['principal', 'contraturno'] as $clave) {
            $delBloque = array_values(array_filter($clases, fn($c) => $c['bloque'] === $clave));
            $turnosBloque = array_values(array_unique(array_merge(
                array_column($delBloque, 'turno'),
                array_values(array_filter($turnosSinToma, fn($t) => ($t === $turnoPrincipal) === ($clave === 'principal')))
            )));
            if (!$turnosBloque) continue;
            $sinToma = !$delBloque;
            $bloques[] = [
                'clave' => $clave,
                'titulo' => ($clave === 'principal' ? 'Turno principal' : 'Contraturno') . ' · '
                    . implode(' y ', array_map(fn($t) => self::TURNOS[$t] ?? $t, $turnosBloque)),
                'falta' => round($faltaPorBloque[$clave], 2),
                'falta_texto' => self::numero($faltaPorBloque[$clave]),
                'sin_toma' => $sinToma,
                'clases' => $sinToma
                    ? self::clasesSinToma(array_values(array_filter($horarioDia, fn($h) => in_array($h['turno'], $turnosBloque, true))))
                    : $delBloque,
            ];
        }

        // Resumen del día para los registros recientes.
        $estados = array_column($clases, 'estado');
        $unicos = array_values(array_unique($estados));
        if ($unicos === ['presente']) {
            $resumenDia = 'presente_todas';
            $texto = 'Presente en todas las clases';
            $lineas = [];
        } elseif (count($unicos) === 1 && in_array($unicos[0], ['ausente', 'justificado'], true)) {
            $resumenDia = 'ausente_todas';
            $texto = 'Ausente en todos los horarios' . ($unicos[0] === 'justificado' ? ' (justificado)' : '');
            $lineas = [];
        } else {
            $resumenDia = 'detalle';
            $texto = null;
            $lineas = array_values(array_map(fn($c) => $c['linea'], array_filter($clases, fn($c) => $c['estado'] !== 'presente')));
        }
        $sinTomaTextos = [];
        foreach ($bloques as $b) {
            if ($b['sin_toma']) $sinTomaTextos[] = $b['titulo'] . ': sin toma de asistencia';
        }

        return [
            'resumen' => $resumenDia,
            'resumen_texto' => $texto,
            'bloques' => $bloques,
            'lineas' => $lineas,
            'sin_toma' => $sinTomaTextos,
        ] + $base;
    }

    /** Clases del horario de un bloque sin toma, con estado "Sin toma". */
    private static function clasesSinToma(array $previstas): array {
        return array_map(fn($h) => [
            'turno' => $h['turno'],
            'turno_texto' => self::TURNOS[$h['turno']] ?? $h['turno'],
            'horario' => $h['horario'],
            'materia' => $h['materia'],
            'estado' => 'sin_toma',
            'estado_texto' => self::etiquetaEstado('sin_toma'),
        ], $previstas);
    }

    /** 0.5 → "0,5"; 1.0 → "1"; 0.25 → "0,25". */
    public static function numero(float $n): string {
        return rtrim(rtrim(number_format($n, 2, ',', ''), '0'), ',');
    }

    // ------------------------------------------------------------------
    // Lectura de la base
    // ------------------------------------------------------------------

    /** Detalle de un día del alumno. */
    public static function delAlumno(int $alumnoId, string $fecha): array {
        return self::deFechas($alumnoId, [$fecha])[$fecha];
    }

    /**
     * Los últimos $limite días con clase del alumno (días en que su curso
     * tuvo tomas, hasta hoy), del más nuevo al más viejo, con su detalle.
     */
    /**
     * Color de cada día del calendario del alumno: [fecha => clase CSS].
     * Prioridad ausente > tarde > justificado > presente (solo para el
     * color) y "sin-toma" en los días con clase en que no figura. Lo usan
     * el panel del Alumno y el detalle del alumno en Admin → Reportes.
     */
    public static function calendarioAlumno(int $alumnoId): array {
        $db = Database::getConnection();
        $stmt = $db->prepare("SELECT reg.fecha, det.estado
                              FROM detalles_asistencia det
                              JOIN registros_asistencia reg ON reg.id = det.registro_id
                              WHERE det.alumno_id = ? AND reg.estado != 'anulada'");
        $stmt->execute([$alumnoId]);
        $estadosPorDia = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) $estadosPorDia[$r['fecha']][] = $r['estado'];
        $calendario = [];
        foreach (self::fechasConClase($alumnoId) as $fecha) $calendario[$fecha] = 'sin-toma';
        foreach ($estadosPorDia as $fecha => $estados) {
            $calendario[$fecha] = self::COLOR_CALENDARIO[self::estadoDelDia($estados)] ?? 'presente';
        }
        ksort($calendario);
        return $calendario;
    }

    public static function recientesDelAlumno(int $alumnoId, int $limite = 10): array {
        $fechas = self::fechasConClase($alumnoId, $limite);
        return array_values(self::deFechas($alumnoId, $fechas));
    }

    /** Fechas con clase del alumno (más nuevas primero); $limite 0 = todas. */
    public static function fechasConClase(int $alumnoId, int $limite = 0): array {
        $db = Database::getConnection();
        $sql = "SELECT DISTINCT reg.fecha FROM registros_asistencia reg
                WHERE reg.estado != 'anulada' AND reg.fecha <= ?
                  AND (EXISTS (SELECT 1 FROM alumno_cursos ac WHERE ac.alumno_id = ? AND ac.curso_id = reg.curso_id AND ac.ciclo_lectivo = reg.ciclo_lectivo)
                       OR EXISTS (SELECT 1 FROM detalles_asistencia det WHERE det.registro_id = reg.id AND det.alumno_id = ?))
                ORDER BY reg.fecha DESC" . ($limite > 0 ? ' LIMIT ' . (int) $limite : '');
        $stmt = $db->prepare($sql);
        $stmt->execute([date('Y-m-d'), $alumnoId, $alumnoId]);
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    /**
     * Detalle de varias fechas del alumno con pocas consultas.
     * @return array<string, array> fecha => detalle (en el orden de $fechas)
     */
    public static function deFechas(int $alumnoId, array $fechas): array {
        require_once __DIR__ . '/Asistencia.php';
        require_once __DIR__ . '/Curso.php';
        $fechas = array_values(array_unique(array_filter($fechas, [self::class, 'fechaValida'])));
        if (!$fechas) return [];
        $db = Database::getConnection();
        $hoy = date('Y-m-d');
        $in = implode(',', array_fill(0, count($fechas), '?'));

        // Tomas del alumno.
        $stmt = $db->prepare("SELECT reg.fecha, reg.curso_id, reg.turno, reg.bloque_horario, reg.hora_inicio, reg.hora_fin,
                                     mat.nombre AS materia, det.estado, det.hora_llegada, det.hora_retiro
                              FROM detalles_asistencia det
                              JOIN registros_asistencia reg ON reg.id = det.registro_id
                              JOIN materias mat ON mat.id = reg.materia_id
                              WHERE det.alumno_id = ? AND reg.estado != 'anulada' AND reg.fecha IN ($in)");
        $stmt->execute([$alumnoId, ...$fechas]);
        $clasesPorFecha = [];
        $cursoPorFecha = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $turno = Asistencia::normalizeTurno($r['turno']);
            $clasesPorFecha[$r['fecha']][] = [
                'turno' => $turno,
                'horario' => str_replace(' - ', '–', Asistencia::getHorarioMostrable($turno, $r['bloque_horario'], $r['hora_inicio'], $r['hora_fin'])),
                'materia' => $r['materia'],
                'estado' => $r['estado'],
                'hora_llegada' => $r['hora_llegada'],
                'hora_retiro' => $r['hora_retiro'],
            ];
            $cursoPorFecha[$r['fecha']] = (int) $r['curso_id'];
        }

        // Resumen diario (falta de cada bloque y bloques sin toma).
        $stmt = $db->prepare("SELECT fecha, curso_id, turno, faltas_total, sin_toma FROM resumen_asistencia_diaria
                              WHERE alumno_id = ? AND fecha IN ($in)");
        $stmt->execute([$alumnoId, ...$fechas]);
        $resumenPorFecha = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $resumenPorFecha[$r['fecha']][] = ['turno' => Asistencia::normalizeTurno($r['turno']), 'faltas' => (float) $r['faltas_total'], 'sin_toma' => (bool) $r['sin_toma']];
            $cursoPorFecha[$r['fecha']] ??= (int) $r['curso_id'];
        }

        // Curso del alumno en cada ciclo (para los días en que no figura).
        $stmt = $db->prepare("SELECT ciclo_lectivo, curso_id FROM alumno_cursos WHERE alumno_id = ? ORDER BY id");
        $stmt->execute([$alumnoId]);
        $cursoPorCiclo = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) $cursoPorCiclo[(int) $r['ciclo_lectivo']] = (int) $r['curso_id'];
        foreach ($fechas as $f) {
            $cursoPorFecha[$f] ??= $cursoPorCiclo[(int) substr($f, 0, 4)] ?? 0;
        }

        // ¿El curso tuvo tomas ese día?
        $cursos = array_values(array_unique(array_filter($cursoPorFecha)));
        $tuvoClase = [];
        if ($cursos) {
            $inC = implode(',', array_fill(0, count($cursos), '?'));
            $stmt = $db->prepare("SELECT DISTINCT curso_id, fecha FROM registros_asistencia
                                  WHERE estado != 'anulada' AND curso_id IN ($inC) AND fecha IN ($in)");
            $stmt->execute([...$cursos, ...$fechas]);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) $tuvoClase[(int) $r['curso_id'] . '|' . $r['fecha']] = true;
        }

        // Turno principal y horario semanal de cada curso.
        $principal = [];
        $horario = [];
        foreach ($cursos as $cursoId) {
            $curso = Curso::getById($cursoId) ?: [];
            $principal[$cursoId] = Asistencia::turnoPrincipalCurso($cursoId, $curso);
            foreach (Curso::horarioSemanal($cursoId)['por_dia'] as $dia => $lista) {
                foreach ($lista as $a) {
                    $horario[$cursoId][$dia][] = [
                        'turno' => CalculadoraFaltas::turnoDeClase($a['modulo_horario'] ?? null, $a['hora_inicio'] ?? null),
                        'horario' => substr((string) $a['hora_inicio'], 0, 5) . '–' . substr((string) $a['hora_fin'], 0, 5),
                        'materia' => $a['materia_nombre'],
                    ];
                }
            }
        }

        $res = [];
        foreach ($fechas as $f) {
            $cursoId = $cursoPorFecha[$f];
            $diaSemana = (int) (new DateTimeImmutable($f))->format('N');
            $res[$f] = self::armar(
                $f,
                $hoy,
                isset($tuvoClase[$cursoId . '|' . $f]),
                $principal[$cursoId] ?? 'mañana',
                $clasesPorFecha[$f] ?? [],
                $resumenPorFecha[$f] ?? [],
                $horario[$cursoId][$diaSemana] ?? []
            );
        }
        return $res;
    }
}
