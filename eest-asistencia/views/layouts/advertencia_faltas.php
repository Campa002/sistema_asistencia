<?php
/**
 * Advertencia del máximo de faltas (reglas_del_sistema.md §16), común al
 * panel del Alumno (segunda persona) y al del Padre/Tutor (tercera persona).
 *
 * Variables:
 *   $advertencia      CalculadoraFaltas::advertenciaFaltas(...) (no null)
 *   $advertenciaNombre null = le habla al alumno; nombre = se lo dice al tutor
 *   $advertenciaId    id del elemento
 */
$advFaltas = formato_numero($advertencia['faltas']);
$advMaximo = formato_numero($advertencia['maximo']);
$advRestan = formato_numero($advertencia['restan']);
$advPalabra = abs($advertencia['faltas'] - 1) < 1e-9 ? 'falta' : 'faltas';
$advNombre = $advertenciaNombre !== null ? e($advertenciaNombre) : null;
?>
<div class="advertencia-faltas advertencia-faltas--<?= e($advertencia['nivel']) ?>" id="<?= e($advertenciaId) ?>" role="alert" data-nivel="<?= e($advertencia['nivel']) ?>">
  <span class="advertencia-faltas__icono" aria-hidden="true">!</span>
  <p class="advertencia-faltas__texto">
    <?php if ($advertencia['nivel'] === 'maximo'): ?>
      <?php if ($advNombre === null): ?>
        <strong>Llegaste a <?= e($advMaximo) ?> faltas.</strong> Tenés que pedir una <strong>extensión</strong> a los directivos.
      <?php else: ?>
        <strong><?= $advNombre ?> llegó a <?= e($advMaximo) ?> faltas.</strong> Tiene que pedir una <strong>extensión</strong> a los directivos.
      <?php endif; ?>
    <?php elseif ($advNombre === null): ?>
      <strong>Atención:</strong> si llegás a <strong><?= e($advMaximo) ?> faltas</strong> vas a tener que pedir una <strong>extensión</strong> a los directivos.
      Llevás <strong><?= e($advFaltas) ?></strong> <?= $advPalabra ?>; te quedan <strong><?= e($advRestan) ?></strong>.
    <?php else: ?>
      <strong>Atención:</strong> si <?= $advNombre ?> llega a <strong><?= e($advMaximo) ?> faltas</strong> va a tener que pedir una <strong>extensión</strong> a los directivos.
      Lleva <strong><?= e($advFaltas) ?></strong> <?= $advPalabra ?>; le quedan <strong><?= e($advRestan) ?></strong>.
    <?php endif; ?>
  </p>
</div>
