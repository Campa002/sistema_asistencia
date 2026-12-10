<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../models/ConfiguracionSistema.php';
require_once __DIR__ . '/../models/LogActividad.php';
require_once __DIR__ . '/../models/CierreMensual.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';

/**
 * Admin → Configuración: ajustes de la escuela, registro de actividad y
 * cierre mensual. (El recálculo de resúmenes queda solo por consola:
 * scripts/recalcular_resumenes.php.)
 */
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

        return [
            'configuraciones' => $configuraciones,
            'log_filters' => $log_filters,
            'log_data' => $log_data,
            'acciones_disponibles' => $acciones_disponibles,
            'actividad_hoy' => LogActividad::countHoy(),
            'cierres' => CierreMensual::listar(),
            'meses_cerrables' => self::mesesCerrables(),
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
}
