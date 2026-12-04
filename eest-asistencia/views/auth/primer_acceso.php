<?php
/**
 * Primer acceso del Padre/Tutor (pública, sin sesión).
 * El tutor crea su contraseña con email + DNI + código de 6 dígitos que le
 * entregó la Dirección al aprobar la vinculación (ver CodigoAcceso.php).
 */
$css_path = url('assets/css/styles.css?v=11');
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Primer acceso — EEST N°1</title>
    <link rel="stylesheet" href="<?= $css_path ?>">
    <style>
        .auth-wrapper { background: #071D3A; }
        .auth-card-full { text-align: left; }
        .auth-help { font-size: 13px; color: #6C757D; margin: -6px 0 18px; line-height: 1.45; }
        .input-codigo { letter-spacing: 6px; font-weight: 700; }
    </style>

    <!-- PWA -->
    <link rel="manifest" href="<?= url('manifest.webmanifest') ?>">
    <meta name="theme-color" content="#071D3A">
    <link rel="icon" type="image/png" href="<?= url('assets/img/icons/icon-192.png') ?>">
    <link rel="apple-touch-icon" href="<?= url('assets/img/icons/icon-192.png') ?>">
</head>
<body>
<div class="auth-wrapper" style="padding: 40px 20px;">
    <div class="auth-container auth-container-register">
        <div class="auth-card auth-card-full">
            <div style="text-align:center; margin-bottom:28px;">
                <div class="auth-logo-register">
                    <img class="d" src="<?= url('assets/img/logo.webp') ?>" alt="">
                </div>
                <div class="auth-title">Primer acceso</div>
                <div class="auth-subtitle">Padres, madres y tutores: creá tu contraseña para ingresar al sistema.</div>
            </div>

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

            <p class="auth-help">Necesitás el <strong>código de 6 dígitos</strong> que te dio la Dirección de la escuela cuando aprobó la vinculación con tu hijo/a (también puede haberte llegado por email). El código vence a los 7 días y se usa una sola vez.</p>

            <form method="POST" action="<?= url('index.php?page=primer_acceso') ?>" autocomplete="off">
                <input type="hidden" name="action" value="primer_acceso">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

                <div class="form-group">
                    <label for="email">Correo electrónico</label>
                    <div class="input-wrapper">
                        <svg class="input-icon" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="20" height="20">
                            <path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/>
                            <polyline points="22,6 12,13 2,6"/>
                        </svg>
                        <input type="email" id="email" name="email" placeholder="tu.correo@gmail.com" required>
                    </div>
                </div>

                <div class="form-group">
                    <label for="dni">DNI</label>
                    <div class="input-wrapper">
                        <svg class="input-icon" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="20" height="20">
                            <rect x="2" y="5" width="20" height="14" rx="2"/>
                            <line x1="6" y1="10" x2="12" y2="10"/>
                            <line x1="6" y1="14" x2="10" y2="14"/>
                        </svg>
                        <input type="text" id="dni" name="dni" inputmode="numeric" pattern="[0-9.]{7,10}" placeholder="Sin puntos ni espacios" required>
                    </div>
                </div>

                <div class="form-group">
                    <label for="codigo">Código de acceso</label>
                    <div class="input-wrapper">
                        <svg class="input-icon" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="20" height="20">
                            <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>
                        </svg>
                        <input type="text" id="codigo" name="codigo" class="input-codigo" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" placeholder="000000" required>
                    </div>
                </div>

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

                <button type="submit" class="btn-primary">CREAR CONTRASEÑA →</button>
            </form>

            <div class="auth-links">
                <p>¿Ya creaste tu contraseña? <a href="<?= url('index.php?page=login') ?>">Iniciá sesión</a></p>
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
