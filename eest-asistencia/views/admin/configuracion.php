<?php
require_role('admin');
require_once __DIR__ . '/../../models/ConfiguracionSistema.php';
require_once __DIR__ . '/../../models/LogActividad.php';
require_once __DIR__ . '/../../models/BackupRegistro.php';
require_once __DIR__ . '/../../controllers/AdminGestionTecnicaController.php';

$db = Database::getConnection();
$usuario_id = $_SESSION['usuario_id'];
$stmt = $db->prepare("SELECT * FROM usuarios WHERE id = ? LIMIT 1");
$stmt->execute([$usuario_id]);
$admin_user = $stmt->fetch(PDO::FETCH_ASSOC);

$data = AdminGestionTecnicaController::index();
$configuraciones = $data['configuraciones'];
$log_filters = $data['log_filters'];
$log_data = $data['log_data'];
$acciones_disponibles = $data['acciones_disponibles'];
$backups = $data['backups'];
$actividad_hoy = $data['actividad_hoy'];
$cierres = $data['cierres'];
$meses_cerrables = $data['meses_cerrables'];
$ciclo_actual = (int) $data['ciclo_actual'];

$conf_por_clave = [];
foreach ($configuraciones as $c) {
    $conf_por_clave[$c['clave']] = $c;
}

function formatBytes(?int $bytes): string {
    if ($bytes === null) return '-';
    if ($bytes >= 1073741824) return round($bytes / 1073741824, 2) . ' GB';
    if ($bytes >= 1048576) return round($bytes / 1048576, 2) . ' MB';
    if ($bytes >= 1024) return round($bytes / 1024, 2) . ' KB';
    return $bytes . ' B';
}

$estado_backup_colores = [
    'completado' => ['bg' => '#28A745', 'color' => 'white'],
    'en_proceso' => ['bg' => '#FFF3CD', 'color' => '#856404'],
    'fallido' => ['bg' => '#DC3545', 'color' => 'white']
];

// Ajustes en lenguaje simple (ConfiguracionSistema::AJUSTES): los internos u
// obsoletos no se muestran; los técnicos van en "Opciones avanzadas".
$orden = array_keys(ConfiguracionSistema::AJUSTES);
$visibles = array_values(array_filter($configuraciones, fn($c) => !ConfiguracionSistema::esInterno($c['clave'])));
usort($visibles, fn($a, $b) => (array_search($a['clave'], $orden, true) === false ? 999 : array_search($a['clave'], $orden, true))
                            <=> (array_search($b['clave'], $orden, true) === false ? 999 : array_search($b['clave'], $orden, true)));
$ajustes_principales = array_filter($visibles, fn($c) => !ConfiguracionSistema::esAvanzado($c['clave']));
$ajustes_avanzados = array_filter($visibles, fn($c) => ConfiguracionSistema::esAvanzado($c['clave']));
$ultimo_backup_fallido = null;
foreach ($backups as $b) {
    if ($b['estado'] === 'fallido') { $ultimo_backup_fallido = $b; break; }
}
$nombres_estado_backup = ['completado' => 'Lista', 'en_proceso' => 'En curso', 'fallido' => 'Falló'];
$nombres_tabla = ['usuarios' => 'Usuarios', 'registros_asistencia' => 'Asistencia', 'detalles_asistencia' => 'Asistencia',
    'justificaciones' => 'Justificaciones', 'cursos' => 'Cursos', 'materias' => 'Materias', 'asignaciones_materias' => 'Horarios',
    'notificaciones' => 'Comunicados', 'mensajes' => 'Mensajes', 'conversaciones' => 'Mensajes', 'configuracion_sistema' => 'Ajustes',
    'backups_registro' => 'Copias de seguridad', 'cierres_mensuales' => 'Cierre mensual', 'resumen_asistencia_diaria' => 'Asistencia',
    'alumno_cursos' => 'Inscripciones', 'vinculaciones' => 'Familias', 'solicitudes_acceso' => 'Solicitudes',
    'reemplazos_preceptores' => 'Reemplazos', 'retiros_anticipados' => 'Retiros', 'actas_inasistencia' => 'Actas'];
$nombre_accion = fn(string $a) => ucfirst(mb_strtolower(str_replace('_', ' ', $a)));

/** Un campo de ajuste (etiqueta, control y ayuda). */
function campoAjuste(array $conf): void {
    $clave = $conf['clave'];
    $ayuda = ConfiguracionSistema::AJUSTES[$clave]['ayuda'] ?? '';
    ?>
    <div class="ajuste">
        <label class="ajuste__etiqueta" for="conf_<?= e($clave) ?>"><?= e(ConfiguracionSistema::etiqueta($clave, $conf['descripcion'])) ?></label>
        <?php if ($conf['tipo'] === 'booleano'): ?>
            <label style="display: flex; align-items: center; gap: 8px; cursor: pointer;">
                <input type="checkbox" id="conf_<?= e($clave) ?>" name="conf_<?= e($clave) ?>" value="1" <?= $conf['valor'] == '1' ? 'checked' : '' ?>>
                <span style="color: #6C757D; font-size: 13px;">Activado</span>
            </label>
        <?php elseif ($conf['tipo'] === 'numero'): ?>
            <input type="number" step="any" id="conf_<?= e($clave) ?>" name="conf_<?= e($clave) ?>" value="<?= e($conf['valor']) ?>" class="filter-input" style="width: 100%;">
        <?php else: ?>
            <input type="text" id="conf_<?= e($clave) ?>" name="conf_<?= e($clave) ?>" value="<?= e($conf['valor']) ?>" class="filter-input" style="width: 100%;">
        <?php endif; ?>
        <?php if ($ayuda !== ''): ?><div class="ajuste__ayuda"><?= e($ayuda) ?></div><?php endif; ?>
    </div>
    <?php
}
?>

<style>
    .ajustes-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; padding: 16px 0; }
    .ajuste__etiqueta { display: block; margin-bottom: 6px; font-weight: 600; color: #071D3A; font-size: 14px; }
    .ajuste__ayuda { font-size: 12px; color: #6C757D; margin-top: 6px; line-height: 1.4; }
    .opciones-avanzadas { margin-top: 8px; border: 1px solid #E9ECEF; border-radius: 10px; padding: 0 16px; }
    .opciones-avanzadas > summary { cursor: pointer; padding: 14px 0; font-weight: 700; color: #071D3A; list-style: revert; }
    .opciones-avanzadas[open] > summary { border-bottom: 1px solid #E9ECEF; }
    .opciones-avanzadas__detalle { font-size: 12px; color: #6C757D; background: #F8F9FA; border-radius: 8px; padding: 10px 12px; margin: 0 0 16px; white-space: pre-wrap; word-break: break-word; }
    @media (max-width: 900px) { .ajustes-grid { grid-template-columns: 1fr; } .config-grid { grid-template-columns: 1fr !important; } }
</style>
<div class="dashboard-wrapper">
    <?php require __DIR__ . '/../layouts/sidebar.php'; ?>

    <main class="main-content">
        <header class="dashboard-header">
            <div class="dashboard-header-left">
                <h1>Excelencia Administrativa</h1>
            </div>
            <div class="dashboard-header-right">
                <div class="header-actions">
                    <a href="index.php?page=admin/comunicados" class="header-btn">
                        <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/>
                            <path d="M13.73 21a2 2 0 0 1-3.46 0"/>
                        </svg>
                        Comunicado Global
                    </a>
                    <a href="index.php?page=admin/configuracion" class="header-icon-btn">
                        <svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <circle cx="12" cy="12" r="3"/>
                            <path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"/>
                        </svg>
                    </a>
                </div>
                <a href="index.php?page=admin/perfil" class="header-user">
                    <div class="header-user-info">
                        <div class="name"><?= e($admin_user['nombre'] . ' ' . $admin_user['apellido']) ?></div>
                        <div class="role">Administrador del Sistema</div>
                    </div>
                    <div class="header-avatar">
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/>
                            <circle cx="12" cy="7" r="4"/>
                        </svg>
                    </div>
                </a>
            </div>
        </header>

        <div class="dashboard-body">
            <div class="page-header">
                <div class="page-title">
                    <h1>Gestión Técnica</h1>
                    <p>Ajustes de la escuela, registro de actividad, cierre mensual y copias de seguridad</p>
                </div>
            </div>

            <?php if (has_flash('success')): ?>
                <div class="alert alert-success" style="padding: 16px; border-radius: 8px; background: #d4edda; color: #155724; margin: 24px 0;">
                    <?= e(flash('success')) ?>
                </div>
            <?php endif; ?>
            <?php if (has_flash('errors')): ?>
                <div class="alert alert-danger" style="padding: 16px; border-radius: 8px; background: #f8d7da; color: #721c24; margin: 24px 0;">
                    <?php foreach (flash('errors') as $error): ?>
                        <div><?= e($error) ?></div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <div class="config-grid" style="margin-top: 24px; display: grid; grid-template-columns: 2fr 1fr; gap: 24px;">
                <!-- Parámetros del Sistema -->
                <div class="dashboard-card" style="border: 2px solid #DEE2E6;">
                    <div class="dashboard-card-header">
                        <h3>Ajustes de la escuela</h3>
                    </div>
                    <form method="POST" action="index.php">
                        <input type="hidden" name="action" value="admin_actualizar_configuracion">
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                        <div class="ajustes-grid">
                            <?php foreach ($ajustes_principales as $conf) campoAjuste($conf); ?>
                        </div>
                        <details class="opciones-avanzadas" id="opciones-avanzadas">
                            <summary>Opciones avanzadas</summary>
                            <p style="font-size: 13px; color: #6C757D; margin: 12px 0 0;">Ajustes técnicos. En general no hace falta tocarlos: cambialos solo si el soporte técnico lo indica.</p>
                            <div class="ajustes-grid">
                                <?php foreach ($ajustes_avanzados as $conf) campoAjuste($conf); ?>
                            </div>
                            <?php if ($ultimo_backup_fallido): ?>
                                <div style="font-weight: 600; color: #071D3A; font-size: 13px; margin-bottom: 6px;">Detalle técnico de la última copia de seguridad que falló (<?= e(date('d/m/Y H:i', strtotime($ultimo_backup_fallido['created_at']))) ?>)</div>
                                <div class="opciones-avanzadas__detalle"><?= e($ultimo_backup_fallido['notas'] ?: 'Sin detalle.') ?></div>
                            <?php endif; ?>
                        </details>
                        <div style="padding-top: 16px; border-top: 1px solid #E9ECEF; display: flex; justify-content: flex-end;">
                            <button type="submit" class="btn btn-primary">Guardar ajustes</button>
                        </div>
                    </form>
                </div>

                <!-- Resumen del sistema -->
                <div>
                    <div class="dashboard-card" style="border: 2px solid #DEE2E6; background: #071D3A;">
                        <h3 style="color: white; font-size: 18px; margin-bottom: 20px;">Estado del Sistema</h3>
                        <div style="display: grid; gap: 12px; font-size: 13px;">
                            <div style="display: flex; justify-content: space-between;">
                                <span style="color: rgba(255,255,255,0.7); font-weight: 600;">Versión:</span>
                                <span style="color: white; font-weight: 800;"><?= e(ConfiguracionSistema::getValor('version_sistema', '-')) ?></span>
                            </div>
                            <div style="display: flex; justify-content: space-between; align-items: center;">
                                <span style="color: rgba(255,255,255,0.7); font-weight: 600;">Estado:</span>
                                <span style="color: #28A745; font-weight: 800; text-transform: capitalize;"><?= e(ConfiguracionSistema::getValor('estado_sistema', '-')) ?></span>
                            </div>
                            <div style="display: flex; justify-content: space-between;">
                                <span style="color: rgba(255,255,255,0.7); font-weight: 600;">Año lectivo:</span>
                                <span style="color: white; font-weight: 800;"><?= e(ConfiguracionSistema::getValor('ciclo_lectivo_actual', '-')) ?></span>
                            </div>
                            <div style="display: flex; justify-content: space-between;">
                                <span style="color: rgba(255,255,255,0.7); font-weight: 600;">Modo mantenimiento:</span>
                                <span style="color: <?= ConfiguracionSistema::getValor('mantenimiento_modo', '0') == '1' ? '#FFC107' : 'white' ?>; font-weight: 800;">
                                    <?= ConfiguracionSistema::getValor('mantenimiento_modo', '0') == '1' ? 'Activado' : 'Desactivado' ?>
                                </span>
                            </div>
                        </div>
                    </div>

                    <div class="dashboard-card" style="margin-top: 24px; border: 2px solid #DEE2E6;">
                        <h3 style="font-size: 16px; font-weight: 700; color: #071D3A; margin-bottom: 16px;">Actividad</h3>
                        <div style="display: grid; gap: 12px; font-size: 13px;">
                            <div style="display: flex; justify-content: space-between;">
                                <span style="color: #6C757D; font-weight: 600;">Eventos registrados hoy:</span>
                                <span style="color: #071D3A; font-weight: 800;"><?= e($actividad_hoy) ?></span>
                            </div>
                            <div style="display: flex; justify-content: space-between;">
                                <span style="color: #6C757D; font-weight: 600;">Total en el registro:</span>
                                <span style="color: #071D3A; font-weight: 800;"><?= e($log_data['total']) ?></span>
                            </div>
                            <div style="display: flex; justify-content: space-between;">
                                <span style="color: #6C757D; font-weight: 600;">Copias de seguridad:</span>
                                <span style="color: #071D3A; font-weight: 800;"><?= e(count($backups)) ?></span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <?php if (ConfiguracionSistema::getValor('mantenimiento_modo', '0') == '1'): ?>
                <div class="alert alert-danger" style="padding: 16px; border-radius: 8px; background: #fff3cd; color: #856404; margin-top: 24px;">
                    ⚠ El modo mantenimiento está <strong>activado</strong>: todos los roles excepto Administrador están bloqueados en todo el sistema y ven una pantalla de mantenimiento. Tu sesión de administrador puede seguir trabajando con normalidad.
                </div>
            <?php endif; ?>

            <!-- Auditoría / Actividad Reciente -->
            <div class="dashboard-card" id="auditoria" style="margin-top: 24px; border: 2px solid #DEE2E6; padding: 0; scroll-margin-top: 24px;">
                <div class="table-header" style="padding: 20px 24px;">
                    <h3 style="margin: 0 0 16px 0; color: #071D3A;">Registro de actividad</h3>
                    <form method="GET" action="index.php" class="table-toolbar" style="flex-wrap: wrap; gap: 16px;">
                        <input type="hidden" name="page" value="admin/configuracion">
                        <div style="display: flex; align-items: center; gap: 12px;">
                            <label style="color: #6C757D; font-weight: 700; font-size: 13px; text-transform: uppercase;">Acción</label>
                            <select name="log_accion" class="filter-input" style="min-width: 160px;">
                                <option value="">Todas</option>
                                <?php foreach ($acciones_disponibles as $accion): ?>
                                    <option value="<?= e($accion) ?>" <?= $log_filters['accion'] === $accion ? 'selected' : '' ?>><?= e($nombre_accion($accion)) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div style="display: flex; align-items: center; gap: 12px;">
                            <label style="color: #6C757D; font-weight: 700; font-size: 13px; text-transform: uppercase;">Desde</label>
                            <input type="date" name="log_fecha_desde" class="filter-input" value="<?= e($log_filters['fecha_desde']) ?>">
                        </div>
                        <div style="display: flex; align-items: center; gap: 12px;">
                            <label style="color: #6C757D; font-weight: 700; font-size: 13px; text-transform: uppercase;">Hasta</label>
                            <input type="date" name="log_fecha_hasta" class="filter-input" value="<?= e($log_filters['fecha_hasta']) ?>">
                        </div>
                        <div style="display: flex; align-items: center; gap: 12px; flex: 1; min-width: 200px;">
                            <label style="color: #6C757D; font-weight: 700; font-size: 13px; text-transform: uppercase;">Buscar</label>
                            <input type="text" name="log_busqueda" class="filter-input" style="width: 100%;" placeholder="Qué se hizo o sobre qué" value="<?= e($log_filters['busqueda']) ?>">
                        </div>
                        <div style="display: flex; align-items: center; gap: 12px;">
                            <a href="index.php?page=admin/configuracion" class="btn-outline">Limpiar</a>
                            <button type="submit" class="btn btn-primary">Filtrar</button>
                        </div>
                    </form>
                </div>

                <div class="table-meta-bar" style="padding: 14px 24px; color: #6C757D; font-size: 14px; font-weight: 600;">
                    <?php
                        $ini = ($log_data['page_num'] - 1) * $log_data['per_page'] + 1;
                        $fin = min($log_data['page_num'] * $log_data['per_page'], $log_data['total']);
                    ?>
                    <?= $log_data['total'] > 0 ? "Mostrando {$ini}–{$fin} de {$log_data['total']} eventos" : 'Sin eventos registrados para los filtros seleccionados' ?>
                </div>

                <div class="data-table-scroll" style="overflow-x: auto;">
                    <table class="data-table" style="width: 100%;">
                        <thead>
                            <tr style="background: #E8F4FC;">
                                <th style="text-align: left; padding: 14px 24px; font-size: 12px; font-weight: 700; color: #6C757D; text-transform: uppercase;">Fecha y Hora</th>
                                <th style="text-align: left; padding: 14px 24px; font-size: 12px; font-weight: 700; color: #6C757D; text-transform: uppercase;">Usuario</th>
                                <th style="text-align: left; padding: 14px 24px; font-size: 12px; font-weight: 700; color: #6C757D; text-transform: uppercase;">Acción</th>
                                <th style="text-align: left; padding: 14px 24px; font-size: 12px; font-weight: 700; color: #6C757D; text-transform: uppercase;">Descripción</th>
                                <th style="text-align: left; padding: 14px 24px; font-size: 12px; font-weight: 700; color: #6C757D; text-transform: uppercase;">Sección</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($log_data['registros'])): ?>
                                <tr><td colspan="5" style="padding: 40px 24px; text-align: center; color: #6C757D;">No hay eventos de auditoría para los filtros seleccionados.</td></tr>
                            <?php else: foreach ($log_data['registros'] as $l): ?>
                                <tr>
                                    <td style="padding: 12px 24px; font-size: 13px; color: #071D3A; white-space: nowrap;"><?= e(date('d/m/Y H:i', strtotime($l['created_at']))) ?></td>
                                    <td style="padding: 12px 24px; font-size: 13px; color: #071D3A;"><?= $l['usuario_nombre'] ? e($l['usuario_apellido'] . ', ' . $l['usuario_nombre']) : '<span style="color:#ADB5BD;">Sistema</span>' ?></td>
                                    <td style="padding: 12px 24px;"><span style="background:#E8F4FC;color:#006397; padding: 3px 10px; border-radius: 10px; font-size: 11px; font-weight: 800; text-transform: uppercase;"><?= e($nombre_accion($l['accion'])) ?></span></td>
                                    <td style="padding: 12px 24px; font-size: 13px; color: #071D3A;"><?= e($l['descripcion'] ?? '-') ?></td>
                                    <td style="padding: 12px 24px; font-size: 13px; color: #6C757D;"><?= e($nombres_tabla[$l['tabla_afectada'] ?? ''] ?? ($l['tabla_afectada'] ? ucfirst(str_replace('_', ' ', $l['tabla_afectada'])) : '-')) ?></td>
                                </tr>
                            <?php endforeach; endif; ?>
                        </tbody>
                    </table>
                </div>

                <?php if ($log_data['total_pages'] > 1): ?>
                    <div class="pagination-bar" style="display: flex; justify-content: center; gap: 8px; padding: 20px 24px; border-top: 1px solid #E9ECEF; flex-wrap: wrap;">
                        <?php for ($i = 1; $i <= $log_data['total_pages']; $i++):
                            $qs = $_GET; $qs['log_page'] = $i; $qs['page'] = 'admin/configuracion';
                        ?>
                            <?php if ($i == $log_data['page_num']): ?>
                                <span class="pagination-btn active" style="width: auto; min-width: 36px; padding: 6px 12px; border: 1px solid #071D3A; border-radius: 8px; background: #071D3A; color: white;"><?= e($i) ?></span>
                            <?php else: ?>
                                <a href="index.php?<?= http_build_query($qs) ?>#auditoria" class="pagination-btn" style="width: auto; min-width: 36px; padding: 6px 12px; border: 1px solid #DEE2E6; border-radius: 8px; color: #071D3A; text-decoration: none; display: inline-flex; align-items: center; justify-content: center;"><?= e($i) ?></a>
                            <?php endif; ?>
                        <?php endfor; ?>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Cierre mensual -->
            <div class="dashboard-card" id="cierre-mensual" style="margin-top: 24px; border: 2px solid #DEE2E6; padding: 0; scroll-margin-top: 24px;">
                <div class="table-header" style="padding: 20px 24px;">
                    <h3 style="margin: 0 0 6px 0; color: #071D3A;">Cierre mensual de asistencias</h3>
                    <div style="font-size: 13px; color: #6C757D; margin-bottom: 16px;">
                        Mientras un mes está abierto, los preceptores pueden corregir sus asistencias (solo del mes actual y del anterior).
                        Al cerrarlo, los preceptores ya no pueden cambiarlas: las corrige la Dirección desde su panel (Correcciones) y queda registrado.
                    </div>
                    <form method="POST" action="index.php" style="display: flex; gap: 12px; flex-wrap: wrap; align-items: flex-end;"
                          onsubmit="return confirm('¿Cerrar ' + this.periodo.options[this.periodo.selectedIndex].text + '? Los preceptores ya no podrán editar ese mes.');">
                        <input type="hidden" name="action" value="admin_cerrar_mes">
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                        <div>
                            <label style="display: block; margin-bottom: 6px; font-weight: 600; color: #071D3A; font-size: 13px;">Mes</label>
                            <select name="periodo" class="filter-input" required>
                                <?php if (empty($meses_cerrables)): ?>
                                    <option value="">No hay meses para cerrar</option>
                                <?php else: foreach ($meses_cerrables as $mc): ?>
                                    <option value="<?= e($mc['anio'] . '-' . $mc['mes']) ?>"><?= e($mc['label']) ?></option>
                                <?php endforeach; endif; ?>
                            </select>
                        </div>
                        <div style="flex: 1; min-width: 220px;">
                            <label style="display: block; margin-bottom: 6px; font-weight: 600; color: #071D3A; font-size: 13px;">Observaciones (opcional)</label>
                            <input type="text" name="observaciones" maxlength="1000" class="filter-input" style="width: 100%;" placeholder="Ej: cierre de noviembre revisado con preceptores">
                        </div>
                        <label style="display: flex; align-items: center; gap: 8px; font-size: 13px; color: #071D3A; padding-bottom: 10px;">
                            <input type="checkbox" name="confirmar" value="1" required> Confirmo el cierre
                        </label>
                        <button type="submit" class="btn btn-primary" <?= empty($meses_cerrables) ? 'disabled' : '' ?>>Cerrar mes</button>
                    </form>
                </div>
                <div class="data-table-scroll" style="overflow-x: auto;">
                    <table class="data-table" style="width: 100%;">
                        <thead>
                            <tr style="background: #E8F4FC;">
                                <th style="text-align: left; padding: 14px 24px; font-size: 12px; font-weight: 700; color: #6C757D; text-transform: uppercase;">Mes</th>
                                <th style="text-align: left; padding: 14px 24px; font-size: 12px; font-weight: 700; color: #6C757D; text-transform: uppercase;">Registros</th>
                                <th style="text-align: left; padding: 14px 24px; font-size: 12px; font-weight: 700; color: #6C757D; text-transform: uppercase;">Cerrado por</th>
                                <th style="text-align: left; padding: 14px 24px; font-size: 12px; font-weight: 700; color: #6C757D; text-transform: uppercase;">Fecha</th>
                                <th style="text-align: left; padding: 14px 24px; font-size: 12px; font-weight: 700; color: #6C757D; text-transform: uppercase;">Observaciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($cierres)): ?>
                                <tr><td colspan="5" style="padding: 32px 24px; text-align: center; color: #6C757D;">Todavía no se cerró ningún mes.</td></tr>
                            <?php else: foreach ($cierres as $c): ?>
                                <tr>
                                    <td style="padding: 12px 24px; font-size: 13px; color: #071D3A; font-weight: 700;"><?= e(CierreMensual::nombreMes((int) $c['mes']) . ' ' . $c['anio']) ?></td>
                                    <td style="padding: 12px 24px; font-size: 13px; color: #071D3A;"><?= e((string) $c['registros']) ?></td>
                                    <td style="padding: 12px 24px; font-size: 13px; color: #071D3A;"><?= $c['cerrador_nombre'] ? e($c['cerrador_apellido'] . ', ' . $c['cerrador_nombre']) : '-' ?></td>
                                    <td style="padding: 12px 24px; font-size: 13px; color: #6C757D; white-space: nowrap;"><?= e(date('d/m/Y H:i', strtotime($c['fecha_cierre']))) ?></td>
                                    <td style="padding: 12px 24px; font-size: 13px; color: #6C757D;"><?= e($c['observaciones'] ?? '') ?></td>
                                </tr>
                            <?php endforeach; endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Recálculo de resúmenes -->
            <div class="dashboard-card" id="recalculo" style="margin-top: 24px; border: 2px solid #DEE2E6; padding: 20px 24px; scroll-margin-top: 24px;">
                <h3 style="margin: 0 0 6px 0; color: #071D3A;">Recalcular resúmenes de asistencia</h3>
                <div style="font-size: 13px; color: #6C757D; margin-bottom: 16px;">
                    Vuelve a calcular las faltas de cada día con el horario actual de los cursos.
                    Usalo si se corrigió el horario de un curso o si el soporte técnico lo indica después de una actualización.
                    No manda avisos a las familias. Puede tardar unos minutos.
                </div>
                <form method="POST" action="index.php" style="display: flex; gap: 12px; flex-wrap: wrap; align-items: flex-end;"
                      onsubmit="return confirm('¿Recalcular los resúmenes del ' + this.desde.value + ' al ' + this.hasta.value + '? Puede tardar unos minutos.');">
                    <input type="hidden" name="action" value="admin_recalcular_resumenes">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <div>
                        <label style="display: block; margin-bottom: 6px; font-weight: 600; color: #071D3A; font-size: 13px;">Desde</label>
                        <input type="date" name="desde" required class="filter-input" value="<?= e($ciclo_actual . '-01-01') ?>">
                    </div>
                    <div>
                        <label style="display: block; margin-bottom: 6px; font-weight: 600; color: #071D3A; font-size: 13px;">Hasta</label>
                        <input type="date" name="hasta" required class="filter-input" value="<?= e($ciclo_actual . '-12-31') ?>">
                    </div>
                    <label style="display: flex; align-items: center; gap: 8px; font-size: 13px; color: #071D3A; padding-bottom: 10px;">
                        <input type="checkbox" name="confirmar" value="1" required> Confirmo el recálculo
                    </label>
                    <button type="submit" class="btn btn-primary">Recalcular</button>
                </form>
            </div>

            <!-- Backups -->
            <div class="dashboard-card" style="margin-top: 24px; border: 2px solid #DEE2E6; padding: 0;">
                <div class="table-header" style="padding: 20px 24px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
                    <div>
                        <h3 style="margin: 0; color: #071D3A;">Copias de seguridad</h3>
                        <div style="font-size: 13px; color: #6C757D; margin-top: 4px;">Guarda una copia completa de todos los datos. Descargala y guardala fuera del servidor.</div>
                    </div>
                    <form method="POST" action="index.php" onsubmit="return confirm('¿Hacer una copia de seguridad completa ahora?');">
                        <input type="hidden" name="action" value="admin_ejecutar_backup">
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                        <button type="submit" class="btn-outline">
                            Hacer una copia ahora
                        </button>
                    </form>
                </div>
                <div class="data-table-scroll" style="overflow-x: auto;">
                    <table class="data-table" style="width: 100%;">
                        <thead>
                            <tr style="background: #E8F4FC;">
                                <th style="text-align: left; padding: 14px 24px; font-size: 12px; font-weight: 700; color: #6C757D; text-transform: uppercase;">Archivo</th>
                                <th style="text-align: left; padding: 14px 24px; font-size: 12px; font-weight: 700; color: #6C757D; text-transform: uppercase;">Tipo</th>
                                <th style="text-align: left; padding: 14px 24px; font-size: 12px; font-weight: 700; color: #6C757D; text-transform: uppercase;">Tamaño</th>
                                <th style="text-align: left; padding: 14px 24px; font-size: 12px; font-weight: 700; color: #6C757D; text-transform: uppercase;">Estado</th>
                                <th style="text-align: left; padding: 14px 24px; font-size: 12px; font-weight: 700; color: #6C757D; text-transform: uppercase;">Creado por</th>
                                <th style="text-align: left; padding: 14px 24px; font-size: 12px; font-weight: 700; color: #6C757D; text-transform: uppercase;">Fecha</th>
                                <th style="text-align: left; padding: 14px 24px; font-size: 12px; font-weight: 700; color: #6C757D; text-transform: uppercase;"></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($backups)): ?>
                                <tr><td colspan="7" style="padding: 40px 24px; text-align: center; color: #6C757D;">Todavía no se hizo ninguna copia de seguridad.</td></tr>
                            <?php else: foreach ($backups as $b): ?>
                                <?php $ecol = $estado_backup_colores[$b['estado']] ?? $estado_backup_colores['completado']; ?>
                                <tr>
                                    <td style="padding: 12px 24px; font-size: 13px; color: #071D3A; font-weight: 600;"><?= e($b['archivo']) ?></td>
                                    <td style="padding: 12px 24px; font-size: 13px; color: #071D3A; text-transform: capitalize;"><?= e($b['tipo']) ?></td>
                                    <td style="padding: 12px 24px; font-size: 13px; color: #071D3A;"><?= e(formatBytes($b['tamano'] !== null ? (int) $b['tamano'] : null)) ?></td>
                                    <td style="padding: 12px 24px;"><span style="background: <?= $ecol['bg'] ?>; color: <?= $ecol['color'] ?>; padding: 3px 10px; border-radius: 10px; font-size: 11px; font-weight: 800; text-transform: uppercase;"><?= e($nombres_estado_backup[$b['estado']] ?? $b['estado']) ?></span></td>
                                    <td style="padding: 12px 24px; font-size: 13px; color: #071D3A;"><?= $b['creador_nombre'] ? e($b['creador_apellido'] . ', ' . $b['creador_nombre']) : '-' ?></td>
                                    <td style="padding: 12px 24px; font-size: 13px; color: #6C757D; white-space: nowrap;"><?= e(date('d/m/Y H:i', strtotime($b['created_at']))) ?></td>
                                    <td style="padding: 12px 24px; font-size: 13px; white-space: nowrap;">
                                        <?php if ($b['estado'] === 'completado'): ?>
                                            <a href="index.php?page=admin/configuracion/descargar_backup&id=<?= e($b['id']) ?>" style="color: #006397; font-weight: 700; text-decoration: none;">Descargar</a>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </main>
</div>
