<?php
// p1/views/informations.php
declare(strict_types=1);

require_once __DIR__ . '/../app/Auth1.php';

$user = auth1_require();
$etabId = (int)$user['etablissement_id'];
$etab = auth1_etablissement($etabId);
$announcement = auth1_global_announcement();

$role = $user['role'];
$pdo = db();
$eleveId = $user['eleve_id'] ?? null;

$nomAffiche = 'Utilisateur';
$classeNom = '';
$classeId = null;

if ($eleveId) {
    $stmt = $pdo->prepare("SELECT el.*, c.nom AS classe_nom FROM eleves el LEFT JOIN classes c ON c.id = el.classe_id WHERE el.id = ? LIMIT 1");
    $stmt->execute([$eleveId]);
    $el = $stmt->fetch();
    if ($el) {
        $nomAffiche = trim(($el['nom'] ?? '') . ' ' . ($el['prenom'] ?? ''));
        $classeNom = $el['classe_nom'] ?? '';
        $classeId = !empty($el['classe_id']) ? (int)$el['classe_id'] : null;
    }
} elseif ($role === 'PROF') {
    $stmt = $pdo->prepare("SELECT nom FROM users WHERE id = ? LIMIT 1");
    $stmt->execute([$user['user_id']]);
    $nomAffiche = $stmt->fetchColumn() ?: $user['identifiant'];
}

$publications = auth1_publications_pour($etabId, $role, $classeId);

$initiale = strtoupper(mb_substr($nomAffiche, 0, 1));
$logo = $etab['logo_url'] ?? '';
$nomEcole = $etab['nom'] ?? 'École';
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Informations et sondages — <?= htmlspecialchars($nomEcole) ?></title>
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
        <div class="portal-title-big">Informations et sondages</div>
    </header>

    <div class="portal-body">
        <?php if ($announcement): ?>
            <div class="alert alert-banner"><strong>Annonce :</strong> <?= htmlspecialchars($announcement) ?></div>
        <?php endif; ?>

        <div class="section-head"><h2>Publications (<?= count($publications) ?>)</h2></div>

        <div class="section-card">
            <?php if (empty($publications)): ?>
                <p class="muted">Aucune information publiée pour le moment.</p>
            <?php else: ?>
                <?php foreach ($publications as $p): ?>
                    <div class="course-item" style="flex-direction:column;align-items:flex-start;">
                        <div class="course-title"><?= htmlspecialchars($p['titre']) ?></div>
                        <div class="course-meta">
                            Publié le <?= htmlspecialchars(substr($p['publie_le'], 0, 16)) ?>
                            <?php if ((int)$p['cible_parent_only'] === 1): ?> · <span class="badge badge-warning">Parents uniquement</span><?php endif; ?>
                        </div>
                        <p style="margin-top:8px;font-size:13px;white-space:pre-wrap;"><?= htmlspecialchars($p['contenu']) ?></p>
                        <?php if (!empty($p['piece_jointe_url'])): ?>
                            <p style="margin-top:6px;"><a class="section-link" href="<?= htmlspecialchars($p['piece_jointe_url']) ?>" target="_blank">Ouvrir la pièce jointe ↗</a></p>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="drawer" id="drawer">
    <div class="drawer-overlay" onclick="closeDrawer()"></div>
    <aside class="drawer-panel">
        <div class="drawer-user">
            <div class="drawer-avatar"><?= htmlspecialchars($initiale) ?></div>
            <div>
                <div style="font-weight:700;font-size:14px;"><?= htmlspecialchars($nomAffiche) ?></div>
                <div style="font-size:12px;opacity:.8;"><?= htmlspecialchars($nomEcole) ?></div>
            </div>
        </div>
        <a class="drawer-link" href="index.php?r=cours">Cours <span class="chev">⌄</span></a>
        <a class="drawer-link" href="index.php?r=resultats">Résultats <span class="chev">⌄</span></a>
        <a class="drawer-link" href="index.php?r=vie_scolaire">Vie scolaire <span class="chev">⌄</span></a>
        <a class="drawer-link" href="index.php?r=informations">Informations et sondages</a>
        <a class="drawer-link" href="index.php?r=profil">Informations personnelles <span class="chev">⌄</span></a>
        <a class="drawer-link" href="index.php?r=documents">Mes documents</a>
        <div class="drawer-foot">
            <a class="drawer-logout" href="index.php?r=logout">Déconnexion</a>
        </div>
    </aside>
</div>

<script>
function openDrawer() { document.getElementById('drawer').classList.add('open'); }
function closeDrawer() { document.getElementById('drawer').classList.remove('open'); }
</script>
</body>
</html>