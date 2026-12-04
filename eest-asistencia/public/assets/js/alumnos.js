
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


  // ─── Notificaciones (marcar como leída, H13; avisos y modal en notificaciones.js) ───
  let notificacionesAlumno = SD.notificaciones || [];

  function actualizarContadorNotif(valor) {
    if (window.Notificaciones) Notificaciones.setNoLeidas(valor);
  }

  function renderNotificacionesAlumno() {
    const cont = byId('lista-notificaciones-alumno');
    if (!cont) return;
    // Comunicados que el Directivo desactivó: ya no están en el estado común.
    notificacionesAlumno = notificacionesAlumno.filter(function (n) {
      return !window.Notificaciones || Notificaciones.obtener(n.id);
    });
    if (notificacionesAlumno.length === 0) {
      cont.innerHTML = '<div class="estado-vacio">No tenés notificaciones.</div>';
      return;
    }
    const colores = { alerta: 'rojo', aviso: 'verde', recordatorio: 'amarillo', comunicado: 'azul' };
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

  // Agrega a la lista lo que trajo el polling (nuevas, reactivadas o editadas).
  function sumarRecientes(datos) {
    const ids = new Set(notificacionesAlumno.map(function (n) { return n.id; }));
    (datos.recientes || datos.nuevas || []).forEach(function (n) {
      if (!ids.has(n.id)) {
        notificacionesAlumno.push((window.Notificaciones && Notificaciones.obtener(n.id)) || n);
      }
    });
    notificacionesAlumno.sort(function (a, b) {
      return (b.orden || 0) - (a.orden || 0) || b.id - a.id;
    });
  }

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

    // Avisos recientes y modal de detalle (comunes a Alumno, Tutor y Preceptor).
    Notificaciones.iniciar({
      rol: 'alumno',
      csrfToken: SD.csrfToken,
      avisos: SD.avisos,
      conocidas: notificacionesAlumno,
      noLeidas: SD.notifNoLeidas,
      contadores: ['nav-notif-count', 'notif-badge-count'],
      irANotificaciones: function () { window.mostrarPantalla('pantalla-notificaciones'); },
      alMarcarLeida: function () { renderNotificacionesAlumno(); }
    });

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
          onNotificaciones: function (noLeidas, nuevas, ultimoId, datos) {
            const llegaron = Notificaciones.aplicarPolling(datos);
            sumarRecientes(datos);
            renderNotificacionesAlumno();
            if (llegaron.length) {
              showToast(llegaron.length === 1 ? 'Nueva notificación: ' + llegaron[0].titulo : llegaron.length + ' notificaciones nuevas.', 'info');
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

