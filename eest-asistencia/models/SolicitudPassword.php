<?php
require_once __DIR__ . '/../config/database.php';

/**
 * Solicitudes de restablecimiento de contraseña ("¿Olvidaste tu clave?").
 *
 * Flujo (tabla solicitudes_password):
 *  1. El usuario pone su email en "¿Olvidaste tu clave?" → se crea una
 *     solicitud 'pendiente' (una sola por usuario: si ya tiene una
 *     pendiente no se crea otra). La contraseña vieja sigue funcionando.
 *  2. El Admin la acepta desde Usuarios → 'aprobada' (resuelta_por,
 *     resuelta_en).
 *  3. El usuario vuelve a poner su email (en el login o en "¿Olvidaste tu
 *     clave?"), elige la contraseña nueva y la solicitud pasa a
 *     'completada'.
 */
class SolicitudPassword {
    /** Solicitud del usuario en ese estado (la más nueva), o null. */
    public static function delUsuario(int $usuarioId, string $estado, ?PDO $db = null): ?array {
        $db = $db ?: Database::getConnection();
        $stmt = $db->prepare("SELECT * FROM solicitudes_password WHERE usuario_id = ? AND estado = ? ORDER BY id DESC LIMIT 1");
        $stmt->execute([$usuarioId, $estado]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public static function getById(int $id): ?array {
        $stmt = Database::getConnection()->prepare("SELECT * FROM solicitudes_password WHERE id = ? LIMIT 1");
        $stmt->execute([$id]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /**
     * Crea la solicitud pendiente del usuario. Si ya tiene una pendiente no
     * crea otra. Devuelve ['id' => ..., 'nueva' => bool].
     */
    public static function crear(array $usuario): array {
        $db = Database::getConnection();
        $existente = self::delUsuario((int) $usuario['id'], 'pendiente', $db);
        if ($existente) {
            return ['id' => (int) $existente['id'], 'nueva' => false];
        }
        $db->prepare("INSERT INTO solicitudes_password (usuario_id, estado) VALUES (?, 'pendiente')")
           ->execute([(int) $usuario['id']]);
        return ['id' => (int) $db->lastInsertId(), 'nueva' => true];
    }

    /** Prefijo de clave_dedup de la notificación al Admin (Notificacion::SUBTIPOS). */
    public const PREFIJO_AVISO = 'pwd';

    /**
     * Avisa a cada Admin activo: "<Nombre Apellido> pidió restablecer su
     * contraseña". Al tocarla, lleva a Usuarios con ese usuario resaltado.
     */
    public static function notificarAdmins(array $usuario, int $solicitudId): void {
        require_once __DIR__ . '/AvisoAutomatico.php';
        $nombre = trim($usuario['nombre'] . ' ' . $usuario['apellido']);
        $admins = Database::getConnection()
            ->query("SELECT id FROM usuarios WHERE rol = 'admin' AND estado = 'activo'")
            ->fetchAll(PDO::FETCH_COLUMN);
        foreach ($admins as $adminId) {
            AvisoAutomatico::avisar((int) $adminId, 'admin', self::PREFIJO_AVISO . ':' . $solicitudId,
                "$nombre pidió restablecer su contraseña",
                "$nombre ({$usuario['email']}) usó \"¿Olvidaste tu clave?\". Entrá a Usuarios y tocá \"Aceptar cambio de contraseña\" para que pueda elegir una nueva.",
                'alta', null, (int) $usuario['id']);
        }
    }

    /** Deja leída para todos los Admin la notificación de esa solicitud. */
    public static function marcarAvisoLeido(int $solicitudId): void {
        Database::getConnection()->prepare(
            "INSERT IGNORE INTO notificaciones_leidas (notificacion_id, usuario_id)
             SELECT id, usuario_destino_id FROM notificaciones
             WHERE clave_dedup = ? AND usuario_destino_id IS NOT NULL")
           ->execute([self::PREFIJO_AVISO . ':' . $solicitudId]);
    }

    /** Pasa la solicitud de 'pendiente' a 'aprobada'. true si la aprobó. */
    public static function aprobar(int $solicitudId, int $adminId): bool {
        $stmt = Database::getConnection()->prepare(
            "UPDATE solicitudes_password SET estado = 'aprobada', resuelta_por = ?, resuelta_en = NOW()
             WHERE id = ? AND estado = 'pendiente'");
        $stmt->execute([$adminId, $solicitudId]);
        return $stmt->rowCount() > 0;
    }

    /** Marca como 'completada' la solicitud aprobada del usuario. */
    public static function completar(int $usuarioId, PDO $db): ?int {
        $aprobada = self::delUsuario($usuarioId, 'aprobada', $db);
        if (!$aprobada) {
            return null;
        }
        $db->prepare("UPDATE solicitudes_password SET estado = 'completada' WHERE id = ? AND estado = 'aprobada'")
           ->execute([(int) $aprobada['id']]);
        return (int) $aprobada['id'];
    }

    /** [usuario_id => solicitud_id] de las solicitudes pendientes. */
    public static function pendientesPorUsuario(): array {
        $filas = Database::getConnection()
            ->query("SELECT usuario_id, MAX(id) AS id FROM solicitudes_password WHERE estado = 'pendiente' GROUP BY usuario_id")
            ->fetchAll(PDO::FETCH_ASSOC);
        $mapa = [];
        foreach ($filas as $f) {
            $mapa[(int) $f['usuario_id']] = (int) $f['id'];
        }
        return $mapa;
    }
}
