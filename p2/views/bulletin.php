<?php
// p2/views/bulletin.php
declare(strict_types=1);

require_once __DIR__ . '/../app/Auth2.php';
require_once __DIR__ . '/../app/Ecole.php';

$user = auth2_require();
if (!in_array($user['role'], ['ADM','SC','CP'], true)) {
    header('Location: index.php?r=dashboard');
    exit;
}

$etabId = (int)$user['etablissement_id'];
$etab = auth2_etablissement($etabId);
$classes = ecole_classes($etabId);

$classeId = isset($_GET['classe']) ? (int)$_GET['classe'] : (int)($classes[0]['id'] ?? 0);
$eleveId = isset($_GET['eleve']) ? (int)$_GET['eleve'] : 0;

$bulletin = null;
if ($eleveId > 0) {
    $bulletin = ecole_bulletin_eleve($etabId, $eleveId, false);
}

$logo = $etab['logo_url'] ?? '';
$cachet = $etab['cachet_url'] ?? '';
$nomEcole = $etab['nom'] ?? 'École';
$adresse = trim(($etab['adresse_contact'] ?? '') . ' ' . ($etab['ville'] ?? ''));
$tel = $etab['telephone'] ?? '';
$email = $etab['email_contact'] ?? '';
$codeEcole = $etab['code_court'] ?? '';
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bulletin — <?= htmlspecialchars($nomEcole) ?></title>
    <link rel="stylesheet" href="/p2/public/style.css">
    <style>
        .bulletin-sheet {
            background: #fff;
            border: 1px solid #e5e7eb;
            border-radius: 8px;
            padding: 28px;
            max-width: 900px;
            margin: 0 auto 24px;
        }
        .b-head { display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; border-bottom: 1px solid #e5e7eb; padding-bottom: 14px; margin-bottom: 14px; }
        .b-ecole { display: flex; gap: 12px; align-items: center; }
        .b-logo { width: 60px; height: 60px; object-fit: contain; }
        .b-ecole-name { font-weight: 700; font-size: 15px; }
        .b-ecole-sub { font-size: 12px; color: #6b7280; }
        .b-title { font-size: 18px; font-weight: 700; text-align: right; }
        .b-eleve { margin-bottom: 12px; font-size: 14px; }
        .b-table { width: 100%; border-collapse: collapse; font-size: 13px; margin-bottom: 14px; }
        .b-table th, .b-table td { border: 1px solid #d1d5db; padding: 6px 8px; text-align: left; }
        .b-table th { background: #f3f4f6; font-size: 11px; text-transform: uppercase; }
        .b-table td.num { text-align: center; }
        .b-summary { display: flex; gap: 24px; flex-wrap: wrap; font-size: 14px; margin-bottom: 14px; }
        .b-summary strong { font-size: 16px; }
        .b-foot { display: flex; justify-content: space-between; align-items: flex-end; margin-top: 24px; }
        .b-cachet { max-width: 140px; max-height: 90px; }
        @media print {
            .no-print { display: none !important; }
            body { background: #fff; }
            .bulletin-sheet { border: none; padding: 0; max-width: 100%; }
        }
    </style>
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
            <a class="side-link" href="index.php?r=notes">Notes & Bulletins</a>
            <a class="side-link active" href="index.php?r=bulletin">Bulletin</a>
        </nav>
        <div class="sidebar-foot">
            Connecté : <?= htmlspecialchars($user['identifiant']) ?><br>
            <a href="index.php?r=logout" style="color:#fca5a5;text-decoration:none;">Déconnexion</a>
        </div>
    </aside>

    <div class="main-wrap">
        <header class="topbar no-print">
            <div class="topbar-title"><?= htmlspecialchars($nomEcole) ?> — Bulletin</div>
            <div class="topbar-right"><span class="role-chip"><?= htmlspecialchars($user['role']) ?></span></div>
        </header>

        <main class="container">
            <div class="card no-print">
                <h2>Choisir un élève</h2>
                <form method="get" class="form" style="display:flex;gap:10px;flex-wrap:wrap;align-items:flex-end;">
                    <input type="hidden" name="r" value="bulletin">
                    <div class="field">
                        <label class="label">Classe</label>
                        <select class="input" name="classe" onchange="this.form.submit()">
                            <?php foreach ($classes as $c): ?>
                                <option value="<?= (int)$c['id'] ?>" <?= $classeId === (int)$c['id'] ? 'selected' : '' ?>><?= htmlspecialchars($c['nom']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="field">
                        <label class="label">Élève</label>
                        <select class="input" name="eleve">
                            <option value="">— Choisir —</option>
                            <?php foreach (ecole_eleves($etabId, $classeId) as $el): ?>
                                <option value="<?= (int)$el['id'] ?>" <?= $eleveId === (int)$el['id'] ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($el['nom'] . ' ' . ($el['prenom'] ?? '')) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <button type="submit" class="btn btn-primary btn-sm">Afficher le bulletin</button>
                    <?php if ($bulletin): ?>
                        <button type="button" class="btn btn-dark btn-sm" onclick="window.print()">Imprimer / PDF</button>
                    <?php endif; ?>
                </form>
            </div>

            <?php if ($bulletin): ?>
                <div class="bulletin-sheet">
                    <div class="b-head">
                        <div class="b-ecole">
                            <?php if ($logo): ?><img class="b-logo" src="<?= htmlspecialchars($logo) ?>" alt="Logo"><?php endif; ?>
                            <div>
                                <div class="b-ecole-name"><?= htmlspecialchars($nomEcole) ?></div>
                                <div class="b-ecole-sub">
                                    <?= htmlspecialchars($adresse) ?><br>
                                    <?= $tel ? 'Tél : ' . htmlspecialchars($tel) : '' ?>
                                    <?= $email ? ' · Email : ' . htmlspecialchars($email) : '' ?>
                                </div>
                            </div>
                        </div>
                        <div class="b-title">Bulletin Scolaire<br><span style="font-size:12px;color:#6b7280;"><?= htmlspecialchars(ecole_annee_scolaire()) ?></span></div>
                    </div>

                    <div class="b-eleve">
                        <strong><?= htmlspecialchars(strtoupper($bulletin['eleve']['nom'])) ?> <?= htmlspecialchars($bulletin['eleve']['prenom'] ?? '') ?></strong><br>
                        Classe : <strong><?= htmlspecialchars($bulletin['classe_nom']) ?></strong> ·
                        Identifiant : <code><?= htmlspecialchars($bulletin['eleve']['identifiant_eleve'] ?? '—') ?></code>
                        <?php if (!empty($bulletin['eleve']['date_naissance'])): ?> · Né(e) le <?= htmlspecialchars($bulletin['eleve']['date_naissance']) ?><?php endif; ?>
                    </div>

                    <table class="b-table">
                        <thead>
                        <tr>
                            <th>Matière</th>
                            <th>Coeff</th>
                            <th>Moyenne /20</th>
                            <th>Points (Moy × Coeff)</th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php
                        $totalPoints = 0;
                        $totalCoef = 0;
                        foreach ($bulletin['detail'] as $d):
                            $moy = $d['moyenne'];
                            $points = $moy !== null ? $moy * $d['coefficient'] : null;
                            if ($moy !== null) { $totalPoints += $points; $totalCoef += $d['coefficient']; }
                        ?>
                            <tr>
                                <td><?= htmlspecialchars($d['matiere']) ?></td>
                                <td class="num"><?= (int)$d['coefficient'] ?></td>
                                <td class="num"><?= $moy !== null ? number_format($moy, 2) : '—' ?></td>
                                <td class="num"><?= $points !== null ? number_format($points, 2) : '—' ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                        <tfoot>
                        <tr>
                            <th>Total</th>
                            <th class="num"><?= $totalCoef ?></th>
                            <th class="num">—</th>
                            <th class="num"><?= number_format($totalPoints, 2) ?></th>
                        </tr>
                        </tfoot>
                    </table>

                    <div class="b-summary">
                        <div>Moyenne générale : <strong><?= $bulletin['moyenne_generale'] !== null ? number_format($bulletin['moyenne_generale'], 2) . ' / 20' : '—' ?></strong></div>
                        <div>Rang : <strong><?= $bulletin['rang'] ?: '—' ?></strong></div>
                        <div>Mention : <strong><?= htmlspecialchars($bulletin['mention']) ?></strong></div>
                    </div>

                    <div class="b-foot">
                        <div style="font-size:12px;color:#6b7280;">
                            Code établissement : <strong><?= htmlspecialchars($codeEcole) ?></strong><br>
                            Généré le <?= date('d/m/Y à H:i') ?>
                        </div>
                        <div style="text-align:center;">
                            <?php if ($cachet): ?><img class="b-cachet" src="<?= htmlspecialchars($cachet) ?>" alt="Cachet"><?php endif; ?>
                            <div style="font-size:12px;margin-top:4px;">Le Directeur</div>
                        </div>
                    </div>
                </div>
            <?php else: ?>
                <div class="card"><p class="muted">Sélectionnez une classe et un élève pour afficher son bulletin.</p></div>
            <?php endif; ?>
        </main>
    </div>
</div>
</body>
</html>