// Admin → Reportes: gráficos (Chart.js local), filtros que dependen entre
// sí, búsqueda de alumno con autocompletado, rango de fechas libre y
// calendario con detalle del día en el detalle del alumno.
// Requiere esc() de app.js; el calendario y el detalle del día, detalle-dia.js.
(function () {
  'use strict';

  const AZUL = '#3498DB';
  const AZUL_OSCURO = '#006397';
  const TINTA = '#071D3A';
  const GRIS = '#6C757D';
  const GRILLA = '#EEF1F4';

  const numero = new Intl.NumberFormat('es-AR', { maximumFractionDigits: 2, useGrouping: false });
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
    // Barras horizontales: el alto alcanza para todas las filas (cursos, materias).
    if (horizontal && lienzo.parentElement) {
      lienzo.parentElement.style.height = Math.max(220, etiquetas.length * 22 + 40) + 'px';
    }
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

  }

  // ── Rango de fechas libre: al cambiar una fecha, el período pasa a "Rango" ──
  function iniciarRango() {
    const periodo = byId('campo-periodo');
    ['fecha_desde', 'fecha_hasta'].forEach(function (id) {
      const campo = byId(id);
      if (campo && periodo) {
        campo.addEventListener('change', function () {
          // No se puede elegir una fecha que todavía no llegó: se corrige a hoy.
          if (campo.max && campo.value && campo.value > campo.max) campo.value = campo.max;
          periodo.value = 'personalizado';
        });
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

  // ── Filtros que dependen entre sí ──
  // - Año y curso no van juntos: el curso ya dice el año.
  // - El año limita la especialidad (1° a 3° Ciclo Básico; 4° a 7° las demás)
  //   y la especialidad limita los años y los cursos.
  // - Con una materia solo quedan año y especialidad (los de la materia).
  function iniciarReglasFiltros() {
    const anio = byId('filtro-anio');
    const esp = byId('filtro-especialidad');
    const curso = byId('filtro-curso');
    const materia = byId('filtro-materia');
    const alumnoTexto = byId('buscar-alumno');
    const alumnoId = byId('alumno_id');
    if (!anio || !esp || !curso || !materia) return;

    const opcion = function (select) { return select.options[select.selectedIndex] || null; };
    const esBasico = function (id) {
      const op = Array.prototype.find.call(esp.options, function (o) { return o.value === String(id); });
      return op ? op.dataset.basico === '1' : null;
    };
    function mostrar(op, visible) { op.hidden = !visible; op.disabled = !visible; }
    function limpiarSiOculta(select) {
      const op = opcion(select);
      if (op && op.value && op.disabled) select.value = '';
    }

    function aplicar(origen) {
      // Lo que se eligió completa a los demás.
      if (origen === 'materia' && materia.value) {
        const m = opcion(materia);
        if (m.dataset.anio) anio.value = m.dataset.anio;
        if (m.dataset.especialidad) esp.value = m.dataset.especialidad;
        else if (esp.value && esBasico(esp.value) === (Number(m.dataset.anio) >= 4)) esp.value = '';
      }
      if (origen === 'curso' && curso.value) esp.value = opcion(curso).dataset.especialidad || esp.value;

      const conMateria = Boolean(materia.value);
      // El año elegido o, con un curso, el año de ese curso.
      const a = Number(anio.value) || (curso.value ? Number(opcion(curso).dataset.anio) || 0 : 0);

      // Especialidad según el año.
      Array.prototype.forEach.call(esp.options, function (op) {
        if (!op.value) return;
        const basico = op.dataset.basico === '1';
        mostrar(op, !a || (a <= 3 ? basico : !basico));
      });
      limpiarSiOculta(esp);
      const e = esp.value;
      const eBasico = e ? esBasico(e) : null;

      // Años según la especialidad.
      Array.prototype.forEach.call(anio.options, function (op) {
        if (!op.value) return;
        const n = Number(op.value);
        mostrar(op, eBasico === null || (eBasico ? n <= 3 : n >= 4));
      });
      limpiarSiOculta(anio);

      // Cursos según la especialidad.
      Array.prototype.forEach.call(curso.options, function (op) {
        if (!op.value) return;
        mostrar(op, !e || op.dataset.especialidad === e);
      });
      limpiarSiOculta(curso);

      // Materias según el año y la especialidad.
      Array.prototype.forEach.call(materia.options, function (op) {
        if (!op.value) return;
        const mAnio = Number(op.dataset.anio) || 0;
        const mEsp = op.dataset.especialidad;
        const anioOk = !a || !mAnio || mAnio === a;
        let espOk = true;
        if (e) espOk = mEsp ? mEsp === e : (!mAnio || (mAnio >= 4) === !eBasico);
        mostrar(op, anioOk && espOk);
      });
      limpiarSiOculta(materia);

      // Año y curso no van juntos; con una materia, ni curso ni alumno.
      if (materia.value) { curso.value = ''; if (alumnoId) alumnoId.value = ''; if (alumnoTexto) alumnoTexto.value = ''; }
      if (anio.value) curso.value = '';
      if (curso.value) anio.value = '';
      curso.disabled = Boolean(anio.value) || Boolean(materia.value);
      anio.disabled = Boolean(curso.value);
      if (alumnoTexto) {
        alumnoTexto.disabled = Boolean(materia.value);
        alumnoTexto.placeholder = materia.value ? 'No se usa con una materia' : 'Apellido, nombre o DNI';
      }
      curso.title = curso.disabled ? (materia.value ? 'Con una materia no se elige curso' : 'Con un año elegido no se elige curso') : '';
      anio.title = anio.disabled ? 'Con un curso elegido no se elige año' : '';
      if (conMateria && !materia.value) aplicar('');
    }

    [['anio', anio], ['especialidad', esp], ['curso', curso], ['materia', materia]].forEach(function (par) {
      par[1].addEventListener('change', function () { aplicar(par[0]); });
    });
    window.addEventListener('pageshow', function () { aplicar(''); });
    aplicar('');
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
    iniciarReglasFiltros();
    if (window.REPORTES_DATOS) iniciarGraficos(window.REPORTES_DATOS);
    if (window.REPORTES_ALUMNO) iniciarAlumno(window.REPORTES_ALUMNO);
  });
})();
