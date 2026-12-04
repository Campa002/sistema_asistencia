<?php
require_once __DIR__ . '/../config/database.php';

/**
 * Avisos automáticos a un destinatario puntual (reglas_del_sistema.md §16):
 * vinculación, justificaciones, retiro anticipado, mensajes nuevos y
 * reemplazos. Las alertas de faltas y de llegadas tarde las genera
 * NotificacionFaltas.
 *
 * Cada aviso es una fila de `notificaciones` con usuario_destino_id y una
 * clave_dedup "prefijo:id" (UNIQUE por destinatario), así el mismo hecho no
 * se avisa dos veces. El prefijo define el tipo que muestra la pantalla
 * Notificaciones (Notificacion::SUBTIPOS).
 *
 * Todo es "best effort": si un aviso falla, la operación que lo disparó
 * (aprobar, registrar, enviar) ya quedó hecha y no se revierte.
 */
class AvisoAutomatico {

    /** Inserta el aviso si no existe esa clave para ese destinatario. */
    public static function avisar(int $destinoId, string $rolDestino, string $clave, string $titulo, string $texto,
                                  string $prioridad = 'normal', ?int $alumnoId = null, ?int $creadoPor = null): bool {
        try {
            $db = Database::getConnection();
            $creadoPor = $creadoPor ?: self::adminPorDefecto($db);
            if (!$creadoPor) return false;
            $stmt = $db->prepare("INSERT IGNORE INTO notificaciones
                (institucion_id, creado_por, titulo, contenido, tipo, prioridad, rol_destino, usuario_destino_id, alumno_id, clave_dedup, activo)
                VALUES (1, ?, ?, ?, 'aviso', ?, ?, ?, ?, ?, 1)");
            $stmt->execute([$creadoPor, mb_substr($titulo, 0, 255), $texto, $prioridad, $rolDestino, $destinoId, $alumnoId, $clave]);
            return $stmt->rowCount() > 0;
        } catch (Throwable $e) {
            return false;
        }
    }

    /** Alumno: el Directivo aprobó o rechazó la vinculación con su padre/tutor. */
    public static function vinculacion(int $solicitudId, int $alumnoId, int $tutorId, bool $aprobada, string $motivo, int $directivoId): void {
        try {
            $tutor = self::usuario($tutorId);
            if (!$tutor) return;
            $nombre = trim($tutor['nombre'] . ' ' . $tutor['apellido']);
            if ($aprobada) {
                $titulo = 'Vinculación aprobada';
                $texto = "La Dirección aprobó la vinculación de $nombre como tu padre/tutor. Desde ahora puede ver tu asistencia y justificar tus ausencias.";
            } else {
                $titulo = 'Vinculación rechazada';
                $texto = "La Dirección rechazó la vinculación de $nombre como tu padre/tutor.\nMotivo: $motivo";
            }
            self::avisar($alumnoId, 'alumno', "vinc:$solicitudId", $titulo, $texto, $aprobada ? 'normal' : 'alta', $alumnoId, $directivoId);
        } catch (Throwable $e) { /* best effort */ }
    }

    /** Alumno y sus tutores: una justificación fue aprobada o rechazada. */
    public static function justificacionResuelta(int $justificacionId, int $revisorId): void {
        try {
            $db = Database::getConnection();
            $stmt = $db->prepare("SELECT j.id, j.estado, j.comentario_revisor, j.alumno_id, reg.fecha, m.nombre AS materia,
                                         u.nombre, u.apellido
                                  FROM justificaciones j
                                  JOIN detalles_asistencia da ON da.id = j.detalle_id
                                  JOIN registros_asistencia reg ON reg.id = da.registro_id
                                  JOIN materias m ON m.id = reg.materia_id
                                  JOIN usuarios u ON u.id = j.alumno_id
                                  WHERE j.id = ?");
            $stmt->execute([$justificacionId]);
            $j = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$j || !in_array($j['estado'], ['aprobada', 'rechazada'], true)) return;

            $aprobada = $j['estado'] === 'aprobada';
            $fecha = date('d/m/Y', strtotime($j['fecha']));
            $comentario = trim((string) $j['comentario_revisor']);
            $nombre = trim($j['nombre'] . ' ' . $j['apellido']);
            $titulo = $aprobada ? 'Justificación aprobada' : 'Justificación rechazada';
            $detalle = $aprobada
                ? "queda como ausencia justificada."
                : "sigue como ausencia." . ($comentario !== '' ? "\nMotivo: $comentario" : '');
            if ($aprobada && $comentario !== '') $detalle .= "\nComentario: $comentario";

            $alumnoId = (int) $j['alumno_id'];
            self::avisar($alumnoId, 'alumno', "justif:$justificacionId", $titulo,
                "La justificación de tu ausencia del $fecha en {$j['materia']} fue " . ($aprobada ? 'aprobada' : 'rechazada') . ": $detalle",
                $aprobada ? 'normal' : 'alta', $alumnoId, $revisorId);
            foreach (self::tutoresDe($alumnoId) as $tutorId) {
                self::avisar($tutorId, 'padre_tutor', "justif:$justificacionId", "$titulo: $nombre",
                    "La justificación de la ausencia de $nombre del $fecha en {$j['materia']} fue " . ($aprobada ? 'aprobada' : 'rechazada') . ": $detalle",
                    $aprobada ? 'normal' : 'alta', $alumnoId, $revisorId);
            }
        } catch (Throwable $e) { /* best effort */ }
    }

    /** Preceptores del curso: llegó una justificación para revisar. */
    public static function justificacionPendiente(int $justificacionId, int $enviadoPor): void {
        try {
            $db = Database::getConnection();
            $stmt = $db->prepare("SELECT j.id, j.alumno_id, j.tipo, reg.fecha, reg.curso_id, m.nombre AS materia, u.nombre, u.apellido
                                  FROM justificaciones j
                                  JOIN detalles_asistencia da ON da.id = j.detalle_id
                                  JOIN registros_asistencia reg ON reg.id = da.registro_id
                                  JOIN materias m ON m.id = reg.materia_id
                                  JOIN usuarios u ON u.id = j.alumno_id
                                  WHERE j.id = ? AND j.estado = 'pendiente'");
            $stmt->execute([$justificacionId]);
            $j = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$j) return;
            $stmtP = $db->prepare("SELECT u.id FROM preceptor_cursos pc
                                   JOIN usuarios u ON u.id = pc.preceptor_id AND u.estado = 'activo'
                                   WHERE pc.curso_id = ? AND pc.activo = 1");
            $stmtP->execute([(int) $j['curso_id']]);
            $nombre = trim($j['apellido'] . ', ' . $j['nombre'], ', ');
            $fecha = date('d/m/Y', strtotime($j['fecha']));
            foreach ($stmtP->fetchAll(PDO::FETCH_COLUMN) as $preceptorId) {
                self::avisar((int) $preceptorId, 'preceptor', "justif_pend:$justificacionId", "Justificación para revisar: $nombre",
                    "Llegó una justificación de la ausencia de $nombre del $fecha en {$j['materia']}. Revisala en Justificaciones.",
                    'normal', (int) $j['alumno_id'], $enviadoPor);
            }
        } catch (Throwable $e) { /* best effort */ }
    }

    /** Tutores: el alumno se retiró antes, con la hora y quién lo retiró. */
    public static function retiro(int $retiroId, int $registradoPor): void {
        try {
            $db = Database::getConnection();
            $stmt = $db->prepare("SELECT ra.*, m.nombre AS materia, u.nombre, u.apellido
                                  FROM retiros_anticipados ra
                                  JOIN registros_asistencia reg ON reg.id = ra.registro_id
                                  JOIN materias m ON m.id = reg.materia_id
                                  JOIN usuarios u ON u.id = ra.alumno_id
                                  WHERE ra.id = ?");
            $stmt->execute([$retiroId]);
            $r = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$r) return;
            $nombre = trim($r['nombre'] . ' ' . $r['apellido']);
            $hora = substr((string) $r['hora_retiro'], 0, 5);
            $fecha = date('d/m/Y', strtotime($r['fecha']));
            $quien = (int) $r['es_mayor_edad'] === 1
                ? 'Se retiró solo/a (es mayor de edad).'
                : 'Lo/la retiró ' . trim($r['adulto_nombre'] . ' ' . $r['adulto_apellido']) . ' (DNI ' . $r['adulto_dni'] . ').';
            $texto = "$nombre se retiró de la escuela antes de hora el $fecha a las $hora, durante {$r['materia']}.\n$quien\nMotivo: {$r['motivo']}";
            foreach (self::tutoresDe((int) $r['alumno_id']) as $tutorId) {
                self::avisar($tutorId, 'padre_tutor', "retiro:$retiroId", "Retiro anticipado: $nombre", $texto, 'alta', (int) $r['alumno_id'], $registradoPor);
            }
        } catch (Throwable $e) { /* best effort */ }
    }

    /**
     * Mensaje nuevo: al tutor si le escribe un preceptor; al preceptor si le
     * escribe un tutor o el Admin. Una sola notificación por conversación:
     * si ya existía, se actualiza y vuelve a quedar sin leer.
     */
    public static function mensaje(int $conversacionId, int $remitenteId, string $contenido): void {
        try {
            $db = Database::getConnection();
            $remitente = self::usuario($remitenteId);
            if (!$remitente) return;
            $stmt = $db->prepare("SELECT u.id, u.rol FROM conversacion_participantes cp
                                  JOIN usuarios u ON u.id = cp.usuario_id
                                  WHERE cp.conversacion_id = ? AND cp.usuario_id <> ? AND cp.activo = 1 AND u.estado = 'activo'");
            $stmt->execute([$conversacionId, $remitenteId]);
            $nombres = ['preceptor' => 'el preceptor', 'padre_tutor' => 'el padre/tutor', 'admin' => 'el Administrador', 'directivo' => 'la Dirección'];
            $nombre = trim($remitente['nombre'] . ' ' . $remitente['apellido']);
            $vista = mb_strlen($contenido) > 160 ? mb_substr($contenido, 0, 157) . '...' : $contenido;
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $dest) {
                $corresponde = ($dest['rol'] === 'padre_tutor' && $remitente['rol'] === 'preceptor')
                    || ($dest['rol'] === 'preceptor' && in_array($remitente['rol'], ['padre_tutor', 'admin'], true));
                if (!$corresponde) continue;
                $clave = "msg:$conversacionId";
                $titulo = "Mensaje nuevo de $nombre";
                $texto = "Te escribió $nombre (" . ($nombres[$remitente['rol']] ?? $remitente['rol']) . "):\n\"$vista\"\nRespondé desde Mensajes.";
                if (!self::avisar((int) $dest['id'], $dest['rol'], $clave, $titulo, $texto, 'normal', null, $remitenteId)) {
                    // Ya había un aviso de esta conversación: se actualiza con
                    // el último mensaje y vuelve a quedar sin leer.
                    $db->prepare("UPDATE notificaciones SET titulo = ?, contenido = ?, created_at = NOW(), activo = 1
                                  WHERE usuario_destino_id = ? AND clave_dedup = ?")
                       ->execute([$titulo, $texto, (int) $dest['id'], $clave]);
                    $db->prepare("DELETE nl FROM notificaciones_leidas nl
                                  JOIN notificaciones n ON n.id = nl.notificacion_id
                                  WHERE n.usuario_destino_id = ? AND n.clave_dedup = ? AND nl.usuario_id = ?")
                       ->execute([(int) $dest['id'], $clave, (int) $dest['id']]);
                }
            }
        } catch (Throwable $e) { /* best effort */ }
    }

    /** Al abrir una conversación, su aviso de mensaje nuevo queda leído. */
    public static function mensajesLeidos(int $conversacionId, int $usuarioId): void {
        try {
            Database::getConnection()->prepare("INSERT IGNORE INTO notificaciones_leidas (notificacion_id, usuario_id)
                SELECT id, ? FROM notificaciones WHERE usuario_destino_id = ? AND clave_dedup = ?")
                ->execute([$usuarioId, $usuarioId, "msg:$conversacionId"]);
        } catch (Throwable $e) { /* best effort */ }
    }

    /** Preceptor reemplazante: la Dirección le asignó un reemplazo. */
    public static function reemplazo(int $reemplazoId, int $directivoId): void {
        try {
            $db = Database::getConnection();
            $stmt = $db->prepare("SELECT rp.*, c.anio, c.division, m.nombre AS materia, t.nombre AS titular_nombre, t.apellido AS titular_apellido
                                  FROM reemplazos_preceptores rp
                                  LEFT JOIN cursos c ON c.id = rp.curso_id
                                  LEFT JOIN materias m ON m.id = rp.materia_id
                                  LEFT JOIN usuarios t ON t.id = rp.preceptor_titular_id
                                  WHERE rp.id = ?");
            $stmt->execute([$reemplazoId]);
            $r = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$r || empty($r['preceptor_reemplazante_id'])) return;
            $fecha = date('d/m/Y', strtotime($r['fecha']));
            $curso = $r['anio'] !== null ? $r['anio'] . '° ' . $r['division'] : 'el curso';
            $turno = $r['turno'] ? ' (turno ' . $r['turno'] . ')' : '';
            $materia = $r['materia'] ? ", en {$r['materia']}" : '';
            $titular = trim(($r['titular_nombre'] ?? '') . ' ' . ($r['titular_apellido'] ?? ''));
            $texto = "Cubrís a $titular el $fecha en $curso$turno$materia. Tomá la asistencia de ese curso desde Asistencia."
                . (!empty($r['motivo']) ? "\nMotivo: {$r['motivo']}" : '');
            // La clave incluye al reemplazante: si la Dirección reasigna, el nuevo también recibe el aviso.
            self::avisar((int) $r['preceptor_reemplazante_id'], 'preceptor', "reemplazo:$reemplazoId:" . (int) $r['preceptor_reemplazante_id'],
                "Reemplazo asignado: $curso, $fecha", $texto, 'alta', null, $directivoId);
        } catch (Throwable $e) { /* best effort */ }
    }

    private static function usuario(int $id): ?array {
        $stmt = Database::getConnection()->prepare("SELECT id, rol, nombre, apellido FROM usuarios WHERE id = ?");
        $stmt->execute([$id]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /** Ids de los tutores activos con vinculación aprobada. */
    private static function tutoresDe(int $alumnoId): array {
        $stmt = Database::getConnection()->prepare("SELECT u.id FROM vinculaciones v
                                                    JOIN usuarios u ON u.id = v.padre_tutor_id
                                                    WHERE v.alumno_id = ? AND v.estado = 'aprobado' AND u.estado = 'activo'");
        $stmt->execute([$alumnoId]);
        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    private static function adminPorDefecto(PDO $db): ?int {
        $id = $db->query("SELECT id FROM usuarios WHERE rol = 'admin' AND estado = 'activo' ORDER BY id LIMIT 1")->fetchColumn();
        return $id ? (int) $id : null;
    }
}
