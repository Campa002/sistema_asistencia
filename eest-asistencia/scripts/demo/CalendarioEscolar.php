<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

/**
 * Calendario escolar del generador de datos demo: qué días hay clases.
 *
 * Recibe el arreglo de configuración que está al principio de
 * scripts/generar_datos_demo.php (inicio y fin de clases, receso de
 * invierno, feriados y jornadas institucionales). Hay clases de lunes a
 * viernes entre el inicio y el fin, salvo feriados, días no laborables,
 * receso y jornadas institucionales.
 */
class CalendarioEscolar {
    private string $inicio;
    private string $fin;
    private array $receso;
    /** [fecha => ['motivo' => ..., 'confirmado' => bool]] */
    private array $sinClases = [];

    public function __construct(array $config) {
        $this->inicio = $config['inicio_clases'];
        $this->fin = $config['fin_clases'];
        $this->receso = $config['receso_invierno'];
        foreach (['feriados', 'jornadas_institucionales'] as $grupo) {
            foreach ($config[$grupo] ?? [] as $fecha => $dato) {
                $this->sinClases[$fecha] = [
                    'motivo' => $dato[0],
                    'confirmado' => (bool) ($dato[1] ?? true),
                    'grupo' => $grupo,
                ];
            }
        }
    }

    public function inicio(): string { return $this->inicio; }
    public function fin(): string { return $this->fin; }

    /** Por qué no hay clases ese día (null si hay clases). */
    public function motivoSinClases(string $fecha): ?string {
        if ($fecha < $this->inicio) return 'Antes del inicio de clases';
        if ($fecha > $this->fin) return 'Después del fin de clases';
        $dow = (int) date('N', strtotime($fecha));
        if ($dow >= 6) return 'Fin de semana';
        if ($fecha >= $this->receso[0] && $fecha <= $this->receso[1]) return 'Receso de invierno';
        return $this->sinClases[$fecha]['motivo'] ?? null;
    }

    public function hayClases(string $fecha): bool {
        return $this->motivoSinClases($fecha) === null;
    }

    /** Días con clases entre $desde y $hasta (incluidos), en orden. */
    public function diasDeClase(string $desde, string $hasta): array {
        $dias = [];
        $d = new DateTimeImmutable(max($desde, $this->inicio));
        $fin = new DateTimeImmutable(min($hasta, $this->fin));
        while ($d <= $fin) {
            $f = $d->format('Y-m-d');
            if ($this->hayClases($f)) $dias[] = $f;
            $d = $d->modify('+1 day');
        }
        return $dias;
    }

    /** Todos los días con clases del ciclo lectivo. */
    public function todosLosDias(): array {
        return $this->diasDeClase($this->inicio, $this->fin);
    }

    /** Fechas que no están confirmadas oficialmente: [fecha => motivo]. */
    public function aConfirmar(): array {
        $lista = [];
        foreach ($this->sinClases as $fecha => $d) {
            if (!$d['confirmado']) $lista[$fecha] = $d['motivo'];
        }
        ksort($lista);
        return $lista;
    }

    /** Días sin clase por feriado o jornada que caen de lunes a viernes dentro del ciclo. */
    public function feriadosEnDiasHabiles(): array {
        $lista = [];
        foreach ($this->sinClases as $fecha => $d) {
            if ($fecha < $this->inicio || $fecha > $this->fin) continue;
            if ((int) date('N', strtotime($fecha)) >= 6) continue;
            if ($fecha >= $this->receso[0] && $fecha <= $this->receso[1]) continue;
            $lista[$fecha] = $d['motivo'];
        }
        ksort($lista);
        return $lista;
    }
}
