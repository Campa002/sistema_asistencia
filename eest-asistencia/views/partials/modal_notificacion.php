<?php
/**
 * Modal común para ver un aviso o una notificación completa (Alumno,
 * Padre/Tutor y Preceptor). Lo llena public/assets/js/notificaciones.js:
 * tipo, título, quién lo publica, fecha, vigencia y el texto completo con
 * sus saltos de línea. Se cierra con la X, "Cerrar", Esc o clic afuera.
 */
?>
<div class="modal" id="modal-notificacion" style="display:none" role="dialog" aria-modal="true" aria-labelledby="modal-notif-titulo">
  <div class="modal-content modal-medium modal-notificacion">
    <div class="modal-header">
      <span class="notif-etiqueta" id="modal-notif-tipo"></span>
      <button type="button" class="modal-close-btn" onclick="Notificaciones.cerrar()" aria-label="Cerrar">&times;</button>
    </div>
    <h2 class="modal-notif-titulo" id="modal-notif-titulo"></h2>
    <div class="modal-notif-meta" id="modal-notif-meta"></div>
    <div class="modal-notif-texto" id="modal-notif-texto"></div>
    <div class="modal-actions">
      <button type="button" class="btn-primary-sm" onclick="Notificaciones.cerrar()">Cerrar</button>
    </div>
  </div>
</div>
