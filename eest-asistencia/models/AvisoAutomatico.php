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

    /**
     * Como avisar(), pero si ya existía esa clave para ese destinatario le
     * pone el texto nuevo y, si cambió, la deja otra vez sin leer (un mensaje
     * más en la misma conversación, otra materia justificada el mismo día).
     */
    public static function avisarOActualizar(int $destinoId, string $rolDestino, string $clave, string $titulo, string $texto,
                                             string $prioridad = 'normal', ?int $alumnoId = null, ?int $creadoPor = null): void {
        if (self::avisar($destinoId, $rolDestino, $clave, $titulo, $texto, $prioridad, $alumnoId, $creadoPor)) return;
        try {
            $db = Database::getConnection();
            $stmt = $db->prepare("UPDATE notificaciones SET titulo = ?, contenido = ?, created_at = NOW(), activo = 1
                                  WHERE usuario_destino_id = ? AND clave_dedup = ? AND (titulo <> ? OR contenido <> ?)");
            $stmt->execute([mb_substr($titulo, 0, 255), $texto, $destinoId, $clave, mb_substr($titulo, 0, 255), $texto]);
            if ($stmt->rowCount() > 0) {
                $db->prepare("DELETE nl FROM notificaciones_leidas nl
                              JOIN notificaciones n ON n.id = nl.notificacion_id
                              WHERE n.usuario_destino_id = ? AND n.clave_dedup = ? AND nl.usuario_id = ?")
                   ->execute([$destinoId, $clave, $destinoId]);
            }
        } catch (Throwable $e) { /* best effort */ }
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

    /**
     * Alumno y sus tutores: una justificación fue aprobada o rechazada. Las
     * justificaciones se envían una por materia: las del mismo día con el
     * mismo resultado van en una sola notificación, que suma las materias.
     */
    public static function justificacionResuelta(int $justificacionId, int $revisorId): void {
        try {
            $j = self::justificacion($justificacionId);
            if (!$j || !in_array($j['estado'], ['aprobada', 'rechazada'], true)) return;
            $aprobada = $j['estado'] === 'aprobada';
            $alumnoId = (int) $j['alumno_id'];
            $del = self::delMismoDia($alumnoId, $j['fecha'], $j['estado']);
            $materias = self::listaMaterias(array_column($del, 'materia'));
            $comentarios = array_values(array_unique(array_filter(array_map('trim', array_column($del, 'comentario_revisor')))));
            $fecha = date('d/m/Y', strtotime($j['fecha']));
            $nombre = trim($j['nombre'] . ' ' . $j['apellido']);
            $titulo = $aprobada ? 'Justificación aprobada' : 'Justificación rechazada';
            $resultado = ($aprobada ? 'aprobada' : 'rechazada') . ': '
                . ($aprobada ? 'queda como ausencia justificada.' : 'sigue como ausencia.')
                . ($comentarios ? "\n" . ($aprobada ? 'Comentario' : 'Motivo') . ': ' . implode(' ', $comentarios) : '');
            $clave = "justif:$alumnoId:{$j['fecha']}:{$j['estado']}";
            $prioridad = $aprobada ? 'normal' : 'alta';

            self::avisarOActualizar($alumnoId, 'alumno', $clave, $titulo,
                "La justificación de tu ausencia del $fecha en $materias fue $resultado",
                $prioridad, $alumnoId, $revisorId);
            foreach (self::tutoresDe($alumnoId) as $tutorId) {
                self::avisarOActualizar($tutorId, 'padre_tutor', $clave, "$titulo: $nombre",
                    "La justificación de la ausencia de $nombre del $fecha en $materias fue $resultado",
                    $prioridad, $alumnoId, $revisorId);
            }
        } catch (Throwable $e) { /* best effort */ }
    }

    /** Preceptores del curso: llegó una justificación para revisar (una por alumno y día). */
    public static function justificacionPendiente(int $justificacionId, int $enviadoPor): void {
        try {
            $j = self::justificacion($justificacionId);
            if (!$j || $j['estado'] !== 'pendiente') return;
            $alumnoId = (int) $j['alumno_id'];
            $materias = self::listaMaterias(array_column(self::delMismoDia($alumnoId, $j['fecha'], 'pendiente'), 'materia'));
            $stmtP = Database::getConnection()->prepare("SELECT u.id FROM preceptor_cursos pc
                                   JOIN usuarios u ON u.id = pc.preceptor_id AND u.estado = 'activo'
                                   WHERE pc.curso_id = ? AND pc.activo = 1");
            $stmtP->execute([(int) $j['curso_id']]);
            $nombre = trim($j['apellido'] . ', ' . $j['nombre'], ', ');
            $fecha = date('d/m/Y', strtotime($j['fecha']));
            foreach ($stmtP->fetchAll(PDO::FETCH_COLUMN) as $preceptorId) {
                self::avisarOActualizar((int) $preceptorId, 'preceptor', "justif_pend:$alumnoId:{$j['fecha']}", "Justificación para revisar: $nombre",
                    "Llegó una justificación de la ausencia de $nombre del $fecha en $materias. Revisala en Justificaciones.",
                    'normal', $alumnoId, $enviadoPor);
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
                self::avisarOActualizar((int) $dest['id'], $dest['rol'], $clave, $titulo, $texto, 'normal', null, $remitenteId);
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
            $stmt = $db->prepare("SELECT rp.*, c.anio, c.division, t.nombre AS titular_nombre, t.apellido AS titular_apellido
                                  FROM reemplazos_preceptores rp
                                  LEFT JOIN cursos c ON c.id = rp.curso_id
                                  LEFT JOIN usuarios t ON t.id = rp.preceptor_titular_id
                                  WHERE rp.id = ?");
            $stmt->execute([$reemplazoId]);
            $r = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$r || empty($r['preceptor_reemplazante_id']) || $r['estado'] !== 'asignado') return;
            $reemplazante = (int) $r['preceptor_reemplazante_id'];
            // Los pedidos son por clase: las del mismo curso y día que cubre
            // este preceptor van en un solo aviso, con todas las materias.
            $stmtM = $db->prepare("SELECT m.nombre FROM reemplazos_preceptores rp
                                   LEFT JOIN materias m ON m.id = rp.materia_id
                                   WHERE rp.curso_id = ? AND rp.fecha = ? AND rp.preceptor_reemplazante_id = ? AND rp.estado = 'asignado'
                                   ORDER BY rp.id");
            $stmtM->execute([(int) $r['curso_id'], $r['fecha'], $reemplazante]);
            $materias = array_values(array_filter($stmtM->fetchAll(PDO::FETCH_COLUMN)));
            $fecha = date('d/m/Y', strtotime($r['fecha']));
            $curso = $r['anio'] !== null ? $r['anio'] . '° ' . $r['division'] : 'el curso';
            $turno = $r['turno'] ? ' (turno ' . $r['turno'] . ')' : '';
            $titular = trim(($r['titular_nombre'] ?? '') . ' ' . ($r['titular_apellido'] ?? ''));
            $texto = "Cubrís a $titular el $fecha en $curso$turno" . ($materias ? ': ' . self::listaMaterias($materias) : '')
                . ". Tomá la asistencia de ese curso desde Asistencia."
                . (!empty($r['motivo']) ? "\nMotivo: {$r['motivo']}" : '');
            self::avisarOActualizar($reemplazante, 'preceptor', "reemplazo:{$r['curso_id']}:{$r['fecha']}:$reemplazante",
                "Reemplazo asignado: $curso, $fecha", $texto, 'alta', null, $directivoId);
        } catch (Throwable $e) { /* best effort */ }
    }

    /**
     * Directivos: un preceptor indicó que falta y quedaron pedidos de
     * reemplazo sin asignar. Un aviso por preceptor y día a cada directivo
     * activo; si vuelve a indicar el mismo día, se actualiza el mismo aviso.
     */
    public static function pedidoReemplazo(int $preceptorId, string $fecha): void {
        try {
            $db = Database::getConnection();
            $stmt = $db->prepare("SELECT rp.motivo, c.anio, c.division
                                  FROM reemplazos_preceptores rp
                                  JOIN cursos c ON c.id = rp.curso_id
                                  WHERE rp.preceptor_titular_id = ? AND rp.fecha = ? AND rp.estado = 'sin_asignar'
                                  ORDER BY c.anio, c.division, rp.id");
            $stmt->execute([$preceptorId, $fecha]);
            $pedidos = $stmt->fetchAll(PDO::FETCH_ASSOC);
            $preceptor = self::usuario($preceptorId);
            if (!$pedidos || !$preceptor) return;

            $cursos = array_values(array_unique(array_map(fn($p) => $p['anio'] . '° ' . $p['division'] . '°', $pedidos)));
            $ultimo = array_pop($cursos);
            $listaCursos = $cursos ? implode(', ', $cursos) . ' y ' . $ultimo : $ultimo;
            $nombre = trim($preceptor['nombre'] . ' ' . $preceptor['apellido']);
            $fechaTexto = date('d/m/Y', strtotime($fecha));
            $n = count($pedidos);
            $motivo = (string) ($pedidos[0]['motivo'] ?? '');
            $texto = "$nombre avisó que falta el $fechaTexto. Quedan $n " . ($n === 1 ? 'clase' : 'clases')
                . " sin preceptor en $listaCursos. Asigná quién la" . ($n === 1 ? '' : 's') . " cubre desde Reemplazos."
                . ($motivo !== '' && $motivo !== 'Ausencia de preceptor' ? "\nMotivo: $motivo" : '');

            $directivos = $db->query("SELECT id FROM usuarios WHERE rol = 'directivo' AND estado = 'activo'")->fetchAll(PDO::FETCH_COLUMN);
            foreach ($directivos as $directivoId) {
                self::avisarOActualizar((int) $directivoId, 'directivo', "reemplazo_pedido:$preceptorId:$fecha",
                    "Pedido de reemplazo: $nombre, $fechaTexto", $texto, 'alta', null, $preceptorId);
            }
        } catch (Throwable $e) { /* best effort */ }
    }

    private static function justificacion(int $id): ?array {
        $stmt = Database::getConnection()->prepare("SELECT j.id, j.estado, j.alumno_id, reg.fecha, reg.curso_id, u.nombre, u.apellido
                                                    FROM justificaciones j
                                                    JOIN detalles_asistencia da ON da.id = j.detalle_id
                                                    JOIN registros_asistencia reg ON reg.id = da.registro_id
                                                    JOIN usuarios u ON u.id = j.alumno_id
                                                    WHERE j.id = ?");
        $stmt->execute([$id]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /** Justificaciones del alumno para las clases de ese día, en ese estado, con la materia. */
    private static function delMismoDia(int $alumnoId, string $fecha, string $estado): array {
        $stmt = Database::getConnection()->prepare("SELECT j.id, j.comentario_revisor, m.nombre AS materia
                                                    FROM justificaciones j
                                                    JOIN detalles_asistencia da ON da.id = j.detalle_id
                                                    JOIN registros_asistencia reg ON reg.id = da.registro_id
                                                    JOIN materias m ON m.id = reg.materia_id
                                                    WHERE j.alumno_id = ? AND reg.fecha = ? AND j.estado = ? AND reg.estado != 'anulada'
                                                    ORDER BY reg.hora_inicio, j.id");
        $stmt->execute([$alumnoId, $fecha, $estado]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /** "Matemática", "Matemática e Inglés", "Matemática, Inglés y Física". */
    private static function listaMaterias(array $materias): string {
        $materias = array_values(array_unique($materias));
        if (count($materias) <= 1) return $materias[0] ?? 'una materia';
        $ultima = array_pop($materias);
        $conector = preg_match('/^(i|hi)/iu', $ultima) ? ' e ' : ' y ';
        return implode(', ', $materias) . $conector . $ultima;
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
