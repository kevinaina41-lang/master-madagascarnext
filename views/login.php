<?php
// views/login.php
// Écran de connexion privé 2 étapes + configuration 2FA initiale

declare(strict_types=1);

require_once __DIR__ . '/../app/Auth.php';
require_once __DIR__ . '/../app/Totp.php';

auth_start_session();

$etape = $_GET['etape'] ?? '1'; // 1 = mot de passe, 2 = code TOTP, 3 = setup 2FA
$erreur = $_SESSION['login_error'] ?? null;
$info = $_SESSION['login_info'] ?? null;
unset($_SESSION['login_error'], $_SESSION['login_info']);

$pendingUserId = $_SESSION['pending_user_id'] ?? null;
$pendingUser = null;
if ($pendingUserId) {
    $pdo = db();
    $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ? LIMIT 1");
    $stmt->execute([$pendingUserId]);
    $pendingUser = $stmt->fetch();
}

// Traitement Étape 1 : mot de passe
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'login_step1') {
    $identifiant = trim($_POST['identifiant'] ?? '');
    $password = $_POST['password'] ?? '';
    $res = auth_check_password($identifiant, $password);

    if (isset($res['error'])) {
        $_SESSION['login_error'] = $res['error'];
        header('Location: /?r=login&etape=1');
        exit;
    }

    if (!empty($res['need_2fa'])) {
        header('Location: /?r=login&etape=2');
        exit;
    }

    if (isset($res['user'])) {
        $user = $res['user'];
        // Si SUPER_ADMIN et 2FA pas activé → on force la configuration 2FA
        if ($user['role'] === 'SUPER_ADMIN' && (int)$user['two_factor_active'] === 0) {
            $_SESSION['pending_user_id'] = (int)$user['id'];
            $_SESSION['pending_setup_2fa'] = true;
            header('Location: /?r=login&etape=3');
            exit;
        }
        auth_login_user($user);
        header('Location: /?r=dashboard');
        exit;
    }
}

// Traitement Étape 2 : code TOTP
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'login_step2') {
    if (!$pendingUser) {
        $_SESSION['login_error'] = 'Session expirée, reconnectez-vous.';
        header('Location: /?r=login&etape=1');
        exit;
    }

    if (!empty($_POST['use_recovery'])) {
        $code = trim($_POST['recovery_code'] ?? '');
        if (totp_consume_recovery_code((int)$pendingUser['id'], $code)) {
            auth_login_user($pendingUser);
            header('Location: /?r=dashboard');
            exit;
        }
        $_SESSION['login_error'] = 'Code de secours invalide ou déjà utilisé.';
        header('Location: /?r=login&etape=2');
        exit;
    }

    $code = trim($_POST['code'] ?? '');
    if (totp_verify((string)$pendingUser['totp_secret'], $code)) {
        auth_login_user($pendingUser);
        header('Location: /?r=dashboard');
        exit;
    }

    $_SESSION['login_error'] = 'Code Google Authenticator invalide.';
    header('Location: /?r=login&etape=2');
    exit;
}

// Traitement Étape 3 : setup 2FA initial (génération secret + validation premier code)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'setup_2fa_confirm') {
    if (!$pendingUser) {
        header('Location: /?r=login&etape=1');
        exit;
    }

    $secret = $_SESSION['setup_totp_secret'] ?? null;
    $code = trim($_POST['code'] ?? '');

    if ($secret && totp_verify($secret, $code)) {
        $pdo = db();
        $rec = totp_generate_recovery_codes(5);
        $stmt = $pdo->prepare("
            UPDATE users
            SET totp_secret = ?, two_factor_active = 1, recovery_codes = ?, updated_at = ?
            WHERE id = ?
        ");
        $stmt->execute([
            $secret,
            json_encode($rec['hashed']),
            date('Y-m-d H:i:s'),
            $pendingUser['id'],
        ]);

        unset($_SESSION['setup_totp_secret'], $_SESSION['pending_setup_2fa']);
        $_SESSION['show_recovery_codes'] = $rec['plain'];

        auth_login_user($pendingUser);
        header('Location: /?r=login&etape=recovery');
        exit;
    }

    $_SESSION['login_error'] = 'Code invalide. Vérifiez le code à 6 chiffres de votre application.';
    header('Location: /?r=login&etape=3');
    exit;
}

// Préparation affichage étape 3 (setup 2FA) : génère le secret s'il n'existe pas encore
$setupSecret = null;
$otpauthUrl = null;
$qrHtml = null;
if ($etape === '3' && $pendingUser && (int)$pendingUser['two_factor_active'] === 0) {
    if (empty($_SESSION['setup_totp_secret'])) {
        $_SESSION['setup_totp_secret'] = totp_generate_secret();
    }
    $setupSecret = $_SESSION['setup_totp_secret'];
    $otpauthUrl = totp_otpauth_url($setupSecret, $pendingUser['identifiant']);
    $qrHtml = totp_qr_svg($otpauthUrl);
}

// Affichage des codes de secours après activation
$showRecovery = $_SESSION['show_recovery_codes'] ?? null;
if ($showRecovery) {
    unset($_SESSION['show_recovery_codes']);
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Master — Connexion privée</title>
    <link rel="stylesheet" href="/style.css">
    <link rel="manifest" href="/public/manifest.json">
<meta name="theme-color" content="#1d4ed8">
<script>
if ('serviceWorker' in navigator) {
    navigator.serviceWorker.register('/public/sw.js').catch(() => {});
}
</script>
</head>
<body class="auth-body">
<div class="auth-card">
    <div class="auth-logo">M</div>
    <h1 class="auth-title">Master MadagascarNext</h1>
    <p class="auth-subtitle">Noyau central · Accès privé</p>

    <?php if ($erreur): ?>
        <div class="alert alert-error"><?= htmlspecialchars($erreur) ?></div>
    <?php endif; ?>
    <?php if ($info): ?>
        <div class="alert alert-info"><?= htmlspecialchars($info) ?></div>
    <?php endif; ?>

    <?php if ($showRecovery): ?>
        <div class="alert alert-success">
            <strong>2FA activée.</strong> Conservez ces 5 codes de secours en lieu sûr. Ils ne seront plus jamais affichés.
        </div>
        <ul class="recovery-list">
            <?php foreach ($showRecovery as $rc): ?>
                <li><code><?= htmlspecialchars($rc) ?></code></li>
            <?php endforeach; ?>
        </ul>
        <a class="btn btn-primary btn-block" href="/?r=dashboard">Accéder au tableau de bord</a>

    <?php elseif ($etape === '2' && $pendingUser): ?>
        <p class="auth-hint">Étape 2 sur 2 — Entrez le code à 6 chiffres de votre application Google Authenticator.</p>
        <form method="post" class="form">
            <input type="hidden" name="action" value="login_step2">
            <?php if (isset($_GET['recovery'])): ?>
                <label class="label">Code de secours</label>
                <input class="input" type="text" name="recovery_code" placeholder="XXXX-XXXX" required autofocus>
                <input type="hidden" name="use_recovery" value="1">
                <a class="link-small" href="/?r=login&etape=2">← Utiliser le code Google Authenticator</a>
            <?php else: ?>
                <label class="label">Code Google Authenticator</label>
                <input class="input input-code" type="text" name="code" maxlength="6" pattern="[0-9]{6}" placeholder="000000" required autofocus>
                <a class="link-small" href="/?r=login&etape=2&recovery=1">Utiliser un code de secours</a>
            <?php endif; ?>
            <button type="submit" class="btn btn-primary btn-block">Accéder au Tableau de bord Master</button>
        </form>

    <?php elseif ($etape === '3' && $pendingUser && $setupSecret): ?>
        <p class="auth-hint">
            Première connexion : activez la double authentification. Scannez ce QR Code avec Google Authenticator,
            puis saisissez le code à 6 chiffres pour confirmer.
        </p>
        <div class="qr-wrap">
            <?= $qrHtml ?>
            <p class="secret-label">Clé secrète manuelle :</p>
            <code class="secret-code"><?= htmlspecialchars($setupSecret) ?></code>
        </div>
        <form method="post" class="form">
            <input type="hidden" name="action" value="setup_2fa_confirm">
            <label class="label">Code à 6 chiffres</label>
            <input class="input input-code" type="text" name="code" maxlength="6" pattern="[0-9]{6}" placeholder="000000" required autofocus>
            <button type="submit" class="btn btn-primary btn-block">Valider et activer la 2FA</button>
        </form>
        <p class="auth-note">Le QR Code et la clé disparaîtront définitivement après validation.</p>

    <?php else: ?>
        <p class="auth-hint">Étape 1 sur 2 — Identifiez-vous.</p>
        <form method="post" class="form">
            <input type="hidden" name="action" value="login_step1">
            <label class="label">Identifiant</label>
            <input class="input" type="text" name="identifiant" placeholder="superadmin" required autofocus>
            <label class="label">Mot de passe</label>
            <input class="input" type="password" name="password" placeholder="••••••••" required>
            <button type="submit" class="btn btn-primary btn-block">Continuer</button>
        </form>
        <p class="auth-note">Accès strictement réservé au SUPER_ADMIN.</p>
    <?php endif; ?>
</div>
<div id="pwa-install-banner">
    <span>Installer l'application sur votre écran d'accueil ?</span>
    <button id="pwa-install-btn">Installer</button>
    <button class="close-x" id="pwa-close-btn">✕</button>
</div>
<script>
let deferredPrompt;
window.addEventListener('beforeinstallprompt', (e) => {
    e.preventDefault();
    deferredPrompt = e;
    const banner = document.getElementById('pwa-install-banner');
    if (banner) banner.style.display = 'flex';
});
document.addEventListener('click', (e) => {
    const banner = document.getElementById('pwa-install-banner');
    if (!banner) return;
    if (e.target.id === 'pwa-install-btn' && deferredPrompt) {
        deferredPrompt.prompt();
        deferredPrompt.userChoice.then(() => {
            deferredPrompt = null;
            banner.style.display = 'none';
        });
    }
    if (e.target.id === 'pwa-close-btn') {
        banner.style.display = 'none';
    }
});
</script>
</body>
</html>