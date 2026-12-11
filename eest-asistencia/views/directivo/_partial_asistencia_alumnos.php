<?php
/**
 * Asistencia Institucional del Directivo: los alumnos de un curso en una
 * fecha. Lo usan el render inicial de directivo.php (sin curso) y
 * DirectivoController::asistenciaCursoAjax().
 *
 * Variables:
 *   $curso     curso de Matricula::cursosActivos() (con 'etiqueta') o null
 *   $fecha     AAAA-MM-DD
 *   $resumen   AsistenciaDelDia::resumen($fecha, curso)
 *   $alumnos   AsistenciaDelDia::delCurso() (vacío sin curso)
 *   $umbrales  NotificacionFaltas::umbrales()
 */
$fechaTexto = date('d/m/Y', strtotime($fecha));
?>
<?php if ($curso === null): ?>
  <div class="estado-vacio asistencia-curso__vacio">Elegí un curso para ver la asistencia de sus alumnos.</div>
<?php else: ?>
  <div class="asistencia-curso__resumen">
    <div class="asistencia-curso__titulo">
      <strong><?= e($curso['etiqueta']) ?></strong>
      <span><?= e($fechaTexto) ?> · <?= count($alumnos) ?> alumnos</span>
    </div>
    <?php if ($resumen['hayToma']): ?>
      <div class="asistencia-curso__numeros">
        <span class="asistencia-curso__numero asistencia-curso__numero--presente"><b><?= (int) $resumen['presentes'] ?></b> Presentes</span>
        <span class="asistencia-curso__numero asistencia-curso__numero--ausente"><b><?= (int) $resumen['ausentes'] ?></b> Ausentes</span>
        <span class="asistencia-curso__numero asistencia-curso__numero--tarde"><b><?= (int) $resumen['tarde'] ?></b> Llegadas tarde</span>
        <span class="asistencia-curso__numero asistencia-curso__numero--retiro"><b><?= (int) $resumen['retiros'] ?></b> Retiros</span>
      </div>
    <?php else: ?>
      <div class="asistencia-curso__sin-toma">No se tomó asistencia en este curso el <?= e($fechaTexto) ?>.</div>
    <?php endif; ?>
  </div>

  <?php if (!$alumnos): ?>
    <div class="estado-vacio asistencia-curso__vacio">El curso no tiene alumnos inscriptos en el ciclo <?= e(substr($fecha, 0, 4)) ?>.</div>
  <?php else: ?>
    <div class="data-table-scroll">
      <table class="data-table tabla-asistencia-alumnos" id="tabla-asistencia-alumnos">
        <thead>
          <tr>
            <th>ALUMNO</th>
            <th>ESTADO DEL DÍA</th>
            <th>DETALLE</th>
            <th class="num">PRESENTES</th>
            <th class="num">FALTAS DEL CICLO</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($alumnos as $a): $idDetalle = 'detalle-alumno-' . (int) $a['id']; ?>
            <tr class="asistencia-alumno<?= $a['clases'] ? ' asistencia-alumno--con-detalle' : '' ?>"
                <?php if ($a['clases']): ?>onclick="alternarDetalleAlumno(this)" aria-controls="<?= e($idDetalle) ?>" aria-expanded="false" tabindex="0"<?php endif; ?>>
              <td>
                <div class="asistencia-alumno__nombre"><?= e($a['nombre']) ?></div>
                <?php if ($a['dni'] !== ''): ?><div class="asistencia-alumno__dni">DNI <?= e($a['dni']) ?></div><?php endif; ?>
              </td>
              <td><span class="estado-dia estado-dia--<?= e($a['estado_clase']) ?>"><?= e($a['estado_texto']) ?></span></td>
              <td>
                <?php if ($a['clases']): ?>
                  <span class="asistencia-alumno__ver">Ver <?= count($a['clases']) ?> <?= count($a['clases']) === 1 ? 'clase' : 'clases' ?> <span class="asistencia-alumno__flecha" aria-hidden="true">▾</span></span>
                <?php else: ?>
                  <span class="texto-gris">—</span>
                <?php endif; ?>
              </td>
              <td class="num"><?= e(formato_numero((float) $a['presentes'])) ?></td>
              <td class="num"><span class="faltas-ciclo<?= $a['faltas_nivel'] !== '' ? ' faltas-ciclo--' . e($a['faltas_nivel']) : '' ?>"><?= e(formato_numero($a['faltas'])) ?></span></td>
            </tr>
            <?php if ($a['clases']): ?>
              <tr class="asistencia-alumno__detalle" id="<?= e($idDetalle) ?>" hidden>
                <td colspan="5">
                  <table class="tabla-detalle-clases">
                    <thead><tr><th>Horario</th><th>Turno</th><th>Materia</th><th>Estado</th></tr></thead>
                    <tbody>
                      <?php foreach ($a['clases'] as $c): ?>
                        <tr>
                          <td><?= e($c['horario']) ?></td>
                          <td><?= e($c['turno']) ?></td>
                          <td><?= e($c['materia']) ?></td>
                          <td><?= e($c['estado_texto']) ?></td>
                        </tr>
                      <?php endforeach; ?>
                    </tbody>
                  </table>
                </td>
              </tr>
            <?php endif; ?>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <div class="asistencia-curso__nota">
      Tocá un alumno para ver su asistencia en cada clase del día. Presentes: días del ciclo en que asistió (presente, tarde o con retiro). Faltas del ciclo:
      <span class="faltas-ciclo faltas-ciclo--aviso">amarillo</span> desde <?= e(formato_numero($umbrales['aviso'] ?? 10)) ?>,
      <span class="faltas-ciclo faltas-ciclo--maximo">rojo</span> desde <?= e(formato_numero($umbrales['maximo'] ?? 28)) ?>.
    </div>
  <?php endif; ?>
<?php endif; ?>
