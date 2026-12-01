<?php
require_once __DIR__ . '/../config/database.php';

/**
 * Consultas de notificaciones con la misma regla de visibilidad para todos
 * los paneles (hallazgo H11):
 *  - dirigidas a un usuario puntual (usuario_destino_id), o
 *  - por rol (usuario_destino_id NULL y rol_destino incluye el rol o
 *    'todos'), y si tienen curso_id, solo para quien está relacionado con
 *    ese curso (alumno matriculado, tutor de un alumno del curso, preceptor
 *    del curso; directivo y admin ven todas).
 * Siempre: activas y no vencidas. Los comunicados globales (tipo
 * 'comunicado') se muestran aparte y no entran acá salvo que se pidan.
 */
class Notificacion {

    /**
     * Cursos con los que el usuario está relacionado en el ciclo actual,
     * o null si ve todos (admin/directivo).
     */
    private static function cursosDelUsuario(PDO $db, int $usuarioId, string $rol): ?array {
        require_once __DIR__ . '/Matricula.php';
        $ciclo = Matricula::cicloLectivoActual();
        switch ($rol) {
            case 'alumno':
                $stmt = $db->prepare("SELECT curso_id FROM alumno_cursos WHERE alumno_id = ? AND ciclo_lectivo = ?");
                $stmt->execute([$usuarioId, $ciclo]);
                break;
            case 'padre_tutor':
                $stmt = $db->prepare("SELECT ac.curso_id FROM vinculaciones v
                                      JOIN alumno_cursos ac ON ac.alumno_id = v.alumno_id AND ac.ciclo_lectivo = ?
                                      WHERE v.padre_tutor_id = ? AND v.estado = 'aprobado'");
                $stmt->execute([$ciclo, $usuarioId]);
                break;
            case 'preceptor':
                $stmt = $db->prepare("SELECT curso_id FROM preceptor_cursos WHERE preceptor_id = ? AND activo = 1");
                $stmt->execute([$usuarioId]);
                break;
            default:
                return null;
        }
        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    /** Alumnos vinculados (aprobados) de un tutor. */
    private static function alumnosDelTutor(PDO $db, int $tutorId): array {
        $stmt = $db->prepare("SELECT alumno_id FROM vinculaciones WHERE padre_tutor_id = ? AND estado = 'aprobado'");
        $stmt->execute([$tutorId]);
        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    /**
     * Arma el WHERE de visibilidad. Devuelve [sql, params].
     */
    private static function filtroVisibilidad(PDO $db, int $usuarioId, string $rol): array {
        $params = [$usuarioId, $rol];
        $sql = "n.activo = 1
                AND (n.fecha_expiracion IS NULL OR n.fecha_expiracion >= CURDATE())
                AND (
                    n.usuario_destino_id = ?
                    OR (
                        n.usuario_destino_id IS NULL
                        AND (FIND_IN_SET(?, n.rol_destino) > 0 OR FIND_IN_SET('todos', n.rol_destino) > 0)";

        $cursos = self::cursosDelUsuario($db, $usuarioId, $rol);
        if ($cursos !== null) {
            if ($cursos) {
                $sql .= " AND (n.curso_id IS NULL OR n.curso_id IN (" . implode(',', array_fill(0, count($cursos), '?')) . "))";
                array_push($params, ...$cursos);
            } else {
                $sql .= " AND n.curso_id IS NULL";
            }
        }

        // Un tutor solo ve avisos por rol de sus alumnos vinculados.
        if ($rol === 'padre_tutor') {
            $alumnos = self::alumnosDelTutor($db, $usuarioId);
            if ($alumnos) {
                $sql .= " AND (n.alumno_id IS NULL OR n.alumno_id IN (" . implode(',', array_fill(0, count($alumnos), '?')) . "))";
                array_push($params, ...$alumnos);
            } else {
                $sql .= " AND n.alumno_id IS NULL";
            }
        }

        $sql .= "))";
        return [$sql, $params];
    }

    /**
     * Notificaciones visibles para el usuario (más nuevas primero), con
     * 'leida' (0/1). $tipos: filtra por tipo; null = todos menos 'comunicado'.
     * $alumnoId: solo las referidas a ese alumno o sin alumno (vista de un
     * tutor con varios hijos). $desdeId: solo las de id mayor (polling).
     */
    public static function visiblesPara(int $usuarioId, string $rol, ?array $tipos = null, int $limite = 30, ?int $alumnoId = null, int $desdeId = 0): array {
        $db = Database::getConnection();
        [$where, $params] = self::filtroVisibilidad($db, $usuarioId, $rol);
        if ($tipos === null) {
            $where .= " AND n.tipo != 'comunicado'";
        } else {
            $tipos = array_values($tipos);
            $where .= " AND n.tipo IN (" . implode(',', array_fill(0, count($tipos), '?')) . ")";
            array_push($params, ...$tipos);
        }
        if ($alumnoId !== null) {
            $where .= " AND (n.alumno_id IS NULL OR n.alumno_id = ?)";
            $params[] = $alumnoId;
        }
        if ($desdeId > 0) {
            $where .= " AND n.id > ?";
            $params[] = $desdeId;
        }
        $stmt = $db->prepare("SELECT n.*, (nl.id IS NOT NULL) AS leida
                              FROM notificaciones n
                              LEFT JOIN notificaciones_leidas nl ON nl.notificacion_id = n.id AND nl.usuario_id = ?
                              WHERE $where
                              ORDER BY n.created_at DESC, n.id DESC
                              LIMIT " . max(1, min(200, $limite)));
        $stmt->execute([$usuarioId, ...$params]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Cantidad de notificaciones visibles no leídas (sin comunicados). */
    public static function contarNoLeidas(int $usuarioId, string $rol): int {
        $db = Database::getConnection();
        [$where, $params] = self::filtroVisibilidad($db, $usuarioId, $rol);
        $stmt = $db->prepare("SELECT COUNT(*) FROM notificaciones n
                              LEFT JOIN notificaciones_leidas nl ON nl.notificacion_id = n.id AND nl.usuario_id = ?
                              WHERE $where AND n.tipo != 'comunicado' AND nl.id IS NULL");
        $stmt->execute([$usuarioId, ...$params]);
        return (int) $stmt->fetchColumn();
    }

    /** true si el usuario puede ver esa notificación (para marcarla como leída). */
    public static function esVisiblePara(int $notificacionId, int $usuarioId, string $rol): bool {
        $db = Database::getConnection();
        [$where, $params] = self::filtroVisibilidad($db, $usuarioId, $rol);
        $stmt = $db->prepare("SELECT 1 FROM notificaciones n WHERE n.id = ? AND $where LIMIT 1");
        $stmt->execute([$notificacionId, ...$params]);
        return (bool) $stmt->fetchColumn();
    }

    /**
     * Endpoint común "marcar como leída": valida CSRF, que la notificación
     * sea visible para el usuario logueado y guarda en notificaciones_leidas.
     */
    public static function marcarLeidaAjax(string $rol): void {
        require_role($rol);
        header('Content-Type: application/json');
        $userId = (int) $_SESSION['usuario_id'];

        if (!verify_csrf_token((string) input('csrf_token', ''))) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'Token de seguridad inválido.']);
            return;
        }

        $notifId = (int) input('notificacion_id', 0);
        if (!$notifId || !self::esVisiblePara($notifId, $userId, $rol)) {
            http_response_code(404);
            echo json_encode(['ok' => false, 'error' => 'Notificación no encontrada.']);
            return;
        }

        Database::getConnection()
            ->prepare("INSERT IGNORE INTO notificaciones_leidas (notificacion_id, usuario_id) VALUES (?, ?)")
            ->execute([$notifId, $userId]);

        echo json_encode(['ok' => true, 'noLeidas' => self::contarNoLeidas($userId, $rol)]);
    }
}
