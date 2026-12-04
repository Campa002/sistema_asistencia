<?php
/**
 * Genera los datos de demostración de todo el ciclo lectivo: alumnos y
 * familias ficticios en todos los cursos, y la asistencia día por día
 * desde el inicio de clases hasta ayer, con justificaciones, retiros,
 * alertas, actas, cierres de mes, correcciones de la Dirección, mensajes,
 * comunicados y reemplazos.
 *
 * Uso (desde la carpeta eest-asistencia):
 *   php scripts/generar_datos_demo.php                        # todo, hasta ayer
 *   php scripts/generar_datos_demo.php --hasta=2026-06-30     # hasta una fecha
 *   php scripts/generar_datos_demo.php --alumnos-por-curso=12 # menos alumnos (base más chica)
 *   php scripts/generar_datos_demo.php --continuar            # agrega solo los días que faltan
 * En XAMPP (Windows):
 *   C:\xampp\php\php.exe scripts\generar_datos_demo.php
 *   C:\xampp\php\php.exe scripts\generar_datos_demo.php --continuar
 *
 * Sin --continuar BORRA los datos demo (con la misma lógica que
 * sql/limpiar_demo.sql) y los vuelve a generar desde el inicio de clases.
 * Conserva la institución, los cursos, el horario, los preceptores de la
 * escuela y las cuentas demo que usa la documentación (admin@,
 * directivo.demo@, preceptor.demo@, lucas.alumno@, carlos.padre@, etc.).
 * No se corre sobre una base con alumnos reales: si encuentra alumnos o
 * familias con emails que no son de la demo, se detiene.
 *
 * Con --continuar agrega los días de clase posteriores a la última toma,
 * sin tocar los anteriores ni los meses cerrados.
 *
 * La semilla es fija: dos corridas con las mismas opciones generan
 * exactamente los mismos datos (el resumen final muestra una "huella" para
 * comprobarlo). Todos los nombres, emails y DNI son ficticios.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Este script solo se ejecuta desde la consola.\n");
}

// ---------------------------------------------------------------------
// Calendario escolar (editar acá si cambian las fechas)
// ---------------------------------------------------------------------
// Provincia de Buenos Aires, ciclo lectivo 2026. Formato de feriados y
// jornadas: 'AAAA-MM-DD' => [motivo, confirmado]. Con confirmado = false
// la fecha figura como "a confirmar" en el resumen final.
$CALENDARIO = [
    'ciclo_lectivo' => 2026,
    'inicio_clases' => '2026-03-02',
    'fin_clases' => '2026-12-22',
    'receso_invierno' => ['2026-07-20', '2026-07-31'],
    'feriados' => [
        '2026-03-23' => ['Día no laborable con fines turísticos', true],
        '2026-03-24' => ['Día Nacional de la Memoria por la Verdad y la Justicia', true],
        '2026-04-02' => ['Día del Veterano y de los Caídos en la Guerra de Malvinas / Jueves Santo', true],
        '2026-04-03' => ['Viernes Santo', true],
        '2026-05-01' => ['Día del Trabajador', true],
        '2026-05-25' => ['Día de la Revolución de Mayo', true],
        '2026-06-15' => ['Paso a la Inmortalidad del General Güemes (trasladado del 17/6)', false],
        '2026-06-20' => ['Paso a la Inmortalidad del General Belgrano', true],
        '2026-07-09' => ['Día de la Independencia', true],
        '2026-07-10' => ['Día no laborable con fines turísticos', true],
        '2026-08-17' => ['Paso a la Inmortalidad del General San Martín', true],
        '2026-10-12' => ['Día del Respeto a la Diversidad Cultural', true],
        '2026-11-09' => ['Feriado nacional por la visita del Papa', true],
        '2026-11-11' => ['Feriado en la provincia de Buenos Aires por la visita del Papa', true],
        '2026-11-23' => ['Día de la Soberanía Nacional (trasladado del 20/11)', true],
        '2026-12-07' => ['Día no laborable con fines turísticos', true],
        '2026-12-08' => ['Inmaculada Concepción de María', true],
        '2026-12-25' => ['Navidad', true],
    ],
    // Las fechas exactas de las jornadas de la escuela no son públicas:
    // estas son de ejemplo.
    'jornadas_institucionales' => [
        '2026-05-15' => ['Jornada institucional (sin clases)', false],
        '2026-09-04' => ['Jornada institucional (sin clases)', false],
        '2026-10-16' => ['Jornada institucional (sin clases)', false],
    ],
];

const SEMILLA_DEMO = 'eest1-demo-2026';
const ALUMNOS_POR_CURSO = 11;

// Algunos archivos de configuración leen datos de la petición web.
$_SERVER['HTTP_HOST'] = $_SERVER['HTTP_HOST'] ?? 'localhost';
$_SERVER['SCRIPT_NAME'] = $_SERVER['SCRIPT_NAME'] ?? '/index.php';
date_default_timezone_set('America/Argentina/Buenos_Aires');
set_time_limit(0);
ini_set('memory_limit', '512M');

require_once __DIR__ . '/demo/GeneradorDemo.php';

$hoy = (new DateTimeImmutable('now', new DateTimeZone('America/Argentina/Buenos_Aires')))->format('Y-m-d');
[$opciones, $error] = GeneradorDemo::leerOpciones($argv, $hoy, SEMILLA_DEMO, ALUMNOS_POR_CURSO);
if ($error === 'ayuda') {
    echo "Uso: php scripts/generar_datos_demo.php [--hasta=AAAA-MM-DD] [--alumnos-por-curso=N] [--continuar]\n";
    exit(0);
}
if ($error !== null) {
    fwrite(STDERR, "Error: $error\n");
    exit(1);
}

echo "Generador de datos demo — ciclo lectivo {$CALENDARIO['ciclo_lectivo']}\n";
echo ($opciones['continuar'] ? 'Modo: continuar' : 'Modo: completo (borra y vuelve a generar la demo)')
    . " · hasta {$opciones['hasta']} · {$opciones['alumnos_por_curso']} alumnos por curso en promedio\n\n";

try {
    $generador = new GeneradorDemo(Database::getConnection(), $CALENDARIO, $opciones);
    $r = $generador->ejecutar();
} catch (Throwable $e) {
    fwrite(STDERR, "\nError: " . $e->getMessage() . "\n");
    exit(1);
}

$fmt = fn($n) => number_format((float) $n, is_float($n) && floor($n) != $n ? 2 : 0, ',', '.');
$lista = fn(array $a) => $a ? implode(', ', array_map(fn($k, $v) => "$k: $v", array_keys($a), $a)) : '-';

echo "\nResumen\n" . str_repeat('─', 60) . "\n";
echo "Días generados en esta corrida:  {$r['dias_generados']}\n";
echo "Alumnos (matriculados):          {$fmt($r['alumnos'])} en {$r['cursos_con_alumnos']} cursos\n";
echo "Tutores:                         {$fmt($r['tutores'])} ({$r['tutores_con_2_hijos']} con dos hijos)\n";
echo "Vinculaciones pendientes/rech.:  {$r['vinculaciones_pendientes']} / {$r['vinculaciones_rechazadas']}\n";
echo "Solicitudes pendientes:          {$r['solicitudes_pendientes']}\n";
echo "Días con clase:                  {$r['dias_con_clase']} ({$r['primer_dia']} a {$r['ultimo_dia']})\n";
echo "Registros (tomas):               {$fmt($r['registros'])}\n";
echo "Detalles:                        {$fmt($r['detalles'])}\n";
echo "Resúmenes diarios:               {$fmt($r['resumenes'])} ({$r['bloques_sin_toma']} bloques sin toma)\n";
echo "Faltas (total):                  {$fmt($r['faltas'])}\n";
echo "Días de ausencia / justificados: {$fmt($r['dias_de_ausencia'])} / {$fmt($r['dias_justificados'])}\n";
echo "Alumnos con 10, 20 y 28+ faltas: {$r['alumnos_10']}, {$r['alumnos_20']}, {$r['alumnos_28']} (máximo: {$r['max_faltas']})\n";
echo "Llegadas tarde / aus. c/pres.:   {$fmt($r['tardes'])} / {$fmt($r['ausente_con_presente'])}\n";
echo "Retiros anticipados:             {$fmt($r['retiros'])}\n";
echo "Justificaciones:                 {$lista($r['justificaciones'])}\n";
echo "  pendientes de meses cerrados:  {$r['justificaciones_mes_cerrado']}\n";
echo "Alertas / actas:                 {$fmt($r['alertas'])} / {$r['actas']}\n";
echo "Meses cerrados:                  " . ($r['cierres'] ? implode(', ', $r['cierres']) : '-') . "\n";
echo "Registros corregidos:            {$r['correcciones']}\n";
echo "Conversaciones / mensajes:       {$r['conversaciones']} / {$r['mensajes']}\n";
echo "Comunicados (vigentes hoy):      {$r['comunicados']} ({$r['comunicados_vigentes']})\n";
echo "Reemplazos:                      {$lista($r['reemplazos'])}\n";
echo "Emails fuera de los dominios:    {$r['emails_fuera_de_dominio']}\n";
echo "Tamaño estimado del SQL:         ~{$r['tamano_estimado_mb']} MB\n";
echo "Huella de los datos:             {$r['huella']}\n";
if ($r['a_confirmar']) {
    echo "Fechas a confirmar:              " . implode(', ', array_map(fn($f, $m) => "$f ($m)", array_keys($r['a_confirmar']), $r['a_confirmar'])) . "\n";
}
echo "Tiempo:                          {$r['segundos']} s\n";
