
(function () {
  'use strict';

  const SCREEN_TO_NAV = {
    'pantalla-dashboard': 'nav-dashboard',
    'pantalla-asistencia': 'nav-asistencia',
    'pantalla-horarios': 'nav-horarios',
    'pantalla-tutor': 'nav-tutor',
    'pantalla-notificaciones': 'nav-notificaciones',
    'pantalla-perfil': 'nav-perfil'
  };

  // Datos reales inyectados por el servidor (ver alumnos.php -> window.SERVER_DATA),
  // generados por AlumnoController::portalData() a partir de la BD real.
  const SD = window.SERVER_DATA || { calendario: {}, csrfToken: '' };

  // Calendario del historial (CalendarioMes, en detalle-dia.js).
  let calendarioAlumno = null;

  function byId(id) {
    return document.getElementById(id);
  }

  // El menú lateral es el común (views/layouts/sidebar.php).
  window.abrirSidebarAlumno = function () {
    if (!document.querySelector('.sidebar.open')) window.toggleSidebar();
  };

  window.cerrarSidebarAlumno = function () {
    window.cerrarMenuLateral();
  };

  window.toggleSidebarAlumno = function () {
    window.toggleSidebar();
  };

  window.mostrarPantalla = function (id) {
    const destino = byId(id);

    if (!destino) {
      console.error('No existe la pantalla:', id);
      return;
    }

    document
      .querySelectorAll('#alumno-portal-root .pantalla')
      .forEach(function (pantalla) {
        pantalla.classList.remove('activa');
      });

    document
      .querySelectorAll('#alumno-portal-root .nav-item')
      .forEach(function (item) {
        item.classList.remove('activo');
      });

    destino.classList.add('activa');

    if (id === 'pantalla-notificaciones') {
      renderNotificacionesAlumno();
    }

    const navId = SCREEN_TO_NAV[id];
    const nav = navId ? byId(navId) : null;

    if (nav) {
      nav.classList.add('activo');
    }

    window.cerrarSidebarAlumno();

    window.scrollTo({ top: 0, behavior: 'auto' });
  };


  // ─── Notificaciones (marcar como leída, H13) ───
  let notificacionesAlumno = SD.notificaciones || [];

  function actualizarContadorNotif(valor) {
    ['nav-notif-count', 'notif-badge-count'].forEach(function (id) {
      const el = byId(id);
      if (!el) return;
      el.textContent = valor;
      el.style.display = valor > 0 ? '' : 'none';
    });
  }

  function renderNotificacionesAlumno() {
    const cont = byId('lista-notificaciones-alumno');
    if (!cont) return;
    if (notificacionesAlumno.length === 0) {
      cont.innerHTML = '<div class="estado-vacio">No tenés notificaciones.</div>';
      return;
    }
    const colores = { alerta: 'rojo', aviso: 'verde', recordatorio: 'amarillo' };
    cont.innerHTML = notificacionesAlumno.map(function (n) {
      return '<div class="notif-alumno' + (n.leida ? ' leida' : '') + '">' +
        '<div class="notificacion-dot ' + (colores[n.tipo] || 'verde') + '"></div>' +
        '<div class="notif-alumno-cuerpo">' +
        '<div class="notificacion-texto">' + esc(n.titulo) + '</div>' +
        '<div class="notif-alumno-contenido">' + esc(n.contenido) + '</div>' +
        '<div class="notificacion-tiempo">' + esc(n.fecha) + '</div>' +
        (n.leida ? '' : '<button type="button" class="btn-outline btn-sm notif-alumno-btn" onclick="marcarNotificacionLeidaAlumno(' + n.id + ')">Marcar como leída</button>') +
        '</div></div>';
    }).join('');
  }
  window.renderNotificacionesAlumno = renderNotificacionesAlumno;

  window.marcarNotificacionLeidaAlumno = function (id) {
    postJSON('index.php?page=alumno/marcar_notificacion_leida_ajax', { notificacion_id: id })
      .then(function (data) {
        if (!data.ok) { showToast(data.error || 'No se pudo marcar como leída.', 'error'); return; }
        const n = notificacionesAlumno.find(function (x) { return x.id === id; });
        if (n) n.leida = true;
        renderNotificacionesAlumno();
        actualizarContadorNotif(data.noLeidas);
      })
      .catch(function () { showToast('No se pudo marcar como leída. Verificá tu conexión.', 'error'); });
  };

  // ─── Asignar Padre/Tutor ───
  const ETIQUETAS_ESTADO_TUTOR = { pendiente: 'Pendiente', aprobado: 'Aprobada', rechazado: 'Rechazada' };
  const INSIGNIA_ESTADO_TUTOR = { pendiente: 'pending', aprobado: 'active', rechazado: 'danger' };

  function agregarSolicitudTutorEnLista(sol) {
    const lista = byId('lista-solicitudes-tutor');
    if (!lista) return;
    const vacia = lista.querySelector('.solicitud-tutor-vacia');
    if (vacia) vacia.remove();
    const relacion = sol.relacion.charAt(0).toUpperCase() + sol.relacion.slice(1);
    const item = document.createElement('div');
    item.className = 'solicitud-tutor';
    item.innerHTML =
      '<div class="solicitud-tutor-cabecera"><strong>' + esc(sol.nombre) + '</strong>' +
      '<span class="status-badge ' + (INSIGNIA_ESTADO_TUTOR[sol.estado] || 'inactive') + '">' +
      esc(ETIQUETAS_ESTADO_TUTOR[sol.estado] || sol.estado) + '</span></div>' +
      '<div class="solicitud-tutor-detalle">' + esc(relacion) + ' · ' + esc(sol.email) + ' · recién enviada</div>';
    lista.insertBefore(item, lista.firstChild);
  }

  window.enviarSolicitudTutor = function (evento) {
    evento.preventDefault();
    const form = byId('form-vincular-tutor');
    const boton = byId('btn-enviar-tutor');
    const datos = new URLSearchParams(new FormData(form));
    datos.append('csrf_token', SD.csrfToken);

    const dni = (datos.get('dni') || '').replace(/[\s.]/g, '');
    if (!datos.get('nombre').trim() || !datos.get('apellido').trim() || !datos.get('email').trim() || !datos.get('telefono').trim() || !datos.get('relacion')) {
      showToast('Completá todos los datos del Padre/Tutor.', 'warning');
      return false;
    }
    if (!/^\d{7,8}$/.test(dni)) {
      showToast('El DNI tiene que tener 7 u 8 números, sin puntos.', 'warning');
      return false;
    }

    boton.disabled = true;
    fetch('index.php?page=alumno/solicitar_vinculacion_ajax', {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: datos
    })
      .then(function (r) { return r.json(); })
      .then(function (data) {
        boton.disabled = false;
        if (!data.ok) {
          showToast(data.error || 'No se pudo enviar la solicitud.', 'error');
          return;
        }
        form.reset();
        agregarSolicitudTutorEnLista(data.solicitud);
        showToast('Solicitud enviada. La Dirección la va a revisar.', 'success');
      })
      .catch(function () {
        boton.disabled = false;
        showToast('No se pudo enviar la solicitud. Verificá tu conexión.', 'error');
      });
    return false;
  };

  // ── Detalle del día (clic en el calendario) ──

  function renderDetalleDia(dia) {
    byId('detalle-dia-titulo').textContent = DetalleDiaVista.titulo(dia);
    byId('detalle-dia-falta').textContent = DetalleDiaVista.textoFalta(dia);
    byId('detalle-dia-cuerpo').innerHTML = DetalleDiaVista.cuerpo(dia);
  }

  function abrirDetalleDia(fecha) {
    const cuerpo = byId('detalle-dia-cuerpo');
    cuerpo.innerHTML = '<div class="texto-vacio">Cargando…</div>';
    DetalleDiaVista.cargar('index.php?page=alumno/detalle_dia_ajax&fecha=' + encodeURIComponent(fecha))
      .then(function (dia) {
        renderDetalleDia(dia);
        if (window.innerWidth <= 1200) {
          byId('detalle-dia').scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
      })
      .catch(function (e) {
        cuerpo.innerHTML = '<div class="texto-vacio">' + esc(e.message || 'No se pudo cargar el día.') + '</div>';
      });
  }

  window.cambiarMesAlumno = function (delta) {
    if (calendarioAlumno) calendarioAlumno.mover(delta);
  };

  function manejarTeclado(evento) {
    if (evento.key === 'Escape') {
      window.cerrarSidebarAlumno();
    }
  }

  function manejarResize() {
    if (window.innerWidth > 768) {
      window.cerrarSidebarAlumno();
    }
  }

  function iniciarPanelAlumno() {
    const tituloCalendario = byId('calendario-mes-titulo');
    const cuerpoCalendario = byId('calendario-alumno-body');
    if (tituloCalendario && cuerpoCalendario && window.CalendarioMes) {
      calendarioAlumno = CalendarioMes({
        titulo: tituloCalendario,
        cuerpo: cuerpoCalendario,
        datos: SD.calendario,
        alElegir: abrirDetalleDia
      });
    }

    // Polling de notificaciones cada 45 s (el alumno no tiene chat).
    if (window.Polling) {
      Polling.iniciar({
        url: 'index.php?page=alumno/poll_ajax',
        csrfToken: SD.csrfToken,
        notificaciones: {
          intervalo: 45000,
          ultimoId: function () {
            return notificacionesAlumno.reduce(function (max, n) { return Math.max(max, n.id); }, 0);
          },
          onNotificaciones: function (noLeidas, nuevas) {
            const ids = new Set(notificacionesAlumno.map(function (n) { return n.id; }));
            const agregar = nuevas.filter(function (n) { return !ids.has(n.id); });
            if (agregar.length) {
              notificacionesAlumno = agregar.concat(notificacionesAlumno);
              renderNotificacionesAlumno();
              showToast(agregar.length === 1 ? 'Nueva notificación: ' + agregar[0].titulo : agregar.length + ' notificaciones nuevas.', 'info');
            }
            actualizarContadorNotif(noLeidas);
          }
        }
      });
    }

    document.addEventListener(
      'keydown',
      manejarTeclado
    );

    window.addEventListener(
      'resize',
      manejarResize
    );

    console.info(
      'Panel del alumno inicializado correctamente.'
    );
  }

  if (document.readyState === 'loading') {
    document.addEventListener(
      'DOMContentLoaded',
      iniciarPanelAlumno
    );
  } else {
    iniciarPanelAlumno();
  }
})();

