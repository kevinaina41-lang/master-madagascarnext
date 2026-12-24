<?php
// p1/views/resultats.php
declare(strict_types=1);

require_once __DIR__ . '/../app/Auth1.php';

$user = auth1_require();
$etabId = (int)$user['etablissement_id'];
$etab = auth1_etablissement($etabId);
$announcement = auth1_global_announcement();

$role = $user['role'];
$pdo = db();
$eleveId = $user['eleve_id'] ?? null;

$nomAffiche = 'Utilisateur';
$classeNom = '';
$notes = [];
$bulletin = null;
$eleves = [];
$matieres = [];
$classes = [];

$flash = $_SESSION['p1_flash'] ?? null;
unset($_SESSION['p1_flash']);

// --- Enseignant : saisie de notes ---
if ($role === 'PROF') {
    $stmt = $pdo->prepare("SELECT nom FROM users WHERE id = ? LIMIT 1");
    $stmt->execute([$user['user_id']]);
    $nomAffiche = $stmt->fetchColumn() ?: $user['identifiant'];

    $classes = auth1_classes($etabId);
    $classeId = isset($_GET['classe']) ? (int)$_GET['classe'] : (int)($classes[0]['id'] ?? 0);
    $eleves = $classeId ? auth1_eleves_classe($etabId, $classeId) : [];
    $matieres = $classeId ? auth1_matieres_classe($etabId, $classeId) : [];

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'add_note') {
        $eleveCible = (int)($_POST['eleve_id'] ?? 0);
        $matiereCible = (int)($_POST['matiere_id'] ?? 0);
        $note = (float)($_POST['note'] ?? 0);
        $typeEval = $_POST['type_eval'] ?? 'Devoir';
        if ($eleveCible > 0 && $matiereCible > 0) {
            auth1_enregistrer_note($etabId, (int)$user['user_id'], $eleveCible, $matiereCible, $note, $typeEval, true);
            $_SESSION['p1_flash'] = ['type' => 'success', 'msg' => 'Note enregistrée et publiée.'];
        }
        header('Location: index.php?r=resultats&classe=' . $classeId);
        exit;
    }
} elseif ($eleveId) {
    // --- Élève / Parent ---
    $stmt = $pdo->prepare("SELECT el.*, c.nom AS classe_nom FROM eleves el LEFT JOIN classes c ON c.id = el.classe_id WHERE el.id = ? LIMIT 1");
    $stmt->execute([$eleveId]);
    $el = $stmt->fetch();
    if ($el) {
        $nomAffiche = trim(($el['nom'] ?? '') . ' ' . ($el['prenom'] ?? ''));
        $classeNom = $el['classe_nom'] ?? '';
    }
    $notes = auth1_notes_publiees($etabId, $eleveId);
    $bulletin = auth1_bulletin_eleve($etabId, $eleveId);
}

$initiale = strtoupper(mb_substr($nomAffiche, 0, 1));
$logo = $etab['logo_url'] ?? '';
$cachet = $etab['cachet_url'] ?? '';
$nomEcole = $etab['nom'] ?? 'École';
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Résultats — <?= htmlspecialchars($nomEcole) ?></title>
    <link rel="stylesheet" href="/p1/public/style.css">
    <style>
        .bulletin-sheet { background:#fff; border:1px solid #e5e7eb; border-radius:8px; padding:22px; margin-top:12px; }
        .b-head { display:flex; justify-content:space-between; gap:12px; border-bottom:1px solid #e5e7eb; padding-bottom:10px; margin-bottom:10px; }
        .b-ecole-name { font-weight:800; font-size:15px; }
        .b-ecole-sub { font-size:11px; color:#6b7280; }
        .b-table { width:100%; border-collapse:collapse; font-size:12px; margin:10px 0; }
        .b-table th, .b-table td { border:1px solid #d1d5db; padding:5px 7px; }
        .b-table th { background:#f3f4f6; font-size:10px; text-transform:uppercase; }
        .b-summary { display:flex; gap:18px; flex-wrap:wrap; font-size:13px; margin:10px 0; }
        .b-foot { display:flex; justify-content:space-between; align-items:flex-end; margin-top:16px; font-size:11px; }
        .b-cachet { max-width:110px; max-height:70px; }
        @media print { .portal-header, .drawer, .no-print { display:none !important; } body { background:#fff; } }
    </style>
</head>
<body>
<div class="portal-wrap">
    <header class="portal-header no-print">
        <div class="portal-header-row">
            <div class="portal-user">
                <div class="portal-avatar"><?= htmlspecialchars($initiale) ?></div>
                <div>
                    <div class="portal-user-name"><?= htmlspecialchars($nomAffiche) ?></div>
                    <div class="portal-user-sub"><?= htmlspecialchars($classeNom ?: ($role === 'PROF' ? 'Enseignant' : $user['identifiant'])) ?></div>
                </div>
            </div>
            <div class="portal-actions">
                <a class="portal-icon-btn" href="index.php?r=accueil" title="Accueil">🏠</a>
                <button class="portal-icon-btn" onclick="openDrawer()" title="Menu">☰</button>
            </div>
        </div>
        <div class="portal-title-big">Résultats</div>
    </header>

    <div class="portal-body">
        <?php if ($announcement): ?>
            <div class="alert alert-banner no-print"><strong>Annonce :</strong> <?= htmlspecialchars($announcement) ?></div>
        <?php endif; ?>

        <?php if ($flash): ?>
            <div class="alert alert-<?= $flash['type'] === 'error' ? 'error' : 'success' ?> no-print"><?= htmlspecialchars($flash['msg']) ?></div>
        <?php endif; ?>

        <?php if ($role === 'PROF'): ?>
            <div class="section-head no-print">
                <h2>Choisir une classe</h2>
                <form method="get" style="display:flex;gap:6px;">
                    <input type="hidden" name="r" value="resultats">
                    <select class="input" name="classe" onchange="this.form.submit()" style="padding:6px 8px;font-size:12px;">
                        <?php foreach ($classes as $c): ?>
                            <option value="<?= (int)$c['id'] ?>" <?= ($_GET['classe'] ?? '') == $c['id'] ? 'selected' : '' ?>><?= htmlspecialchars($c['nom']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </form>
            </div>

            <?php if (!empty($matieres) && !empty($eleves)): ?>
                <div class="section-card no-print">
                    <h2 style="font-size:15px;margin-bottom:10px;">Insérer une note</h2>
                    <form method="post" class="form">
                        <input type="hidden" name="action" value="add_note">
                        <div class="field">
                            <label class="label">Élève</label>
                            <select class="input" name="eleve_id" required>
                                <?php foreach ($eleves as $el): ?>
                                    <option value="<?= (int)$el['id'] ?>"><?= htmlspecialchars($el['nom'] . ' ' . $el['prenom']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="field">
                            <label class="label">Matière</label>
                            <select class="input" name="matiere_id" required>
                                <?php foreach ($matieres as $m): ?>
                                    <option value="<?= (int)$m['id'] ?>"><?= htmlspecialchars($m['nom']) ?> (coef <?= (int)$m['coefficient'] ?>)</option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="field">
                            <label class="label">Note /20</label>
                            <input class="input" type="number" step="0.25" min="0" max="20" name="note" required>
                        </div>
                        <div class="field">
                            <label class="label">Type</label>
                            <select class="input" name="type_eval">
                                <option>Devoir</option><option>Interrogation</option><option>Examen</option><option>Test</option>
                            </select>
                        </div>
                        <button class="btn btn-primary btn-block" type="submit">Enregistrer et publier</button>
                    </form>
                </div>
            <?php else: ?>
                <div class="section-card"><p class="muted">Créez d'abord des matières sur la Plateforme 2 (Administration École).</p></div>
            <?php endif; ?>

        <?php else: ?>
            <!-- Élève / Parent -->
            <div class="section-head no-print"><h2>Mes notes publiées</h2></div>
            <div class="section-card no-print">
                <?php if (empty($notes)): ?>
                    <p class="muted">Aucune note publiée pour le moment.</p>
                <?php else: ?>
                    <div class="table-wrap">
                        <table class="table">
                            <thead><tr><th>Matière</th><th>Type</th><th>Note /20</th><th>Date</th></tr></thead>
                            <tbody>
                            <?php foreach ($notes as $n): ?>
                                <tr>
                                    <td><?= htmlspecialchars($n['matiere_nom']) ?></td>
                                    <td><?= htmlspecialchars($n['type_eval']) ?></td>
                                    <td><strong><?= number_format((float)$n['note'], 2) ?></strong></td>
                                    <td><?= htmlspecialchars(substr($n['date_saisie'], 0, 10)) ?></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>

            <?php if ($bulletin): ?>
                <div class="section-head no-print">
                    <h2>Bulletin scolaire</h2>
                    <button class="btn btn-dark btn-xs" onclick="window.print()">Imprimer / PDF</button>
                </div>
                <div class="bulletin-sheet">
                    <div class="b-head">
                        <div>
                            <div class="b-ecole-name"><?= htmlspecialchars($nomEcole) ?></div>
                            <div class="b-ecole-sub">
                                <?= htmlspecialchars($etab['adresse_contact'] ?? '') ?><br>
                                <?= !empty($etab['telephone']) ? 'Tél : ' . htmlspecialchars($etab['telephone']) : '' ?>
                            </div>
                        </div>
                        <div style="text-align:right;">
                            <strong>Bulletin Scolaire</strong><br>
                            <span class="muted"><?= date('d/m/Y') ?></span>
                        </div>
                    </div>

                    <div style="font-size:13px;margin-bottom:8px;">
                        <strong><?= htmlspecialchars(strtoupper($bulletin['eleve']['nom']) . ' ' . ($bulletin['eleve']['prenom'] ?? '')) ?></strong><br>
                        Classe : <strong><?= htmlspecialchars($bulletin['classe_nom']) ?></strong> ·
                        Identifiant : <code><?= htmlspecialchars($bulletin['eleve']['identifiant_eleve'] ?? '—') ?></code>
                    </div>

                    <table class="b-table">
                        <thead>
                        <tr><th>Matière</th><th>Coeff</th><th>Moyenne /20</th><th>Points</th></tr>
                        </thead>
                        <tbody>
                        <?php
                        $totalPoints = 0; $totalCoef = 0;
                        foreach ($bulletin['detail'] as $d):
                            $moy = $d['moyenne'];
                            $pts = $moy !== null ? $moy * $d['coefficient'] : null;
                            if ($moy !== null) { $totalPoints += $pts; $totalCoef += $d['coefficient']; }
                        ?>
                            <tr>
                                <td><?= htmlspecialchars($d['matiere']) ?></td>
                                <td style="text-align:center;"><?= (int)$d['coefficient'] ?></td>
                                <td style="text-align:center;"><?= $moy !== null ? number_format($moy, 2) : '—' ?></td>
                                <td style="text-align:center;"><?= $pts !== null ? number_format($pts, 2) : '—' ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                        <tfoot>
                        <tr><th>Total</th><th style="text-align:center;"><?= $totalCoef ?></th><th>—</th><th style="text-align:center;"><?= number_format($totalPoints, 2) ?></th></tr>
                        </tfoot>
                    </table>

                    <div class="b-summary">
                        <div>Moyenne générale : <strong><?= $bulletin['moyenne_generale'] !== null ? number_format($bulletin['moyenne_generale'], 2) . ' / 20' : '—' ?></strong></div>
                        <div>Mention : <strong><?= htmlspecialchars($bulletin['mention']) ?></strong></div>
                    </div>

                    <div class="b-foot">
                        <div>Code établissement : <strong><?= htmlspecialchars($etab['code_court'] ?? '') ?></strong></div>
                        <div style="text-align:center;">
                            <?php if ($cachet): ?><img class="b-cachet" src="<?= htmlspecialchars($cachet) ?>" alt="Cachet"><?php endif; ?>
                            <div>Le Directeur</div>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</div>

<div class="drawer no-print" id="drawer">
    <div class="drawer-overlay" onclick="closeDrawer()"></div>
    <aside class="drawer-panel">
        <div class="drawer-user">
            <div class="drawer-avatar"><?= htmlspecialchars($initiale) ?></div>
            <div>
                <div style="font-weight:700;font-size:14px;"><?= htmlspecialchars($nomAffiche) ?></div>
                <div style="font-size:12px;opacity:.8;"><?= htmlspecialchars($nomEcole) ?></div>
            </div>
        </div>
        <a class="drawer-link" href="index.php?r=cours">Cours <span class="chev">⌄</span></a>
        <a class="drawer-link" href="index.php?r=resultats">Résultats <span class="chev">⌄</span></a>
        <a class="drawer-link" href="index.php?r=vie_scolaire">Vie scolaire <span class="chev">⌄</span></a>
        <a class="drawer-link" href="index.php?r=informations">Informations et sondages</a>
        <a class="drawer-link" href="index.php?r=profil">Informations personnelles <span class="chev">⌄</span></a>
        <a class="drawer-link" href="index.php?r=documents">Mes documents</a>
        <div class="drawer-foot">
            <a class="drawer-logout" href="index.php?r=logout">Déconnexion</a>
        </div>
    </aside>
</div>

<script>
function openDrawer() { document.getElementById('drawer').classList.add('open'); }
function closeDrawer() { document.getElementById('drawer').classList.remove('open'); }
</script>
</body>
</html>