<?php
// p2/app/Ecole.php
// Logique métier de la Plateforme 2 (isolation stricte par etablissement_id)

declare(strict_types=1);

require_once __DIR__ . '/../../app/Database.php';
require_once __DIR__ . '/Auth2.php';

// ============================================================
// CLASSES
// ============================================================

function ecole_classes(int $etabId): array
{
    $pdo = db();
    $stmt = $pdo->prepare("SELECT * FROM classes WHERE etablissement_id = ? ORDER BY nom ASC");
    $stmt->execute([$etabId]);
    return $stmt->fetchAll();
}

function ecole_creer_classe(int $etabId, string $nom, int $fraisMensuel): int
{
    $pdo = db();
    $stmt = $pdo->prepare("INSERT INTO classes (etablissement_id, nom, frais_mensuel) VALUES (?, ?, ?)");
    $stmt->execute([$etabId, trim($nom), $fraisMensuel]);
    return (int)$pdo->lastInsertId();
}

// ============================================================
// ÉLÈVES & INSCRIPTIONS
// ============================================================

function ecole_generer_identifiant(int $etabId, string $prefixe): string
{
    $pdo = db();
    $stmt = $pdo->prepare("SELECT code_court FROM etablissements WHERE id = ? LIMIT 1");
    $stmt->execute([$etabId]);
    $code = strtoupper((string)$stmt->fetchColumn());

    if ($prefixe === 'ELV') {
        $table = 'eleves';
        $col = 'identifiant_eleve';
    } elseif ($prefixe === 'PAR') {
        $table = 'eleves';
        $col = 'identifiant_parent';
    } else {
        $table = 'users';
        $col = 'identifiant';
    }

    $stmt2 = $pdo->prepare("SELECT COUNT(*) FROM $table WHERE etablissement_id = ? AND $col IS NOT NULL");
    $stmt2->execute([$etabId]);
    $n = (int)$stmt2->fetchColumn() + 1;

    while (true) {
        $candidat = sprintf("%s-%s-%04d", $code, $prefixe, $n);
        $check = $pdo->prepare("SELECT 1 FROM $table WHERE $col = ? LIMIT 1");
        $check->execute([$candidat]);
        if (!$check->fetch()) {
            return $candidat;
        }
        $n++;
    }
}

function ecole_generer_pin(): string
{
    return str_pad((string)random_int(0, 9999), 4, '0', STR_PAD_LEFT);
}

function ecole_inscrire_eleve(int $etabId, array $data): array
{
    $pdo = db();
    $now = date('Y-m-d H:i:s');

    $idEleve = ecole_generer_identifiant($etabId, 'ELV');
    $pinEleve = ecole_generer_pin();
    $idParent = ecole_generer_identifiant($etabId, 'PAR');
    $pinParent = ecole_generer_pin();

    $stmt = $pdo->prepare("
        INSERT INTO eleves (
            etablissement_id, nom, prenom, date_naissance, sexe, adresse, contact_proche,
            classe_id, identifiant_eleve, pin_eleve, identifiant_parent, pin_parent, created_at
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");
    $stmt->execute([
        $etabId,
        trim($data['nom']),
        trim($data['prenom'] ?? ''),
        $data['date_naissance'] ?? null,
        $data['sexe'] ?? null,
        $data['adresse'] ?? null,
        $data['contact_proche'] ?? null,
        !empty($data['classe_id']) ? (int)$data['classe_id'] : null,
        $idEleve,
        $pinEleve,
        $idParent,
        $pinParent,
        $now,
    ]);

    return [
        'eleve_id' => (int)$pdo->lastInsertId(),
        'identifiant_eleve' => $idEleve,
        'pin_eleve' => $pinEleve,
        'identifiant_parent' => $idParent,
        'pin_parent' => $pinParent,
    ];
}

function ecole_eleves(int $etabId, ?int $classeId = null): array
{
    $pdo = db();
    $sql = "
        SELECT el.*, c.nom AS classe_nom, c.frais_mensuel
        FROM eleves el
        LEFT JOIN classes c ON c.id = el.classe_id
        WHERE el.etablissement_id = ?
    ";
    $params = [$etabId];
    if ($classeId !== null) {
        $sql .= " AND el.classe_id = ?";
        $params[] = $classeId;
    }
    $sql .= " ORDER BY el.nom ASC, el.prenom ASC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function ecole_eleve(int $etabId, int $eleveId): ?array
{
    $pdo = db();
    $stmt = $pdo->prepare("
        SELECT el.*, c.nom AS classe_nom, c.frais_mensuel
        FROM eleves el
        LEFT JOIN classes c ON c.id = el.classe_id
        WHERE el.id = ? AND el.etablissement_id = ?
        LIMIT 1
    ");
    $stmt->execute([$eleveId, $etabId]);
    return $stmt->fetch() ?: null;
}

// ============================================================
// ÉCOLAGES
// ============================================================

function ecole_mois_scolaires(): array
{
    return ['Octobre', 'Novembre', 'Décembre', 'Janvier', 'Février', 'Mars', 'Avril', 'Mai', 'Juin', 'Juillet'];
}

function ecole_annee_scolaire(): string
{
    $m = (int)date('n');
    $y = (int)date('Y');
    if ($m >= 9) {
        return $y . '-' . ($y + 1);
    }
    return ($y - 1) . '-' . $y;
}

function ecole_ecolages_eleve(int $etabId, int $eleveId): array
{
    $pdo = db();
    $stmt = $pdo->prepare("
        SELECT * FROM ecolages
        WHERE etablissement_id = ? AND eleve_id = ? AND annee_scolaire = ?
        ORDER BY id DESC
    ");
    $stmt->execute([$etabId, $eleveId, ecole_annee_scolaire()]);
    return $stmt->fetchAll();
}

function ecole_encaisser(int $etabId, int $userId, array $data): array
{
    $pdo = db();

    $stmtCount = $pdo->prepare("SELECT COUNT(*) FROM ecolages WHERE etablissement_id = ?");
    $stmtCount->execute([$etabId]);
    $num = (int)$stmtCount->fetchColumn() + 1;
    $numeroRecu = sprintf("REC-%s-%05d", date('Y'), $num);

    $stmt = $pdo->prepare("
        INSERT INTO ecolages (etablissement_id, eleve_id, mois, annee_scolaire, montant, mode_paiement, numero_recu, date_paiement, encaisse_par)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");
    $stmt->execute([
        $etabId,
        (int)$data['eleve_id'],
        $data['mois'],
        ecole_annee_scolaire(),
        (int)$data['montant'],
        $data['mode_paiement'],
        $numeroRecu,
        date('Y-m-d H:i:s'),
        $userId,
    ]);

    auth2_audit($etabId, $userId, 'ENCAISSEMENT_ECOLAGE', "Reçu $numeroRecu - Élève ID {$data['eleve_id']} - {$data['mois']} - " . (int)$data['montant'] . " Ar");

    return [
        'ecolage_id' => (int)$pdo->lastInsertId(),
        'numero_recu' => $numeroRecu,
    ];
}

function ecole_impayes_classe(int $etabId, int $classeId, string $mois): array
{
    $pdo = db();
    $annee = ecole_annee_scolaire();
    $stmt = $pdo->prepare("
        SELECT el.*
        FROM eleves el
        WHERE el.etablissement_id = ? AND el.classe_id = ?
          AND NOT EXISTS (
              SELECT 1 FROM ecolages ec
              WHERE ec.etablissement_id = el.etablissement_id
                AND ec.eleve_id = el.id
                AND ec.mois = ?
                AND ec.annee_scolaire = ?
          )
        ORDER BY el.nom ASC
    ");
    $stmt->execute([$etabId, $classeId, $mois, $annee]);
    return $stmt->fetchAll();
}

// ============================================================
// NOTES & BULLETINS
// ============================================================

function ecole_matieres(int $etabId, ?int $classeId = null): array
{
    $pdo = db();
    if ($classeId !== null) {
        $stmt = $pdo->prepare("SELECT * FROM matieres WHERE etablissement_id = ? AND (classe_id = ? OR classe_id IS NULL) ORDER BY nom ASC");
        $stmt->execute([$etabId, $classeId]);
    } else {
        $stmt = $pdo->prepare("SELECT * FROM matieres WHERE etablissement_id = ? ORDER BY nom ASC");
        $stmt->execute([$etabId]);
    }
    return $stmt->fetchAll();
}

function ecole_creer_matiere(int $etabId, string $nom, int $coef, ?int $classeId = null): int
{
    $pdo = db();
    $stmt = $pdo->prepare("INSERT INTO matieres (etablissement_id, classe_id, nom, coefficient) VALUES (?, ?, ?, ?)");
    $stmt->execute([$etabId, $classeId, trim($nom), $coef]);
    return (int)$pdo->lastInsertId();
}

function ecole_enregistrer_note(int $etabId, int $userId, int $eleveId, int $matiereId, float $note, string $typeEval): void
{
    $pdo = db();
    $stmt = $pdo->prepare("
        INSERT INTO notes (etablissement_id, eleve_id, matiere_id, note, type_eval, saisie_par, date_saisie)
        VALUES (?, ?, ?, ?, ?, ?, ?)
    ");
    $stmt->execute([$etabId, $eleveId, $matiereId, $note, $typeEval, $userId, date('Y-m-d H:i:s')]);
    auth2_audit($etabId, $userId, 'SAISIE_NOTE', "Élève $eleveId - Matière $matiereId - Note $note ($typeEval)");
}

function ecole_notes_classe(int $etabId, int $classeId): array
{
    $pdo = db();
    $stmt = $pdo->prepare("
        SELECT n.*, el.nom AS eleve_nom, el.prenom AS eleve_prenom, m.nom AS matiere_nom, m.coefficient
        FROM notes n
        JOIN eleves el ON el.id = n.eleve_id
        JOIN matieres m ON m.id = n.matiere_id
        WHERE n.etablissement_id = ? AND el.classe_id = ?
        ORDER BY el.nom, m.nom
    ");
    $stmt->execute([$etabId, $classeId]);
    return $stmt->fetchAll();
}

/**
 * Calcule les moyennes pondérées et les rangs d'une classe.
 */
function ecole_calculer_bulletins(int $etabId, int $classeId): array
{
    $pdo = db();
    $eleves = ecole_eleves($etabId, $classeId);
    $matieres = ecole_matieres($etabId, $classeId);

    $resultats = [];
    foreach ($eleves as $el) {
        $totalPoints = 0;
        $totalCoef = 0;
        $detail = [];

        foreach ($matieres as $m) {
            $stmt = $pdo->prepare("
                SELECT AVG(note) AS moy FROM notes
                WHERE etablissement_id = ? AND eleve_id = ? AND matiere_id = ?
            ");
            $stmt->execute([$etabId, $el['id'], $m['id']]);
            $moy = $stmt->fetchColumn();
            $moy = $moy !== false && $moy !== null ? (float)$moy : null;

            $detail[] = [
                'matiere' => $m['nom'],
                'coefficient' => (int)$m['coefficient'],
                'moyenne' => $moy,
            ];

            if ($moy !== null) {
                $totalPoints += $moy * (int)$m['coefficient'];
                $totalCoef += (int)$m['coefficient'];
            }
        }

        $moyenneGenerale = $totalCoef > 0 ? round($totalPoints / $totalCoef, 2) : null;
        $mention = '—';
        if ($moyenneGenerale !== null) {
            if ($moyenneGenerale >= 16) $mention = 'Très Bien';
            elseif ($moyenneGenerale >= 14) $mention = 'Bien';
            elseif ($moyenneGenerale >= 12) $mention = 'Assez Bien';
            elseif ($moyenneGenerale >= 10) $mention = 'Passable';
            else $mention = 'Insuffisant';
        }

        $resultats[] = [
            'eleve' => $el,
            'detail' => $detail,
            'moyenne_generale' => $moyenneGenerale,
            'mention' => $mention,
            'rang' => 0,
        ];
    }

    // Tri par moyenne décroissante pour attribuer les rangs
    usort($resultats, fn($a, $b) => ($b['moyenne_generale'] ?? -1) <=> ($a['moyenne_generale'] ?? -1));
    $rang = 1;
    foreach ($resultats as &$r) {
        $r['rang'] = $r['moyenne_generale'] !== null ? $rang++ : 0;
    }
    return $resultats;
}

// ============================================================
// ABSENCES, POINTAGE, EMPLOI DU TEMPS
// ============================================================

function ecole_enregistrer_absence(int $etabId, int $userId, int $eleveId, string $type, ?string $motif = null): void
{
    $pdo = db();
    $stmt = $pdo->prepare("
        INSERT INTO absences (etablissement_id, eleve_id, type, date_absence, motif, enregistre_par)
        VALUES (?, ?, ?, ?, ?, ?)
    ");
    $stmt->execute([$etabId, $eleveId, $type, date('Y-m-d'), $motif, $userId]);
}

function ecole_absences_aujourdhui(int $etabId): array
{
    $pdo = db();
    $stmt = $pdo->prepare("
        SELECT a.*, el.nom, el.prenom
        FROM absences a
        JOIN eleves el ON el.id = a.eleve_id
        WHERE a.etablissement_id = ? AND a.date_absence = ?
        ORDER BY a.id DESC
    ");
    $stmt->execute([$etabId, date('Y-m-d')]);
    return $stmt->fetchAll();
}

function ecole_pointer_prof(int $etabId, int $userId, string $profIdentifiant, string $cours, string $statut = 'PRESENT'): void
{
    $pdo = db();
    $stmt = $pdo->prepare("
        INSERT INTO pointage_profs (etablissement_id, prof_identifiant, date_pointage, heure_arrivee, cours_assure, statut, enregistre_par)
        VALUES (?, ?, ?, ?, ?, ?, ?)
    ");
    $stmt->execute([$etabId, strtoupper(trim($profIdentifiant)), date('Y-m-d'), date('H:i'), $cours, $statut, $userId]);
}

function ecole_pointages_aujourdhui(int $etabId): array
{
    $pdo = db();
    $stmt = $pdo->prepare("SELECT * FROM pointage_profs WHERE etablissement_id = ? AND date_pointage = ? ORDER BY id DESC");
    $stmt->execute([$etabId, date('Y-m-d')]);
    return $stmt->fetchAll();
}

function ecole_ajouter_creneau(int $etabId, int $classeId, string $jour, string $creneau, string $matiere, string $prof, string $salle): void
{
    $pdo = db();
    $stmt = $pdo->prepare("
        INSERT INTO emploi_du_temps (etablissement_id, classe_id, jour, creneau, matiere, professeur, salle)
        VALUES (?, ?, ?, ?, ?, ?, ?)
    ");
    $stmt->execute([$etabId, $classeId, $jour, $creneau, $matiere, $prof, $salle]);
}

function ecole_emploi_classe(int $etabId, int $classeId): array
{
    $pdo = db();
    $stmt = $pdo->prepare("SELECT * FROM emploi_du_temps WHERE etablissement_id = ? AND classe_id = ? ORDER BY jour, creneau");
    $stmt->execute([$etabId, $classeId]);
    return $stmt->fetchAll();
}

// ============================================================
// PERSONNEL (CP, SP, SC, PRF)
// ============================================================

function ecole_creer_compte_personnel(int $etabId, string $role, string $nom): array
{
    $pdo = db();
    $prefixMap = ['CP' => 'CP', 'SP' => 'SP', 'SC' => 'SC', 'PRF' => 'PRF'];
    $prefix = $prefixMap[$role] ?? 'USR';

    $identifiant = ecole_generer_identifiant($etabId, $prefix);
    $password = strtoupper(bin2hex(random_bytes(3))) . rand(10, 99);
    $hash = password_hash($password, PASSWORD_BCRYPT);
    $now = date('Y-m-d H:i:s');

    $stmt = $pdo->prepare("
        INSERT INTO users (etablissement_id, identifiant, nom, password_hash, role, two_factor_active, actif, created_at, updated_at)
        VALUES (?, ?, ?, ?, ?, 0, 1, ?, ?)
    ");
    $stmt->execute([$etabId, $identifiant, trim($nom), $hash, $role, $now, $now]);

    return ['identifiant' => $identifiant, 'password' => $password];
}

function ecole_personnel(int $etabId): array
{
    $pdo = db();
    $stmt = $pdo->prepare("
        SELECT * FROM users
        WHERE etablissement_id = ? AND role IN ('ADM','CP','SP','SC','PRF','PROF')
        ORDER BY role, identifiant
    ");
    $stmt->execute([$etabId]);
    return $stmt->fetchAll();
}

// ============================================================
// STATISTIQUES TABLEAU DE BORD
// ============================================================

function ecole_stats(int $etabId, string $role): array
{
    $pdo = db();

    $nbEleves = (int)$pdo->query("SELECT COUNT(*) FROM eleves WHERE etablissement_id = $etabId")->fetchColumn();

    $encaisseJour = 0;
    $encaisseMois = 0;
    if (in_array($role, ['ADM', 'CP'], true)) {
        $stmt = $pdo->prepare("SELECT COALESCE(SUM(montant),0) FROM ecolages WHERE etablissement_id = ? AND date(date_paiement) = date('now')");
        $stmt->execute([$etabId]);
        $encaisseJour = (int)$stmt->fetchColumn();

        $stmt2 = $pdo->prepare("SELECT COALESCE(SUM(montant),0) FROM ecolages WHERE etablissement_id = ? AND strftime('%Y-%m', date_paiement) = strftime('%Y-%m','now')");
        $stmt2->execute([$etabId]);
        $encaisseMois = (int)$stmt2->fetchColumn();
    }

    $stmtAbs = $pdo->prepare("SELECT COUNT(*) FROM absences WHERE etablissement_id = ? AND date_absence = ?");
    $stmtAbs->execute([$etabId, date('Y-m-d')]);
    $absencesJour = (int)$stmtAbs->fetchColumn();

    return [
        'nb_eleves' => $nbEleves,
        'encaisse_jour' => $encaisseJour,
        'encaisse_mois' => $encaisseMois,
        'absences_jour' => $absencesJour,
    ];
}