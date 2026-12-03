<?php
/**
 * Regenera sql/eest_asistencia.sql (la base completa de instalación) a
 * partir de la base configurada en config/database.php
 * (config/database.local.php o variables de entorno DB_*).
 *
 * Uso (desde la carpeta eest-asistencia):
 *   php scripts/generar_sql_completo.php
 * En XAMPP (Windows):
 *   C:\xampp\php\php.exe scripts\generar_sql_completo.php
 *
 * Antes de exportar revisa la base y se niega (sin escribir nada) si
 * encuentra emails fuera de los dominios de la escuela, filas en
 * log_actividad o backups_registro, o acentos rotos ("Ã", texto guardado
 * con la codificación equivocada) en datos o comentarios.
 *
 * Usa las mismas opciones de mysqldump con las que se generó el archivo y
 * le agrega el mismo encabezado. Ver docs/DEPLOY.md, "Regenerar
 * eest_asistencia.sql".
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Este script solo se ejecuta desde la consola.\n");
}

// Algunos archivos de configuración leen datos de la petición web.
$_SERVER['HTTP_HOST'] = $_SERVER['HTTP_HOST'] ?? 'localhost';
$_SERVER['SCRIPT_NAME'] = $_SERVER['SCRIPT_NAME'] ?? '/index.php';
date_default_timezone_set('America/Argentina/Buenos_Aires');

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../models/Mysqldump.php';

const DOMINIOS_PERMITIDOS = ['eest1.edu.ar', 'alumnos.eest1.edu.ar', 'familias.eest1.edu.ar'];
const DESTINO = __DIR__ . '/../sql/eest_asistencia.sql';
const OPCIONES_MYSQLDUMP = [
    '--default-character-set=utf8mb4',
    '--single-transaction',
    '--skip-comments',
    '--skip-tz-utc',
    '--add-drop-table',
    '--complete-insert',
    '--skip-extended-insert',
];
const ENCABEZADO = <<<'SQL'
-- =====================================================================
-- Sistema de Gestión de Asistencia - EEST N°1 "Eduardo Ader"
-- eest_asistencia.sql: base de datos completa de instalación
-- =====================================================================
--
-- Qué es: la base completa y final del sistema. Tiene la estructura
-- actual (con sql/updates.sql ya aplicado), los datos reales de la
-- escuela y datos de demostración para probar. Importando solo este
-- archivo en una base vacía (cotejamiento utf8mb4_unicode_ci) el sistema
-- queda listo para usar. No hace falta recalcular nada.
--
-- Datos REALES de la escuela (se usan tal cual):
--   institución, especialidades, bloques horarios, cursos y sus turnos
--   (curso_turnos), materias, el horario de clases (asignaciones_materias),
--   la configuración del sistema y los preceptores de la escuela con sus
--   cursos (preceptor_cursos).
--
-- Datos FICTICIOS (demostración): alumnos, padres/tutores, cuentas demo,
--   asistencias, justificaciones, retiros, mensajes, notificaciones,
--   reemplazos y cierres. No hay datos personales reales.
--   En producción, después de importar este archivo, correr
--   sql/limpiar_demo.sql para borrar todo lo ficticio.
--
-- Contraseña de todos los usuarios: password
--   Los preceptores reales de la escuela tienen contraseña provisoria: el
--   sistema les pide cambiarla en el primer ingreso.
--
-- Compatible con MariaDB 10.4 o superior (XAMPP) y MySQL 8.
-- Para bases existentes con datos no se usa este archivo: se aplica
-- sql/updates.sql. Este archivo se regenera con
-- scripts/generar_sql_completo.php (ver docs/DEPLOY.md); no editarlo a mano.
-- =====================================================================

SQL;

function salir(string $mensaje, int $codigo = 1): void {
    fwrite($codigo === 0 ? STDOUT : STDERR, $mensaje . "\n");
    exit($codigo);
}

/**
 * Problemas que impiden exportar: emails fuera de los dominios de la
 * escuela (en cualquier columna de texto), filas en log_actividad o
 * backups_registro y acentos rotos ("Ã") en datos o comentarios.
 */
function buscarProblemas(PDO $db): array {
    $problemas = [];
    foreach (['log_actividad', 'backups_registro'] as $tabla) {
        $filas = (int) $db->query("SELECT COUNT(*) FROM `$tabla`")->fetchColumn();
        if ($filas > 0) {
            $problemas[] = "$tabla tiene $filas filas (pueden incluir IPs, rutas o actividad real). Vaciala antes de exportar.";
        }
    }

    $columnas = $db->query("SELECT table_name AS t, column_name AS c FROM information_schema.columns
                            WHERE table_schema = DATABASE()
                              AND data_type IN ('char', 'varchar', 'tinytext', 'text', 'mediumtext', 'longtext', 'json')
                            ORDER BY table_name, ordinal_position")->fetchAll(PDO::FETCH_ASSOC);
    $patron = '/[A-Za-z0-9._%+\-ñÑ]+@([A-Za-z0-9\-]+(?:\.[A-Za-z0-9\-]+)+)/u';
    foreach ($columnas as $col) {
        $t = $col['t'];
        $c = $col['c'];
        $rotos = (int) $db->query("SELECT COUNT(*) FROM `$t` WHERE `$c` LIKE BINARY '%Ã%'")->fetchColumn();
        if ($rotos > 0) {
            $problemas[] = "$t.$c tiene $rotos valor(es) con acentos rotos (\"Ã\"): se guardaron con la codificación equivocada. Ver sql/updates.sql (SET NAMES utf8mb4).";
        }
        $stmt = $db->query("SELECT `$c` FROM `$t` WHERE `$c` LIKE '%@%'");
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $valor) {
            if (!preg_match_all($patron, (string) $valor, $m, PREG_SET_ORDER)) {
                continue;
            }
            foreach ($m as $coincidencia) {
                if (!in_array(mb_strtolower($coincidencia[1]), DOMINIOS_PERMITIDOS, true)) {
                    $problemas[] = "$t.$c tiene el email \"{$coincidencia[0]}\" (fuera de los dominios de la escuela).";
                }
            }
        }
    }
    $comentarios = $db->query("SELECT table_name AS t, column_name AS c FROM information_schema.columns
                               WHERE table_schema = DATABASE() AND column_comment LIKE BINARY '%Ã%'")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($comentarios as $col) {
        $problemas[] = "El comentario de la columna {$col['t']}.{$col['c']} tiene acentos rotos (\"Ã\").";
    }
    return array_values(array_unique($problemas));
}

/** Limpia la salida de mysqldump para que importe en XAMPP (MariaDB 10.4) y MySQL 8. */
function limpiarVolcado(string $volcado): string {
    $salida = [];
    foreach (preg_split('/\r\n|\n/', $volcado) as $linea) {
        if (str_contains($linea, 'enable the sandbox mode')) continue;   // mariadb-dump nuevo
        if (preg_match('/^\s*(CREATE DATABASE|USE\s)/i', $linea)) continue;
        $linea = preg_replace('/\s*DEFINER\s*=\s*`[^`]*`@`[^`]*`/', '', $linea);
        $linea = str_replace(['utf8mb4_uca1400_ai_ci', 'uca1400_ai_ci'], ['utf8mb4_unicode_ci', 'unicode_ci'], $linea);
        $salida[] = $linea;
    }
    while ($salida && trim($salida[0]) === '') array_shift($salida);
    return implode("\n", $salida);
}

// 1. Revisar la base antes de exportar.
try {
    $db = Database::getConnection();
} catch (Throwable $e) {
    salir('No se pudo conectar a la base "' . DB_NAME . '": ' . $e->getMessage());
}
echo "Base: " . DB_NAME . " (" . DB_HOST . ")\n";
$problemas = buscarProblemas($db);
if ($problemas) {
    salir("No se exportó nada. La base tiene datos que no pueden ir al repositorio:\n  - " . implode("\n  - ", $problemas));
}

// 2. Exportar con mysqldump.
$mysqldump = Mysqldump::localizar();
if ($mysqldump === null) {
    salir('No se encontró mysqldump. Instalá el cliente de MySQL/MariaDB o cargá su ruta en el parámetro "mysqldump_path" de Gestión Técnica.');
}
if (!function_exists('proc_open')) {
    salir('PHP tiene deshabilitada la función proc_open: no se puede ejecutar mysqldump.');
}

$comando = array_merge([$mysqldump, '--host=' . DB_HOST, '--port=' . DB_PORT, '--user=' . DB_USER], OPCIONES_MYSQLDUMP, [DB_NAME]);
$env = getenv();
if (DB_PASS !== '') {
    $env['MYSQL_PWD'] = DB_PASS;
}
$temporal = tempnam(sys_get_temp_dir(), 'eest_sql_');
$proceso = proc_open($comando, [0 => ['pipe', 'r'], 1 => ['file', $temporal, 'w'], 2 => ['pipe', 'w']], $pipes, null, $env ?: null);
if (!is_resource($proceso)) {
    @unlink($temporal);
    salir('No se pudo iniciar mysqldump.');
}
fclose($pipes[0]);
$errores = stream_get_contents($pipes[2]);
fclose($pipes[2]);
$codigo = proc_close($proceso);
$volcado = (string) file_get_contents($temporal);
@unlink($temporal);
if ($codigo !== 0 || trim($volcado) === '') {
    salir("mysqldump falló (código $codigo): " . trim((string) $errores));
}

// 3. Escribir el archivo final (primero a un temporal, para no dejarlo a medias).
$contenido = ENCABEZADO . "\n" . limpiarVolcado($volcado);
$parcial = DESTINO . '.tmp';
if (file_put_contents($parcial, $contenido) === false || !rename($parcial, DESTINO)) {
    @unlink($parcial);
    salir('No se pudo escribir ' . realpath(dirname(DESTINO)) . DIRECTORY_SEPARATOR . 'eest_asistencia.sql');
}
$tablas = (int) $db->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()")->fetchColumn();
salir("Listo: sql/eest_asistencia.sql regenerado ($tablas tablas, " . round(strlen($contenido) / 1024) . " KB). Revisá los cambios con git diff antes de commitear.", 0);
