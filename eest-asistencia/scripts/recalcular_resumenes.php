<?php
/**
 * Recalcula resumen_asistencia_diaria (faltas por día y bloque) en un rango
 * de fechas. Usarlo después de aplicar sql/updates.sql (recalcular todo el
 * ciclo lectivo) o si se corrigió el horario de un curso.
 *
 * Uso (desde la carpeta eest-asistencia):
 *   php scripts/recalcular_resumenes.php                      # todo el ciclo lectivo actual
 *   php scripts/recalcular_resumenes.php --desde=2026-03-01 --hasta=2026-06-30
 *   php scripts/recalcular_resumenes.php --curso=12           # solo un curso
 *   php scripts/recalcular_resumenes.php --simular            # muestra qué recalcularía, sin cambiar nada
 * En XAMPP (Windows):
 *   C:\xampp\php\php.exe scripts\recalcular_resumenes.php
 *
 * Usa la misma conexión que la aplicación (variables de entorno DB_* o
 * config/database.local.php). No dispara alertas ni emails.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Este script solo se ejecuta desde la consola.\n");
}

// Algunos archivos de configuración leen datos de la petición web.
$_SERVER['HTTP_HOST'] = $_SERVER['HTTP_HOST'] ?? 'localhost';
$_SERVER['SCRIPT_NAME'] = $_SERVER['SCRIPT_NAME'] ?? '/index.php';
date_default_timezone_set('America/Argentina/Buenos_Aires');

require_once __DIR__ . '/../models/Asistencia.php';
require_once __DIR__ . '/../models/Matricula.php';
require_once __DIR__ . '/../models/RangoFechas.php';
require_once __DIR__ . '/../models/LogActividad.php';

$op = RangoFechas::desdeArgumentos($argv, Matricula::cicloLectivoActual());
[$valido, $error] = RangoFechas::validar($op['desde'], $op['hasta']);
if (!$valido) {
    fwrite(STDERR, "Error: $error\n");
    exit(1);
}

$pares = Asistencia::paresARecalcular($op['desde'], $op['hasta'], $op['curso']);
echo "Rango: {$op['desde']} a {$op['hasta']}" . ($op['curso'] ? " · curso {$op['curso']}" : '') . "\n";
echo "Días de curso a recalcular: " . count($pares) . "\n";

if ($op['simular']) {
    echo "(simulación: no se modificó nada)\n";
    exit(0);
}

$inicio = microtime(true);
$resultado = Asistencia::recalcularRango($op['desde'], $op['hasta'], $op['curso'], function (int $hechos, int $total) {
    if ($hechos === $total || $hechos % 50 === 0) {
        echo "  $hechos / $total\n";
    }
});
$segundos = round(microtime(true) - $inicio, 1);

try {
    LogActividad::registrar(null, 'RECALCULAR_RESUMENES',
        "Recalculó resúmenes por consola del {$op['desde']} al {$op['hasta']}" . ($op['curso'] ? " (curso {$op['curso']})" : '') . ": {$resultado['pares']} días, {$resultado['errores']} errores",
        'resumen_asistencia_diaria', null, null, $resultado);
} catch (Throwable $e) {
    // El log es best effort.
}

echo "Listo en {$segundos} s: {$resultado['pares']} días recalculados, {$resultado['errores']} errores.\n";
exit($resultado['errores'] > 0 ? 1 : 0);
