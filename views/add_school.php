<?php
// views/add_school.php
// Formulaire de création d'un nouvel établissement + compte Directeur

declare(strict_types=1);

require_once __DIR__ . '/../app/Auth.php';
require_once __DIR__ . '/../app/Etablissement.php';

$user = auth_require_super_admin();

$creationResult = $_SESSION['creation_result'] ?? null;
unset($_SESSION['creation_result']);

$erreur = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nom = trim($_POST['nom'] ?? '');
    $code = strtoupper(trim($_POST['code_court'] ?? ''));
    $ville = trim($_POST['ville'] ?? '');
    $quartier = trim($_POST['quartier'] ?? '');
    $telephone = trim($_POST['telephone'] ?? '');
    $emailContact = trim($_POST['email_contact'] ?? '');
    $adresseContact = trim($_POST['adresse_contact'] ?? '');
    $nomDirecteur = trim($_POST['nom_directeur'] ?? '');
    $dateExpiration = trim($_POST['date_expiration'] ?? '');
    $montantInitial = (int)($_POST['montant_initial'] ?? 0);
    $reference = trim($_POST['reference'] ?? '');

    // Upload du logo (par fichier)
    $logoUrl = null;
    if (!empty($_FILES['logo_file']['tmp_name'])) {
        $logoUrl = etab_upload_image($_FILES['logo_file'], 'logos');
    }

    if ($nom === '' || $dateExpiration === '' || $nomDirecteur === '') {
        $erreur = 'Veuillez remplir les champs obligatoires (nom, directeur, date d\'expiration).';
    } elseif ($code !== '' && !preg_match('/^[A-Z]{3}$/', $code)) {
        $erreur = 'Le code court doit contenir exactement 3 lettres majuscules (ex: ISM).';
    } else {
        try {
            $res = etab_create([
                'nom' => $nom,
                'code_court' => $code,
                'ville' => $ville,
                'quartier' => $quartier,
                'telephone' => $telephone,
                'email_contact' => $emailContact !== '' ? $emailContact : null,
                'adresse_contact' => $adresseContact !== '' ? $adresseContact : null,
                'logo_url' => $logoUrl,
                'nom_directeur' => $nomDirecteur,
                'date_expiration' => $dateExpiration,
                'montant_initial' => $montantInitial,
                'reference' => $reference !== '' ? $reference : null,
            ]);
            $_SESSION['creation_result'] = $res;
            header('Location: /?r=add_school');
            exit;
        } catch (Throwable $ex) {
            $erreur = 'Erreur lors de la création : ' . $ex->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ajouter un établissement — Master</title>
    <link rel="stylesheet" href="/style.css">
</head>
<body class="app-body">
<header class="topbar">
    <div class="topbar-left">
        <div class="brand-mark">M</div>
        <span class="brand-name">Master MadagascarNext</span>
    </div>
    <nav class="topbar-nav">
        <a class="nav-link" href="/?r=dashboard">Tableau de bord</a>
        <a class="nav-link active" href="/?r=add_school">Ajouter une école</a>
        <a class="nav-link" href="/?r=settings">Finances & Sécurité</a>
    </nav>
    <div class="topbar-right">
        <span class="user-chip"><?= htmlspecialchars($user['identifiant']) ?></span>
        <a class="btn btn-ghost btn-sm" href="/?r=logout">Déconnexion</a>
    </div>
</header>

<main class="container">
    <div class="page-head">
        <h1>Ajouter un Nouvel Établissement</h1>
        <a class="btn btn-ghost" href="/?r=dashboard">← Retour au tableau de bord</a>
    </div>

    <?php if ($erreur): ?>
        <div class="alert alert-error"><?= htmlspecialchars($erreur) ?></div>
    <?php endif; ?>

    <?php if ($creationResult): ?>
        <div class="card card-success">
            <h2>École créée et activée</h2>
            <p class="muted">Remettez cette fiche récapitulative au directeur.</p>
            <div class="recap-grid">
                <div><span class="recap-label">Code école</span><strong><?= htmlspecialchars($creationResult['code_court']) ?></strong></div>
                <div><span class="recap-label">Identifiant Directeur</span><strong><?= htmlspecialchars($creationResult['admin_identifiant']) ?></strong></div>
                <div><span class="recap-label">Mot de passe initial</span><strong><?= htmlspecialchars($creationResult['admin_password']) ?></strong></div>
            </div>
            <p class="auth-note">Le directeur doit se connecter sur la Plateforme 2 (Espace Administration École) et changer son mot de passe immédiatement.</p>
        </div>
    <?php endif; ?>

    <form method="post" class="card form-card" enctype="multipart/form-data">
        <h2>Identité de l'école</h2>
        <div class="form-grid">
            <div class="field">
                <label class="label">Nom officiel *</label>
                <input class="input" type="text" name="nom" required placeholder="Ex: Institut Pilote Tana">
            </div>
            <div class="field">
                <label class="label">Code unique (3 lettres majuscules)</label>
                <input class="input" type="text" name="code_court" maxlength="3" pattern="[A-Za-z]{3}" placeholder="Ex: ISM" style="text-transform:uppercase;">
            </div>
            <div class="field">
                <label class="label">Ville</label>
                <input class="input" type="text" name="ville" placeholder="Antananarivo">
            </div>
            <div class="field">
                <label class="label">Quartier</label>
                <input class="input" type="text" name="quartier" placeholder="Analakely">
            </div>
            <div class="field">
                <label class="label">Téléphone</label>
                <input class="input" type="text" name="telephone" placeholder="034 00 000 00">
            </div>
            <div class="field">
                <label class="label">Email de contact</label>
                <input class="input" type="email" name="email_contact" placeholder="contact@ecole.mg">
            </div>
            <div class="field">
                <label class="label">Adresse de contact (texte libre)</label>
                <input class="input" type="text" name="adresse_contact" placeholder="Lot II B 12, Analakely">
            </div>
            <div class="field">
                <label class="label">Logo de l'école (PNG / JPG)</label>
                <input class="input" type="file" name="logo_file" accept="image/png,image/jpeg,image/webp">
            </div>
        </div>

        <h2>Compte Directeur (Plateforme 2)</h2>
        <div class="form-grid">
            <div class="field">
                <label class="label">Nom du directeur *</label>
                <input class="input" type="text" name="nom_directeur" required placeholder="Ex: Rakoto Jean">
            </div>
            <div class="field">
                <label class="label">Identifiant généré</label>
                <input class="input" type="text" value="[CODE]-ADM-01 (automatique)" disabled>
            </div>
        </div>

        <h2>Abonnement initial</h2>
        <div class="form-grid">
            <div class="field">
                <label class="label">Montant encaissé (Installation + 1er mois en Ar)</label>
                <input class="input" type="number" name="montant_initial" min="0" step="1000" placeholder="150000">
            </div>
            <div class="field">
                <label class="label">Date de fin de validité *</label>
                <input class="input" type="date" name="date_expiration" required value="<?= date('Y-m-d', strtotime('+30 days')) ?>">
            </div>
            <div class="field">
                <label class="label">Référence paiement (optionnel)</label>
                <input class="input" type="text" name="reference" placeholder="MVola / Espèces / Virement">
            </div>
        </div>

        <div class="form-actions">
            <button type="submit" class="btn btn-primary">Enregistrer et Activer l'École</button>
        </div>
    </form>
</main>
</body>
</html>