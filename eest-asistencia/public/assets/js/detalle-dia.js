// Detalle de un día de asistencia: lo usan el panel del Alumno (calendario),
// el del Padre/Tutor (Registro) y el detalle del alumno en Reportes del
// Admin. Los datos llegan armados por models/DetalleDia.php a través de
// alumno/detalle_dia_ajax, padre_tutor/detalle_dia_ajax o
// admin/reportes/detalle_dia. Requiere esc() de app.js.
window.DetalleDiaVista = (function () {
  'use strict';

  const BADGE_ESTADO = {
    presente: 'active', llegada_tarde: 'pending', retirado_anticipado: 'pending',
    ausente: 'danger', justificado: 'info', sin_toma: 'inactive'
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

// Calendario mensual de asistencia (panel del Alumno y Reportes del Admin).
// datos: { 'AAAA-MM-DD': 'presente' | 'tarde' | 'ausente' | 'justificado' | 'sin-toma' }
// (DetalleDia::calendarioAlumno). Arranca en el mes del último día con
// datos. Cada día del mes es un botón; al elegirlo llama a alElegir(fecha).
window.CalendarioMes = function (opciones) {
  'use strict';

  const titulo = opciones.titulo;
  const cuerpo = opciones.cuerpo;
  const datos = opciones.datos || {};
  let seleccionado = null;

  let mesActual = (function () {
    const claves = Object.keys(datos).sort();
    const base = claves.length ? claves[claves.length - 1].split('-').map(Number) : null;
    const hoy = new Date();
    return base ? new Date(base[0], base[1] - 1, 1) : new Date(hoy.getFullYear(), hoy.getMonth(), 1);
  })();

  // Fecha de hoy (AAAA-MM-DD, hora local): los días posteriores no existen todavía.
  const hoyClave = (function () {
    const h = new Date();
    return h.getFullYear() + '-' + String(h.getMonth() + 1).padStart(2, '0') + '-' + String(h.getDate()).padStart(2, '0');
  })();

  function clave(anio, mes, dia) {
    return anio + '-' + String(mes + 1).padStart(2, '0') + '-' + String(dia).padStart(2, '0');
  }

  function estado(anio, mes, dia) {
    const hoy = new Date();
    if (anio === hoy.getFullYear() && mes === hoy.getMonth() && dia === hoy.getDate()) return 'hoy';
    return datos[clave(anio, mes, dia)] || '';
  }

  function render() {
    const anio = mesActual.getFullYear();
    const mes = mesActual.getMonth();
    const nombreMes = mesActual.toLocaleDateString('es-AR', { month: 'long', year: 'numeric' })
      .replace(/^./, function (l) { return l.toUpperCase(); });

    // El título puede tener un ícono: se cambia solo el texto.
    Array.from(titulo.childNodes).forEach(function (n) {
      if (n.nodeType === Node.TEXT_NODE) n.remove();
    });
    titulo.appendChild(document.createTextNode(' ' + nombreMes));

    const diasMes = new Date(anio, mes + 1, 0).getDate();
    const desplazamiento = (new Date(anio, mes, 1).getDay() + 6) % 7;
    const diasMesAnterior = new Date(anio, mes, 0).getDate();
    let html = '';
    let dia = 1;
    let siguiente = 1;
    for (let fila = 0; fila < 6; fila += 1) {
      html += '<tr>';
      for (let col = 0; col < 7; col += 1) {
        const pos = fila * 7 + col;
        if (pos < desplazamiento) {
          html += '<td><div class="dia-celda vacio">' + (diasMesAnterior - desplazamiento + pos + 1) + '</div></td>';
        } else if (dia <= diasMes && clave(anio, mes, dia) > hoyClave) {
          // Día que todavía no llegó: se ve, pero no se puede elegir.
          html += '<td><div class="dia-celda vacio futuro" aria-disabled="true">' + dia + '</div></td>';
          dia += 1;
        } else if (dia <= diasMes) {
          const fecha = clave(anio, mes, dia);
          html += '<td><button type="button" class="dia-celda dia-boton ' + estado(anio, mes, dia) +
            (datos[fecha] ? ' con-datos' : '') + (fecha === seleccionado ? ' seleccionado' : '') +
            '" data-fecha="' + fecha + '" aria-label="Ver el detalle del ' + dia + '">' + dia + '</button></td>';
          dia += 1;
        } else {
          html += '<td><div class="dia-celda vacio">' + siguiente + '</div></td>';
          siguiente += 1;
        }
      }
      html += '</tr>';
      if (dia > diasMes && siguiente > 7) break;
    }
    cuerpo.innerHTML = html;
  }

  function mover(delta) {
    const nuevo = new Date(mesActual.getFullYear(), mesActual.getMonth() + delta, 1);
    // No se avanza a un mes que todavía no empezó.
    if (clave(nuevo.getFullYear(), nuevo.getMonth(), 1) > hoyClave) return;
    mesActual = nuevo;
    render();
  }

  function seleccionar(fecha) {
    seleccionado = fecha;
    cuerpo.querySelectorAll('.dia-boton').forEach(function (b) {
      b.classList.toggle('seleccionado', b.dataset.fecha === fecha);
    });
  }

  cuerpo.addEventListener('click', function (ev) {
    const boton = ev.target.closest('.dia-boton');
    if (!boton) return;
    seleccionar(boton.dataset.fecha);
    if (opciones.alElegir) opciones.alElegir(boton.dataset.fecha);
  });

  render();
  return { render: render, mover: mover, seleccionar: seleccionar };
};
