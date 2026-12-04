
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

  // Arranca en el mes más reciente que tenga registros reales (si no hay
  // ninguno, en el mes actual) — antes arrancaba siempre en Mayo 2026 fijo.
  let calendarioFecha = (function () {
    const claves = Object.keys(SD.calendario).sort();
    if (claves.length > 0) {
      const partes = claves[claves.length - 1].split('-').map(Number);
      return new Date(partes[0], partes[1] - 1, 1);
    }
    const hoy = new Date();
    return new Date(hoy.getFullYear(), hoy.getMonth(), 1);
  })();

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

  function estadoCalendario(anio, mes, dia) {
    const hoy = new Date();
    const esHoy = anio === hoy.getFullYear() &&
      mes === hoy.getMonth() &&
      dia === hoy.getDate();

    if (esHoy) {
      return 'hoy';
    }

    return SD.calendario[claveFecha(anio, mes, dia)] || '';
  }

  function claveFecha(anio, mes, dia) {
    return anio + '-' +
      String(mes + 1).padStart(2, '0') + '-' +
      String(dia).padStart(2, '0');
  }

  // ── Detalle del día (clic en el calendario) ──
  let diaSeleccionado = null;

  function filaClase(c) {
    const clase = {
      presente: 'active', llegada_tarde: 'pending', retirado_anticipado: 'pending',
      ausente: 'danger', ausente_con_presente: 'danger', justificado: 'info', sin_toma: 'inactive'
    }[c.estado] || 'inactive';
    return '<tr>' +
      '<td class="celda">' + esc(c.horario) + '</td>' +
      '<td class="celda col-turno">' + esc(c.turno_texto) + '</td>' +
      '<td class="celda"><strong>' + esc(c.materia) + '</strong></td>' +
      '<td class="celda"><span class="status-badge ' + clase + '">' + esc(c.estado_texto) + '</span></td>' +
    '</tr>';
  }

  function tablaClases(clases) {
    return '<div class="data-table-container"><table class="data-table tabla-detalle-dia">' +
      '<thead><tr><th class="th-tabla th-compacta">Horario</th><th class="th-tabla th-compacta col-turno">Turno</th>' +
      '<th class="th-tabla th-compacta">Materia</th><th class="th-tabla th-compacta">Estado</th></tr></thead>' +
      '<tbody>' + clases.map(filaClase).join('') + '</tbody></table></div>';
  }

  function renderDetalleDia(dia) {
    const titulo = byId('detalle-dia-titulo');
    const falta = byId('detalle-dia-falta');
    const cuerpo = byId('detalle-dia-cuerpo');
    titulo.textContent = dia.dia_semana + ' ' + dia.fecha_texto;
    falta.textContent = dia.tipo === 'con_clases' ? 'Falta del día: ' + dia.falta_texto : '';

    if (dia.tipo !== 'con_clases') {
      let html = '<div class="estado-vacio detalle-dia-mensaje">' + esc(dia.mensaje) + '</div>';
      if (dia.previstas && dia.previstas.length) {
        html += '<p class="detalle-dia-nota">Clases de ese día según el horario:</p>' + tablaClases(dia.previstas);
      }
      cuerpo.innerHTML = html;
      return;
    }

    cuerpo.innerHTML = dia.bloques.map(function (b) {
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

  function abrirDetalleDia(fecha) {
    diaSeleccionado = fecha;
    document.querySelectorAll('#calendario-alumno-body .dia-boton').forEach(function (b) {
      b.classList.toggle('seleccionado', b.dataset.fecha === fecha);
    });
    const cuerpo = byId('detalle-dia-cuerpo');
    cuerpo.innerHTML = '<div class="texto-vacio">Cargando…</div>';
    fetch('index.php?page=alumno/detalle_dia_ajax&fecha=' + encodeURIComponent(fecha), { credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        if (!res.ok) throw new Error(res.error || 'No se pudo cargar el día.');
        renderDetalleDia(res.dia);
        if (window.innerWidth <= 1200) {
          byId('detalle-dia').scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
      })
      .catch(function (e) {
        cuerpo.innerHTML = '<div class="texto-vacio">' + esc(e.message || 'No se pudo cargar el día.') + '</div>';
      });
  }

  function renderizarCalendarioAlumno() {
    const titulo = byId('calendario-mes-titulo');
    const body = byId('calendario-alumno-body');

    if (!titulo || !body) {
      return;
    }

    const anio = calendarioFecha.getFullYear();
    const mes = calendarioFecha.getMonth();

    titulo.childNodes.forEach(function (nodo) {
      if (nodo.nodeType === Node.TEXT_NODE) {
        nodo.remove();
      }
    });

    const nombreMes = calendarioFecha
      .toLocaleDateString('es-AR', {
        month: 'long',
        year: 'numeric'
      })
      .replace(/^./, function (letra) {
        return letra.toUpperCase();
      });

    titulo.appendChild(
      document.createTextNode(' ' + nombreMes)
    );

    const primerDia = new Date(
      anio,
      mes,
      1
    );

    const ultimoDia = new Date(
      anio,
      mes + 1,
      0
    );

    const diasMes = ultimoDia.getDate();

    const desplazamiento =
      (primerDia.getDay() + 6) % 7;

    const diasMesAnterior = new Date(
      anio,
      mes,
      0
    ).getDate();

    let html = '';
    let contador = 1;
    let siguiente = 1;

    for (let fila = 0; fila < 6; fila += 1) {
      html += '<tr>';

      for (
        let columna = 0;
        columna < 7;
        columna += 1
      ) {
        const posicion =
          fila * 7 + columna;

        if (posicion < desplazamiento) {
          const diaAnterior =
            diasMesAnterior -
            desplazamiento +
            posicion +
            1;

          html +=
            '<td>' +
              '<div class="dia-celda vacio">' +
                diaAnterior +
              '</div>' +
            '</td>';
        } else if (contador <= diasMes) {
          const estado = estadoCalendario(
            anio,
            mes,
            contador
          );
          const fecha = claveFecha(anio, mes, contador);
          const conDatos = Boolean(SD.calendario[fecha]);

          html +=
            '<td>' +
              '<button type="button" class="dia-celda dia-boton ' +
                estado +
                (conDatos ? ' con-datos' : '') +
                (fecha === diaSeleccionado ? ' seleccionado' : '') +
              '" data-fecha="' + fecha + '"' +
              ' aria-label="Ver el detalle del ' + contador + '">' +
                contador +
              '</button>' +
            '</td>';

          contador += 1;
        } else {
          html +=
            '<td>' +
              '<div class="dia-celda vacio">' +
                siguiente +
              '</div>' +
            '</td>';

          siguiente += 1;
        }
      }

      html += '</tr>';

      if (
        contador > diasMes &&
        siguiente > 7
      ) {
        break;
      }
    }

    body.innerHTML = html;
  }

  window.cambiarMesAlumno = function (delta) {
    calendarioFecha = new Date(
      calendarioFecha.getFullYear(),
      calendarioFecha.getMonth() + delta,
      1
    );

    renderizarCalendarioAlumno();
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
    renderizarCalendarioAlumno();

    const cuerpoCalendario = byId('calendario-alumno-body');
    if (cuerpoCalendario) {
      cuerpoCalendario.addEventListener('click', function (ev) {
        const boton = ev.target.closest('.dia-boton');
        if (boton) abrirDetalleDia(boton.dataset.fecha);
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

