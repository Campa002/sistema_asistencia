<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

/**
 * Azar reproducible para el generador de datos demo.
 *
 * Cada valor sale de un hash de la semilla más una clave que describe la
 * decisión (por ejemplo "falta|123|2026-05-04"). Así:
 *  - con la misma semilla se generan exactamente los mismos datos, en
 *    cualquier PHP (no depende de mt_rand ni de la versión);
 *  - una decisión no depende del orden en que se toman las demás, y
 *    generar hasta junio y después continuar hasta diciembre da lo mismo
 *    que generar todo de una vez.
 */
class Aleatorio {
    private string $semilla;

    public function __construct(string $semilla) {
        $this->semilla = $semilla;
    }

    /** Número en [0, 1) para la clave dada. */
    public function real(string $clave): float {
        $h = substr(md5($this->semilla . '|' . $clave), 0, 13); // 52 bits
        return hexdec($h) / 4503599627370496; // 2^52
    }

    /** Entero en [min, max] (ambos incluidos). */
    public function entero(string $clave, int $min, int $max): int {
        if ($max <= $min) return $min;
        return $min + (int) floor($this->real($clave) * ($max - $min + 1));
    }

    /** true con probabilidad $p. */
    public function si(string $clave, float $p): bool {
        return $this->real($clave) < $p;
    }

    /** Un elemento de la lista. */
    public function elegir(string $clave, array $lista) {
        $lista = array_values($lista);
        return $lista[$this->entero($clave, 0, count($lista) - 1)];
    }

    /**
     * Una clave según pesos: ['excelente' => 40, 'normal' => 40, ...].
     */
    public function ponderado(string $clave, array $pesos) {
        $total = array_sum($pesos);
        $x = $this->real($clave) * $total;
        foreach ($pesos as $k => $peso) {
            if ($x < $peso) return $k;
            $x -= $peso;
        }
        return array_key_last($pesos);
    }

    /**
     * Elige $n elementos distintos de $items con probabilidad proporcional
     * a su peso (muestreo ponderado sin reemplazo, Efraimidis-Spirakis).
     * $items: [id => peso]. Devuelve los ids elegidos, en el orden de $items.
     */
    public function muestraPonderada(string $clave, array $items, int $n): array {
        if ($n <= 0) return [];
        $puntajes = [];
        foreach ($items as $id => $peso) {
            if ($peso <= 0) continue;
            $u = max($this->real("$clave|$id"), 1e-12);
            $puntajes[$id] = -log($u) / $peso;
        }
        asort($puntajes);
        $elegidos = array_flip(array_slice(array_keys($puntajes), 0, $n));
        return array_values(array_filter(array_keys($items), fn($id) => isset($elegidos[$id])));
    }
}
