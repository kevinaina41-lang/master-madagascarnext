<?php
// p2/views/dashboard.php
declare(strict_types=1);

require_once __DIR__ . '/../app/Auth2.php';
require_once __DIR__ . '/../app/Ecole.php';
require_once __DIR__ . '/../../app/Support.php';
require_once __DIR__ . '/../../app/Etablissement.php';

$user = auth2_require();
$etabId = (int)$user['etablissement_id'];
$role = $user['role'];
$etab = auth2_etablissement($etabId);
$stats = ecole_stats($etabId, $role);
$announcement = auth2_global_announcement();

$supportActive = function_exists('support_is_active') && support_is_active();

$logo = $etab['logo_url'] ?? '';
$nomEcole = $etab['nom'] ?? 'École';
$codeEcole = $etab['code_court'] ?? '';
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tableau de bord — <?= htmlspecialchars($nomEcole) ?></title>
    <link rel="stylesheet" href="/p2/public/style.css">
</head>
<body>
<div class="app-shell">
    <aside class="sidebar">
        <div class="sidebar-brand">
            <div class="sidebar-logo">
                <?php if ($logo): ?><img src="<?= htmlspecialchars($logo) ?>" alt="Logo"><?php else: ?>M<?php endif; ?>
            </div>
            <div class="sidebar-brand-name"><?= htmlspecialchars($nomEcole) ?><br><span style="color:#9ca3af;font-weight:500;"><?= htmlspecialchars($codeEcole) ?></span></div>
        </div>
        <nav class="sidebar-nav">
            <a class="side-link active" href="index.php?r=dashboard">Tableau de bord</a>

            <?php if (in_array($role, ['ADM','CP'], true)): ?>
                <a class="side-link" href="index.php?r=eleves">Élèves & Inscriptions</a>
                <a class="side-link" href="index.php?r=import_eleves">Import Excel / CSV</a>
                <a class="side-link" href="index.php?r=ecolages">Écolages</a>
            <?php endif; ?>

            <?php if (in_array($role, ['ADM','SP','SC'], true)): ?>
                <a class="side-link" href="index.php?r=publications">Publications d'infos</a>
            <?php endif; ?>

            <?php if (in_array($role, ['ADM','SP'], true)): ?>
                <a class="side-link" href="index.php?r=surveillance">Surveillance & Pointage</a>
                <a class="side-link" href="index.php?r=justifications">Justifications d'absence</a>
            <?php endif; ?>

            <?php if (in_array($role, ['ADM','SC'], true)): ?>
                <a class="side-link" href="index.php?r=notes">Notes & Bulletins</a>
            <?php endif; ?>

            <?php if ($role === 'ADM'): ?>
                <a class="side-link" href="index.php?r=parametres">Paramètres & Personnel</a>
            <?php endif; ?>
        </nav>
        <div class="sidebar-foot">
            Connecté : <?= htmlspecialchars($user['identifiant']) ?><br>
            <a href="index.php?r=logout" style="color:#fca5a5;text-decoration:none;">Déconnexion</a>
        </div>
    </aside>

    <div class="main-wrap">
        <header class="topbar">
            <div class="topbar-title">
                <?php if ($logo): ?><img class="topbar-school-logo" src="<?= htmlspecialchars($logo) ?>" alt=""><?php endif; ?>
                <?= htmlspecialchars($nomEcole) ?>
            </div>
            <div class="topbar-right">
                <span class="role-chip"><?= htmlspecialchars($role) ?></span>
                <span class="user-chip"><?= htmlspecialchars($user['identifiant']) ?></span>
            </div>
        </header>

        <main class="container">
            <?php if ($supportActive): ?>
                <div class="alert alert-banner" style="background:#1d4ed8;color:#fff;border-color:#1d4ed8;">
                    <strong>MODE SUPPORT ACTIVÉ</strong> — Vous êtes connecté en tant qu'administrateur de secours. Les montants et noms sont masqués par confidentialité.
                </div>
            <?php endif; ?>

            <?php if ($announcement): ?>
                <div class="alert alert-banner"><strong>Annonce :</strong> <?= htmlspecialchars($announcement) ?></div>
            <?php endif; ?>

            <div class="page-head">
                <h1>Tableau de bord</h1>
            </div>

            <section class="kpi-grid">
                <div class="kpi-card">
                    <div class="kpi-label">Élèves inscrits</div>
                    <div class="kpi-value"><?= number_format($stats['nb_eleves']) ?></div>
                    <div class="kpi-sub">Total établissement</div>
                </div>

                <?php if (in_array($role, ['ADM','CP'], true)): ?>
                    <div class="kpi-card">
                        <div class="kpi-label">Écolages encaissés</div>
                        <div class="kpi-value"><?= $supportActive ? '•••••• Ar' : number_format($stats['encaisse_mois'], 0, ',', ' ') . ' Ar' ?></div>
                        <div class="kpi-sub">Aujourd'hui : <?= $supportActive ? '•••••• Ar' : number_format($stats['encaisse_jour'], 0, ',', ' ') . ' Ar' ?></div>
                    </div>
                <?php endif; ?>

                <div class="kpi-card kpi-danger">
                    <div class="kpi-label">Absences / retards aujourd'hui</div>
                    <div class="kpi-value"><?= number_format($stats['absences_jour']) ?></div>
                    <div class="kpi-sub">Saisies du jour</div>
                </div>

                <div class="kpi-card">
                    <div class="kpi-label">Enseignants</div>
                    <div class="kpi-value"><?= number_format($stats['nb_profs'] ?? 0) ?></div>
                    <div class="kpi-sub">Comptes PRF actifs</div>
                </div>
            </section>

            <div class="quick-actions">
                <?php if (in_array($role, ['ADM','CP'], true)): ?>
                    <a class="btn btn-primary" href="index.php?r=eleves">+ Nouvel Élève</a>
                    <a class="btn btn-outline" href="index.php?r=import_eleves">Import Excel / CSV</a>
                    <a class="btn btn-dark" href="index.php?r=ecolages">Encaisser un Écolage</a>
                <?php endif; ?>

                <?php if (in_array($role, ['ADM','SC'], true)): ?>
                    <a class="btn btn-outline" href="index.php?r=notes">Notes & Bulletins</a>
                <?php endif; ?>

                <?php if (in_array($role, ['ADM','SP','SC'], true)): ?>
                    <a class="btn btn-outline" href="index.php?r=publications">Publier une info</a>
                <?php endif; ?>
            </div>
        </main>
    </div>
</div>
</body>
</html>