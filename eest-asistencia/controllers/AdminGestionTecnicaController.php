<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../models/ConfiguracionSistema.php';
require_once __DIR__ . '/../models/LogActividad.php';
require_once __DIR__ . '/../models/BackupRegistro.php';
require_once __DIR__ . '/../models/CierreMensual.php';
require_once __DIR__ . '/../models/RangoFechas.php';
require_once __DIR__ . '/../models/Asistencia.php';
require_once __DIR__ . '/../models/Matricula.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';

class AdminGestionTecnicaController {
    public static function index() {
        require_role('admin');

        $configuraciones = ConfiguracionSistema::getAll();

        $log_filters = [
            'accion' => input('log_accion', ''),
            'usuario_id' => input('log_usuario_id', ''),
            'fecha_desde' => input('log_fecha_desde', ''),
            'fecha_hasta' => input('log_fecha_hasta', ''),
            'busqueda' => input('log_busqueda', '')
        ];
        $log_page = max(1, intval(input('log_page', 1)));
        $log_data = LogActividad::getAll($log_filters, $log_page, 15);
        $acciones_disponibles = LogActividad::getAcciones();

        $backups = BackupRegistro::getAll();

        return [
            'configuraciones' => $configuraciones,
            'log_filters' => $log_filters,
            'log_data' => $log_data,
            'acciones_disponibles' => $acciones_disponibles,
            'backups' => $backups,
            'actividad_hoy' => LogActividad::countHoy(),
            'cierres' => CierreMensual::listar(),
            'meses_cerrables' => self::mesesCerrables(),
            'ciclo_actual' => Matricula::cicloLectivoActual(),
        ];
    }

    public static function actualizarConfiguracion() {
        require_role('admin');
        if (!is_post()) {
            redirect('index.php?page=admin/configuracion');
            return;
        }
        if (!verify_csrf_token(input('csrf_token', ''))) {
            flash('errors', ['Token de seguridad inválido. Recargue la página e intente nuevamente.']);
            redirect('index.php?page=admin/configuracion');
            return;
        }

        $configuraciones = ConfiguracionSistema::getAll();
        $errors = [];
        $actualizados = 0;

        foreach ($configuraciones as $conf) {
            $clave = $conf['clave'];
            $tipo = $conf['tipo'];
            if (ConfiguracionSistema::esInterno($clave)) {
                continue; // uso interno u obsoleto: no se edita a mano
            }

            if ($tipo === 'booleano') {
                // Un checkbox no marcado no viaja en el POST: su ausencia significa "0".
                $valor = isset($_POST["conf_$clave"]) ? '1' : '0';
            } else {
                if (!array_key_exists("conf_$clave", $_POST)) {
                    continue; // este campo no se envió en este submit
                }
                $valor = trim((string) input("conf_$clave", ''));

                if ($tipo === 'numero' && $valor !== '' && !is_numeric($valor)) {
                    $errors[] = '"' . ConfiguracionSistema::etiqueta($clave, $conf['descripcion'] ?? null) . '" tiene que ser un número.';
                    continue;
                }
            }

            if ($valor !== (string) $conf['valor']) {
                ConfiguracionSistema::actualizarValor($clave, $valor);
                LogActividad::registrar(
                    $_SESSION['usuario_id'],
                    'MODIFICAR_CONFIGURACION',
                    "Modificó el parámetro \"$clave\"" . (!empty($conf['descripcion']) ? " ({$conf['descripcion']})" : ''),
                    'configuracion_sistema',
                    isset($conf['id']) ? (int) $conf['id'] : null,
                    ['clave' => $clave, 'valor' => $conf['valor']],
                    ['clave' => $clave, 'valor' => $valor]
                );
                $actualizados++;
            }
        }

        if (!empty($errors)) {
            flash('errors', $errors);
        } elseif ($actualizados > 0) {
            flash('success', "Configuración actualizada ($actualizados parámetro" . ($actualizados > 1 ? 's' : '') . ")");
        } else {
            flash('success', 'No hubo cambios para guardar');
        }

        redirect('index.php?page=admin/configuracion');
    }

    /**
     * Ejecuta un backup real de la base de datos con mysqldump. Solo admin
     * (require_role ya lo garantiza) y solo vía POST + CSRF.
     *
     * Diseño de seguridad:
     * - El nombre del archivo lo genera el servidor (timestamp), nunca viene
     *   del usuario.
     * - Las credenciales salen únicamente de config/database.php (constantes
     *   ya existentes), nunca de $_GET/$_POST.
     * - El comando se arma como ARRAY para proc_open (no como string), por lo
     *   que no hay intérprete de shell de por medio: no hay forma de inyectar
     *   comandos aunque alguna de estas piezas cambiara en el futuro.
     * - El password (si existiera) se pasa por variable de entorno MYSQL_PWD,
     *   no como argumento de línea de comandos, para no exponerlo en un
     *   listado de procesos del sistema operativo.
     */
    /**
     * Meses que el Admin puede cerrar: los 12 meses anteriores al actual y
     * el actual, que todavía no tengan cierre (más reciente primero).
     */
    private static function mesesCerrables(): array {
        $hoy = new DateTimeImmutable('first day of this month', new DateTimeZone('America/Argentina/Buenos_Aires'));
        $meses = [];
        for ($i = 0; $i <= 12; $i++) {
            $m = $hoy->modify("-$i months");
            $anio = (int) $m->format('Y');
            $mes = (int) $m->format('n');
            if (!CierreMensual::estaCerrado($anio, $mes)) {
                $meses[] = ['anio' => $anio, 'mes' => $mes, 'label' => CierreMensual::nombreMes($mes) . " $anio"];
            }
        }
        return $meses;
    }

    /**
     * Cierre mensual manual (decisión 3.2). Pide confirmación en la vista.
     * Después del cierre el Preceptor ya no puede editar ese mes; el Admin sí.
     */
    public static function cerrarMes() {
        require_role('admin');
        if (!is_post()) {
            redirect('index.php?page=admin/configuracion');
            return;
        }
        if (!verify_csrf_token(input('csrf_token', ''))) {
            flash('errors', ['Token de seguridad inválido. Recargue la página e intente nuevamente.']);
            redirect('index.php?page=admin/configuracion');
            return;
        }

        $periodo = (string) input('periodo', '');
        if (!preg_match('/^(\d{4})-(\d{1,2})$/', $periodo, $m)) {
            flash('errors', ['Elegí el mes a cerrar.']);
            redirect('index.php?page=admin/configuracion#cierre-mensual');
            return;
        }
        if (input('confirmar', '') !== '1') {
            flash('errors', ['Marcá la confirmación para cerrar el mes.']);
            redirect('index.php?page=admin/configuracion#cierre-mensual');
            return;
        }
        $anio = (int) $m[1];
        $mes = (int) $m[2];
        $observaciones = mb_substr(trim((string) input('observaciones', '')), 0, 1000);
        $adminId = (int) $_SESSION['usuario_id'];

        $res = CierreMensual::cerrar($anio, $mes, $observaciones, $adminId);
        if (!$res['ok']) {
            flash('errors', [$res['error']]);
            redirect('index.php?page=admin/configuracion#cierre-mensual');
            return;
        }

        $nombre = CierreMensual::nombreMes($mes) . " $anio";
        LogActividad::registrar($adminId, 'CERRAR_MES', "Cerró el mes $nombre ({$res['cerrados']} registros pasaron a cerrada, {$res['total']} asociados al cierre)",
            'cierres_mensuales', $res['id'], null, ['anio' => $anio, 'mes' => $mes, 'observaciones' => $observaciones]);
        flash('success', "Mes $nombre cerrado. {$res['cerrados']} registro(s) pasaron a 'cerrada'. Los preceptores ya no pueden editarlo.");
        redirect('index.php?page=admin/configuracion#cierre-mensual');
    }

    /**
     * Recalcula resumen_asistencia_diaria en un rango de fechas (después de
     * aplicar updates.sql o de corregir el horario). Con confirmación y
     * registro en la auditoría. Para el ciclo completo en servidores lentos
     * conviene scripts/recalcular_resumenes.php.
     */
    public static function recalcularResumenes() {
        require_role('admin');
        if (!is_post()) {
            redirect('index.php?page=admin/configuracion');
            return;
        }
        if (!verify_csrf_token(input('csrf_token', ''))) {
            flash('errors', ['Token de seguridad inválido. Recargue la página e intente nuevamente.']);
            redirect('index.php?page=admin/configuracion#recalculo');
            return;
        }
        if (input('confirmar', '') !== '1') {
            flash('errors', ['Marcá la confirmación para recalcular.']);
            redirect('index.php?page=admin/configuracion#recalculo');
            return;
        }

        $desde = trim((string) input('desde', ''));
        $hasta = trim((string) input('hasta', ''));
        [$valido, $error] = RangoFechas::validar($desde, $hasta, 400);
        if (!$valido) {
            flash('errors', [$error]);
            redirect('index.php?page=admin/configuracion#recalculo');
            return;
        }

        @set_time_limit(600);
        ignore_user_abort(true);
        $adminId = (int) $_SESSION['usuario_id'];
        $inicio = microtime(true);
        $res = Asistencia::recalcularRango($desde, $hasta);
        $segundos = round(microtime(true) - $inicio, 1);

        LogActividad::registrar($adminId, 'RECALCULAR_RESUMENES',
            "Recalculó los resúmenes diarios del $desde al $hasta: {$res['pares']} días de curso, {$res['errores']} errores ({$segundos} s)",
            'resumen_asistencia_diaria', null, null, ['desde' => $desde, 'hasta' => $hasta] + $res);

        if ($res['errores'] > 0) {
            flash('errors', ["Se recalcularon {$res['pares']} días de curso con {$res['errores']} errores Avisá al soporte técnico."]);
        } else {
            flash('success', "Resúmenes recalculados: {$res['pares']} días de curso del $desde al $hasta ({$segundos} s).");
        }
        redirect('index.php?page=admin/configuracion#recalculo');
    }

    public static function ejecutarBackup() {
        require_role('admin');
        if (!is_post()) {
            redirect('index.php?page=admin/configuracion');
            return;
        }
        if (!verify_csrf_token(input('csrf_token', ''))) {
            flash('errors', ['Token de seguridad inválido. Recargue la página e intente nuevamente.']);
            redirect('index.php?page=admin/configuracion');
            return;
        }

        $resultado = self::generarBackupReal();

        if ($resultado['exito']) {
            LogActividad::registrar(
                $_SESSION['usuario_id'],
                'EJECUTAR_BACKUP',
                "Hizo una copia de seguridad: {$resultado['archivo']} (" . self::formatearTamano($resultado['tamano']) . ")",
                'backups_registro',
                $resultado['registro_id'],
                null,
                ['archivo' => $resultado['archivo'], 'tamano' => $resultado['tamano'], 'estado' => 'completado']
            );
            flash('success', "Copia de seguridad lista: {$resultado['archivo']} (" . self::formatearTamano($resultado['tamano']) . "). Podés descargarla desde la lista.");
        } else {
            LogActividad::registrar(
                $_SESSION['usuario_id'],
                'EJECUTAR_BACKUP',
                "Intentó hacer una copia de seguridad y no se pudo (detalle en Opciones avanzadas)",
                'backups_registro',
                $resultado['registro_id'] ?? null,
                null,
                ['estado' => 'fallido']
            );
            flash('errors', [$resultado['mensaje'] ?? self::MSJ_BACKUP['fallo']]);
        }

        redirect('index.php?page=admin/configuracion');
    }

    /**
     * Descarga un backup ya generado, validando que:
     * - el usuario es admin,
     * - el id corresponde a un registro real en backups_registro con
     *   estado 'completado' (no se acepta ninguna ruta/nombre arbitrario
     *   del usuario, solo un id numérico que se resuelve contra la BD),
     * - el archivo resuelto sigue estando físicamente dentro de backups/
     *   (defensa en profundidad contra path traversal).
     */
    public static function descargarBackup() {
        require_role('admin');

        $id = intval(input('id', 0));
        $registro = $id ? BackupRegistro::getById($id) : null;
        if (!$registro || $registro['estado'] !== 'completado') {
            http_response_code(404);
            echo 'Backup no encontrado.';
            return;
        }

        $backupsDir = realpath(__DIR__ . '/../backups');
        $rutaArchivo = $backupsDir !== false
            ? realpath($backupsDir . DIRECTORY_SEPARATOR . $registro['archivo'])
            : false;

        if ($backupsDir === false || $rutaArchivo === false || strpos($rutaArchivo, $backupsDir) !== 0 || !is_file($rutaArchivo)) {
            http_response_code(404);
            echo 'El archivo de backup ya no está disponible en el servidor.';
            return;
        }

        LogActividad::registrar(
            $_SESSION['usuario_id'],
            'DESCARGAR_BACKUP',
            "Descargó el backup \"{$registro['archivo']}\"",
            'backups_registro',
            $id,
            null,
            null
        );

        header('Content-Type: application/sql');
        header('Content-Disposition: attachment; filename="' . basename($rutaArchivo) . '"');
        header('Content-Length: ' . filesize($rutaArchivo));
        header('X-Content-Type-Options: nosniff');
        readfile($rutaArchivo);
    }

    /**
     * Mensajes para el Admin cuando falla la copia de seguridad: sin rutas
     * ni nombres de programas. El detalle técnico queda en backups_registro
     * (notas) y se ve en Gestión Técnica → Opciones avanzadas.
     */
    private const MSJ_BACKUP = [
        'carpeta' => 'No se pudo guardar la copia de seguridad en el servidor. Avisá al soporte técnico.',
        'programa' => 'No se pudo hacer la copia de seguridad: el servidor no tiene disponible el programa de copias. Avisá al soporte técnico (el detalle está en Opciones avanzadas).',
        'servidor' => 'No se pudo hacer la copia de seguridad: el servidor no permite hacerla desde el sistema. Avisá al soporte técnico (el detalle está en Opciones avanzadas).',
        'fallo' => 'No se pudo hacer la copia de seguridad. Avisá al soporte técnico (el detalle está en Opciones avanzadas).',
    ];

    private static function generarBackupReal(): array {
        $usuarioId = $_SESSION['usuario_id'] ?? null;
        $backupsDir = __DIR__ . '/../backups';

        if (!is_dir($backupsDir)) {
            if (!@mkdir($backupsDir, 0755, true) && !is_dir($backupsDir)) {
                $idFallido = BackupRegistro::create('(sin generar)', null, 'manual', $usuarioId, 'fallido', 'No se pudo crear la carpeta backups/');
                return ['exito' => false, 'error' => 'No se pudo crear la carpeta backups/ en el servidor.', 'mensaje' => self::MSJ_BACKUP['carpeta'], 'registro_id' => $idFallido];
            }
        }

        $mysqldumpPath = self::localizarMysqldump();
        if ($mysqldumpPath === null) {
            $idFallido = BackupRegistro::create('(sin generar)', null, 'manual', $usuarioId, 'fallido', 'mysqldump no encontrado en el servidor');
            return ['exito' => false, 'error' => 'No se encontró mysqldump en este servidor. Instalar el cliente de MySQL/MariaDB (en Linux: paquete mariadb-client o mysql-client) o cargar su ruta completa en "Programa de copias de seguridad" (Opciones avanzadas).', 'mensaje' => self::MSJ_BACKUP['programa'], 'registro_id' => $idFallido];
        }

        $nombreArchivo = 'backup_' . date('Y-m-d_His') . '.sql';
        $rutaCompleta = $backupsDir . DIRECTORY_SEPARATOR . $nombreArchivo;

        $comando = [
            $mysqldumpPath,
            '--host=' . DB_HOST,
            '--port=' . DB_PORT,
            '--user=' . DB_USER,
            '--single-transaction',
            '--routines',
            '--triggers',
            DB_NAME
        ];

        $env = getenv();
        if (DB_PASS !== '') {
            $env['MYSQL_PWD'] = DB_PASS;
        }

        $descriptorspec = [
            0 => ['pipe', 'r'],
            1 => ['file', $rutaCompleta, 'w'],
            2 => ['pipe', 'w']
        ];

        if (!function_exists('proc_open')) {
            $idFallido = BackupRegistro::create($nombreArchivo, null, 'manual', $usuarioId, 'fallido', 'proc_open deshabilitado en PHP');
            return ['exito' => false, 'error' => 'El servidor tiene deshabilitada la función proc_open de PHP (disable_functions): no se puede ejecutar mysqldump desde la aplicación. Hacer el backup desde la consola del servidor.', 'mensaje' => self::MSJ_BACKUP['servidor'], 'registro_id' => $idFallido];
        }

        $process = @proc_open($comando, $descriptorspec, $pipes, $backupsDir, $env ?: null);
        if (!is_resource($process)) {
            $idFallido = BackupRegistro::create($nombreArchivo, null, 'manual', $usuarioId, 'fallido', 'No se pudo iniciar el proceso mysqldump');
            return ['exito' => false, 'error' => 'No se pudo iniciar el proceso mysqldump.', 'mensaje' => self::MSJ_BACKUP['fallo'], 'registro_id' => $idFallido];
        }

        fclose($pipes[0]);
        $stderrOutput = stream_get_contents($pipes[2]);
        fclose($pipes[2]);
        $exitCode = proc_close($process);

        $tamano = file_exists($rutaCompleta) ? filesize($rutaCompleta) : 0;

        if ($exitCode !== 0 || $tamano <= 0) {
            // No dejar un archivo parcial/corrupto en el listado de backups.
            if (file_exists($rutaCompleta)) {
                @unlink($rutaCompleta);
            }
            $errorMsg = trim($stderrOutput) !== '' ? trim($stderrOutput) : "mysqldump finalizó con código de salida $exitCode";
            $idFallido = BackupRegistro::create($nombreArchivo, null, 'manual', $usuarioId, 'fallido', mb_substr($errorMsg, 0, 500));
            return ['exito' => false, 'error' => $errorMsg, 'mensaje' => self::MSJ_BACKUP['fallo'], 'registro_id' => $idFallido];
        }

        $idExito = BackupRegistro::create($nombreArchivo, $tamano, 'manual', $usuarioId, 'completado', null);
        return ['exito' => true, 'archivo' => $nombreArchivo, 'tamano' => $tamano, 'registro_id' => $idExito];
    }

    /** Ubica mysqldump o mariadb-dump (H19); ver models/Mysqldump.php. */
    private static function localizarMysqldump(): ?string {
        require_once __DIR__ . '/../models/Mysqldump.php';
        return Mysqldump::localizar();
    }

    private static function formatearTamano(int $bytes): string {
        if ($bytes < 1024) {
            return $bytes . ' B';
        }
        if ($bytes < 1024 * 1024) {
            return round($bytes / 1024, 1) . ' KB';
        }
        return round($bytes / (1024 * 1024), 2) . ' MB';
    }
}
