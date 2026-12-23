<?php
// p2/views/notes.php
declare(strict_types=1);

require_once __DIR__ . '/../app/Auth2.php';
require_once __DIR__ . '/../app/Ecole.php';

$user = auth2_require();
if (!in_array($user['role'], ['ADM','SC'], true)) {
    header('Location: index.php?r=dashboard');
    exit;
}

$etabId = (int)$user['etablissement_id'];
$etab = auth2_etablissement($etabId);
$classes = ecole_classes($etabId);

$classeId = isset($_GET['classe']) ? (int)$_GET['classe'] : (int)($classes[0]['id'] ?? 0);
$matieres = $classeId ? ecole_matieres($etabId, $classeId) : [];
$eleves = $classeId ? ecole_eleves($etabId, $classeId) : [];

$flash = $_SESSION['p2_flash'] ?? null;
unset($_SESSION['p2_flash']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'add_matiere') {
        ecole_creer_matiere($etabId, $_POST['matiere_nom'] ?? '', (int)($_POST['coefficient'] ?? 1), $classeId ?: null);
        $_SESSION['p2_flash'] = ['type' => 'success', 'msg' => 'Matière ajoutée.'];
        header('Location: index.php?r=notes&classe=' . $classeId);
        exit;
    }
    if ($action === 'add_note') {
        ecole_enregistrer_note(
            $etabId,
            (int)$user['id'],
            (int)($_POST['eleve_id'] ?? 0),
            (int)($_POST['matiere_id'] ?? 0),
            (float)($_POST['note'] ?? 0),
            $_POST['type_eval'] ?? 'Devoir'
        );
        $_SESSION['p2_flash'] = ['type' => 'success', 'msg' => 'Note enregistrée.'];
        header('Location: index.php?r=notes&classe=' . $classeId);
        exit;
    }
}

$bulletins = $classeId ? ecole_calculer_bulletins($etabId, $classeId) : [];
$logo = $etab['logo_url'] ?? '';
$nomEcole = $etab['nom'] ?? 'École';
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Notes & Bulletins — <?= htmlspecialchars($nomEcole) ?></title>
    <link rel="stylesheet" href="/p2/public/style.css">
</head>
<body>
<div class="app-shell">
    <aside class="sidebar no-print">
        <div class="sidebar-brand">
            <div class="sidebar-logo"><?php if ($logo): ?><img src="<?= htmlspecialchars($logo) ?>" alt=""><?php else: ?>M<?php endif; ?></div>
            <div class="sidebar-brand-name"><?= htmlspecialchars($nomEcole) ?></div>
        </div>
        <nav class="sidebar-nav">
            <a class="side-link" href="index.php?r=dashboard">Tableau de bord</a>
            <a class="side-link active" href="index.php?r=notes">Notes & Bulletins</a>
        </nav>
        <div class="sidebar-foot"><?= htmlspecialchars($user['identifiant']) ?> · <a href="index.php?r=logout" style="color:#fca5a5;">Déconnexion</a></div>
    </aside>

    <div class="main-wrap">
        <header class="topbar no-print">
            <div class="topbar-title"><?= htmlspecialchars($nomEcole) ?> — Notes & Bulletins</div>
            <div class="topbar-right"><span class="role-chip"><?= htmlspecialchars($user['role']) ?></span></div>
        </header>

        <main class="container">
            <?php if ($flash): ?>
                <div class="alert alert-success no-print"><?= htmlspecialchars($flash['msg']) ?></div>
            <?php endif; ?>

            <div class="page-head no-print">
                <h1>Notes & Bulletins</h1>
                <form method="get" style="display:flex;gap:8px;align-items:center;">
                    <input type="hidden" name="r" value="notes">
                    <select class="input input-xs" name="classe" onchange="this.form.submit()">
                        <?php foreach ($classes as $c): ?>
                            <option value="<?= (int)$c['id'] ?>" <?= $classeId === (int)$c['id'] ? 'selected' : '' ?>><?= htmlspecialchars($c['nom']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </form>
            </div>

            <?php if (!$classeId): ?>
                <div class="card"><p class="muted">Aucune classe configurée. Créez d'abord une classe dans Paramètres.</p></div>
            <?php else: ?>

                <div class="card no-print">
                    <h2>Matières de la classe</h2>
                    <form method="post" class="form" style="display:flex;gap:8px;flex-wrap:wrap;align-items:flex-end;">
                        <input type="hidden" name="action" value="add_matiere">
                        <div class="field"><label class="label">Nom</label><input class="input" name="matiere_nom" required></div>
                        <div class="field"><label class="label">Coefficient</label><input class="input input-xs" type="number" name="coefficient" value="1" min="1"></div>
                        <button class="btn btn-outline btn-sm" type="submit">+ Ajouter matière</button>
                    </form>
                    <p class="muted" style="margin-top:8px;"><?= count($matieres) ?> matière(s) configurée(s).</p>
                </div>

                <?php if (!empty($matieres)): ?>
                <div class="card no-print">
                    <h2>Saisie rapide d'une note</h2>
                    <form method="post" class="form">
                        <input type="hidden" name="action" value="add_note">
                        <div class="form-grid">
                            <div class="field"><label class="label">Élève</label>
                                <select class="input" name="eleve_id" required>
                                    <?php foreach ($eleves as $el): ?>
                                        <option value="<?= (int)$el['id'] ?>"><?= htmlspecialchars($el['nom'] . ' ' . $el['prenom']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="field"><label class="label">Matière</label>
                                <select class="input" name="matiere_id" required>
                                    <?php foreach ($matieres as $m): ?>
                                        <option value="<?= (int)$m['id'] ?>"><?= htmlspecialchars($m['nom']) ?> (coef <?= (int)$m['coefficient'] ?>)</option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="field"><label class="label">Note /20</label><input class="input" type="number" step="0.25" min="0" max="20" name="note" required></div>
                            <div class="field"><label class="label">Type</label>
                                <select class="input" name="type_eval"><option>Devoir</option><option>Interrogation</option><option>Examen</option></select>
                            </div>
                        </div>
                        <div class="form-actions"><button class="btn btn-primary btn-sm" type="submit">Enregistrer la note</button></div>
                    </form>
                </div>
                <?php endif; ?>

                <div class="card">
                    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px;">
                        <h2>Bulletins — <?= htmlspecialchars($classes[array_search($classeId, array_column($classes, 'id'))]['nom'] ?? '') ?></h2>
                        <button class="btn btn-dark btn-sm no-print" onclick="window.print()">Imprimer tous les bulletins (PDF)</button>
                    </div>

                    <div class="table-wrap">
                        <table class="table">
                            <thead>
                            <tr>
                                <th>Rang</th><th>Élève</th><th>Moyenne</th><th>Mention</th>
                            </tr>
                            </thead>
                            <tbody>
                            <?php if (empty($bulletins)): ?>
                                <tr><td colspan="4" class="empty">Aucun élève dans cette classe.</td></tr>
                            <?php endif; ?>
                            <?php foreach ($bulletins as $b): ?>
                                <tr>
                                    <td><strong><?= $b['rang'] ?: '—' ?></strong></td>
                                    <td><?= htmlspecialchars($b['eleve']['nom'] . ' ' . ($b['eleve']['prenom'] ?? '')) ?></td>
                                    <td><?= $b['moyenne_generale'] !== null ? number_format($b['moyenne_generale'], 2) . '/20' : '—' ?></td>
                                    <td><span class="badge badge-neutral"><?= htmlspecialchars($b['mention']) ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            <?php endif; ?>
        </main>
    </div>
</div>
</body>
</html>