<?php
// views/dashboard.php
// Tableau de bord principal : 4 KPI temps réel + gestion des établissements

declare(strict_types=1);

require_once __DIR__ . '/../app/Auth.php';
require_once __DIR__ . '/../app/Etablissement.php';
require_once __DIR__ . '/../app/Support.php';

$user = auth_require_super_admin();
$stats = etab_stats();
$etabs = etab_all();

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

// Action POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $etabId = (int)($_POST['etab_id'] ?? 0);

    if ($action === 'prolonger' && $etabId > 0) {
        $montant = (int)($_POST['montant'] ?? 0);
        etab_prolonger_30j($etabId, $montant, $_POST['reference'] ?? null);
        $_SESSION['flash'] = ['type' => 'success', 'msg' => "Établissement prolongé de 30 jours (" . number_format($montant, 0, ',', ' ') . " Ar enregistré)."];
        header('Location: /?r=dashboard');
        exit;
    }

    if ($action === 'toggle' && $etabId > 0) {
        $new = etab_toggle_statut($etabId);
        $_SESSION['flash'] = ['type' => 'info', 'msg' => "Statut mis à jour : $new."];
        header('Location: /?r=dashboard');
        exit;
    }

    if ($action === 'support' && $etabId > 0) {
        $sess = support_open_session((int)$user['id'], $etabId);
        $_SESSION['flash'] = [
            'type' => 'success',
            'msg' => "Session de support ouverte (30 min). Ouvrir : <a href='" . htmlspecialchars($sess['redirect_url']) . "' target='_blank'>Accéder à l'espace Admin</a>"
        ];
        header('Location: /?r=dashboard');
        exit;
    }

    if ($action === 'reset_password' && $etabId > 0) {
        $res = etab_reset_admin_password($etabId);
        if ($res) {
            $_SESSION['flash'] = ['type' => 'success', 'msg' => "Nouveau mot de passe pour {$res['identifiant']} : {$res['password']}"];
        } else {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => "Aucun compte ADM trouvé pour cet établissement."];
        }
        header('Location: /?r=dashboard');
        exit;
    }

    if ($action === 'delete_etab' && $etabId > 0) {
        $pwd = $_POST['super_password'] ?? '';
        if (etab_delete_with_password($etabId, $pwd, (int)$user['id'])) {
            $_SESSION['flash'] = ['type' => 'success', 'msg' => "Établissement supprimé définitivement."];
        } else {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => "Mot de passe SUPER_ADMIN incorrect. Suppression refusée."];
        }
        header('Location: /?r=dashboard');
        exit;
    }

    if ($action === 'reset_revenues') {
        $pwd = $_POST['super_password'] ?? '';
        if (etab_reset_revenues_with_password($pwd, (int)$user['id'])) {
            $_SESSION['flash'] = ['type' => 'success', 'msg' => "Journal financier réinitialisé."];
        } else {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => "Mot de passe SUPER_ADMIN incorrect. Réinitialisation refusée."];
        }
        header('Location: /?r=dashboard');
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tableau de bord Master</title>
    <link rel="stylesheet" href="/style.css">
</head>
<body class="app-body">
<header class="topbar">
    <div class="topbar-left">
        <div class="brand-mark">M</div>
        <span class="brand-name">Master MadagascarNext</span>
    </div>
    <nav class="topbar-nav">
        <a class="nav-link active" href="/?r=dashboard">Tableau de bord</a>
        <a class="nav-link" href="/?r=add_school">Ajouter une école</a>
        <a class="nav-link" href="/?r=settings">Finances & Sécurité</a>
    </nav>
    <div class="topbar-right">
        <span class="user-chip"><?= htmlspecialchars($user['identifiant']) ?></span>
        <a class="btn btn-ghost btn-sm" href="/?r=logout">Déconnexion</a>
    </div>
</header>

<main class="container">
    <?php if ($flash): ?>
        <div class="alert alert-<?= $flash['type'] === 'error' ? 'error' : ($flash['type'] === 'success' ? 'success' : 'info') ?>">
            <?= $flash['msg'] ?>
        </div>
    <?php endif; ?>

    <div class="page-head">
        <h1>Tableau de bord</h1>
        <div style="display:flex;gap:8px;flex-wrap:wrap;">
            <a class="btn btn-primary" href="/?r=add_school">+ Ajouter une Nouvelle École</a>
            <form method="post" class="inline-form" onsubmit="return confirm('Réinitialiser tout le journal financier ? Cette action est irréversible.');">
                <input type="hidden" name="action" value="reset_revenues">
                <input class="input input-xs" type="password" name="super_password" placeholder="Mot de passe SUPER_ADMIN" required>
                <button class="btn btn-outline btn-xs" type="submit">Réinitialiser revenus</button>
            </form>
        </div>
    </div>

    <!-- 4 Cartes KPI -->
    <section class="kpi-grid">
        <div class="kpi-card">
            <div class="kpi-label">Écoles Actives</div>
            <div class="kpi-value"><?= number_format($stats['ecoles_actives']) ?></div>
            <div class="kpi-sub">Statut ACTIF</div>
        </div>
        <div class="kpi-card">
            <div class="kpi-label">Utilisateurs Totaux Hébergés</div>
            <div class="kpi-value"><?= number_format($stats['utilisateurs_total']) ?></div>
            <div class="kpi-sub">Élèves, parents, enseignants, admins</div>
        </div>
        <div class="kpi-card">
            <div class="kpi-label">Revenus Encaissés</div>
            <div class="kpi-value"><?= number_format($stats['revenus_mois'], 0, ',', ' ') ?> Ar</div>
            <div class="kpi-sub">Ce mois-ci · Total : <?= number_format($stats['revenus_total'], 0, ',', ' ') ?> Ar</div>
        </div>
        <div class="kpi-card kpi-alert">
            <div class="kpi-label">Alertes d'Expiration</div>
            <div class="kpi-value"><?= number_format($stats['alertes_expiration']) ?></div>
            <div class="kpi-sub">Expire &lt; 5 jours ou suspendu</div>
        </div>
    </section>

    <!-- Tableau de Gestion des Établissements -->
    <section class="card">
        <div class="card-head">
            <h2>Gestion des Établissements Clients</h2>
            <span class="muted"><?= count($etabs) ?> école(s)</span>
        </div>
        <div class="table-wrap">
            <table class="table">
                <thead>
                <tr>
                    <th>Logo</th>
                    <th>Nom de l'école</th>
                    <th>Code</th>
                    <th>Nb Élèves</th>
                    <th>Identifiant Admin</th>
                    <th>Contact</th>
                    <th>Expiration</th>
                    <th>Statut</th>
                    <th>Actions</th>
                </tr>
                </thead>
                <tbody>
                <?php if (empty($etabs)): ?>
                    <tr><td colspan="9" class="empty">Aucun établissement pour le moment.</td></tr>
                <?php endif; ?>
                <?php foreach ($etabs as $e): ?>
                    <?php
                    $expTs = strtotime($e['date_expiration'] . ' 23:59:59');
                    $isExpired = $expTs < time();
                    $isSoon = !$isExpired && $expTs < time() + 5 * 86400;
                    $statusLabel = $e['statut'];
                    if ($isExpired) $statusLabel = 'EXPIRÉ';
                    ?>
                    <tr>
                        <td>
                            <?php if (!empty($e['logo_url'])): ?>
                                <img class="logo-thumb" src="<?= htmlspecialchars($e['logo_url']) ?>" alt="Logo">
                            <?php else: ?>
                                <div class="logo-fallback"><?= htmlspecialchars(substr($e['code_court'], 0, 1)) ?></div>
                            <?php endif; ?>
                        </td>
                        <td><strong><?= htmlspecialchars($e['nom']) ?></strong></td>
                        <td><code class="code-chip"><?= htmlspecialchars($e['code_court']) ?></code></td>
                        <td><?= (int)$e['nb_eleves'] ?></td>
                        <td><code><?= htmlspecialchars($e['admin_identifiant'] ?? '—') ?></code></td>
                        <td>
                            <div class="muted" style="font-size:12px;line-height:1.4;">
                                <?php if (!empty($e['telephone'])): ?>📞 <?= htmlspecialchars($e['telephone']) ?><br><?php endif; ?>
                                <?php if (!empty($e['email_contact'])): ?>✉️ <?= htmlspecialchars($e['email_contact']) ?><br><?php endif; ?>
                                <?php if (!empty($e['ville'])): ?>📍 <?= htmlspecialchars($e['ville']) ?><?php endif; ?>
                            </div>
                        </td>
                        <td class="<?= $isExpired ? 'text-danger' : ($isSoon ? 'text-warn' : '') ?>">
                            <?= htmlspecialchars($e['date_expiration']) ?>
                            <?php if ($isSoon): ?><span class="badge badge-warn">Bientôt</span><?php endif; ?>
                            <?php if ($isExpired): ?><span class="badge badge-danger">Expiré</span><?php endif; ?>
                        </td>
                        <td>
                            <span class="badge <?= $e['statut'] === 'ACTIF' ? 'badge-success' : 'badge-danger' ?>">
                                <?= htmlspecialchars($statusLabel) ?>
                            </span>
                        </td>
                        <td class="actions-cell">
                            <form method="post" class="inline-form" onsubmit="return confirm('Prolonger de 30 jours ?');">
                                <input type="hidden" name="action" value="prolonger">
                                <input type="hidden" name="etab_id" value="<?= (int)$e['id'] ?>">
                                <input class="input input-xs" type="number" name="montant" placeholder="Montant Ar" min="0" step="1000">
                                <button class="btn btn-success btn-xs" type="submit">+30 Jours</button>
                            </form>

                            <form method="post" class="inline-form">
                                <input type="hidden" name="action" value="toggle">
                                <input type="hidden" name="etab_id" value="<?= (int)$e['id'] ?>">
                                <button class="btn <?= $e['statut'] === 'ACTIF' ? 'btn-warning' : 'btn-success' ?> btn-xs" type="submit">
                                    <?= $e['statut'] === 'ACTIF' ? 'Suspendre' : 'Réactiver' ?>
                                </button>
                            </form>

                            <form method="post" class="inline-form">
                                <input type="hidden" name="action" value="support">
                                <input type="hidden" name="etab_id" value="<?= (int)$e['id'] ?>">
                                <button class="btn btn-secondary btn-xs" type="submit">Support Admin</button>
                            </form>

                            <form method="post" class="inline-form" onsubmit="return confirm('Réinitialiser le mot de passe du directeur ?');">
                                <input type="hidden" name="action" value="reset_password">
                                <input type="hidden" name="etab_id" value="<?= (int)$e['id'] ?>">
                                <button class="btn btn-outline btn-xs" type="submit">Réinitialiser MDP</button>
                            </form>

                            <form method="post" class="inline-form" onsubmit="return confirm('SUPPRIMER DÉFINITIVEMENT cet établissement et toutes ses données ?');">
                                <input type="hidden" name="action" value="delete_etab">
                                <input type="hidden" name="etab_id" value="<?= (int)$e['id'] ?>">
                                <input class="input input-xs" type="password" name="super_password" placeholder="Mot de passe SUPER_ADMIN" required>
                                <button class="btn btn-outline btn-xs" style="color:#b91c1c;border-color:#fecaca;" type="submit">Supprimer</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
</main>
</body>
</html>