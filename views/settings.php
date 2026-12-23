<?php
// views/settings.php
// Onglet Finances, Annonces & Sécurité

declare(strict_types=1);

require_once __DIR__ . '/../app/Auth.php';
require_once __DIR__ . '/../app/Database.php';

$user = auth_require_super_admin();
$pdo = db();

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

// Traitement des actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'save_suspension_message') {
        $msg = trim($_POST['message'] ?? '');
        $stmt = $pdo->prepare("INSERT INTO settings (cle, valeur) VALUES ('message_suspension_global', ?) ON CONFLICT(cle) DO UPDATE SET valeur = excluded.valeur");
        $stmt->execute([$msg]);
        $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Message de suspension enregistré.'];
        header('Location: /?r=settings');
        exit;
    }

    if ($action === 'save_announcement') {
        $msg = trim($_POST['announcement'] ?? '');
        $active = isset($_POST['active']) ? 1 : 0;
        $now = date('Y-m-d H:i:s');
        $stmt = $pdo->prepare("SELECT id FROM announcements ORDER BY id DESC LIMIT 1");
        $stmt->execute();
        $existing = $stmt->fetch();
        if ($existing) {
            $upd = $pdo->prepare("UPDATE announcements SET message = ?, active = ?, updated_at = ? WHERE id = ?");
            $upd->execute([$msg, $active, $now, $existing['id']]);
        } else {
            $ins = $pdo->prepare("INSERT INTO announcements (message, active, created_at, updated_at) VALUES (?, ?, ?, ?)");
            $ins->execute([$msg, $active, $now, $now]);
        }
        $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Bannière d\'annonce mise à jour.'];
        header('Location: /?r=settings');
        exit;
    }

    if ($action === 'toggle_announcement') {
        $stmt = $pdo->prepare("UPDATE announcements SET active = CASE active WHEN 1 THEN 0 ELSE 1 END, updated_at = ? WHERE id = (SELECT id FROM announcements ORDER BY id DESC LIMIT 1)");
        $stmt->execute([date('Y-m-d H:i:s')]);
        $_SESSION['flash'] = ['type' => 'info', 'msg' => 'Statut de la bannière basculé.'];
        header('Location: /?r=settings');
        exit;
    }

    if ($action === 'change_password') {
        $current = $_POST['current_password'] ?? '';
        $new = $_POST['new_password'] ?? '';
        $confirm = $_POST['confirm_password'] ?? '';

        if (!password_verify($current, $user['password_hash'])) {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Mot de passe actuel incorrect.'];
        } elseif (strlen($new) < 8) {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Le nouveau mot de passe doit contenir au moins 8 caractères.'];
        } elseif ($new !== $confirm) {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => 'La confirmation ne correspond pas.'];
        } else {
            $hash = password_hash($new, PASSWORD_BCRYPT);
            $upd = $pdo->prepare("UPDATE users SET password_hash = ?, updated_at = ? WHERE id = ?");
            $upd->execute([$hash, date('Y-m-d H:i:s'), $user['id']]);
            $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Mot de passe SUPER_ADMIN modifié.'];
        }
        header('Location: /?r=settings');
        exit;
    }
}

// Données à afficher
$transactions = $pdo->query("
    SELECT t.*, e.nom AS etablissement_nom, e.code_court
    FROM transactions t
    JOIN etablissements e ON e.id = t.etablissement_id
    ORDER BY t.id DESC
    LIMIT 100
")->fetchAll();

$suspensionMsg = $pdo->query("SELECT valeur FROM settings WHERE cle = 'message_suspension_global'")->fetchColumn() ?: '';

$announcement = $pdo->query("SELECT * FROM announcements ORDER BY id DESC LIMIT 1")->fetch();
$announcementMsg = $announcement['message'] ?? '';
$announcementActive = (int)($announcement['active'] ?? 0);

$recoveryRemaining = $user['recovery_codes'] ? count(json_decode($user['recovery_codes'], true) ?: []) : 0;
$twoFaActive = (int)$user['two_factor_active'] === 1;
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Finances, Annonces & Sécurité — Master</title>
    <link rel="stylesheet" href="/style.css">
</head>
<body class="app-body">
<header class="topbar">
    <div class="topbar-left">
        <div class="brand-mark">M</div>
        <span class="brand-name">Master MadagascarNext</span>
    </div>
    <nav class="topbar-nav">
        <a class="nav-link" href="/?r=dashboard">Tableau de bord</a>
        <a class="nav-link" href="/?r=add_school">Ajouter une école</a>
        <a class="nav-link active" href="/?r=settings">Finances & Sécurité</a>
    </nav>
    <div class="topbar-right">
        <span class="user-chip"><?= htmlspecialchars($user['identifiant']) ?></span>
        <a class="btn btn-ghost btn-sm" href="/?r=logout">Déconnexion</a>
    </div>
</header>

<main class="container">
    <div class="page-head">
        <h1>Finances, Annonces & Sécurité</h1>
    </div>

    <?php if ($flash): ?>
        <div class="alert alert-<?= $flash['type'] === 'error' ? 'error' : ($flash['type'] === 'success' ? 'success' : 'info') ?>">
            <?= htmlspecialchars($flash['msg']) ?>
        </div>
    <?php endif; ?>

    <!-- Journal Financier -->
    <section class="card">
        <div class="card-head">
            <h2>Journal Financier</h2>
            <span class="muted"><?= count($transactions) ?> transaction(s)</span>
        </div>
        <div class="table-wrap">
            <table class="table">
                <thead>
                <tr>
                    <th>Date</th>
                    <th>École</th>
                    <th>Type</th>
                    <th>Montant (Ar)</th>
                    <th>Référence</th>
                </tr>
                </thead>
                <tbody>
                <?php if (empty($transactions)): ?>
                    <tr><td colspan="5" class="empty">Aucune transaction enregistrée.</td></tr>
                <?php endif; ?>
                <?php foreach ($transactions as $t): ?>
                    <tr>
                        <td><?= htmlspecialchars($t['date_paiement']) ?></td>
                        <td><strong><?= htmlspecialchars($t['etablissement_nom']) ?></strong> <code class="code-chip"><?= htmlspecialchars($t['code_court']) ?></code></td>
                        <td><?= htmlspecialchars($t['type']) ?></td>
                        <td><?= number_format((int)$t['montant'], 0, ',', ' ') ?> Ar</td>
                        <td><?= htmlspecialchars($t['reference'] ?? '—') ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>

    <div class="two-col">
        <!-- Message de suspension -->
        <section class="card">
            <h2>Message de Suspension</h2>
            <p class="muted">Ce texte est affiché aux utilisateurs des Plateformes 1 et 2 lorsque leur établissement est suspendu.</p>
            <form method="post" class="form">
                <input type="hidden" name="action" value="save_suspension_message">
                <textarea class="textarea" name="message" rows="4" placeholder="Votre établissement est temporairement suspendu..."><?= htmlspecialchars($suspensionMsg) ?></textarea>
                <button type="submit" class="btn btn-primary btn-sm">Enregistrer le message</button>
            </form>
        </section>

        <!-- Bannière d'annonce globale -->
        <section class="card">
            <h2>Bannière d'Annonce Globale</h2>
            <p class="muted">Ce bandeau s'affiche en haut du tableau de bord de tous les directeurs (Plateforme 2).</p>
            <form method="post" class="form">
                <input type="hidden" name="action" value="save_announcement">
                <textarea class="textarea" name="announcement" rows="3" placeholder="Maintenance prévue ce soir à 22h..."><?= htmlspecialchars($announcementMsg) ?></textarea>
                <label class="checkbox-label">
                    <input type="checkbox" name="active" <?= $announcementActive ? 'checked' : '' ?>>
                    Afficher la bannière
                </label>
                <div class="form-actions">
                    <button type="submit" class="btn btn-primary btn-sm">Publier / Mettre à jour</button>
                </div>
            </form>
            <form method="post" class="form">
                <input type="hidden" name="action" value="toggle_announcement">
                <button type="submit" class="btn btn-ghost btn-sm">
                    <?= $announcementActive ? 'Masquer la bannière' : 'Afficher la bannière' ?>
                </button>
            </form>
        </section>
    </div>

    <!-- Sécurité 2FA & Mot de passe -->
    <section class="card">
        <h2>Paramètres de Sécurité 2FA</h2>
        <div class="security-grid">
            <div class="security-item">
                <div class="security-label">Google Authenticator (2FA)</div>
                <div class="security-value">
                    <?php if ($twoFaActive): ?>
                        <span class="badge badge-success">Activée</span>
                    <?php else: ?>
                        <span class="badge badge-warning">Non activée</span>
                    <?php endif; ?>
                </div>
                <?php if ($twoFaActive): ?>
                    <p class="muted">Le QR Code et la clé secrète ne sont plus affichés (masqués définitivement après la première validation).</p>
                    <p class="muted">Codes de secours restants : <strong><?= $recoveryRemaining ?></strong></p>
                <?php else: ?>
                    <p class="muted">La 2FA sera configurée automatiquement à la prochaine connexion (QR Code + clé secrète).</p>
                <?php endif; ?>
            </div>

            <div class="security-item">
                <div class="security-label">Mot de passe SUPER_ADMIN</div>
                <form method="post" class="form">
                    <input type="hidden" name="action" value="change_password">
                    <label class="label">Mot de passe actuel</label>
                    <input class="input" type="password" name="current_password" required>
                    <label class="label">Nouveau mot de passe</label>
                    <input class="input" type="password" name="new_password" required minlength="8">
                    <label class="label">Confirmer le nouveau mot de passe</label>
                    <input class="input" type="password" name="confirm_password" required minlength="8">
                    <button type="submit" class="btn btn-primary btn-sm">Modifier le mot de passe</button>
                </form>
            </div>
        </div>
    </section>
</main>
</body>
</html>