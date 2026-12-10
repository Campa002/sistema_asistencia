<?php
/**
 * "¿Olvidaste tu clave?" (pantalla pública). El usuario pone su email y se
 * crea una solicitud de restablecimiento para el Administrador (ver
 * AuthController::olvidePassword y models/SolicitudPassword.php). Con
 * ?enviada=1 muestra la confirmación.
 */
$css_path = url('assets/css/styles.css?v=12');
$enviada = (string) ($_GET['enviada'] ?? '') === '1';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>¿Olvidaste tu clave? — EEST N°1</title>
    <link rel="stylesheet" href="<?= $css_path ?>">
    <style>
        .auth-help { font-size: 13px; color: #6C757D; margin: -6px 0 18px; line-height: 1.45; }
    </style>

    <!-- PWA -->
    <link rel="manifest" href="<?= url('manifest.webmanifest') ?>">
    <meta name="theme-color" content="#071D3A">
    <link rel="icon" type="image/png" href="<?= url('assets/img/icons/icon-192.png') ?>">
    <link rel="apple-touch-icon" href="<?= url('assets/img/icons/icon-192.png') ?>">
</head>
<body>
<div class="auth-wrapper">
    <div class="auth-container">
        <div class="auth-top">
            <div class="auth-logo">
                <img class="d" src="<?= url('assets/img/logo.webp') ?>" alt="">
            </div>
            <h1>EEST N°1</h1>
            <h2>EDUARDO ADER</h2>
        </div>

        <div class="auth-card">
            <div class="auth-title">¿Olvidaste tu clave?</div>

            <?php if ($enviada): ?>
                <div class="alert alert-success">
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="24" height="24">
                        <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/>
                        <polyline points="22 4 12 14.01 9 11.01"/>
                    </svg>
                    Solicitud de restablecimiento de contraseña enviada al administrador
                </div>
                <p class="auth-help">Tu contraseña actual sigue funcionando hasta que el administrador acepte el pedido. Cuando lo acepte, poné tu email en el inicio de sesión y vas a poder elegir una contraseña nueva.</p>
            <?php else: ?>
                <div class="auth-subtitle">Pedile al administrador que restablezca tu contraseña.</div>

                <?php if (isset($_SESSION['error'])): ?>
                    <div class="alert alert-error">
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="24" height="24">
                            <circle cx="12" cy="12" r="10"/>
                            <line x1="12" y1="8" x2="12" y2="12"/>
                            <line x1="12" y1="16" x2="12.01" y2="16"/>
                        </svg>
                        <?php echo e($_SESSION['error']); unset($_SESSION['error']); ?>
                    </div>
                <?php endif; ?>

                <form method="POST" action="<?= url('index.php?page=olvide_password') ?>">
                    <input type="hidden" name="action" value="olvide_password">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

                    <div class="form-group">
                        <label for="email">Email</label>
                        <div class="input-wrapper">
                            <svg class="input-icon" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="20" height="20">
                                <path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/>
                                <polyline points="22,6 12,13 2,6"/>
                            </svg>
                            <input type="email" id="email" name="email" placeholder="nombre.apellido@eest1.edu.ar" required autocomplete="email">
                        </div>
                    </div>

                    <button type="submit" class="btn-primary">ENVIAR SOLICITUD →</button>
                </form>
            <?php endif; ?>

            <div class="auth-links">
                <a href="<?= url('index.php?page=login') ?>">← Volver al inicio de sesión</a>
            </div>
        </div>
    </div>
</div>
<script>
  if ('serviceWorker' in navigator) {
    window.addEventListener('load', function () {
      navigator.serviceWorker.register('<?= url('service-worker.js') ?>').catch(function () {});
    });
  }
</script>
</body>
</html>
