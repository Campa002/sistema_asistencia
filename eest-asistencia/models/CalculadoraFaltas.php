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
     * @return array{faltas: float, justificado: bool}
     */
    public static function calcularTurno(array $estadosPorBloque, bool $dobleTurno): array {
        $tope = $dobleTurno ? 0.5 : 1.0;
        $todos = [];
        foreach ($estadosPorBloque as $estados) {
            foreach ((array) $estados as $e) $todos[] = $e;
        }
        if (!$todos) {
            return ['faltas' => 0.0, 'justificado' => false];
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

        $primera = self::estadoPuro($estadosPorBloque['primera_hora'] ?? null);
        $segunda = self::estadoPuro($estadosPorBloque['segunda_hora'] ?? null);
        if ($primera === 'presente' && $segunda === 'ausente') {
            $suma = 0.5;
        }

        return [
            'faltas' => round(min($suma, $tope), 2),
            'justificado' => in_array('justificado', $todos, true),
        ];
    }

    /**
     * Falta del día: suma de los turnos oficiales del curso, nunca más de 1.
     * $turnos: ['mañana' => estadosPorBloque, 'tarde' => estadosPorBloque]
     * (los turnos sin datos se pasan vacíos o se omiten).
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
     * ¿Este rol puede editar un registro de (anioReg, mesReg)? El Admin
     * siempre (correcciones excepcionales); el Preceptor según
     * mesEditablePorPreceptor(); el resto nunca.
     */
    public static function puedeEditarRegistro(string $rol, int $anioReg, int $mesReg, int $anioHoy, int $mesHoy, bool $mesCerrado): bool {
        if ($rol === 'admin') return true;
        if ($rol === 'preceptor') return self::mesEditablePorPreceptor($anioReg, $mesReg, $anioHoy, $mesHoy, $mesCerrado);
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
     * ¿El Preceptor puede editar un registro de (anioReg, mesReg)?
     * Decisión 3.2: solo si ese mes NO tiene cierre en cierres_mensuales y
     * es el mes calendario actual o el anterior. El Admin siempre puede
     * (eso se resuelve aparte, no pasa por acá).
     */
    public static function mesEditablePorPreceptor(int $anioReg, int $mesReg, int $anioHoy, int $mesHoy, bool $mesCerrado): bool {
        if ($mesCerrado) return false;
        $indiceReg = $anioReg * 12 + ($mesReg - 1);
        $indiceHoy = $anioHoy * 12 + ($mesHoy - 1);
        return $indiceReg === $indiceHoy || $indiceReg === $indiceHoy - 1;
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
