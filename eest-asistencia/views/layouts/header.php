<?php
/**
 * Encabezado común de todos los paneles (el mismo del Administrador).
 *
 * Variables opcionales que puede definir la vista antes de incluirlo:
 *   $encabezado_titulo    Título grande. Por defecto, el nombre del rol
 *                         ("Administrador", "Directivo", "Preceptor",
 *                         "Alumno", "Padre/Tutor").
 *   $encabezado_nombre    Nombre que se muestra junto al avatar. Por
 *                         defecto, nombre y apellido de la sesión.
 *   $encabezado_rol       Línea chica debajo del nombre.
 *   $encabezado_acciones  HTML de los botones de la izquierda del usuario
 *                         (ya escapado por quien lo arma). En el Admin, por
 *                         defecto: la campana de notificaciones (con
 *                         contador y listado) y Gestión Técnica. Los
 *                         comunicados los publica el Directivo, desde su
 *                         panel.
 *   $encabezado_perfil    ['href' => ...] o ['onclick' => ...]: adónde lleva
 *                         el clic en el usuario. En el Admin, por defecto,
 *                         a Mi Perfil.
 */
require_once __DIR__ . '/../../includes/iconos.php';

// Todo corre dentro de una función para no pisar variables de la vista.
(static function (?string $encabezado_titulo, ?string $encabezado_nombre, ?string $encabezado_rol, ?string $encabezado_acciones, ?array $encabezado_perfil): void {
$rolSesion = $_SESSION['rol'] ?? '';
$titulosPorRol = [
    'admin'       => 'Administrador',
    'directivo'   => 'Directivo',
    'preceptor'   => 'Preceptor',
    'alumno'      => 'Alumno',
    'padre_tutor' => 'Padre/Tutor',
];
$descripcionPorRol = [
    'admin'       => 'Administrador del Sistema',
    'directivo'   => 'Equipo Directivo',
    'preceptor'   => 'Preceptoría',
    'alumno'      => 'Alumno',
    'padre_tutor' => 'Padre/Tutor',
];
$encabezado_titulo = $encabezado_titulo ?? ($titulosPorRol[$rolSesion] ?? 'Sistema de Asistencia');
$encabezado_nombre = $encabezado_nombre ?? trim(($_SESSION['nombre'] ?? '') . ' ' . ($_SESSION['apellido'] ?? ''));
$encabezado_rol = $encabezado_rol ?? ($descripcionPorRol[$rolSesion] ?? '');
$campanaAdmin = '';
if ($rolSesion === 'admin') {
    $campanaAdmin = (static function (): string {
        ob_start();
        require __DIR__ . '/notificaciones_admin.php';
        return (string) ob_get_clean();
    })();
    $encabezado_acciones = $encabezado_acciones ?? (
        $campanaAdmin
        . '<a href="' . url('index.php?page=admin/configuracion') . '" class="header-icon-btn" title="Gestión Técnica" aria-label="Gestión Técnica">' . icono('configuracion', 22) . '</a>'
    );
    $encabezado_perfil = $encabezado_perfil ?? ['href' => url('index.php?page=admin/perfil')];
}
$encabezado_acciones = $encabezado_acciones ?? '';
$encabezado_perfil = $encabezado_perfil ?? null;

$avatarSvg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>';
$usuarioHtml = '<div class="header-user-info"><div class="name">' . e($encabezado_nombre) . '</div>'
    . '<div class="role">' . e($encabezado_rol) . '</div></div>'
    . '<div class="header-avatar">' . $avatarSvg . '</div>';
?>
<header class="dashboard-header">
    <div class="dashboard-header-left">
        <h1><?= e($encabezado_titulo) ?></h1>
    </div>
    <div class="dashboard-header-right">
        <?php if ($encabezado_acciones !== ''): ?>
            <div class="header-actions"><?= $encabezado_acciones ?></div>
        <?php endif; ?>
        <?php if (!empty($encabezado_perfil['href'])): ?>
            <a href="<?= e($encabezado_perfil['href']) ?>" class="header-user"><?= $usuarioHtml ?></a>
        <?php elseif (!empty($encabezado_perfil['onclick'])): ?>
            <button type="button" class="header-user" onclick="<?= e($encabezado_perfil['onclick']) ?>"><?= $usuarioHtml ?></button>
        <?php else: ?>
            <div class="header-user"><?= $usuarioHtml ?></div>
        <?php endif; ?>
    </div>
</header>
<?php })($encabezado_titulo ?? null, $encabezado_nombre ?? null, $encabezado_rol ?? null, $encabezado_acciones ?? null, $encabezado_perfil ?? null); ?>
