<?php
// p2/views/import_eleves.php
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

$flash = $_SESSION['p2_flash'] ?? null;
unset($_SESSION['p2_flash']);

$importResult = null;
$errors = [];

// Téléchargement du modèle CSV
if (isset($_GET['modele']) && $_GET['modele'] === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="modele_import_eleves.csv"');
    echo "\xEF\xBB\xBF" . ecole_modele_csv();
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!empty($_FILES['csv_file']['tmp_name']) && is_uploaded_file($_FILES['csv_file']['tmp_name'])) {
        $content = file_get_contents($_FILES['csv_file']['tmp_name']);
        $res = ecole_import_csv_eleves($etabId, $content);
        $importResult = $res['imported'];
        $errors = $res['errors'];
        $_SESSION['p2_flash'] = ['type' => 'success', 'msg' => "$importResult élève(s) importé(s) avec succès."];
    } else {
        $_SESSION['p2_flash'] = ['type' => 'error', 'msg' => 'Aucun fichier reçu.'];
    }
    if (!empty($errors)) {
        $_SESSION['p2_import_errors'] = $errors;
    }
    header('Location: index.php?r=import_eleves');
    exit;
}

$savedErrors = $_SESSION['p2_import_errors'] ?? [];
unset($_SESSION['p2_import_errors']);

$logo = $etab['logo_url'] ?? '';
$nomEcole = $etab['nom'] ?? 'École';
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Import Excel / CSV — <?= htmlspecialchars($nomEcole) ?></title>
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
            <a class="side-link" href="index.php?r=eleves">Élèves & Inscriptions</a>
            <a class="side-link active" href="index.php?r=import_eleves">Import Excel / CSV</a>
            <a class="side-link" href="index.php?r=ecolages">Écolages</a>
        </nav>
        <div class="sidebar-foot">
            Connecté : <?= htmlspecialchars($user['identifiant']) ?><br>
            <a href="index.php?r=logout" style="color:#fca5a5;text-decoration:none;">Déconnexion</a>
        </div>
    </aside>

    <div class="main-wrap">
        <header class="topbar">
            <div class="topbar-title"><?= htmlspecialchars($nomEcole) ?> — Import en masse</div>
            <div class="topbar-right"><span class="role-chip"><?= htmlspecialchars($user['role']) ?></span></div>
        </header>

        <main class="container">
            <?php if ($flash): ?>
                <div class="alert alert-<?= $flash['type'] === 'error' ? 'error' : 'success' ?>"><?= htmlspecialchars($flash['msg']) ?></div>
            <?php endif; ?>

            <?php if (!empty($savedErrors)): ?>
                <div class="alert alert-error">
                    <strong>Erreurs rencontrées :</strong>
                    <ul style="margin-top:6px;padding-left:18px;">
                        <?php foreach ($savedErrors as $err): ?><li><?= htmlspecialchars($err) ?></li><?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <div class="card">
                <h2>Importer une liste d'élèves (CSV)</h2>
                <p class="muted">Téléchargez le modèle, remplissez-le (une ligne par élève), puis importez-le. Le système crée automatiquement les identifiants et les codes PIN.</p>

                <div style="margin:12px 0;">
                    <a class="btn btn-outline btn-sm" href="index.php?r=import_eleves&modele=csv">Télécharger le modèle CSV</a>
                </div>

                <form method="post" enctype="multipart/form-data" class="form">
                    <div class="field">
                        <label class="label">Fichier CSV *</label>
                        <input class="input" type="file" name="csv_file" accept=".csv,text/csv" required>
                    </div>
                    <div class="form-actions">
                        <button type="submit" class="btn btn-primary">Importer les élèves</button>
                    </div>
                </form>

                <div class="muted" style="margin-top:16px;font-size:12px;">
                    <strong>Colonnes attendues :</strong><br>
                    <code>nom</code>, <code>prenom</code>, <code>date_naissance</code> (AAAA-MM-JJ), <code>sexe</code> (M/F), <code>classe</code> (nom exact d'une classe existante), <code>adresse</code>, <code>contact_proche</code>
                </div>
            </div>

            <div class="card">
                <h2>Exemple de fichier</h2>
                <pre style="background:#111;color:#f8fafc;padding:14px;border-radius:8px;font-size:12px;overflow-x:auto;">nom,prenom,date_naissance,sexe,classe,adresse,contact_proche
Rakoto,Jean,2012-05-14,M,6ème A,Analakely,0340000001
Rasoa,Marie,2012-08-22,F,6ème A,Ambohipo,0340000002</pre>
                <p class="muted" style="margin-top:10px;">Les classes doivent déjà exister dans <a href="index.php?r=parametres">Paramètres & Personnel</a>.</p>
            </div>
        </main>
    </div>
</div>
</body>
</html>