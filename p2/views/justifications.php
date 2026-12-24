<?php
// p2/views/justifications.php
declare(strict_types=1);

require_once __DIR__ . '/../app/Auth2.php';
require_once __DIR__ . '/../app/Ecole.php';

$user = auth2_require();
if (!in_array($user['role'], ['ADM','SP','PRF','PROF'], true)) {
    header('Location: index.php?r=dashboard');
    exit;
}

$etabId = (int)$user['etablissement_id'];
$etab = auth2_etablissement($etabId);

$flash = $_SESSION['p2_flash'] ?? null;
unset($_SESSION['p2_flash']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $justifId = (int)($_POST['justif_id'] ?? 0);

    if ($action === 'traiter' && $justifId > 0) {
        $decision = $_POST['decision'] ?? 'REFUSER';
        ecole_traiter_justification($etabId, $justifId, (int)$user['id'], $decision);
        $_SESSION['p2_flash'] = ['type' => 'success', 'msg' => "Justification " . ($decision === 'ACCEPTER' ? 'acceptée' : 'refusée') . "."];
        header('Location: index.php?r=justifications');
        exit;
    }
}

// Liste des justifications en attente + traitées
$pdo = db();
$stmt = $pdo->prepare("
    SELECT j.*, a.type AS absence_type, a.date_absence, a.motif AS absence_motif,
           el.nom AS eleve_nom, el.prenom AS eleve_prenom, el.classe_id, c.nom AS classe_nom
    FROM justifications_absences j
    JOIN absences a ON a.id = j.absence_id
    JOIN eleves el ON el.id = a.eleve_id
    LEFT JOIN classes c ON c.id = el.classe_id
    WHERE j.etablissement_id = ?
    ORDER BY j.id DESC
");
$stmt->execute([$etabId]);
$justifications = $stmt->fetchAll();

$logo = $etab['logo_url'] ?? '';
$nomEcole = $etab['nom'] ?? 'École';
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Justifications d'absence — <?= htmlspecialchars($nomEcole) ?></title>
    <link rel="stylesheet" href="/p2/public/style.css">
</head>
<body>
<div class="app-shell">
    <aside class="sidebar">
        <div class="sidebar-brand">
            <div class="sidebar-logo"><?php if ($logo): ?><img src="<?= htmlspecialchars($logo) ?>" alt=""><?php else: ?>M<?php endif; ?></div>
            <div class="sidebar-brand-name"><?= htmlspecialchars($nomEcole) ?></div>
        </div>
        <nav class="sidebar-nav">
            <a class="side-link" href="index.php?r=dashboard">Tableau de bord</a>
            <a class="side-link active" href="index.php?r=justifications">Justifications d'absence</a>
        </nav>
        <div class="sidebar-foot">
            Connecté : <?= htmlspecialchars($user['identifiant']) ?><br>
            <a href="index.php?r=logout" style="color:#fca5a5;text-decoration:none;">Déconnexion</a>
        </div>
    </aside>

    <div class="main-wrap">
        <header class="topbar">
            <div class="topbar-title"><?= htmlspecialchars($nomEcole) ?> — Justifications d'absence</div>
            <div class="topbar-right"><span class="role-chip"><?= htmlspecialchars($user['role']) ?></span></div>
        </header>

        <main class="container">
            <?php if ($flash): ?>
                <div class="alert alert-<?= $flash['type'] === 'error' ? 'error' : 'success' ?>"><?= htmlspecialchars($flash['msg']) ?></div>
            <?php endif; ?>

            <div class="card">
                <h2>Demandes de justification (<?= count($justifications) ?>)</h2>
                <div class="table-wrap">
                    <table class="table">
                        <thead>
                        <tr>
                            <th>Date absence</th>
                            <th>Élève</th>
                            <th>Classe</th>
                            <th>Type</th>
                            <th>Motif justifié</th>
                            <th>Statut</th>
                            <th>Action</th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php if (empty($justifications)): ?>
                            <tr><td colspan="7" class="empty">Aucune justification pour le moment.</td></tr>
                        <?php endif; ?>
                        <?php foreach ($justifications as $j): ?>
                            <?php
                            $statut = $j['statut'];
                            $badge = $statut === 'EN_ATTENTE' ? 'badge-warning' : ($statut === 'ACCEPTEE' ? 'badge-success' : 'badge-danger');
                            ?>
                            <tr>
                                <td><?= htmlspecialchars($j['date_absence']) ?></td>
                                <td><strong><?= htmlspecialchars($j['eleve_nom'] . ' ' . ($j['eleve_prenom'] ?? '')) ?></strong></td>
                                <td><?= htmlspecialchars($j['classe_nom'] ?? '—') ?></td>
                                <td><?= htmlspecialchars($j['absence_type']) ?></td>
                                <td><?= nl2br(htmlspecialchars($j['motif'] ?? '')) ?></td>
                                <td><span class="badge <?= $badge ?>"><?= htmlspecialchars(str_replace('_', ' ', $statut)) ?></span></td>
                                <td>
                                    <?php if ($statut === 'EN_ATTENTE'): ?>
                                        <form method="post" class="inline-form">
                                            <input type="hidden" name="action" value="traiter">
                                            <input type="hidden" name="justif_id" value="<?= (int)$j['id'] ?>">
                                            <button class="btn btn-success btn-xs" name="decision" value="ACCEPTER" type="submit">Accepter</button>
                                            <button class="btn btn-warning btn-xs" name="decision" value="REFUSER" type="submit">Refuser</button>
                                        </form>
                                    <?php else: ?>
                                        <span class="muted">—</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </main>
    </div>
</div>
</body>
</html>