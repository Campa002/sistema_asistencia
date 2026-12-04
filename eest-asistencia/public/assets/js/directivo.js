
// ─── SISTEMA DE NOTIFICACIONES (TOASTS) ───
// Reemplaza alert()/confirm() del navegador ("localhost dice") por un
// sistema visual propio, mismo criterio que ya usa el portal de Preceptor
// (ver #toast-container en directivo.php y los estilos .toast en
// directivo.css) — no se comparte el archivo, pero sí el mismo patrón.
function showToast(message, type) {
  type = type || 'info';
  var container = document.getElementById('toast-container');
  if (!container) {
    console.warn('Toast:', type, message);
    return;
  }

  // Íconos dibujados (SVG), sin emojis
  var iconos = { success: '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>', error: '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>', warning: '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>', info: '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>' };

  var toast = document.createElement('div');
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

// Modal de confirmación propio (reemplaza window.confirm() del navegador),
// reutilizando las mismas clases .modal/.modal-content
// que ya usan los modales de Solicitudes/Reemplazos/Perfil — no se agrega
// CSS nuevo.
function mostrarConfirmacionDirectivo(titulo, texto, alConfirmar) {
  var existente = document.getElementById('confirm-overlay-directivo');
  if (existente) existente.remove();

  var overlay = document.createElement('div');
  overlay.className = 'modal';
  overlay.id = 'confirm-overlay-directivo';
  overlay.style.display = 'flex';
  overlay.innerHTML =
    '<div class="modal-content" style="max-width:360px;text-align:center;">' +
    '<div class="modal-titulo"></div>' +
    '<p style="color:var(--gris-texto);font-size:13.5px;margin:0 0 18px;"></p>' +
    '<div class="modal-actions" style="justify-content:center;">' +
    '<button type="button" class="btn-outline">Cancelar</button>' +
    '<button type="button" class="btn-primary-sm" style="background:var(--rojo)">Confirmar</button>' +
    '</div></div>';
  overlay.querySelector('.modal-titulo').textContent = titulo;
  overlay.querySelector('p').textContent = texto;

  function cerrar() { overlay.remove(); }
  overlay.querySelector('.btn-outline').addEventListener('click', cerrar);
  overlay.addEventListener('click', function (e) { if (e.target === overlay) cerrar(); });
  overlay.querySelector('.btn-primary-sm').addEventListener('click', function () {
    cerrar();
    alConfirmar();
  });

  // Dentro del contenedor del panel: los estilos de los modales están
  // acotados a #directivo-portal-root (agregado a body quedaba sin estilo y
  // tapado por el menú lateral).
  (document.getElementById('directivo-portal-root') || document.body).appendChild(overlay);
}

// Gráfico de asistencia
var ctxGrafico = document
  .getElementById('grafico-asistencia')
  .getContext('2d');

// Presentes/ausentes reales por curso, inyectados por directivo.php en
// window.SERVER_DATA (antes eran arrays de ejemplo hardcodeados).
var SD = window.SERVER_DATA || { etiquetas: [], presentesManana: [], ausentesManana: [], presentesTarde: [], ausentesTarde: [] };
var etiquetas = SD.etiquetas;
var datosManana = SD.presentesManana;
var datosTarde = SD.presentesTarde;
var ausentesManana = SD.ausentesManana;
var ausentesTarde = SD.ausentesTarde;

// Si Chart.js (copia local en assets/vendor/chart) no cargó, el panel sigue
// funcionando sin el gráfico: antes el error cortaba todo este archivo.
var grafico = typeof Chart === 'undefined' ? null : new Chart(ctxGrafico, {
  type: 'bar',

  data: {
    labels: etiquetas,

    datasets: [
      {
        label: 'Presentes',
        data: datosManana,
        backgroundColor: '#006397',
        borderRadius: 4
      },
      {
        label: 'Ausentes',
        data: ausentesManana,
        backgroundColor: '#c5dce8',
        borderRadius: 4
      }
    ]
  },

  options: {
    responsive: true,

    plugins: {
      legend: {
        display: false
      }
    },

    scales: {
      x: {
        stacked: true,

        grid: {
          display: false
        },

        ticks: {
          font: {
            size: 11
          }
        }
      },

      y: {
        stacked: true,

        grid: {
          color: '#f0f0f0'
        },

        ticks: {
          font: {
            size: 11
          }
        }
      }
    }
  }
});

function cambiarTurnoGrafico(turno, boton) {
  if (!grafico) return;
  boton.parentElement
    .querySelectorAll('.pestana')
    .forEach(function (item) {
      item.classList.remove(
        'active'
      );
    });

  boton.classList.add(
    'active'
  );

  var esManana = turno === 'manana';

  grafico.data.datasets[0].data =
    esManana ? datosManana : datosTarde;
  grafico.data.datasets[1].data =
    esManana ? ausentesManana : ausentesTarde;

  grafico.update();
}

// Navegación entre secciones
function mostrarSeccion(idSeccion, botonNav) {
  document
    .querySelectorAll('.seccion')
    .forEach(function (seccion) {
      seccion.classList.remove(
        'seccion--activa'
      );
    });

  var seccionActiva = document.getElementById(
    'seccion-' + idSeccion
  );

  if (seccionActiva) {
    seccionActiva.classList.add(
      'seccion--activa'
    );
  }

  document
    .querySelectorAll('.nav__item')
    .forEach(function (boton) {
      boton.classList.remove(
        'nav__item--activo'
      );
    });

  // El botón del menú se busca por data-seccion (antes por índice fijo,
  // que se rompía al agregar secciones).
  // "Alumnos con muchas faltas" no está en el menú: se abre desde el Panel,
  // así que queda marcado Panel.
  var seccionMenu = idSeccion === 'alertas' ? 'dashboard' : idSeccion;
  var botonMenu = (botonNav && botonNav.classList && botonNav.classList.contains('nav__item'))
    ? botonNav
    : document.querySelector('.nav__item[data-seccion="' + seccionMenu + '"]');
  if (botonMenu) {
    botonMenu.classList.add(
      'nav__item--activo'
    );
  }

  if (idSeccion === 'mensajes') {
    renderBandejaDirectivo();
  }
  if (idSeccion === 'comunicados') {
    renderComunicados();
  }

  // Recordar la sección activa: si alguna acción necesita recargar la
  // página completa, se restaura acá mismo en vez de volver siempre al
  // Dashboard (ver bloque de restauración al final del archivo).
  try { sessionStorage.setItem('directivoSeccionActiva', idSeccion); } catch (e) {}

  cerrarSidebar();
}

function restaurarSeccionActiva() {
  var guardada = null;
  try { guardada = sessionStorage.getItem('directivoSeccionActiva'); } catch (e) {}
  if (!guardada || guardada === 'dashboard') return;
  if (!document.getElementById('seccion-' + guardada)) return;
  mostrarSeccion(guardada, null);
}

// Filtros de solicitudes
function filtrarSolicitudes(boton) {
  boton.parentElement
    .querySelectorAll('.pestana')
    .forEach(function (item) {
      item.classList.remove(
        'active'
      );
    });

  boton.classList.add(
    'active'
  );
}

// Filtros de notificaciones
function filtrarNotificaciones(boton) {
  document
    .querySelectorAll('.tab-notif')
    .forEach(function (item) {
      item.classList.remove(
        'tab-notif--activo'
      );
    });

  boton.classList.add(
    'tab-notif--activo'
  );
}

// Menú lateral (views/layouts/sidebar.php): en celular se abre con el
// botón de menú y se cierra al elegir una sección.
function abrirSidebar() {
  if (typeof toggleSidebar === 'function' && !document.querySelector('.sidebar.open')) toggleSidebar();
}

function cerrarSidebar() {
  if (typeof cerrarMenuLateral === 'function') cerrarMenuLateral();
}

// Cerrar filtros activos
document
  .querySelectorAll('.filtro-activo__cerrar')
  .forEach(function (boton) {
    boton.addEventListener(
      'click',
      function () {
        var filtro = this.closest(
          '.filtro-activo'
        );

        if (filtro) {
          filtro.style.display = 'none';
        }
      }
    );
  });

// Cierre de sesión real por POST
document
  .querySelectorAll('.js-logout-form')
  .forEach(function (formulario) {
    formulario.addEventListener(
      'submit',
      function (event) {
        // Reemplaza window.confirm() ("localhost dice") por un modal propio,
        // reutilizando las mismas clases .modal/.modal-content
        // que ya usan los otros modales de este módulo.
        event.preventDefault();
        mostrarConfirmacionDirectivo(
          'Cerrar sesión',
          '¿Querés cerrar la sesión actual?',
          function () {
            var botones = formulario.querySelectorAll('button[type="submit"]');
            botones.forEach(function (boton) {
              boton.disabled = true;
              boton.setAttribute('aria-busy', 'true');
            });
            formulario.submit();
          }
        );
      }
    );
  });

// Cerrar sidebar con Escape
document.addEventListener(
  'keydown',
  function (event) {
    if (
      event.key === 'Escape' &&
      typeof cerrarSidebar === 'function'
    ) {
      cerrarSidebar();
    }
  }
);

// ─── SOLICITUDES DE ACCESO (aprobar / rechazar reales) ───
// Aprobar una solicitud. Para alumnos se abre un modal para confirmar (o
// corregir) el curso en el que queda matriculado; para vinculaciones de
// Padre/Tutor solo se confirma.
var solicitudAprobarActual = null;

function aprobarSolicitud(solicitudId, tipo, cursoSolicitadoId, nombre) {
  solicitudAprobarActual = { id: solicitudId, tipo: tipo || 'alumno' };
  var esAlumno = solicitudAprobarActual.tipo === 'alumno';
  var titulo = document.getElementById('aprobar-titulo');
  var texto = document.getElementById('aprobar-texto');
  var campoCurso = document.getElementById('aprobar-campo-curso');
  var select = document.getElementById('aprobar-curso');
  var pedido = document.getElementById('aprobar-curso-pedido');

  titulo.textContent = esAlumno ? 'Aprobar alumno' : 'Aprobar vinculación';
  texto.textContent = esAlumno
    ? 'Se habilita la cuenta de ' + (nombre || 'el alumno') + ' y queda matriculado en el curso elegido.'
    : 'Se aprueba la vinculación de ' + (nombre || 'el Padre/Tutor') + ' con el alumno.';
  campoCurso.style.display = esAlumno ? '' : 'none';

  if (esAlumno) {
    select.value = cursoSolicitadoId ? String(cursoSolicitadoId) : '';
    if (select.value === '') {
      pedido.textContent = 'El curso que pidió el alumno no existe o no está activo: elegí uno.';
    } else {
      pedido.textContent = 'Preseleccionado: el curso que pidió el alumno al registrarse.';
    }
  }

  document.getElementById('modal-aprobar-overlay').style.display = 'flex';
}

function cerrarModalAprobar() {
  solicitudAprobarActual = null;
  document.getElementById('modal-aprobar-overlay').style.display = 'none';
}

function confirmarAprobarSolicitud() {
  if (!solicitudAprobarActual) return;
  var actual = solicitudAprobarActual;
  var datos = { solicitud_id: actual.id, csrf_token: SD.csrfToken };
  if (actual.tipo === 'alumno') {
    var cursoId = document.getElementById('aprobar-curso').value;
    if (!cursoId) {
      showToast('Elegí el curso del alumno antes de aprobar.', 'warning');
      return;
    }
    datos.curso_id = cursoId;
  }
  var boton = document.getElementById('btn-confirmar-aprobar');
  boton.disabled = true;

  fetch('index.php?page=directivo/aprobar_solicitud_ajax', {
    method: 'POST',
    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
    body: new URLSearchParams(datos)
  })
    .then(function (r) { return r.json(); })
    .then(function (data) {
      boton.disabled = false;
      if (!data.ok) {
        showToast(data.error || 'No se pudo aprobar la solicitud.', 'error');
        return;
      }
      cerrarModalAprobar();
      aplicarResolucionSolicitudEnDOM(actual.id, 'Aprobada', 'completo');
      showToast(data.curso ? 'Alumno aprobado y matriculado en ' + data.curso + '.' : 'Solicitud aprobada correctamente.', 'success');
      if (data.codigo) mostrarCodigoTutor(data);
    })
    .catch(function () {
      boton.disabled = false;
      showToast('No se pudo aprobar la solicitud. Verificá tu conexión.', 'error');
    });
}

// Muestra (una sola vez) el código de primer acceso de un Padre/Tutor.
function mostrarCodigoTutor(data) {
  document.getElementById('codigo-tutor-valor').textContent = data.codigo;
  document.getElementById('codigo-tutor-email').textContent = data.tutor_email || '';
  document.getElementById('codigo-tutor-info').textContent =
    'Vence en ' + (data.codigo_vence_dias || 7) + ' días. ' +
    (data.email_enviado ? 'También se le envió por email.' : 'No se envió por email (el envío de correos no está configurado): entregáselo personalmente o por teléfono.');
  document.getElementById('modal-codigo-overlay').style.display = 'flex';
}

function cerrarModalCodigo() {
  document.getElementById('codigo-tutor-valor').textContent = '';
  document.getElementById('modal-codigo-overlay').style.display = 'none';
}

function regenerarCodigoTutor(solicitudId) {
  mostrarConfirmacionDirectivo(
    'Generar nuevo código',
    'El código anterior deja de funcionar. ¿Generar uno nuevo para este Padre/Tutor?',
    function () {
      fetch('index.php?page=directivo/regenerar_codigo_tutor_ajax', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: new URLSearchParams({ solicitud_id: solicitudId, csrf_token: SD.csrfToken })
      })
        .then(function (r) { return r.json(); })
        .then(function (data) {
          if (!data.ok) {
            showToast(data.error || 'No se pudo generar el código.', 'error');
            return;
          }
          mostrarCodigoTutor(data);
        })
        .catch(function () {
          showToast('No se pudo generar el código. Verificá tu conexión.', 'error');
        });
    }
  );
}

// Actualiza la fila de una solicitud sin recargar la página: se queda en
// Solicitudes, la fila pasa a mostrar el estado resuelto real.
function aplicarResolucionSolicitudEnDOM(solicitudId, etiqueta, claseIndicador) {
  var celdaEstado = document.getElementById('solicitud-estado-' + solicitudId);
  if (celdaEstado) {
    celdaEstado.innerHTML = '<span class="indicador-estado indicador-estado--' + claseIndicador + '">' + esc(etiqueta) + '</span>';
  }
  var celdaAcciones = document.getElementById('solicitud-acciones-' + solicitudId);
  if (celdaAcciones) {
    celdaAcciones.innerHTML = '<span style="font-size:12px;color:var(--gris-texto)">' + esc(etiqueta) + ' — recién ahora</span>';
  }
}

var solicitudRechazoActual = null;

function abrirModalRechazo(solicitudId) {
  solicitudRechazoActual = solicitudId;
  var textarea = document.getElementById('rechazo-motivo');
  if (textarea) textarea.value = '';
  var overlay = document.getElementById('modal-rechazo-overlay');
  if (overlay) overlay.style.display = 'flex';
}

function cerrarModalRechazo() {
  solicitudRechazoActual = null;
  var overlay = document.getElementById('modal-rechazo-overlay');
  if (overlay) overlay.style.display = 'none';
}

function confirmarRechazoSolicitud() {
  if (!solicitudRechazoActual) return;
  var textarea = document.getElementById('rechazo-motivo');
  var motivo = textarea ? textarea.value.trim() : '';
  if (motivo === '') {
    showToast('Ingresá un motivo de rechazo.', 'warning');
    return;
  }

  var idResuelto = solicitudRechazoActual;
  var body = new URLSearchParams({ solicitud_id: idResuelto, motivo: motivo, csrf_token: SD.csrfToken });
  fetch('index.php?page=directivo/rechazar_solicitud_ajax', {
    method: 'POST',
    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
    body: body
  })
    .then(function (r) { return r.json(); })
    .then(function (data) {
      if (!data.ok) {
        showToast(data.error || 'No se pudo rechazar la solicitud.', 'error');
        return;
      }
      cerrarModalRechazo();
      aplicarResolucionSolicitudEnDOM(idResuelto, 'Rechazada', 'sin-asignar');
      showToast('Solicitud rechazada.', 'success');
    })
    .catch(function () {
      showToast('No se pudo rechazar la solicitud. Verificá tu conexión.', 'error');
    });
}

// ─── REEMPLAZOS ───
var ETIQUETAS_ESTADO_REEMPLAZO = { sin_asignar: 'Sin Asignar', asignado: 'Asignado', realizado: 'Realizado', cancelado: 'Cancelado' };
var CLASES_ESTADO_REEMPLAZO = { sin_asignar: 'sin-asignar', asignado: 'asignado', realizado: 'completo', cancelado: 'sin-asignar' };

function actualizarFilaReemplazoEnDOM(reemplazoId, estado, textoAcciones) {
  var celdaEstado = document.getElementById('reemplazo-estado-' + reemplazoId);
  if (celdaEstado) {
    celdaEstado.innerHTML = '<span class="indicador-estado indicador-estado--' + CLASES_ESTADO_REEMPLAZO[estado] + '">' + ETIQUETAS_ESTADO_REEMPLAZO[estado] + '</span>';
  }
  var celdaAcciones = document.getElementById('reemplazo-acciones-' + reemplazoId);
  if (celdaAcciones) celdaAcciones.innerHTML = textoAcciones;
}

var reemplazoAsignarActual = null;

function abrirModalAsignar(reemplazoId) {
  reemplazoAsignarActual = reemplazoId;
  var select = document.getElementById('asignar-preceptor-select');
  if (select) select.innerHTML = '<option value="">Cargando...</option>';
  var overlay = document.getElementById('modal-asignar-overlay');
  if (overlay) overlay.style.display = 'flex';

  fetch('index.php?page=directivo/preceptores_disponibles_ajax&reemplazo_id=' + encodeURIComponent(reemplazoId))
    .then(function (r) { return r.json(); })
    .then(function (data) {
      if (!select) return;
      if (!data.ok) {
        select.innerHTML = '<option value="">No se pudieron cargar los preceptores</option>';
        return;
      }
      if (data.preceptores.length === 0) {
        select.innerHTML = '<option value="">No hay preceptores disponibles para ese horario</option>';
        return;
      }
      select.innerHTML = data.preceptores
        .map(function (p) { return '<option value="' + p.id + '">' + esc(p.apellido + ', ' + p.nombre) + '</option>'; })
        .join('');
    })
    .catch(function () {
      if (select) select.innerHTML = '<option value="">Error de conexión</option>';
    });
}

function cerrarModalAsignar() {
  reemplazoAsignarActual = null;
  var overlay = document.getElementById('modal-asignar-overlay');
  if (overlay) overlay.style.display = 'none';
}

function confirmarAsignarReemplazo() {
  if (!reemplazoAsignarActual) return;
  var select = document.getElementById('asignar-preceptor-select');
  var preceptorId = select ? select.value : '';
  if (!preceptorId) {
    showToast('Elegí un preceptor.', 'warning');
    return;
  }
  var nombrePreceptor = select.options[select.selectedIndex].textContent;

  var btn = document.getElementById('btn-confirmar-asignar');
  if (btn) btn.disabled = true;
  var idReemplazo = reemplazoAsignarActual;

  var body = new URLSearchParams({ reemplazo_id: idReemplazo, preceptor_id: preceptorId, csrf_token: SD.csrfToken });
  fetch('index.php?page=directivo/asignar_reemplazo_ajax', {
    method: 'POST',
    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
    body: body
  })
    .then(function (r) { return r.json(); })
    .then(function (data) {
      if (btn) btn.disabled = false;
      if (!data.ok) {
        showToast(data.error || 'No se pudo asignar el reemplazo.', 'error');
        return;
      }
      cerrarModalAsignar();
      var acciones = '<div style="font-size:12px;color:var(--gris-texto); margin-bottom:6px;">Cubre: ' + esc(nombrePreceptor) + '</div>'
        + '<button class="btn-accion btn-accion--rechazar" title="Cancelar reemplazo" onclick="cancelarReemplazo(' + idReemplazo + ')">'
        + '<svg viewBox="0 0 24 24" width="16" height="16"><path d="M12 2C6.47 2 2 6.47 2 12s4.47 10 10 10 10-4.47 10-10S17.53 2 12 2zm5 13.59L15.59 17 12 13.41 8.41 17 7 15.59 10.59 12 7 8.41 8.41 7 12 10.59 15.59 7 17 8.41 13.41 12 17 15.59z"/></svg></button>';
      actualizarFilaReemplazoEnDOM(idReemplazo, 'asignado', acciones);
      showToast('Reemplazo asignado correctamente.', 'success');
    })
    .catch(function () {
      if (btn) btn.disabled = false;
      showToast('No se pudo asignar el reemplazo. Verificá tu conexión.', 'error');
    });
}

function marcarRealizadoReemplazo(reemplazoId) {
  var body = new URLSearchParams({ reemplazo_id: reemplazoId, csrf_token: SD.csrfToken });
  fetch('index.php?page=directivo/marcar_realizado_reemplazo_ajax', {
    method: 'POST',
    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
    body: body
  })
    .then(function (r) { return r.json(); })
    .then(function (data) {
      if (!data.ok) {
        showToast(data.error || 'No se pudo marcar como realizado.', 'error');
        return;
      }
      actualizarFilaReemplazoEnDOM(reemplazoId, 'realizado', '<span style="font-size:12px;color:var(--gris-texto)">—</span>');
      showToast('Reemplazo marcado como realizado.', 'success');
    })
    .catch(function () {
      showToast('No se pudo marcar como realizado. Verificá tu conexión.', 'error');
    });
}

function cancelarReemplazo(reemplazoId) {
  var body = new URLSearchParams({ reemplazo_id: reemplazoId, csrf_token: SD.csrfToken });
  fetch('index.php?page=directivo/cancelar_reemplazo_ajax', {
    method: 'POST',
    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
    body: body
  })
    .then(function (r) { return r.json(); })
    .then(function (data) {
      if (!data.ok) {
        showToast(data.error || 'No se pudo cancelar el reemplazo.', 'error');
        return;
      }
      actualizarFilaReemplazoEnDOM(reemplazoId, 'cancelado', '<span style="font-size:12px;color:var(--gris-texto)">—</span>');
      showToast('Reemplazo cancelado.', 'success');
    })
    .catch(function () {
      showToast('No se pudo cancelar el reemplazo. Verificá tu conexión.', 'error');
    });
}

// ─── FILTRO DE REEMPLAZOS POR TURNO (cliente, sobre filas ya renderizadas) ───
function filtrarReemplazosPorTurno(selectEl) {
  var turno = (selectEl.value || '').toLowerCase();
  var filas = document.querySelectorAll('#seccion-reemplazos tbody tr[data-turno]');
  filas.forEach(function (fila) {
    var mostrar = !turno || (fila.getAttribute('data-turno') || '').toLowerCase() === turno;
    fila.style.display = mostrar ? '' : 'none';
  });
}

// ─── FILTRO DE ASISTENCIA INSTITUCIONAL (real, vía AJAX) ───
function actualizarAsistenciaInstitucional() {
  var anio = document.getElementById('filtro-asistencia-anio').value;
  var division = document.getElementById('filtro-asistencia-division').value;
  var fecha = document.getElementById('filtro-asistencia-fecha').value;
  var body = new URLSearchParams({ anio: anio, division: division, fecha: fecha, csrf_token: SD.csrfToken });

  fetch('index.php?page=directivo/filtrar_asistencia_ajax', {
    method: 'POST',
    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
    body: body
  })
    .then(function (r) { return r.json(); })
    .then(function (data) {
      if (!data.ok) {
        showToast(data.error || 'No se pudo actualizar la asistencia institucional.', 'error');
        return;
      }
      document.getElementById('asistencia-institucional-tbody').innerHTML = data.html;
      showToast('Asistencia institucional actualizada (' + data.total + ' registros).', 'success');
    })
    .catch(function () {
      showToast('No se pudo actualizar. Verificá tu conexión.', 'error');
    });
}

// ─── NUEVO REEMPLAZO (crear real) ───
function abrirModalNuevoReemplazo() {
  var fecha = document.getElementById('nr-fecha');
  var curso = document.getElementById('nr-curso');
  var motivo = document.getElementById('nr-motivo');
  if (fecha) fecha.value = fechaDeHoyDirectivo();
  if (curso) curso.value = '';
  if (motivo) motivo.value = '';
  resetearSelectsNuevoReemplazo('Elegí primero fecha y curso...');
  var overlay = document.getElementById('modal-nuevo-reemplazo-overlay');
  if (overlay) overlay.style.display = 'flex';
}

function cerrarModalNuevoReemplazo() {
  var overlay = document.getElementById('modal-nuevo-reemplazo-overlay');
  if (overlay) overlay.style.display = 'none';
}

function fechaDeHoyDirectivo() {
  return new Date().toLocaleDateString('en-CA', { timeZone: 'America/Argentina/Buenos_Aires' });
}

function resetearSelectsNuevoReemplazo(mensaje) {
  var materia = document.getElementById('nr-materia');
  var preceptor = document.getElementById('nr-preceptor');
  if (materia) materia.innerHTML = '<option value="">' + esc(mensaje) + '</option>';
  if (preceptor) preceptor.innerHTML = '<option value="">' + esc(mensaje) + '</option>';
}

// Se llama cuando cambian fecha o curso: recarga materias/preceptores REALES
// de ese curso para ese día (asignaciones_materias / preceptor_cursos) —
// nunca se deja tipear un horario o preceptor a mano.
function onCambioFechaOCursoNuevoReemplazo() {
  var fecha = document.getElementById('nr-fecha').value;
  var cursoId = document.getElementById('nr-curso').value;
  if (!fecha || !cursoId) {
    resetearSelectsNuevoReemplazo('Elegí primero fecha y curso...');
    return;
  }
  resetearSelectsNuevoReemplazo('Cargando...');

  fetch('index.php?page=directivo/materias_de_curso_fecha_ajax&curso_id=' + encodeURIComponent(cursoId) + '&fecha=' + encodeURIComponent(fecha))
    .then(function (r) { return r.json(); })
    .then(function (data) {
      var materia = document.getElementById('nr-materia');
      var preceptor = document.getElementById('nr-preceptor');
      if (!data.ok) {
        if (materia) materia.innerHTML = '<option value="">' + esc(data.error || 'Error') + '</option>';
        return;
      }
      if (materia) {
        materia.innerHTML = data.materias.length
          ? data.materias.map(function (m) { return '<option value="' + m.materiaId + '">' + esc(m.materiaNombre + ' (' + m.horaInicio + ' – ' + m.horaFin + ')') + '</option>'; }).join('')
          : '<option value="">Ese curso no tiene clases agendadas ese día</option>';
      }
      if (preceptor) {
        preceptor.innerHTML = data.preceptores.length
          ? data.preceptores.map(function (p) { return '<option value="' + p.id + '">' + esc(p.apellido + ', ' + p.nombre) + (p.esTitular ? ' (titular)' : ' (taller)') + '</option>'; }).join('')
          : '<option value="">Ese curso no tiene preceptor asignado</option>';
      }
    })
    .catch(function () {
      resetearSelectsNuevoReemplazo('Error de conexión');
    });
}

function confirmarNuevoReemplazo() {
  var fecha = document.getElementById('nr-fecha').value;
  var cursoId = document.getElementById('nr-curso').value;
  var materiaId = document.getElementById('nr-materia').value;
  var preceptorId = document.getElementById('nr-preceptor').value;
  var prioridad = document.getElementById('nr-prioridad').value;
  var motivo = document.getElementById('nr-motivo').value.trim();

  if (!fecha || !cursoId) { showToast('Elegí fecha y curso.', 'warning'); return; }
  if (!materiaId) { showToast('Elegí una materia agendada para ese curso ese día.', 'warning'); return; }
  if (!preceptorId) { showToast('Elegí el preceptor titular.', 'warning'); return; }
  if (!motivo) { showToast('Ingresá un motivo.', 'warning'); return; }

  var btn = document.getElementById('btn-crear-reemplazo');
  if (btn) btn.disabled = true;

  var body = new URLSearchParams({
    fecha: fecha, curso_id: cursoId, materia_id: materiaId,
    preceptor_titular_id: preceptorId, prioridad: prioridad, motivo: motivo,
    csrf_token: SD.csrfToken
  });

  fetch('index.php?page=directivo/crear_reemplazo_ajax', {
    method: 'POST',
    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
    body: body
  })
    .then(function (r) { return r.json(); })
    .then(function (data) {
      if (btn) btn.disabled = false;
      if (!data.ok) {
        showToast(data.error || 'No se pudo crear el reemplazo.', 'error');
        return;
      }
      cerrarModalNuevoReemplazo();
      showToast('Reemplazo creado correctamente.', 'success');
      // A diferencia de aprobar/asignar/cancelar (que actualizan una fila que
      // ya existe en la tabla), un reemplazo nuevo no tiene fila en el DOM
      // todavía — acá sí hace falta traer la tabla actualizada del servidor.
      // Se guarda la sección activa (mostrarSeccion ya la persiste) y se
      // restaura sola al volver a cargar.
      setTimeout(function () { location.reload(); }, 900);
    })
    .catch(function () {
      if (btn) btn.disabled = false;
      showToast('No se pudo crear el reemplazo. Verificá tu conexión.', 'error');
    });
}

// ─── NOTIFICACIONES (marcar como leída, real) ───
function marcarNotificacionLeida(notificacionId, elemento) {
  postJSON('index.php?page=directivo/marcar_notificacion_leida_ajax', { notificacion_id: notificacionId })
    .then(function (data) {
      if (!data.ok) {
        showToast(data.error || 'No se pudo marcar como leída.', 'error');
        return;
      }
      if (elemento) {
        elemento.style.cursor = 'default';
        elemento.style.backgroundColor = '#fafafa';
        elemento.removeAttribute('onclick');
        var punto = elemento.querySelector('.item-notificacion__punto-lectura');
        if (punto) {
          punto.classList.remove('item-notificacion__punto-lectura--no-leida');
          punto.classList.add('item-notificacion__punto-lectura--leida');
        }
      }
    })
    .catch(function () {
      showToast('No se pudo marcar como leída. Verificá tu conexión.', 'error');
    });
}

// ─── PERFIL (editar datos reales) ───
function abrirModalPerfil() {
  var u = SD.usuario || {};
  var campos = { 'perfil-nombre': u.nombre, 'perfil-apellido': u.apellido, 'perfil-email': u.email, 'perfil-telefono': u.telefono };
  Object.keys(campos).forEach(function (id) {
    var el = document.getElementById(id);
    if (el) el.value = campos[id] || '';
  });
  var overlay = document.getElementById('modal-perfil-overlay');
  if (overlay) overlay.style.display = 'flex';
}

function cerrarModalPerfil() {
  var overlay = document.getElementById('modal-perfil-overlay');
  if (overlay) overlay.style.display = 'none';
}

function guardarPerfilDirectivo() {
  var nombre = (document.getElementById('perfil-nombre') || {}).value || '';
  var apellido = (document.getElementById('perfil-apellido') || {}).value || '';
  var email = (document.getElementById('perfil-email') || {}).value || '';
  var telefono = (document.getElementById('perfil-telefono') || {}).value || '';

  var btn = document.getElementById('btn-guardar-perfil');
  if (btn) btn.disabled = true;

  var body = new URLSearchParams({
    nombre: nombre.trim(),
    apellido: apellido.trim(),
    email: email.trim(),
    telefono: telefono.trim(),
    csrf_token: SD.csrfToken
  });

  fetch('index.php?page=directivo/actualizar_perfil_ajax', {
    method: 'POST',
    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
    body: body
  })
    .then(function (r) { return r.json(); })
    .then(function (data) {
      if (btn) btn.disabled = false;
      if (!data.ok) {
        showToast(data.error || 'No se pudo guardar el perfil.', 'error');
        return;
      }
      cerrarModalPerfil();
      // Actualiza en el DOM (encabezado del panel + tarjeta de perfil) sin
      // recargar: SD.usuario también se refresca para que reabrir el modal
      // muestre los valores nuevos.
      SD.usuario = { nombre: nombre.trim(), apellido: apellido.trim(), email: email.trim(), telefono: telefono.trim() };
      var nombreCompleto = SD.usuario.apellido ? (SD.usuario.nombre + ' ' + SD.usuario.apellido) : SD.usuario.nombre;
      document.querySelectorAll('.perfil-nombre').forEach(function (el) { el.textContent = nombreCompleto; });
      document.querySelectorAll('[data-perfil]').forEach(function (el) {
        el.textContent = SD.usuario[el.getAttribute('data-perfil')] || '—';
      });
      showToast('Perfil actualizado correctamente.', 'success');
    })
    .catch(function () {
      if (btn) btn.disabled = false;
      showToast('No se pudo guardar el perfil. Verificá tu conexión.', 'error');
    });
}




// ─── ALUMNOS CON MUCHAS FALTAS (reglas §16) ───
// La tarjeta del Panel muestra el resumen; "Ver todos" abre la tabla completa
// con los filtros y el botón "Marcar acta realizada".
function verAlumnosConFaltas() {
  mostrarSeccion('alertas', null);
  window.scrollTo(0, 0);
}

function filtrarAlertas() {
  var curso = document.getElementById('filtro-alerta-curso').value;
  var nivel = document.getElementById('filtro-alerta-nivel').value;
  var soloPendientes = document.getElementById('filtro-alerta-pendientes').checked;
  document.querySelectorAll('.fila-alerta').forEach(function (fila) {
    var visible = (!curso || fila.dataset.curso === curso)
      && (!nivel || fila.dataset.nivel === nivel)
      && (!soloPendientes || fila.dataset.actaPendiente === '1');
    fila.style.display = visible ? '' : 'none';
  });
}

var actaActual = null;

function abrirModalActa(alumnoId, umbral, nombre) {
  actaActual = { alumnoId: alumnoId, umbral: umbral };
  document.getElementById('acta-texto').textContent = 'Registrar que se labró el acta formal de inasistencias de ' + nombre + '.';
  document.getElementById('acta-observaciones').value = '';
  document.getElementById('modal-acta-overlay').style.display = 'flex';
}

function cerrarModalActa() {
  actaActual = null;
  document.getElementById('modal-acta-overlay').style.display = 'none';
}

function confirmarActa() {
  if (!actaActual) return;
  var actual = actaActual;
  var boton = document.getElementById('btn-confirmar-acta');
  boton.disabled = true;
  fetch('index.php?page=directivo/marcar_acta_ajax', {
    method: 'POST',
    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
    body: new URLSearchParams({
      alumno_id: actual.alumnoId,
      umbral: actual.umbral,
      observaciones: document.getElementById('acta-observaciones').value.trim(),
      csrf_token: SD.csrfToken
    })
  })
    .then(function (r) { return r.json(); })
    .then(function (data) {
      boton.disabled = false;
      if (!data.ok) { showToast(data.error || 'No se pudo registrar el acta.', 'error'); return; }
      var celda = document.getElementById('acta-celda-' + actual.alumnoId + '-acta');
      if (celda) {
        celda.innerHTML = '<span class="indicador-estado indicador-estado--completo">Realizada</span>';
        var fila = celda.closest('.fila-alerta');
        if (fila) fila.dataset.actaPendiente = '0';
      }
      actualizarResumenActas();
      cerrarModalActa();
      showToast('Acta registrada.', 'success');
    })
    .catch(function () {
      boton.disabled = false;
      showToast('No se pudo registrar el acta. Verificá tu conexión.', 'error');
    });
}

// Recalcula las actas pendientes de la tarjeta del Panel después de registrar una.
function actualizarResumenActas() {
  var pendientes = document.querySelectorAll('.fila-alerta[data-acta-pendiente="1"]').length;
  var contador = document.getElementById('contador-actas-pendientes');
  if (contador) contador.textContent = pendientes;
  var texto = document.getElementById('resumen-actas-pendientes');
  if (texto) texto.textContent = pendientes === 0 ? 'Sin actas pendientes.' : (pendientes === 1 ? '1 acta pendiente.' : pendientes + ' actas pendientes.');
}

// ─── COMUNICADOS (los publica el Directivo; los demás roles solo los leen) ───
var comunicadosDirectivo = SD.comunicados || [];
var PRIORIDAD_BADGE = { normal: 'inactive', alta: 'pending', urgente: 'danger' };

function fechaCorta(iso) {
  if (!iso) return '';
  var p = iso.split('-');
  return p[2] + '/' + p[1] + '/' + p[0];
}

function estadoComunicado(c) {
  if (!c.activo) return 'inactivo';
  if (c.vencido) return 'vencido';
  return c.programado ? 'programado' : 'activo';
}

function renderComunicados() {
  var tbody = document.getElementById('tabla-comunicados');
  if (!tbody) return;
  var vigentes = comunicadosDirectivo.filter(function (c) { return estadoComunicado(c) === 'activo'; }).length;
  document.getElementById('com-total').textContent = comunicadosDirectivo.length;
  document.getElementById('com-activos').textContent = vigentes;
  document.getElementById('com-inactivos').textContent = comunicadosDirectivo.length - vigentes;

  var estado = document.getElementById('filtro-com-estado').value;
  var prioridad = document.getElementById('filtro-com-prioridad').value;
  var texto = document.getElementById('filtro-com-texto').value.trim().toLowerCase();
  var lista = comunicadosDirectivo.filter(function (c) {
    return (!estado || estadoComunicado(c) === estado)
      && (!prioridad || c.prioridad === prioridad)
      && (!texto || (c.titulo + ' ' + c.contenido).toLowerCase().indexOf(texto) !== -1);
  });
  if (!lista.length) {
    tbody.innerHTML = '<tr><td colspan="6" class="estado-vacio">' + (comunicadosDirectivo.length ? 'Ningún comunicado coincide con los filtros.' : 'Todavía no hay comunicados. Publicá el primero con "Nuevo comunicado".') + '</td></tr>';
    return;
  }
  var etiquetaEstado = { activo: '<span class="status-badge active">Activo</span>', inactivo: '<span class="status-badge inactive">Inactivo</span>', vencido: '<span class="status-badge pending">Vencido</span>', programado: '<span class="status-badge info">Programado</span>' };
  tbody.innerHTML = lista.map(function (c) {
    var est = estadoComunicado(c);
    return '<tr data-comunicado="' + c.id + '">'
      + '<td class="celda"><div class="comunicado-titulo">' + esc(c.titulo) + '</div><div class="comunicado-texto">' + esc(c.contenido) + '</div></td>'
      + '<td class="celda">' + esc(c.destinatarios) + '</td>'
      + '<td class="celda"><span class="status-badge ' + (PRIORIDAD_BADGE[c.prioridad] || 'inactive') + '">' + esc(c.prioridad.charAt(0).toUpperCase() + c.prioridad.slice(1)) + '</span></td>'
      + '<td class="celda comunicado-vigencia">Desde ' + fechaCorta(c.desde || c.publicado) + '<br>' + (c.vence ? 'Hasta ' + fechaCorta(c.vence) : 'Sin vencimiento') + '</td>'
      + '<td class="celda">' + etiquetaEstado[est] + '</td>'
      + '<td class="celda al-derecha"><div class="acciones-fila">'
      + '<button type="button" class="btn-outline btn-sm" onclick="abrirModalComunicado(' + c.id + ')">Editar</button>'
      + '<button type="button" class="' + (c.activo ? 'btn-danger' : 'btn-primary-sm') + ' btn-sm" onclick="cambiarEstadoComunicado(' + c.id + ')">' + (c.activo ? 'Desactivar' : 'Activar') + '</button>'
      + '</div></td></tr>';
  }).join('');
}

function abrirModalComunicado(id) {
  var c = id ? comunicadosDirectivo.find(function (x) { return x.id === id; }) : null;
  document.getElementById('modal-comunicado-titulo').textContent = c ? 'Editar comunicado' : 'Nuevo comunicado';
  document.getElementById('btn-guardar-comunicado').textContent = c ? 'Guardar cambios' : 'Publicar';
  document.getElementById('com-id').value = c ? c.id : '';
  document.getElementById('com-titulo').value = c ? c.titulo : '';
  document.getElementById('com-contenido').value = c ? c.contenido : '';
  document.getElementById('com-prioridad').value = c ? c.prioridad : 'normal';
  document.getElementById('com-desde').value = c ? c.desde : '';
  var vence = document.getElementById('com-vence');
  vence.value = c ? c.vence : '';
  // Al editar uno ya vencido se puede dejar su fecha tal cual o extenderla.
  vence.min = c && c.vence && c.vence < SD.hoy ? c.vence : SD.hoy;
  var roles = c ? c.roles : ['todos'];
  document.querySelectorAll('#com-destinatarios input').forEach(function (cb) { cb.checked = roles.indexOf(cb.value) !== -1; });
  document.getElementById('modal-comunicado').style.display = 'flex';
  document.getElementById('com-titulo').focus();
}

function cerrarModalComunicado() {
  document.getElementById('modal-comunicado').style.display = 'none';
}

function enviarComunicado(ruta, datos, boton) {
  if (boton) boton.disabled = true;
  datos.append('csrf_token', SD.csrfToken);
  return fetch('index.php?page=' + ruta, { method: 'POST', body: datos })
    .then(function (r) { return r.json(); })
    .then(function (data) {
      if (boton) boton.disabled = false;
      if (!data.ok) { showToast(data.error || 'No se pudo guardar el comunicado.', 'error'); return false; }
      comunicadosDirectivo = data.comunicados || comunicadosDirectivo;
      renderComunicados();
      showToast(data.mensaje, 'success');
      return true;
    })
    .catch(function () {
      if (boton) boton.disabled = false;
      showToast('No se pudo guardar el comunicado. Verificá tu conexión.', 'error');
      return false;
    });
}

function guardarComunicado(ev) {
  ev.preventDefault();
  var form = document.getElementById('form-comunicado');
  if (!form.querySelector('#com-destinatarios input:checked')) {
    showToast('Elegí al menos un destinatario.', 'error');
    return;
  }
  enviarComunicado('directivo/guardar_comunicado_ajax', new FormData(form), document.getElementById('btn-guardar-comunicado'))
    .then(function (ok) { if (ok) cerrarModalComunicado(); });
}

function cambiarEstadoComunicado(id) {
  var c = comunicadosDirectivo.find(function (x) { return x.id === id; });
  if (!c) return;
  if (c.activo && !confirm('¿Desactivar "' + c.titulo + '"? Deja de mostrarse a los destinatarios.')) return;
  var datos = new FormData();
  datos.append('id', id);
  enviarComunicado('directivo/estado_comunicado_ajax', datos, null);
}

// "Toda la comunidad" y los roles sueltos se excluyen entre sí.
document.addEventListener('change', function (ev) {
  var cb = ev.target;
  if (!cb.closest || !cb.closest('#com-destinatarios') || !cb.checked) return;
  document.querySelectorAll('#com-destinatarios input').forEach(function (otro) {
    if (otro !== cb && (cb.value === 'todos' || otro.value === 'todos')) otro.checked = false;
  });
});

// ─── MENSAJES INSTITUCIONALES (Directivo ↔ Administración) ───
var conversacionesDirectivo = SD.conversaciones || [];
var conversacionActivaDirectivo = null;

function actualizarContadorMensajesDirectivo() {
  var total = conversacionesDirectivo.reduce(function (acc, c) { return acc + (c.noLeidos || 0); }, 0);
  var el = document.getElementById('nav-contador-mensajes');
  if (el) { el.textContent = total; el.style.display = total > 0 ? '' : 'none'; }
}

// Texto del buscador de la bandeja (filtra por nombre o último mensaje).
var filtroBandejaDirectivo = '';
function filtrarBandejaDirectivo(q) {
  filtroBandejaDirectivo = String(q || '').trim().toLowerCase();
  renderBandejaDirectivo();
}

function renderBandejaDirectivo() {
  var lista = document.getElementById('bandeja-lista');
  if (!lista) return;
  if (conversacionesDirectivo.length === 0) {
    lista.innerHTML = '<div class="msg-vacio">No tenés conversaciones con Administración.</div>';
    return;
  }
  var visibles = conversacionesDirectivo.filter(function (c) {
    if (!filtroBandejaDirectivo) return true;
    var ultimo = c.mensajes.length ? c.mensajes[c.mensajes.length - 1].texto : '';
    return (c.nombre + ' ' + ultimo).toLowerCase().indexOf(filtroBandejaDirectivo) !== -1;
  });
  if (visibles.length === 0) {
    lista.innerHTML = '<div class="msg-vacio">Ninguna conversación coincide con la búsqueda.</div>';
    return;
  }
  var avatar = '<div class="msg-avatar"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="8" r="4"/><path d="M4 20c0-4 3.6-7 8-7s8 3 8 7"/></svg></div>';
  lista.innerHTML = visibles.map(function (c) {
    var ultimoMsg = c.mensajes.length ? c.mensajes[c.mensajes.length - 1] : null;
    return '<div class="msg-item' + (c.id === conversacionActivaDirectivo ? ' active' : '') + '" onclick="abrirConversacionDirectivo(' + c.id + ')">'
      + avatar
      + '<div class="msg-info"><div class="msg-from">' + esc(c.nombre) + '</div>'
      + (c.rol ? '<div class="msg-alumno">' + esc(c.rol) + '</div>' : '')
      + '<div class="msg-preview">' + esc(ultimoMsg ? ultimoMsg.texto : '(sin mensajes)') + '</div></div>'
      + '<div class="msg-meta"><div class="msg-time">' + esc(ultimoMsg ? ultimoMsg.hora : '') + '</div>'
      + (c.noLeidos > 0 ? '<div class="msg-unread">' + c.noLeidos + '</div>' : '') + '</div></div>';
  }).join('');
}

function renderMensajesConversacionDirectivo() {
  var c = conversacionesDirectivo.find(function (x) { return x.id === conversacionActivaDirectivo; });
  if (!c) return;
  document.getElementById('bandeja-vacio').style.display = 'none';
  document.getElementById('bandeja-chat').style.display = 'flex';
  document.getElementById('bandeja-cabecera').textContent = c.nombre;
  document.getElementById('bandeja-subtitulo').textContent = c.rol || '';
  var cont = document.getElementById('bandeja-mensajes');
  cont.innerHTML = c.mensajes.map(function (m) {
    return '<div class="bubble ' + (m.propio ? 'bubble-out' : 'bubble-in') + '">'
      + '<div>' + esc(m.texto) + '</div><div class="bubble-time">' + esc(m.hora) + '</div></div>';
  }).join('');
  cont.scrollTop = cont.scrollHeight;
}

// En celular la bandeja y el chat se muestran de a uno (igual que en el Preceptor).
function cerrarChatDirectivo() {
  var layout = document.getElementById('bandeja-layout');
  if (layout) layout.classList.remove('chat-abierto');
}

function abrirConversacionDirectivo(id) {
  conversacionActivaDirectivo = id;
  if (window.Polling) Polling.ahora('mensajes');
  var c = conversacionesDirectivo.find(function (x) { return x.id === id; });
  if (c && c.noLeidos > 0) {
    c.noLeidos = 0;
    fetch('index.php?page=directivo/leer_conversacion_ajax', {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: new URLSearchParams({ conversacion_id: id, csrf_token: SD.csrfToken })
    }).catch(function () {});
    actualizarContadorMensajesDirectivo();
  }
  renderBandejaDirectivo();
  renderMensajesConversacionDirectivo();
  var layout = document.getElementById('bandeja-layout');
  if (layout) layout.classList.add('chat-abierto');
}

function postMensajeDirectivo(datos) {
  datos.csrf_token = SD.csrfToken;
  return fetch('index.php?page=directivo/enviar_mensaje_ajax', {
    method: 'POST',
    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
    body: new URLSearchParams(datos)
  }).then(function (r) { return r.json(); });
}

function enviarMensajeDirectivo() {
  var campo = document.getElementById('bandeja-texto');
  var texto = campo.value.trim();
  if (!texto || !conversacionActivaDirectivo) return;
  var boton = document.getElementById('btn-bandeja-enviar');
  boton.disabled = true;
  postMensajeDirectivo({ conversacion_id: conversacionActivaDirectivo, contenido: texto })
    .then(function (data) {
      boton.disabled = false;
      if (!data.ok) { showToast(data.error || 'No se pudo enviar el mensaje.', 'error'); return; }
      var c = conversacionesDirectivo.find(function (x) { return x.id === conversacionActivaDirectivo; });
      if (c) { c.mensajes.push({ id: data.mensajeId, propio: true, texto: texto, hora: data.hora }); c.ultimoId = data.mensajeId; }
      campo.value = '';
      renderBandejaDirectivo();
      renderMensajesConversacionDirectivo();
    })
    .catch(function () { boton.disabled = false; showToast('No se pudo enviar el mensaje. Verificá tu conexión.', 'error'); });
}

function abrirModalNuevoMensajeDirectivo() {
  document.getElementById('nuevo-msg-texto').value = '';
  document.getElementById('modal-nuevo-msg-overlay').style.display = 'flex';
}

function cerrarModalNuevoMensajeDirectivo() {
  document.getElementById('modal-nuevo-msg-overlay').style.display = 'none';
}

function enviarNuevoMensajeDirectivo() {
  var texto = document.getElementById('nuevo-msg-texto').value.trim();
  var destinatario = document.getElementById('nuevo-msg-admin').value;
  if (!texto || !destinatario) { showToast('Escribí el mensaje.', 'warning'); return; }
  var boton = document.getElementById('btn-nuevo-msg');
  boton.disabled = true;
  postMensajeDirectivo({ destinatario_id: destinatario, contenido: texto })
    .then(function (data) {
      boton.disabled = false;
      if (!data.ok) { showToast(data.error || 'No se pudo enviar el mensaje.', 'error'); return; }
      showToast('Mensaje enviado.', 'success');
      cerrarModalNuevoMensajeDirectivo();
      setTimeout(function () { location.reload(); }, 700);
    })
    .catch(function () { boton.disabled = false; showToast('No se pudo enviar el mensaje. Verificá tu conexión.', 'error'); });
}


// ─── POLLING (mensajes cada 12 s, notificaciones cada 45 s) ───
var ultimaNotifIdDirectivo = SD.ultimaNotifId || 0;

if (window.Polling) {
  Polling.iniciar({
    url: 'index.php?page=directivo/poll_ajax',
    csrfToken: SD.csrfToken,
    mensajes: {
      intervalo: 12000,
      conversacionAbierta: function () {
        var seccion = document.getElementById('seccion-mensajes');
        return seccion && seccion.classList.contains('seccion--activa') ? conversacionActivaDirectivo : null;
      },
      ultimoMensajeId: function () {
        var c = conversacionesDirectivo.find(function (x) { return x.id === conversacionActivaDirectivo; });
        if (!c) return 0;
        return c.mensajes.reduce(function (max, m) { return Math.max(max, m.id || 0); }, 0);
      },
      onConversaciones: function (lista) {
        var cambio = false;
        var nueva = false;
        lista.forEach(function (c) {
          var local = conversacionesDirectivo.find(function (x) { return x.id === c.id; });
          if (!local) {
            // Conversación nueva iniciada por Administración: se agrega sin recargar.
            if (!c.otro) return;
            conversacionesDirectivo.unshift({ id: c.id, nombre: c.otro.nombre, rol: c.otro.rolNombre, noLeidos: c.noLeidos, ultimoId: 0, mensajes: [] });
            nueva = true;
            cambio = true;
            return;
          }
          var noLeidos = c.id === conversacionActivaDirectivo && document.getElementById('seccion-mensajes').classList.contains('seccion--activa') ? 0 : c.noLeidos;
          if (local.noLeidos !== noLeidos) { local.noLeidos = noLeidos; cambio = true; }
        });
        if (nueva) {
          showToast('Administración inició una conversación nueva.', 'info');
        }
        if (cambio) { actualizarContadorMensajesDirectivo(); renderBandejaDirectivo(); }
      },
      onMensajes: function (conversacionId, nuevos) {
        var c = conversacionesDirectivo.find(function (x) { return x.id === conversacionId; });
        if (!c) return;
        var ids = {};
        c.mensajes.forEach(function (m) { ids[m.id] = true; });
        var agregados = 0;
        nuevos.forEach(function (n) {
          if (ids[n.id]) return;
          c.mensajes.push({ id: n.id, propio: n.propio, texto: n.texto, hora: n.hora });
          agregados++;
        });
        if (agregados) { renderBandejaDirectivo(); renderMensajesConversacionDirectivo(); }
      }
    },
    notificaciones: {
      intervalo: 45000,
      ultimoId: function () { return ultimaNotifIdDirectivo; },
      onNotificaciones: function (noLeidas, nuevas, ultimoId) {
        var el = document.getElementById('nav-contador-notificaciones');
        if (el) { el.textContent = noLeidas; el.style.display = noLeidas > 0 ? '' : 'none'; }
        if (nuevas.length) {
          showToast(nuevas.length === 1 ? 'Nueva notificación: ' + nuevas[0].titulo : nuevas.length + ' notificaciones nuevas (recargá para verlas en la lista).', 'info');
        }
        ultimaNotifIdDirectivo = Math.max(ultimaNotifIdDirectivo, ultimoId || 0);
      }
    }
  });
}

// ─── CORRECCIONES (meses cerrados, anulaciones, justificaciones fuera de término) ───
var ETIQUETAS_ESTADO_ALUMNO = {
  presente: 'Presente', ausente: 'Ausente', llegada_tarde: 'Llegada tarde',
  ausente_con_presente: 'Ausente con presente', justificado: 'Justificado', retirado_anticipado: 'Retirado anticipado'
};
var ETIQUETAS_ESTADO_REGISTRO = { abierta: 'Abierta', cerrada: 'Cerrada', modificada: 'Modificada', anulada: 'Anulada' };
var CLASES_ESTADO_REGISTRO = { abierta: 'sin-asignar', cerrada: 'completo', modificada: 'en-proceso', anulada: 'sin-asignar' };
var correccionActual = null;
var anulacionActual = null;

function cerrarModalDirectivo(id) {
  var overlay = document.getElementById(id);
  if (overlay) overlay.style.display = 'none';
}

function filaRegistroCorreccion(r) {
  var acciones = '';
  if (r.estado !== 'anulada') {
    acciones = (r.mesAbierto
        ? '<span style="font-size:12px;color:var(--gris-texto);margin-right:8px;">Mes abierto: lo corrige el preceptor</span>'
        : '<button class="btn-outline" style="padding:6px 12px;margin-right:6px;" onclick="abrirCorreccion(' + r.id + ')">Corregir</button>')
      + '<button class="btn-outline" style="padding:6px 12px;color:var(--rojo);" onclick="abrirAnulacion(' + r.id + ')">Anular</button>';
  }
  return '<tr id="correccion-registro-' + r.id + '">'
    + '<td>' + esc(r.fecha) + '<div style="font-size:12px;color:var(--gris-texto)">' + esc(r.horario) + '</div></td>'
    + '<td>' + esc(r.materia) + '</td>'
    + '<td>' + esc(r.preceptor) + '</td>'
    + '<td><span class="indicador-estado indicador-estado--' + esc(CLASES_ESTADO_REGISTRO[r.estado] || 'sin-asignar') + '">' + esc(ETIQUETAS_ESTADO_REGISTRO[r.estado] || r.estado) + '</span>'
    + (r.mesAbierto ? '' : ' <span style="font-size:11px;color:var(--gris-texto)">mes cerrado</span>') + '</td>'
    + '<td style="white-space:nowrap;">' + acciones + '</td></tr>';
}

function buscarRegistrosCorreccion() {
  var curso = document.getElementById('correcciones-curso').value;
  var fecha = document.getElementById('correcciones-fecha').value;
  var tbody = document.getElementById('correcciones-tbody');
  if (!curso) { showToast('Elegí un curso.', 'error'); return; }
  tbody.innerHTML = '<tr><td colspan="5" style="text-align:center;color:var(--gris-texto)">Buscando...</td></tr>';
  fetch('index.php?page=directivo/correcciones_registros_ajax&curso_id=' + encodeURIComponent(curso) + '&fecha=' + encodeURIComponent(fecha))
    .then(function (r) { return r.json(); })
    .then(function (data) {
      if (!data.ok) { tbody.innerHTML = '<tr><td colspan="5" style="text-align:center;color:var(--rojo)">' + esc(data.error || 'Error') + '</td></tr>'; return; }
      tbody.innerHTML = data.registros.length
        ? data.registros.map(filaRegistroCorreccion).join('')
        : '<tr><td colspan="5" style="text-align:center;color:var(--gris-texto)">No hay registros para ese curso' + (fecha ? ' en esa fecha' : '') + '.</td></tr>';
    })
    .catch(function () { tbody.innerHTML = '<tr><td colspan="5" style="text-align:center;color:var(--rojo)">Error de conexión.</td></tr>'; });
}

function abrirCorreccion(registroId) {
  fetch('index.php?page=directivo/detalle_correccion_ajax&registro_id=' + encodeURIComponent(registroId))
    .then(function (r) { return r.json(); })
    .then(function (data) {
      if (!data.ok) { showToast(data.error || 'No se pudo abrir el registro.', 'error'); return; }
      correccionActual = data;
      document.getElementById('correccion-titulo').textContent = 'Corregir registro del ' + data.fecha;
      var opciones = Object.keys(ETIQUETAS_ESTADO_ALUMNO);
      document.getElementById('correccion-alumnos').innerHTML = data.alumnos.map(function (a) {
        return '<div style="display:flex;justify-content:space-between;align-items:center;gap:12px;padding:8px 0;border-bottom:1px solid #F1F3F5;">'
          + '<span style="font-size:14px;">' + esc(a.nombre) + '</span>'
          + '<select class="filter-input" style="min-width:190px;" data-alumno="' + esc(a.id) + '" data-original="' + esc(a.estado) + '">'
          + opciones.map(function (o) { return '<option value="' + o + '"' + (o === a.estado ? ' selected' : '') + '>' + esc(ETIQUETAS_ESTADO_ALUMNO[o]) + '</option>'; }).join('')
          + '</select></div>';
      }).join('');
      document.getElementById('correccion-motivo').value = '';
      document.getElementById('modal-correccion-overlay').style.display = 'flex';
    })
    .catch(function () { showToast('Error de conexión.', 'error'); });
}

function guardarCorreccion() {
  if (!correccionActual) return;
  var motivo = document.getElementById('correccion-motivo').value.trim();
  if (motivo.length < 5) { showToast('Escribí el motivo de la corrección.', 'error'); return; }
  var datos = new URLSearchParams({ registro_id: correccionActual.registroId, motivo: motivo });
  var cambios = 0;
  document.querySelectorAll('#correccion-alumnos select').forEach(function (sel) {
    if (sel.value !== sel.getAttribute('data-original')) { datos.append('estados[' + sel.getAttribute('data-alumno') + ']', sel.value); cambios++; }
  });
  if (!cambios) { showToast('No cambiaste ningún estado.', 'error'); return; }
  var btn = document.getElementById('btn-guardar-correccion'); btn.disabled = true;
  postJSON('index.php?page=directivo/corregir_registro_ajax', datos)
    .then(function (data) {
      btn.disabled = false;
      if (!data.ok) { showToast(data.error || 'No se pudo guardar.', 'error'); return; }
      cerrarModalDirectivo('modal-correccion-overlay');
      showToast('Corrección guardada (' + data.cambios + ' alumno/s). El registro quedó como modificado.', 'success');
      buscarRegistrosCorreccion();
    })
    .catch(function () { btn.disabled = false; showToast('Error de conexión.', 'error'); });
}

function abrirAnulacion(registroId) {
  anulacionActual = registroId;
  document.getElementById('anulacion-motivo').value = '';
  document.getElementById('modal-anulacion-overlay').style.display = 'flex';
}

function confirmarAnulacion() {
  var motivo = document.getElementById('anulacion-motivo').value.trim();
  if (motivo.length < 5) { showToast('Escribí el motivo de la anulación.', 'error'); return; }
  var btn = document.getElementById('btn-confirmar-anulacion'); btn.disabled = true;
  postJSON('index.php?page=directivo/anular_registro_ajax', { registro_id: anulacionActual, motivo: motivo })
    .then(function (data) {
      btn.disabled = false;
      if (!data.ok) { showToast(data.error || 'No se pudo anular.', 'error'); return; }
      cerrarModalDirectivo('modal-anulacion-overlay');
      showToast('Registro anulado.', 'success');
      buscarRegistrosCorreccion();
    })
    .catch(function () { btn.disabled = false; showToast('Error de conexión.', 'error'); });
}

function resolverJustificacionFT(id, decision) {
  var comentario = '';
  var pregunta = decision === 'aprobar'
    ? '¿Aprobar la justificación? La ausencia pasa a "justificado" y el registro queda como modificado.'
    : '¿Rechazar la justificación?';
  mostrarConfirmacionDirectivo(decision === 'aprobar' ? 'Aprobar justificación' : 'Rechazar justificación', pregunta, function () {
    postJSON('index.php?page=directivo/resolver_justificacion_ajax', { justificacion_id: id, decision: decision, comentario: comentario })
      .then(function (data) {
        if (!data.ok) { showToast(data.error || 'No se pudo resolver.', 'error'); return; }
        var fila = document.getElementById('justificacion-ft-' + id);
        if (fila) {
          var celda = fila.querySelector('.acciones-justificacion-ft');
          if (celda) celda.innerHTML = '<span class="indicador-estado indicador-estado--' + (data.estado === 'aprobada' ? 'completo' : 'sin-asignar') + '">' + (data.estado === 'aprobada' ? 'Aprobada' : 'Rechazada') + '</span>';
        }
        var cont = document.getElementById('nav-contador-correcciones');
        if (cont) { var n = Math.max(0, parseInt(cont.textContent, 10) - 1); cont.textContent = n; cont.style.display = n > 0 ? '' : 'none'; }
        showToast(data.estado === 'aprobada' ? 'Justificación aprobada.' : 'Justificación rechazada.', 'success');
      })
      .catch(function () { showToast('Error de conexión.', 'error'); });
  });
}

document.addEventListener('keydown', function (ev) {
  if (ev.key !== 'Escape') return;
  ['modal-correccion-overlay', 'modal-anulacion-overlay'].forEach(cerrarModalDirectivo);
});

// Arranca la app en la sección que estaba activa antes de un reload (si lo
// hubo) en vez de volver siempre a Dashboard. Va al final del archivo para
// que ya estén cargados los datos de todas las secciones (por ejemplo, las
// conversaciones de Mensajes).
restaurarSeccionActiva();
