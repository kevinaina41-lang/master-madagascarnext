<?php
// p2/views/ecolages.php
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
$eleves = ecole_eleves($etabId);

$flash = $_SESSION['p2_flash'] ?? null;
unset($_SESSION['p2_flash']);

$dernierRecu = $_SESSION['p2_dernier_recu'] ?? null;
unset($_SESSION['p2_dernier_recu']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $res = ecole_encaisser($etabId, (int)$user['id'], [
        'eleve_id' => $_POST['eleve_id'] ?? 0,
        'mois' => $_POST['mois'] ?? '',
        'montant' => $_POST['montant'] ?? 0,
        'mode_paiement' => $_POST['mode_paiement'] ?? 'Espèces',
    ]);
    $el = ecole_eleve($etabId, (int)$_POST['eleve_id']);
    $_SESSION['p2_dernier_recu'] = [
        'numero' => $res['numero_recu'],
        'eleve' => $el['nom'] . ' ' . ($el['prenom'] ?? ''),
        'classe' => $el['classe_nom'] ?? '',
        'mois' => $_POST['mois'],
        'montant' => (int)$_POST['montant'],
        'mode' => $_POST['mode_paiement'],
        'date' => date('d/m/Y H:i'),
    ];
    $_SESSION['p2_flash'] = ['type' => 'success', 'msg' => 'Paiement enregistré. Reçu ' . $res['numero_recu']];
    header('Location: index.php?r=ecolages');
    exit;
}

$logo = $etab['logo_url'] ?? '';
$nomEcole = $etab['nom'] ?? 'École';
$moisListe = ecole_mois_scolaires();
$annee = ecole_annee_scolaire();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Écolages — <?= htmlspecialchars($nomEcole) ?></title>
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
            <a class="side-link" href="index.php?r=eleves">Élèves & Inscriptions</a>
            <a class="side-link active" href="index.php?r=ecolages">Écolages</a>
        </nav>
        <div class="sidebar-foot"><?= htmlspecialchars($user['identifiant']) ?> · <a href="index.php?r=logout" style="color:#fca5a5;">Déconnexion</a></div>
    </aside>

    <div class="main-wrap">
        <header class="topbar no-print">
            <div class="topbar-title"><?= htmlspecialchars($nomEcole) ?> — Écolages (<?= htmlspecialchars($annee) ?>)</div>
            <div class="topbar-right"><span class="role-chip"><?= htmlspecialchars($user['role']) ?></span></div>
        </header>

        <main class="container">
            <?php if ($flash): ?>
                <div class="alert alert-success no-print"><?= htmlspecialchars($flash['msg']) ?></div>
            <?php endif; ?>

            <?php if ($dernierRecu): ?>
                <div class="card" style="border:1px solid #111;">
                    <div style="display:flex;align-items:center;gap:12px;margin-bottom:12px;">
                        <?php if ($logo): ?><img src="<?= htmlspecialchars($logo) ?>" style="width:48px;height:48px;object-fit:cover;border-radius:8px;"><?php endif; ?>
                        <div>
                            <strong><?= htmlspecialchars($nomEcole) ?></strong><br>
                            <span class="muted">Reçu officiel n° <?= htmlspecialchars($dernierRecu['numero']) ?></span>
                        </div>
                    </div>
                    <p><strong>Élève :</strong> <?= htmlspecialchars($dernierRecu['eleve']) ?> (<?= htmlspecialchars($dernierRecu['classe']) ?>)</p>
                    <p><strong>Mois réglé :</strong> <?= htmlspecialchars($dernierRecu['mois']) ?> — <strong>Montant :</strong> <?= number_format($dernierRecu['montant'], 0, ',', ' ') ?> Ar</p>
                    <p><strong>Mode :</strong> <?= htmlspecialchars($dernierRecu['mode']) ?> — <strong>Date :</strong> <?= htmlspecialchars($dernierRecu['date']) ?></p>
                    <button class="btn btn-dark btn-sm no-print" onclick="window.print()">Imprimer le reçu (PDF)</button>
                </div>
            <?php endif; ?>

            <div class="card no-print">
                <h2>Enregistrer un Paiement</h2>
                <form method="post" class="form">
                    <div class="form-grid">
                        <div class="field"><label class="label">Élève</label>
                            <select class="input" name="eleve_id" required>
                                <option value="">— Choisir —</option>
                                <?php foreach ($eleves as $el): ?>
                                    <option value="<?= (int)$el['id'] ?>"><?= htmlspecialchars($el['nom'] . ' ' . $el['prenom'] . ' (' . ($el['classe_nom'] ?? 'Sans classe') . ')') ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="field"><label class="label">Mois</label>
                            <select class="input" name="mois" required>
                                <?php foreach ($moisListe as $m): ?><option><?= htmlspecialchars($m) ?></option><?php endforeach; ?>
                            </select>
                        </div>
                        <div class="field"><label class="label">Montant (Ar)</label><input class="input" type="number" name="montant" required min="0" step="1000"></div>
                        <div class="field"><label class="label">Mode de règlement</label>
                            <select class="input" name="mode_paiement">
                                <option>Espèces</option><option>MVola</option><option>Orange Money</option><option>Chèque</option>
                            </select>
                        </div>
                    </div>
                    <div class="form-actions"><button class="btn btn-primary" type="submit">Encaisser</button></div>
                </form>
            </div>

            <div class="card">
                <h2>Grille des paiements par élève</h2>
                <div class="table-wrap">
                    <table class="table">
                        <thead>
                        <tr><th>Élève</th><th>Classe</th><?php foreach ($moisListe as $m): ?><th><?= substr($m,0,3) ?></th><?php endforeach; ?></tr>
                        </thead>
                        <tbody>
                        <?php foreach ($eleves as $el): ?>
                            <?php $paiements = ecole_ecolages_eleve($etabId, (int)$el['id']); $paidMonths = array_column($paiements, 'mois'); ?>
                            <tr>
                                <td><strong><?= htmlspecialchars($el['nom']) ?></strong> <?= htmlspecialchars($el['prenom'] ?? '') ?></td>
                                <td><?= htmlspecialchars($el['classe_nom'] ?? '—') ?></td>
                                <?php foreach ($moisListe as $m): ?>
                                    <td><span class="month-pill <?= in_array($m, $paidMonths, true) ? 'month-paid' : 'month-unpaid' ?>"><?= in_array($m, $paidMonths, true) ? '✓' : '✗' ?></span></td>
                                <?php endforeach; ?>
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