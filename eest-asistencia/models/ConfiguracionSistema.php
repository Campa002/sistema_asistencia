<?php
require_once __DIR__ . '/../config/database.php';

class ConfiguracionSistema {
    /**
     * Cómo se muestra cada ajuste en Configuración, en lenguaje simple.
     * 'avanzado' => va en la sección plegable "Opciones avanzadas".
     * 'interno' => no se muestra ni se edita a mano.
     */
    public const AJUSTES = [
        'ciclo_lectivo_actual' => ['etiqueta' => 'Año lectivo en curso', 'ayuda' => 'El año que usan la toma de asistencia, las inscripciones y los reportes. Cambialo solo cuando empieza un nuevo año escolar.'],
        'alerta_faltas_aviso'  => ['etiqueta' => 'Faltas para el primer aviso', 'ayuda' => 'Al llegar a esta cantidad de faltas en el año, el sistema avisa al alumno, a su familia y a los preceptores del curso.'],
        'alerta_faltas_acta'   => ['etiqueta' => 'Faltas para el segundo aviso de inasistencias', 'ayuda' => 'Al llegar a esta cantidad de faltas en el año, el sistema vuelve a avisar al alumno, a su familia y a los preceptores del curso.'],
        'maximo_faltas'        => ['etiqueta' => 'Máximo de faltas por año', 'ayuda' => 'Al llegar a este número también se avisa a la Dirección y a Administración.'],
        'regla_15_minutos'     => ['etiqueta' => 'Regla de los 15 minutos', 'ayuda' => 'Si está activada, el alumno que llega más de 15 minutos tarde queda como ausente con presente.'],
        'mantenimiento_modo'   => ['etiqueta' => 'Modo mantenimiento', 'ayuda' => 'Mientras está activado, solo Administración puede entrar; el resto ve un aviso de mantenimiento.'],
        'mysqldump_path'       => ['etiqueta' => 'Programa mysqldump (opcional)', 'ayuda' => 'Dejalo vacío: el sistema lo encuentra solo. Completalo solo si el soporte técnico te indica la ubicación (lo usa el script que genera el SQL completo).', 'avanzado' => true],
        'email_from'           => ['etiqueta' => 'Correo que envía los avisos', 'ayuda' => 'La dirección que aparece como remitente en los correos del sistema. Cambiala solo si el soporte técnico lo indica.', 'avanzado' => true],
        'version_sistema'      => ['etiqueta' => 'Versión del sistema', 'ayuda' => 'Dato informativo para el soporte técnico.', 'avanzado' => true],
        'estado_sistema'       => ['etiqueta' => 'Estado del sistema', 'ayuda' => 'Dato informativo para el soporte técnico.', 'avanzado' => true],
        // Internos u obsoletos (el envío de emails ya no usa SMTP propio).
        'alertas_tarde_desde'  => ['interno' => true],
        'email_smtp_host'      => ['interno' => true],
        'email_smtp_port'      => ['interno' => true],
        'email_smtp_user'      => ['interno' => true],
        'email_smtp_pass'      => ['interno' => true],
    ];

    /** Nombre del ajuste para mostrar (o la descripción guardada si no está en la lista). */
    public static function etiqueta(string $clave, ?string $descripcion = null): string {
        return self::AJUSTES[$clave]['etiqueta'] ?? ($descripcion ?: $clave);
    }

    public static function esInterno(string $clave): bool {
        return !empty(self::AJUSTES[$clave]['interno']);
    }

    public static function esAvanzado(string $clave): bool {
        return !empty(self::AJUSTES[$clave]['avanzado']);
    }
    public static function getAll() {
        $db = Database::getConnection();
        $stmt = $db->query("SELECT * FROM configuracion_sistema ORDER BY clave");
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Valores ya leídos en este pedido (una sola consulta para todas las claves). */
    private static ?array $cache = null;

    public static function getValor(string $clave, $default = null) {
        if (self::$cache === null) {
            $db = Database::getConnection();
            self::$cache = $db->query("SELECT clave, valor FROM configuracion_sistema")->fetchAll(PDO::FETCH_KEY_PAIR);
        }
        return array_key_exists($clave, self::$cache) ? self::$cache[$clave] : $default;
    }

    /** Olvida los valores leídos (después de cambiar la tabla por fuera de actualizarValor). */
    public static function limpiarCache(): void {
        self::$cache = null;
    }

    public static function actualizarValor(string $clave, string $valor): bool {
        $db = Database::getConnection();
        $stmt = $db->prepare("UPDATE configuracion_sistema SET valor = ?, updated_at = NOW() WHERE clave = ?");
        $ok = $stmt->execute([$valor, $clave]);
        self::limpiarCache();
        return $ok;
    }
}
