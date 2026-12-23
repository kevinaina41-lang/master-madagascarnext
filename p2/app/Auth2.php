<?php
// p2/app/Auth2.php
// Authentification, isolation multi-écoles et liaison temps réel avec la Plateforme 3

declare(strict_types=1);

require_once __DIR__ . '/../../app/Database.php';

function auth2_start_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');

    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $secure,
        'httponly' => true,
        'samesite' => 'Strict',
    ]);

    session_name('P2_SESS');
    session_start();
}

function auth2_ip(): string
{
    return $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
}

function auth2_is_locked(string $identifiant): int
{
    $pdo = db();
    $stmt = $pdo->prepare("
        SELECT success, attempted_at FROM login_attempts
        WHERE identifiant = ?
        ORDER BY id DESC LIMIT 5
    ");
    $stmt->execute([$identifiant]);
    $rows = $stmt->fetchAll();

    if (count($rows) < 5) return 0;

    $allFailed = true;
    $lastFailTime = null;
    foreach ($rows as $r) {
        if ((int)$r['success'] === 1) { $allFailed = false; break; }
        if ($lastFailTime === null) $lastFailTime = strtotime($r['attempted_at']);
    }
    if (!$allFailed || $lastFailTime === null) return 0;

    $elapsed = time() - $lastFailTime;
    if ($elapsed < 15 * 60) {
        return (int)ceil((15 * 60 - $elapsed) / 60);
    }
    return 0;
}

function auth2_record_attempt(string $identifiant, bool $success): void
{
    $pdo = db();
    $stmt = $pdo->prepare("
        INSERT INTO login_attempts (identifiant, ip_address, attempted_at, success)
        VALUES (?, ?, ?, ?)
    ");
    $stmt->execute([$identifiant, auth2_ip(), date('Y-m-d H:i:s'), $success ? 1 : 0]);
}

/**
 * Vérifie en temps réel le statut de l'établissement (Liaison Plateforme 3).
 * Retourne null si OK, sinon le message de suspension à afficher.
 */
function auth2_check_etablissement(int $etabId): ?string
{
    $pdo = db();
    $stmt = $pdo->prepare("SELECT * FROM etablissements WHERE id = ? LIMIT 1");
    $stmt->execute([$etabId]);
    $etab = $stmt->fetch();
    if (!$etab) {
        return "Établissement introuvable.";
    }

    $isExpired = strtotime($etab['date_expiration'] . ' 23:59:59') < time();
    if ($etab['statut'] !== 'ACTIF' || $isExpired) {
        $msg = $etab['message_suspension'];
        if (!$msg) {
            $g = $pdo->query("SELECT valeur FROM settings WHERE cle = 'message_suspension_global'")->fetchColumn();
            $msg = $g ?: "Votre établissement est temporairement suspendu. Veuillez contacter l'administration.";
        }
        return $msg;
    }
    return null;
}

/**
 * Connexion d'un membre du personnel de l'école.
 */
function auth2_login(string $identifiant, string $password): array
{
    $identifiant = strtoupper(trim($identifiant));

    $locked = auth2_is_locked($identifiant);
    if ($locked > 0) {
        return ['error' => "Compte bloqué pendant encore $locked minute(s) suite à trop d'échecs."];
    }

    $pdo = db();
    $stmt = $pdo->prepare("SELECT * FROM users WHERE identifiant = ? AND actif = 1 LIMIT 1");
    $stmt->execute([$identifiant]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($password, $user['password_hash'])) {
        auth2_record_attempt($identifiant, false);
        return ['error' => 'Identifiant ou mot de passe incorrect.'];
    }

    // Interdiction du SUPER_ADMIN sur la Plateforme 2
    if ($user['role'] === 'SUPER_ADMIN' || empty($user['etablissement_id'])) {
        auth2_record_attempt($identifiant, false);
        return ['error' => 'Ce compte n\'est pas autorisé sur l\'espace Administration École.'];
    }

    // Les enseignants (PRF) n'ont PAS accès à la Plateforme 2 :
    // ils doivent utiliser le Portail Public (Plateforme 1).
    if ($user['role'] === 'PRF' || $user['role'] === 'PROF') {
        auth2_record_attempt($identifiant, false);
        return ['error' => "Accès refusé : les enseignants doivent se connecter sur le Portail Public (Plateforme 1), pas sur l'Espace Administration."];
    }

    // Rôles autorisés sur la Plateforme 2 uniquement
    if (!in_array($user['role'], ['ADM', 'CP', 'SP', 'SC'], true)) {
        auth2_record_attempt($identifiant, false);
        return ['error' => 'Rôle non autorisé sur l\'espace Administration École.'];
    }

    // Liaison obligatoire avec Plateforme 3 : vérification immédiate du statut
    $suspension = auth2_check_etablissement((int)$user['etablissement_id']);
    if ($suspension !== null) {
        auth2_record_attempt($identifiant, false);
        return ['error' => $suspension];
    }

    auth2_record_attempt($identifiant, true);
    session_regenerate_id(true);

    $_SESSION['p2_user_id'] = (int)$user['id'];
    $_SESSION['p2_etablissement_id'] = (int)$user['etablissement_id'];
    $_SESSION['p2_role'] = $user['role'];
    $_SESSION['p2_identifiant'] = $user['identifiant'];

    return ['user' => $user];
}

function auth2_logout(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
    }
    session_destroy();
}

/**
 * Retourne l'utilisateur connecté + vérifie le statut de l'école à CHAQUE requête.
 * Si l'école a été suspendue entre-temps depuis la Plateforme 3, déconnecte immédiatement.
 */
function auth2_current_user(bool $blockIfSuspended = true): ?array
{
    if (empty($_SESSION['p2_user_id'])) {
        return null;
    }

    $pdo = db();
    $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ? AND actif = 1 LIMIT 1");
    $stmt->execute([$_SESSION['p2_user_id']]);
    $user = $stmt->fetch();
    if (!$user) {
        auth2_logout();
        return null;
    }

    // Vérification supplémentaire : rôle toujours autorisé sur P2
    if (!in_array($user['role'], ['ADM', 'CP', 'SP', 'SC'], true)) {
        auth2_logout();
        return null;
    }

    if ($blockIfSuspended) {
        $suspension = auth2_check_etablissement((int)$user['etablissement_id']);
        if ($suspension !== null) {
            $_SESSION['p2_suspension_block'] = $suspension;
            unset($_SESSION['p2_user_id'], $_SESSION['p2_etablissement_id'], $_SESSION['p2_role'], $_SESSION['p2_identifiant']);
            return null;
        }
    }

    return $user;
}

function auth2_require(): array
{
    auth2_start_session();
    $user = auth2_current_user();
    if (!$user) {
        if (!empty($_SESSION['p2_suspension_block'])) {
            $msg = $_SESSION['p2_suspension_block'];
            unset($_SESSION['p2_suspension_block']);
            auth2_render_blocked_page($msg);
            exit;
        }
        header('Location: /p2/public/index.php?r=login');
        exit;
    }
    return $user;
}

/**
 * Récupère l'établissement de l'utilisateur connecté (nom, logo, cachet) depuis la Plateforme 3.
 */
function auth2_etablissement(int $etabId): array
{
    $pdo = db();
    $stmt = $pdo->prepare("SELECT * FROM etablissements WHERE id = ? LIMIT 1");
    $stmt->execute([$etabId]);
    return $stmt->fetch() ?: [];
}

/**
 * Retourne la bannière d'annonce globale active (publiée depuis la Plateforme 3).
 */
function auth2_global_announcement(): ?string
{
    $pdo = db();
    $row = $pdo->query("SELECT message, active FROM announcements ORDER BY id DESC LIMIT 1")->fetch();
    if ($row && (int)$row['active'] === 1 && trim($row['message']) !== '') {
        return $row['message'];
    }
    return null;
}

/**
 * Contrôle d'accès par poste (menu filtré et protection des routes).
 */
function auth2_role_allows(string $role, array $allowedRoles): bool
{
    return in_array($role, $allowedRoles, true);
}

/**
 * Enregistre une action dans le journal d'audit.
 */
function auth2_audit(int $etabId, ?int $userId, string $action, string $details = ''): void
{
    $pdo = db();
    $stmt = $pdo->prepare("
        INSERT INTO audit_logs (etablissement_id, user_id, action, details, created_at)
        VALUES (?, ?, ?, ?, ?)
    ");
    $stmt->execute([$etabId, $userId, $action, $details, date('Y-m-d H:i:s')]);
}

/**
 * Page de blocage instantané si l'école est suspendue.
 */
function auth2_render_blocked_page(string $message): void
{
    ?>
    <!DOCTYPE html>
    <html lang="fr">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Accès suspendu</title>
        <style>
            body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; background: #111; color: #fff; display: flex; align-items: center; justify-content: center; min-height: 100vh; margin: 0; padding: 24px; }
            .box { max-width: 460px; background: #1f1f1f; border: 1px solid #dc2626; border-radius: 14px; padding: 32px; text-align: center; }
            .badge { display: inline-block; width: 48px; height: 48px; line-height: 48px; border-radius: 12px; background: #dc2626; font-weight: 700; font-size: 22px; margin-bottom: 16px; }
            h1 { font-size: 20px; margin: 0 0 10px; }
            p { color: #d1d5db; font-size: 14px; line-height: 1.5; margin: 0; }
        </style>
    </head>
    <body>
        <div class="box">
            <div class="badge">!</div>
            <h1>Établissement suspendu</h1>
            <p><?= htmlspecialchars($message) ?></p>
        </div>
    </body>
    </html>
    <?php
}