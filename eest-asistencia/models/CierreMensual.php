<?php
require_once __DIR__ . '/../config/database.php';

/**
 * Cierre mensual de asistencias (tabla cierres_mensuales, hallazgo H10).
 * Un mes queda abierto hasta que el Admin lo cierra desde Gestión Técnica
 * (decisión 3.2: solo manual, sin cierre automático). Al cerrarlo, los
 * registros del mes quedan con cierre_mensual_id y los 'abierta' pasan a
 * 'cerrada'. El Preceptor ya no puede editarlos; el Admin sí (quedan
 * 'modificada' y auditados, como siempre).
 */
class CierreMensual {
    private static ?array $cerrados = null;

    private const MESES = [1 => 'Enero', 2 => 'Febrero', 3 => 'Marzo', 4 => 'Abril', 5 => 'Mayo', 6 => 'Junio',
        7 => 'Julio', 8 => 'Agosto', 9 => 'Septiembre', 10 => 'Octubre', 11 => 'Noviembre', 12 => 'Diciembre'];

    public static function nombreMes(int $mes): string {
        return self::MESES[$mes] ?? (string) $mes;
    }

    /** true si (anio, mes) tiene fila en cierres_mensuales. Cacheado por request. */
    public static function estaCerrado(int $anio, int $mes): bool {
        if (self::$cerrados === null) {
            self::$cerrados = [];
            $db = Database::getConnection();
            foreach ($db->query("SELECT anio, mes FROM cierres_mensuales")->fetchAll(PDO::FETCH_ASSOC) as $c) {
                self::$cerrados[(int) $c['anio'] . '-' . (int) $c['mes']] = true;
            }
        }
        return isset(self::$cerrados[$anio . '-' . $mes]);
    }

    public static function listar(): array {
        $db = Database::getConnection();
        return $db->query("SELECT cm.*, u.nombre AS cerrador_nombre, u.apellido AS cerrador_apellido,
                                  (SELECT COUNT(*) FROM registros_asistencia ra WHERE ra.cierre_mensual_id = cm.id) AS registros
                           FROM cierres_mensuales cm
                           LEFT JOIN usuarios u ON u.id = cm.cerrado_por
                           ORDER BY cm.anio DESC, cm.mes DESC")->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Cierra (anio, mes). No permite cerrar meses futuros ni cerrar dos veces.
     * Devuelve ['ok' => true, 'id' => ..., 'cerrados' => n, 'total' => n] o ['ok' => false, 'error' => ...].
     */
    public static function cerrar(int $anio, int $mes, string $observaciones, int $adminId): array {
        if ($mes < 1 || $mes > 12 || $anio < 2000 || $anio > 2100) {
            return ['ok' => false, 'error' => 'Mes o año inválido.'];
        }
        $hoy = new DateTimeImmutable('now', new DateTimeZone('America/Argentina/Buenos_Aires'));
        if ($anio * 12 + $mes > (int) $hoy->format('Y') * 12 + (int) $hoy->format('n')) {
            return ['ok' => false, 'error' => 'No se puede cerrar un mes que todavía no empezó.'];
        }
        if (self::estaCerrado($anio, $mes)) {
            return ['ok' => false, 'error' => self::nombreMes($mes) . " $anio ya está cerrado."];
        }

        $desde = sprintf('%04d-%02d-01', $anio, $mes);
        $hasta = (new DateTimeImmutable($desde))->modify('last day of this month')->format('Y-m-d');

        $db = Database::getConnection();
        $db->beginTransaction();
        try {
            $db->prepare("INSERT INTO cierres_mensuales (anio, mes, cerrado_por, observaciones) VALUES (?, ?, ?, ?)")
               ->execute([$anio, $mes, $adminId, $observaciones !== '' ? $observaciones : null]);
            $cierreId = (int) $db->lastInsertId();

            // Auditoría de cada registro que pasa de 'abierta' a 'cerrada'.
            $db->prepare("INSERT INTO auditoria_asistencias (registro_id, alumno_id, usuario_id, accion, campo_modificado, valor_anterior, valor_nuevo, observaciones)
                          SELECT id, NULL, ?, 'cierre_mensual', 'estado', 'abierta', 'cerrada', ?
                          FROM registros_asistencia
                          WHERE fecha BETWEEN ? AND ? AND estado = 'abierta'")
               ->execute([$adminId, "Cierre mensual #$cierreId", $desde, $hasta]);

            $stmt = $db->prepare("UPDATE registros_asistencia
                                  SET estado = 'cerrada', cerrado_en = NOW()
                                  WHERE fecha BETWEEN ? AND ? AND estado = 'abierta'");
            $stmt->execute([$desde, $hasta]);
            $cerrados = $stmt->rowCount();

            // Todos los registros del mes (salvo anulados) quedan asociados al cierre;
            // los 'modificada' conservan su estado.
            $stmt = $db->prepare("UPDATE registros_asistencia SET cierre_mensual_id = ?
                                  WHERE fecha BETWEEN ? AND ? AND estado != 'anulada'");
            $stmt->execute([$cierreId, $desde, $hasta]);
            $total = $stmt->rowCount();

            $db->commit();
        } catch (Exception $e) {
            $db->rollBack();
            if (str_contains($e->getMessage(), 'uq_anio_mes_institucion')) {
                return ['ok' => false, 'error' => self::nombreMes($mes) . " $anio ya está cerrado."];
            }
            error_log('[CierreMensual] ' . $e->getMessage());
            return ['ok' => false, 'error' => 'No se pudo cerrar el mes.'];
        }

        self::$cerrados = null;
        return ['ok' => true, 'id' => $cierreId, 'cerrados' => $cerrados, 'total' => $total];
    }
}
