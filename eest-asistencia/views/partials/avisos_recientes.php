<?php
/**
 * Tarjeta "Avisos recientes" (Alumno, Padre/Tutor y Preceptor): los 3
 * comunicados vigentes más nuevos, con los no leídos resaltados. Cada aviso
 * abre el modal con el texto completo (public/assets/js/notificaciones.js,
 * que también redibuja la tarjeta con el polling). "Ver todos" lleva a
 * Notificaciones con el filtro Comunicados.
 *
 * Espera $avisosRecientes: lista de Notificacion::paraPanel().
 * Opcional $avisosClase: clases extra de la tarjeta.
 */
$avisosRecientes = $avisosRecientes ?? [];
?>
<div class="tarjeta-comun tarjeta-avisos <?= e($avisosClase ?? '') ?>" id="tarjeta-avisos-recientes">
  <div class="tarjeta-comun-header">
    <h3 class="tarjeta-comun-titulo">Avisos recientes</h3>
    <button type="button" class="card-action-btn" id="avisos-ver-todos">Ver todos</button>
  </div>
  <div class="avisos-lista" id="avisos-recientes-lista">
    <?php if (!$avisosRecientes): ?>
      <div class="texto-vacio">Sin avisos vigentes.</div>
    <?php else: foreach ($avisosRecientes as $aviso): ?>
      <button type="button" class="aviso-boton<?= $aviso['leida'] ? '' : ' aviso-boton--nuevo' ?>" data-notificacion="<?= (int) $aviso['id'] ?>"
              aria-label="<?= e(($aviso['leida'] ? '' : 'No leído: ') . $aviso['titulo']) ?>">
        <span class="aviso-boton__icono"><?= icono('comunicados', 17) ?></span>
        <span class="aviso-boton__cuerpo">
          <span class="aviso-boton__titulo"><?php if (!$aviso['leida']): ?><span class="punto-no-leido" aria-hidden="true"></span><?php endif; ?><?= e($aviso['titulo']) ?></span>
          <span class="aviso-boton__texto"><?= e($aviso['contenido']) ?></span>
          <span class="aviso-boton__fecha"><?= e($aviso['fecha']) ?></span>
        </span>
      </button>
    <?php endforeach; endif; ?>
  </div>
</div>
