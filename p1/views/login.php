<?php
// p1/views/login.php
declare(strict_types=1);
require_once __DIR__ . '/../app/Auth1.php';
auth1_start_session();

$erreur = $_SESSION['p1_login_error'] ?? null;
unset($_SESSION['p1_login_error']);
$onglet = $_GET['type'] ?? 'eleve';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $type = $_POST['type'] ?? 'eleve';
    $identifiant = $_POST['identifiant'] ?? '';
    if ($type === 'prof') {
        $res = auth1_login_prof($identifiant, $_POST['password'] ?? '');
    } else {
        $secret = $_POST['secret'] ?? '';
        if (preg_match('/^\d{4}$/', $secret)) {
            $res = auth1_login_eleve_ou_parent($identifiant, $secret);
        } else {
            $res = auth1_login_eleve_ou_parent_mdp($identifiant, $secret);
        }
    }
    if (isset($res['error'])) {
        $_SESSION['p1_login_error'] = $res['error'];
        header('Location: index.php?r=login&type=' . urlencode($type));
        exit;
    }
    header('Location: index.php?r=accueil');
    exit;
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Portail Public — Connexion</title>
    <link rel="stylesheet" href="/p1/public/style.css">
</head>
<body class="auth-body">
<div class="auth-card">
    <div class="auth-logo">M</div>
    <h1 class="auth-title">Portail Public</h1>
    <p class="auth-subtitle">Élèves · Parents · Enseignants</p>

    <?php if ($erreur): ?><div class="alert alert-error"><?= htmlspecialchars($erreur) ?></div><?php endif; ?>

    <div class="tabs">
        <a class="tab <?= $onglet === 'eleve' ? 'active' : '' ?>" href="index.php?r=login&type=eleve">Élève / Parent</a>
        <a class="tab <?= $onglet === 'prof' ? 'active' : '' ?>" href="index.php?r=login&type=prof">Enseignant</a>
    </div>

    <?php if ($onglet === 'prof'): ?>
        <form method="post" class="form">
            <input type="hidden" name="type" value="prof">
            <label class="label">Identifiant enseignant</label>
            <input class="input" type="text" name="identifiant" placeholder="Ex: IPT-PRF-01" required autofocus>
            <label class="label">Mot de passe</label>
            <input class="input" type="password" name="password" required>
            <button type="submit" class="btn btn-primary btn-block">Se connecter</button>
        </form>
    <?php else: ?>
        <form method="post" class="form">
            <input type="hidden" name="type" value="eleve">
            <label class="label">Identifiant Élève ou Parent</label>
            <input class="input" type="text" name="identifiant" placeholder="IPT-ELV-0001 ou IPT-PAR-0001" required autofocus>
            <label class="label">Code PIN provisoire (4 chiffres) ou Mot de passe</label>
            <input class="input" type="password" name="secret" required>
            <button type="submit" class="btn btn-primary btn-block">Se connecter</button>
        </form>
    <?php endif; ?>

    <p class="auth-note">Les identifiants et codes PIN sont remis par l'administration de votre établissement.</p>
</div>
</body>
</html>
