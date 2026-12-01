<?php
/**
 * Reglas de asistencia "puras" (sin base de datos), para poder testearlas
 * con tests/run.php. Asistencia.php las usa para no duplicar la lógica.
 */
class CalculadoraFaltas {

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
