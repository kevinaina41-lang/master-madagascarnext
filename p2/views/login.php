<?php
// p2/views/login.php
declare(strict_types=1);

require_once __DIR__ . '/../app/Auth2.php';
auth2_start_session();

$erreur = $_SESSION['p2_login_error'] ?? null;
$suspensionMsg = $_SESSION['p2_suspension_block'] ?? null;
unset($_SESSION['p2_login_error'], $_SESSION['p2_suspension_block']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $identifiant = $_POST['identifiant'] ?? '';
    $password = $_POST['password'] ?? '';
    $res = auth2_login($identifiant, $password);
    if (isset($res['error'])) {
        $_SESSION['p2_login_error'] = $res['error'];
        header('Location: index.php?r=login');
        exit;
    }
    header('Location: index.php?r=dashboard');
    exit;
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Administration École — Connexion</title>
    <link rel="stylesheet" href="/p2/public/style.css">
</head>
<body class="auth-body">
<div class="auth-card">
    <div class="auth-logo">M</div>
    <h1 class="auth-title">Espace Administration École</h1>
    <p class="auth-subtitle">Accès réservé au personnel de l'établissement</p>

    <?php if ($suspensionMsg): ?>
        <div class="alert alert-error"><?= htmlspecialchars($suspensionMsg) ?></div>
    <?php endif; ?>
    <?php if ($erreur): ?>
        <div class="alert alert-error"><?= htmlspecialchars($erreur) ?></div>
    <?php endif; ?>

    <form method="post" class="form">
        <label class="label">Identifiant</label>
        <input class="input" type="text" name="identifiant" placeholder="Ex: IPT-ADM-01" required autofocus>
        <label class="label">Mot de passe</label>
        <input class="input" type="password" name="password" required>
        <button type="submit" class="btn btn-primary btn-block">Se connecter</button>
    </form>
    <p class="auth-note">Utilisez l'identifiant fourni par votre direction (ADM, CP, SP, SC, PRF).</p>
</div>
</body>
</html>