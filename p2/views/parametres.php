<?php
// p2/views/parametres.php
declare(strict_types=1);

require_once __DIR__ . '/../app/Auth2.php';
require_once __DIR__ . '/../app/Ecole.php';
require_once __DIR__ . '/../../app/Support.php';
require_once __DIR__ . '/../../app/Etablissement.php';

$user = auth2_require();
if ($user['role'] !== 'ADM') {
    header('Location: index.php?r=dashboard');
    exit;
}

$etabId = (int)$user['etablissement_id'];
$etab = auth2_etablissement($etabId);
$supportActive = function_exists('support_is_active') && support_is_active();

$flash = $_SESSION['p2_flash'] ?? null;
unset($_SESSION['p2_flash']);
$newAccount = $_SESSION['p2_new_account'] ?? null;
unset($_SESSION['p2_new_account']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'add_classe') {
        ecole_creer_classe($etabId, $_POST['nom'] ?? '', (int)($_POST['frais_mensuel'] ?? 0));
        $_SESSION['p2_flash'] = ['type' => 'success', 'msg' => 'Classe créée.'];
        header('Location: index.php?r=parametres');
        exit;
    }

    if ($action === 'add_personnel') {
        $res = ecole_creer_compte_personnel($etabId, $_POST['role'] ?? 'CP', $_POST['nom'] ?? '');
        $_SESSION['p2_new_account'] = $res;
        $_SESSION['p2_flash'] = ['type' => 'success', 'msg' => 'Compte créé : ' . $res['identifiant']];
        header('Location: index.php?r=parametres');
        exit;
    }

    if ($action === 'upload_cachet') {
        $url = etab_upload_image($_FILES['cachet_file'] ?? [], 'cachets');
        if ($url) {
            etab_update_infos($etabId, ['cachet_url' => $url]);
            $_SESSION['p2_flash'] = ['type' => 'success', 'msg' => 'Cachet numérique enregistré.'];
        } else {
            $_SESSION['p2_flash'] = ['type' => 'error', 'msg' => 'Format d\'image invalide (PNG/JPG/WEBP attendu).'];
        }
        header('Location: index.php?r=parametres');
        exit;
    }

    if ($action === 'upload_logo') {
        $url = etab_upload_image($_FILES['logo_file'] ?? [], 'logos');
        if ($url) {
            etab_update_infos($etabId, ['logo_url' => $url]);
            $_SESSION['p2_flash'] = ['type' => 'success', 'msg' => 'Logo de l\'école mis à jour.'];
        } else {
            $_SESSION['p2_flash'] = ['type' => 'error', 'msg' => 'Format d\'image invalide.'];
        }
        header('Location: index.php?r=parametres');
        exit;
    }
}

$classes = ecole_classes($etabId);
$personnel = ecole_personnel($etabId);
$logo = $etab['logo_url'] ?? '';
$cachet = $etab['cachet_url'] ?? '';
$nomEcole = $etab['nom'] ?? 'École';
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Paramètres — <?= htmlspecialchars($nomEcole) ?></title>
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
            <a class="side-link active" href="index.php?r=parametres">Paramètres & Personnel</a>
        </nav>
        <div class="sidebar-foot"><?= htmlspecialchars($user['identifiant']) ?> · <a href="index.php?r=logout" style="color:#fca5a5;">Déconnexion</a></div>
    </aside>

    <div class="main-wrap">
        <header class="topbar">
            <div class="topbar-title"><?= htmlspecialchars($nomEcole) ?> — Paramètres</div>
            <div class="topbar-right"><span class="role-chip">ADM</span></div>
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

            <?php if ($newAccount): ?>
                <div class="alert alert-info">
                    Compte généré : <strong><?= htmlspecialchars($newAccount['identifiant']) ?></strong> · Mot de passe : <strong><?= htmlspecialchars($newAccount['password']) ?></strong>
                </div>
            <?php endif; ?>

            <div class="two-col">
                <div class="card">
                    <h2>Logo de l'école</h2>
                    <?php if ($logo): ?><img src="<?= htmlspecialchars($logo) ?>" style="max-width:120px;max-height:80px;margin-bottom:10px;"><?php endif; ?>
                    <form method="post" enctype="multipart/form-data" class="form">
                        <input type="hidden" name="action" value="upload_logo">
                        <div class="field">
                            <label class="label">Changer le logo (PNG / JPG)</label>
                            <input class="input" type="file" name="logo_file" accept="image/png,image/jpeg,image/webp" required>
                        </div>
                        <div class="form-actions"><button class="btn btn-primary btn-sm" type="submit">Enregistrer le logo</button></div>
                    </form>
                </div>

                <div class="card">
                    <h2>Cachet numérique (bulletins & reçus)</h2>
                    <?php if ($cachet): ?><img src="<?= htmlspecialchars($cachet) ?>" style="max-width:120px;max-height:80px;margin-bottom:10px;"><?php endif; ?>
                    <form method="post" enctype="multipart/form-data" class="form">
                        <input type="hidden" name="action" value="upload_cachet">
                        <div class="field">
                            <label class="label">Changer le cachet (PNG / JPG)</label>
                            <input class="input" type="file" name="cachet_file" accept="image/png,image/jpeg,image/webp" required>
                        </div>
                        <div class="form-actions"><button class="btn btn-primary btn-sm" type="submit">Enregistrer le cachet</button></div>
                    </form>
                </div>
            </div>

            <div class="card">
                <h2>Configuration Académique — Classes</h2>
                <form method="post" class="form" style="display:flex;gap:8px;flex-wrap:wrap;align-items:flex-end;">
                    <input type="hidden" name="action" value="add_classe">
                    <div class="field"><label class="label">Nom de la classe</label><input class="input" name="nom" placeholder="6ème A" required></div>
                    <div class="field"><label class="label">Écolage mensuel (Ar)</label><input class="input" type="number" name="frais_mensuel" step="1000" required></div>
                    <button class="btn btn-primary btn-sm" type="submit">+ Créer la classe</button>
                </form>
                <div class="table-wrap" style="margin-top:12px;">
                    <table class="table">
                        <thead><tr><th>Classe</th><th>Écolage mensuel (Ar)</th></tr></thead>
                        <tbody>
                        <?php if (empty($classes)): ?>
                            <tr><td colspan="2" class="empty">Aucune classe.</td></tr>
                        <?php endif; ?>
                        <?php foreach ($classes as $c): ?>
                            <tr><td><?= htmlspecialchars($c['nom']) ?></td><td><?= number_format((int)$c['frais_mensuel'], 0, ',', ' ') ?> Ar</td></tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="card">
                <h2>Gestion du Personnel</h2>
                <form method="post" class="form" style="display:flex;gap:8px;flex-wrap:wrap;align-items:flex-end;">
                    <input type="hidden" name="action" value="add_personnel">
                    <div class="field"><label class="label">Rôle</label>
                        <select class="input" name="role">
                            <option value="CP">Caisse & Inscriptions (CP)</option>
                            <option value="SP">Surveillance & Pointage (SP)</option>
                            <option value="SC">Scolarité & Examens (SC)</option>
                            <option value="PRF">Enseignant (PRF)</option>
                        </select>
                    </div>
                    <div class="field"><label class="label">Nom complet</label><input class="input" name="nom" required></div>
                    <button class="btn btn-dark btn-sm" type="submit">Créer le compte</button>
                </form>

                <div class="table-wrap" style="margin-top:12px;">
                    <table class="table">
                        <thead><tr><th>Identifiant</th><th>Nom</th><th>Rôle</th></tr></thead>
                        <tbody>
                        <?php foreach ($personnel as $p): ?>
                            <tr>
                                <td><code><?= htmlspecialchars($p['identifiant']) ?></code></td>
                                <td><?= mask_text($p['nom'], $supportActive) ?></td>
                                <td><span class="badge badge-neutral"><?= htmlspecialchars($p['role']) ?></span></td>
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