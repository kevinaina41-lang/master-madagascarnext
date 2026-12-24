<?php
// p2/views/surveillance.php
declare(strict_types=1);

require_once __DIR__ . '/../app/Auth2.php';
require_once __DIR__ . '/../app/Ecole.php';
require_once __DIR__ . '/../../app/Support.php';
require_once __DIR__ . '/../../app/Etablissement.php';

$user = auth2_require();
if (!in_array($user['role'], ['ADM','SP'], true)) {
    header('Location: index.php?r=dashboard');
    exit;
}

$etabId = (int)$user['etablissement_id'];
$etab = auth2_etablissement($etabId);
$classes = ecole_classes($etabId);
$eleves = ecole_eleves($etabId);
$supportActive = function_exists('support_is_active') && support_is_active();

$flash = $_SESSION['p2_flash'] ?? null;
unset($_SESSION['p2_flash']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'pointer_prof') {
        ecole_pointer_prof($etabId, (int)$user['id'], $_POST['prof_identifiant'] ?? '', $_POST['cours_assure'] ?? '', $_POST['statut'] ?? 'PRESENT');
        $_SESSION['p2_flash'] = ['type' => 'success', 'msg' => 'Pointage enregistré.'];
        header('Location: index.php?r=surveillance');
        exit;
    }

    if ($action === 'absence') {
        ecole_enregistrer_absence($etabId, (int)$user['id'], (int)($_POST['eleve_id'] ?? 0), $_POST['type'] ?? 'ABSENCE', $_POST['motif'] ?? null);
        $_SESSION['p2_flash'] = ['type' => 'success', 'msg' => 'Absence/retard enregistré.'];
        header('Location: index.php?r=surveillance');
        exit;
    }

    if ($action === 'creneau') {
        ecole_ajouter_creneau($etabId, (int)($_POST['classe_id'] ?? 0), $_POST['jour'] ?? '', $_POST['creneau'] ?? '', $_POST['matiere'] ?? '', $_POST['professeur'] ?? '', $_POST['salle'] ?? '');
        $_SESSION['p2_flash'] = ['type' => 'success', 'msg' => 'Créneau ajouté.'];
        header('Location: index.php?r=surveillance');
        exit;
    }

    if ($action === 'annuler_cours') {
        ecole_annuler_cours($etabId, $_POST['prof_identifiant'] ?? '', (int)($_POST['edt_id'] ?? 0), $_POST['motif'] ?? '');
        $_SESSION['p2_flash'] = ['type' => 'success', 'msg' => 'Cours annulé et signalé.'];
        header('Location: index.php?r=surveillance');
        exit;
    }
}

$pointages = ecole_pointages_aujourdhui($etabId);
$absences = ecole_absences_aujourdhui($etabId);
$edt = $classes ? ecole_emploi_classe($etabId, (int)$classes[0]['id']) : [];

$logo = $etab['logo_url'] ?? '';
$nomEcole = $etab['nom'] ?? 'École';
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Surveillance & Pointage — <?= htmlspecialchars($nomEcole) ?></title>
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
            <a class="side-link active" href="index.php?r=surveillance">Surveillance & Pointage</a>
            <a class="side-link" href="index.php?r=justifications">Justifications d'absence</a>
        </nav>
        <div class="sidebar-foot"><?= htmlspecialchars($user['identifiant']) ?> · <a href="index.php?r=logout" style="color:#fca5a5;">Déconnexion</a></div>
    </aside>

    <div class="main-wrap">
        <header class="topbar">
            <div class="topbar-title"><?= htmlspecialchars($nomEcole) ?> — Surveillance & Pointage</div>
            <div class="topbar-right"><span class="role-chip"><?= htmlspecialchars($user['role']) ?></span></div>
        </header>

        <main class="container">
            <?php if ($supportActive): ?>
                <div class="alert alert-banner" style="background:#1d4ed8;color:#fff;border-color:#1d4ed8;">
                    <strong>MODE SUPPORT</strong> — Les noms sont masqués.
                </div>
            <?php endif; ?>

            <?php if ($flash): ?>
                <div class="alert alert-<?= $flash['type'] === 'error' ? 'error' : 'success' ?>"><?= htmlspecialchars($flash['msg']) ?></div>
            <?php endif; ?>

            <div class="card">
                <h2>Pointage d'un enseignant</h2>
                <form method="post" class="form">
                    <input type="hidden" name="action" value="pointer_prof">
                    <div class="form-grid">
                        <div class="field"><label class="label">Identifiant prof</label><input class="input" name="prof_identifiant" placeholder="IPT-PRF-01" required></div>
                        <div class="field"><label class="label">Cours assuré</label><input class="input" name="cours_assure"></div>
                        <div class="field"><label class="label">Statut</label>
                            <select class="input" name="statut"><option>PRESENT</option><option>RETARD</option><option>ABSENT</option></select>
                        </div>
                    </div>
                    <div class="form-actions"><button class="btn btn-primary btn-sm" type="submit">Pointer</button></div>
                </form>
                <p class="muted" style="margin-top:10px;">Pointages aujourd'hui : <?= count($pointages) ?></p>
            </div>

            <div class="card">
                <h2>Absence / Retard Élève</h2>
                <form method="post" class="form">
                    <input type="hidden" name="action" value="absence">
                    <div class="form-grid">
                        <div class="field"><label class="label">Élève</label>
                            <select class="input" name="eleve_id" required>
                                <?php foreach ($eleves as $el): ?>
                                    <option value="<?= (int)$el['id'] ?>"><?= htmlspecialchars($el['nom'] . ' ' . $el['prenom']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="field"><label class="label">Type</label>
                            <select class="input" name="type"><option>ABSENCE</option><option>RETARD</option></select>
                        </div>
                        <div class="field"><label class="label">Motif</label><input class="input" name="motif"></div>
                    </div>
                    <div class="form-actions"><button class="btn btn-dark btn-sm" type="submit">Enregistrer</button></div>
                </form>
                <p class="muted" style="margin-top:10px;">Absences/retards aujourd'hui : <?= count($absences) ?></p>
            </div>

            <div class="card">
                <h2>Emploi du temps (ajout rapide)</h2>
                <form method="post" class="form">
                    <input type="hidden" name="action" value="creneau">
                    <div class="form-grid">
                        <div class="field"><label class="label">Classe</label>
                            <select class="input" name="classe_id" required>
                                <?php foreach ($classes as $c): ?><option value="<?= (int)$c['id'] ?>"><?= htmlspecialchars($c['nom']) ?></option><?php endforeach; ?>
                            </select>
                        </div>
                        <div class="field"><label class="label">Jour</label><input class="input" name="jour" placeholder="Lundi" required></div>
                        <div class="field"><label class="label">Créneau</label><input class="input" name="creneau" placeholder="08:00-10:00" required></div>
                        <div class="field"><label class="label">Matière</label><input class="input" name="matiere" required></div>
                        <div class="field"><label class="label">Professeur</label><input class="input" name="professeur"></div>
                        <div class="field"><label class="label">Salle</label><input class="input" name="salle"></div>
                    </div>
                    <div class="form-actions"><button class="btn btn-outline btn-sm" type="submit">Ajouter au créneau</button></div>
                </form>
            </div>

            <div class="card">
                <h2>Annulation de cours</h2>
                <form method="post" class="form">
                    <input type="hidden" name="action" value="annuler_cours">
                    <div class="form-grid">
                        <div class="field"><label class="label">Identifiant prof</label><input class="input" name="prof_identifiant" required></div>
                        <div class="field"><label class="label">Créneau ID (optionnel)</label><input class="input" type="number" name="edt_id"></div>
                        <div class="field"><label class="label">Motif *</label><input class="input" name="motif" required placeholder="Ex: Maladie"></div>
                    </div>
                    <div class="form-actions"><button class="btn btn-warning btn-sm" type="submit">Annuler le cours</button></div>
                </form>
            </div>
        </main>
    </div>
</div>
</body>
</html>