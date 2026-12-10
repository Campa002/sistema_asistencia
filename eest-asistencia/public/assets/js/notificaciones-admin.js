/*
 * Campana de notificaciones del Administrador (views/layouts/notificaciones_admin.php).
 * Abre y cierra el listado, marca una o todas como leídas (reutiliza
 * admin/marcar_notificacion_leida_ajax y admin/marcar_todas_leidas_ajax:
 * Notificacion::marcarLeidaAjax y Notificacion::marcarTodasAjax) y
 * actualiza el contador. Una notificación leída se va del listado y de la
 * tarjeta "Alertas de inasistencias" del inicio (views/admin/dashboard.php),
 * que a su vez avisa acá con NotificacionesAdmin.leida(id, noLeidas).
 */
(function () {
  'use strict';
  var raiz = document.getElementById('notif-admin');
  if (!raiz) return;
  var boton = document.getElementById('notif-admin-boton');
  var panel = document.getElementById('notif-admin-panel');
  var contador = document.getElementById('notif-admin-contador');
  var todas = document.getElementById('notif-admin-todas');
  var vacio = document.getElementById('notif-admin-vacio');

  function abrir(si) {
    panel.hidden = !si;
    boton.setAttribute('aria-expanded', si ? 'true' : 'false');
  }
  boton.addEventListener('click', function (ev) {
    ev.stopPropagation();
    abrir(panel.hidden);
  });
  document.addEventListener('click', function (ev) {
    if (!panel.hidden && !raiz.contains(ev.target)) abrir(false);
  });
  document.addEventListener('keydown', function (ev) {
    if (ev.key === 'Escape' && !panel.hidden) { abrir(false); boton.focus(); }
  });

  function setNoLeidas(n) {
    n = Math.max(0, parseInt(n, 10) || 0);
    contador.textContent = n;
    contador.style.display = n > 0 ? '' : 'none';
    todas.disabled = n === 0;
  }
  function revisarVacio() {
    vacio.hidden = !!raiz.querySelector('.notif-admin__item');
  }
  // Saca la notificación de la campana y de la tarjeta de alertas del inicio.
  function quitar(id) {
    var item = raiz.querySelector('.notif-admin__item[data-notificacion="' + id + '"]');
    if (item) item.remove();
    if (window.quitarAlertaAdmin) window.quitarAlertaAdmin(id);
    revisarVacio();
  }
  window.NotificacionesAdmin = {
    leida: function (id, noLeidas) { quitar(id); setNoLeidas(noLeidas); }
  };
  function post(ruta, datos) {
    var body = new URLSearchParams(datos || {});
    body.append('csrf_token', raiz.getAttribute('data-csrf'));
    return fetch('index.php?page=' + ruta, {
      method: 'POST', credentials: 'same-origin',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'fetch' },
      body: body
    }).then(function (r) { return r.json(); });
  }
  function error() {
    if (window.showToast) window.showToast('No se pudo marcar como leída. Verificá tu conexión.', 'error');
  }

  panel.addEventListener('click', function (ev) {
    var b = ev.target.closest('[data-marcar-leida]');
    if (!b) return;
    var id = b.getAttribute('data-marcar-leida');
    b.disabled = true;
    post('admin/marcar_notificacion_leida_ajax', { notificacion_id: id })
      .then(function (data) {
        if (!data || !data.ok) throw new Error();
        quitar(id);
        setNoLeidas(data.noLeidas);
      })
      .catch(function () { b.disabled = false; error(); });
  });

  todas.addEventListener('click', function () {
    todas.disabled = true;
    post('admin/marcar_todas_leidas_ajax')
      .then(function (data) {
        if (!data || !data.ok) throw new Error();
        raiz.querySelectorAll('.notif-admin__item').forEach(function (el) { quitar(el.getAttribute('data-notificacion')); });
        if (window.quitarAlertaAdmin) window.quitarAlertaAdmin(null);
        setNoLeidas(data.noLeidas);
        revisarVacio();
      })
      .catch(function () { todas.disabled = false; error(); });
  });
})();
