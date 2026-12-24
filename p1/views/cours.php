<?php
// p1/views/cours.php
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
$emploi = [];
$coursAnnules = [];

if ($eleveId) {
    $stmt = $pdo->prepare("SELECT el.*, c.nom AS classe_nom FROM eleves el LEFT JOIN classes c ON c.id = el.classe_id WHERE el.id = ? LIMIT 1");
    $stmt->execute([$eleveId]);
    $el = $stmt->fetch();
    if ($el) {
        $nomAffiche = trim(($el['nom'] ?? '') . ' ' . ($el['prenom'] ?? ''));
        $classeNom = $el['classe_nom'] ?? '';
        if (!empty($el['classe_id'])) {
            $emploi = auth1_emploi_classe($etabId, (int)$el['classe_id']);
            $coursAnnules = auth1_cours_annules($etabId);
        }
    }
} elseif ($role === 'PROF') {
    $stmt = $pdo->prepare("SELECT nom FROM users WHERE id = ? LIMIT 1");
    $stmt->execute([$user['user_id']]);
    $nomAffiche = $stmt->fetchColumn() ?: $user['identifiant'];

    $stmt = $pdo->prepare("
        SELECT edt.*, c.nom AS classe_nom
        FROM emploi_du_temps edt
        JOIN classes c ON c.id = edt.classe_id
        WHERE edt.etablissement_id = ? AND edt.professeur = ?
        ORDER BY edt.jour, edt.creneau
    ");
    $stmt->execute([$etabId, $user['identifiant']]);
    $emploi = $stmt->fetchAll();

    $coursAnnules = auth1_cours_annules($etabId, $user['identifiant']);
}

$initiale = strtoupper(mb_substr($nomAffiche, 0, 1));
$logo = $etab['logo_url'] ?? '';
$nomEcole = $etab['nom'] ?? 'École';

// Formulaire annulation de cours (prof uniquement)
$flash = $_SESSION['p1_flash'] ?? null;
unset($_SESSION['p1_flash']);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $role === 'PROF') {
    $action = $_POST['action'] ?? '';
    if ($action === 'annuler_cours') {
        $edtId = (int)($_POST['edt_id'] ?? 0);
        $motif = trim($_POST['motif'] ?? '');
        if ($edtId > 0 && $motif !== '') {
            auth1_annuler_cours($etabId, $user['identifiant'], $edtId, $motif);
            $_SESSION['p1_flash'] = ['type' => 'success', 'msg' => 'Cours annulé. Les élèves sont informés.'];
        } else {
            $_SESSION['p1_flash'] = ['type' => 'error', 'msg' => 'Veuillez choisir un créneau et indiquer un motif.'];
        }
        header('Location: index.php?r=cours');
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cours — <?= htmlspecialchars($nomEcole) ?></title>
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
        <div class="portal-title-big">Mes cours</div>
    </header>

    <div class="portal-body">
        <?php if ($announcement): ?>
            <div class="alert alert-banner"><strong>Annonce :</strong> <?= htmlspecialchars($announcement) ?></div>
        <?php endif; ?>

        <?php if ($flash): ?>
            <div class="alert alert-<?= $flash['type'] === 'error' ? 'error' : 'success' ?>"><?= htmlspecialchars($flash['msg']) ?></div>
        <?php endif; ?>

        <div class="section-head"><h2>Emploi du temps</h2></div>
        <div class="section-card">
            <?php if (empty($emploi)): ?>
                <p class="muted">Aucun emploi du temps disponible pour le moment.</p>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="table">
                        <thead>
                        <tr>
                            <th>Jour</th>
                            <th>Créneau</th>
                            <th>Matière</th>
                            <th>Enseignant</th>
                            <th>Classe</th>
                            <th>Salle</th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($emploi as $e): ?>
                            <tr>
                                <td><strong><?= htmlspecialchars($e['jour']) ?></strong></td>
                                <td><?= htmlspecialchars($e['creneau']) ?></td>
                                <td><?= htmlspecialchars($e['matiere']) ?></td>
                                <td><?= htmlspecialchars($e['professeur'] ?? '—') ?></td>
                                <td><?= htmlspecialchars($e['classe_nom'] ?? '—') ?></td>
                                <td><?= htmlspecialchars($e['salle'] ?? '—') ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>

        <div class="section-head"><h2>Cours annulés</h2></div>
        <div class="section-card">
            <?php if (empty($coursAnnules)): ?>
                <p class="muted">Aucun cours annulé.</p>
            <?php else: ?>
                <?php foreach ($coursAnnules as $ca): ?>
                    <div class="course-item">
                        <div class="course-date"><?= htmlspecialchars($ca['date_cours']) ?></div>
                        <div class="course-main">
                            <div class="course-title">Cours annulé</div>
                            <div class="course-meta">Motif : <?= htmlspecialchars($ca['motif']) ?> · Enseignant : <?= htmlspecialchars($ca['prof_identifiant']) ?></div>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <?php if ($role === 'PROF' && !empty($emploi)): ?>
            <div class="section-head"><h2>Annuler un cours</h2></div>
            <div class="section-card">
                <form method="post" class="form">
                    <input type="hidden" name="action" value="annuler_cours">
                    <div class="field">
                        <label class="label">Créneau concerné</label>
                        <select class="input" name="edt_id" required>
                            <?php foreach ($emploi as $e): ?>
                                <option value="<?= (int)$e['id'] ?>">
                                    <?= htmlspecialchars($e['jour'] . ' ' . $e['creneau'] . ' — ' . $e['matiere'] . ' (' . $e['classe_nom'] . ')') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="field">
                        <label class="label">Motif *</label>
                        <input class="input" name="motif" required placeholder="Ex: Maladie, réunion...">
                    </div>
                    <button type="submit" class="btn btn-warning btn-block">Annuler ce cours</button>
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