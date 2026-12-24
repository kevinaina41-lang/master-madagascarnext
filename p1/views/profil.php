<?php
// p1/views/profil.php
declare(strict_types=1);
require_once __DIR__ . '/../app/Auth1.php';

$user = auth1_require();
$etabId = (int)$user['etablissement_id'];
$etab = auth1_etablissement($etabId);
$role = $user['role'];
$pdo = db();
$eleveId = $user['eleve_id'] ?? null;
$nomAffiche = 'Utilisateur';
$classeNom = '';
$flash = $_SESSION['p1_flash'] ?? null;
unset($_SESSION['p1_flash']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($role === 'PROF' && $action === 'change_password') {
        $current = $_POST['current_password'] ?? '';
        $new = $_POST['new_password'] ?? '';
        $confirm = $_POST['confirm_password'] ?? '';
        $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ? LIMIT 1");
        $stmt->execute([$user['user_id']]);
        $u = $stmt->fetch();
        if (!$u || !password_verify($current, $u['password_hash'])) {
            $_SESSION['p1_flash'] = ['type' => 'error', 'msg' => 'Mot de passe actuel incorrect.'];
        } elseif (!auth1_password_est_fort($new)) {
            $_SESSION['p1_flash'] = ['type' => 'error', 'msg' => 'Le mot de passe doit contenir au moins 8 caractères, dont 1 majuscule, 1 minuscule et 1 chiffre.'];
        } elseif ($new !== $confirm) {
            $_SESSION['p1_flash'] = ['type' => 'error', 'msg' => 'La confirmation ne correspond pas.'];
        } else {
            $hash = password_hash($new, PASSWORD_BCRYPT);
            $pdo->prepare("UPDATE users SET password_hash = ?, updated_at = ? WHERE id = ?")->execute([$hash, date('Y-m-d H:i:s'), $user['user_id']]);
            $_SESSION['p1_flash'] = ['type' => 'success', 'msg' => 'Mot de passe modifié.'];
        }
        header('Location: index.php?r=profil'); exit;
    }

    if (($role === 'ELEVE' || $role === 'PARENT') && $action === 'change_pin') {
        $new = $_POST['new_password'] ?? '';
        $confirm = $_POST['confirm_password'] ?? '';
        if (!auth1_password_est_fort($new)) {
            $_SESSION['p1_flash'] = ['type' => 'error', 'msg' => 'Le mot de passe doit contenir au moins 8 caractères, dont 1 majuscule, 1 minuscule et 1 chiffre.'];
        } elseif ($new !== $confirm) {
            $_SESSION['p1_flash'] = ['type' => 'error', 'msg' => 'La confirmation ne correspond pas.'];
        } else {
            auth1_changer_mdp_eleve_ou_parent((int)$eleveId, $new);
            $_SESSION['p1_flash'] = ['type' => 'success', 'msg' => 'Mot de passe modifié. Utilisez-le désormais pour vous connecter.'];
        }
        header('Location: index.php?r=profil'); exit;
    }
}

if ($eleveId) {
    $stmt = $pdo->prepare("SELECT el.*, c.nom AS classe_nom FROM eleves el LEFT JOIN classes c ON c.id = el.classe_id WHERE el.id = ? LIMIT 1");
    $stmt->execute([$eleveId]);
    $el = $stmt->fetch();
    if ($el) { $nomAffiche = trim(($el['nom'] ?? '') . ' ' . ($el['prenom'] ?? '')); $classeNom = $el['classe_nom'] ?? ''; }
} elseif ($role === 'PROF') {
    $stmt = $pdo->prepare("SELECT nom FROM users WHERE id = ? LIMIT 1");
    $stmt->execute([$user['user_id']]);
    $nomAffiche = $stmt->fetchColumn() ?: $user['identifiant'];
}
$initiale = strtoupper(mb_substr($nomAffiche, 0, 1));
$nomEcole = $etab['nom'] ?? 'École';
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Informations personnelles — <?= htmlspecialchars($nomEcole) ?></title>
    <link rel="stylesheet" href="/p1/public/style.css">
</head>
<body>
<div class="portal-wrap">
    <header class="portal-header">
        <div class="portal-header-row">
            <div class="portal-user">
                <div class="portal-avatar"><?= htmlspecialchars($initiale) ?></div>
                <div>
                    <div class="portal-user-name"><?= htmlspecialchars($nomAffiche) ?></div>
                    <div class="portal-user-sub"><?= htmlspecialchars($classeNom ?: ($role === 'PROF' ? 'Enseignant' : $user['identifiant'])) ?></div>
                </div>
            </div>
            <div class="portal-actions">
                <a class="portal-icon-btn" href="index.php?r=accueil" title="Accueil">🏠</a>
                <button class="portal-icon-btn" onclick="openDrawer()" title="Menu">☰</button>
            </div>
        </div>
        <div class="portal-title-big">Informations personnelles</div>
    </header>

    <div class="portal-body">
        <?php if ($flash): ?><div class="alert alert-<?= $flash['type'] === 'error' ? 'error' : 'success' ?>"><?= htmlspecialchars($flash['msg']) ?></div><?php endif; ?>

        <div class="section-card">
            <h2 style="font-size:15px;margin-bottom:8px;">Mon identité</h2>
            <p style="font-size:14px;"><strong><?= htmlspecialchars($nomAffiche) ?></strong></p>
            <p class="muted">Identifiant : <?= htmlspecialchars($user['identifiant']) ?></p>
            <p class="muted">Rôle : <?= htmlspecialchars($role) ?><?= $classeNom ? ' · Classe : ' . htmlspecialchars($classeNom) : '' ?></p>
            <p class="muted" style="margin-top:8px;">L'identifiant, le nom et le rôle ne peuvent pas être modifiés.</p>
        </div>

        <?php if ($role === 'PROF'): ?>
            <div class="section-card">
                <h2 style="font-size:15px;margin-bottom:8px;">Changer mon mot de passe</h2>
                <form method="post" class="form">
                    <input type="hidden" name="action" value="change_password">
                    <div class="field"><label class="label">Mot de passe actuel</label><input class="input" type="password" name="current_password" required></div>
                    <div class="field"><label class="label">Nouveau mot de passe (8+ caractères, 1 maj., 1 min., 1 chiffre)</label><input class="input" type="password" name="new_password" required minlength="8"></div>
                    <div class="field"><label class="label">Confirmer</label><input class="input" type="password" name="confirm_password" required minlength="8"></div>
                    <button class="btn btn-primary btn-block" type="submit">Modifier le mot de passe</button>
                </form>
            </div>
        <?php else: ?>
            <div class="section-card">
                <h2 style="font-size:15px;margin-bottom:8px;">Changer mon mot de passe</h2>
                <p class="muted" style="margin-bottom:8px;">Le code PIN à 4 chiffres est provisoire. Choisissez un mot de passe sécurisé.</p>
                <form method="post" class="form">
                    <input type="hidden" name="action" value="change_pin">
                    <div class="field"><label class="label">Nouveau mot de passe (8+ caractères, 1 maj., 1 min., 1 chiffre)</label><input class="input" type="password" name="new_password" required minlength="8"></div>
                    <div class="field"><label class="label">Confirmer</label><input class="input" type="password" name="confirm_password" required minlength="8"></div>
                    <button class="btn btn-primary btn-block" type="submit">Modifier le mot de passe</button>
                </form>
            </div>
        <?php endif; ?>
    </div>
</div>

<div class="drawer" id="drawer">
    <div class="drawer-overlay" onclick="closeDrawer()"></div>
    <aside class="drawer-panel">
        <div class="drawer-user">
            <div class="drawer-avatar"><?= htmlspecialchars($initiale) ?></div>
            <div><div style="font-weight:700;font-size:14px;"><?= htmlspecialchars($nomAffiche) ?></div><div style="font-size:12px;opacity:.8;"><?= htmlspecialchars($nomEcole) ?></div></div>
        </div>
        <a class="drawer-link" href="index.php?r=cours">Cours <span class="chev">⌄</span></a>
        <a class="drawer-link" href="index.php?r=resultats">Résultats <span class="chev">⌄</span></a>
        <a class="drawer-link" href="index.php?r=vie_scolaire">Vie scolaire <span class="chev">⌄</span></a>
        <a class="drawer-link" href="index.php?r=informations">Informations et sondages</a>
        <a class="drawer-link" href="index.php?r=profil">Informations personnelles <span class="chev">⌄</span></a>
        <a class="drawer-link" href="index.php?r=documents">Mes documents</a>
        <div class="drawer-foot"><a class="drawer-logout" href="index.php?r=logout">Déconnexion</a></div>
    </aside>
</div>
<script>
function openDrawer() { document.getElementById('drawer').classList.add('open'); }
function closeDrawer() { document.getElementById('drawer').classList.remove('open'); }
</script>
</body>
</html>
