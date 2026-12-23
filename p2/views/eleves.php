<?php
// p2/views/eleves.php
declare(strict_types=1);

require_once __DIR__ . '/../app/Auth2.php';
require_once __DIR__ . '/../app/Ecole.php';

$user = auth2_require();
if (!in_array($user['role'], ['ADM','CP'], true)) {
    header('Location: index.php?r=dashboard');
    exit;
}

$etabId = (int)$user['etablissement_id'];
$etab = auth2_etablissement($etabId);
$classes = ecole_classes($etabId);

$flash = $_SESSION['p2_flash'] ?? null;
unset($_SESSION['p2_flash']);

$nouveauxAcces = $_SESSION['p2_nouveaux_acces'] ?? null;
unset($_SESSION['p2_nouveaux_acces']);

$classeFiltre = isset($_GET['classe']) ? (int)$_GET['classe'] : null;
$eleves = ecole_eleves($etabId, $classeFiltre);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $res = ecole_inscrire_eleve($etabId, [
        'nom' => $_POST['nom'] ?? '',
        'prenom' => $_POST['prenom'] ?? '',
        'date_naissance' => $_POST['date_naissance'] ?? null,
        'sexe' => $_POST['sexe'] ?? null,
        'adresse' => $_POST['adresse'] ?? null,
        'contact_proche' => $_POST['contact_proche'] ?? null,
        'classe_id' => $_POST['classe_id'] ?? null,
    ]);
    $_SESSION['p2_nouveaux_acces'] = $res;
    $_SESSION['p2_flash'] = ['type' => 'success', 'msg' => 'Élève inscrit et accès Plateforme 1 générés.'];
    header('Location: index.php?r=eleves');
    exit;
}

$logo = $etab['logo_url'] ?? '';
$nomEcole = $etab['nom'] ?? 'École';
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Élèves & Inscriptions — <?= htmlspecialchars($nomEcole) ?></title>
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
            <a class="side-link active" href="index.php?r=eleves">Élèves & Inscriptions</a>
            <a class="side-link" href="index.php?r=ecolages">Écolages</a>
        </nav>
        <div class="sidebar-foot"><?= htmlspecialchars($user['identifiant']) ?> · <a href="index.php?r=logout" style="color:#fca5a5;">Déconnexion</a></div>
    </aside>

    <div class="main-wrap">
        <header class="topbar">
            <div class="topbar-title"><?= htmlspecialchars($nomEcole) ?> — Élèves</div>
            <div class="topbar-right"><span class="role-chip"><?= htmlspecialchars($user['role']) ?></span></div>
        </header>

        <main class="container">
            <?php if ($flash): ?>
                <div class="alert alert-<?= $flash['type'] === 'error' ? 'error' : 'success' ?>"><?= htmlspecialchars($flash['msg']) ?></div>
            <?php endif; ?>

            <?php if ($nouveauxAcces): ?>
                <div class="card no-print" style="border-color:#bbf7d0;background:#f0fdf4;">
                    <h2>Accès générés (Plateforme 1)</h2>
                    <p>Élève : <strong><?= htmlspecialchars($nouveauxAcces['identifiant_eleve']) ?></strong> — PIN : <strong><?= htmlspecialchars($nouveauxAcces['pin_eleve']) ?></strong></p>
                    <p>Parent : <strong><?= htmlspecialchars($nouveauxAcces['identifiant_parent']) ?></strong> — PIN : <strong><?= htmlspecialchars($nouveauxAcces['pin_parent']) ?></strong></p>
                    <p class="muted">Portail public : https://portail.madagascarnext.mg</p>
                    <button class="btn btn-dark btn-sm" onclick="window.print()">Imprimer la fiche d'accès</button>
                </div>
            <?php endif; ?>

            <div class="page-head">
                <h1>Inscriptions</h1>
            </div>

            <div class="card no-print">
                <h2>Nouvel Élève</h2>
                <form method="post" class="form">
                    <div class="form-grid">
                        <div class="field"><label class="label">Nom *</label><input class="input" name="nom" required></div>
                        <div class="field"><label class="label">Prénoms</label><input class="input" name="prenom"></div>
                        <div class="field"><label class="label">Date de naissance</label><input class="input" type="date" name="date_naissance"></div>
                        <div class="field"><label class="label">Sexe</label>
                            <select class="input" name="sexe"><option value="">—</option><option>M</option><option>F</option></select>
                        </div>
                        <div class="field"><label class="label">Adresse</label><input class="input" name="adresse"></div>
                        <div class="field"><label class="label">Contact proche</label><input class="input" name="contact_proche"></div>
                        <div class="field"><label class="label">Classe / Filière</label>
                            <select class="input" name="classe_id">
                                <option value="">—</option>
                                <?php foreach ($classes as $c): ?>
                                    <option value="<?= (int)$c['id'] ?>"><?= htmlspecialchars($c['nom']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="form-actions">
                        <button type="submit" class="btn btn-primary">Inscrire et générer les accès</button>
                    </div>
                </form>
            </div>

            <div class="card">
                <div class="card-head" style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px;">
                    <h2>Liste des élèves (<?= count($eleves) ?>)</h2>
                    <form method="get" class="no-print" style="display:flex;gap:6px;">
                        <input type="hidden" name="r" value="eleves">
                        <select class="input input-xs" name="classe" onchange="this.form.submit()">
                            <option value="">Toutes les classes</option>
                            <?php foreach ($classes as $c): ?>
                                <option value="<?= (int)$c['id'] ?>" <?= $classeFiltre === (int)$c['id'] ? 'selected' : '' ?>><?= htmlspecialchars($c['nom']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </form>
                </div>
                <div class="table-wrap">
                    <table class="table">
                        <thead>
                        <tr>
                            <th>Identifiant élève</th>
                            <th>Nom</th>
                            <th>Prénoms</th>
                            <th>Classe</th>
                            <th>Accès Parent</th>
                            <th>PIN</th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php if (empty($eleves)): ?>
                            <tr><td colspan="6" class="empty">Aucun élève inscrit.</td></tr>
                        <?php endif; ?>
                        <?php foreach ($eleves as $el): ?>
                            <tr>
                                <td><code><?= htmlspecialchars($el['identifiant_eleve'] ?? '—') ?></code></td>
                                <td><strong><?= htmlspecialchars($el['nom']) ?></strong></td>
                                <td><?= htmlspecialchars($el['prenom'] ?? '') ?></td>
                                <td><?= htmlspecialchars($el['classe_nom'] ?? '—') ?></td>
                                <td><code><?= htmlspecialchars($el['identifiant_parent'] ?? '—') ?></code></td>
                                <td><?= htmlspecialchars($el['pin_parent'] ?? '—') ?></td>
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