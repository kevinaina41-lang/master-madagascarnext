<?php
// p1/app/Auth1.php
// Authentification et logique du Portail Public (Élèves, Parents, Enseignants)

declare(strict_types=1);

require_once __DIR__ . '/../../app/Database.php';

function auth1_start_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) return;
    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    session_set_cookie_params(['lifetime'=>0,'path'=>'/','secure'=>$secure,'httponly'=>true,'samesite'=>'Strict']);
    session_name('P1_SESS');
    session_start();
}

function auth1_ip(): string { return $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'; }

function auth1_is_locked(string $identifiant): int
{
    $pdo = db();
    $stmt = $pdo->prepare("SELECT success, attempted_at FROM login_attempts WHERE identifiant = ? ORDER BY id DESC LIMIT 5");
    $stmt->execute([$identifiant]);
    $rows = $stmt->fetchAll();
    if (count($rows) < 5) return 0;
    $allFailed = true; $lastFailTime = null;
    foreach ($rows as $r) {
        if ((int)$r['success'] === 1) { $allFailed = false; break; }
        if ($lastFailTime === null) $lastFailTime = strtotime($r['attempted_at']);
    }
    if (!$allFailed || $lastFailTime === null) return 0;
    $elapsed = time() - $lastFailTime;
    return ($elapsed < 15 * 60) ? (int)ceil((15 * 60 - $elapsed) / 60) : 0;
}

function auth1_record_attempt(string $identifiant, bool $success): void
{
    $pdo = db();
    $pdo->prepare("INSERT INTO login_attempts (identifiant, ip_address, attempted_at, success) VALUES (?, ?, ?, ?)")
        ->execute([$identifiant, auth1_ip(), date('Y-m-d H:i:s'), $success ? 1 : 0]);
}

function auth1_check_etablissement(int $etabId): ?string
{
    $pdo = db();
    $stmt = $pdo->prepare("SELECT * FROM etablissements WHERE id = ? LIMIT 1");
    $stmt->execute([$etabId]);
    $etab = $stmt->fetch();
    if (!$etab) return "Établissement introuvable.";
    $isExpired = strtotime($etab['date_expiration'] . ' 23:59:59') < time();
    if ($etab['statut'] !== 'ACTIF' || $isExpired) {
        $msg = $etab['message_suspension'];
        if (!$msg) { $g = $pdo->query("SELECT valeur FROM settings WHERE cle = 'message_suspension_global'")->fetchColumn(); $msg = $g ?: "Votre établissement est temporairement suspendu."; }
        return $msg;
    }
    return null;
}

function auth1_password_est_fort(string $mdp): bool
{
    return strlen($mdp) >= 8
        && preg_match('/[A-Z]/', $mdp)
        && preg_match('/[a-z]/', $mdp)
        && preg_match('/[0-9]/', $mdp);
}

function auth1_login_eleve_ou_parent(string $identifiant, string $pin): array
{
    $identifiant = strtoupper(trim($identifiant));
    $locked = auth1_is_locked($identifiant);
    if ($locked > 0) return ['error' => "Compte bloqué pendant encore $locked minute(s)."];
    if (!preg_match('/^\d{4}$/', $pin)) return ['error' => "Le code PIN doit contenir 4 chiffres."];

    $pdo = db();
    $stmt = $pdo->prepare("SELECT * FROM eleves WHERE identifiant_eleve = ? OR identifiant_parent = ? LIMIT 1");
    $stmt->execute([$identifiant, $identifiant]);
    $eleve = $stmt->fetch();
    if (!$eleve) { auth1_record_attempt($identifiant, false); return ['error' => 'Identifiant ou code PIN incorrect.']; }

    $isEleve = (strtoupper((string)$eleve['identifiant_eleve']) === $identifiant);
    $storedPin = $isEleve ? $eleve['pin_eleve'] : $eleve['pin_parent'];
    if (!hash_equals((string)$storedPin, $pin)) { auth1_record_attempt($identifiant, false); return ['error' => 'Identifiant ou code PIN incorrect.']; }

    $etabId = (int)$eleve['etablissement_id'];
    $suspension = auth1_check_etablissement($etabId);
    if ($suspension !== null) { auth1_record_attempt($identifiant, false); return ['error' => $suspension]; }

    auth1_record_attempt($identifiant, true);
    session_regenerate_id(true);
    $_SESSION['p1_role'] = $isEleve ? 'ELEVE' : 'PARENT';
    $_SESSION['p1_identifiant'] = $identifiant;
    $_SESSION['p1_etablissement_id'] = $etabId;
    $_SESSION['p1_eleve_id'] = (int)$eleve['id'];
    return ['role' => $_SESSION['p1_role'], 'eleve' => $eleve];
}

function auth1_login_eleve_ou_parent_mdp(string $identifiant, string $password): array
{
    $identifiant = strtoupper(trim($identifiant));
    $locked = auth1_is_locked($identifiant);
    if ($locked > 0) return ['error' => "Compte bloqué pendant encore $locked minute(s)."];

    $pdo = db();
    $stmt = $pdo->prepare("SELECT * FROM eleves WHERE identifiant_eleve = ? OR identifiant_parent = ? LIMIT 1");
    $stmt->execute([$identifiant, $identifiant]);
    $eleve = $stmt->fetch();
    if (!$eleve || empty($eleve['mot_de_passe_hash']) || !password_verify($password, $eleve['mot_de_passe_hash'])) {
        auth1_record_attempt($identifiant, false);
        return ['error' => 'Identifiant ou mot de passe incorrect.'];
    }

    $isEleve = (strtoupper((string)$eleve['identifiant_eleve']) === $identifiant);
    $etabId = (int)$eleve['etablissement_id'];
    $suspension = auth1_check_etablissement($etabId);
    if ($suspension !== null) { auth1_record_attempt($identifiant, false); return ['error' => $suspension]; }

    auth1_record_attempt($identifiant, true);
    session_regenerate_id(true);
    $_SESSION['p1_role'] = $isEleve ? 'ELEVE' : 'PARENT';
    $_SESSION['p1_identifiant'] = $identifiant;
    $_SESSION['p1_etablissement_id'] = $etabId;
    $_SESSION['p1_eleve_id'] = (int)$eleve['id'];
    return ['role' => $_SESSION['p1_role'], 'eleve' => $eleve];
}

function auth1_login_prof(string $identifiant, string $password): array
{
    $identifiant = strtoupper(trim($identifiant));
    $locked = auth1_is_locked($identifiant);
    if ($locked > 0) return ['error' => "Compte bloqué pendant encore $locked minute(s)."];

    $pdo = db();
    $stmt = $pdo->prepare("SELECT * FROM users WHERE identifiant = ? AND actif = 1 LIMIT 1");
    $stmt->execute([$identifiant]);
    $user = $stmt->fetch();
    if (!$user || !password_verify($password, $user['password_hash'])) {
        auth1_record_attempt($identifiant, false);
        return ['error' => 'Identifiant ou mot de passe incorrect.'];
    }
    if (!in_array($user['role'], ['PRF','PROF'], true)) {
        auth1_record_attempt($identifiant, false);
        return ['error' => "Seuls les enseignants se connectent avec un mot de passe."];
    }
    $etabId = (int)$user['etablissement_id'];
    $suspension = auth1_check_etablissement($etabId);
    if ($suspension !== null) { auth1_record_attempt($identifiant, false); return ['error' => $suspension]; }

    auth1_record_attempt($identifiant, true);
    session_regenerate_id(true);
    $_SESSION['p1_role'] = 'PROF';
    $_SESSION['p1_user_id'] = (int)$user['id'];
    $_SESSION['p1_identifiant'] = $user['identifiant'];
    $_SESSION['p1_etablissement_id'] = $etabId;
    return ['role' => 'PROF', 'user' => $user];
}

function auth1_changer_mdp_eleve_ou_parent(int $eleveId, string $newPassword): bool
{
    if (!auth1_password_est_fort($newPassword)) return false;
    $hash = password_hash($newPassword, PASSWORD_BCRYPT);
    $pdo = db();
    $pdo->prepare("UPDATE eleves SET mot_de_passe_hash = ?, doit_changer_mdp = 0 WHERE id = ?")
        ->execute([$hash, $eleveId]);
    return true;
}

function auth1_logout(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
    }
    session_destroy();
}

function auth1_current(): ?array
{
    if (empty($_SESSION['p1_role']) || empty($_SESSION['p1_etablissement_id'])) return null;
    $suspension = auth1_check_etablissement((int)$_SESSION['p1_etablissement_id']);
    if ($suspension !== null) { $_SESSION['p1_suspension_block'] = $suspension; auth1_logout(); return null; }
    return [
        'role' => $_SESSION['p1_role'],
        'identifiant' => $_SESSION['p1_identifiant'] ?? '',
        'etablissement_id' => (int)$_SESSION['p1_etablissement_id'],
        'eleve_id' => $_SESSION['p1_eleve_id'] ?? null,
        'user_id' => $_SESSION['p1_user_id'] ?? null,
    ];
}

function auth1_require(): array
{
    auth1_start_session();
    $current = auth1_current();
    if (!$current) { header('Location: index.php?r=login'); exit; }
    return $current;
}

function auth1_etablissement(int $etabId): array
{
    $pdo = db();
    $stmt = $pdo->prepare("SELECT * FROM etablissements WHERE id = ? LIMIT 1");
    $stmt->execute([$etabId]);
    return $stmt->fetch() ?: [];
}

function auth1_global_announcement(): ?string
{
    $pdo = db();
    $row = $pdo->query("SELECT message, active FROM announcements ORDER BY id DESC LIMIT 1")->fetch();
    return ($row && (int)$row['active'] === 1 && trim($row['message']) !== '') ? $row['message'] : null;
}

function auth1_classes(int $etabId): array
{
    $pdo = db();
    $stmt = $pdo->prepare("SELECT * FROM classes WHERE etablissement_id = ? ORDER BY nom ASC");
    $stmt->execute([$etabId]);
    return $stmt->fetchAll();
}

function auth1_eleves_classe(int $etabId, int $classeId): array
{
    $pdo = db();
    $stmt = $pdo->prepare("SELECT * FROM eleves WHERE etablissement_id = ? AND classe_id = ? ORDER BY nom ASC");
    $stmt->execute([$etabId, $classeId]);
    return $stmt->fetchAll();
}

function auth1_emploi_classe(int $etabId, int $classeId): array
{
    $pdo = db();
    $stmt = $pdo->prepare("SELECT * FROM emploi_du_temps WHERE etablissement_id = ? AND classe_id = ? ORDER BY jour, creneau");
    $stmt->execute([$etabId, $classeId]);
    return $stmt->fetchAll();
}

function auth1_cours_annules(int $etabId, ?string $profIdentifiant = null): array
{
    $pdo = db();
    if ($profIdentifiant !== null) {
        $stmt = $pdo->prepare("SELECT * FROM cours_annules WHERE etablissement_id = ? AND prof_identifiant = ? ORDER BY date_cours DESC LIMIT 10");
        $stmt->execute([$etabId, $profIdentifiant]);
    } else {
        $stmt = $pdo->prepare("SELECT * FROM cours_annules WHERE etablissement_id = ? ORDER BY date_cours DESC LIMIT 10");
        $stmt->execute([$etabId]);
    }
    return $stmt->fetchAll();
}

function auth1_notes_publiees(int $etabId, int $eleveId): array
{
    $pdo = db();
    $stmt = $pdo->prepare("
        SELECT n.*, m.nom AS matiere_nom, m.coefficient
        FROM notes n JOIN matieres m ON m.id = n.matiere_id
        WHERE n.etablissement_id = ? AND n.eleve_id = ? AND n.publie = 1
        ORDER BY m.nom, n.date_saisie DESC
    ");
    $stmt->execute([$etabId, $eleveId]);
    return $stmt->fetchAll();
}

function auth1_matieres_classe(int $etabId, int $classeId): array
{
    $pdo = db();
    $stmt = $pdo->prepare("SELECT * FROM matieres WHERE etablissement_id = ? AND (classe_id = ? OR classe_id IS NULL) ORDER BY nom ASC");
    $stmt->execute([$etabId, $classeId]);
    return $stmt->fetchAll();
}

function auth1_bulletin_eleve(int $etabId, int $eleveId): ?array
{
    $pdo = db();
    $stmt = $pdo->prepare("SELECT el.*, c.nom AS classe_nom FROM eleves el LEFT JOIN classes c ON c.id = el.classe_id WHERE el.id = ? AND el.etablissement_id = ? LIMIT 1");
    $stmt->execute([$eleveId, $etabId]);
    $eleve = $stmt->fetch();
    if (!$eleve) return null;
    $classeId = (int)($eleve['classe_id'] ?? 0);
    $matieres = auth1_matieres_classe($etabId, $classeId);
    $totalPoints = 0; $totalCoef = 0; $detail = [];
    foreach ($matieres as $m) {
        $stmtM = $pdo->prepare("SELECT AVG(note) AS moy FROM notes WHERE etablissement_id = ? AND eleve_id = ? AND matiere_id = ? AND publie = 1");
        $stmtM->execute([$etabId, $eleveId, $m['id']]);
        $moy = $stmtM->fetchColumn();
        $moy = ($moy !== false && $moy !== null) ? (float)$moy : null;
        $detail[] = ['matiere'=>$m['nom'],'coefficient'=>(int)$m['coefficient'],'moyenne'=>$moy];
        if ($moy !== null) { $totalPoints += $moy * (int)$m['coefficient']; $totalCoef += (int)$m['coefficient']; }
    }
    $moyGen = $totalCoef > 0 ? round($totalPoints / $totalCoef, 2) : null;
    $mention = '—';
    if ($moyGen !== null) {
        if ($moyGen >= 16) $mention = 'Très Bien';
        elseif ($moyGen >= 14) $mention = 'Bien';
        elseif ($moyGen >= 12) $mention = 'Assez Bien';
        elseif ($moyGen >= 10) $mention = 'Passable';
        else $mention = 'Insuffisant';
    }
    return ['eleve'=>$eleve,'classe_nom'=>$eleve['classe_nom'] ?? '','detail'=>$detail,'moyenne_generale'=>$moyGen,'mention'=>$mention,'ecole'=>auth1_etablissement($etabId)];
}

function auth1_absences_eleve(int $etabId, int $eleveId): array
{
    $pdo = db();
    $stmt = $pdo->prepare("
        SELECT a.*, j.statut AS justif_statut, j.motif AS justif_motif
        FROM absences a LEFT JOIN justifications_absences j ON j.absence_id = a.id
        WHERE a.etablissement_id = ? AND a.eleve_id = ? ORDER BY a.date_absence DESC
    ");
    $stmt->execute([$etabId, $eleveId]);
    return $stmt->fetchAll();
}

function auth1_justifier_absence(int $etabId, int $absenceId, string $soumisePar, string $motif): void
{
    $pdo = db();
    $pdo->prepare("INSERT INTO justifications_absences (etablissement_id, absence_id, soumise_par, motif, statut, created_at) VALUES (?, ?, ?, ?, 'EN_ATTENTE', ?)")
        ->execute([$etabId, $absenceId, $soumisePar, trim($motif), date('Y-m-d H:i:s')]);
}

function auth1_publications_pour(int $etabId, string $role, ?int $classeId = null): array
{
    $pdo = db();
    $dest = ($role === 'PARENT' || $role === 'ELEVE') ? $role : 'PROFS';
    $sql = "SELECT * FROM publications WHERE etablissement_id = ? AND (destinataires = 'TOUS' OR destinataires LIKE ?)";
    $params = [$etabId, '%' . $dest . '%'];
    if ($role === 'ELEVE') $sql .= " AND cible_parent_only = 0";
    if ($classeId !== null) { $sql .= " AND (classes_ids IS NULL OR classes_ids = '' OR classes_ids LIKE ?)"; $params[] = '%' . $classeId . '%'; }
    $sql .= " ORDER BY id DESC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function auth1_notifications_non_lues(int $etabId, string $type): int
{
    $pdo = db();
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE etablissement_id = ? AND destinataire_type = ? AND lu = 0");
    $stmt->execute([$etabId, $type]);
    return (int)$stmt->fetchColumn();
}

function auth1_enregistrer_note(int $etabId, int $userId, int $eleveId, int $matiereId, float $note, string $typeEval, bool $publier = true): void
{
    $pdo = db();
    $now = date('Y-m-d H:i:s');
    $pdo->prepare("INSERT INTO notes (etablissement_id, eleve_id, matiere_id, note, type_eval, saisie_par, date_saisie, publie, publie_par, date_publication) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)")
        ->execute([$etabId, $eleveId, $matiereId, $note, $typeEval, $userId, $now, $publier ? 1 : 0, $publier ? $userId : null, $publier ? $now : null]);
}

function auth1_enregistrer_absence(int $etabId, int $userId, int $eleveId, string $type, ?string $motif = null): void
{
    $pdo = db();
    $pdo->prepare("INSERT INTO absences (etablissement_id, eleve_id, type, date_absence, motif, enregistre_par) VALUES (?, ?, ?, ?, ?, ?)")
        ->execute([$etabId, $eleveId, $type, date('Y-m-d'), $motif, $userId]);
}

function auth1_annuler_cours(int $etabId, string $profIdentifiant, int $edtId, string $motif): void
{
    $pdo = db();
    $pdo->prepare("INSERT INTO cours_annules (etablissement_id, emploi_du_temps_id, prof_identifiant, date_cours, motif, created_at) VALUES (?, ?, ?, ?, ?, ?)")
        ->execute([$etabId, $edtId, $profIdentifiant, date('Y-m-d'), trim($motif), date('Y-m-d H:i:s')]);
}
