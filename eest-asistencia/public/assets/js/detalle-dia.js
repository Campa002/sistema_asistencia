// Detalle de un día de asistencia: lo usan el panel del Alumno (calendario)
// y el del Padre/Tutor (Registro). Los datos llegan armados por
// models/DetalleDia.php a través de alumno/detalle_dia_ajax o
// padre_tutor/detalle_dia_ajax. Requiere esc() de app.js.
window.DetalleDiaVista = (function () {
  'use strict';

  const BADGE_ESTADO = {
    presente: 'active', llegada_tarde: 'pending', retirado_anticipado: 'pending',
    ausente: 'danger', ausente_con_presente: 'danger', justificado: 'info', sin_toma: 'inactive'
  };

  function filaClase(c) {
    return '<tr>' +
      '<td class="celda">' + esc(c.horario) + '</td>' +
      '<td class="celda col-turno">' + esc(c.turno_texto) + '</td>' +
      '<td class="celda"><strong>' + esc(c.materia) + '</strong></td>' +
      '<td class="celda"><span class="status-badge ' + (BADGE_ESTADO[c.estado] || 'inactive') + '">' + esc(c.estado_texto) + '</span></td>' +
    '</tr>';
  }

  function tablaClases(clases) {
    return '<div class="data-table-container"><table class="data-table tabla-detalle-dia">' +
      '<thead><tr><th class="th-tabla th-compacta">Horario</th><th class="th-tabla th-compacta col-turno">Turno</th>' +
      '<th class="th-tabla th-compacta">Materia</th><th class="th-tabla th-compacta">Estado</th></tr></thead>' +
      '<tbody>' + clases.map(filaClase).join('') + '</tbody></table></div>';
  }

  /** Título del día, p. ej. "Lunes 1 de junio". */
  function titulo(dia) {
    return dia.dia_semana + ' ' + dia.fecha_texto;
  }

  /** "Falta del día: 0,5" (vacío si ese día no hubo toma). */
  function textoFalta(dia) {
    return dia.tipo === 'con_clases' ? 'Falta del día: ' + dia.falta_texto : '';
  }

  /** HTML con cada clase del día, separada por turno. */
  function cuerpo(dia) {
    if (dia.tipo !== 'con_clases') {
      let html = '<div class="estado-vacio detalle-dia-mensaje">' + esc(dia.mensaje) + '</div>';
      if (dia.previstas && dia.previstas.length) {
        html += '<p class="detalle-dia-nota">Clases de ese día según el horario:</p>' + tablaClases(dia.previstas);
      }
      return html;
    }
    return dia.bloques.map(function (b) {
      return '<div class="detalle-bloque" data-bloque="' + esc(b.clave) + '">' +
        '<div class="detalle-bloque__cabecera">' +
          '<span>' + esc(b.titulo) + '</span>' +
          '<span class="detalle-bloque__falta">' +
            (b.sin_toma ? 'Sin toma de asistencia' : 'Sumó ' + esc(b.falta_texto) + (b.falta > 0 && b.falta <= 1 ? ' falta' : ' faltas')) +
          '</span>' +
        '</div>' +
        tablaClases(b.clases) +
      '</div>';
    }).join('');
  }

  /** Pide el día al servidor; devuelve una promesa con el detalle. */
  function cargar(url) {
    return fetch(url, { credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        if (!res.ok) throw new Error(res.error || 'No se pudo cargar el día.');
        return res.dia;
      });
  }

  return { titulo: titulo, textoFalta: textoFalta, cuerpo: cuerpo, cargar: cargar };
})();
