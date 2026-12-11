<?php
require_once __DIR__ . '/../config/database.php';

/**
 * Retiros anticipados con sus datos obligatorios (reglas_del_sistema.md §13).
 * El estado 'retirado_anticipado' y la hora siguen en detalles_asistencia;
 * acá se guarda motivo, mayoría de edad y adulto que retira.
 */
class RetiroAnticipado {

    /**
     * Valida los datos del formulario. Devuelve [datosNormalizados, null]
     * o [null, 'mensaje de error'].
     */
    public static function validar(array $in): array {
        $hora = trim((string) ($in['hora_retiro'] ?? ''));
        $motivo = trim((string) ($in['motivo'] ?? ''));
        $mayor = (string) ($in['es_mayor_edad'] ?? '');
        $adultoNombre = trim((string) ($in['adulto_nombre'] ?? ''));
        $adultoApellido = trim((string) ($in['adulto_apellido'] ?? ''));
        $adultoDni = preg_replace('/[\s.]/', '', (string) ($in['adulto_dni'] ?? ''));
        $observaciones = trim((string) ($in['observaciones'] ?? ''));

        if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $hora)) {
            return [null, 'Indicá la hora del retiro (HH:MM).'];
        }
        if ($motivo === '') {
            return [null, 'El motivo del retiro es obligatorio.'];
        }
        if (mb_strlen($motivo) > 500 || mb_strlen($observaciones) > 500) {
            return [null, 'El motivo y las observaciones pueden tener hasta 500 caracteres.'];
        }
        if ($mayor !== '0' && $mayor !== '1') {
            return [null, 'Indicá si el alumno es mayor o menor de edad.'];
        }
        $esMayor = $mayor === '1';
        if (!$esMayor) {
            if ($adultoNombre === '' || $adultoApellido === '') {
                return [null, 'Si el alumno es menor, indicá nombre y apellido del adulto que lo retira.'];
            }
            if (!preg_match('/^\d{7,8}$/', $adultoDni)) {
                return [null, 'El DNI del adulto que retira tiene que tener 7 u 8 números.'];
            }
            if (mb_strlen($adultoNombre) > 100 || mb_strlen($adultoApellido) > 100) {
                return [null, 'Nombre o apellido del adulto demasiado largos.'];
            }
        }

        return [[
            'hora_retiro' => $hora . ':00',
            'motivo' => $motivo,
            'es_mayor_edad' => $esMayor ? 1 : 0,
            'adulto_nombre' => $esMayor ? null : $adultoNombre,
            'adulto_apellido' => $esMayor ? null : $adultoApellido,
            'adulto_dni' => $esMayor ? null : $adultoDni,
            'observaciones' => $observaciones !== '' ? $observaciones : null,
        ], null];
    }

    public static function crear(PDO $db, int $detalleId, int $alumnoId, int $registroId, string $fecha, array $datos, int $registradoPor): int {
        $db->prepare("INSERT INTO retiros_anticipados
            (detalle_id, alumno_id, registro_id, fecha, hora_retiro, motivo, es_mayor_edad, adulto_nombre, adulto_apellido, adulto_dni, observaciones, registrado_por)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)")
           ->execute([
               $detalleId, $alumnoId, $registroId, $fecha, $datos['hora_retiro'], $datos['motivo'],
               $datos['es_mayor_edad'], $datos['adulto_nombre'], $datos['adulto_apellido'], $datos['adulto_dni'],
               $datos['observaciones'], $registradoPor,
           ]);
        return (int) $db->lastInsertId();
    }

    /** Corrige los datos de un retiro ya guardado (se volvió a confirmar el modal). */
    public static function actualizar(PDO $db, int $retiroId, array $datos, int $registradoPor): void {
        $db->prepare("UPDATE retiros_anticipados
            SET hora_retiro = ?, motivo = ?, es_mayor_edad = ?, adulto_nombre = ?, adulto_apellido = ?, adulto_dni = ?, observaciones = ?, registrado_por = ?
            WHERE id = ?")
           ->execute([
               $datos['hora_retiro'], $datos['motivo'], $datos['es_mayor_edad'], $datos['adulto_nombre'],
               $datos['adulto_apellido'], $datos['adulto_dni'], $datos['observaciones'], $registradoPor, $retiroId,
           ]);
    }

    /** Borra el retiro de un alumno que dejó de figurar como retirado. */
    public static function eliminar(PDO $db, int $retiroId): void {
        $db->prepare("DELETE FROM retiros_anticipados WHERE id = ?")->execute([$retiroId]);
    }

    /** ¿Cambió algún dato respecto del retiro guardado? */
    public static function cambio(array $guardado, array $datos): bool {
        foreach (['hora_retiro', 'motivo', 'es_mayor_edad', 'adulto_nombre', 'adulto_apellido', 'adulto_dni', 'observaciones'] as $c) {
            if ((string) ($guardado[$c] ?? '') !== (string) ($datos[$c] ?? '')) return true;
        }
        return false;
    }

    /** Datos de un retiro guardado como los usa el modal del Preceptor. */
    public static function paraModal(array $r): array {
        return [
            'hora' => substr((string) $r['hora_retiro'], 0, 5),
            'motivo' => (string) $r['motivo'],
            'mayor' => (int) $r['es_mayor_edad'] === 1 ? '1' : '0',
            'nombre' => (string) ($r['adulto_nombre'] ?? ''),
            'apellido' => (string) ($r['adulto_apellido'] ?? ''),
            'dni' => (string) ($r['adulto_dni'] ?? ''),
            'observaciones' => (string) ($r['observaciones'] ?? ''),
            'resumen' => self::resumen($r),
        ];
    }

    /**
     * true/false si se puede deducir de la fecha de nacimiento (18 años
     * cumplidos a la fecha indicada); null si no hay fecha cargada.
     */
    public static function esMayorDeEdad(?string $fechaNacimiento, ?string $aFecha = null): ?bool {
        if (empty($fechaNacimiento)) return null;
        try {
            $nac = new DateTimeImmutable($fechaNacimiento);
            $ref = new DateTimeImmutable($aFecha ?: 'now', new DateTimeZone('America/Argentina/Buenos_Aires'));
        } catch (Exception $e) {
            return null;
        }
        return $nac->diff($ref)->y >= 18;
    }

    /** Retiros de un alumno (más recientes primero), con materia. */
    public static function porAlumno(int $alumnoId, int $limite = 50): array {
        $db = Database::getConnection();
        $stmt = $db->prepare("SELECT ra.*, m.nombre AS materia_nombre
                              FROM retiros_anticipados ra
                              JOIN registros_asistencia reg ON reg.id = ra.registro_id
                              JOIN materias m ON m.id = reg.materia_id
                              WHERE ra.alumno_id = ? AND reg.estado != 'anulada'
                              ORDER BY ra.fecha DESC, ra.hora_retiro DESC
                              LIMIT " . (int) $limite);
        $stmt->execute([$alumnoId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /** [detalle_id => retiro] para un conjunto de detalles. */
    public static function porDetalles(array $detalleIds): array {
        $detalleIds = array_values(array_filter(array_map('intval', $detalleIds)));
        if (!$detalleIds) return [];
        $db = Database::getConnection();
        $in = implode(',', array_fill(0, count($detalleIds), '?'));
        $stmt = $db->prepare("SELECT * FROM retiros_anticipados WHERE detalle_id IN ($in)");
        $stmt->execute($detalleIds);
        $map = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) $map[(int) $r['detalle_id']] = $r;
        return $map;
    }

    /** Texto corto para mostrar: "11:20 — Turno médico (retiró: Ana Pérez, DNI 30111222)". */
    public static function resumen(array $r): string {
        $txt = substr((string) $r['hora_retiro'], 0, 5) . ' — ' . $r['motivo'];
        if ((int) $r['es_mayor_edad'] === 1) {
            $txt .= ' (mayor de edad, se retiró solo)';
        } elseif (!empty($r['adulto_nombre'])) {
            $txt .= ' (retiró: ' . trim($r['adulto_nombre'] . ' ' . $r['adulto_apellido']) . ', DNI ' . $r['adulto_dni'] . ')';
        }
        return $txt;
    }
}
