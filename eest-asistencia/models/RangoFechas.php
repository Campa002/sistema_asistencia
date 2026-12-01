<?php
/**
 * Validación de rangos de fechas para el recálculo de resúmenes (sin base
 * de datos, testeable con tests/run.php). Lo usan Admin → Gestión Técnica
 * y scripts/recalcular_resumenes.php.
 */
class RangoFechas {

    /** true si $fecha es una fecha real con formato YYYY-MM-DD. */
    public static function esFecha(string $fecha): bool {
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $fecha, $m)) return false;
        return checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
    }

    /**
     * Valida desde/hasta. Devuelve [true, null] o [false, 'mensaje'].
     * $maxDias limita el tamaño del rango (0 = sin límite).
     */
    public static function validar(string $desde, string $hasta, int $maxDias = 0): array {
        if (!self::esFecha($desde) || !self::esFecha($hasta)) {
            return [false, 'Las fechas tienen que tener el formato AAAA-MM-DD.'];
        }
        if ($desde > $hasta) {
            return [false, 'La fecha "desde" no puede ser posterior a "hasta".'];
        }
        if ($maxDias > 0 && self::dias($desde, $hasta) > $maxDias) {
            return [false, "El rango no puede superar los $maxDias días."];
        }
        return [true, null];
    }

    /** Cantidad de días del rango, incluidos los dos extremos. */
    public static function dias(string $desde, string $hasta): int {
        return (int) (new DateTimeImmutable($desde))->diff(new DateTimeImmutable($hasta))->days + 1;
    }

    /**
     * Lee --desde, --hasta y --curso de los argumentos de consola. Sin
     * fechas, usa todo el ciclo lectivo ($ciclo-01-01 a $ciclo-12-31).
     * @return array{desde: string, hasta: string, curso: ?int, simular: bool}
     */
    public static function desdeArgumentos(array $argv, int $ciclo): array {
        $op = ['desde' => "$ciclo-01-01", 'hasta' => "$ciclo-12-31", 'curso' => null, 'simular' => false];
        foreach (array_slice($argv, 1) as $arg) {
            if (preg_match('/^--desde=(.+)$/', $arg, $m)) $op['desde'] = $m[1];
            elseif (preg_match('/^--hasta=(.+)$/', $arg, $m)) $op['hasta'] = $m[1];
            elseif (preg_match('/^--curso=(\d+)$/', $arg, $m)) $op['curso'] = (int) $m[1];
            elseif ($arg === '--simular') $op['simular'] = true;
        }
        return $op;
    }
}
