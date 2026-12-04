<?php
/**
 * Registros recientes por día con clase (paneles Alumno y Padre/Tutor).
 *
 * Variables:
 *   $diasRecientes        Días armados por DetalleDia (más nuevo primero).
 *   $registrosRecientesId id del contenedor.
 *
 * Cada día muestra la falta que sumó y, en lugar de un único estado,
 * "Presente en todas las clases", "Ausente en todos los horarios" o una
 * línea por cada clase con novedades.
 */
?>
<?php if (empty($diasRecientes)): ?>
  <div class="estado-vacio">Todavía no hay registros de asistencia.</div>
<?php else: ?>
  <div id="<?= e($registrosRecientesId) ?>" class="registros-recientes">
  <?php foreach ($diasRecientes as $dia): ?>
    <div class="registro-dia" data-fecha="<?= e($dia['fecha']) ?>" data-tipo="<?= e($dia['tipo']) ?>" data-resumen="<?= e((string) $dia['resumen']) ?>">
      <div class="registro-dia__cabecera">
        <div>
          <div class="registro-fecha-titulo"><?= e($dia['fecha_texto']) ?></div>
          <div class="registro-fecha-dia"><?= e($dia['dia_semana']) ?></div>
        </div>
        <span class="registro-falta<?= $dia['falta'] > 0 ? ' registro-falta--con-falta' : '' ?>">Falta del día: <?= e($dia['falta_texto']) ?></span>
      </div>
      <?php if ($dia['tipo'] !== 'con_clases'): ?>
        <div class="registro-dia__resumen registro-dia__resumen--sin-toma"><?= e($dia['mensaje']) ?></div>
      <?php elseif ($dia['resumen_texto'] !== null): ?>
        <div class="registro-dia__resumen registro-dia__resumen--<?= e($dia['resumen']) ?>"><?= e($dia['resumen_texto']) ?></div>
      <?php else: ?>
        <ul class="registro-dia__clases">
          <?php foreach ($dia['lineas'] as $linea): ?><li><?= e($linea) ?></li><?php endforeach; ?>
        </ul>
      <?php endif; ?>
      <?php foreach ($dia['sin_toma'] as $st): ?>
        <span class="registro-sin-toma"><?= e($st) ?></span>
      <?php endforeach; ?>
    </div>
  <?php endforeach; ?>
  </div>
<?php endif; ?>
