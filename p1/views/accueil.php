<?php
// p1/views/accueil.php
declare(strict_types=1);

require_once __DIR__ . '/../app/Auth1.php';

$user = auth1_require();
$etabId = (int)$user['etablissement_id'];
$etab = auth1_etablissement($etabId);
$announcement = auth1_global_announcement();

$role = $user['role'];
$logo = $etab['logo_url'] ?? '';
$nomEcole = $etab['nom'] ?? 'École';

// Récupération des infos élève / prof
$pdo = db();
$nomAffiche = 'Utilisateur';
$classeNom = '';
$eleveId = $user['eleve_id'] ?? null;

if ($role === 'PROF' && !empty($user['user_id'])) {
    $stmt = $pdo->prepare("SELECT nom FROM users WHERE id = ? LIMIT 1");
    $stmt->execute([$user['user_id']]);
    $nomAffiche = $stmt->fetchColumn() ?: $user['identifiant'];
} elseif ($eleveId) {
    $stmt = $pdo->prepare("SELECT el.*, c.nom AS classe_nom FROM eleves el LEFT JOIN classes c ON c.id = el.classe_id WHERE el.id = ? LIMIT 1");
    $stmt->execute([$eleveId]);
    $el = $stmt->fetch();
    if ($el) {
        $nomAffiche = trim(($el['nom'] ?? '') . ' ' . ($el['prenom'] ?? ''));
        $classeNom = $el['classe_nom'] ?? '';
    }
}

// Prochains cours (emploi du temps de la classe pour un élève/parent, ou du prof)
$prochainsCours = [];
if ($eleveId) {
    $stmt = $pdo->prepare("
        SELECT edt.*, c.nom AS classe_nom
        FROM emploi_du_temps edt
        JOIN eleves el ON el.classe_id = edt.classe_id
        JOIN classes c ON c.id = edt.classe_id
        WHERE el.id = ? AND edt.etablissement_id = ?
        ORDER BY edt.jour, edt.creneau
        LIMIT 6
    ");
    $stmt->execute([$eleveId, $etabId]);
    $prochainsCours = $stmt->fetchAll();
} elseif ($role === 'PROF') {
    $stmt = $pdo->prepare("
        SELECT edt.*, c.nom AS classe_nom
        FROM emploi_du_temps edt
        JOIN classes c ON c.id = edt.classe_id
        WHERE edt.etablissement_id = ? AND edt.professeur = ?
        ORDER BY edt.jour, edt.creneau
        LIMIT 6
    ");
    $stmt->execute([$etabId, $user['identifiant']]);
    $prochainsCours = $stmt->fetchAll();
}

// Assiduité (absences/retards pour un élève)
$nbAbsences = 0;
$nbRetards = 0;
if ($eleveId) {
    $stmt = $pdo->prepare("SELECT type, COUNT(*) as c FROM absences WHERE etablissement_id = ? AND eleve_id = ? GROUP BY type");
    $stmt->execute([$etabId, $eleveId]);
    foreach ($stmt->fetchAll() as $row) {
        if ($row['type'] === 'ABSENCE') $nbAbsences = (int)$row['c'];
        if ($row['type'] === 'RETARD') $nbRetards = (int)$row['c'];
    }
}

// Notifications non lues (simple compteur)
$stmtN = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE etablissement_id = ? AND destinataire_type = ? AND lu = 0");
$stmtN->execute([$etabId, $role === 'PROF' ? 'PROF' : ($role === 'PARENT' ? 'PARENT' : 'ELEVE')]);
$nonLues = (int)$stmtN->fetchColumn();

$initiale = strtoupper(mb_substr($nomAffiche, 0, 1));
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Accueil — <?= htmlspecialchars($nomEcole) ?></title>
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
                <button class="portal-icon-btn" onclick="openDrawer()" title="Menu">
                    ☰
                    <?php if ($nonLues > 0): ?><span class="portal-badge"><?= $nonLues ?></span><?php endif; ?>
                </button>
            </div>
        </div>
        <div class="portal-title-big">Accueil</div>
    </header>

    <div class="portal-body">
        <?php if ($announcement): ?>
            <div class="alert alert-banner"><strong>Annonce :</strong> <?= htmlspecialchars($announcement) ?></div>
        <?php endif; ?>

        <div class="section-head">
            <h2>Prochains cours</h2>
            <a class="section-link" href="index.php?r=cours">Tout voir ↗</a>
        </div>

        <div class="section-card">
            <?php if (empty($prochainsCours)): ?>
                <p class="muted">Aucun cours programmé pour le moment.</p>
            <?php else: ?>
                <?php foreach ($prochainsCours as $c): ?>
                    <div class="course-item">
                        <div class="course-date"><?= htmlspecialchars($c['jour']) ?><br><small><?= htmlspecialchars($c['creneau']) ?></small></div>
                        <div class="course-main">
                            <div class="course-title"><?= htmlspecialchars($c['matiere']) ?></div>
                            <div class="course-meta">
                                <?= htmlspecialchars($c['professeur'] ?? '—') ?>
                                <?php if (!empty($c['classe_nom'])): ?> · <?= htmlspecialchars($c['classe_nom']) ?><?php endif; ?>
                                <?php if (!empty($c['salle'])): ?> · Salle <?= htmlspecialchars($c['salle']) ?><?php endif; ?>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <div class="section-head">
            <h2>Assiduité</h2>
            <a class="section-link" href="index.php?r=vie_scolaire">Détail ↗</a>
        </div>

        <div class="section-card">
            <?php if ($role === 'PROF'): ?>
                <p class="muted">Utilisez le menu pour faire l'appel de vos classes.</p>
            <?php else: ?>
                <p style="font-size:14px;">
                    Absences : <strong><?= $nbAbsences ?></strong> · Retards : <strong><?= $nbRetards ?></strong>
                </p>
                <p class="muted" style="margin-top:6px;">Vous pouvez justifier une absence sous 7 jours depuis « Vie scolaire ».</p>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Menu latéral -->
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