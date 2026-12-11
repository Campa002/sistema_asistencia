<?php
/**
 * Reglas de asistencia "puras" (sin base de datos), para poder testearlas
 * con tests/run.php. Asistencia.php las usa para no duplicar la lógica.
 */
class CalculadoraFaltas {

    /** Peso de cada estado dentro de un turno (reglas_del_sistema.md §8). */
    public const PESOS = [
        'presente' => 0.0,
        'llegada_tarde' => 0.25,
        'retirado_anticipado' => 0.5,
        'ausente_con_presente' => 1.0,
        'ausente' => 1.0,
        'justificado' => 1.0,
    ];

    /**
     * Falta de UN turno de un alumno en un día.
     *
     * $estadosPorBloque: ['primera_hora' => ['presente', ...], 'segunda_hora' => [...]]
     *   (normalmente un estado por bloque; puede haber más si se tomó más de
     *   una materia en el mismo bloque).
     * $dobleTurno: true si el curso cursa dos turnos (tope 0,5 por turno);
     *   false si es de turno único (tope 1).
     *
     * Reglas:
     *  - Se suman los pesos de PESOS, con el tope del turno.
     *  - Varias llegadas tarde en el mismo turno cuentan una sola vez
     *    (0,25 por turno, decisión 3.4).
     *  - Caso especial: 1ra hora presente y 2da ausente = 0,5 (pérdida de la
     *    segunda mitad, como un retiro anticipado). 1ra ausente y 2da
     *    presente ya da 1 con la suma normal.
     *  - 'justificado' suma igual que ausente pero marca tiene_justificacion.
     *
     * @return array{faltas: float, justificado: bool, sinToma: bool}
     *   sinToma = el bloque no tiene ninguna toma (no se tomó asistencia).
     */
    public static function calcularTurno(array $estadosPorBloque, bool $dobleTurno): array {
        $tope = $dobleTurno ? 0.5 : 1.0;
        $todos = [];
        foreach ($estadosPorBloque as $estados) {
            foreach ((array) $estados as $e) $todos[] = $e;
        }
        if (!$todos) {
            // Bloque sin ninguna toma: no suma faltas, pero NO es "presente".
            return ['faltas' => 0.0, 'justificado' => false, 'sinToma' => true];
        }

        $suma = 0.0;
        $tardeContada = false;
        foreach ($todos as $estado) {
            if ($estado === 'llegada_tarde') {
                if ($tardeContada) continue;
                $tardeContada = true;
            }
            $suma += self::PESOS[$estado] ?? 1.0; // estado desconocido: se trata como ausente
        }

        // Casos especiales: 2da hora ausente después de haber estado en la
        // 1ra = se perdió la segunda mitad (0,5, como un retiro anticipado),
        // más lo que pesa la 1ra hora: presente → 0,5; llegada tarde → 0,75
        // (caso N19). 1ra ausente + 2da presente ya da 1 con la suma normal.
        $primera = self::estadoPuro($estadosPorBloque['primera_hora'] ?? null);
        $segunda = self::estadoPuro($estadosPorBloque['segunda_hora'] ?? null);
        if (in_array($primera, ['presente', 'llegada_tarde'], true) && $segunda === 'ausente') {
            $suma = self::PESOS[$primera] + 0.5;
        }

        return [
            'faltas' => round(min($suma, $tope), 2),
            'justificado' => in_array('justificado', $todos, true),
            'sinToma' => false,
        ];
    }

    /** Orden de los turnos horarios. */
    public const TURNOS = ['mañana', 'tarde', 'vespertino'];

    /**
     * Turno horario de una clase del horario. asignaciones_materias guarda el
     * turno en modulo_horario ("Mañana", "Tarde", "Vespertino"); si tuviera
     * otro valor, se deduce de la hora de inicio con los bloques oficiales.
     */
    public static function turnoDeClase(?string $moduloHorario, ?string $horaInicio): string {
        $modulo = mb_strtolower(trim((string) $moduloHorario));
        if (in_array($modulo, self::TURNOS, true)) {
            return $modulo;
        }
        $hora = substr((string) $horaInicio, 0, 5);
        if ($hora !== '' && $hora < '12:55') return 'mañana';
        if ($hora !== '' && $hora < '17:35') return 'tarde';
        return 'vespertino';
    }

    /**
     * Agrupa las clases de un día en TURNO PRINCIPAL y CONTRATURNO
     * (reglas_del_sistema.md §8, "Doble turno").
     *
     * - $turnoPrincipal: turno principal del curso (curso_turnos o cursos.turno).
     * - $turnosHorario: turnos horarios con clases ese día según el horario
     *   (asignaciones_materias del día de la semana).
     * - $registros: tomas del alumno ese día, cada una
     *   ['turno' => ..., 'bloque_horario' => 'primera_hora'|'segunda_hora',
     *    'hora_inicio' => 'HH:MM:SS', 'estado' => ...].
     *
     * El contraturno son todas las clases fuera del turno principal, aunque
     * ocupen dos turnos horarios: cuentan como un solo bloque. Si esas clases
     * están en un solo turno horario se respeta su 1ra/2da hora; si están
     * repartidas, la primera clase del contraturno es su "1ra hora" y las
     * demás su "2da hora" (para el caso especial "presente y después ausente").
     *
     * Día de doble turno = tiene clases de principal y de contraturno
     * (tope 0,5 por bloque y 1 en total); si no, turno único (tope 1).
     *
     * @return array{doble: bool, bloques: array<string, array{turno: string, estados: array}>}
     *   bloques['principal'] y/o bloques['contraturno']; 'turno' es el turno
     *   horario donde se guarda el resumen (el del principal, o el primero
     *   del contraturno).
     */
    public static function armarBloquesDia(string $turnoPrincipal, array $turnosHorario, array $registros): array {
        $turnosDia = array_values(array_unique(array_merge($turnosHorario, array_column($registros, 'turno'))));
        $turnosContra = array_values(array_filter(self::TURNOS, fn($t) => $t !== $turnoPrincipal && in_array($t, $turnosDia, true)));
        $hayPrincipal = in_array($turnoPrincipal, $turnosDia, true);
        $hayContra = count($turnosContra) > 0;

        $bloques = [];
        if ($hayPrincipal) {
            $estados = [];
            foreach ($registros as $r) {
                if ($r['turno'] !== $turnoPrincipal) continue;
                $estados[$r['bloque_horario'] ?? 'primera_hora'][] = $r['estado'];
            }
            $bloques['principal'] = ['turno' => $turnoPrincipal, 'estados' => $estados];
        }
        if ($hayContra) {
            $regsContra = array_values(array_filter($registros, fn($r) => $r['turno'] !== $turnoPrincipal));
            usort($regsContra, fn($a, $b) => strcmp((string) ($a['hora_inicio'] ?? ''), (string) ($b['hora_inicio'] ?? '')));
            $variosTurnos = count(array_unique(array_column($regsContra, 'turno'))) > 1;
            $estados = [];
            foreach ($regsContra as $i => $r) {
                $bloque = $variosTurnos ? ($i === 0 ? 'primera_hora' : 'segunda_hora') : ($r['bloque_horario'] ?? 'primera_hora');
                $estados[$bloque][] = $r['estado'];
            }
            $bloques['contraturno'] = ['turno' => $turnosContra[0], 'estados' => $estados];
        }

        return ['doble' => $hayPrincipal && $hayContra, 'bloques' => $bloques];
    }

    /**
     * Falta del día: suma de los bloques (principal y contraturno), nunca
     * más de 1.
     * $turnos: ['principal' => estadosPorBloque, 'contraturno' => estadosPorBloque]
     * (cualquier clave sirve; los bloques sin datos se pasan vacíos o se omiten).
     *
     * @return array{total: float, porTurno: array<string, array{faltas: float, justificado: bool}>}
     */
    public static function calcularDia(array $turnos, bool $dobleTurno): array {
        $porTurno = [];
        $total = 0.0;
        foreach ($turnos as $turno => $estadosPorBloque) {
            $r = self::calcularTurno((array) $estadosPorBloque, $dobleTurno);
            $porTurno[$turno] = $r;
            $total += $r['faltas'];
        }
        return ['total' => round(min($total, 1.0), 2), 'porTurno' => $porTurno];
    }

    /** El estado si todos los del bloque coinciden; null si no hay o están mezclados. */
    private static function estadoPuro($estados): ?string {
        if (empty($estados)) return null;
        $unicos = array_values(array_unique((array) $estados));
        return count($unicos) === 1 ? $unicos[0] : null;
    }

    /**
     * ¿Este rol puede editar un registro de la fecha $fechaReg (AAAA-MM-DD)?
     * El Admin siempre; el Preceptor según fechaEditablePorPreceptor(); el
     * resto nunca.
     */
    public static function puedeEditarRegistro(string $rol, string $fechaReg, string $hoy): bool {
        if ($rol === 'admin') return true;
        if ($rol === 'preceptor') return self::fechaEditablePorPreceptor($fechaReg, $hoy);
        return false;
    }

    /** Margen de la regla de 15 minutos (reglas_del_sistema.md §7). */
    public const MARGEN_MINUTOS = 15;

    /**
     * Minutos de atraso entre el inicio del módulo y la hora de llegada
     * (formato HH:MM o HH:MM:SS). Nunca negativo.
     */
    public static function minutosTarde(string $horaInicio, string $horaLlegada): int {
        $inicio = self::aMinutos($horaInicio);
        $llegada = self::aMinutos($horaLlegada);
        if ($inicio === null || $llegada === null) {
            throw new InvalidArgumentException('Hora inválida');
        }
        return max(0, $llegada - $inicio);
    }

    /**
     * Estado que corresponde a una llegada tarde según la regla de 15
     * minutos: hasta 15 minutos inclusive → 'llegada_tarde'; más de 15 →
     * 'ausente_con_presente'. En un curso de doble turno ese estado se
     * topea en 0,5 por turno al calcular el día (calcularTurno), que es lo
     * que pide la regla ("0.5 falta por ese turno").
     * Si la regla está desactivada en configuración, siempre es llegada tarde.
     */
    public static function estadoPorLlegada(int $minutosTarde, bool $reglaActiva = true): string {
        if ($reglaActiva && $minutosTarde > self::MARGEN_MINUTOS) {
            return 'ausente_con_presente';
        }
        return 'llegada_tarde';
    }

    /**
     * ¿El Preceptor puede editar un registro de esta fecha? Sí, de
     * cualquier día hasta hoy: no hay cierre mensual, ningún mes queda
     * bloqueado. Las fechas futuras no se editan.
     */
    public static function fechaEditablePorPreceptor(string $fechaReg, string $hoy): bool {
        $fechaReg = substr($fechaReg, 0, 10);
        return $fechaReg !== '' && $fechaReg <= substr($hoy, 0, 10);
    }

    /**
     * ¿Se puede tomar (o editar) la asistencia de esta fecha desde la toma
     * del Preceptor? Una fecha válida (AAAA-MM-DD) del ciclo lectivo $ciclo
     * que no sea posterior a $hoy (hora de Argentina): hoy o un día anterior.
     */
    public static function fechaTomable(string $fecha, string $hoy, int $ciclo): bool {
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $fecha, $m) || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return false;
        }
        return (int) $m[1] === $ciclo && $fecha <= substr($hoy, 0, 10);
    }

    /**
     * ¿La ausencia de (anioReg, mesReg) está dentro del plazo para
     * justificarla? El mes calendario actual o el anterior. El Padre/Tutor
     * solo envía justificaciones dentro del plazo; una justificación que el
     * Preceptor resuelve después del plazo se marca "fuera de término" (la
     * resuelve igual, desde Justificaciones).
     */
    public static function dentroDelPlazoDeJustificacion(int $anioReg, int $mesReg, int $anioHoy, int $mesHoy): bool {
        $indiceReg = $anioReg * 12 + ($mesReg - 1);
        $indiceHoy = $anioHoy * 12 + ($mesHoy - 1);
        return $indiceReg === $indiceHoy || $indiceReg === $indiceHoy - 1;
    }

    private const MESES = [1 => 'enero', 2 => 'febrero', 3 => 'marzo', 4 => 'abril', 5 => 'mayo', 6 => 'junio',
                           7 => 'julio', 8 => 'agosto', 9 => 'septiembre', 10 => 'octubre', 11 => 'noviembre', 12 => 'diciembre'];

    /** Nombre del mes en minúscula ("marzo"). */
    public static function nombreMes(int $mes): string {
        return self::MESES[$mes] ?? (string) $mes;
    }

    /**
     * Umbrales de alerta alcanzados con $faltas que todavía no se avisaron.
     * $umbrales: [10, 20, 28]; $yaAvisados: umbrales ya notificados en el
     * ciclo. Si de un salto se cruzan varios, devuelve todos (de menor a
     * mayor); cada uno se avisa una sola vez.
     */
    public static function umbralesPendientes(float $faltas, array $umbrales, array $yaAvisados): array {
        $umbrales = array_values(array_unique(array_filter(array_map('floatval', $umbrales), fn($u) => $u > 0)));
        sort($umbrales);
        $avisados = array_map('floatval', $yaAvisados);
        $pendientes = [];
        foreach ($umbrales as $u) {
            if ($faltas + 1e-9 >= $u && !in_array($u, $avisados, true)) {
                $pendientes[] = $u;
            }
        }
        return $pendientes;
    }

    /**
     * Porcentaje de asistencia con un decimal: (base − faltas) / base. La base
     * son los días con clase (o las clases, en el detalle por materia). Null
     * si no hubo ninguna clase con toma. Es la única fórmula de porcentaje de
     * asistencia del sistema.
     */
    public static function porcentajeAsistencia(float $base, float $faltas): ?float {
        if ($base <= 0) return null;
        return round(max(0.0, $base - $faltas) / $base * 100, 1);
    }

    /**
     * Advertencia del máximo de faltas (reglas_del_sistema.md §16) para el
     * panel del Alumno y el del Padre/Tutor.
     * - 'normal': siempre visible, cerca de la tarjeta de asistencia.
     * - 'alto': desde $umbralDestacado faltas, se muestra arriba de todo.
     * - 'maximo': llegó al máximo; tiene que pedir una extensión.
     * null si el máximo está desactivado (0).
     *
     * @return array{nivel: string, faltas: float, restan: float, maximo: float}|null
     */
    public static function advertenciaFaltas(float $faltas, float $maximo, float $umbralDestacado): ?array {
        if ($maximo <= 0) return null;
        $nivel = 'normal';
        if ($faltas + 1e-9 >= $maximo) {
            $nivel = 'maximo';
        } elseif ($umbralDestacado > 0 && $faltas + 1e-9 >= $umbralDestacado) {
            $nivel = 'alto';
        }
        return [
            'nivel' => $nivel,
            'faltas' => round($faltas, 2),
            'restan' => round(max(0.0, $maximo - $faltas), 2),
            'maximo' => $maximo,
        ];
    }

    /**
     * Días con clase: cantidad de fechas distintas (un día con tomas en los
     * dos turnos cuenta una sola vez), sin contar las posteriores a $hoy.
     * $fechas son las fechas de los registros no anulados del curso.
     */
    public static function contarDiasConClase(array $fechas, string $hoy): int {
        $dias = [];
        foreach ($fechas as $f) {
            $f = substr((string) $f, 0, 10);
            if ($f !== '' && $f <= $hoy) $dias[$f] = true;
        }
        return count($dias);
    }

    /**
     * Estados de una toma en los que el alumno estuvo en la escuela ese día
     * (para contar los PRESENTES). Ausente y justificado no cuentan.
     */
    public const ESTADOS_ASISTIO = ['presente', 'llegada_tarde', 'retirado_anticipado', 'ausente_con_presente'];

    /**
     * ¿El alumno asistió ese día? Sí, si al menos una de sus tomas del día
     * (de cualquier materia o turno) es presente, llegada tarde o retiro
     * anticipado. Un día ausente, justificado o no, no cuenta.
     */
    public static function asistioElDia(array $estados): bool {
        foreach ($estados as $e) {
            if (in_array($e, self::ESTADOS_ASISTIO, true)) return true;
        }
        return false;
    }

    /**
     * PRESENTES de un alumno: días con clase en los que asistió. Se cuentan
     * por día, no por toma, y no dependen de las faltas fraccionarias: 20
     * días con clase y 5 días ausente = 15 presentes.
     * $estadosPorDia: ['2026-03-02' => ['presente', 'ausente'], ...]
     */
    public static function contarPresentes(array $estadosPorDia): int {
        $n = 0;
        foreach ($estadosPorDia as $estados) {
            if (self::asistioElDia((array) $estados)) $n++;
        }
        return $n;
    }

    /**
     * Asistencia de un curso: la suma de la de sus alumnos. La base son los
     * días con clase del curso por la cantidad de alumnos con tomas.
     */
    public static function porcentajeCurso(int $diasConClase, int $alumnos, float $faltas): ?float {
        return self::porcentajeAsistencia($diasConClase * $alumnos, $faltas);
    }

    /**
     * Faltas y asistencia por materia a partir de las clases con toma del
     * alumno ($clases: [['materia' => 'Física', 'estado' => 'ausente'], ...]).
     * Cada clase suma el peso de su estado (PESOS: ausente o justificado 1,
     * retiro 0,5, tarde 0,25), igual que en el cálculo del día. El tope de
     * 1 falta por día se aplica al total del alumno, no a cada materia.
     * Ordenado de más a menos faltas (a igual cantidad, menor asistencia
     * primero y después por nombre).
     *
     * @return list<array{materia: string, clases: int, faltas: float, porcentaje: ?float}>
     */
    public static function resumenPorMateria(array $clases): array {
        $porMateria = [];
        foreach ($clases as $c) {
            $m = (string) $c['materia'];
            $porMateria[$m] ??= ['materia' => $m, 'clases' => 0, 'faltas' => 0.0];
            $porMateria[$m]['clases']++;
            $porMateria[$m]['faltas'] += self::PESOS[$c['estado']] ?? 1.0;
        }
        $filas = [];
        foreach ($porMateria as $f) {
            $f['faltas'] = round($f['faltas'], 2);
            $f['porcentaje'] = self::porcentajeAsistencia($f['clases'], $f['faltas']);
            $filas[] = $f;
        }
        usort($filas, fn($a, $b) => [$b['faltas'], $a['porcentaje'], $a['materia']] <=> [$a['faltas'], $b['porcentaje'], $b['materia']]);
        return $filas;
    }

    /** "07:35" / "07:35:00" → 455. null si el formato no es válido. */
    public static function aMinutos(string $hora): ?int {
        if (!preg_match('/^(\d{1,2}):(\d{2})(?::(\d{2}))?$/', trim($hora), $m)) {
            return null;
        }
        $h = (int) $m[1];
        $min = (int) $m[2];
        if ($h > 23 || $min > 59) return null;
        return $h * 60 + $min;
    }
}
