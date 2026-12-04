<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/Mensaje.php';
require_once __DIR__ . '/Notificacion.php';

/**
 * Endpoint liviano de polling (reglas_del_sistema.md §1: "polling simple",
 * sin WebSockets; hallazgo H12). Un único método atiende a todos los roles
 * vía index.php?page={rol}/poll_ajax.
 *
 * Parámetros (POST + csrf_token):
 *   tipo              'mensajes' | 'notificaciones' | 'todo' (default 'todo')
 *   conversacion_id   conversación abierta en pantalla (opcional)
 *   desde_mensaje_id  último mensaje que ya tiene la pantalla
 *   desde_notif_id    última notificación que ya tiene la pantalla
 *
 * Responde:
 *   conversaciones: [{id, noLeidos, ultimoId, preview, hora, titulo, otro: {id, nombre,
 *                    apellidoNombre, rol, rolNombre}}]   (si el rol chatea; alcanza
 *                    para dibujar una conversación nueva sin recargar)
 *   mensajes: [{id, propio, texto, hora}] nuevos de la conversación abierta
 *             (y la marca como leída)
 *   notificaciones: {noLeidas, nuevas: [{id, titulo, contenido, tipo, prioridad, fecha}], ultimoId}
 *                   y, para Alumno, Padre/Tutor y Preceptor, también
 *                   recientes, comunicadosIds y avisos (Notificacion::estadoParaPolling)
 */
class Polling {
    /** Roles que usan mensajería (el alumno no chatea, reglas §17). */
    private const ROLES_CON_MENSAJES = ['admin', 'directivo', 'preceptor', 'padre_tutor'];

    public static function responder(string $rol): void {
        require_role($rol);
        header('Content-Type: application/json');
        header('Cache-Control: no-store');
        $userId = (int) $_SESSION['usuario_id'];

        if (!verify_csrf_token((string) input('csrf_token', ''))) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'Token de seguridad inválido.']);
            return;
        }

        // Liberar el lock de la sesión: el polling no escribe en $_SESSION y
        // así no bloquea las demás peticiones del mismo usuario.
        session_write_close();

        $tipo = (string) input('tipo', 'todo');
        $respuesta = ['ok' => true];

        if (($tipo === 'mensajes' || $tipo === 'todo') && in_array($rol, self::ROLES_CON_MENSAJES, true)) {
            $respuesta['conversaciones'] = self::conversaciones($userId);
            $conversacionId = (int) input('conversacion_id', 0);
            if ($conversacionId > 0) {
                $respuesta['mensajes'] = self::mensajesNuevos($conversacionId, $userId, (int) input('desde_mensaje_id', 0));
            }
        }

        if ($tipo === 'notificaciones' || $tipo === 'todo') {
            $desde = (int) input('desde_notif_id', 0);
            $respuesta['notificaciones'] = [
                'noLeidas' => Notificacion::contarNoLeidas($userId, $rol),
                'nuevas' => $desde > 0 ? array_map(fn($n) => [
                    'id' => (int) $n['id'],
                    'titulo' => $n['titulo'],
                    'contenido' => $n['contenido'],
                    'tipo' => $n['tipo'],
                    'prioridad' => $n['prioridad'],
                    'fecha' => format_date_short_argentina($n['created_at']),
                    'leida' => (bool) $n['leida'],
                ], Notificacion::visiblesPara($userId, $rol, null, 20, null, $desde)) : [],
                'ultimoId' => self::ultimaNotificacionVisible($userId, $rol),
            ];
            // Alumno, Padre/Tutor y Preceptor: además, lo necesario para
            // reflejar comunicados que empiezan hoy, se reactivan, se editan
            // o se desactivan (no siempre son "id mayor").
            if (Notificacion::incluyeComunicados($rol)) {
                $respuesta['notificaciones'] += Notificacion::estadoParaPolling($userId, $rol);
            }
        }

        echo json_encode($respuesta, JSON_UNESCAPED_UNICODE);
    }

    /** Resumen de cada conversación del usuario (no leídos y último mensaje). */
    private static function conversaciones(int $userId): array {
        $db = Database::getConnection();
        $stmt = $db->prepare("SELECT c.id, c.titulo,
                   (SELECT COUNT(*) FROM mensajes m
                     WHERE m.conversacion_id = c.id AND m.remitente_id != ? AND m.eliminado = 0
                       AND (cp.ultimo_leido IS NULL OR m.created_at > cp.ultimo_leido)) AS no_leidos,
                   (SELECT MAX(m2.id) FROM mensajes m2 WHERE m2.conversacion_id = c.id AND m2.eliminado = 0) AS ultimo_id
            FROM conversaciones c
            JOIN conversacion_participantes cp ON cp.conversacion_id = c.id AND cp.usuario_id = ? AND cp.activo = 1");
        $stmt->execute([$userId, $userId]);
        $filas = $stmt->fetchAll(PDO::FETCH_ASSOC);
        // Último mensaje y otro participante de todas, en dos consultas.
        $ultimos = [];
        $ids = array_values(array_filter(array_map(fn($c) => (int) $c['ultimo_id'], $filas)));
        if ($ids) {
            $stmtUlt = $db->prepare("SELECT id, contenido, created_at FROM mensajes WHERE id IN (" . implode(',', array_fill(0, count($ids), '?')) . ")");
            $stmtUlt->execute($ids);
            foreach ($stmtUlt->fetchAll(PDO::FETCH_ASSOC) as $m) $ultimos[(int) $m['id']] = $m;
        }
        // Otro participante (para que el panel pueda dibujar una conversación
        // nueva sin recargar).
        $otros = Mensaje::datosDeConversaciones(array_map(fn($c) => (int) $c['id'], $filas), $userId)['otro'];
        $lista = [];
        foreach ($filas as $c) {
            $preview = '';
            $hora = '';
            $u = $ultimos[(int) $c['ultimo_id']] ?? null;
            if ($u) {
                $preview = mb_strimwidth((string) $u['contenido'], 0, 90, '…');
                $hora = date('H:i', strtotime($u['created_at']));
            }
            $otro = $otros[(int) $c['id']] ?? null;
            $lista[] = [
                'id' => (int) $c['id'],
                'noLeidos' => (int) $c['no_leidos'],
                'ultimoId' => (int) $c['ultimo_id'],
                'preview' => $preview,
                'hora' => $hora,
                'titulo' => (string) ($c['titulo'] ?? ''),
                'otro' => $otro ? [
                    'id' => (int) $otro['id'],
                    'nombre' => trim($otro['nombre'] . ' ' . $otro['apellido']),
                    'apellidoNombre' => $otro['apellido'] . ', ' . $otro['nombre'],
                    'rol' => $otro['rol'],
                    'rolNombre' => get_role_name($otro['rol']),
                ] : null,
            ];
        }
        return $lista;
    }

    /**
     * Mensajes de la conversación abierta con id mayor a $desdeId. Solo si
     * el usuario participa; la marca como leída (la tiene en pantalla).
     */
    private static function mensajesNuevos(int $conversacionId, int $userId, int $desdeId): array {
        if (!Mensaje::getConversacionById($conversacionId, $userId)) {
            return [];
        }
        $db = Database::getConnection();
        $stmt = $db->prepare("SELECT id, remitente_id, contenido, created_at FROM mensajes
                              WHERE conversacion_id = ? AND id > ? AND eliminado = 0
                              ORDER BY id ASC LIMIT 100");
        $stmt->execute([$conversacionId, $desdeId]);
        $nuevos = $stmt->fetchAll(PDO::FETCH_ASSOC);
        Mensaje::marcarComoLeido($conversacionId, $userId);
        return array_map(fn($m) => [
            'id' => (int) $m['id'],
            'propio' => (int) $m['remitente_id'] === $userId,
            'texto' => $m['contenido'],
            'hora' => date('H:i', strtotime($m['created_at'])),
        ], $nuevos);
    }

    private static function ultimaNotificacionVisible(int $userId, string $rol): int {
        $ultimas = Notificacion::visiblesPara($userId, $rol, null, 1);
        return $ultimas ? (int) $ultimas[0]['id'] : 0;
    }
}
