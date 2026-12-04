<?php
require_once __DIR__ . '/../config/database.php';

class Mensaje {
    public static function getAllConversations($userId, $filters = []) {
        $db = Database::getConnection();
        
        // First, get all conversations where user is participant
        $sql = "
            SELECT 
                c.id,
                c.titulo,
                c.created_at,
                c.updated_at
            FROM conversaciones c
            JOIN conversacion_participantes cp ON c.id = cp.conversacion_id
            WHERE cp.usuario_id = ?
        ";
        $params = [$userId];

        if (!empty($filters['rol'])) {
            // Filter by role of the other participant
            $sql .= " AND EXISTS (
                SELECT 1 FROM conversacion_participantes cp2 
                JOIN usuarios u2 ON cp2.usuario_id = u2.id 
                WHERE cp2.conversacion_id = c.id 
                AND cp2.usuario_id != ? 
                AND u2.rol = ?
            )";
            $params[] = $userId;
            $params[] = $filters['rol'];
        }
        
        if (!empty($filters['busqueda'])) {
            $sql .= " AND (
                c.titulo LIKE ? 
                OR EXISTS (
                    SELECT 1 FROM mensajes m 
                    WHERE m.conversacion_id = c.id 
                    AND m.contenido LIKE ?
                )
            )";
            $searchTerm = "%{$filters['busqueda']}%";
            $params[] = $searchTerm;
            $params[] = $searchTerm;
        }

        $sql .= " ORDER BY c.updated_at DESC";
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $conversaciones = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Datos de todas las conversaciones en tres consultas (no una por
        // conversación): participantes, último mensaje y no leídos.
        $ids = array_map(fn($c) => (int) $c['id'], $conversaciones);
        $extras = self::datosDeConversaciones($ids, (int) $userId);

        $result = [];
        foreach ($conversaciones as $conv) {
            $id = (int) $conv['id'];
            $lastMsg = $extras['ultimo'][$id] ?? null;
            $result[] = [
                'id' => $conv['id'],
                'titulo' => $conv['titulo'],
                'otroParticipante' => $extras['otro'][$id] ?? null,
                'ultimo_mensaje' => $lastMsg['contenido'] ?? null,
                'ultimo_mensaje_fecha' => $lastMsg['created_at'] ?? $conv['created_at'],
                'no_leidos' => $extras['no_leidos'][$id] ?? 0
            ];
        }

        return $result;
    }

    /**
     * Para varias conversaciones de un usuario: el otro participante (el
     * primero que no es él), el último mensaje y la cantidad de no leídos.
     * @return array{otro: array<int, array>, ultimo: array<int, array>, no_leidos: array<int, int>}
     */
    public static function datosDeConversaciones(array $ids, int $userId): array {
        $datos = ['otro' => [], 'ultimo' => [], 'no_leidos' => []];
        $ids = array_values(array_unique(array_map('intval', $ids)));
        if (!$ids) return $datos;
        $db = Database::getConnection();
        $in = implode(',', array_fill(0, count($ids), '?'));

        $stmt = $db->prepare("SELECT cp.conversacion_id, u.id, u.nombre, u.apellido, u.rol, u.email, u.estado, u.created_at, cp.ultimo_leido
                              FROM conversacion_participantes cp
                              JOIN usuarios u ON cp.usuario_id = u.id
                              WHERE cp.conversacion_id IN ($in) AND cp.usuario_id != ?
                              ORDER BY cp.conversacion_id, cp.id");
        $stmt->execute([...$ids, $userId]);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $p) {
            $conv = (int) $p['conversacion_id'];
            unset($p['conversacion_id']);
            $datos['otro'][$conv] ??= $p;
        }

        $stmt = $db->prepare("SELECT m.conversacion_id, m.id, m.contenido, m.created_at
                              FROM mensajes m
                              WHERE m.id IN (
                                  SELECT (SELECT m2.id FROM mensajes m2
                                          WHERE m2.conversacion_id = c.id AND m2.eliminado = 0
                                          ORDER BY m2.created_at DESC, m2.id DESC LIMIT 1)
                                  FROM conversaciones c WHERE c.id IN ($in))");
        $stmt->execute($ids);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $m) {
            $datos['ultimo'][(int) $m['conversacion_id']] = $m;
        }

        $stmt = $db->prepare("SELECT m.conversacion_id, COUNT(*) AS n
                              FROM mensajes m
                              JOIN conversacion_participantes cp ON cp.conversacion_id = m.conversacion_id AND cp.usuario_id = ?
                              WHERE m.conversacion_id IN ($in) AND m.remitente_id != ? AND m.eliminado = 0
                                AND (cp.ultimo_leido IS NULL OR m.created_at > cp.ultimo_leido)
                              GROUP BY m.conversacion_id");
        $stmt->execute([$userId, ...$ids, $userId]);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $datos['no_leidos'][(int) $r['conversacion_id']] = (int) $r['n'];
        }
        return $datos;
    }

    public static function getParticipantesByConversacionId($conversacionId) {
        $db = Database::getConnection();
        $sql = "
            SELECT u.id, u.nombre, u.apellido, u.rol, u.email, u.estado, u.created_at, cp.ultimo_leido
            FROM conversacion_participantes cp
            JOIN usuarios u ON cp.usuario_id = u.id
            WHERE cp.conversacion_id = ?
        ";
        $stmt = $db->prepare($sql);
        $stmt->execute([$conversacionId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function getMensajesByConversacionId($conversacionId) {
        $db = Database::getConnection();
        $sql = "
            SELECT m.*, u.nombre as remitente_nombre, u.apellido as remitente_apellido, u.rol as remitente_rol
            FROM mensajes m
            JOIN usuarios u ON m.remitente_id = u.id
            WHERE m.conversacion_id = ? AND m.eliminado = 0
            ORDER BY m.created_at ASC
        ";
        $stmt = $db->prepare($sql);
        $stmt->execute([$conversacionId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    
    /**
     * Mensajes de varias conversaciones en una sola consulta (mismo formato
     * y orden que getMensajesByConversacionId): [conversacion_id => mensajes].
     */
    public static function getMensajesDeConversaciones(array $ids): array {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        $resultado = array_fill_keys($ids, []);
        if (!$ids) return $resultado;
        $db = Database::getConnection();
        $stmt = $db->prepare("SELECT m.*, u.nombre as remitente_nombre, u.apellido as remitente_apellido, u.rol as remitente_rol
                              FROM mensajes m
                              JOIN usuarios u ON m.remitente_id = u.id
                              WHERE m.conversacion_id IN (" . implode(',', array_fill(0, count($ids), '?')) . ") AND m.eliminado = 0
                              ORDER BY m.conversacion_id, m.created_at ASC, m.id ASC");
        $stmt->execute($ids);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $m) {
            $resultado[(int) $m['conversacion_id']][] = $m;
        }
        return $resultado;
    }

    public static function getUltimoMensajeByConversacionId($conversacionId) {
        $db = Database::getConnection();
        $sql = "
            SELECT m.contenido, m.created_at
            FROM mensajes m
            WHERE m.conversacion_id = ? AND m.eliminado = 0
            ORDER BY m.created_at DESC
            LIMIT 1
        ";
        $stmt = $db->prepare($sql);
        $stmt->execute([$conversacionId]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }
    
    public static function getUnreadCountByConversacionId($conversacionId, $userId) {
        $db = Database::getConnection();
        $sql = "
            SELECT COUNT(*) as count
            FROM mensajes m
            JOIN conversacion_participantes cp ON m.conversacion_id = cp.conversacion_id
            WHERE m.conversacion_id = ? 
            AND m.remitente_id != ? 
            AND m.eliminado = 0 
            AND (cp.ultimo_leido IS NULL OR m.created_at > cp.ultimo_leido)
            AND cp.usuario_id = ?
        ";
        $stmt = $db->prepare($sql);
        $stmt->execute([$conversacionId, $userId, $userId]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        return $result['count'] ?? 0;
    }
    
    public static function marcarComoLeido($conversacionId, $userId) {
        $db = Database::getConnection();
        $sql = "
            UPDATE conversacion_participantes 
            SET ultimo_leido = NOW() 
            WHERE conversacion_id = ? AND usuario_id = ?
        ";
        $stmt = $db->prepare($sql);
        $ok = $stmt->execute([$conversacionId, $userId]);
        // El aviso de "mensaje nuevo" de esa conversación queda leído.
        require_once __DIR__ . '/AvisoAutomatico.php';
        AvisoAutomatico::mensajesLeidos((int) $conversacionId, (int) $userId);
        return $ok;
    }
    
    public static function enviarMensaje($conversacionId, $remitenteId, $contenido) {
        if (self::hayAlumno(Database::getConnection(), [(int) $remitenteId])) {
            throw new InvalidArgumentException('Los alumnos no envían mensajes.');
        }
        $db = Database::getConnection();
        
        // Insert message
        $sql = "
            INSERT INTO mensajes (conversacion_id, remitente_id, contenido, tipo, leido, eliminado, created_at) 
            VALUES (?, ?, ?, 'texto', 0, 0, NOW())
        ";
        $stmt = $db->prepare($sql);
        $stmt->execute([$conversacionId, $remitenteId, $contenido]);
        $mensajeId = (int) $db->lastInsertId();
        
        // Update conversation updated_at
        $sql2 = "
            UPDATE conversaciones 
            SET updated_at = NOW() 
            WHERE id = ?
        ";
        $stmt2 = $db->prepare($sql2);
        $stmt2->execute([$conversacionId]);

        // Aviso de mensaje nuevo (tutor ← preceptor; preceptor ← tutor/Admin).
        require_once __DIR__ . '/AvisoAutomatico.php';
        AvisoAutomatico::mensaje((int) $conversacionId, (int) $remitenteId, (string) $contenido);
        
        // Id del mensaje creado (truthy, compatible con quien lo usaba como bool).
        return $mensajeId;
    }
    
    /**
     * Reglas de mensajería (reglas_del_sistema.md §17): el alumno no
     * participa de ninguna conversación. Se valida acá además de en cada
     * controller, para que ningún flujo pueda crear una conversación con un
     * alumno ni enviar mensajes como alumno.
     */
    private static function hayAlumno(PDO $db, array $usuarioIds): bool {
        $usuarioIds = array_values(array_filter(array_map('intval', $usuarioIds)));
        if (!$usuarioIds) return false;
        $in = implode(',', array_fill(0, count($usuarioIds), '?'));
        $stmt = $db->prepare("SELECT COUNT(*) FROM usuarios WHERE id IN ($in) AND rol = 'alumno'");
        $stmt->execute($usuarioIds);
        return (int) $stmt->fetchColumn() > 0;
    }

    /** Ids de los otros participantes activos de una conversación. */
    public static function otrosParticipantes(int $conversacionId, int $userId): array {
        $db = Database::getConnection();
        $stmt = $db->prepare("SELECT usuario_id FROM conversacion_participantes WHERE conversacion_id = ? AND usuario_id != ? AND activo = 1");
        $stmt->execute([$conversacionId, $userId]);
        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    public static function crearConversacion($participantes, $titulo = null) {
        $db = Database::getConnection();
        if (self::hayAlumno($db, (array) $participantes)) {
            throw new InvalidArgumentException('Los alumnos no participan de la mensajería.');
        }
        
        // First, check if conversation already exists
        $placeholders = str_repeat('?,', count($participantes) - 1) . '?';
        $sqlCheck = "
            SELECT c.id
            FROM conversaciones c
            JOIN conversacion_participantes cp ON c.id = cp.conversacion_id
            WHERE c.tipo = 'directo'
            AND cp.usuario_id IN ($placeholders)
            GROUP BY c.id
            HAVING COUNT(DISTINCT cp.usuario_id) = ?
            LIMIT 1
        ";
        $paramsCheck = array_merge($participantes, [count($participantes)]);
        $stmtCheck = $db->prepare($sqlCheck);
        $stmtCheck->execute($paramsCheck);
        $existingConv = $stmtCheck->fetch(PDO::FETCH_ASSOC);
        
        if ($existingConv) {
            return $existingConv['id'];
        }
        
        // Create new conversation
        $sql = "
            INSERT INTO conversaciones (titulo, tipo, created_at, updated_at) 
            VALUES (?, 'directo', NOW(), NOW())
        ";
        $stmt = $db->prepare($sql);
        $stmt->execute([$titulo]);
        $conversacionId = $db->lastInsertId();
        
        // Add participants
        foreach ($participantes as $userId) {
            $sql2 = "
                INSERT INTO conversacion_participantes (conversacion_id, usuario_id, activo, created_at) 
                VALUES (?, ?, 1, NOW())
            ";
            $stmt2 = $db->prepare($sql2);
            $stmt2->execute([$conversacionId, $userId]);
        }
        
        return $conversacionId;
    }
    
    public static function getConversacionById($conversacionId, $userId) {
        $db = Database::getConnection();
        
        // Check if user is participant
        $sqlCheck = "
            SELECT 1 FROM conversacion_participantes 
            WHERE conversacion_id = ? AND usuario_id = ?
        ";
        $stmtCheck = $db->prepare($sqlCheck);
        $stmtCheck->execute([$conversacionId, $userId]);
        
        if (!$stmtCheck->fetch()) {
            return null;
        }
        
        $sql = "SELECT * FROM conversaciones WHERE id = ?";
        $stmt = $db->prepare($sql);
        $stmt->execute([$conversacionId]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }
}
