<?php
// Reporte imprimible de la asistencia de hoy (acceso rápido "Imprimir
// Reporte" del Panel del Directivo). Lo arma DirectivoController::reporteHoy()
// con $fecha, $resumen (AsistenciaDelDia::resumen) y $cursos
// (AsistenciaDelDia::porCurso). Se abre en una pestaña nueva y llama a
// window.print() al cargar.
$fechaTexto = date('d/m/Y', strtotime($fecha));
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Asistencia de hoy — <?= e($fechaTexto) ?></title>
<link rel="shortcut icon" href="../public/assets/img/logo.webp" type="image/x-icon">
<style>
  @page { size: A4 portrait; margin: 14mm 12mm; }
  * { box-sizing: border-box; }
  body { font-family: "Segoe UI", Arial, sans-serif; color: #071D3A; font-size: 12px; margin: 0; padding: 24px; }
  .acciones { display: flex; gap: 8px; justify-content: flex-end; margin-bottom: 16px; }
  .acciones button { font: inherit; font-weight: 600; padding: 8px 16px; border-radius: 6px; border: 1px solid #071D3A; background: #071D3A; color: #fff; cursor: pointer; }
  .acciones button.secundario { background: #fff; color: #071D3A; }
  .encabezado { display: flex; align-items: center; gap: 14px; border-bottom: 2px solid #071D3A; padding-bottom: 10px; margin-bottom: 14px; }
  .encabezado img { height: 52px; }
  .escuela { font-size: 16px; font-weight: 700; }
  .sub { color: #6C757D; margin-top: 2px; }
  h2 { font-size: 14px; margin: 18px 0 8px; }
  .resumen { display: grid; grid-template-columns: repeat(4, 1fr); gap: 8px; }
  .dato { border: 1px solid #DEE2E6; border-radius: 6px; padding: 8px 10px; }
  .dato b { display: block; font-size: 20px; }
  .nota { color: #6C757D; margin-top: 6px; }
  table { width: 100%; border-collapse: collapse; }
  th, td { border: 1px solid #DEE2E6; padding: 5px 7px; text-align: left; vertical-align: top; }
  th { background: #F1F3F5; }
  td.num, th.num { text-align: center; width: 70px; }
  .novedades { margin: 0; padding-left: 16px; }
  .vacio { padding: 24px; text-align: center; border: 1px dashed #ADB5BD; border-radius: 6px; color: #6C757D; }
  tr { page-break-inside: avoid; }
  @media print { body { padding: 0; } .acciones { display: none; } }
</style>
</head>
<body>
<div class="acciones">
  <button type="button" class="secundario" onclick="window.close()">Cerrar</button>
  <button type="button" onclick="window.print()">Imprimir</button>
</div>

<div class="encabezado">
  <img src="../public/assets/img/logo.webp" alt="">
  <div>
    <div class="escuela">EEST N°1 "Eduardo Ader" — Asistencia de hoy</div>
    <div class="sub"><?= e($fechaTexto) ?> · Generado el <?= e((new DateTimeImmutable('now', new DateTimeZone('America/Argentina/Buenos_Aires')))->format('d/m/Y H:i')) ?></div>
  </div>
</div>

<?php if (!$resumen['hayToma']): ?>
  <div class="vacio">Todavía no se tomó asistencia hoy.</div>
<?php else: ?>
  <h2>Toda la escuela</h2>
  <div class="resumen">
    <div class="dato">Presentes<b><?= (int) $resumen['presentes'] ?></b></div>
    <div class="dato">Ausentes<b><?= (int) $resumen['ausentes'] ?></b></div>
    <div class="dato">Llegadas tarde<b><?= (int) $resumen['tarde'] ?></b></div>
    <div class="dato">Retiros anticipados<b><?= (int) $resumen['retiros'] ?></b></div>
  </div>
  <div class="nota">
    <?= (int) $resumen['alumnos'] ?> alumnos con asistencia tomada hoy. Cada alumno se cuenta una vez, según su estado del día:
    Presentes son los que asistieron (incluye las llegadas tarde y los retiros) y Ausentes incluye <?= (int) $resumen['justificados'] ?> justificados.
  </div>

  <h2>Por curso</h2>
  <table>
    <thead>
      <tr>
        <th>Curso</th>
        <th class="num">Alumnos</th>
        <th class="num">Presentes</th>
        <th class="num">Ausentes</th>
        <th class="num">Tarde</th>
        <th class="num">Retiros</th>
        <th>Ausentes, tardes y retiros</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($cursos as $c): ?>
        <tr>
          <td><?= e($c['curso']) ?></td>
          <td class="num"><?= (int) $c['alumnos'] ?></td>
          <td class="num"><?= (int) $c['presentes'] ?></td>
          <td class="num"><?= (int) $c['ausentes'] ?></td>
          <td class="num"><?= (int) $c['tarde'] ?></td>
          <td class="num"><?= (int) $c['retiros'] ?></td>
          <td>
            <?php if (!$c['novedades']): ?>
              —
            <?php else: ?>
              <ul class="novedades">
                <?php foreach ($c['novedades'] as $n): ?>
                  <li><?= e($n['nombre']) ?> — <?= e($n['estado_texto']) ?></li>
                <?php endforeach; ?>
              </ul>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
<?php endif; ?>

<script>
  window.addEventListener('load', function () { window.print(); });
</script>
</body>
</html>
