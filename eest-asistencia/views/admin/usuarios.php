<?php
require_role('admin');
require_once __DIR__ . '/../../models/Usuario.php';
require_once __DIR__ . '/../../controllers/AdminUsuariosController.php';

$db = Database::getConnection();
$usuario_id = $_SESSION['usuario_id'];
$stmt = $db->prepare("SELECT * FROM usuarios WHERE id = ? LIMIT 1");
$stmt->execute([$usuario_id]);
$admin_user = $stmt->fetch(PDO::FETCH_ASSOC);

// Obtener datos para la vista
$data = AdminUsuariosController::index();
$usuarios = $data['usuarios'];
$stats = $data['stats'];
$filters = $data['filters'];
?>

<div class="dashboard-wrapper">
    <?php require __DIR__ . '/../layouts/sidebar.php'; ?>

    <main class="main-content">
        <?php require __DIR__ . '/../layouts/header.php'; ?>

        <div class="dashboard-body">
            <div class="page-header">
                <div class="page-title">
                    <h1>Gestión de Usuarios</h1>
                    <p>Administración centralizada de roles institucionales y perfiles académicos.</p>
                </div>
                <button class="btn btn-primary" onclick="openModal('createModal')">
                    <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M12 5v14M5 12h14"/>
                    </svg>
                    Agregar Usuario
                </button>
            </div>

            <!-- Mensajes flash -->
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

            <div class="stats-grid" style="grid-template-columns: repeat(5, 1fr);">
                <div class="stat-card">
                    <div class="stat-header">
                        <span style="color: #071D3A; font-weight: 800; font-size: 14px; text-transform: uppercase;">Total Usuarios</span>
                    </div>
                    <div class="stat-value" style="color: #071D3A; font-size: 40px; font-weight: 800;"><?= e($stats['total']) ?></div>
                </div>

                <div class="stat-card">
                    <div class="stat-header">
                        <span style="color: #071D3A; font-weight: 800; font-size: 14px; text-transform: uppercase;">Padres/Tutores</span>
                    </div>
                    <div class="stat-value" style="color: #071D3A; font-size: 40px; font-weight: 800;"><?= e($stats['padres_tutores']) ?></div>
                </div>

                <div class="stat-card">
                    <div class="stat-header">
                        <span style="color: #071D3A; font-weight: 800; font-size: 14px; text-transform: uppercase;">Alumnos</span>
                    </div>
                    <div class="stat-value" style="color: #071D3A; font-size: 40px; font-weight: 800;"><?= e($stats['alumnos']) ?></div>
                </div>

                <div class="stat-card">
                    <div class="stat-header">
                        <span style="color: #071D3A; font-weight: 800; font-size: 14px; text-transform: uppercase;">Preceptores</span>
                    </div>
                    <div class="stat-value" style="color: #071D3A; font-size: 40px; font-weight: 800;"><?= e($stats['preceptores']) ?></div>
                </div>

                <div class="stat-card">
                    <div class="stat-header">
                        <span style="color: #071D3A; font-weight: 800; font-size: 14px; text-transform: uppercase;">Activos</span>
                    </div>
                    <div class="stat-value" style="color: #28A745; font-size: 40px; font-weight: 800;"><?= e($stats['activos']) ?></div>
                </div>
            </div>

            <div class="data-table-container" style="margin-top: 32px;">
                <form method="GET" action="index.php" style="display: contents;">
                    <input type="hidden" name="page" value="admin/usuarios">
                    <div class="table-header">
                        <div class="table-toolbar" style="flex-wrap: wrap; gap: 20px;">
                            <div style="display: flex; align-items: center; gap: 12px; background: #F1F5F9; padding: 8px 12px; border-radius: 8px;">
                                <button type="submit" name="rol" value="" style="background: <?= empty($filters['rol']) ? 'white' : 'transparent' ?>; color: <?= empty($filters['rol']) ? '#071D3A' : '#6C757D' ?>; border: 2px solid white; border-radius: 6px; padding: 8px 16px; font-weight: 700; cursor: pointer;">Todos</button>
                                <button type="submit" name="rol" value="admin" style="background: <?= $filters['rol'] === 'admin' ? 'white' : 'transparent' ?>; color: <?= $filters['rol'] === 'admin' ? '#071D3A' : '#6C757D' ?>; border: none; border-radius: 6px; padding: 8px 16px; font-weight: 700; cursor: pointer;">Admin</button>
                                <button type="submit" name="rol" value="directivo" style="background: <?= $filters['rol'] === 'directivo' ? 'white' : 'transparent' ?>; color: <?= $filters['rol'] === 'directivo' ? '#071D3A' : '#6C757D' ?>; border: none; border-radius: 6px; padding: 8px 16px; font-weight: 700; cursor: pointer;">Directivos</button>
                                <button type="submit" name="rol" value="preceptor" style="background: <?= $filters['rol'] === 'preceptor' ? 'white' : 'transparent' ?>; color: <?= $filters['rol'] === 'preceptor' ? '#071D3A' : '#6C757D' ?>; border: none; border-radius: 6px; padding: 8px 16px; font-weight: 700; cursor: pointer;">Preceptores</button>
                                <button type="submit" name="rol" value="alumno" style="background: <?= $filters['rol'] === 'alumno' ? 'white' : 'transparent' ?>; color: <?= $filters['rol'] === 'alumno' ? '#071D3A' : '#6C757D' ?>; border: none; border-radius: 6px; padding: 8px 16px; font-weight: 700; cursor: pointer;">Alumnos</button>
                                <button type="submit" name="rol" value="padre_tutor" style="background: <?= $filters['rol'] === 'padre_tutor' ? 'white' : 'transparent' ?>; color: <?= $filters['rol'] === 'padre_tutor' ? '#071D3A' : '#6C757D' ?>; border: none; border-radius: 6px; padding: 8px 16px; font-weight: 700; cursor: pointer;">Padres/Tutores</button>
                            </div>
                        </div>
                    </div>
                    <div class="table-header" style="border-top: none; display: flex; align-items: center; gap: 16px;">
                        <input type="text" class="filter-input" placeholder="Buscar por nombre, apellido, email o DNI..." name="busqueda" value="<?= e($filters['busqueda']) ?>" style="min-width: 240px;">
                        <select class="filter-input" name="estado" style="min-width: 200px;">
                            <option value="">Estado: Todos</option>
                            <option value="activo" <?= $filters['estado'] === 'activo' ? 'selected' : '' ?>>Activo</option>
                            <option value="inactivo" <?= $filters['estado'] === 'inactivo' ? 'selected' : '' ?>>Inactivo</option>
                            <option value="pendiente" <?= $filters['estado'] === 'pendiente' ? 'selected' : '' ?>>Pendiente</option>
                        </select>
                        <a href="index.php?page=admin/usuarios" class="btn-outline" style="margin-left: auto;">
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
                            <th class="th-tabla">Información de Usuario</th>
                            <th class="th-tabla">DNI</th>
                            <th class="th-tabla">Rol</th>
                            <th class="th-tabla">Estado</th>
                            <th class="th-tabla al-derecha">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($usuarios)): ?>
                            <tr>
                                <td class="estado-vacio" colspan="5">
                                    No hay usuarios para mostrar.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($usuarios as $usuario):
                                $pideClave = $usuario['solicitud_password_id'] !== null;
                                $esResaltado = $pideClave && (int) $usuario['id'] === (int) ($data['resaltarUsuarioId'] ?? 0);
                            ?>
                                <tr<?= $pideClave ? ' class="fila-pide-clave' . ($esResaltado ? ' fila-pide-clave--foco' : '') . '" id="usuario-' . (int) $usuario['id'] . '"' : '' ?>>
                                    <td class="celda">
                                        <div style="display: flex; align-items: center; gap: 16px;">
                                            <div style="width: 48px; height: 48px; background: #DEE2E6; border-radius: 50%; display: flex; align-items: center; justify-content: center;">
                                                <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#6C757D" stroke-width="2">
                                                    <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/>
                                                    <circle cx="12" cy="7" r="4"/>
                                                </svg>
                                            </div>
                                            <div>
                                                <div style="display: flex; align-items: center; gap: 12px; flex-wrap: wrap;">
                                                    <div class="<?= $pideClave ? 'nombre-pide-clave' : '' ?>" style="font-size: 18px; font-weight: 800; color: #071D3A;"><?= e($usuario['nombre'] . ' ' . $usuario['apellido']) ?></div>
                                                    <?php if ($pideClave): ?>
                                                        <form method="POST" action="index.php" style="display: inline;">
                                                            <input type="hidden" name="action" value="admin_aceptar_restablecer_password">
                                                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                                            <input type="hidden" name="solicitud_id" value="<?= (int) $usuario['solicitud_password_id'] ?>">
                                                            <button type="submit" class="btn btn-primary btn-aceptar-clave">Aceptar cambio de contraseña</button>
                                                        </form>
                                                    <?php endif; ?>
                                                </div>
                                                <?php if ($pideClave): ?>
                                                    <div style="font-size: 12px; color: #8A6D00; font-weight: 600;">Pidió restablecer su contraseña</div>
                                                <?php endif; ?>
                                                <div style="font-size: 13px; color: #6C757D;"><?= e($usuario['email']) ?></div>
                                                <?php if (!empty($usuario['sin_password'])): ?>
                                                    <div style="font-size: 12px; color: #6C757D; font-style: italic;">Todavía no creó su contraseña</div>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </td>
                                    <td style="padding: 16px 24px; font-size: 14px; color: #071D3A;"><?= e($usuario['dni'] ?? 'N/A') ?></td>
                                    <td class="celda">
                                        <span class="role-badge"><?= e(get_role_name($usuario['rol'])) ?></span>
                                        <?php if ($usuario['rol'] === 'alumno'): ?>
                                            <div style="font-size: 12px; margin-top: 6px; color: <?= $usuario['curso_label'] ? '#6C757D' : '#DC3545' ?>;">
                                                <?= e($usuario['curso_label'] ?? 'Sin curso en ' . $data['ciclo']) ?>
                                            </div>
                                        <?php elseif ($usuario['rol'] === 'preceptor'): ?>
                                            <div style="font-size: 12px; margin-top: 6px; color: <?= $usuario['cursos_labels'] ? '#6C757D' : '#DC3545' ?>;">
                                                <?php if ($usuario['cursos_labels']): ?>
                                                    <?= e(count($usuario['cursos_labels']) === 1 ? '1 curso a cargo' : count($usuario['cursos_labels']) . ' cursos a cargo') ?>
                                                <?php else: ?>
                                                    Sin cursos en <?= e((string) $data['ciclo']) ?>
                                                <?php endif; ?>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="celda">
                                        <span class="status-badge <?= $usuario['estado'] === 'activo' ? 'active' : 'inactive' ?>">
                                            <?= e(ucfirst($usuario['estado'])) ?>
                                        </span>
                                    </td>
                                    <td style="padding: 16px 24px; text-align: right;">
                        <div style="display: flex; justify-content: flex-end; gap: 8px; align-items: center;">
                            <button class="btn-icon" style="color: var(--support-gray);" onclick="openViewModal(<?= htmlspecialchars(json_encode($usuario), ENT_QUOTES, 'UTF-8') ?>)" title="Ver detalles">
                                <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                    <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/>
                                    <circle cx="12" cy="12" r="3"/>
                                </svg>
                            </button>
                            <button class="btn-icon" style="color: var(--accent);" onclick="openEditModal(<?= htmlspecialchars(json_encode($usuario), ENT_QUOTES, 'UTF-8') ?>)" title="Editar">
                                <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                    <path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/>
                                    <path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/>
                                </svg>
                            </button>
                            <form method="POST" action="index.php" style="display: inline;">
                                <input type="hidden" name="action" value="admin_toggle_estado_usuario">
                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                <input type="hidden" name="id" value="<?= e($usuario['id']) ?>">
                                <label class="toggle-switch" style="display: inline-flex; cursor: pointer;">
                                    <input type="checkbox" onchange="this.form.submit()" <?= $usuario['estado'] === 'activo' ? 'checked' : '' ?>>
                                    <span class="toggle-slider"></span>
                                </label>
                            </form>
                            <?php if ($usuario['id'] != $_SESSION['usuario_id']): ?>
                                <form method="POST" action="index.php" style="display: inline;" onsubmit="return confirm('¿Estás seguro de que deseas eliminar este usuario?');">
                                    <input type="hidden" name="action" value="admin_delete_usuario">
                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                    <input type="hidden" name="id" value="<?= e($usuario['id']) ?>">
                                    <button type="submit" class="btn-icon" style="color: var(--danger);" title="Eliminar">
                                        <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                            <polyline points="3 6 5 6 21 6"/>
                                            <path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/>
                                        </svg>
                                    </button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
                <div style="display: flex; justify-content: space-between; align-items: center; padding: 16px 24px; border-top: 1px solid #E9ECEF;">
                    <div style="color: #6C757D; font-size: 14px; font-weight: 600;">Mostrando <?= e(count($usuarios)) ?> usuario(s)</div>
                </div>
            </div>
        </div>
    </main>

    <!-- Modal Crear Usuario -->
    <div id="createModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="titulo-oscuro">Agregar Usuario</h2>
                <button class="modal-close-btn" onclick="closeModal('createModal')">&times;</button>
            </div>
            <form method="POST" action="index.php">
                <input type="hidden" name="action" value="admin_create_usuario">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <div class="form-grid-2">
                    <div>
                        <label class="form-label">Nombre</label>
                        <input type="text" name="nombre" required class="filter-input form-control">
                    </div>
                    <div>
                        <label class="form-label">Apellido</label>
                        <input type="text" name="apellido" required class="filter-input form-control">
                    </div>
                </div>
                <div class="form-grid-2">
                    <div id="create_dni_wrap">
                        <label class="form-label">DNI</label>
                        <input type="text" name="dni" id="create_dni" required class="filter-input form-control">
                    </div>
                    <div>
                        <label class="form-label">Email</label>
                        <input type="email" name="email" required class="filter-input form-control">
                    </div>
                </div>
                <div class="form-grid-2">
                    <div>
                        <label class="form-label">Teléfono</label>
                        <input type="text" name="telefono" class="filter-input form-control">
                    </div>
                    <div>
                        <label class="form-label">Estado</label>
                        <select name="estado" class="filter-input form-control">
                            <option value="activo" selected>Activo</option>
                            <option value="inactivo">Inactivo</option>
                        </select>
                    </div>
                </div>
                <div style="margin-bottom: 24px;">
                    <label class="form-label">Rol</label>
                    <select name="rol" id="create_rol" required class="filter-input form-control" onchange="actualizarCamposRolCrear()">
                        <option value="">Seleccionar rol</option>
                        <option value="admin">Administrador</option>
                        <option value="directivo">Directivo</option>
                        <option value="preceptor">Preceptor</option>
                        <option value="alumno">Alumno</option>
                        <option value="padre_tutor">Padre/Tutor</option>
                    </select>
                </div>
                <div id="create_curso_wrap" style="display: none; margin-bottom: 24px;">
                    <label class="form-label">Curso del alumno (ciclo <?= e((string) $data['ciclo']) ?>)</label>
                    <select name="curso_id" id="create_curso_id" class="filter-input form-control">
                        <option value="">Elegí un curso...</option>
                        <?php foreach ($data['cursos'] as $c): ?>
                            <option value="<?= (int) $c['id'] ?>"><?= e($c['etiqueta']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div id="create_cursos_prec_wrap" style="display: none; margin-bottom: 24px;">
                    <label class="form-label">Cursos a cargo del preceptor (ciclo <?= e((string) $data['ciclo']) ?>)</label>
                    <input type="text" class="filter-input form-control" style="margin-bottom: 8px;" placeholder="Buscar curso..." oninput="filtrarCursosPrec('create', this.value)">
                    <div id="create_cursos_prec_lista" style="max-height: 200px; overflow-y: auto; border: 1px solid #DEE2E6; border-radius: 8px; padding: 8px 12px;">
                        <?php foreach ($data['cursos'] as $c): ?>
                            <label class="opcion-curso-prec" data-texto="<?= e(mb_strtolower($c['etiqueta'])) ?>" style="display: flex; align-items: center; gap: 8px; padding: 4px 0; cursor: pointer; font-size: 14px;">
                                <input type="checkbox" name="cursos_preceptor[]" value="<?= (int) $c['id'] ?>" onchange="contarCursosPrec('create')">
                                <span><?= e($c['etiqueta']) ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                    <div id="create_cursos_prec_contador" style="font-size: 12px; color: #6C757D; margin-top: 6px;">Ningún curso elegido.</div>
                </div>
                <div id="create_hijos_wrap" style="display: none; margin-bottom: 24px;">
                    <div class="form-grid-2" style="margin-bottom: 8px;">
                        <div>
                            <label class="form-label">Hijo/s a vincular</label>
                            <input type="text" id="create_hijos_buscar" class="filter-input form-control" placeholder="Buscar alumno o curso..." oninput="filtrarHijosCrear(this.value)">
                        </div>
                        <div>
                            <label class="form-label">Relación</label>
                            <select name="relacion" class="filter-input form-control">
                                <option value="padre">Padre</option>
                                <option value="madre">Madre</option>
                                <option value="tutor" selected>Tutor</option>
                            </select>
                        </div>
                    </div>
                    <div id="create_hijos_lista" style="max-height: 200px; overflow-y: auto; border: 1px solid #DEE2E6; border-radius: 8px; padding: 8px 12px;">
                        <?php foreach ($data['alumnosParaVincular'] as $a): ?>
                            <label class="opcion-hijo" data-texto="<?= e(mb_strtolower($a['nombre'] . ' ' . $a['curso'])) ?>" style="display: flex; align-items: center; gap: 8px; padding: 4px 0; cursor: pointer; font-size: 14px;">
                                <input type="checkbox" name="hijos[]" value="<?= (int) $a['id'] ?>" onchange="contarHijosCrear()">
                                <span><?= e($a['nombre']) ?></span>
                                <span style="color: #6C757D; font-size: 12px;"><?= e($a['curso']) ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                    <div id="create_hijos_contador" style="font-size: 12px; color: #6C757D; margin-top: 6px;">Ningún hijo elegido.</div>
                </div>
                <p style="font-size: 13px; color: #6C757D; margin: -8px 0 20px;">El usuario se crea sin contraseña: la crea él mismo la primera vez que pone su email en el inicio de sesión.</p>
                <div class="acciones-derecha">
                    <button type="button" class="btn-outline" onclick="closeModal('createModal')">Cancelar</button>
                    <button type="submit" class="btn btn-primary">Crear Usuario</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Ver Usuario -->
    <div id="viewModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="titulo-oscuro">Detalle de Usuario</h2>
                <button class="modal-close-btn" onclick="closeModal('viewModal')">&times;</button>
            </div>
            <div id="viewModalContent"></div>
            <div class="modal-actions">
                <button type="button" class="btn-outline" onclick="closeModal('viewModal')">Cerrar</button>
            </div>
        </div>
    </div>

    <!-- Modal Editar Usuario -->
    <div id="editModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="titulo-oscuro">Editar Usuario</h2>
                <button class="modal-close-btn" onclick="closeModal('editModal')">&times;</button>
            </div>
            <form id="editForm" method="POST" action="index.php">
                <input type="hidden" name="action" value="admin_update_usuario">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="id" id="edit_id">
                <div class="form-grid-2">
                    <div>
                        <label class="form-label">Nombre</label>
                        <input type="text" name="nombre" id="edit_nombre" required class="filter-input form-control">
                    </div>
                    <div>
                        <label class="form-label">Apellido</label>
                        <input type="text" name="apellido" id="edit_apellido" required class="filter-input form-control">
                    </div>
                </div>
                <div class="form-grid-2">
                    <div>
                        <label class="form-label">DNI</label>
                        <input type="text" name="dni" id="edit_dni" class="filter-input form-control">
                    </div>
                    <div>
                        <label class="form-label">Email</label>
                        <input type="email" name="email" id="edit_email" required class="filter-input form-control">
                    </div>
                </div>
                <div style="margin-bottom: 16px;">
                    <label class="form-label">Teléfono</label>
                    <input type="text" name="telefono" id="edit_telefono" class="filter-input form-control">
                </div>
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px; margin-bottom: 24px;">
                    <div>
                        <label class="form-label">Rol</label>
                        <select name="rol" id="edit_rol" required class="filter-input form-control" onchange="actualizarCamposRolEditar()">
                            <option value="admin">Administrador</option>
                            <option value="directivo">Directivo</option>
                            <option value="preceptor">Preceptor</option>
                            <option value="alumno">Alumno</option>
                            <option value="padre_tutor">Padre/Tutor</option>
                        </select>
                    </div>
                    <div>
                        <label class="form-label">Estado</label>
                        <select name="estado" id="edit_estado" class="filter-input form-control">
                            <option value="activo">Activo</option>
                            <option value="inactivo">Inactivo</option>
                            <option value="pendiente">Pendiente</option>
                        </select>
                    </div>
                </div>
                <div id="edit_cursos_prec_wrap" style="display: none; margin-bottom: 24px;">
                    <label class="form-label">Cursos a cargo del preceptor (ciclo <?= e((string) $data['ciclo']) ?>)</label>
                    <input type="text" class="filter-input form-control" style="margin-bottom: 8px;" placeholder="Buscar curso..." oninput="filtrarCursosPrec('edit', this.value)">
                    <div id="edit_cursos_prec_lista" style="max-height: 200px; overflow-y: auto; border: 1px solid #DEE2E6; border-radius: 8px; padding: 8px 12px;">
                        <?php foreach ($data['cursos'] as $c): ?>
                            <label class="opcion-curso-prec" data-texto="<?= e(mb_strtolower($c['etiqueta'])) ?>" style="display: flex; align-items: center; gap: 8px; padding: 4px 0; cursor: pointer; font-size: 14px;">
                                <input type="checkbox" name="cursos_preceptor[]" value="<?= (int) $c['id'] ?>" onchange="contarCursosPrec('edit')">
                                <span><?= e($c['etiqueta']) ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                    <input type="hidden" name="cursos_preceptor_enviado" id="edit_cursos_prec_enviado" value="0">
                    <div id="edit_cursos_prec_contador" style="font-size: 12px; color: #6C757D; margin-top: 6px;">Ningún curso elegido.</div>
                </div>
                <div id="edit_curso_wrap" style="display: none; margin-bottom: 24px;">
                    <label class="form-label">Curso del alumno (ciclo <?= e((string) $data['ciclo']) ?>)</label>
                    <select name="curso_id" id="edit_curso_id" class="filter-input form-control">
                        <option value="">Sin cambios / sin curso</option>
                        <?php foreach ($data['cursos'] as $c): ?>
                            <option value="<?= (int) $c['id'] ?>"><?= e($c['etiqueta']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <div style="font-size: 12px; color: #6C757D; margin-top: 6px;">Cambiar el curso mueve al alumno de lista de asistencia desde ahora; las asistencias ya tomadas no se modifican.</div>
                </div>
                <div class="acciones-derecha">
                    <button type="button" class="btn-outline" onclick="closeModal('editModal')">Cancelar</button>
                    <button type="submit" class="btn btn-primary">Guardar Cambios</button>
                </div>
            </form>
        </div>
    </div>
</div>

<style>
/* Usuarios con un pedido de "¿Olvidaste tu clave?" pendiente. */
.fila-pide-clave { background: #FFF9DB; }
.fila-pide-clave--foco { box-shadow: inset 4px 0 0 #F2C200; }
.nombre-pide-clave { background: #FFE066; border-radius: 4px; padding: 0 6px; }
.btn-aceptar-clave { padding: 6px 12px; font-size: 13px; }
</style>

<script>
// Desde la notificación: lleva a la fila del usuario resaltado.
document.addEventListener('DOMContentLoaded', function () {
    const fila = document.querySelector('.fila-pide-clave--foco');
    if (fila) fila.scrollIntoView({ block: 'center' });
});

function openModal(modalId) {
    document.getElementById(modalId).style.display = 'flex';
}

function closeModal(modalId) {
    document.getElementById(modalId).style.display = 'none';
}

function openViewModal(usuario) {
    const content = document.getElementById('viewModalContent');
    content.innerHTML = `
        <div style="display: flex; flex-direction: column; gap: 12px;">
            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px;">
                <div>
                    <strong class="texto-oscuro">Nombre:</strong>
                    <div>${esc(usuario.nombre)} ${esc(usuario.apellido)}</div>
                </div>
                <div>
                    <strong class="texto-oscuro">DNI:</strong>
                    <div>${esc(usuario.dni || 'N/A')}</div>
                </div>
                <div>
                    <strong class="texto-oscuro">Email:</strong>
                    <div>${esc(usuario.email)}</div>
                </div>
                <div>
                    <strong class="texto-oscuro">Teléfono:</strong>
                    <div>${esc(usuario.telefono || 'N/A')}</div>
                </div>
                <div>
                    <strong class="texto-oscuro">Rol:</strong>
                    <div>${getRoleNameHTML(usuario.rol)}</div>
                </div>
                <div>
                    <strong class="texto-oscuro">Estado:</strong>
                    <div>${getStatusBadgeHTML(usuario.estado)}</div>
                </div>
                ${usuario.rol === 'alumno' ? `<div>
                    <strong class="texto-oscuro">Curso:</strong>
                    <div>${esc(usuario.curso_label || 'Sin curso asignado')}</div>
                </div>` : ''}
                ${usuario.rol === 'preceptor' ? `<div>
                    <strong class="texto-oscuro">Cursos a cargo:</strong>
                    <div>${(usuario.cursos_labels || []).length ? usuario.cursos_labels.map(esc).join('<br>') : 'Sin cursos asignados'}</div>
                </div>` : ''}
                <div>
                    <strong class="texto-oscuro">Último Acceso:</strong>
                    <div>${esc(usuario.ultimo_acceso || 'Nunca')}</div>
                </div>
                <div>
                    <strong class="texto-oscuro">Fecha de Creación:</strong>
                    <div>${esc(usuario.created_at)}</div>
                </div>
            </div>
        </div>
    `;
    openModal('viewModal');
}

function openEditModal(usuario) {
    document.getElementById('edit_id').value = usuario.id;
    document.getElementById('edit_nombre').value = usuario.nombre;
    document.getElementById('edit_apellido').value = usuario.apellido;
    document.getElementById('edit_dni').value = usuario.dni || '';
    document.getElementById('edit_email').value = usuario.email;
    document.getElementById('edit_telefono').value = usuario.telefono || '';
    document.getElementById('edit_rol').value = usuario.rol;
    document.getElementById('edit_estado').value = usuario.estado;
    const esAlumno = usuario.rol === 'alumno';
    document.getElementById('edit_curso_wrap').style.display = esAlumno ? 'block' : 'none';
    document.getElementById('edit_curso_id').value = esAlumno && usuario.curso_id ? String(usuario.curso_id) : '';
    const cursosPrec = (usuario.cursos_ids || []).map(String);
    document.querySelectorAll('#edit_cursos_prec_lista input').forEach(function (cb) { cb.checked = cursosPrec.includes(cb.value); });
    contarCursosPrec('edit');
    actualizarCamposRolEditar();
    openModal('editModal');
}

// Editar usuario: la lista de cursos aparece si el rol es Preceptor.
function actualizarCamposRolEditar() {
    const esPreceptor = document.getElementById('edit_rol').value === 'preceptor';
    document.getElementById('edit_cursos_prec_wrap').style.display = esPreceptor ? 'block' : 'none';
    document.getElementById('edit_cursos_prec_enviado').value = esPreceptor ? '1' : '0';
}

function filtrarCursosPrec(pref, texto) {
    const buscado = texto.trim().toLowerCase();
    document.querySelectorAll('#' + pref + '_cursos_prec_lista .opcion-curso-prec').forEach(function (opcion) {
        opcion.style.display = !buscado || opcion.dataset.texto.includes(buscado) ? 'flex' : 'none';
    });
}

function contarCursosPrec(pref) {
    const elegidos = document.querySelectorAll('#' + pref + '_cursos_prec_lista input:checked').length;
    document.getElementById(pref + '_cursos_prec_contador').textContent =
        elegidos === 0 ? 'Ningún curso elegido.' : (elegidos === 1 ? '1 curso elegido.' : elegidos + ' cursos elegidos.');
}


// Agregar usuario: el curso (Alumno), los cursos (Preceptor) o los hijos (Padre/Tutor) según el rol.
function actualizarCamposRolCrear() {
    const rol = document.getElementById('create_rol').value;
    const esAlumno = rol === 'alumno';
    document.getElementById('create_curso_wrap').style.display = esAlumno ? 'block' : 'none';
    document.getElementById('create_curso_id').required = esAlumno;
    document.getElementById('create_hijos_wrap').style.display = rol === 'padre_tutor' ? 'block' : 'none';
    document.getElementById('create_cursos_prec_wrap').style.display = rol === 'preceptor' ? 'block' : 'none';
    // Los alumnos no llevan DNI.
    document.getElementById('create_dni_wrap').style.visibility = esAlumno ? 'hidden' : 'visible';
    document.getElementById('create_dni').required = !esAlumno;
}

function filtrarHijosCrear(texto) {
    const buscado = texto.trim().toLowerCase();
    document.querySelectorAll('#create_hijos_lista .opcion-hijo').forEach(function (opcion) {
        opcion.style.display = !buscado || opcion.dataset.texto.includes(buscado) ? 'flex' : 'none';
    });
}

function contarHijosCrear() {
    const elegidos = document.querySelectorAll('#create_hijos_lista input:checked').length;
    document.getElementById('create_hijos_contador').textContent =
        elegidos === 0 ? 'Ningún hijo elegido.' : (elegidos === 1 ? '1 hijo elegido.' : elegidos + ' hijos elegidos.');
}

function getRoleNameHTML(role) {
    const roles = {
        'admin': 'Administrador',
        'directivo': 'Directivo',
        'preceptor': 'Preceptor',
        'alumno': 'Alumno',
        'padre_tutor': 'Padre/Tutor'
    };
    const span = document.createElement('span');
    span.className = 'role-badge';
    span.textContent = roles[role] || role;
    return span.outerHTML;
}

function getStatusBadgeHTML(status) {
    const span = document.createElement('span');
    span.className = 'status-badge ' + (status === 'activo' ? 'active' : 'inactive');
    span.textContent = status.charAt(0).toUpperCase() + status.slice(1);
    return span.outerHTML;
}

// Cerrar modal al hacer clic fuera del contenido
window.onclick = function(event) {
    const modals = document.getElementsByClassName('modal');
    for (let modal of modals) {
        if (event.target === modal) {
            modal.style.display = 'none';
        }
    }
}
</script>
