<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/ConfiguracionSistema.php';

/**
 * Matrícula del alumno en un curso (tabla alumno_cursos) y helpers de
 * cursos para selects. Centraliza lo que necesitan el registro de alumno,
 * la aprobación del Directivo y Admin → Usuarios (hallazgo H4: antes ningún
 * archivo escribía en alumno_cursos y los alumnos aprobados quedaban fuera
 * de las listas de asistencia).
 */
class Matricula {

    /** Ciclo lectivo vigente según configuracion_sistema (año actual si no está cargado). */
    public static function cicloLectivoActual(): int {
        $valor = (int) ConfiguracionSistema::getValor('ciclo_lectivo_actual', date('Y'));
        return $valor > 2000 ? $valor : (int) date('Y');
    }

    /**
     * Cursos activos con año, división, especialidad y turnos reales
     * (curso_turnos; si el curso no tiene filas ahí, se usa cursos.turno).
     */
    public static function cursosActivos(): array {
        $db = Database::getConnection();
        $cursos = $db->query("SELECT c.id, c.anio, c.division, c.turno, e.nombre AS especialidad
                              FROM cursos c
                              JOIN especialidades e ON e.id = c.especialidad_id
                              WHERE c.estado = 'activo'
                              ORDER BY c.anio, c.division")->fetchAll(PDO::FETCH_ASSOC);
        $turnos = [];
        foreach ($db->query("SELECT curso_id, turno FROM curso_turnos ORDER BY es_turno_principal DESC, FIELD(turno, 'mañana', 'tarde', 'vespertino')")->fetchAll(PDO::FETCH_ASSOC) as $t) {
            $turnos[(int) $t['curso_id']][] = $t['turno'];
        }
        foreach ($cursos as &$c) {
            $c['turnos'] = $turnos[(int) $c['id']] ?? [$c['turno']];
            $c['etiqueta'] = self::etiqueta($c);
        }
        unset($c);
        return $cursos;
    }

    /** "4° 2ª — Programación — Turno mañana y tarde" */
    public static function etiqueta(array $curso): string {
        $turnos = $curso['turnos'] ?? [$curso['turno'] ?? ''];
        $turnos = array_values(array_filter($turnos));
        $textoTurno = count($turnos) > 1
            ? 'Turno ' . implode(' y ', $turnos)
            : 'Turno ' . ($turnos[0] ?? '—');
        return sprintf('%d° %dª — %s — %s',
            (int) $curso['anio'], (int) $curso['division'],
            $curso['especialidad'] ?? ($curso['especialidad_nombre'] ?? 'General'),
            $textoTurno);
    }

    /** Curso activo por id (o null si no existe / no está activo). */
    public static function cursoActivo(int $cursoId, ?PDO $db = null): ?array {
        if ($cursoId <= 0) return null;
        $db = $db ?: Database::getConnection();
        $stmt = $db->prepare("SELECT c.*, e.nombre AS especialidad
                              FROM cursos c JOIN especialidades e ON e.id = c.especialidad_id
                              WHERE c.id = ? AND c.estado = 'activo' LIMIT 1");
        $stmt->execute([$cursoId]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /** Matrícula vigente (ciclo actual) del alumno, con datos del curso. */
    public static function actual(int $alumnoId, ?int $ciclo = null): ?array {
        $db = Database::getConnection();
        $ciclo = $ciclo ?: self::cicloLectivoActual();
        $stmt = $db->prepare("SELECT ac.*, c.anio, c.division, c.turno, e.nombre AS especialidad
                              FROM alumno_cursos ac
                              JOIN cursos c ON c.id = ac.curso_id
                              JOIN especialidades e ON e.id = c.especialidad_id
                              WHERE ac.alumno_id = ? AND ac.ciclo_lectivo = ?
                              ORDER BY ac.estado = 'activo' DESC, ac.id DESC LIMIT 1");
        $stmt->execute([$alumnoId, $ciclo]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /**
     * Matricula al alumno en el curso para el ciclo indicado, sin duplicar:
     * si ya tiene fila en ese ciclo se actualiza el curso; si no, se inserta.
     * No abre transacción: la usa quien la llama dentro de la suya.
     * Devuelve ['accion' => 'insertada'|'actualizada'|'sin_cambios', 'curso_anterior' => ?int].
     */
    public static function matricular(PDO $db, int $alumnoId, int $cursoId, ?int $ciclo = null): array {
        $ciclo = $ciclo ?: self::cicloLectivoActual();
        $stmt = $db->prepare("SELECT id, curso_id, estado FROM alumno_cursos WHERE alumno_id = ? AND ciclo_lectivo = ? ORDER BY id DESC LIMIT 1");
        $stmt->execute([$alumnoId, $ciclo]);
        $existente = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$existente) {
            $db->prepare("INSERT INTO alumno_cursos (alumno_id, curso_id, ciclo_lectivo, estado, fecha_matricula) VALUES (?, ?, ?, 'activo', CURDATE())")
               ->execute([$alumnoId, $cursoId, $ciclo]);
            return ['accion' => 'insertada', 'curso_anterior' => null];
        }

        if ((int) $existente['curso_id'] === $cursoId && $existente['estado'] === 'activo') {
            return ['accion' => 'sin_cambios', 'curso_anterior' => $cursoId];
        }

        $db->prepare("UPDATE alumno_cursos SET curso_id = ?, estado = 'activo' WHERE id = ?")
           ->execute([$cursoId, $existente['id']]);
        return ['accion' => 'actualizada', 'curso_anterior' => (int) $existente['curso_id']];
    }
}
