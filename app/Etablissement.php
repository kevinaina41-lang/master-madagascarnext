<?php
// app/Etablissement.php
// Gestion des établissements, statistiques et comptes directeurs

declare(strict_types=1);

require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/Auth.php';

// ============================================================
// UTILITAIRES AFFICHAGE CONFIDENTIEL (MODE SUPPORT)
// ============================================================

function mask_money(float|int $amount, bool $supportMode): string
{
    if ($supportMode) {
        return '•••••• Ar';
    }
    return number_format((float)$amount, 0, ',', ' ') . ' Ar';
}

function mask_text(?string $text, bool $supportMode, int $keep = 0): string
{
    if ($text === null || $text === '') return '—';
    if (!$supportMode) return $text;
    if ($keep <= 0) return '••••••';
    return mb_substr($text, 0, $keep) . '••••';
}

// ============================================================
// UPLOAD LOGO / CACHET PAR FICHIER
// ============================================================

function etab_upload_image(array $file, string $subdir = 'logos'): ?string
{
    if (empty($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
        return null;
    }
    $allowed = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'];
    $mime = mime_content_type($file['tmp_name']);
    if (!isset($allowed[$mime])) {
        return null;
    }
    $dir = dirname(__DIR__) . '/public/uploads/' . $subdir;
    if (!is_dir($dir)) {
        mkdir($dir, 0775, true);
    }
    $filename = $subdir . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $allowed[$mime];
    if (move_uploaded_file($file['tmp_name'], $dir . '/' . $filename)) {
        return '/public/uploads/' . $subdir . '/' . $filename;
    }
    return null;
}

// ============================================================
// LECTURE / CRÉATION / MISE À JOUR DES ÉTABLISSEMENTS
// ============================================================

function etab_all(): array
{
    $pdo = db();
    $sql = "
        SELECT e.*,
               (SELECT COUNT(*) FROM eleves el WHERE el.etablissement_id = e.id) AS nb_eleves,
               (SELECT identifiant FROM users u WHERE u.etablissement_id = e.id AND u.role = 'ADM' LIMIT 1) AS admin_identifiant
        FROM etablissements e
        ORDER BY e.created_at DESC
    ";
    return $pdo->query($sql)->fetchAll();
}

function etab_find(int $id): ?array
{
    $pdo = db();
    $stmt = $pdo->prepare("SELECT * FROM etablissements WHERE id = ? LIMIT 1");
    $stmt->execute([$id]);
    $e = $stmt->fetch();
    return $e ?: null;
}

function etab_generate_code_court(string $nom): string
{
    $pdo = db();
    $base = strtoupper(preg_replace('/[^A-Za-z]/', '', $nom));
    $base = $base !== '' ? $base : 'ECO';
    $code = substr($base, 0, 3);
    $i = 1;
    while (true) {
        $stmt = $pdo->prepare("SELECT id FROM etablissements WHERE code_court = ? LIMIT 1");
        $stmt->execute([$code]);
        if (!$stmt->fetch()) {
            return $code;
        }
        $code = substr($base, 0, 2) . $i;
        $i++;
    }
}

function etab_create(array $data): array
{
    $pdo = db();
    $now = date('Y-m-d H:i:s');

    $code = strtoupper(trim($data['code_court'] ?? ''));
    if (!preg_match('/^[A-Z]{3}$/', $code)) {
        $code = etab_generate_code_court($data['nom'] ?? 'ECO');
    }

    $stmt = $pdo->prepare("
        INSERT INTO etablissements (
            nom, code_court, logo_url, statut, date_expiration, message_suspension,
            ville, quartier, telephone, email_contact, adresse_contact, created_at, updated_at
        ) VALUES (?, ?, ?, 'ACTIF', ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");
    $stmt->execute([
        trim($data['nom']),
        $code,
        $data['logo_url'] ?? null,
        $data['date_expiration'],
        $data['message_suspension'] ?? null,
        $data['ville'] ?? null,
        $data['quartier'] ?? null,
        $data['telephone'] ?? null,
        $data['email_contact'] ?? null,
        $data['adresse_contact'] ?? null,
        $now,
        $now,
    ]);
    $etabId = (int)$pdo->lastInsertId();

    // Création du compte Directeur [CODE]-ADM-01
    $identifiant = $code . '-ADM-01';
    $initialPassword = 'Adm@' . strtoupper(bin2hex(random_bytes(3)));
    $hash = password_hash($initialPassword, PASSWORD_BCRYPT);

    $stmtUser = $pdo->prepare("
        INSERT INTO users (etablissement_id, identifiant, nom, password_hash, role, two_factor_active, actif, created_at, updated_at)
        VALUES (?, ?, ?, ?, 'ADM', 0, 1, ?, ?)
    ");
    $stmtUser->execute([
        $etabId,
        $identifiant,
        trim($data['nom_directeur'] ?? 'Directeur'),
        $hash,
        $now,
        $now,
    ]);

    // Transaction initiale si montant fourni
    if (!empty($data['montant_initial']) && (int)$data['montant_initial'] > 0) {
        etab_record_transaction($etabId, 'INSTALLATION', (int)$data['montant_initial'], $data['reference'] ?? null);
    }

    return [
        'etablissement_id' => $etabId,
        'code_court' => $code,
        'admin_identifiant' => $identifiant,
        'admin_password' => $initialPassword,
    ];
}

function etab_record_transaction(int $etabId, string $type, int $montant, ?string $reference = null): void
{
    $pdo = db();
    $stmt = $pdo->prepare("
        INSERT INTO transactions (etablissement_id, type, montant, date_paiement, reference, created_at)
        VALUES (?, ?, ?, ?, ?, ?)
    ");
    $stmt->execute([
        $etabId,
        $type,
        $montant,
        date('Y-m-d H:i:s'),
        $reference,
        date('Y-m-d H:i:s'),
    ]);
}

function etab_prolonger_30j(int $etabId, int $montantPaye = 0, ?string $reference = null): void
{
    $pdo = db();
    $etab = etab_find($etabId);
    if (!$etab) return;

    $currentExp = $etab['date_expiration'];
    $baseTime = strtotime($currentExp . ' 23:59:59');
    if ($baseTime < time()) {
        $baseTime = time();
    }
    $newExp = date('Y-m-d', $baseTime + 30 * 86400);

    $stmt = $pdo->prepare("UPDATE etablissements SET date_expiration = ?, statut = 'ACTIF', updated_at = ? WHERE id = ?");
    $stmt->execute([$newExp, date('Y-m-d H:i:s'), $etabId]);

    if ($montantPaye > 0) {
        etab_record_transaction($etabId, 'RENOUVELLEMENT', $montantPaye, $reference);
    }
}

function etab_toggle_statut(int $etabId): string
{
    $pdo = db();
    $etab = etab_find($etabId);
    if (!$etab) return 'ACTIF';
    $new = $etab['statut'] === 'ACTIF' ? 'SUSPENDU' : 'ACTIF';
    $stmt = $pdo->prepare("UPDATE etablissements SET statut = ?, updated_at = ? WHERE id = ?");
    $stmt->execute([$new, date('Y-m-d H:i:s'), $etabId]);
    return $new;
}

function etab_reset_admin_password(int $etabId): ?array
{
    $pdo = db();
    $etab = etab_find($etabId);
    if (!$etab) return null;

    $stmt = $pdo->prepare("SELECT * FROM users WHERE etablissement_id = ? AND role = 'ADM' LIMIT 1");
    $stmt->execute([$etabId]);
    $adm = $stmt->fetch();
    if (!$adm) return null;

    $newPass = 'Adm@' . strtoupper(bin2hex(random_bytes(3)));
    $hash = password_hash($newPass, PASSWORD_BCRYPT);
    $upd = $pdo->prepare("UPDATE users SET password_hash = ?, updated_at = ? WHERE id = ?");
    $upd->execute([$hash, date('Y-m-d H:i:s'), $adm['id']]);

    return ['identifiant' => $adm['identifiant'], 'password' => $newPass];
}

function etab_update_infos(int $etabId, array $data): void
{
    $pdo = db();
    $etab = etab_find($etabId);
    if (!$etab) return;

    $stmt = $pdo->prepare("
        UPDATE etablissements
        SET nom = ?, logo_url = ?, cachet_url = ?, ville = ?, quartier = ?, telephone = ?,
            email_contact = ?, adresse_contact = ?, updated_at = ?
        WHERE id = ?
    ");
    $stmt->execute([
        trim($data['nom'] ?? $etab['nom']),
        $data['logo_url'] ?? $etab['logo_url'],
        $data['cachet_url'] ?? ($etab['cachet_url'] ?? null),
        $data['ville'] ?? $etab['ville'],
        $data['quartier'] ?? $etab['quartier'],
        $data['telephone'] ?? $etab['telephone'],
        $data['email_contact'] ?? ($etab['email_contact'] ?? null),
        $data['adresse_contact'] ?? ($etab['adresse_contact'] ?? null),
        date('Y-m-d H:i:s'),
        $etabId,
    ]);
}

// ============================================================
// SUPPRESSION ET RÉINITIALISATION PROTÉGÉES (MOT DE PASSE SUPER_ADMIN)
// ============================================================

function etab_verify_super_admin_password(string $password, int $superAdminId): bool
{
    $pdo = db();
    $stmt = $pdo->prepare("SELECT password_hash FROM users WHERE id = ? AND role = 'SUPER_ADMIN' LIMIT 1");
    $stmt->execute([$superAdminId]);
    $hash = $stmt->fetchColumn();
    return $hash && password_verify($password, $hash);
}

function etab_delete_with_password(int $etabId, string $superAdminPassword, int $superAdminId): bool
{
    if (!etab_verify_super_admin_password($superAdminPassword, $superAdminId)) {
        return false;
    }

    $pdo = db();
    $pdo->beginTransaction();
    try {
        // Supprimer d'abord les tables dépendantes
        $tables = [
            'notifications', 'justifications_absences', 'cours_annules', 'documents',
            'publications', 'notes', 'ecolages', 'absences', 'pointage_profs',
            'emploi_du_temps', 'matieres', 'eleves', 'classes', 'transactions',
            'support_sessions', 'audit_logs'
        ];
        foreach ($tables as $t) {
            $pdo->prepare("DELETE FROM $t WHERE etablissement_id = ?")->execute([$etabId]);
        }
        $pdo->prepare("DELETE FROM users WHERE etablissement_id = ?")->execute([$etabId]);
        $pdo->prepare("DELETE FROM etablissements WHERE id = ?")->execute([$etabId]);

        $pdo->commit();
        return true;
    } catch (Throwable $e) {
        $pdo->rollBack();
        return false;
    }
}

function etab_reset_revenues_with_password(string $superAdminPassword, int $superAdminId): bool
{
    if (!etab_verify_super_admin_password($superAdminPassword, $superAdminId)) {
        return false;
    }
    $pdo = db();
    $pdo->exec("DELETE FROM transactions");
    return true;
}

// ============================================================
// STATISTIQUES TABLEAU DE BORD
// ============================================================

function etab_stats(): array
{
    $pdo = db();

    $ecolesActives = (int)$pdo->query("SELECT COUNT(*) as c FROM etablissements WHERE statut = 'ACTIF'")->fetch()['c'];

    $utilisateurs = (int)$pdo->query("SELECT COUNT(*) as c FROM users WHERE role != 'SUPER_ADMIN'")->fetch()['c'];

    $revenusMois = (int)$pdo->query("
        SELECT COALESCE(SUM(montant), 0) as s FROM transactions
        WHERE strftime('%Y-%m', date_paiement) = strftime('%Y-%m', 'now')
    ")->fetch()['s'];

    $revenusTotal = (int)$pdo->query("SELECT COALESCE(SUM(montant), 0) as s FROM transactions")->fetch()['s'];

    $seuil = date('Y-m-d', time() + 5 * 86400);
    $stmt = $pdo->prepare("
        SELECT COUNT(*) as c FROM etablissements
        WHERE statut = 'SUSPENDU' OR date_expiration <= ?
    ");
    $stmt->execute([$seuil]);
    $alertes = (int)$stmt->fetch()['c'];

    return [
        'ecoles_actives' => $ecolesActives,
        'utilisateurs_total' => $utilisateurs,
        'revenus_mois' => $revenusMois,
        'revenus_total' => $revenusTotal,
        'alertes_expiration' => $alertes,
    ];
}