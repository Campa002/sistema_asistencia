/*
 * polling.js — Actualización periódica de mensajes y notificaciones
 * (reglas_del_sistema.md §1 y §14: polling simple, sin WebSockets).
 *
 * Uso:
 *   Polling.iniciar({
 *     url: 'index.php?page=preceptor/poll_ajax',
 *     csrfToken: SD.csrfToken,
 *     mensajes: {                     // opcional (el alumno no chatea)
 *       intervalo: 12000,
 *       conversacionAbierta: function () { return idOnull; },
 *       ultimoMensajeId: function () { return idDelUltimoMensajeEnPantalla; },
 *       onConversaciones: function (lista) {},   // [{id, noLeidos, ultimoId, preview, hora}]
 *       onMensajes: function (conversacionId, nuevos) {}   // [{id, propio, texto, hora}]
 *     },
 *     notificaciones: {
 *       intervalo: 45000,
 *       ultimoId: function () { return idDeLaNotificacionMasNueva; },
 *       onNotificaciones: function (noLeidas, nuevas) {}
 *     }
 *   });
 *
 * - Nunca superpone pedidos: el siguiente se programa cuando termina el anterior.
 * - Se pausa con la pestaña oculta (document.hidden) y consulta apenas vuelve.
 * - Si hay error de red o del servidor, espera cada vez más (hasta 5 min) y
 *   vuelve al intervalo normal con la primera respuesta correcta.
 * - Si la sesión venció (401/403 o respuesta que no es JSON), se detiene.
 */
(function (global) {
  'use strict';

  var MAX_ESPERA = 5 * 60 * 1000;

  function crearCanal(nombre, opciones, cfg) {
    var timer = null;
    var enCurso = false;
    var detenido = false;
    var errores = 0;

    function programar(ms) {
      clearTimeout(timer);
      if (detenido) return;
      timer = setTimeout(ejecutar, ms);
    }

    function siguienteEspera() {
      if (errores === 0) return cfg.intervalo;
      return Math.min(cfg.intervalo * Math.pow(2, errores), MAX_ESPERA);
    }

    function ejecutar() {
      if (detenido || enCurso) return;
      if (document.hidden) return; // se reanuda en visibilitychange
      enCurso = true;

      var datos = new URLSearchParams({ tipo: nombre, csrf_token: opciones.csrfToken });
      if (nombre === 'mensajes') {
        var abierta = cfg.conversacionAbierta ? cfg.conversacionAbierta() : null;
        if (abierta) {
          datos.append('conversacion_id', abierta);
          datos.append('desde_mensaje_id', (cfg.ultimoMensajeId && cfg.ultimoMensajeId()) || 0);
        }
      } else {
        datos.append('desde_notif_id', (cfg.ultimoId && cfg.ultimoId()) || 0);
      }

      fetch(opciones.url, {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'fetch' },
        body: datos
      })
        .then(function (r) {
          if (r.status === 401 || r.status === 403) { detenido = true; throw new Error('sesion'); }
          if (!r.ok) throw new Error('http ' + r.status);
          return r.json();
        })
        .then(function (data) {
          if (!data || !data.ok) throw new Error('respuesta');
          errores = 0;
          if (nombre === 'mensajes') {
            if (data.conversaciones && cfg.onConversaciones) cfg.onConversaciones(data.conversaciones);
            if (data.mensajes && data.mensajes.length && cfg.onMensajes) {
              cfg.onMensajes(parseInt(datos.get('conversacion_id'), 10), data.mensajes);
            }
          } else if (data.notificaciones && cfg.onNotificaciones) {
            cfg.onNotificaciones(data.notificaciones.noLeidas, data.notificaciones.nuevas || [], data.notificaciones.ultimoId || 0);
          }
        })
        .catch(function (e) {
          // Respuesta HTML (p. ej. login por sesión vencida) => SyntaxError: parar.
          if (e instanceof SyntaxError) { detenido = true; }
          errores++;
        })
        .then(function () {
          enCurso = false;
          programar(siguienteEspera());
        });
    }

    document.addEventListener('visibilitychange', function () {
      if (!document.hidden && !detenido && !enCurso) {
        programar(500);
      }
    });

    return {
      iniciar: function () { programar(cfg.primeraEspera != null ? cfg.primeraEspera : cfg.intervalo); },
      ahora: function () { if (!enCurso) programar(0); },
      detener: function () { detenido = true; clearTimeout(timer); }
    };
  }

  var Polling = {
    canales: {},
    iniciar: function (opciones) {
      if (opciones.mensajes) {
        opciones.mensajes.intervalo = opciones.mensajes.intervalo || 12000;
        this.canales.mensajes = crearCanal('mensajes', opciones, opciones.mensajes);
        this.canales.mensajes.iniciar();
      }
      if (opciones.notificaciones) {
        opciones.notificaciones.intervalo = opciones.notificaciones.intervalo || 45000;
        this.canales.notificaciones = crearCanal('notificaciones', opciones, opciones.notificaciones);
        this.canales.notificaciones.iniciar();
      }
      return this;
    },
    /** Fuerza una consulta inmediata (p. ej. al abrir una conversación). */
    ahora: function (canal) {
      if (this.canales[canal]) this.canales[canal].ahora();
    },
    /** Escapa texto para insertarlo en innerHTML. */
    esc: function (valor) {
      return String(valor == null ? '' : valor)
        .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }
  };

  global.Polling = Polling;
})(window);
