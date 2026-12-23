<?php
// app/Auth.php
// Gestion de l'authentification, hachage bcrypt, cookies sécurisés, anti-brute force

declare(strict_types=1);

require_once __DIR__ . '/Database.php';

function auth_start_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    // Détection HTTPS (en local/Codespaces, on assouplit Secure si HTTP)
    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');

    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $secure,
        'httponly' => true,
        'samesite' => 'Strict',
    ]);

    session_name('MASTER_SESS');
    session_start();
}

function auth_ip(): string
{
    return $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
}

/**
 * Vérifie si l'identifiant est bloqué (5 échecs consécutifs dans les 15 dernières minutes)
 * Retourne le nombre de minutes restantes de blocage, ou 0 si non bloqué.
 */
function auth_is_locked(string $identifiant): int
{
    $pdo = db();
    $since = date('Y-m-d H:i:s', time() - 15 * 60);

    // On regarde les 5 dernières tentatives pour cet identifiant
    $stmt = $pdo->prepare("
        SELECT success, attempted_at FROM login_attempts
        WHERE identifiant = ?
        ORDER BY id DESC LIMIT 5
    ");
    $stmt->execute([$identifiant]);
    $rows = $stmt->fetchAll();

    if (count($rows) < 5) {
        return 0;
    }

    // Si les 5 dernières sont toutes des échecs ET dans la fenêtre de 15 min
    $allFailed = true;
    $lastFailTime = null;
    foreach ($rows as $r) {
        if ((int)$r['success'] === 1) {
            $allFailed = false;
            break;
        }
        if ($lastFailTime === null) {
            $lastFailTime = strtotime($r['attempted_at']);
        }
    }

    if (!$allFailed || $lastFailTime === null) {
        return 0;
    }

    $elapsed = time() - $lastFailTime;
    if ($elapsed < 15 * 60) {
        return (int)ceil((15 * 60 - $elapsed) / 60);
    }

    return 0;
}

function auth_record_attempt(string $identifiant, bool $success): void
{
    $pdo = db();
    $stmt = $pdo->prepare("
        INSERT INTO login_attempts (identifiant, ip_address, attempted_at, success)
        VALUES (?, ?, ?, ?)
    ");
    $stmt->execute([
        $identifiant,
        auth_ip(),
        date('Y-m-d H:i:s'),
        $success ? 1 : 0,
    ]);
}

/**
 * Étape 1 : vérifie identifiant + mot de passe.
 * Retourne l'utilisateur si OK (mais SANS ouvrir la session complète si 2FA activé).
 * Retourne ['error' => ...] si échec.
 */
function auth_check_password(string $identifiant, string $password): array
{
    $locked = auth_is_locked($identifiant);
    if ($locked > 0) {
        return ['error' => "Compte bloqué pendant encore $locked minute(s) suite à trop d'échecs."];
    }

    $pdo = db();
    $stmt = $pdo->prepare("SELECT * FROM users WHERE identifiant = ? AND actif = 1 LIMIT 1");
    $stmt->execute([$identifiant]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($password, $user['password_hash'])) {
        auth_record_attempt($identifiant, false);
        return ['error' => 'Identifiant ou mot de passe incorrect.'];
    }

    // Vérification du statut de l'établissement (sauf SUPER_ADMIN)
    if (!empty($user['etablissement_id'])) {
        $stmt2 = $pdo->prepare("SELECT * FROM etablissements WHERE id = ? LIMIT 1");
        $stmt2->execute([$user['etablissement_id']]);
        $etab = $stmt2->fetch();
        if (!$etab) {
            auth_record_attempt($identifiant, false);
            return ['error' => 'Établissement introuvable.'];
        }
        $isExpired = strtotime($etab['date_expiration'] . ' 23:59:59') < time();
        if ($etab['statut'] !== 'ACTIF' || $isExpired) {
            auth_record_attempt($identifiant, false);
            $msg = $etab['message_suspension'] ?: "Votre établissement est suspendu ou expiré.";
            return ['error' => $msg];
        }
    }

    auth_record_attempt($identifiant, true);

    // Si 2FA activé → on stocke temporairement l'utilisateur en session "pending"
    if ((int)$user['two_factor_active'] === 1) {
        $_SESSION['pending_user_id'] = (int)$user['id'];
        $_SESSION['pending_started_at'] = time();
        return ['need_2fa' => true];
    }

    // Sinon, connexion directe
    auth_login_user($user);
    return ['user' => $user];
}

function auth_login_user(array $user): void
{
    session_regenerate_id(true);
    $_SESSION['user_id'] = (int)$user['id'];
    $_SESSION['role'] = $user['role'];
    $_SESSION['etablissement_id'] = $user['etablissement_id'] ? (int)$user['etablissement_id'] : null;
    $_SESSION['identifiant'] = $user['identifiant'];
    unset($_SESSION['pending_user_id'], $_SESSION['pending_started_at']);
}

function auth_logout(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
    }
    session_destroy();
}

function auth_current_user(): ?array
{
    if (empty($_SESSION['user_id'])) {
        return null;
    }
    $pdo = db();
    $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ? AND actif = 1 LIMIT 1");
    $stmt->execute([$_SESSION['user_id']]);
    $u = $stmt->fetch();
    return $u ?: null;
}

function auth_require_super_admin(): array
{
    auth_start_session();
    $user = auth_current_user();
    if (!$user || $user['role'] !== 'SUPER_ADMIN') {
        header('Location: /?r=login');
        exit;
    }
    return $user;
}

/**
 * Crée le compte SUPER_ADMIN unique si aucun SUPER_ADMIN n'existe.
 * À appeler une seule fois (au premier lancement).
 */
function auth_seed_super_admin(): ?array
{
    $pdo = db();
    $stmt = $pdo->query("SELECT COUNT(*) as c FROM users WHERE role = 'SUPER_ADMIN'");
    $count = (int)$stmt->fetch()['c'];
    if ($count > 0) {
        return null;
    }

    $identifiant = 'superadmin';
    $password = 'ChangeMe!2026'; // mot de passe initial temporaire
    $hash = password_hash($password, PASSWORD_BCRYPT);
    $now = date('Y-m-d H:i:s');

    $stmt = $pdo->prepare("
        INSERT INTO users (etablissement_id, identifiant, nom, password_hash, role, two_factor_active, actif, created_at, updated_at)
        VALUES (NULL, ?, ?, ?, 'SUPER_ADMIN', 0, 1, ?, ?)
    ");
    $stmt->execute([$identifiant, 'Super Administrateur', $hash, $now, $now]);

    return ['identifiant' => $identifiant, 'password' => $password];
}