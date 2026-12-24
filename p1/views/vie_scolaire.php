<?php
// p1/views/vie_scolaire.php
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
$absences = [];
$eleves = [];
$classes = [];
$classeId = 0;

$flash = $_SESSION['p1_flash'] ?? null;
unset($_SESSION['p1_flash']);

// --- PROF : faire l'appel ---
if ($role === 'PROF') {
    $stmt = $pdo->prepare("SELECT nom FROM users WHERE id = ? LIMIT 1");
    $stmt->execute([$user['user_id']]);
    $nomAffiche = $stmt->fetchColumn() ?: $user['identifiant'];

    $classes = auth1_classes($etabId);
    $classeId = isset($_GET['classe']) ? (int)$_GET['classe'] : (int)($classes[0]['id'] ?? 0);
    $eleves = $classeId ? auth1_eleves_classe($etabId, $classeId) : [];

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'appel') {
        $statuts = $_POST['statut'] ?? []; // [eleve_id => PRESENT/RETARD/ABSENCE]
        foreach ($statuts as $elId => $statut) {
            if (in_array($statut, ['ABSENCE','RETARD'], true)) {
                auth1_enregistrer_absence($etabId, (int)$user['user_id'], (int)$elId, $statut, null);
            }
        }
        $_SESSION['p1_flash'] = ['type' => 'success', 'msg' => 'Appel enregistré.'];
        header('Location: index.php?r=vie_scolaire&classe=' . $classeId);
        exit;
    }
} elseif ($eleveId) {
    // --- ÉLÈVE / PARENT ---
    $stmt = $pdo->prepare("SELECT el.*, c.nom AS classe_nom FROM eleves el LEFT JOIN classes c ON c.id = el.classe_id WHERE el.id = ? LIMIT 1");
    $stmt->execute([$eleveId]);
    $el = $stmt->fetch();
    if ($el) {
        $nomAffiche = trim(($el['nom'] ?? '') . ' ' . ($el['prenom'] ?? ''));
        $classeNom = $el['classe_nom'] ?? '';
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'justifier') {
        $absenceId = (int)($_POST['absence_id'] ?? 0);
        $motif = trim($_POST['motif'] ?? '');
        if ($absenceId > 0 && $motif !== '') {
            auth1_justifier_absence($etabId, $absenceId, $role, $motif);
            $_SESSION['p1_flash'] = ['type' => 'success', 'msg' => 'Justification envoyée. Elle sera traitée par l\'enseignant.'];
        } else {
            $_SESSION['p1_flash'] = ['type' => 'error', 'msg' => 'Motif obligatoire.'];
        }
        header('Location: index.php?r=vie_scolaire');
        exit;
    }

    $absences = auth1_absences_eleve($etabId, $eleveId);
}

$initiale = strtoupper(mb_substr($nomAffiche, 0, 1));
$logo = $etab['logo_url'] ?? '';
$nomEcole = $etab['nom'] ?? 'École';
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $role === 'PROF' ? 'Appel' : 'Vie scolaire' ?> — <?= htmlspecialchars($nomEcole) ?></title>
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
        <div class="portal-title-big"><?= $role === 'PROF' ? 'Présence / Appel' : 'Vie scolaire' ?></div>
    </header>

    <div class="portal-body">
        <?php if ($announcement): ?>
            <div class="alert alert-banner"><strong>Annonce :</strong> <?= htmlspecialchars($announcement) ?></div>
        <?php endif; ?>

        <?php if ($flash): ?>
            <div class="alert alert-<?= $flash['type'] === 'error' ? 'error' : 'success' ?>"><?= htmlspecialchars($flash['msg']) ?></div>
        <?php endif; ?>

        <?php if ($role === 'PROF'): ?>
            <div class="section-head">
                <h2>Choisir une classe</h2>
                <form method="get" style="display:flex;gap:6px;">
                    <input type="hidden" name="r" value="vie_scolaire">
                    <select class="input" name="classe" onchange="this.form.submit()" style="padding:6px 8px;font-size:12px;">
                        <?php foreach ($classes as $c): ?>
                            <option value="<?= (int)$c['id'] ?>" <?= $classeId === (int)$c['id'] ? 'selected' : '' ?>><?= htmlspecialchars($c['nom']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </form>
            </div>

            <div class="section-card">
                <?php if (empty($eleves)): ?>
                    <p class="muted">Aucun élève dans cette classe.</p>
                <?php else: ?>
                    <form method="post" class="form">
                        <input type="hidden" name="action" value="appel">
                        <?php foreach ($eleves as $el): ?>
                            <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;padding:8px 0;border-bottom:1px solid #f1f2f4;">
                                <div>
                                    <strong><?= htmlspecialchars($el['nom'] . ' ' . ($el['prenom'] ?? '')) ?></strong><br>
                                    <span class="muted"><?= htmlspecialchars($el['identifiant_eleve'] ?? '') ?></span>
                                </div>
                                <select class="input" name="statut[<?= (int)$el['id'] ?>]" style="max-width:150px;">
                                    <option value="PRESENT">Présent</option>
                                    <option value="RETARD">Retard</option>
                                    <option value="ABSENCE">Absent</option>
                                </select>
                            </div>
                        <?php endforeach; ?>
                        <button type="submit" class="btn btn-primary btn-block" style="margin-top:12px;">Terminer l'appel</button>
                    </form>
                <?php endif; ?>
            </div>

        <?php else: ?>
            <div class="section-head"><h2>Absences et retards</h2></div>
            <div class="section-card">
                <?php if (empty($absences)): ?>
                    <p class="muted">Aucune absence ou retard enregistré.</p>
                <?php else: ?>
                    <?php foreach ($absences as $a): ?>
                        <div class="course-item">
                            <div class="course-date"><?= htmlspecialchars($a['date_absence']) ?></div>
                            <div class="course-main">
                                <div class="course-title"><?= htmlspecialchars($a['type']) ?></div>
                                <div class="course-meta">
                                    <?= $a['motif'] ? 'Motif : ' . htmlspecialchars($a['motif']) : 'Non justifié' ?>
                                    <?php if (!empty($a['justif_statut'])): ?>
                                        · Justification : <strong><?= htmlspecialchars(str_replace('_', ' ', $a['justif_statut'])) ?></strong>
                                    <?php endif; ?>
                                </div>

                                <?php if (empty($a['justif_statut']) || $a['justif_statut'] === 'REFUSEE'): ?>
                                    <form method="post" class="form" style="margin-top:8px;">
                                        <input type="hidden" name="action" value="justifier">
                                        <input type="hidden" name="absence_id" value="<?= (int)$a['id'] ?>">
                                        <input class="input" name="motif" placeholder="Motif de justification..." required>
                                        <button class="btn btn-outline btn-xs" type="submit">Justifier (7 jours)</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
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