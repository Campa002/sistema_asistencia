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
