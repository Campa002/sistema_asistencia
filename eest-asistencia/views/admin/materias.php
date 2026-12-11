<?php
require_role('admin');
require_once __DIR__ . '/../../models/Materia.php';
require_once __DIR__ . '/../../controllers/AdminMateriasController.php';

$db = Database::getConnection();
$usuario_id = $_SESSION['usuario_id'];
$stmt = $db->prepare("SELECT * FROM usuarios WHERE id = ? LIMIT 1");
$stmt->execute([$usuario_id]);
$admin_user = $stmt->fetch(PDO::FETCH_ASSOC);

$data = AdminMateriasController::index();
$materias = $data['materias'];
$especialidades = $data['especialidades'];
$stats = $data['stats'];
$filters = $data['filters'];
?>
<div class="dashboard-wrapper">
    <?php require __DIR__ . '/../layouts/sidebar.php'; ?>

    <main class="main-content">
        <?php require __DIR__ . '/../layouts/header.php'; ?>

        <div class="dashboard-body">
            <!-- Page Header -->
            <div class="page-header">
                <div class="page-title">
                    <h1>Gestión de Materias</h1>
                    <p>Materias disponibles para armar los horarios de cada curso y determinar la toma de asistencia.</p>
                </div>
                <button class="btn btn-primary" onclick="openModal('createModal')">
                    <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M12 5v14M5 12h14"/>
                    </svg>
                    Agregar Materia
                </button>
            </div>

            <!-- Flash Messages -->
            <?php if (has_flash('success')): ?>
                <div class="alert alert-success">
                    <?= e(flash('success')) ?>
                </div>
            <?php endif; ?>

            <?php if (has_flash('errors')): ?>
                <div class="alert alert-danger">
                    <?php foreach (flash('errors') as $error): ?>
                        <div><?= e($error) ?></div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <!-- Stats Grid -->
            <div class="stats-grid" style="grid-template-columns: repeat(3, 1fr);">
                <div class="stat-card">
                    <div class="stat-header">
                        <span style="color: #071D3A; font-weight: 800; font-size: 13px; text-transform: uppercase;">Total Materias</span>
                    </div>
                    <div class="stat-value" style="color: #071D3A; font-size: 36px; font-weight: 800;"><?= e($stats['total']) ?></div>
                </div>
                <div class="stat-card">
                    <div class="stat-header">
                        <span style="color: #071D3A; font-weight: 800; font-size: 13px; text-transform: uppercase;">Activas</span>
                    </div>
                    <div class="stat-value" style="color: #28A745; font-size: 36px; font-weight: 800;"><?= e($stats['activas']) ?></div>
                </div>
                <div class="stat-card">
                    <div class="stat-header">
                        <span style="color: #071D3A; font-weight: 800; font-size: 13px; text-transform: uppercase;">Inactivas</span>
                    </div>
                    <div class="stat-value" style="color: #DC3545; font-size: 36px; font-weight: 800;"><?= e($stats['inactivas']) ?></div>
                </div>
            </div>

            <!-- Filters & Table -->
            <div class="data-table-container" style="margin-top: 32px;">
                <form method="GET" action="index.php" style="display: contents;">
                    <input type="hidden" name="page" value="admin/materias">
                    <div class="table-header">
                        <div class="table-toolbar" style="flex-wrap: wrap; gap: 16px;">
                            <select name="especialidad_id" class="filter-input" style="min-width: 200px;" onchange="this.form.submit()">
                                <option value="">Especialidad: Todas</option>
                                <?php foreach ($especialidades as $esp): ?>
                                    <option value="<?= e($esp['id']) ?>" <?= (string) $filters['especialidad_id'] === (string) $esp['id'] ? 'selected' : '' ?>><?= e($esp['nombre']) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <select name="activo" class="filter-input" style="min-width: 160px;" onchange="this.form.submit()">
                                <option value="">Estado: Todos</option>
                                <option value="1" <?= $filters['activo'] === '1' ? 'selected' : '' ?>>Activas</option>
                                <option value="0" <?= $filters['activo'] === '0' ? 'selected' : '' ?>>Inactivas</option>
                            </select>
                            <input type="text" name="busqueda" class="filter-input" placeholder="Buscar por nombre o abreviatura" value="<?= e($filters['busqueda']) ?>" style="min-width: 220px;">
                            <button type="submit" class="btn btn-primary">Filtrar</button>
                            <a href="index.php?page=admin/materias" class="btn-outline" style="margin-left: auto;">
                                <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                    <polyline points="14.5 10 4 4 4 20 14.5 14"/>
                                    <path d="M3.5 4L17 14H20a2 2 0 0 1 2 2v4a2 2 0 0 1-2 2h-1"/>
                                </svg>
                                Limpiar Filtros
                            </a>
                        </div>
                    </div>
                </form>
                <div class="data-table-scroll scroll-x">
                    <table class="data-table">
                        <thead>
                            <tr class="fondo-celeste">
                                <th class="th-tabla">Nombre de la Materia</th>
                                <th class="th-tabla">Abreviatura</th>
                                <th class="th-tabla">Especialidad</th>
                                <th class="th-tabla">Año</th>
                                <th class="th-tabla">Estado</th>
                                <th class="th-tabla al-derecha">Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($materias)): ?>
                                <tr><td class="estado-vacio" colspan="6">No hay materias para los filtros seleccionados.</td></tr>
                            <?php else: foreach ($materias as $materia): ?>
                                <tr>
                                    <td style="padding: 16px 24px; font-size: 16px; font-weight: 700; color: #071D3A;"><?= e($materia['nombre']) ?></td>
                                    <td style="padding: 16px 24px; font-size: 14px; color: #6C757D;"><?= e($materia['abreviatura'] ?? '—') ?></td>
                                    <td style="padding: 16px 24px; font-size: 14px; color: #6C757D;"><?= e(AdminMateriasController::textoEspecialidad($materia)) ?></td>
                                    <td style="padding: 16px 24px; font-size: 14px; color: #071D3A;"><?= $materia['anio_correspondiente'] ? e($materia['anio_correspondiente']) . '°' : '—' ?></td>
                                    <td class="celda">
                                        <span class="status-badge <?= $materia['activo'] == 1 ? 'active' : 'inactive' ?>">
                                            <?= $materia['activo'] == 1 ? 'Activa' : 'Inactiva' ?>
                                        </span>
                                    </td>
                                    <td style="padding: 16px 24px; text-align: right;">
                                        <div style="display: flex; justify-content: flex-end; gap: 10px; align-items: center;">
                                            <button class="btn-icon btn-icon-primary" onclick="openEditModal(<?= htmlspecialchars(json_encode($materia), ENT_QUOTES, 'UTF-8') ?>)" title="Editar">
                                                <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                    <path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/>
                                                    <path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/>
                                                </svg>
                                            </button>
                                            <form method="POST" action="index.php" style="display: inline;">
                                                <input type="hidden" name="action" value="admin_toggle_estado_materia">
                                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                                <input type="hidden" name="id" value="<?= e($materia['id']) ?>">
                                                <label class="toggle-switch" style="display: inline-flex; cursor: pointer;">
                                                    <input type="checkbox" onchange="this.form.submit()" <?= $materia['activo'] == 1 ? 'checked' : '' ?>>
                                                    <span class="toggle-slider"></span>
                                                </label>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; endif; ?>
                        </tbody>
                    </table>
                </div>
                <div style="display: flex; justify-content: space-between; align-items: center; padding: 16px 24px; border-top: 1px solid #E9ECEF;">
                    <div style="color: #6C757D; font-size: 14px; font-weight: 600;">Mostrando <?= e(count($materias)) ?> materia(s)</div>
                </div>
            </div>
        </div>
    </main>

    <!-- Create Modal -->
    <div id="createModal" class="modal">
        <div class="modal-content" style="max-width: 500px;">
            <div class="modal-header">
                <h2 class="titulo-oscuro">Agregar Materia</h2>
                <button class="modal-close-btn" onclick="closeModal('createModal')">&times;</button>
            </div>
            <form method="POST" action="index.php">
                <input type="hidden" name="action" value="admin_create_materia">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <div class="mb-16">
                    <label class="form-label">Nombre</label>
                    <input type="text" name="nombre" required class="filter-input form-control">
                </div>
                <div class="form-grid-2">
                    <div>
                        <label class="form-label">Abreviatura</label>
                        <input type="text" name="abreviatura" class="filter-input form-control">
                    </div>
                    <div>
                        <label class="form-label">Año correspondiente</label>
                        <select name="anio_correspondiente" id="create_anio_correspondiente" class="filter-input form-control" onchange="filtrarEspecialidadesMateria('create')">
                            <option value="">Sin especificar</option>
                            <?php for ($a = 1; $a <= 7; $a++): ?>
                                <option value="<?= e($a) ?>"><?= e($a) ?>°</option>
                            <?php endfor; ?>
                        </select>
                    </div>
                </div>
                <div class="mb-24">
                    <label class="form-label">Especialidad</label>
                    <select name="especialidad_id" id="create_especialidad_id" class="filter-input form-control">
                        <option value="">General (todas las especialidades)</option>
                        <?php foreach ($especialidades as $esp): ?>
                            <option value="<?= e($esp['id']) ?>" data-basico="<?= Curso::esCicloBasico($esp) ? '1' : '0' ?>"><?= e($esp['nombre']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="acciones-derecha">
                    <button type="button" class="btn-outline" onclick="closeModal('createModal')">Cancelar</button>
                    <button type="submit" class="btn btn-primary">Guardar</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Edit Modal -->
    <div id="editModal" class="modal">
        <div class="modal-content" style="max-width: 500px;">
            <div class="modal-header">
                <h2 class="titulo-oscuro">Editar Materia</h2>
                <button class="modal-close-btn" onclick="closeModal('editModal')">&times;</button>
            </div>
            <form id="editForm" method="POST" action="index.php">
                <input type="hidden" name="action" value="admin_update_materia">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="id" id="edit_id">
                <div class="mb-16">
                    <label class="form-label">Nombre</label>
                    <input type="text" name="nombre" id="edit_nombre" required class="filter-input form-control">
                </div>
                <div class="form-grid-2">
                    <div>
                        <label class="form-label">Abreviatura</label>
                        <input type="text" name="abreviatura" id="edit_abreviatura" class="filter-input form-control">
                    </div>
                    <div>
                        <label class="form-label">Año correspondiente</label>
                        <select name="anio_correspondiente" id="edit_anio_correspondiente" class="filter-input form-control" onchange="filtrarEspecialidadesMateria('edit')">
                            <option value="">Sin especificar</option>
                            <?php for ($a = 1; $a <= 7; $a++): ?>
                                <option value="<?= e($a) ?>"><?= e($a) ?>°</option>
                            <?php endfor; ?>
                        </select>
                    </div>
                </div>
                <div class="mb-24">
                    <label class="form-label">Especialidad</label>
                    <select name="especialidad_id" id="edit_especialidad_id" class="filter-input form-control">
                        <option value="">General (todas las especialidades)</option>
                        <?php foreach ($especialidades as $esp): ?>
                            <option value="<?= e($esp['id']) ?>" data-basico="<?= Curso::esCicloBasico($esp) ? '1' : '0' ?>"><?= e($esp['nombre']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="acciones-derecha">
                    <button type="button" class="btn-outline" onclick="closeModal('editModal')">Cancelar</button>
                    <button type="submit" class="btn btn-primary">Guardar Cambios</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function openModal(modalId) {
    document.getElementById(modalId).style.display = 'flex';
}

function closeModal(modalId) {
    document.getElementById(modalId).style.display = 'none';
}

function openEditModal(materia) {
    document.getElementById('edit_id').value = materia.id;
    document.getElementById('edit_nombre').value = materia.nombre;
    document.getElementById('edit_abreviatura').value = materia.abreviatura || '';
    document.getElementById('edit_anio_correspondiente').value = materia.anio_correspondiente || '';
    document.getElementById('edit_especialidad_id').value = materia.especialidad_id || '';
    filtrarEspecialidadesMateria('edit');
    openModal('editModal');
}

// De 1° a 3° año solo Ciclo Básico (se elige solo). De 4° a 7°: Electrónica,
// Programación o "Ambas especialidades" (sin especialidad), nunca Ciclo Básico.
function filtrarEspecialidadesMateria(pref) {
    const anio = parseInt(document.getElementById(pref + '_anio_correspondiente').value, 10) || 0;
    const select = document.getElementById(pref + '_especialidad_id');
    const opciones = Array.from(select.options);
    opciones.forEach(function (op) {
        let permitida = true;
        if (anio >= 1 && anio <= 3) permitida = op.value !== '' && op.dataset.basico === '1';
        else if (anio >= 4) permitida = op.value === '' || op.dataset.basico !== '1';
        op.disabled = !permitida;
        op.hidden = !permitida;
    });
    const ninguna = opciones.find(function (op) { return op.value === ''; });
    if (ninguna) {
        const nombres = opciones.filter(function (op) { return op.value && op.dataset.basico !== '1'; }).map(function (op) { return op.text; });
        ninguna.text = anio >= 4 ? 'Ambas especialidades (' + nombres.join(' y ') + ')' : 'General (todas las especialidades)';
    }
    const elegida = select.options[select.selectedIndex];
    if (elegida && elegida.disabled) select.value = '';
    const validas = opciones.filter(function (op) { return !op.disabled; });
    if (anio >= 1 && anio <= 3 && validas.length === 1) select.value = validas[0].value;
    if (select.options[select.selectedIndex] && select.options[select.selectedIndex].disabled) select.value = validas.length ? validas[0].value : '';
}
</script>
