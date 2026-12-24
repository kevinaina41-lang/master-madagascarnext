<?php
// p1/views/documents.php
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

$flash = $_SESSION['p1_flash'] ?? null;
unset($_SESSION['p1_flash']);

// --- PROF : dépôt d'un document ---
if ($role === 'PROF') {
    $stmt = $pdo->prepare("SELECT nom FROM users WHERE id = ? LIMIT 1");
    $stmt->execute([$user['user_id']]);
    $nomAffiche = $stmt->fetchColumn() ?: $user['identifiant'];

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'add_document') {
        $titre = trim($_POST['titre'] ?? '');
        $url = trim($_POST['fichier_url'] ?? '');

        if ($titre === '' || $url === '') {
            $_SESSION['p1_flash'] = ['type' => 'error', 'msg' => 'Titre et lien du document obligatoires.'];
        } else {
            $stmtIns = $pdo->prepare("
                INSERT INTO documents (etablissement_id, titre, fichier_url, type_document, visible_pour, depose_par, created_at)
                VALUES (?, ?, ?, 'SUJET', 'ELEVES', ?, ?)
            ");
            $stmtIns->execute([$etabId, $titre, $url, $user['user_id'], date('Y-m-d H:i:s')]);
            $_SESSION['p1_flash'] = ['type' => 'success', 'msg' => 'Document déposé pour les élèves.'];
        }
        header('Location: index.php?r=documents');
        exit;
    }
} elseif ($eleveId) {
    $stmt = $pdo->prepare("SELECT el.*, c.nom AS classe_nom FROM eleves el LEFT JOIN classes c ON c.id = el.classe_id WHERE el.id = ? LIMIT 1");
    $stmt->execute([$eleveId]);
    $el = $stmt->fetch();
    if ($el) {
        $nomAffiche = trim(($el['nom'] ?? '') . ' ' . ($el['prenom'] ?? ''));
        $classeNom = $el['classe_nom'] ?? '';
        $classeId = !empty($el['classe_id']) ? (int)$el['classe_id'] : null;
    }
}

// Récupération des documents visibles
$docs = [];
if ($role === 'PROF') {
    $stmt = $pdo->prepare("SELECT * FROM documents WHERE etablissement_id = ? AND depose_par = ? ORDER BY id DESC");
    $stmt->execute([$etabId, $user['user_id']]);
    $docs = $stmt->fetchAll();
} else {
    $dest = ($role === 'PARENT') ? 'PARENTS' : 'ELEVES';
    $sql = "SELECT * FROM documents WHERE etablissement_id = ? AND (visible_pour = 'TOUS' OR visible_pour = ?)";
    $params = [$etabId, $dest];
    if ($classeId) {
        $sql .= " AND (classe_id IS NULL OR classe_id = ?)";
        $params[] = $classeId;
    }
    $sql .= " AND (eleve_id IS NULL OR eleve_id = ?)";
    $params[] = $eleveId;
    $sql .= " ORDER BY id DESC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $docs = $stmt->fetchAll();
}

$initiale = strtoupper(mb_substr($nomAffiche, 0, 1));
$nomEcole = $etab['nom'] ?? 'École';
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mes documents — <?= htmlspecialchars($nomEcole) ?></title>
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
        <div class="portal-title-big">Mes documents</div>
    </header>

    <div class="portal-body">
        <?php if ($announcement): ?>
            <div class="alert alert-banner"><strong>Annonce :</strong> <?= htmlspecialchars($announcement) ?></div>
        <?php endif; ?>

        <?php if ($flash): ?>
            <div class="alert alert-<?= $flash['type'] === 'error' ? 'error' : 'success' ?>"><?= htmlspecialchars($flash['msg']) ?></div>
        <?php endif; ?>

        <?php if ($role === 'PROF'): ?>
            <div class="section-card">
                <h2 style="font-size:15px;margin-bottom:8px;">Déposer un document (sujet, cours...)</h2>
                <form method="post" class="form">
                    <input type="hidden" name="action" value="add_document">
                    <div class="field">
                        <label class="label">Titre *</label>
                        <input class="input" name="titre" required placeholder="Ex: Sujet de Mathématiques">
                    </div>
                    <div class="field">
                        <label class="label">Lien du document *</label>
                        <input class="input" type="url" name="fichier_url" required placeholder="https://...">
                    </div>
                    <button class="btn btn-primary btn-block" type="submit">Déposer pour les élèves</button>
                </form>
            </div>
        <?php endif; ?>

        <div class="section-head"><h2>Documents disponibles (<?= count($docs) ?>)</h2></div>

        <div class="section-card">
            <?php if (empty($docs)): ?>
                <p class="muted">Aucun document pour le moment.</p>
            <?php else: ?>
                <?php foreach ($docs as $d): ?>
                    <div class="course-item">
                        <div class="course-date"><?= htmlspecialchars(substr($d['created_at'], 0, 10)) ?></div>
                        <div class="course-main">
                            <div class="course-title"><?= htmlspecialchars($d['titre']) ?></div>
                            <div class="course-meta"><?= htmlspecialchars($d['type_document']) ?> · <?= htmlspecialchars($d['visible_pour']) ?></div>
                            <p style="margin-top:6px;"><a class="section-link" href="<?= htmlspecialchars($d['fichier_url']) ?>" target="_blank">Télécharger / Ouvrir ↗</a></p>
                        </div>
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