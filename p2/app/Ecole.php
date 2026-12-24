<?php
// p2/app/Ecole.php
// Logique métier de la Plateforme 2 (isolation stricte par etablissement_id)

declare(strict_types=1);

require_once __DIR__ . '/../../app/Database.php';
require_once __DIR__ . '/Auth2.php';

// ============================================================
// UTILITAIRES DROITS
// ============================================================

function ecole_verifier_droit(string $role, array $rolesAutorises): bool
{
    return in_array($role, $rolesAutorises, true);
}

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
// IMPORT CSV EN MASSE (MODÈLE + TRAITEMENT)
// ============================================================

function ecole_modele_csv(): string
{
    return "nom,prenom,date_naissance,sexe,classe,adresse,contact_proche\n"
        . "Rakoto,Jean,2012-05-14,M,6ème A,Analakely,0340000001\n"
        . "Rasoa,Marie,2012-08-22,F,6ème A,Ambohipo,0340000002\n";
}

/**
 * Importe un fichier CSV (colonnes : nom, prenom, date_naissance, sexe, classe, adresse, contact_proche).
 * Crée automatiquement les élèves + identifiants + PIN.
 * Retourne ['imported' => n, 'errors' => [...]].
 */
function ecole_import_csv_eleves(int $etabId, string $csvContent): array
{
    $pdo = db();
    $classes = ecole_classes($etabId);
    $classeMap = [];
    foreach ($classes as $c) {
        $classeMap[strtolower(trim($c['nom']))] = (int)$c['id'];
    }

    $lines = preg_split("/\r\n|\n|\r/", trim($csvContent));
    if (count($lines) < 2) {
        return ['imported' => 0, 'errors' => ['Fichier vide ou sans données.']];
    }

    $header = str_getcsv(array_shift($lines));
    $imported = 0;
    $errors = [];

    foreach ($lines as $idx => $line) {
        if (trim($line) === '') continue;
        $row = str_getcsv($line);
        if (count($row) < 1) continue;

        $data = [
            'nom' => trim($row[0] ?? ''),
            'prenom' => trim($row[1] ?? ''),
            'date_naissance' => trim($row[2] ?? ''),
            'sexe' => trim($row[3] ?? ''),
            'adresse' => trim($row[5] ?? ''),
            'contact_proche' => trim($row[6] ?? ''),
        ];
        $classeNom = strtolower(trim($row[4] ?? ''));
        $data['classe_id'] = $classeMap[$classeNom] ?? null;

        if ($data['nom'] === '') {
            $errors[] = "Ligne " . ($idx + 2) . " : nom manquant.";
            continue;
        }

        try {
            ecole_inscrire_eleve($etabId, $data);
            $imported++;
        } catch (Throwable $ex) {
            $errors[] = "Ligne " . ($idx + 2) . " : " . $ex->getMessage();
        }
    }

    return ['imported' => $imported, 'errors' => $errors];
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

function ecole_enregistrer_note(int $etabId, int $userId, int $eleveId, int $matiereId, float $note, string $typeEval, ?string $appreciation = null): void
{
    $pdo = db();
    $stmt = $pdo->prepare("
        INSERT INTO notes (etablissement_id, eleve_id, matiere_id, note, type_eval, saisie_par, date_saisie, appreciation)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?)
    ");
    $stmt->execute([$etabId, $eleveId, $matiereId, $note, $typeEval, $userId, date('Y-m-d H:i:s'), $appreciation]);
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
 * Publie toutes les notes d'une classe pour une période (rend visibles sur P1).
 * Accessible uniquement aux rôles autorisés (appelant vérifie en amont).
 */
function ecole_publier_notes_classe(int $etabId, int $classeId, int $userId): int
{
    $pdo = db();
    $stmt = $pdo->prepare("
        UPDATE notes
        SET publie = 1, publie_par = ?, date_publication = ?
        WHERE etablissement_id = ? AND publie = 0
          AND eleve_id IN (SELECT id FROM eleves WHERE etablissement_id = ? AND classe_id = ?)
    ");
    $stmt->execute([$userId, date('Y-m-d H:i:s'), $etabId, $etabId, $classeId]);
    auth2_audit($etabId, $userId, 'PUBLICATION_NOTES_CLASSE', "Classe ID $classeId");
    return $stmt->rowCount();
}

/**
 * Retourne les notes publiées d'un élève (pour la Plateforme 1).
 */
function ecole_notes_publiees_eleve(int $etabId, int $eleveId): array
{
    $pdo = db();
    $stmt = $pdo->prepare("
        SELECT n.*, m.nom AS matiere_nom, m.coefficient
        FROM notes n
        JOIN matieres m ON m.id = n.matiere_id
        WHERE n.etablissement_id = ? AND n.eleve_id = ? AND n.publie = 1
        ORDER BY m.nom, n.date_saisie DESC
    ");
    $stmt->execute([$etabId, $eleveId]);
    return $stmt->fetchAll();
}

/**
 * Calcule les moyennes pondérées et les rangs d'une classe.
 */
function ecole_calculer_bulletins(int $etabId, int $classeId, bool $seulementPubliees = false): array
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
            $sql = "SELECT AVG(note) AS moy FROM notes WHERE etablissement_id = ? AND eleve_id = ? AND matiere_id = ?";
            if ($seulementPubliees) $sql .= " AND publie = 1";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([$etabId, $el['id'], $m['id']]);
            $moy = $stmt->fetchColumn();
            $moy = $moy !== false && $moy !== null ? (float)$moy : null;

            $detail[] = [
                'matiere_id' => (int)$m['id'],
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

    usort($resultats, fn($a, $b) => ($b['moyenne_generale'] ?? -1) <=> ($a['moyenne_generale'] ?? -1));
    $rang = 1;
    foreach ($resultats as &$r) {
        $r['rang'] = $r['moyenne_generale'] !== null ? $rang++ : 0;
    }
    return $resultats;
}

/**
 * Bulletin complet d'un élève (modèle ESMA) avec infos école, détail matières, moyenne, rang, mention.
 */
function ecole_bulletin_eleve(int $etabId, int $eleveId, bool $seulementPubliees = true): ?array
{
    $eleve = ecole_eleve($etabId, $eleveId);
    if (!$eleve) return null;

    $classeId = (int)($eleve['classe_id'] ?? 0);
    $tousBulletins = ecole_calculer_bulletins($etabId, $classeId, $seulementPubliees);

    $monBulletin = null;
    foreach ($tousBulletins as $b) {
        if ((int)$b['eleve']['id'] === $eleveId) { $monBulletin = $b; break; }
    }
    if (!$monBulletin) return null;

    $etab = auth2_etablissement($etabId);
    $monBulletin['ecole'] = $etab;
    $monBulletin['classe_nom'] = $eleve['classe_nom'] ?? '';
    return $monBulletin;
}

// ============================================================
// PUBLICATIONS D'INFORMATIONS FILTRÉES
// ============================================================

function ecole_publier_information(int $etabId, int $auteurId, array $data): int
{
    $pdo = db();
    $stmt = $pdo->prepare("
        INSERT INTO publications (etablissement_id, auteur_id, titre, contenu, destinataires, classes_ids, cible_parent_only, piece_jointe_url, publie_le)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");
    $stmt->execute([
        $etabId,
        $auteurId,
        trim($data['titre']),
        trim($data['contenu']),
        $data['destinataires'] ?? 'TOUS',
        $data['classes_ids'] ?? null,
        !empty($data['cible_parent_only']) ? 1 : 0,
        $data['piece_jointe_url'] ?? null,
        date('Y-m-d H:i:s'),
    ]);
    return (int)$pdo->lastInsertId();
}

function ecole_lister_publications(int $etabId, ?string $destinataire = null, ?int $classeId = null): array
{
    $pdo = db();
    $sql = "SELECT * FROM publications WHERE etablissement_id = ?";
    $params = [$etabId];

    if ($destinataire !== null) {
        $sql .= " AND (destinataires = 'TOUS' OR destinataires LIKE ?)";
        $params[] = '%' . $destinataire . '%';
    }
    if ($classeId !== null) {
        $sql .= " AND (classes_ids IS NULL OR classes_ids = '' OR classes_ids LIKE ?)";
        $params[] = '%' . $classeId . '%';
    }
    $sql .= " ORDER BY id DESC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

// ============================================================
// ABSENCES, JUSTIFICATIONS, POINTAGE, EMPLOI DU TEMPS
// ============================================================

function ecole_enregistrer_absence(int $etabId, int $userId, int $eleveId, string $type, ?string $motif = null): int
{
    $pdo = db();
    $stmt = $pdo->prepare("
        INSERT INTO absences (etablissement_id, eleve_id, type, date_absence, motif, enregistre_par)
        VALUES (?, ?, ?, ?, ?, ?)
    ");
    $stmt->execute([$etabId, $eleveId, $type, date('Y-m-d'), $motif, $userId]);
    return (int)$pdo->lastInsertId();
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

function ecole_justifier_absence(int $etabId, int $absenceId, string $soumisePar, string $motif): int
{
    $pdo = db();
    $stmt = $pdo->prepare("
        INSERT INTO justifications_absences (etablissement_id, absence_id, soumise_par, motif, statut, created_at)
        VALUES (?, ?, ?, ?, 'EN_ATTENTE', ?)
    ");
    $stmt->execute([$etabId, $absenceId, $soumisePar, trim($motif), date('Y-m-d H:i:s')]);
    return (int)$pdo->lastInsertId();
}

function ecole_traiter_justification(int $etabId, int $justifId, int $profUserId, string $decision): void
{
    $pdo = db();
    $statut = $decision === 'ACCEPTER' ? 'ACCEPTEE' : 'REFUSEE';
    $stmt = $pdo->prepare("
        UPDATE justifications_absences
        SET statut = ?, traitee_par = ?, traitee_le = ?
        WHERE id = ? AND etablissement_id = ?
    ");
    $stmt->execute([$statut, $profUserId, date('Y-m-d H:i:s'), $justifId, $etabId]);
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

function ecole_annuler_cours(int $etabId, string $profIdentifiant, int $edtId, string $motif): int
{
    $pdo = db();
    $stmt = $pdo->prepare("
        INSERT INTO cours_annules (etablissement_id, emploi_du_temps_id, prof_identifiant, date_cours, motif, created_at)
        VALUES (?, ?, ?, ?, ?, ?)
    ");
    $stmt->execute([$etabId, $edtId, $profIdentifiant, date('Y-m-d'), trim($motif), date('Y-m-d H:i:s')]);
    return (int)$pdo->lastInsertId();
}

// ============================================================
// DOCUMENTS
// ============================================================

function ecole_ajouter_document(int $etabId, int $userId, array $data): int
{
    $pdo = db();
    $stmt = $pdo->prepare("
        INSERT INTO documents (etablissement_id, titre, fichier_url, type_document, visible_pour, classe_id, eleve_id, depose_par, created_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");
    $stmt->execute([
        $etabId,
        trim($data['titre']),
        $data['fichier_url'],
        $data['type_document'] ?? 'SCOLAIRE',
        $data['visible_pour'] ?? 'TOUS',
        $data['classe_id'] ?? null,
        $data['eleve_id'] ?? null,
        $userId,
        date('Y-m-d H:i:s'),
    ]);
    return (int)$pdo->lastInsertId();
}

function ecole_lister_documents(int $etabId, ?string $visiblePour = null, ?int $classeId = null, ?int $eleveId = null): array
{
    $pdo = db();
    $sql = "SELECT * FROM documents WHERE etablissement_id = ?";
    $params = [$etabId];
    if ($visiblePour !== null) {
        $sql .= " AND (visible_pour = 'TOUS' OR visible_pour = ?)";
        $params[] = $visiblePour;
    }
    if ($classeId !== null) {
        $sql .= " AND (classe_id IS NULL OR classe_id = ?)";
        $params[] = $classeId;
    }
    if ($eleveId !== null) {
        $sql .= " AND (eleve_id IS NULL OR eleve_id = ?)";
        $params[] = $eleveId;
    }
    $sql .= " ORDER BY id DESC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

// ============================================================
// NOTIFICATIONS INTERNES
// ============================================================

function ecole_notifier(int $etabId, string $destinataireType, ?int $destinataireId, string $message, ?string $lien = null): void
{
    $pdo = db();
    $stmt = $pdo->prepare("
        INSERT INTO notifications (etablissement_id, destinataire_type, destinataire_id, message, lien, lu, created_at)
        VALUES (?, ?, ?, ?, ?, 0, ?)
    ");
    $stmt->execute([$etabId, $destinataireType, $destinataireId, $message, $lien, date('Y-m-d H:i:s')]);
}

function ecole_notifications_non_lues(int $etabId, string $destinataireType, ?int $destinataireId): int
{
    $pdo = db();
    if ($destinataireId !== null) {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE etablissement_id = ? AND destinataire_type = ? AND (destinataire_id IS NULL OR destinataire_id = ?) AND lu = 0");
        $stmt->execute([$etabId, $destinataireType, $destinataireId]);
    } else {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE etablissement_id = ? AND destinataire_type = ? AND lu = 0");
        $stmt->execute([$etabId, $destinataireType]);
    }
    return (int)$stmt->fetchColumn();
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

    $stmt = $pdo->prepare("SELECT COUNT(*) FROM eleves WHERE etablissement_id = ?");
    $stmt->execute([$etabId]);
    $nbEleves = (int)$stmt->fetchColumn();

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

    $stmtProf = $pdo->prepare("SELECT COUNT(*) FROM users WHERE etablissement_id = ? AND role IN ('PRF','PROF')");
    $stmtProf->execute([$etabId]);
    $nbProfs = (int)$stmtProf->fetchColumn();

    return [
        'nb_eleves' => $nbEleves,
        'encaisse_jour' => $encaisseJour,
        'encaisse_mois' => $encaisseMois,
        'absences_jour' => $absencesJour,
        'nb_profs' => $nbProfs,
    ];
}