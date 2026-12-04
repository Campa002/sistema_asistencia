// Admin → Reportes: gráficos (Chart.js local), búsqueda de alumno con
// autocompletado, rango de fechas libre, orden del ranking de cursos y
// calendario con detalle del día en el detalle del alumno.
// Requiere esc() de app.js; el calendario y el detalle del día, detalle-dia.js.
(function () {
  'use strict';

  const AZUL = '#3498DB';
  const AZUL_OSCURO = '#006397';
  const TINTA = '#071D3A';
  const GRIS = '#6C757D';
  const GRILLA = '#EEF1F4';
  // Escala secuencial de un solo tono (de claro a oscuro) para los tramos.
  const SECUENCIA = ['#AED6F1', '#5DADE2', '#2E86C1', '#1B4F72'];

  const numero = new Intl.NumberFormat('es-AR', { maximumFractionDigits: 2 });
  const fmt = function (v) { return v === null || v === undefined ? '-' : numero.format(v); };

  function byId(id) { return document.getElementById(id); }

  // ── Gráficos ──
  function opcionesBase(extra) {
    const base = {
      responsive: true,
      maintainAspectRatio: false,
      animation: false,
      plugins: {
        legend: { display: false },
        tooltip: { backgroundColor: TINTA, padding: 10, displayColors: false }
      },
      scales: {
        x: { grid: { color: GRILLA }, ticks: { color: GRIS }, border: { display: false } },
        y: { grid: { color: GRILLA }, ticks: { color: GRIS }, border: { display: false } }
      }
    };
    return Object.assign(base, extra || {});
  }

  function barras(id, etiquetas, valores, opciones) {
    const lienzo = byId(id);
    if (!lienzo) return;
    const o = opciones || {};
    const horizontal = Boolean(o.horizontal);
    const config = opcionesBase();
    config.indexAxis = horizontal ? 'y' : 'x';
    const valorEje = horizontal ? 'x' : 'y';
    config.scales[valorEje].beginAtZero = true;
    config.scales[valorEje].ticks.callback = function (v) { return fmt(v) + (o.sufijo || ''); };
    config.scales[horizontal ? 'y' : 'x'].grid.display = false;
    // Todas las etiquetas de categoría (cursos, materias), sin saltear ninguna.
    config.scales[horizontal ? 'y' : 'x'].ticks.autoSkip = false;
    config.plugins.tooltip.callbacks = {
      label: o.tooltip || function (ctx) { return fmt(ctx.raw) + (o.sufijo || ''); }
    };
    new Chart(lienzo, {
      type: 'bar',
      data: {
        labels: etiquetas,
        datasets: [{
          data: valores,
          backgroundColor: o.colores || AZUL,
          hoverBackgroundColor: o.colores || AZUL_OSCURO,
          borderRadius: 4,
          borderSkipped: 'start',
          maxBarThickness: horizontal ? 18 : 44,
          categoryPercentage: 0.8,
          barPercentage: 0.9
        }]
      },
      options: config
    });
  }

  function iniciarGraficos(d) {
    if (typeof Chart === 'undefined') return;
    Chart.defaults.font.family = getComputedStyle(document.body).fontFamily;
    Chart.defaults.font.size = 12;

    // Evolución del % de asistencia (línea; el eje no empieza en 0 para que se vean los cambios).
    const evo = byId('chart-evolucion');
    if (evo && d.evolucion.length) {
      const valores = d.evolucion.map(function (e) { return e.porcentaje; });
      const minimo = Math.min.apply(null, valores.filter(function (v) { return v !== null; }));
      const config = opcionesBase();
      config.scales.y.suggestedMin = Math.max(0, Math.floor(minimo - 2));
      config.scales.y.suggestedMax = 100;
      config.scales.y.ticks.callback = function (v) { return fmt(v) + '%'; };
      config.scales.x.grid.display = false;
      config.interaction = { mode: 'index', intersect: false };
      config.plugins.tooltip.callbacks = {
        label: function (ctx) {
          const e = d.evolucion[ctx.dataIndex];
          return ['Asistencia: ' + fmt(e.porcentaje) + '%', 'Faltas: ' + fmt(e.faltas)];
        }
      };
      new Chart(evo, {
        type: 'line',
        data: {
          labels: d.evolucion.map(function (e) { return e.etiqueta; }),
          datasets: [{
            data: valores,
            borderColor: AZUL_OSCURO,
            backgroundColor: 'rgba(52, 152, 219, 0.10)',
            fill: true,
            borderWidth: 2,
            pointRadius: d.evolucion.length > 40 ? 0 : 4,
            pointHoverRadius: 6,
            pointBackgroundColor: AZUL_OSCURO,
            pointBorderColor: '#FFFFFF',
            pointBorderWidth: 2,
            tension: 0.25
          }]
        },
        options: config
      });
    }

    barras('chart-cursos',
      d.cursos.map(function (c) { return c.etiqueta + ' ' + (c.especialidad || ''); }),
      d.cursos.map(function (c) { return c.ausentismo; }),
      { horizontal: true, sufijo: '%' });

    barras('chart-materias',
      d.materias.map(function (m) { return m.materia; }),
      d.materias.map(function (m) { return m.faltas; }),
      {
        horizontal: true,
        tooltip: function (ctx) {
          const m = d.materias[ctx.dataIndex];
          return [fmt(m.faltas) + ' faltas en ' + fmt(m.clases) + ' clases', 'Asistencia: ' + fmt(m.porcentaje) + '%'];
        }
      });

    barras('chart-dias',
      d.dias.map(function (x) { return x.dia; }),
      d.dias.map(function (x) { return x.promedio; }),
      {
        tooltip: function (ctx) {
          const x = d.dias[ctx.dataIndex];
          return [fmt(x.promedio) + ' faltas por día de clase', fmt(x.faltas) + ' faltas en ' + x.dias + ' días'];
        }
      });

    barras('chart-turnos',
      ['Turno principal', 'Contraturno'],
      [d.turnos.principal.faltas, d.turnos.contraturno.faltas],
      {
        tooltip: function (ctx) {
          const t = ctx.dataIndex === 0 ? d.turnos.principal : d.turnos.contraturno;
          return [fmt(t.faltas) + ' faltas', fmt(t.jornadas) + ' jornadas con toma'];
        }
      });

    barras('chart-tramos',
      d.tramos.map(function (t) { return t.tramo + ' faltas'; }),
      d.tramos.map(function (t) { return t.alumnos; }),
      {
        colores: d.tramos.map(function (_, i) { return SECUENCIA[Math.min(i, SECUENCIA.length - 1)]; }),
        tooltip: function (ctx) { return fmt(ctx.raw) + (ctx.raw === 1 ? ' alumno' : ' alumnos'); }
      });
  }

  // ── Rango de fechas libre: al cambiar una fecha, el período pasa a "Rango" ──
  function iniciarRango() {
    const periodo = byId('campo-periodo');
    ['fecha_desde', 'fecha_hasta'].forEach(function (id) {
      const campo = byId(id);
      if (campo && periodo) {
        campo.addEventListener('change', function () { periodo.value = 'personalizado'; });
      }
    });
  }

  // ── URL limpia: no manda filtros vacíos ni fechas que no son de un rango ──
  function iniciarEnvio() {
    const form = byId('form-filtros');
    const periodo = byId('campo-periodo');
    if (!form || !periodo) return;
    form.addEventListener('submit', function () {
      Array.prototype.forEach.call(form.elements, function (campo) {
        if (!campo.name) return;
        const fecha = campo.name === 'fecha_desde' || campo.name === 'fecha_hasta';
        if (campo.value === '' || (fecha && periodo.value !== 'personalizado')) campo.disabled = true;
      });
    });
    // Al volver con "atrás", los campos tienen que estar habilitados.
    window.addEventListener('pageshow', function () {
      Array.prototype.forEach.call(form.elements, function (campo) { campo.disabled = false; });
    });
  }

  // ── Búsqueda de alumno con autocompletado ──
  function iniciarBuscador() {
    const campo = byId('buscar-alumno');
    const oculto = byId('alumno_id');
    const lista = byId('sugerencias-alumno');
    const form = byId('form-filtros');
    if (!campo || !oculto || !lista || !form) return;

    let resultados = [];
    let activo = -1;
    let temporizador = null;
    let pedido = 0;

    function cerrar() {
      lista.hidden = true;
      lista.innerHTML = '';
      campo.setAttribute('aria-expanded', 'false');
      campo.removeAttribute('aria-activedescendant');
      activo = -1;
    }

    function marcar(i) {
      activo = i;
      Array.prototype.forEach.call(lista.children, function (li, j) {
        li.setAttribute('aria-selected', j === i ? 'true' : 'false');
      });
      if (i >= 0) campo.setAttribute('aria-activedescendant', 'sugerencia-' + i);
    }

    function elegir(i) {
      const a = resultados[i];
      if (!a) return;
      oculto.value = a.id;
      campo.value = a.apellido + ', ' + a.nombre;
      cerrar();
      form.submit();
    }

    function mostrar(datos) {
      resultados = datos;
      if (!datos.length) {
        lista.innerHTML = '<li class="texto-gris" aria-disabled="true">Sin coincidencias</li>';
      } else {
        lista.innerHTML = datos.map(function (a, i) {
          return '<li role="option" id="sugerencia-' + i + '" data-i="' + i + '" aria-selected="false">' +
            esc(a.apellido + ', ' + a.nombre) +
            '<small>' + esc(a.anio + '° ' + a.division + '° · ' + (a.especialidad || '')) + (a.dni ? ' · DNI ' + esc(a.dni) : '') + '</small></li>';
        }).join('');
      }
      lista.hidden = false;
      campo.setAttribute('aria-expanded', 'true');
      activo = -1;
    }

    campo.addEventListener('input', function () {
      oculto.value = '';
      clearTimeout(temporizador);
      const texto = campo.value.trim();
      if (texto.length < 2) { cerrar(); return; }
      temporizador = setTimeout(function () {
        const numeroPedido = ++pedido;
        fetch('index.php?page=admin/reportes/autocomplete_alumnos&search=' + encodeURIComponent(texto), { credentials: 'same-origin' })
          .then(function (r) { return r.json(); })
          .then(function (datos) { if (numeroPedido === pedido) mostrar(Array.isArray(datos) ? datos : []); })
          .catch(cerrar);
      }, 250);
    });

    campo.addEventListener('keydown', function (ev) {
      if (lista.hidden || !resultados.length) return;
      if (ev.key === 'ArrowDown') { ev.preventDefault(); marcar(Math.min(activo + 1, resultados.length - 1)); }
      else if (ev.key === 'ArrowUp') { ev.preventDefault(); marcar(Math.max(activo - 1, 0)); }
      else if (ev.key === 'Enter' && activo >= 0) { ev.preventDefault(); elegir(activo); }
      else if (ev.key === 'Escape') { cerrar(); }
    });

    lista.addEventListener('mousedown', function (ev) {
      const li = ev.target.closest('li[data-i]');
      if (li) { ev.preventDefault(); elegir(Number(li.dataset.i)); }
    });

    campo.addEventListener('blur', function () { setTimeout(cerrar, 150); });
  }

  // ── Tablas que se ordenan en el navegador (ranking de cursos) ──
  function iniciarOrden() {
    document.querySelectorAll('.tabla-ordenable').forEach(function (tabla) {
      const cuerpo = tabla.tBodies[0];
      tabla.querySelectorAll('thead th').forEach(function (th, col) {
        const boton = th.querySelector('button');
        if (!boton) return;
        boton.addEventListener('click', function () {
          const actual = th.getAttribute('aria-sort');
          const dir = actual === 'descending' ? 'ascending' : (actual === 'ascending' ? 'descending' : (th.dataset.tipo === 'numero' ? 'descending' : 'ascending'));
          tabla.querySelectorAll('thead th').forEach(function (otro) {
            otro.removeAttribute('aria-sort');
            const b = otro.querySelector('button');
            if (b) b.textContent = b.textContent.replace(/ [▲▼]$/, '');
          });
          th.setAttribute('aria-sort', dir);
          boton.textContent += dir === 'ascending' ? ' ▲' : ' ▼';
          const valor = function (fila) {
            const celda = fila.cells[col];
            const v = celda.dataset.valor !== undefined ? celda.dataset.valor : celda.textContent.trim();
            return th.dataset.tipo === 'numero' ? parseFloat(v) || 0 : v;
          };
          const filas = Array.prototype.slice.call(cuerpo.rows);
          filas.sort(function (a, b) {
            const va = valor(a);
            const vb = valor(b);
            const cmp = typeof va === 'number' ? va - vb : String(va).localeCompare(String(vb), 'es', { numeric: true });
            return dir === 'ascending' ? cmp : -cmp;
          });
          filas.forEach(function (f) { cuerpo.appendChild(f); });
        });
      });
    });
  }

  // ── Detalle del alumno: calendario y detalle del día ──
  function iniciarAlumno(alumno) {
    const titulo = byId('calendario-reportes-titulo');
    const cuerpo = byId('calendario-reportes-body');
    if (!titulo || !cuerpo || !window.CalendarioMes) return;

    function mostrarDia(fecha) {
      const destino = byId('detalle-dia-cuerpo');
      destino.innerHTML = '<div class="texto-gris">Cargando…</div>';
      DetalleDiaVista.cargar('index.php?page=admin/reportes/detalle_dia&alumno_id=' + encodeURIComponent(alumno.id) + '&fecha=' + encodeURIComponent(fecha))
        .then(function (dia) {
          byId('detalle-dia-titulo').textContent = DetalleDiaVista.titulo(dia);
          byId('detalle-dia-falta').textContent = DetalleDiaVista.textoFalta(dia);
          destino.innerHTML = DetalleDiaVista.cuerpo(dia);
          if (window.innerWidth <= 1100) byId('detalle-dia').scrollIntoView({ behavior: 'smooth', block: 'start' });
        })
        .catch(function (e) {
          destino.innerHTML = '<div class="texto-gris">' + esc(e.message || 'No se pudo cargar el día.') + '</div>';
        });
    }

    const calendario = CalendarioMes({ titulo: titulo, cuerpo: cuerpo, datos: alumno.calendario, alElegir: mostrarDia });
    byId('calendario-anterior').addEventListener('click', function () { calendario.mover(-1); });
    byId('calendario-siguiente').addEventListener('click', function () { calendario.mover(1); });
  }

  document.addEventListener('DOMContentLoaded', function () {
    iniciarRango();
    iniciarEnvio();
    iniciarBuscador();
    iniciarOrden();
    if (window.REPORTES_DATOS) iniciarGraficos(window.REPORTES_DATOS);
    if (window.REPORTES_ALUMNO) iniciarAlumno(window.REPORTES_ALUMNO);
  });
})();
