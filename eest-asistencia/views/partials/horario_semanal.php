<?php
/**
 * Horario semanal de un curso: una tarjeta por día con encabezado celeste
 * y, en cada clase, la materia, el turno, el horario de inicio a fin y el
 * preceptor (el diseño que tenía Admin → Horarios).
 *
 * Recibe los datos ya preparados:
 *   $horario      Resultado de Curso::horarioSemanal()
 *                 (['dias' => ..., 'por_dia' => ..., 'total' => ...]).
 *   $horario_hoy  Opcional: número de día de hoy (1 = lunes ... 7 = domingo)
 *                 para resaltar esa tarjeta.
 */

// Todo corre dentro de una función para no pisar variables de la vista.
(static function (array $horario, int $horario_hoy): void {
?>
<div class="horario-grilla">
    <?php foreach ($horario['dias'] as $diaNum => $diaNombre):
        $esHoy = (int) $diaNum === $horario_hoy;
    ?>
        <div class="data-table-container horario-dia<?= $esHoy ? ' horario-dia--hoy' : '' ?>">
            <div class="horario-dia-cabecera">
                <h3><?= e($diaNombre) ?></h3>
                <?php if ($esHoy): ?><span class="status-badge info">Hoy</span><?php endif; ?>
            </div>
            <div class="horario-dia-cuerpo">
                <?php if (empty($horario['por_dia'][$diaNum])): ?>
                    <div class="horario-sin-clases">Sin materias asignadas.</div>
                <?php else: foreach ($horario['por_dia'][$diaNum] as $clase): ?>
                    <div class="horario-clase">
                        <div class="horario-clase-fila">
                            <span class="horario-materia"><?= e($clase['materia_nombre']) ?></span>
                            <span class="status-badge active horario-turno"><?= e($clase['modulo_horario']) ?></span>
                        </div>
                        <div class="horario-horas"><?= e(substr($clase['hora_inicio'], 0, 5)) ?> a <?= e(substr($clase['hora_fin'], 0, 5)) ?></div>
                        <?php if (!empty($clase['preceptor_apellido'])): ?>
                            <div class="horario-preceptor"><?= e($clase['preceptor_apellido']) ?>, <?= e($clase['preceptor_nombre']) ?></div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; endif; ?>
            </div>
        </div>
    <?php endforeach; ?>
</div>
<?php })($horario, (int) ($horario_hoy ?? 0)); ?>
