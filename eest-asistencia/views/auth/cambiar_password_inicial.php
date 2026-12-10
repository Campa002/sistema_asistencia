<?php
/**
 * Cambio obligatorio de la contraseña provisoria (personal creado por el
 * Admin con primer_acceso = 1). El router solo deja llegar acá con sesión
 * iniciada y mientras el cambio esté pendiente.
 */
$css_path = url('assets/css/styles.css?v=12');
$nombreUsuario = trim(($_SESSION['nombre'] ?? '') . ' ' . ($_SESSION['apellido'] ?? ''));
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cambiar contraseña — EEST N°1</title>
    <link rel="stylesheet" href="<?= $css_path ?>">
    <style>
        .auth-help { font-size: 13px; color: #6C757D; margin: -6px 0 18px; line-height: 1.45; }
        .auth-logout { background: none; border: none; color: #006397; font-weight: 600; cursor: pointer; font-size: 14px; padding: 0; }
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
            <div class="auth-title">Cambiá tu contraseña</div>
            <div class="auth-subtitle">Hola<?= $nombreUsuario !== '' ? ', ' . e($nombreUsuario) : '' ?>. Es tu primer ingreso.</div>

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

            <p class="auth-help">Ingresaste con una contraseña provisoria. Para continuar, elegí una contraseña nueva y personal (mínimo 8 caracteres). No la compartas con nadie.</p>

            <form method="POST" action="<?= url('index.php?page=cambiar_password_inicial') ?>">
                <input type="hidden" name="action" value="cambiar_password_inicial">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

                <div class="form-group">
                    <label for="password">Nueva contraseña</label>
                    <div class="input-wrapper">
                        <svg class="input-icon" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="20" height="20">
                            <rect x="3" y="11" width="18" height="11" rx="2" ry="2"/>
                            <path d="M7 11V7a5 5 0 0 1 10 0v4"/>
                        </svg>
                        <input type="password" id="password" name="password" placeholder="Mínimo 8 caracteres" required minlength="8" autocomplete="new-password">
                    </div>
                </div>

                <div class="form-group">
                    <label for="password_confirm">Repetí la contraseña</label>
                    <div class="input-wrapper">
                        <svg class="input-icon" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="20" height="20">
                            <path d="M9 11l3 3L22 4"/>
                            <path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/>
                        </svg>
                        <input type="password" id="password_confirm" name="password_confirm" placeholder="••••••••" required minlength="8" autocomplete="new-password">
                    </div>
                </div>

                <button type="submit" class="btn-primary">GUARDAR Y CONTINUAR →</button>
            </form>

            <div class="auth-links">
                <form method="POST" action="<?= url('index.php') ?>">
                    <input type="hidden" name="action" value="logout">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <button type="submit" class="auth-logout">Cerrar sesión</button>
                </form>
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
