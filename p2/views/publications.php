<?php
// p2/views/publications.php
declare(strict_types=1);

require_once __DIR__ . '/../app/Auth2.php';
require_once __DIR__ . '/../app/Ecole.php';

$user = auth2_require();
if (!in_array($user['role'], ['ADM','SP','SC'], true)) {
    header('Location: index.php?r=dashboard');
    exit;
}

$etabId = (int)$user['etablissement_id'];
$etab = auth2_etablissement($etabId);
$classes = ecole_classes($etabId);

$flash = $_SESSION['p2_flash'] ?? null;
unset($_SESSION['p2_flash']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $titre = trim($_POST['titre'] ?? '');
    $contenu = trim($_POST['contenu'] ?? '');
    $destinataires = $_POST['destinataires'] ?? 'TOUS';
    $classesIds = $_POST['classes_ids'] ?? [];
    $cibleParentOnly = isset($_POST['cible_parent_only']) ? 1 : 0;
    $pieceJointe = trim($_POST['piece_jointe_url'] ?? '');

    if ($titre === '' || $contenu === '') {
        $_SESSION['p2_flash'] = ['type' => 'error', 'msg' => 'Le titre et le contenu sont obligatoires.'];
    } else {
        ecole_publier_information($etabId, (int)$user['id'], [
            'titre' => $titre,
            'contenu' => $contenu,
            'destinataires' => $destinataires,
            'classes_ids' => !empty($classesIds) ? implode(',', $classesIds) : null,
            'cible_parent_only' => $cibleParentOnly,
            'piece_jointe_url' => $pieceJointe !== '' ? $pieceJointe : null,
        ]);
        $_SESSION['p2_flash'] = ['type' => 'success', 'msg' => 'Information publiée avec succès.'];
    }
    header('Location: index.php?r=publications');
    exit;
}

$publications = ecole_lister_publications($etabId);

$logo = $etab['logo_url'] ?? '';
$nomEcole = $etab['nom'] ?? 'École';
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Publications — <?= htmlspecialchars($nomEcole) ?></title>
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
            <a class="side-link active" href="index.php?r=publications">Publications d'infos</a>
        </nav>
        <div class="sidebar-foot">
            Connecté : <?= htmlspecialchars($user['identifiant']) ?><br>
            <a href="index.php?r=logout" style="color:#fca5a5;text-decoration:none;">Déconnexion</a>
        </div>
    </aside>

    <div class="main-wrap">
        <header class="topbar">
            <div class="topbar-title"><?= htmlspecialchars($nomEcole) ?> — Publications</div>
            <div class="topbar-right"><span class="role-chip"><?= htmlspecialchars($user['role']) ?></span></div>
        </header>

        <main class="container">
            <?php if ($flash): ?>
                <div class="alert alert-<?= $flash['type'] === 'error' ? 'error' : 'success' ?>"><?= htmlspecialchars($flash['msg']) ?></div>
            <?php endif; ?>

            <div class="card">
                <h2>Publier une information</h2>
                <form method="post" class="form">
                    <div class="form-grid">
                        <div class="field">
                            <label class="label">Titre *</label>
                            <input class="input" name="titre" required placeholder="Ex: Réunion des parents">
                        </div>
                        <div class="field">
                            <label class="label">Destinataires</label>
                            <select class="input" name="destinataires">
                                <option value="TOUS">Tout le monde</option>
                                <option value="ELEVES">Élèves uniquement</option>
                                <option value="PARENTS">Parents uniquement</option>
                                <option value="PROFS">Enseignants uniquement</option>
                                <option value="ELEVES,PARENTS">Élèves + Parents seulement</option>
                            </select>
                        </div>
                    </div>

                    <div class="field">
                        <label class="label">Classes concernées (laisser vide = toutes)</label>
                        <select class="input" name="classes_ids[]" multiple style="min-height:80px;">
                            <?php foreach ($classes as $c): ?>
                                <option value="<?= (int)$c['id'] ?>"><?= htmlspecialchars($c['nom']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <span class="muted">Ctrl + clic pour sélectionner plusieurs classes.</span>
                    </div>

                    <div class="field">
                        <label class="label">Contenu *</label>
                        <textarea class="textarea" name="contenu" rows="5" required placeholder="Votre message..."></textarea>
                    </div>

                    <div class="form-grid">
                        <div class="field">
                            <label class="label">Lien vers une pièce jointe (optionnel)</label>
                            <input class="input" type="url" name="piece_jointe_url" placeholder="https://...">
                        </div>
                        <div class="field" style="justify-content:center;">
                            <label class="checkbox-label" style="margin-top:24px;">
                                <input type="checkbox" name="cible_parent_only">
                                Réservé aux parents (invisible pour les élèves)
                            </label>
                        </div>
                    </div>

                    <div class="form-actions">
                        <button type="submit" class="btn btn-primary">Publier l'information</button>
                    </div>
                </form>
            </div>

            <div class="card">
                <h2>Historique des publications (<?= count($publications) ?>)</h2>
                <div class="table-wrap">
                    <table class="table">
                        <thead>
                        <tr>
                            <th>Date</th>
                            <th>Titre</th>
                            <th>Destinataires</th>
                            <th>Classes</th>
                            <th>Parents only</th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php if (empty($publications)): ?>
                            <tr><td colspan="5" class="empty">Aucune publication.</td></tr>
                        <?php endif; ?>
                        <?php foreach ($publications as $p): ?>
                            <tr>
                                <td><?= htmlspecialchars($p['publie_le']) ?></td>
                                <td><strong><?= htmlspecialchars($p['titre']) ?></strong><br><span class="muted"><?= nl2br(htmlspecialchars(mb_strimwidth($p['contenu'], 0, 100, '...'))) ?></span></td>
                                <td><span class="badge badge-neutral"><?= htmlspecialchars($p['destinataires']) ?></span></td>
                                <td><?= htmlspecialchars($p['classes_ids'] ?? 'Toutes') ?></td>
                                <td><?= (int)$p['cible_parent_only'] === 1 ? 'Oui' : 'Non' ?></td>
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