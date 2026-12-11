// ─── SISTEMA DE NOTIFICACIONES (TOASTS) ───
// Reemplaza alert()/confirm() del navegador ("localhost dice") por un
// sistema visual propio, integrado al diseño (ver #toast-container en
// preceptor.php y los estilos .toast en preceptor.css).
function showToast(message, type) {
  type = type || 'info';
  const container = document.getElementById('toast-container');
  if (!container) {
    // Fallback defensivo: si por algún motivo el contenedor no está en el
    // DOM, no rompemos el flujo silenciosamente.
    console.warn('Toast:', type, message);
    return;
  }

  // Íconos dibujados (SVG), sin emojis
  const iconos = { success: '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>', error: '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>', warning: '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>', info: '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>' };

  const toast = document.createElement('div');
  toast.className = 'toast toast-' + type;
  toast.innerHTML =
    '<span class="toast-icon">' + (iconos[type] || iconos.info) + '</span>' +
    '<span class="toast-msg"></span>' +
    '<button type="button" class="toast-close" aria-label="Cerrar">&times;</button>';
  toast.querySelector('.toast-msg').textContent = message;

  function cerrar() {
    toast.classList.remove('toast-in');
    toast.classList.add('toast-out');
    setTimeout(function () { toast.remove(); }, 200);
  }

  toast.querySelector('.toast-close').addEventListener('click', cerrar);
  container.appendChild(toast);
  requestAnimationFrame(function () { toast.classList.add('toast-in'); });
  setTimeout(cerrar, 4500);
}

// ─── MENÚ LATERAL (views/layouts/sidebar.php) ───
// En celular se abre con el botón de menú y se cierra al elegir una sección.
function abrirSidebarPreceptor() {
  if (typeof toggleSidebar === 'function' && !document.querySelector('.sidebar.open')) toggleSidebar();
}

function cerrarSidebarPreceptor() {
  if (typeof cerrarMenuLateral === 'function') cerrarMenuLateral();
}

function toggleSidebarPreceptor() {
  if (typeof toggleSidebar === 'function') toggleSidebar();
}

document.addEventListener('keydown', function (event) {
  if (event.key === 'Escape') {
    cerrarSidebarPreceptor();
    cerrarModalDetalle();
    cerrarModalNuevoMensaje();
    cerrarModalAusencia();
  }
});

window.addEventListener('resize', function () {
  if (window.innerWidth > 900) {
    cerrarSidebarPreceptor();
  }
});

// ─── DATOS ───
// Provistos por el servidor (ver preceptor.php -> window.SERVER_DATA),
// generados por PreceptorController::portalData() a partir de la BD real
// (preceptor_cursos, alumno_cursos, registros_asistencia, mensajes, etc).
const SD = window.SERVER_DATA || { cursos: [], alumnos: [], historial: [], msgs: [], bloques: {}, horariosPorCurso: {}, csrfToken: '' };

const coursesData = SD.cursos;
const studentsData = SD.alumnos;
const histData = SD.historial;
const msgsData = SD.msgs;
const bloquesInstitucionales = SD.bloques;
const horariosPorCurso = SD.horariosPorCurso || {};

let activeMsg = null;
let alumnosPage_ = 0;

// Estado de la pantalla "Tomar Asistencia": curso actualmente seleccionado y
// la opción de materia/horario real elegida en el select (ver
// renderModuloSelect/onTomarModuloChange). null mientras no hay nada elegido
// todavía o el día no tiene clases para ese curso.
let tomarCursoId = null;
let tomarOpciones = [];
let tomarOpcionElegida = null;
// Toma ya guardada de la clase elegida (curso + materia + fecha): su id, o
// null si todavía no se tomó. Con una toma guardada el botón dice "Guardar
// cambios" y se edita ese mismo registro.
let tomaRegistroId = null;
let tomaEditable = true;
let tomaPedido = 0; // descarta respuestas viejas si se cambia de clase rápido

const PER_PAGE = 10;

// esc(), csrfToken() y postJSON() vienen de app.js.

// ─── LLEGADAS TARDE ───
// Una llegada tarde es siempre "Llegada tarde", con la hora en que llegó.
function horaActualArgentina() {
  return new Date().toLocaleTimeString('es-AR', { timeZone: 'America/Argentina/Buenos_Aires', hour: '2-digit', minute: '2-digit', hour12: false });
}

function minutosEntre(horaInicio, horaLlegada) {
  if (!horaInicio || !horaLlegada) return null;
  const a = horaInicio.split(':').map(Number);
  const b = horaLlegada.split(':').map(Number);
  if (a.length < 2 || b.length < 2 || a.some(isNaN) || b.some(isNaN)) return null;
  return Math.max(0, (b[0] * 60 + b[1]) - (a[0] * 60 + a[1]));
}

// Botones de estado de un alumno (toma y edición). 'j' (justificado) no
// se puede elegir a mano: solo se muestra.
function botonesEstado(estadoActual, onclickFn, index) {
  const opciones = [
    ['p', 'P', 'Presente'], ['a', 'A', 'Ausente'], ['t', 'T', 'Llegada tarde'],
    ['ra', 'RA', 'Retirado anticipado']
  ];
  let html = opciones.map(function (o) {
    return '<button type="button" class="attend-btn ' + (estadoActual === o[0] ? 'active-' + o[0] : '') + '" title="' + o[2] + '" onclick="' + onclickFn + '(' + index + ', \'' + o[0] + '\')">' + o[1] + '</button>';
  }).join('');
  if (estadoActual === 'j') {
    html += '<span class="attend-tag-j" title="Justificado: se cambia solo desde Justificaciones">J</span>';
  }
  return html;
}

function campoHoraLlegada(estado, hora, onchangeFn, index, horaInicio) {
  if (estado !== 't') return '';
  const min = minutosEntre(horaInicio, hora);
  return '<div class="attend-llegada">' +
    '<label>Llegó a las <input type="time" value="' + esc(hora || '') + '" onchange="' + onchangeFn + '(' + index + ', this.value)"></label>' +
    '<span class="attend-llegada-info">' + (min === null ? '' : min + ' min tarde') + '</span>' +
    '</div>';
}

let attendData = [];
let filteredAlumnos = [...studentsData];
let filteredHistorial = [...histData];
const contactosData = SD.contactos || [];
let justificacionesData = SD.justificaciones || [];

// Estado del modal "Ver Detalle" / "Editar" de un registro de Historial.
let detalleModalData = null; // { registroId, curso, materia, fecha, turno, editable, alumnos: [...] }
let detalleModalEditando = false;

// ─── NAVEGACIÓN ───
function showView(name) {
  cerrarSidebarPreceptor();

  document
    .querySelectorAll('.view')
    .forEach(function (view) {
      view.classList.remove('active');
    });

  document
    .querySelectorAll('.nav-item')
    .forEach(function (nav) {
      nav.classList.remove('active');
    });

  const view = document.getElementById(
    'view-' + name
  );

  if (!view) {
    console.error(
      'No existe la vista:',
      name
    );
    return;
  }

  view.classList.add('active');

  const navEl = document.getElementById(
    'nav-' + name
  );

  if (navEl) {
    navEl.classList.add('active');
  }

  if (name === 'asistencia') {
    renderCourses();
  }

  if (name === 'alumnos') {
    renderAlumnos();
  }

  if (name === 'historial') {
    renderHistorial();
  }

  if (name === 'mensajes') {
    renderMsgs();
  }

  if (name === 'justificaciones') {
    renderJustificaciones();
  }

  if (name === 'notificaciones') {
    Notificaciones.mostrarPantalla();
  }

  const main = document.querySelector(
    '#preceptor-portal-root .main'
  );

  if (main) {
    main.scrollTo({
      top: 0,
      behavior: 'auto'
    });
  }
}

// ─── PANEL: CURSOS A CARGO ───
// Tabla del Inicio con las materias de hoy de cada curso y su estado. Se
// vuelve a dibujar al guardar una toma (aplicarGuardado).
function renderPanelCursos() {
  const tbody = document.getElementById('panel-cursos-tbody');
  if (!tbody) return;
  if (coursesData.length === 0) {
    tbody.innerHTML = '<tr><td colspan="3" style="text-align:center;color:var(--gray-400)">No tenés cursos asignados actualmente.</td></tr>';
    return;
  }
  tbody.innerHTML = coursesData.map(function (c) {
    const modulos = c.modulosHoy || [];
    const materias = modulos.length === 0
      ? '<span class="status-badge inactive">Sin clases hoy</span>'
      : modulos.map(function (m) {
          const badge = m.status === 'completa'
            ? '<span class="status-badge active">Completa</span>'
            : m.status === 'no_habilitado'
              ? '<span class="status-badge inactive">Aún no habilitada</span>'
              : '<span class="status-badge pending">Pendiente</span>';
          return '<div style="margin-bottom:4px">' + badge + ' ' + esc(m.materiaNombre) + ' (' + esc(m.horario) + ')</div>';
        }).join('');
    const hayPendiente = modulos.some(function (m) { return m.status === 'pendiente'; });
    const accion = hayPendiente
      ? '<span class="card-action-btn" onclick="openTomarAsistencia(' + c.id + ')">Tomar</span>'
      : modulos.length > 0
        ? '<span class="card-action-btn" onclick="irAHistorialDeCurso(' + esc(JSON.stringify(c.name)) + ')">Ver / Editar</span>'
        : '<span style="color:var(--gray-400);font-size:12px">—</span>';
    return '<tr><td>' + esc(c.name) + ' — ' + esc(c.spec) + '</td><td>' + materias + '</td><td>' + accion + '</td></tr>';
  }).join('');
}

// ─── CURSOS ───
function renderCourses(filter = '') {
  const grid = document.getElementById(
    'courses-grid'
  );

  if (!grid) {
    return;
  }

  const normalizedFilter = filter
    .trim()
    .toLowerCase();

  const filtered = coursesData.filter(
    function (course) {
      const content = [
        course.name,
        course.spec,
        course.turno
      ]
        .join(' ')
        .toLowerCase();

      return content.includes(
        normalizedFilter
      );
    }
  );

  grid.innerHTML = filtered
    .map(function (course) {
      const modulos = course.modulosHoy || [];

      const badge = modulos.length === 0
        ? '<span class="status-badge inactive">Sin clases hoy</span>'
        : course.status === 'completa'
          ? '<span class="status-badge active">● Completa</span>'
          : course.status === 'parcial'
            ? '<span class="status-badge pending">● Parcial</span>'
            : '<span class="status-badge danger">● Pendiente</span>';

      // Una fila por CADA materia/módulo agendado hoy, con su propio estado
      // y su propia acción — antes había un único estado/acción para todo
      // el curso, así que Química completada ocultaba que Historia seguía
      // pendiente (o viceversa).
      const filasModulos = modulos.length === 0
        ? '<div class="course-modulo-row" style="color:var(--gray-400);font-size:12px">No hay materias agendadas hoy para este curso.</div>'
        : modulos.map(function (m) {
            const badgeModulo = m.status === 'completa'
              ? '<span class="status-badge active">Completa</span>'
              : m.status === 'no_habilitado'
                ? '<span class="status-badge inactive">Aún no habilitada</span>'
                : '<span class="status-badge pending">Pendiente</span>';

            const accionModulo = m.status === 'completa'
              ? `<span class="card-action-btn" onclick="openTomarAsistencia(${course.id}, ${m.materiaId})">Editar →</span>`
              : m.status === 'no_habilitado'
                ? `<span style="color:var(--gray-400);font-size:12px">Se habilita a las ${esc(m.horario.split(' - ')[0])}</span>`
                : `<span class="card-action-btn" onclick="openTomarAsistencia(${course.id}, ${m.materiaId})">Tomar →</span>`;

            return `
              <div class="course-modulo-row">
                <div>
                  ${badgeModulo}
                  <span class="course-modulo-nombre">${esc(m.materiaNombre)}</span>
                  <span class="course-modulo-horario">${esc(m.horario)}</span>
                </div>
                ${accionModulo}
              </div>
            `;
          }).join('');

      const footerLeft = course.updated
        ? `
          <span class="course-updated">
            Actualizado: ${esc(course.updated)}
          </span>
        `
        : `
          <span class="course-updated">
            ${modulos.length === 0 ? 'Sin clases hoy' : 'Sin registrar todavía'}
          </span>
        `;

      return `
        <div class="course-card">
          <div class="course-card-header">
            <div
              class="course-card-icon ${
                course.status === 'completa' ? '' : 'dark'
              }"
            >
              <svg
                width="22"
                height="22"
                viewBox="0 0 24 24"
                fill="none"
                stroke="currentColor"
                stroke-width="2"
              >
                <path
                  d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"
                />
                <circle cx="9" cy="7" r="4"/>
                <path
                  d="M23 21v-2a4 4 0 0 0-3-3.87"
                />
                <path
                  d="M16 3.13a4 4 0 0 1 0 7.75"
                />
              </svg>
            </div>

            ${badge}
          </div>

          <div class="course-name">
            ${esc(course.name)}
          </div>

          <div class="course-meta">
            ${esc(course.turno)} •
            ${esc(course.alumnos)} ALUMNOS
          </div>

          <div class="course-ciclo">
            ${esc(course.diasConClase)} días con clase •
            ${course.asistencia === null ? 'sin tomas' : esc(numeroAR(course.asistencia)) + '% de asistencia'}
          </div>

          <div class="course-modulos">
            ${filasModulos}
          </div>

          <div class="course-footer">
            ${footerLeft}
          </div>
        </div>
      `;
    })
    .join('');
}

function filterCourses(value) {
  renderCourses(value);
}

// Navega a Historial filtrado por el curso (enlaces "Ver / Editar" del
// panel): selecciona ese curso en el filtro y limpia los demás.
function irAHistorialDeCurso(nombreCurso) {
  showView('historial');

  document.querySelectorAll('.nav-item').forEach(function (nav) {
    nav.classList.remove('active');
  });
  const nav = document.getElementById('nav-historial');
  if (nav) nav.classList.add('active');

  const curso = coursesData.find(function (c) { return c.name === nombreCurso; });
  limpiarCamposHistorial();
  const select = document.getElementById('hist-f-curso');
  if (select && curso) select.value = String(curso.id);
  aplicarFiltrosHistorial();
}

// ─── HISTORIAL: filtros ───
// Los filtros (curso/división, horario, turno, fecha y materia) se aplican
// en el servidor sobre todo el ciclo lectivo, de a HISTORIAL_POR_PAGINA
// registros con "Ver más registros".
let histPagina = 1;
let histTotal = typeof SD.historialTotal === 'number' ? SD.historialTotal : histData.length;
let histTimer = null;
let histPeticion = 0;

function valorCampo(id) {
  const el = document.getElementById(id);
  return el ? el.value.trim() : '';
}

function filtrosHistorial() {
  return {
    curso_id: valorCampo('hist-f-curso'),
    horario: valorCampo('hist-f-horario'),
    turno: valorCampo('hist-f-turno'),
    fecha: valorCampo('hist-f-fecha'),
    materia: valorCampo('hist-search'),
  };
}

function aplicarFiltrosHistorial(pagina) {
  pagina = pagina || 1;
  const params = new URLSearchParams({ page: 'preceptor/historial_ajax', pagina: String(pagina) });
  const filtros = filtrosHistorial();
  Object.keys(filtros).forEach(function (k) { if (filtros[k]) params.set(k, filtros[k]); });

  const peticion = ++histPeticion;
  const list = document.getElementById('hist-list');
  if (list && pagina === 1) list.setAttribute('aria-busy', 'true');

  fetch('index.php?' + params.toString())
    .then(function (r) { return r.json(); })
    .then(function (data) {
      if (peticion !== histPeticion) return; // llegó una respuesta más nueva
      if (!data.ok) throw new Error(data.error || 'No se pudo cargar el historial.');
      if (pagina === 1) histData.length = 0;
      data.items.forEach(function (it) { histData.push(it); });
      histPagina = data.pagina;
      histTotal = data.total;
      filteredHistorial = histData.slice();
      renderHistorial();
    })
    .catch(function (err) {
      if (peticion !== histPeticion) return;
      if (typeof showToast === 'function') showToast(err.message || 'No se pudo cargar el historial.', 'error');
    })
    .finally(function () {
      if (list && peticion === histPeticion) list.removeAttribute('aria-busy');
    });
}

// Búsqueda por materia: espera a que se termine de escribir.
function filterHistorial() {
  clearTimeout(histTimer);
  histTimer = setTimeout(function () { aplicarFiltrosHistorial(); }, 300);
}

function verMasHistorial() {
  aplicarFiltrosHistorial(histPagina + 1);
}

function limpiarCamposHistorial() {
  ['hist-f-curso', 'hist-f-horario', 'hist-f-turno', 'hist-f-fecha', 'hist-search'].forEach(function (id) {
    const el = document.getElementById(id);
    if (el) el.value = '';
  });
}

function limpiarFiltrosHistorial() {
  limpiarCamposHistorial();
  aplicarFiltrosHistorial();
}

// ─── TOMAR ASISTENCIA ───
function openTomarAsistencia(courseId, materiaIdPreferida) {
  const course = coursesData.find(
    function (c) { return c.id === courseId; }
  );

  const courseElement = document.getElementById(
    'tomar-course'
  );

  if (courseElement) {
    courseElement.textContent = course
      ? course.name + ' – ' + course.spec
      : '';
  }

  tomarCursoId = courseId;

  // Roster real del curso seleccionado (antes usaba siempre la misma
  // lista de ejemplo sin importar el curso).
  attendData = studentsData
    .filter(function (student) {
      return student.courseId === courseId;
    })
    .map(function (student) {
      return { ...student, estado: null, horaLlegada: '', retiro: null, retiroEditado: false };
    });

  const fechaInput = document.getElementById('tomar-fecha');
  if (fechaInput) fechaInput.value = fechaDeHoyArgentina();

  renderModuloSelect();
  // Si se abrió desde un módulo puntual (ej. "Tomar →" de Historia en la
  // tarjeta del curso), preseleccionar esa materia; si no, la primera de
  // hoy que todavía está pendiente.
  if (!materiaIdPreferida && course) {
    const pendiente = (course.modulosHoy || []).find(function (m) { return m.status === 'pendiente'; });
    if (pendiente) materiaIdPreferida = pendiente.materiaId;
  }
  if (materiaIdPreferida) {
    seleccionarModuloPorMateria(materiaIdPreferida);
  }
  cargarTomaGuardada();
  showView('tomar');

  const nav = document.getElementById(
    'nav-asistencia'
  );

  if (nav) {
    nav.classList.add('active');
  }
}

function seleccionarModuloPorMateria(materiaId) {
  const idx = tomarOpciones.findIndex(function (o) { return o.materiaId === materiaId; });
  if (idx === -1) return;

  const select = document.getElementById('tomar-modulo');
  if (select) select.selectedIndex = idx;
  tomarOpcionElegida = tomarOpciones[idx];
}

// Fecha de hoy en formato YYYY-MM-DD (hora de Argentina). La toma acepta
// hoy o un día anterior del ciclo lectivo, nunca uno futuro: el calendario
// (#tomar-fecha) tiene max = hoy y el servidor lo vuelve a validar
// (PreceptorController::guardarAsistenciaAjax).
function fechaDeHoyArgentina() {
  return SD.hoy || new Date().toLocaleDateString('en-CA', { timeZone: 'America/Argentina/Buenos_Aires' });
}

// Hora actual "HH:MM" en Argentina (para no ofrecer clases de hoy que
// todavía no empezaron; el servidor lo vuelve a validar).
function horaActualArgentina() {
  return new Date().toLocaleTimeString('en-GB', { timeZone: 'America/Argentina/Buenos_Aires', hour: '2-digit', minute: '2-digit', hour12: false });
}

// Fecha elegida en el calendario, acotada a [inicio del ciclo, hoy].
function fechaTomaElegida() {
  const input = document.getElementById('tomar-fecha');
  const hoy = fechaDeHoyArgentina();
  let fecha = input && input.value ? input.value : hoy;
  if (fecha > hoy) fecha = hoy;
  if (input && input.min && fecha < input.min) fecha = input.min;
  if (input && input.value !== fecha) input.value = fecha;
  return fecha;
}

// Carga las marcas de la clase elegida si ya tiene asistencia guardada
// (para editarlas); si no, deja la planilla en blanco.
function cargarTomaGuardada() {
  tomaRegistroId = null;
  tomaEditable = true;
  attendData.forEach(function (s) { s.estado = null; s.horaLlegada = ''; s.retiro = null; s.retiroEditado = false; });
  actualizarBotonGuardar();
  renderAttendTable();
  if (!tomarOpcionElegida || !tomarCursoId) return;

  const pedido = ++tomaPedido;
  const params = new URLSearchParams({
    page: 'preceptor/toma_guardada_ajax',
    curso_id: tomarCursoId,
    materia_id: tomarOpcionElegida.materiaId,
    fecha: fechaTomaElegida()
  });
  fetch('index.php?' + params.toString())
    .then(function (r) { return r.json(); })
    .then(function (data) {
      if (pedido !== tomaPedido) return;
      if (!data.ok) {
        showToast(data.error || 'No se pudo cargar la asistencia guardada.', 'error');
        return;
      }
      aplicarTomaGuardada(data);
    })
    .catch(function () {
      if (pedido === tomaPedido) showToast('No se pudo cargar la asistencia guardada. Verificá tu conexión.', 'error');
    });
}

function aplicarTomaGuardada(data) {
  tomaRegistroId = data.registroId || null;
  tomaEditable = data.registroId ? data.editable !== false : true;
  const porId = {};
  (data.alumnos || []).forEach(function (a) { porId[a.id] = a; });
  attendData.forEach(function (s) {
    const a = porId[s.id];
    s.estado = a ? a.estado : null;
    s.horaLlegada = a ? (a.horaLlegada || '') : '';
    s.retiro = a ? (a.retiro || null) : null;
    s.retiroEditado = false;
  });
  actualizarBotonGuardar();
  renderAttendTable();
  if (tomaRegistroId && !tomaEditable) {
    showToast('Esta toma está anulada: no se puede editar.', 'warning');
  }
}

function actualizarBotonGuardar() {
  const texto = document.getElementById('btn-guardar-asistencia-texto');
  if (texto) texto.textContent = tomaRegistroId ? 'Guardar cambios' : 'Guardar asistencia';
  const btn = document.getElementById('btn-guardar-asistencia');
  if (btn) btn.disabled = !tomarOpcionElegida || !tomaEditable;
}

function diaSemanaDeFecha(fechaStr) {
  // 1=Lunes ... 7=Domingo (igual convención que asignaciones_materias.dia_semana)
  const partes = fechaStr.split('-').map(Number);
  const fecha = new Date(partes[0], partes[1] - 1, partes[2]);
  const dow = fecha.getDay(); // 0=Domingo..6=Sábado
  return dow === 0 ? 7 : dow;
}

// Opciones reales de materia/horario para el curso y la fecha elegidos,
// tomadas de asignaciones_materias (vía SD.horariosPorCurso) — ya no se
// arma a partir de los bloques institucionales genéricos, para que la toma
// quede asociada a la materia realmente agendada ese día.
function renderModuloSelect() {
  const select = document.getElementById('tomar-modulo');
  if (!select) return;

  const fecha = fechaTomaElegida();
  const diaSemana = diaSemanaDeFecha(fecha);

  // Hoy solo se ofrecen las clases que ya empezaron; un día anterior, todas.
  const esHoy = fecha === fechaDeHoyArgentina();
  const ahora = horaActualArgentina();
  const horario = horariosPorCurso[tomarCursoId] || [];
  const delDia = horario.filter(function (h) { return h.diaSemana === diaSemana; });
  tomarOpciones = delDia
    .filter(function (h) { return !esHoy || h.horaInicio.slice(0, 5) <= ahora; })
    .sort(function (a, b) { return a.horaInicio.localeCompare(b.horaInicio); });

  const guardarBtn = document.getElementById('btn-guardar-asistencia');

  if (tomarOpciones.length === 0) {
    select.innerHTML = delDia.length
      ? '<option>Todavía no empezó ninguna clase hoy</option>'
      : '<option>Sin clases programadas para esta fecha</option>';
    tomarOpcionElegida = null;
    if (guardarBtn) guardarBtn.disabled = true;
    return;
  }

  select.innerHTML = tomarOpciones
    .map(function (h, i) {
      return `<option value="${i}">${esc(h.materiaNombre)} (${esc(h.horaInicio)} – ${esc(h.horaFin)})</option>`;
    })
    .join('');

  select.selectedIndex = 0;
  tomarOpcionElegida = tomarOpciones[0];
  if (guardarBtn) guardarBtn.disabled = false;
}

function onTomarModuloChange() {
  const select = document.getElementById('tomar-modulo');
  if (!select) return;
  const idx = parseInt(select.value, 10);
  tomarOpcionElegida = Number.isInteger(idx) ? tomarOpciones[idx] : null;
  cargarTomaGuardada();
}

function onTomarFechaChange() {
  renderModuloSelect();
  cargarTomaGuardada();
}

function renderAttendTable() {
  const tbody = document.getElementById(
    'attend-tbody'
  );

  if (!tbody) {
    return;
  }

  const horaInicioClase = tomarOpcionElegida ? tomarOpcionElegida.horaInicio : '';
  tbody.innerHTML = attendData
    .map(function (student, index) {
      return `
        <tr>
          <td>
            <div class="student-name">${esc(student.last)}, ${esc(student.first)}</div>
            <div class="student-dni">DNI: ${esc(student.dni || '—')}</div>
          </td>
          <td>
            <div class="attend-btns">${botonesEstado(student.estado, 'setEstado', index)}</div>
            ${campoHoraLlegada(student.estado, student.horaLlegada, 'setHoraLlegada', index, horaInicioClase)}
            ${infoRetiro(student, 'setEstado', index)}
          </td>
        </tr>
      `;
    })
    .join('');

  updateCounts();
}

function setEstado(index, estado) {
  if (estado === 'ra') {
    const alumno = attendData[index];
    const op = tomarOpcionElegida;
    abrirModalRetiro(alumno, alumno.last + ', ' + alumno.first,
      op ? op.materiaNombre + ' (' + op.horaInicio + ' - ' + op.horaFin + ')' : '',
      op ? op.horaInicio : '', fechaTomaElegida(), function (retiro) {
        alumno.estado = 'ra';
        alumno.retiro = retiro;
        alumno.retiroEditado = true;
        renderAttendTable();
      });
    return;
  }
  attendData[index].estado =
    attendData[index].estado === estado
      ? null
      : estado;

  // Al marcar llegada tarde se propone la hora actual (la toma se hace en
  // el momento); el preceptor la puede corregir.
  if (attendData[index].estado === 't' && !attendData[index].horaLlegada) {
    attendData[index].horaLlegada = horaActualArgentina();
  }

  renderAttendTable();
}

function setHoraLlegada(index, hora) {
  attendData[index].horaLlegada = hora;
  renderAttendTable();
}

function updateCounts() {
  const presentCount = attendData.filter(
    function (student) {
      return student.estado === 'p';
    }
  ).length;

  const absentCount = attendData.filter(
    function (student) {
      return student.estado === 'a';
    }
  ).length;

  const lateCount = attendData.filter(
    function (student) {
      return student.estado === 't';
    }
  ).length;

  const earlyCount = attendData.filter(
    function (student) {
      return student.estado === 'ra';
    }
  ).length;

  const presentElement =
    document.getElementById('cnt-p');

  const absentElement =
    document.getElementById('cnt-a');

  const lateElement =
    document.getElementById('cnt-t');

  const earlyElement =
    document.getElementById('cnt-ra');

  if (presentElement) {
    presentElement.textContent =
      presentCount;
  }

  if (absentElement) {
    absentElement.textContent =
      absentCount;
  }

  if (lateElement) {
    lateElement.textContent =
      lateCount;
  }

  if (earlyElement) {
    earlyElement.textContent =
      earlyCount;
  }
}

function guardarAsistencia() {
  if (!tomarOpcionElegida) {
    showToast('No hay ninguna materia agendada para este curso en la fecha elegida.', 'warning');
    return;
  }

  if (attendData.length === 0) {
    showToast('Este curso no tiene alumnos matriculados.', 'warning');
    return;
  }

  const sinMarcar = attendData.filter(function (s) { return !s.estado; });
  if (sinMarcar.length > 0) {
    showToast('Falta marcar el estado de ' + sinMarcar.length + ' alumno(s) antes de guardar.', 'warning');
    return;
  }

  const tardesSinHora = attendData.filter(function (s) { return s.estado === 't' && !s.horaLlegada; });
  if (tardesSinHora.length > 0) {
    showToast('Indicá la hora de llegada de ' + tardesSinHora.length + ' alumno(s) que llegaron tarde.', 'warning');
    return;
  }

  const fecha = fechaTomaElegida();

  const estados = {};
  attendData.forEach(function (s) { estados[s.id] = s.estado; });

  const btn = document.getElementById('btn-guardar-asistencia');
  if (btn) btn.disabled = true;

  const body = new URLSearchParams({
    curso_id: tomarCursoId,
    materia_id: tomarOpcionElegida.materiaId,
    dia_semana: diaSemanaDeFecha(fecha),
    fecha: fecha,
    csrf_token: SD.csrfToken
  });
  Object.keys(estados).forEach(function (alumnoId) {
    body.append('estados[' + alumnoId + ']', estados[alumnoId]);
  });
  attendData.forEach(function (s) {
    if (s.estado === 't' && s.horaLlegada) {
      body.append('hora_llegada[' + s.id + ']', s.horaLlegada);
    }
  });
  agregarRetiros(body, attendData);

  fetch('index.php?page=preceptor/guardar_asistencia_ajax', {
    method: 'POST',
    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
    body: body
  })
    .then(function (r) { return r.json().then(function (data) { return { status: r.status, data: data }; }); })
    .then(function (res) {
      if (btn) btn.disabled = false;
      if (!res.data.ok) {
        showToast(res.data.error || 'No se pudo guardar la asistencia.', 'error');
        return;
      }
      const accionTexto = res.data.accion === 'creado' ? 'registrada' : 'actualizada';
      showToast(
        'Asistencia ' + accionTexto + ' correctamente: ' +
        res.data.presentes + ' de ' + res.data.total + ' alumnos presentes.',
        'success'
      );
      // Sin recargar: se actualiza el estado del curso, el Historial y los
      // contadores, y se vuelve a Selección de Cursos.
      tomaRegistroId = res.data.registroId;
      attendData.forEach(function (s) { s.retiroEditado = false; });
      actualizarBotonGuardar();
      aplicarGuardado(res.data);
      showView('asistencia');
    })
    .catch(function () {
      if (btn) btn.disabled = false;
      showToast('No se pudo guardar la asistencia. Verificá tu conexión.', 'error');
    });
}

// Aplica en pantalla lo que devolvió el guardado de una toma: el curso
// (materias de hoy PENDIENTE → COMPLETA), el registro en el Historial y los
// contadores del panel.
function aplicarGuardado(data) {
  if (data.curso) {
    const i = coursesData.findIndex(function (c) { return c.id === data.curso.id; });
    if (i !== -1) coursesData[i] = data.curso;
    renderPanelCursos();
    renderCourses();
  }
  if (data.historial) {
    // Se vuelve a pedir la primera página con los filtros actuales para
    // que el registro nuevo o editado aparezca solo si los cumple.
    aplicarFiltrosHistorial();
  }
  if (data.totales) {
    const fin = document.getElementById('hist-total-finalizadas');
    if (fin) fin.textContent = data.totales.finalizadas;
    const mod = document.getElementById('hist-total-modificadas');
    if (mod) mod.textContent = data.totales.modificadas;
    const hoy = document.getElementById('stat-asistencia-hoy');
    if (hoy) hoy.textContent = data.totales.asistenciaHoyPct === null ? '—' : data.totales.asistenciaHoyPct + '%';
  }
}

// ─── HISTORIAL ───
function renderHistorial() {
  const list = document.getElementById(
    'hist-list'
  );

  if (!list) {
    return;
  }

  list.innerHTML = filteredHistorial
    .map(function (history) {
      return `
        <div class="hist-card">
          <div class="hist-card-header">
            <div>
              <div class="hist-course">
                ${esc(history.course)}
              </div>

              <div class="hist-date">
                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true" style="vertical-align:-2px"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg> ${esc(history.date)}
                | Turno:
                ${esc(history.turno)}
              </div>
            </div>

            <div class="hist-badges">
              ${
                history.status === 'anulada'
                  ? '<span class="status-badge inactive">Anulada</span>'
                  : '<span class="status-badge active">Completa</span>'
              }

              ${
                history.modified
                  ? `
                    <span class="status-badge info">
                      Modificada
                    </span>
                  `
                  : ''
              }

              ${
                !history.editable
                  ? `
                    <span class="status-badge inactive">
                      Solo lectura
                    </span>
                  `
                  : ''
              }
            </div>
          </div>

          <div class="hist-stats-row">
            <div class="hist-stat-item">
              <div class="lbl">
                Presentes
              </div>

              <div class="val green">
                ${esc(history.presentes)}
              </div>
            </div>

            <div class="hist-stat-item">
              <div class="lbl">
                Ausentes
              </div>

              <div class="val red">
                ${esc(history.ausentes)}
              </div>
            </div>
          </div>

          <div class="hist-card-footer">
            <span
              class="card-action-btn"
              onclick="verDetalleAsistencia(${history.registroId})"
            >
              Ver Detalle
            </span>

            ${
              history.editable
                ? `
                  <span
                    class="card-action-btn"
                    onclick="editarAsistenciaRegistro(${history.registroId})"
                  >
                    Editar
                  </span>
                `
                : ''
            }
          </div>
        </div>
      `;
    })
    .join('') || '<div class="tarjeta-comun hist-vacio">No hay registros con esos filtros.</div>';

  const contador = document.getElementById('hist-count');
  if (contador) {
    contador.textContent = 'Mostrando ' + filteredHistorial.length + ' de ' + histTotal + (histTotal === 1 ? ' registro' : ' registros');
  }
  const verMas = document.getElementById('hist-ver-mas');
  if (verMas) verMas.hidden = filteredHistorial.length >= histTotal;
}

// ─── MODAL: VER DETALLE / EDITAR ASISTENCIA (Historial) ───
// Antes "Ver Detalle"/"Detalles" no tenían onclick (no hacían nada) y
// "Editar" abría "Tomar Asistencia" en blanco sin los estados guardados.
// Ahora los tres usan el mismo modal, alimentado con los datos reales del
// registro (Asistencia::getEditDataByRegistroId, vía
// PreceptorController::detalleAsistenciaAjax).
function abrirModalDetalle(registroId, editar) {
  fetch('index.php?page=preceptor/detalle_asistencia_ajax&registro_id=' + registroId)
    .then(function (r) { return r.json(); })
    .then(function (data) {
      if (!data.ok) {
        showToast(data.error || 'No se pudo cargar el detalle de la asistencia.', 'error');
        return;
      }
      detalleModalData = data;
      detalleModalEditando = !!(editar && data.editable);
      renderModalDetalle();
      const overlay = document.getElementById('modal-detalle-overlay');
      if (overlay) overlay.style.display = 'flex';
    })
    .catch(function () {
      showToast('No se pudo cargar el detalle. Verificá tu conexión.', 'error');
    });
}

function verDetalleAsistencia(registroId) {
  abrirModalDetalle(registroId, false);
}

function editarAsistenciaRegistro(registroId) {
  abrirModalDetalle(registroId, true);
}

function renderModalDetalle() {
  const data = detalleModalData;
  if (!data) return;

  const cursoEl = document.getElementById('detalle-curso');
  if (cursoEl) cursoEl.textContent = data.curso + ' – ' + data.materia;

  const subEl = document.getElementById('detalle-sub');
  // Presentes = asistieron (presente, tarde o retiro); ausentes =
  // ausentes, justificados o no.
  const presentes = data.alumnos.filter(function (a) { return a.estado === 'p' || a.estado === 't' || a.estado === 'ra'; }).length;
  const ausentes = data.alumnos.filter(function (a) { return a.estado === 'a' || a.estado === 'j'; }).length;
  if (subEl) subEl.textContent = 'Fecha: ' + data.fecha + ' | Turno: ' + data.turno + ' | Presentes: ' + presentes + ' · Ausentes: ' + ausentes;

  const aviso = document.getElementById('detalle-solo-lectura-aviso');
  if (aviso) aviso.style.display = (!data.editable) ? 'block' : 'none';

  const guardarBtn = document.getElementById('btn-guardar-edicion');
  if (guardarBtn) guardarBtn.style.display = detalleModalEditando ? 'inline-flex' : 'none';

  const tbody = document.getElementById('detalle-tbody');
  if (!tbody) return;

  tbody.innerHTML = data.alumnos
    .map(function (alumno, index) {
      if (detalleModalEditando) {
        return `
          <tr>
            <td>
              <div class="student-name">${esc(alumno.nombre)}</div>
              <div class="student-dni">DNI: ${esc(alumno.dni || '—')}</div>
            </td>
            <td>
              <div class="attend-btns">${botonesEstado(alumno.estado, 'setEstadoDetalle', index)}</div>
              ${campoHoraLlegada(alumno.estado, alumno.horaLlegada, 'setHoraLlegadaDetalle', index, data.horaInicio)}
              ${infoRetiro(alumno, 'setEstadoDetalle', index)}
            </td>
          </tr>
        `;
      }
      const llegada = alumno.horaLlegada ? ' (llegó ' + alumno.horaLlegada + (alumno.minutosTarde !== null ? ', ' + alumno.minutosTarde + ' min' : '') + ')' : '';
      return `
        <tr>
          <td>
            <div class="student-name">${esc(alumno.nombre)}</div>
            <div class="student-dni">DNI: ${esc(alumno.dni || '—')}</div>
          </td>
          <td>${esc(alumno.estadoLabel + llegada + (alumno.estado === 'ra' && alumno.retiro ? ' — ' + resumenRetiro(alumno.retiro) : ''))}</td>
        </tr>
      `;
    })
    .join('');
}

function setEstadoDetalle(index, estado) {
  if (!detalleModalEditando || !detalleModalData) return;
  const alumno = detalleModalData.alumnos[index];
  if (estado === 'ra') {
    const data = detalleModalData;
    abrirModalRetiro(alumno, alumno.nombre, data.materia + ' (' + data.fecha + ')', data.horaInicio, data.fechaIso, function (retiro) {
      alumno.estado = 'ra';
      alumno.retiro = retiro;
      alumno.retiroEditado = true;
      renderModalDetalle();
    });
    return;
  }
  alumno.estado = estado;
  if (estado === 't' && !alumno.horaLlegada) {
    alumno.horaLlegada = '';
  }
  renderModalDetalle();
}

function setHoraLlegadaDetalle(index, hora) {
  if (!detalleModalEditando || !detalleModalData) return;
  detalleModalData.alumnos[index].horaLlegada = hora;
  renderModalDetalle();
}

function cerrarModalDetalle() {
  const overlay = document.getElementById('modal-detalle-overlay');
  if (overlay) overlay.style.display = 'none';
  detalleModalData = null;
  detalleModalEditando = false;
}

function guardarEdicionAsistencia() {
  if (!detalleModalData) return;

  const btn = document.getElementById('btn-guardar-edicion');
  if (btn) btn.disabled = true;

  const body = new URLSearchParams({
    registro_id: detalleModalData.registroId,
    csrf_token: SD.csrfToken
  });
  detalleModalData.alumnos.forEach(function (alumno) {
    body.append('estados[' + alumno.id + ']', alumno.estado);
    if (alumno.estado === 't' && alumno.horaLlegada) {
      body.append('hora_llegada[' + alumno.id + ']', alumno.horaLlegada);
    }
  });
  agregarRetiros(body, detalleModalData.alumnos);

  fetch('index.php?page=preceptor/editar_asistencia_ajax', {
    method: 'POST',
    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
    body: body
  })
    .then(function (r) { return r.json().then(function (data) { return { status: r.status, data: data }; }); })
    .then(function (res) {
      if (btn) btn.disabled = false;
      if (!res.data.ok) {
        showToast(res.data.error || 'No se pudo guardar la edición.', 'error');
        return;
      }
      showToast('Asistencia actualizada correctamente.', 'success');
      cerrarModalDetalle();
      // Recarga (con una breve pausa para ver el toast) para que
      // Historial/Dashboard reflejen el cambio y la insignia "Modificada"
      // real desde la BD.
      setTimeout(function () { location.reload(); }, 900);
    })
    .catch(function () {
      if (btn) btn.disabled = false;
      showToast('No se pudo guardar la edición. Verificá tu conexión.', 'error');
    });
}

// "1,75" / "86,5" / "3": coma decimal y sin ceros de sobra.
function numeroAR(valor) {
  return String(Math.round(Number(valor) * 100) / 100).replace('.', ',');
}

// ─── ALUMNOS ───
function renderAlumnos() {
  const tbody = document.getElementById(
    'alumnos-tbody'
  );

  if (!tbody) {
    return;
  }

  const start =
    alumnosPage_ * PER_PAGE;

  const currentPage = filteredAlumnos.slice(
    start,
    start + PER_PAGE
  );

  tbody.innerHTML = currentPage
    .map(function (student) {
      const email = student.email || '—';

      return `
        <tr>
          <td>
            <div class="student-row">
              <div class="avatar-circle">
                <svg
                  width="16"
                  height="16"
                  viewBox="0 0 24 24"
                  fill="none"
                  stroke="currentColor"
                  stroke-width="2"
                >
                  <circle cx="12" cy="8" r="4"/>
                  <path
                    d="M4 20c0-4 3.6-7 8-7s8 3 8 7"
                  />
                </svg>
              </div>

              <div>
                <div
                  style="
                    font-weight: 700;
                    color: var(--gray-800);
                  "
                >
                  ${esc(student.last)},
                  ${esc(student.first)}
                </div>

                <div
                  style="
                    font-size: 11px;
                    color: var(--gray-400);
                  "
                >
                  ${esc(email)}
                </div>
              </div>
            </div>
          </td>

          <td>${esc(student.dni || '—')}</td>
          <td>${esc(student.course)}</td>
          <td class="al-centro">${esc(student.diasConClase)}</td>
          <td class="al-centro">${esc(Math.round(Number(student.presentes) || 0))}</td>
          <td class="al-centro">${esc(numeroAR(student.faltas))}</td>
          <td class="al-centro${student.asistencia !== null && student.asistencia < 75 ? ' texto-rojo' : ''}">
            ${student.asistencia === null ? '—' : esc(numeroAR(student.asistencia)) + '%'}
          </td>

          <td>
            <span class="status-badge info">
              Activo
            </span>
          </td>
        </tr>
      `;
    })
    .join('');

  const count = document.getElementById(
    'alumnos-count'
  );

  if (count) {
    count.textContent =
      `Mostrando ${currentPage.length} ` +
      `de ${filteredAlumnos.length} alumnos`;
  }
}

function filterAlumnos(query) {
  const normalized =
    query.toLowerCase();

  filteredAlumnos = studentsData.filter(
    function (student) {
      return (
        student.last +
        ' ' +
        student.first +
        ' ' +
        student.dni
      )
        .toLowerCase()
        .includes(normalized);
    }
  );

  alumnosPage_ = 0;
  renderAlumnos();
}

function filterByDivision(
  division,
  element
) {
  document
    .querySelectorAll('.chip-btn pestana')
    .forEach(function (button) {
      button.classList.remove('active');
    });

  element.classList.add('active');

  filteredAlumnos =
    division === 'todos'
      ? [...studentsData]
      : studentsData.filter(
          function (student) {
            return (
              student.course === division
            );
          }
        );

  alumnosPage_ = 0;
  renderAlumnos();
}

function alumnosPage(direction) {
  const maxPage = Math.max(
    0,
    Math.ceil(
      filteredAlumnos.length / PER_PAGE
    ) - 1
  );

  alumnosPage_ = Math.max(
    0,
    Math.min(
      maxPage,
      alumnosPage_ + direction
    )
  );

  renderAlumnos();
}

// ─── MENSAJES ───
// Texto del buscador de la bandeja (filtra por tutor, alumno o mensaje).
let filtroMsgs = '';
function filtrarMsgs(q) {
  filtroMsgs = String(q || '').trim();
  renderMsgs();
}

function renderMsgs() {
  const list = document.getElementById(
    'msg-list'
  );

  if (!list) {
    return;
  }

  if (!msgsData.length) {
    list.innerHTML = '<div class="msg-vacio">Todavía no tenés conversaciones.<br>Con "Nuevo mensaje" le escribís a la familia de un alumno.</div>';
    return;
  }
  const filtro = filtroMsgs.toLowerCase();
  const visibles = msgsData.filter(function (m) {
    return !filtro || [m.from, m.alumno, m.preview].some(function (t) { return String(t || '').toLowerCase().includes(filtro); });
  });
  if (!visibles.length) {
    list.innerHTML = '<div class="msg-vacio">Ninguna conversación coincide con la búsqueda.</div>';
    return;
  }
  list.innerHTML = visibles
    .map(function (message) {
      return `
        <div
          class="msg-item ${
            activeMsg === message.id
              ? 'active'
              : ''
          }"
          onclick="openMsg(${message.id})"
        >
          <div class="msg-avatar">
            <svg
              width="18"
              height="18"
              viewBox="0 0 24 24"
              fill="none"
              stroke="currentColor"
              stroke-width="2"
            >
              <circle cx="12" cy="8" r="4"/>
              <path
                d="M4 20c0-4 3.6-7 8-7s8 3 8 7"
              />
            </svg>
          </div>

          <div class="msg-info">
            <div class="msg-from">
              ${esc(message.from)}
            </div>

            ${message.alumno ? `<div class="msg-alumno">Alumno: ${esc(message.alumno)}</div>` : ''}

            <div class="msg-preview">
              ${esc(message.preview)}
            </div>
          </div>

          <div class="msg-meta">
            <span class="msg-time">
              ${esc(message.time)}
            </span>

            ${
              message.unread
                ? `
                  <span class="msg-unread">
                    ${esc(message.unread)}
                  </span>
                `
                : ''
            }
          </div>
        </div>
      `;
    })
    .join('');
}

function openMsg(id) {
  activeMsg = id;
  var layout = document.querySelector('#preceptor-portal-root .msg-layout');
  if (layout) layout.classList.add('chat-abierto');

  const message = msgsData.find(
    function (item) {
      return item.id === id;
    }
  );

  if (!message) {
    return;
  }

  message.unread = 0;
  actualizarContadorMensajes();
  // Pide ya mismo los mensajes nuevos: el servidor marca la conversación
  // como leída (antes solo se ponía en 0 en pantalla).
  if (window.Polling) Polling.ahora('mensajes');

  const noSelection =
    document.getElementById(
      'msg-no-sel'
    );

  if (noSelection) {
    noSelection.style.display = 'none';
  }

  const chat = document.getElementById(
    'msg-chat'
  );

  if (!chat) {
    return;
  }

  chat.style.display = 'flex';

  const from = document.getElementById(
    'chat-from'
  );

  const sub = document.getElementById(
    'chat-sub'
  );

  if (from) {
    from.textContent =
      message.from;
  }

  if (sub) {
    sub.textContent = message.alumno ? 'Alumno: ' + message.alumno : '';
  }

  const body = document.getElementById(
    'chat-body'
  );

  if (body) {
    // Misma burbuja que el Directivo y el Administrador: la hora va adentro
    // y la burbuja se alinea sola (propia a la derecha, recibida a la izquierda).
    body.innerHTML = message.conversation
      .map(function (conversation) {
        return '<div class="bubble bubble-' + (conversation.dir === 'out' ? 'out' : 'in') + '">'
          + '<div>' + esc(conversation.text) + '</div>'
          + '<div class="bubble-time">' + esc(conversation.time) + '</div></div>';
      })
      .join('');

    body.scrollTop =
      body.scrollHeight;
  }

  renderMsgs();
}

function sendMsg() {
  if (!activeMsg) {
    return;
  }

  const input = document.getElementById(
    'chat-input'
  );

  if (!input) {
    return;
  }

  const text = input.value.trim();

  if (!text) {
    return;
  }

  const message = msgsData.find(
    function (item) {
      return item.id === activeMsg;
    }
  );

  if (!message) {
    return;
  }

  input.value = '';
  input.disabled = true;

  const endpoint = (window.SERVER_DATA && window.SERVER_DATA.enviarMensajeEndpoint) ||
    'index.php?page=preceptor/enviar_mensaje_ajax';

  fetch(endpoint, {
    method: 'POST',
    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
    body: new URLSearchParams({
      conversacion_id: activeMsg,
      contenido: text,
      csrf_token: SD.csrfToken
    })
  })
    .then(function (r) { return r.json(); })
    .then(function (data) {
      input.disabled = false;
      if (!data.ok) {
        showToast(data.error || 'No se pudo enviar el mensaje.', 'error');
        input.value = text;
        return;
      }

      message.conversation.push({
        id: data.mensajeId,
        dir: 'out',
        text: text,
        time: data.hora || 'Ahora'
      });
      message.preview = text;
      message.time = data.hora || 'Ahora';

      const body = document.getElementById('chat-body');
      if (body) {
        const bubble = document.createElement('div');
        bubble.className = 'bubble bubble-out';
        const texto = document.createElement('div');
        texto.textContent = text;
        const time = document.createElement('div');
        time.className = 'bubble-time';
        time.textContent = data.hora || 'Ahora';
        bubble.appendChild(texto);
        bubble.appendChild(time);
        body.appendChild(bubble);
        body.scrollTop = body.scrollHeight;
      }
    })
    .catch(function () {
      input.disabled = false;
      showToast('No se pudo enviar el mensaje. Verificá tu conexión.', 'error');
      input.value = text;
    });
}

// ─── MODAL: NUEVO MENSAJE ───
// Antes newMsg() era un prompt() del navegador que ni siquiera enviaba nada
// real ("Función: redactar mensaje para X"). Ahora usa un modal real con los
// destinatarios permitidos de verdad (padres/tutores vinculados a alumnos de
// mis cursos + Admin/Directivo), provistos por
// PreceptorController::portalData() -> $contactos, con la misma validación
// de permisos que ya usa destinatarioPermitido() en el backend.
function newMsg() {
  const select = document.getElementById('nuevo-msg-destinatario');
  if (select) {
    select.innerHTML = contactosData.length === 0
      ? '<option value="">No tenés destinatarios disponibles todavía</option>'
      : contactosData.map(function (c) {
          return `<option value="${c.id}">${esc(c.nombre)}</option>`;
        }).join('');
  }

  const texto = document.getElementById('nuevo-msg-texto');
  if (texto) texto.value = '';

  const overlay = document.getElementById('modal-nuevo-msg-overlay');
  if (overlay) overlay.style.display = 'flex';
}

function cerrarModalNuevoMensaje() {
  const overlay = document.getElementById('modal-nuevo-msg-overlay');
  if (overlay) overlay.style.display = 'none';
}

function enviarNuevoMensaje() {
  const select = document.getElementById('nuevo-msg-destinatario');
  const texto = document.getElementById('nuevo-msg-texto');
  if (!select || !texto) return;

  const destinatarioId = select.value;
  const contenido = texto.value.trim();

  if (!destinatarioId) {
    showToast('Elegí un destinatario.', 'warning');
    return;
  }
  if (!contenido) {
    showToast('Escribí un mensaje.', 'warning');
    return;
  }

  const btn = document.getElementById('btn-enviar-nuevo-msg');
  if (btn) btn.disabled = true;

  fetch('index.php?page=preceptor/enviar_mensaje_ajax', {
    method: 'POST',
    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
    body: new URLSearchParams({
      destinatario_id: destinatarioId,
      contenido: contenido,
      csrf_token: SD.csrfToken
    })
  })
    .then(function (r) { return r.json().then(function (data) { return { status: r.status, data: data }; }); })
    .then(function (res) {
      if (btn) btn.disabled = false;
      if (!res.data.ok) {
        showToast(res.data.error || 'No se pudo enviar el mensaje.', 'error');
        return;
      }
      showToast('Mensaje enviado correctamente.', 'success');
      cerrarModalNuevoMensaje();
      // Recarga (con una breve pausa) para traer la conversación recién
      // creada desde la BD.
      setTimeout(function () { location.reload(); }, 900);
    })
    .catch(function () {
      if (btn) btn.disabled = false;
      showToast('No se pudo enviar el mensaje. Verificá tu conexión.', 'error');
    });
}

// ─── MODAL: INDICAR AUSENCIA (Perfil) ───
// Antes el botón "Indicar ausencia" solo mostraba un alert() de mentira.
// Ahora genera pedidos de reemplazo reales (tabla reemplazos_preceptores)
// para las materias/módulos de ese día que todavía no tengan asistencia
// tomada — el Directivo los ve automáticamente en "Reemplazos pendientes"
// (esa pantalla ya lee esa misma tabla, no hizo falta tocar Directivo).
function abrirModalAusencia() {
  const fechaInput = document.getElementById('ausencia-fecha');
  if (fechaInput) fechaInput.value = fechaDeHoyArgentina();

  const motivo = document.getElementById('ausencia-motivo');
  if (motivo) motivo.value = '';

  const overlay = document.getElementById('modal-ausencia-overlay');
  if (overlay) overlay.style.display = 'flex';
}

function cerrarModalAusencia() {
  const overlay = document.getElementById('modal-ausencia-overlay');
  if (overlay) overlay.style.display = 'none';
}

function confirmarAusencia() {
  const fechaInput = document.getElementById('ausencia-fecha');
  const motivoInput = document.getElementById('ausencia-motivo');
  if (!fechaInput) return;

  const fecha = fechaInput.value;
  if (!fecha) {
    showToast('Elegí la fecha de la ausencia.', 'warning');
    return;
  }

  const btn = document.getElementById('btn-confirmar-ausencia');
  if (btn) btn.disabled = true;

  fetch('index.php?page=preceptor/indicar_ausencia_ajax', {
    method: 'POST',
    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
    body: new URLSearchParams({
      fecha: fecha,
      motivo: motivoInput ? motivoInput.value.trim() : '',
      csrf_token: SD.csrfToken
    })
  })
    .then(function (r) { return r.json().then(function (data) { return { status: r.status, data: data }; }); })
    .then(function (res) {
      if (btn) btn.disabled = false;
      if (!res.data.ok) {
        showToast(res.data.error || 'No se pudo registrar la ausencia.', 'error');
        return;
      }
      cerrarModalAusencia();
      const mensaje = res.data.generados > 0
        ? 'Ausencia registrada: se generaron ' + res.data.generados + ' pedido(s) de reemplazo para el Directivo.'
        : 'Ausencia registrada. No había materias sin cubrir ese día.';
      showToast(mensaje, 'success');
    })
    .catch(function () {
      if (btn) btn.disabled = false;
      showToast('No se pudo registrar la ausencia. Verificá tu conexión.', 'error');
    });
}

// ─── JUSTIFICACIONES ───
function renderJustificaciones() {
  var cont = document.getElementById('justificaciones-list');
  if (!cont) return;

  if (justificacionesData.length === 0) {
    cont.innerHTML = '<div class="tarjeta-comun" style="padding:24px;text-align:center;color:var(--gray-400)">No hay justificaciones para tus cursos todavía.</div>';
    return;
  }

  var etiquetasTipo = { medica: 'Médica', personal: 'Personal', academica: 'Académica', otro: 'Otro' };
  var etiquetasEstado = { pendiente: ['Pendiente', 'pending'], aprobada: ['Aprobada', 'active'], rechazada: ['Rechazada', 'danger'] };

  cont.innerHTML = justificacionesData.map(function (j) {
    var estadoInfo = etiquetasEstado[j.estado] || ['—', 'inactive'];
    var acciones = j.estado === 'pendiente'
      ? '<button class="btn btn-primary-sm btn-sm" onclick="aprobarJustificacion(' + j.id + ')" style="margin-right:8px">Aprobar</button>'
        + '<button class="btn btn-outline btn-sm" onclick="abrirModalRechazoJustificacion(' + j.id + ')">Rechazar</button>'
      : (j.comentarioRevisor ? '<div style="font-size:12px;color:var(--gray-500)">' + esc(j.comentarioRevisor) + '</div>' : '');

    return '<div class="tarjeta-comun" id="just-card-' + j.id + '" style="margin-bottom:12px;padding:16px 18px">'
      + '<div style="display:flex;justify-content:space-between;align-items:flex-start;gap:10px;margin-bottom:8px">'
      + '<div><div class="student-name">' + esc(j.alumno) + '</div>'
      + '<div style="font-size:12px;color:var(--gray-500)">' + esc(j.curso + ' — ' + j.materia + ' — ' + j.fecha) + '</div></div>'
      + '<div style="display:flex;gap:6px;flex-wrap:wrap;justify-content:flex-end">'
      + (j.fueraDeTermino ? '<span class="status-badge danger" id="just-ft-' + j.id + '" title="Ausencia de antes del mes pasado">Fuera de término</span>' : '')
      + '<span class="status-badge ' + estadoInfo[1] + '" id="just-badge-' + j.id + '">' + estadoInfo[0] + '</span>'
      + '</div>'
      + '</div>'
      + '<div style="font-size:13px;color:var(--gray-700);margin-bottom:6px"><b>' + esc(etiquetasTipo[j.tipo] || j.tipo) + '</b>'
      + (j.archivoUrl ? '' : ': ' + esc(j.motivo))
      + '</div>'
      // Archivo que adjuntó la familia (PDF o imagen): se abre en otra pestaña.
      + (j.archivoUrl
          ? '<a class="just-ver-archivo" href="' + esc(j.archivoUrl) + '" target="_blank" rel="noopener">'
            + '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>'
            + '<span>' + (j.archivoTipo === 'pdf' ? 'Ver PDF' : 'Ver imagen') + '</span>'
            + '<span class="just-ver-archivo__nombre">' + esc(j.archivoNombre || '') + '</span></a>'
          : '')
      + '<div style="font-size:11px;color:var(--gray-400);margin-bottom:10px">Enviado por ' + esc(j.enviadoPor) + '</div>'
      + '<div id="just-acciones-' + j.id + '">' + acciones + '</div>'
      + '</div>';
  }).join('');
}

var justificacionRechazoActual = null;

function abrirModalRechazoJustificacion(id) {
  justificacionRechazoActual = id;
  var textarea = document.getElementById('rechazo-just-comentario');
  if (textarea) textarea.value = '';
  document.getElementById('modal-rechazo-just-overlay').style.display = 'flex';
}

function cerrarModalRechazoJustificacion() {
  justificacionRechazoActual = null;
  document.getElementById('modal-rechazo-just-overlay').style.display = 'none';
}

function aprobarJustificacion(id) {
  var body = new URLSearchParams({ justificacion_id: id, csrf_token: SD.csrfToken });
  fetch('index.php?page=preceptor/aprobar_justificacion_ajax', {
    method: 'POST',
    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
    body: body
  })
    .then(function (r) { return r.json(); })
    .then(function (data) {
      if (!data.ok) { showToast(data.error || 'No se pudo aprobar.', 'error'); return; }
      var j = justificacionesData.find(function (x) { return x.id === id; });
      if (j) j.estado = 'aprobada';
      var badge = document.getElementById('just-badge-' + id);
      if (badge) { badge.textContent = 'Aprobada'; badge.className = 'status-badge active'; }
      var acc = document.getElementById('just-acciones-' + id);
      if (acc) acc.innerHTML = '';
      showToast('Justificación aprobada. La falta queda marcada como justificada.', 'success');
    })
    .catch(function () { showToast('No se pudo aprobar. Verificá tu conexión.', 'error'); });
}

function confirmarRechazoJustificacion() {
  if (!justificacionRechazoActual) return;
  var comentario = (document.getElementById('rechazo-just-comentario') || {}).value || '';
  if (!comentario.trim()) { showToast('Ingresá un motivo de rechazo.', 'warning'); return; }

  var id = justificacionRechazoActual;
  var btn = document.getElementById('btn-confirmar-rechazo-just');
  if (btn) btn.disabled = true;

  var body = new URLSearchParams({ justificacion_id: id, comentario: comentario.trim(), csrf_token: SD.csrfToken });
  fetch('index.php?page=preceptor/rechazar_justificacion_ajax', {
    method: 'POST',
    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
    body: body
  })
    .then(function (r) { return r.json(); })
    .then(function (data) {
      if (btn) btn.disabled = false;
      if (!data.ok) { showToast(data.error || 'No se pudo rechazar.', 'error'); return; }
      cerrarModalRechazoJustificacion();
      var j = justificacionesData.find(function (x) { return x.id === id; });
      if (j) j.estado = 'rechazada';
      var badge = document.getElementById('just-badge-' + id);
      if (badge) { badge.textContent = 'Rechazada'; badge.className = 'status-badge danger'; }
      var acc = document.getElementById('just-acciones-' + id);
      if (acc) acc.innerHTML = '<div style="font-size:12px;color:var(--gray-500)">' + esc(comentario.trim()) + '</div>';
      showToast('Justificación rechazada.', 'success');
    })
    .catch(function () {
      if (btn) btn.disabled = false;
      showToast('No se pudo rechazar. Verificá tu conexión.', 'error');
    });
}

// ─── RETIROS ───
// ─── RETIRO ANTICIPADO (botón RA) ───
// El botón RA de la toma y de la edición abre el modal del retiro (datos
// obligatorios, reglas del sistema §13). Al confirmar, el alumno queda
// RA con esos datos, que se guardan junto con la planilla; al cancelar,
// queda como estaba. Si ya era RA, el modal se abre con sus datos.
let retiroModal = null; // { alumno, horaInicio, alConfirmar }

// true/false según la fecha de nacimiento (18 años a la fecha de la clase);
// null si no está cargada.
function mayorDeEdad(nacimiento, fecha) {
  if (!nacimiento || !fecha) return null;
  const n = nacimiento.split('-').map(Number);
  const f = fecha.split('-').map(Number);
  if (n.length < 3 || f.length < 3) return null;
  let edad = f[0] - n[0];
  if (f[1] < n[1] || (f[1] === n[1] && f[2] < n[2])) edad--;
  return edad >= 18;
}

// Mismo texto que RetiroAnticipado::resumen() en el servidor.
function resumenRetiro(r) {
  let txt = r.hora + ' — ' + r.motivo;
  if (r.mayor === '1') txt += ' (mayor de edad, se retiró solo)';
  else if (r.nombre) txt += ' (retiró: ' + (r.nombre + ' ' + r.apellido).trim() + ', DNI ' + r.dni + ')';
  return txt;
}

// Línea bajo los botones de un alumno RA: los datos del retiro y cómo editarlos.
function infoRetiro(alumno, onclickFn, index) {
  if (alumno.estado !== 'ra') return '';
  const texto = alumno.retiro ? 'Se retiró ' + resumenRetiro(alumno.retiro) : 'Sin datos del retiro';
  return '<div class="attend-llegada"><span class="attend-llegada-info">' + esc(texto) + '</span>' +
    ' <button type="button" class="btn btn-outline btn-sm" onclick="' + onclickFn + '(' + index + ', \'ra\')">Datos del retiro</button></div>';
}

function abrirModalRetiro(alumno, nombre, detalleClase, horaInicio, fecha, alConfirmar) {
  retiroModal = { alumno: alumno, horaInicio: horaInicio || '', alConfirmar: alConfirmar };
  const r = alumno.retiro;
  document.getElementById('retiro-sub').textContent = nombre + (detalleClase ? ' — ' + detalleClase : '');
  document.getElementById('retiro-hora').value = r ? r.hora : (fecha === fechaDeHoyArgentina() ? horaActualArgentina() : '');
  document.getElementById('retiro-motivo').value = r ? r.motivo : '';
  document.getElementById('retiro-observaciones').value = r ? r.observaciones : '';
  document.getElementById('retiro-adulto-nombre').value = r ? r.nombre : '';
  document.getElementById('retiro-adulto-apellido').value = r ? r.apellido : '';
  document.getElementById('retiro-adulto-dni').value = r ? r.dni : '';

  // Mayor/menor: lo guardado o, si es un retiro nuevo, lo que surge de la
  // fecha de nacimiento (si está cargada); si no, lo elige el preceptor.
  const sugerido = mayorDeEdad(alumno.nacimiento, fecha);
  const valor = r ? r.mayor : (sugerido === null ? '' : (sugerido ? '1' : '0'));
  document.querySelectorAll('input[name="retiro-mayor"]').forEach(function (radio) {
    radio.checked = radio.value === valor;
  });
  document.getElementById('retiro-sugerencia').textContent = r ? ''
    : (sugerido === null ? 'No hay fecha de nacimiento cargada: elegí la opción que corresponda.' : 'Sugerido según la fecha de nacimiento del alumno.');
  actualizarCamposAdulto();

  document.getElementById('modal-retiro-overlay').style.display = 'flex';
  document.getElementById('retiro-motivo').focus();
}

function actualizarCamposAdulto() {
  const marcado = document.querySelector('input[name="retiro-mayor"]:checked');
  document.getElementById('retiro-adulto').style.display = marcado && marcado.value === '1' ? 'none' : 'block';
}

// Cancelar: el alumno queda como estaba (si no era RA, no pasa a RA).
function cerrarModalRetiro() {
  document.getElementById('modal-retiro-overlay').style.display = 'none';
  retiroModal = null;
}

function confirmarRetiro() {
  if (!retiroModal) return;
  const marcado = document.querySelector('input[name="retiro-mayor"]:checked');
  const r = {
    hora: document.getElementById('retiro-hora').value,
    motivo: document.getElementById('retiro-motivo').value.trim(),
    mayor: marcado ? marcado.value : '',
    nombre: document.getElementById('retiro-adulto-nombre').value.trim(),
    apellido: document.getElementById('retiro-adulto-apellido').value.trim(),
    dni: document.getElementById('retiro-adulto-dni').value.replace(/[\s.]/g, ''),
    observaciones: document.getElementById('retiro-observaciones').value.trim()
  };
  if (!r.hora || !r.motivo || r.mayor === '') {
    showToast('Completá la hora, el motivo y si el alumno es mayor o menor de edad.', 'warning');
    return;
  }
  if (retiroModal.horaInicio && r.hora < retiroModal.horaInicio) {
    showToast('La hora del retiro no puede ser anterior al inicio de la clase (' + retiroModal.horaInicio + ').', 'warning');
    return;
  }
  if (r.mayor === '0' && (!r.nombre || !r.apellido || !/^\d{7,8}$/.test(r.dni))) {
    showToast('Si el alumno es menor, cargá nombre, apellido y DNI (7 u 8 números) del adulto que lo retira.', 'warning');
    return;
  }
  if (r.mayor === '1') { r.nombre = ''; r.apellido = ''; r.dni = ''; }
  const alConfirmar = retiroModal.alConfirmar;
  cerrarModalRetiro();
  alConfirmar(r);
}

// Datos de los retiros confirmados en el modal, para mandar con la planilla.
function agregarRetiros(body, alumnos) {
  alumnos.forEach(function (a) {
    if (a.estado !== 'ra' || !a.retiro || !a.retiroEditado) return;
    const pre = 'retiro[' + a.id + ']';
    body.append(pre + '[hora_retiro]', a.retiro.hora);
    body.append(pre + '[motivo]', a.retiro.motivo);
    body.append(pre + '[es_mayor_edad]', a.retiro.mayor);
    body.append(pre + '[adulto_nombre]', a.retiro.nombre);
    body.append(pre + '[adulto_apellido]', a.retiro.apellido);
    body.append(pre + '[adulto_dni]', a.retiro.dni);
    body.append(pre + '[observaciones]', a.retiro.observaciones);
  });
}

// ─── NOTIFICACIONES (pantalla, avisos y modal en notificaciones.js) ───
function actualizarContador(id, valor) {
  const el = document.getElementById(id);
  if (!el) return;
  el.textContent = valor;
  el.style.display = valor > 0 ? '' : 'none';
}

// Avisos recientes del Panel y modal de detalle (comunes a Alumno, Tutor y Preceptor).
Notificaciones.iniciar({
  rol: 'preceptor',
  csrfToken: SD.csrfToken,
  avisos: SD.avisos,
  conocidas: SD.notificaciones,
  noLeidas: SD.notifNoLeidas,
  contadores: ['notif-badge-count', 'nav-notif-count'],
  pantalla: 'notificaciones-pantalla',
  irANotificaciones: function () { showView('notificaciones'); }
});
let ultimoIdNotifPreceptor = (SD.notificaciones || []).reduce(function (max, n) { return Math.max(max, n.id); }, 0);

// ─── POLLING (mensajes cada 12 s, notificaciones cada 45 s) ───
function actualizarContadorMensajes() {
  const total = msgsData.reduce(function (acc, m) { return acc + (m.unread || 0); }, 0);
  actualizarContador('nav-msgs-count', total);
}


function iniciarPollingPreceptor() {
  if (!window.Polling) return;
  Polling.iniciar({
    url: 'index.php?page=preceptor/poll_ajax',
    csrfToken: SD.csrfToken,
    mensajes: {
      intervalo: 12000,
      conversacionAbierta: function () { return activeMsg; },
      ultimoMensajeId: function () {
        const m = msgsData.find(function (x) { return x.id === activeMsg; });
        if (!m || !m.conversation.length) return 0;
        return m.conversation.reduce(function (max, c) { return Math.max(max, c.id || 0); }, 0);
      },
      onConversaciones: function (lista) {
        let cambio = false;
        lista.forEach(function (c) {
          const local = msgsData.find(function (m) { return m.id === c.id; });
          if (!local) {
            // Conversación nueva (por ejemplo, la inició un tutor o el Admin):
            // se agrega a la lista sin recargar.
            if (!c.otro) return;
            msgsData.unshift({
              id: c.id,
              from: c.otro.apellidoNombre + ' (' + c.otro.rolNombre + ')',
              alumno: c.titulo || '',
              preview: c.preview || '(sin mensajes)',
              time: c.hora || '',
              unread: c.noLeidos,
              conversation: []
            });
            showToast('Nueva conversación de ' + c.otro.nombre + '.', 'info');
            cambio = true;
            return;
          }
          const noLeidos = c.id === activeMsg ? 0 : c.noLeidos;
          if (local.unread !== noLeidos || (c.preview && local.preview !== c.preview)) {
            local.unread = noLeidos;
            if (c.preview) { local.preview = c.preview; local.time = c.hora; }
            cambio = true;
          }
        });
        if (cambio) {
          actualizarContadorMensajes();
          if (document.getElementById('view-mensajes').classList.contains('active')) renderMsgs();
        }
      },
      onMensajes: function (conversacionId, nuevos) {
        const m = msgsData.find(function (x) { return x.id === conversacionId; });
        if (!m) return;
        const ids = new Set(m.conversation.map(function (c) { return c.id; }));
        let agregados = 0;
        nuevos.forEach(function (n) {
          if (ids.has(n.id)) return;
          m.conversation.push({ id: n.id, dir: n.propio ? 'out' : 'in', text: n.texto, time: n.hora });
          agregados++;
        });
        if (agregados && activeMsg === conversacionId) openMsg(conversacionId);
      }
    },
    notificaciones: {
      intervalo: 45000,
      ultimoId: function () { return ultimoIdNotifPreceptor; },
      onNotificaciones: function (noLeidas, nuevas, ultimoId, datos) {
        ultimoIdNotifPreceptor = Math.max(ultimoIdNotifPreceptor, ultimoId || 0);
        const llegaron = Notificaciones.aplicarPolling(datos);
        if (llegaron.length) {
          showToast(llegaron.length === 1 ? 'Nueva notificación: ' + llegaron[0].titulo : llegaron.length + ' notificaciones nuevas.', 'info');
        }
      }
    }
  });
}

// ─── INICIALIZACIÓN ───
document.addEventListener(
  'DOMContentLoaded',
  function () {
    renderPanelCursos();
    showView('dashboard');
    iniciarPollingPreceptor();
  }
);

/** En celular, vuelve de la conversación a la bandeja. */
function cerrarChatMovil() {
  var layout = document.querySelector('#preceptor-portal-root .msg-layout');
  if (layout) layout.classList.remove('chat-abierto');
}
