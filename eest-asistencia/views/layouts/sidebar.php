<?php
/**
 * Menú lateral común de todos los paneles (el mismo del Administrador).
 *
 * La vista puede definir $menu_lateral antes de incluirlo. Cada opción es:
 *   ['page' => 'admin/cursos', 'icono' => 'cursos', 'texto' => '...']
 *       enlace a otra página (queda marcada si es la página actual), o
 *   ['icono' => '...', 'texto' => '...', 'clase' => 'nav-item',
 *    'atributos' => ['id' => 'nav-x', 'onclick' => '...', 'data-seccion' => 'x'],
 *    'activo' => true, 'contador' => ['id' => 'nav-contador-x', 'valor' => 3]]
 *       botón de los paneles de una sola página (Directivo, Preceptor,
 *       Alumno, Padre/Tutor): el JS de cada panel cambia la sección y marca
 *       el botón activo con su propia clase (active, activo o
 *       nav__item--activo, todas con el mismo estilo).
 * Sin $menu_lateral se usa el menú del Administrador.
 */
require_once __DIR__ . '/../../includes/iconos.php';

// Todo corre dentro de una función para no pisar variables de la vista.
(static function (?array $menu_lateral): void {
$current_page = $GLOBALS['page'] ?? '';
if ($menu_lateral === null) {
    $menu_lateral = [
        ['page' => 'admin/dashboard', 'icono' => 'panel', 'texto' => 'Panel'],
        ['page' => 'admin/cursos', 'icono' => 'cursos', 'texto' => 'Gestión de Cursos'],
        ['page' => 'admin/materias', 'icono' => 'materias', 'texto' => 'Materias'],
        ['page' => 'admin/usuarios', 'icono' => 'usuarios', 'texto' => 'Usuarios'],
        ['page' => 'admin/mensajes', 'icono' => 'mensajes', 'texto' => 'Mensajes'],
        ['page' => 'admin/reportes', 'icono' => 'reportes', 'texto' => 'Reportes'],
        ['page' => 'admin/configuracion', 'icono' => 'configuracion', 'texto' => 'Gestión Técnica'],
    ];
}
?>
<button type="button" class="mobile-menu-btn" onclick="toggleSidebar()" aria-label="Abrir menú"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/></svg></button>
<div class="sidebar-overlay" onclick="cerrarMenuLateral()"></div>
<div class="sidebar" id="menu-lateral">
    <div class="sidebar-header">
        <div class="sidebar-header-top">
            <div class="sidebar-logo">
                <img class="c" src="<?= url('assets/img/logo.webp') ?>" alt="">
            </div>
            <div class="sidebar-title">
                <h3>EEST N°1</h3>
                <p>Eduardo Ader</p>
            </div>
        </div>
    </div>

    <nav class="sidebar-nav">
        <?php foreach ($menu_lateral as $opcion):
            $contenido = '<span class="nav-icon">' . icono($opcion['icono']) . '</span>'
                . '<span class="nav-texto">' . e($opcion['texto']) . '</span>';
            if (!empty($opcion['contador'])) {
                $valor = (int) ($opcion['contador']['valor'] ?? 0);
                $contenido .= '<span class="nav__contador" id="' . e($opcion['contador']['id']) . '"'
                    . ($valor > 0 ? '' : ' style="display:none"') . '>' . $valor . '</span>';
            }
        ?>
            <?php if (isset($opcion['page'])): ?>
                <a href="<?= url('index.php?page=' . $opcion['page']) ?>" class="<?= $current_page === $opcion['page'] ? 'active' : '' ?>"><?= $contenido ?></a>
            <?php else:
                $atributos = '';
                foreach (($opcion['atributos'] ?? []) as $nombre => $valorAtributo) {
                    $atributos .= ' ' . $nombre . '="' . e((string) $valorAtributo) . '"';
                }
                $clases = trim(($opcion['clase'] ?? '') . ' ' . (!empty($opcion['activo']) ? ($opcion['clase_activa'] ?? 'active') : ''));
            ?>
                <button type="button" class="<?= e($clases) ?>"<?= $atributos ?>><?= $contenido ?></button>
            <?php endif; ?>
        <?php endforeach; ?>
    </nav>

    <div class="sidebar-footer">
        <form method="POST" action="<?= url('index.php') ?>" class="logout-form js-logout-form">
            <input type="hidden" name="action" value="logout">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <button type="submit" class="logout-btn">
                <?= icono('retiros', 20) ?>
                Cerrar Sesión
            </button>
        </form>
    </div>
</div>
<script>
function toggleSidebar() {
    document.body.classList.toggle('menu-lateral-abierto', document.querySelector('.sidebar').classList.toggle('open'));
}
function cerrarMenuLateral() {
    document.querySelector('.sidebar').classList.remove('open');
    document.body.classList.remove('menu-lateral-abierto');
}
// En celular, elegir una opción del menú lo cierra.
document.querySelectorAll('.sidebar-nav > a, .sidebar-nav > button').forEach(function (opcion) {
    opcion.addEventListener('click', function () {
        if (window.matchMedia('(max-width: 768px)').matches) cerrarMenuLateral();
    });
});
</script>
<?php })($menu_lateral ?? null); ?>
