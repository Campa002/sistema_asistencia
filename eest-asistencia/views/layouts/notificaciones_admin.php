<?php
/**
 * Campana de notificaciones del Administrador (en el encabezado de todas
 * sus pantallas): contador de no leídas y un listado desplegable. Usa el
 * mismo sistema que el resto de los paneles (models/Notificacion.php,
 * tablas notificaciones y notificaciones_leidas). El listado muestra las no
 * leídas; cada una se puede marcar como leída (desaparece y baja el
 * contador) y está "Marcar todas como leídas". Las de "¿Olvidaste tu
 * clave?" llevan a Usuarios con ese usuario resaltado.
 * Lo maneja public/assets/js/notificaciones-admin.js.
 */
require_once __DIR__ . '/../../models/Notificacion.php';
require_once __DIR__ . '/../../includes/iconos.php';

$uidCampana = (int) ($_SESSION['usuario_id'] ?? 0);
$noLeidasCampana = Notificacion::contarNoLeidas($uidCampana, 'admin');
[$filasCampana] = Notificacion::listar($uidCampana, 'admin', 'no_leidas', 0, 30);
$itemsCampana = array_map([Notificacion::class, 'paraPanel'], $filasCampana);
?>
<div class="notif-admin" id="notif-admin" data-csrf="<?= e(csrf_token()) ?>">
    <button type="button" class="header-icon-btn" id="notif-admin-boton" title="Notificaciones" aria-label="Notificaciones" aria-haspopup="true" aria-expanded="false" aria-controls="notif-admin-panel">
        <?= icono('notificaciones', 22) ?>
        <span class="header-contador" id="notif-admin-contador"<?= $noLeidasCampana > 0 ? '' : ' style="display:none"' ?>><?= $noLeidasCampana ?></span>
    </button>
    <div class="notif-admin__panel" id="notif-admin-panel" hidden>
        <div class="notif-admin__cabecera">
            <strong>Notificaciones</strong>
            <button type="button" class="notif-admin__todas" id="notif-admin-todas"<?= $noLeidasCampana > 0 ? '' : ' disabled' ?>>Marcar todas como leídas</button>
        </div>
        <div class="notif-admin__lista" id="notif-admin-lista">
            <?php foreach ($itemsCampana as $n): ?>
                <div class="notif-admin__item notif-admin__item--<?= e($n['subtipo']) ?>" data-notificacion="<?= (int) $n['id'] ?>">
                    <?php if (!empty($n['enlace'])): ?>
                        <a class="notif-admin__titulo" href="<?= e(url($n['enlace'])) ?>"><?= e($n['titulo']) ?></a>
                    <?php else: ?>
                        <div class="notif-admin__titulo"><?= e($n['titulo']) ?></div>
                    <?php endif; ?>
                    <div class="notif-admin__texto"><?= e($n['contenido']) ?></div>
                    <div class="notif-admin__pie">
                        <span><?= e($n['fechaHora']) ?></span>
                        <button type="button" class="notif-admin__leida" data-marcar-leida="<?= (int) $n['id'] ?>">Marcar como leída</button>
                    </div>
                </div>
            <?php endforeach; ?>
            <div class="notif-admin__vacio" id="notif-admin-vacio"<?= $itemsCampana ? ' hidden' : '' ?>>No tenés notificaciones sin leer.</div>
        </div>
    </div>
</div>
<script src="<?= url('assets/js/notificaciones-admin.js?v=2') ?>" defer></script>
