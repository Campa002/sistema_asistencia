<?php
require_role('admin');
require_once __DIR__ . '/../../models/Curso.php';
require_once __DIR__ . '/../../controllers/AdminCursosController.php';

$db = Database::getConnection();
$usuario_id = $_SESSION['usuario_id'];
$stmt = $db->prepare("SELECT * FROM usuarios WHERE id = ? LIMIT 1");
$stmt->execute([$usuario_id]);
$admin_user = $stmt->fetch(PDO::FETCH_ASSOC);

// Get data
$data = AdminCursosController::index();
$cursos = $data['cursos'];
$especialidades = $data['especialidades'];
$stats = $data['stats'];
$filters = $data['filters'];
$cursoSeleccionado = $data['cursoSeleccionado'];
$alumnosCurso = $data['alumnosCurso'];
?>
<div class="dashboard-wrapper">
    <?php require __DIR__ . '/../layouts/sidebar.php'; ?>
    
    <main class="main-content">
        <?php require __DIR__ . '/../layouts/header.php'; ?>
        
        <div class="dashboard-body">
            <!-- Page Header -->
            <div class="page-header">
                <div class="page-title">
                    <h1>Gestión de Cursos</h1>
                    <p>Configura divisiones académicas, turnos y especialidades institucionales.</p>
                </div>
                <button class="btn btn-primary" onclick="openModal('createModal')">
                    <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M12 5v14M5 12h14"/>
                    </svg>
                    Agregar Curso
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
                        <span style="color: #071D3A; font-weight: 800; font-size: 13px; text-transform: uppercase;">Total Cursos</span>
                    </div>
                    <div class="stat-value" style="color: #071D3A; font-size: 36px; font-weight: 800;"><?= e($stats['total']) ?></div>
                </div>

                <div class="stat-card">
                    <div class="stat-header">
                        <span style="color: #071D3A; font-weight: 800; font-size: 13px; text-transform: uppercase;">Activos</span>
                    </div>
                    <div class="stat-value" style="color: #28A745; font-size: 36px; font-weight: 800;"><?= e($stats['activos']) ?></div>
                </div>

                <div class="stat-card">
                    <div class="stat-header">
                        <span style="color: #071D3A; font-weight: 800; font-size: 13px; text-transform: uppercase;">Inactivos</span>
                    </div>
                    <div class="stat-value" style="color: #DC3545; font-size: 36px; font-weight: 800;"><?= e($stats['inactivos']) ?></div>
                </div>
            </div>

            <!-- Filters & Table -->
            <div class="data-table-container" style="margin-top: 32px;">
                <form method="GET" action="index.php" style="display: contents;">
                    <input type="hidden" name="page" value="admin/cursos">
                    <div class="table-header">
                        <div class="table-toolbar" style="flex-wrap: wrap; gap: 20px;">
                            <div style="display: flex; align-items: center; gap: 12px; background: #F1F5F9; padding: 8px 12px; border-radius: 8px;">
                                <?php 
                                $allBg = empty($filters['anio']) ? 'white' : 'transparent';
                                $allColor = empty($filters['anio']) ? '#071D3A' : '#6C757D';
                                ?>
                                <button type="submit" name="anio" value="" style="background: <?php echo $allBg; ?>; color: <?php echo $allColor; ?>; border: none; border-radius: 6px; padding: 8px 16px; font-weight: 700; cursor: pointer;">Todos</button>
                                <?php for($a=1; $a<=7; $a++): 
                                    $bg = ($filters['anio'] == $a) ? 'white' : 'transparent';
                                    $color = ($filters['anio'] == $a) ? '#071D3A' : '#6C757D';
                                ?>
                                    <button type="submit" name="anio" value="<?= e($a) ?>" style="background: <?php echo $bg; ?>; color: <?php echo $color; ?>; border: none; border-radius: 6px; padding: 8px 16px; font-weight: 700; cursor: pointer;"><?= e($a) ?>°</button>
                                <?php endfor; ?>
                            </div>
                        </div>
                    </div>
                    <div class="table-header" style="border-top: none; display: flex; align-items: center; gap: 16px;">
                        <input type="text" class="filter-input" placeholder="Buscar por aula, curso o especialidad..." name="busqueda" value="<?= e($filters['busqueda']) ?>" style="min-width: 240px;">
                        <select class="filter-input" name="turno" style="min-width: 160px;">
                            <option value="">Turno: Todos</option>
                            <option value="mañana" <?= $filters['turno'] === 'mañana' ? 'selected' : '' ?>>Mañana</option>
                            <option value="tarde" <?= $filters['turno'] === 'tarde' ? 'selected' : '' ?>>Tarde</option>
                            <option value="vespertino" <?= $filters['turno'] === 'vespertino' ? 'selected' : '' ?>>Vespertino</option>
                        </select>
                        <select class="filter-input" name="especialidad_id" style="min-width: 180px;">
                            <option value="">Especialidad: Todas</option>
                            <?php foreach ($especialidades as $esp): ?>
                                <option value="<?= e($esp['id']) ?>" <?= $filters['especialidad_id'] == $esp['id'] ? 'selected' : '' ?>><?= e($esp['nombre']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <select class="filter-input" name="estado" style="min-width: 160px;">
                            <option value="">Estado: Todos</option>
                            <option value="activo" <?= $filters['estado'] === 'activo' ? 'selected' : '' ?>>Activo</option>
                            <option value="inactivo" <?= $filters['estado'] === 'inactivo' ? 'selected' : '' ?>>Inactivo</option>
                            <option value="archivado" <?= $filters['estado'] === 'archivado' ? 'selected' : '' ?>>Archivado</option>
                        </select>
                        <a href="index.php?page=admin/cursos" class="btn-outline" style="margin-left: auto;">
                            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <polyline points="14.5 10 4 4 4 20 14.5 14"/>
                                <path d="M3.5 4L17 14H20a2 2 0 0 1 2 2v4a2 2 0 0 1-2 2h-1"/>
                            </svg>
                            Limpiar Filtros
                        </a>
                    </div>
                </form>

                <table class="data-table">
                    <thead>
                        <tr class="fondo-celeste">
                            <th class="th-tabla">Curso</th>
                            <th class="th-tabla">Especialidad</th>
                            <th class="th-tabla">Turno</th>
                            <th class="th-tabla">Aula</th>
                            <th class="th-tabla">Estado</th>
                            <th class="th-tabla al-derecha">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($cursos)): ?>
                            <tr>
                                <td class="estado-vacio" colspan="6">
                                    No hay cursos para mostrar.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($cursos as $curso): ?>
                                <tr>
                                    <td class="celda">
                                        <div style="font-size: 18px; font-weight: 800; color: #071D3A;"><?= e($curso['anio']) ?>° <?= e($curso['division']) ?></div>
                                        <div style="font-size: 13px; color: #6C757D;">Ciclo lectivo: <?= e($curso['ciclo_lectivo']) ?></div>
                                    </td>
                                    <td class="celda">
                                        <span class="badge-esp"><?= e($curso['especialidad_nombre']) ?></span>
                                    </td>
                                    <td style="padding: 16px 24px; font-size: 14px; color: #071D3A; font-weight: 600;"><?= e(ucfirst($curso['turno'])) ?></td>
                                    <td style="padding: 16px 24px; font-size: 14px; color: #071D3A;"><?= e($curso['aula'] ?? '—') ?></td>
                                    <td class="celda">
                                        <span class="status-badge <?= $curso['estado'] === 'activo' ? 'active' : 'inactive' ?>">
                                            <?= e(ucfirst($curso['estado'])) ?>
                                        </span>
                                    </td>
                                    <td style="padding: 16px 24px; text-align: right;">
                                        <div style="display: flex; justify-content: flex-end; gap: 8px; align-items: center;">
                                            <a href="index.php?page=admin/cursos&curso_id=<?= e($curso['id']) ?>" class="btn-icon" style="color: #6C757D;" title="Ver alumnos">
                                                <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                    <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/>
                                                    <circle cx="9" cy="7" r="4"/>
                                                    <path d="M23 21v-2a4 4 0 0 0-3-3.87"/>
                                                    <path d="M16 3.13a4 4 0 0 1 0 7.75"/>
                                                </svg>
                                            </a>
                                            <button class="btn-icon" style="color: #6C757D;" onclick="openViewModal(<?= htmlspecialchars(json_encode($curso), ENT_QUOTES, 'UTF-8') ?>)" title="Ver detalles">
                                                <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                    <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/>
                                                    <circle cx="12" cy="12" r="3"/>
                                                </svg>
                                            </button>
                                            <button class="btn-icon" style="color: #3498DB;" onclick="openEditModal(<?= htmlspecialchars(json_encode($curso), ENT_QUOTES, 'UTF-8') ?>)" title="Editar">
                                                <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                    <path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/>
                                                    <path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/>
                                                </svg>
                                            </button>
                                            <form method="POST" action="index.php" style="display: inline;">
                                                <input type="hidden" name="action" value="admin_toggle_estado_curso">
                                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                                <input type="hidden" name="id" value="<?= e($curso['id']) ?>">
                                                <label class="toggle-switch" style="display: inline-flex; cursor: pointer;">
                                                    <input type="checkbox" onchange="this.form.submit()" <?= $curso['estado'] === 'activo' ? 'checked' : '' ?>>
                                                    <span class="toggle-slider"></span>
                                                </label>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
                <div style="display: flex; justify-content: space-between; align-items: center; padding: 16px 24px; border-top: 1px solid #E9ECEF;">
                    <div style="color: #6C757D; font-size: 14px; font-weight: 600;">Mostrando <?= e(count($cursos)) ?> curso(s)</div>
                </div>
            </div>
        </div>
    </main>

    <!-- Create Modal -->
    <div id="createModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="titulo-oscuro">Agregar Curso</h2>
                <button class="modal-close-btn" onclick="closeModal('createModal')">&times;</button>
            </div>
            <form method="POST" action="index.php">
                <input type="hidden" name="action" value="admin_create_curso">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <div class="form-grid-2">
                    <div>
                        <label class="form-label">Año</label>
                        <select name="anio" id="create_anio" required class="filter-input form-control" onchange="filtrarEspecialidades('create')">
                            <option value="">Seleccionar año</option>
                            <?php for($a=1; $a<=7; $a++): ?>
                                <option value="<?= e($a) ?>"><?= e($a) ?>°</option>
                            <?php endfor; ?>
                        </select>
                    </div>
                    <div>
                        <label class="form-label">División</label>
                        <select name="division" required class="filter-input form-control">
                            <option value="">Seleccionar división</option>
                            <?php for($d=1; $d<=5; $d++): ?>
                                <option value="<?= e($d) ?>"><?= e($d) ?></option>
                            <?php endfor; ?>
                        </select>
                    </div>
                </div>
                <div class="form-grid-2">
                    <div>
                        <label class="form-label">Turno</label>
                        <select name="turno" required class="filter-input form-control">
                            <option value="">Seleccionar turno</option>
                            <option value="mañana">Mañana</option>
                            <option value="tarde">Tarde</option>
                            <option value="vespertino">Vespertino</option>
                        </select>
                    </div>
                    <div>
                        <label class="form-label">Especialidad</label>
                        <select name="especialidad_id" id="create_especialidad_id" required class="filter-input form-control">
                            <option value="">Seleccionar especialidad</option>
                            <?php foreach ($especialidades as $esp): ?>
                                <option value="<?= e($esp['id']) ?>" data-basico="<?= AdminCursosController::esCicloBasico($esp) ? '1' : '0' ?>"><?= e($esp['nombre']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="form-grid-2">
                    <div>
                        <label class="form-label">Aula</label>
                        <input type="text" name="aula" class="filter-input form-control">
                    </div>
                    <div>
                        <label class="form-label">Ciclo Lectivo</label>
                        <input type="number" name="ciclo_lectivo" required class="filter-input" style="width: 100%; caret-color: transparent;" value="<?= (int) Matricula::cicloLectivoActual() ?>" min="2000" max="<?= (int) Matricula::cicloLectivoActual() ?>" onchange="limitarCiclo(this)" onkeydown="return teclaCiclo(event)" onpaste="return false" ondrop="return false" inputmode="none">
                    </div>
                </div>
                <div style="display: grid; grid-template-columns: 1fr; gap: 16px; margin-bottom: 24px;">
                    <div>
                        <label class="form-label">Estado</label>
                        <select name="estado" class="filter-input form-control">
                            <option value="activo">Activo</option>
                            <option value="inactivo">Inactivo</option>
                            <option value="archivado">Archivado</option>
                        </select>
                    </div>
                </div>
                <div class="acciones-derecha">
                    <button type="button" class="btn-outline" onclick="closeModal('createModal')">Cancelar</button>
                    <button type="submit" class="btn btn-primary">Crear Curso</button>
                </div>
            </form>
        </div>
    </div>

    <!-- View Modal -->
    <div id="viewModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="titulo-oscuro">Detalle del Curso</h2>
                <button class="modal-close-btn" onclick="closeModal('viewModal')">&times;</button>
            </div>
            <div id="viewModalContent"></div>
            <div class="modal-actions">
                <button type="button" class="btn-outline" onclick="closeModal('viewModal')">Cerrar</button>
            </div>
        </div>
    </div>

    <!-- Edit Modal -->
    <div id="editModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="titulo-oscuro">Editar Curso</h2>
                <button class="modal-close-btn" onclick="closeModal('editModal')">&times;</button>
            </div>
            <form id="editForm" method="POST" action="index.php">
                <input type="hidden" name="action" value="admin_update_curso">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="id" id="edit_id">
                <div class="form-grid-2">
                    <div>
                        <label class="form-label">Año</label>
                        <select name="anio" id="edit_anio" required class="filter-input form-control" onchange="filtrarEspecialidades('edit')">
                            <option value="">Seleccionar año</option>
                            <?php for($a=1; $a<=7; $a++): ?>
                                <option value="<?= e($a) ?>"><?= e($a) ?>°</option>
                            <?php endfor; ?>
                        </select>
                    </div>
                    <div>
                        <label class="form-label">División</label>
                        <select name="division" id="edit_division" required class="filter-input form-control">
                            <option value="">Seleccionar división</option>
                            <?php for($d=1; $d<=5; $d++): ?>
                                <option value="<?= e($d) ?>"><?= e($d) ?></option>
                            <?php endfor; ?>
                        </select>
                    </div>
                </div>
                <div class="form-grid-2">
                    <div>
                        <label class="form-label">Turno</label>
                        <select name="turno" id="edit_turno" required class="filter-input form-control">
                            <option value="">Seleccionar turno</option>
                            <option value="mañana">Mañana</option>
                            <option value="tarde">Tarde</option>
                            <option value="vespertino">Vespertino</option>
                        </select>
                    </div>
                    <div>
                        <label class="form-label">Especialidad</label>
                        <select name="especialidad_id" id="edit_especialidad_id" required class="filter-input form-control">
                            <option value="">Seleccionar especialidad</option>
                            <?php foreach ($especialidades as $esp): ?>
                                <option value="<?= e($esp['id']) ?>" data-basico="<?= AdminCursosController::esCicloBasico($esp) ? '1' : '0' ?>"><?= e($esp['nombre']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="form-grid-2">
                    <div>
                        <label class="form-label">Aula</label>
                        <input type="text" name="aula" id="edit_aula" class="filter-input form-control">
                    </div>
                    <div>
                        <label class="form-label">Ciclo Lectivo</label>
                        <input type="number" name="ciclo_lectivo" id="edit_ciclo_lectivo" required class="filter-input form-control" min="2000" max="<?= (int) Matricula::cicloLectivoActual() ?>" onchange="limitarCiclo(this)" onkeydown="return teclaCiclo(event)" onpaste="return false" ondrop="return false" inputmode="none" style="caret-color: transparent;">
                    </div>
                </div>
                <div style="display: grid; grid-template-columns: 1fr; gap: 16px; margin-bottom: 24px;">
                    <div>
                        <label class="form-label">Estado</label>
                        <select name="estado" id="edit_estado" class="filter-input form-control">
                            <option value="activo">Activo</option>
                            <option value="inactivo">Inactivo</option>
                            <option value="archivado">Archivado</option>
                        </select>
                    </div>
                </div>
                <div class="acciones-derecha">
                    <button type="button" class="btn-outline" onclick="closeModal('editModal')">Cancelar</button>
                    <button type="submit" class="btn btn-primary">Guardar Cambios</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Alumnos Modal -->
    <div id="alumnosModal" class="modal">
        <div class="modal-content modal-large">
            <div class="modal-header">
                <h2 class="titulo-oscuro">Alumnos del Curso</h2>
                <a href="index.php?page=admin/cursos" style="background: transparent; border: none; cursor: pointer; font-size: 24px; color: #6C757D; text-decoration: none;">&times;</a>
            </div>
            <?php if ($cursoSeleccionado): ?>
                <p style="margin-bottom: 24px; color: #6C757D;">Curso: <?= e($cursoSeleccionado['anio']) ?>° <?= e($cursoSeleccionado['division']) ?> - <?= e($cursoSeleccionado['especialidad_nombre']) ?></p>
                <?php if (empty($alumnosCurso)): ?>
                    <p style="color: #6C757D; text-align: center; padding: 40px 0;">No hay alumnos asignados a este curso.</p>
                <?php else: ?>
                    <table class="data-table">
                        <thead>
                            <tr class="fondo-celeste">
                                <th style="text-align: left; padding: 12px 16px; font-size: 13px; font-weight: 700; color: #6C757D;">DNI</th>
                                <th style="text-align: left; padding: 12px 16px; font-size: 13px; font-weight: 700; color: #6C757D;">Apellido</th>
                                <th style="text-align: left; padding: 12px 16px; font-size: 13px; font-weight: 700; color: #6C757D;">Nombre</th>
                                <th style="text-align: left; padding: 12px 16px; font-size: 13px; font-weight: 700; color: #6C757D;">Estado</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($alumnosCurso as $alumno): ?>
                                <tr>
                                    <td style="padding: 12px 16px; font-size: 14px; color: #071D3A;"><?= e($alumno['dni'] ?? '—') ?></td>
                                    <td style="padding: 12px 16px; font-size: 14px; color: #071D3A; font-weight: 600;"><?= e($alumno['apellido'] ?? '—') ?></td>
                                    <td style="padding: 12px 16px; font-size: 14px; color: #071D3A;"><?= e($alumno['nombre'] ?? '—') ?></td>
                                    <td style="padding: 12px 16px;">
                                        <span class="status-badge <?= $alumno['matricula_estado'] === 'activo' ? 'active' : 'inactive' ?>">
                                            <?= e(ucfirst($alumno['matricula_estado'])) ?>
                                        </span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            <?php endif; ?>
            <div class="modal-actions">
                <a href="index.php?page=admin/cursos" class="btn-outline">Cerrar</a>
            </div>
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

function openViewModal(curso) {
    const content = document.getElementById('viewModalContent');
    content.innerHTML = `
        <div style="display: flex; flex-direction: column; gap: 12px;">
            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px;">
                <div>
                    <strong class="texto-oscuro">Curso:</strong>
                    <div>${esc(curso.anio)}° ${esc(curso.division)}</div>
                </div>
                <div>
                    <strong class="texto-oscuro">Especialidad:</strong>
                    <div>${esc(curso.especialidad_nombre)}</div>
                </div>
                <div>
                    <strong class="texto-oscuro">Turno:</strong>
                    <div>${esc(curso.turno.charAt(0).toUpperCase() + curso.turno.slice(1))}</div>
                </div>
                <div>
                    <strong class="texto-oscuro">Aula:</strong>
                    <div>${esc(curso.aula || '—')}</div>
                </div>
                <div>
                    <strong class="texto-oscuro">Ciclo Lectivo:</strong>
                    <div>${esc(curso.ciclo_lectivo)}</div>
                </div>
                <div>
                    <strong class="texto-oscuro">Estado:</strong>
                    <div>${getStatusBadgeHTML(curso.estado)}</div>
                </div>
            </div>
        </div>
    `;
    openModal('viewModal');
}

function openEditModal(curso) {
    document.getElementById('edit_id').value = curso.id;
    document.getElementById('edit_anio').value = curso.anio;
    document.getElementById('edit_division').value = curso.division;
    document.getElementById('edit_turno').value = curso.turno;
    document.getElementById('edit_especialidad_id').value = curso.especialidad_id;
    document.getElementById('edit_aula').value = curso.aula || '';
    document.getElementById('edit_ciclo_lectivo').value = curso.ciclo_lectivo;
    document.getElementById('edit_estado').value = curso.estado;
    filtrarEspecialidades('edit');
    openModal('editModal');
}

// El ciclo lectivo no se escribe: solo se sube o baja con las flechitas
// (las del campo o las del teclado). Tab sigue funcionando para moverse.
function teclaCiclo(ev) {
    return ['ArrowUp', 'ArrowDown', 'Tab'].indexOf(ev.key) !== -1;
}

// El ciclo lectivo no puede pasar del ciclo en curso: se corrige al máximo.
function limitarCiclo(campo) {
    const max = parseInt(campo.max, 10);
    if (max && parseInt(campo.value, 10) > max) campo.value = max;
}

// De 1° a 3° año solo Ciclo Básico; de 4° a 7°, nunca Ciclo Básico.
function filtrarEspecialidades(pref) {
    const anio = parseInt(document.getElementById(pref + '_anio').value, 10) || 0;
    const select = document.getElementById(pref + '_especialidad_id');
    Array.from(select.options).forEach(function (op) {
        if (!op.value) return;
        const basico = op.dataset.basico === '1';
        const permitida = !anio || (anio <= 3 ? basico : !basico);
        op.disabled = !permitida;
        op.hidden = !permitida;
    });
    const elegida = select.options[select.selectedIndex];
    if (elegida && elegida.disabled) select.value = '';
    // Si queda una sola opción (Ciclo Básico de 1° a 3°), se elige sola.
    const validas = Array.from(select.options).filter(function (op) { return op.value && !op.disabled; });
    if (anio && validas.length === 1) select.value = validas[0].value;
}


function getStatusBadgeHTML(estado) {
    const span = document.createElement('span');
    span.className = 'status-badge ' + (estado === 'activo' ? 'active' : 'inactive');
    span.textContent = estado.charAt(0).toUpperCase() + estado.slice(1);
    return span.outerHTML;
}

window.onclick = function(event) {
    const modals = document.getElementsByClassName('modal');
    for (let modal of modals) {
        if (event.target === modal) {
            modal.style.display = 'none';
        }
    }
};

<?php if ($cursoSeleccionado): ?>
    document.addEventListener('DOMContentLoaded', function() {
        openModal('alumnosModal');
    });
<?php endif; ?>
</script>
