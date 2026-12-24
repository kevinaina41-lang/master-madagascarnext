<?php
// app/Support.php
// Gestion des sessions de support (impersonation temporaire et journalisée)

declare(strict_types=1);

require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/Auth.php';

/**
 * Crée une session de support temporaire (30 minutes) pour un établissement donné.
 * Retourne le token + l'URL de redirection vers la Plateforme 2.
 */
function support_open_session(int $superAdminId, int $etabId): array
{
    $pdo = db();
    $now = time();
    $token = bin2hex(random_bytes(32));
    $expiresAt = date('Y-m-d H:i:s', $now + 30 * 60);

    $stmt = $pdo->prepare("
        INSERT INTO support_sessions (super_admin_id, etablissement_id, token, expires_at, created_at)
        VALUES (?, ?, ?, ?, ?)
    ");
    $stmt->execute([
        $superAdminId,
        $etabId,
        $token,
        $expiresAt,
        date('Y-m-d H:i:s', $now),
    ]);

    // URL relative (fonctionne en local Codespaces et en production sur le même domaine)
    $redirectUrl = '/p2/public/index.php?r=support&token=' . urlencode($token);

    return [
        'token' => $token,
        'expires_at' => $expiresAt,
        'redirect_url' => $redirectUrl,
    ];
}

/**
 * Vérifie un token de support (utilisé côté Plateforme 2).
 * Retourne la session si valide, sinon null.
 */
function support_validate_token(string $token): ?array
{
    $pdo = db();
    $stmt = $pdo->prepare("
        SELECT * FROM support_sessions
        WHERE token = ? AND revoked_at IS NULL AND expires_at > ?
        LIMIT 1
    ");
    $stmt->execute([$token, date('Y-m-d H:i:s')]);
    $s = $stmt->fetch();
    return $s ?: null;
}

/**
 * Révoque une session de support (déconnexion du support).
 */
function support_revoke_session(string $token): void
{
    $pdo = db();
    $stmt = $pdo->prepare("UPDATE support_sessions SET revoked_at = ? WHERE token = ?");
    $stmt->execute([date('Y-m-d H:i:s'), $token]);
}

/**
 * Liste l'historique des sessions de support (pour audit).
 */
function support_history(int $limit = 50): array
{
    $pdo = db();
    $stmt = $pdo->prepare("
        SELECT s.*, e.nom AS etablissement_nom, u.identifiant AS super_admin_identifiant
        FROM support_sessions s
        JOIN etablissements e ON e.id = s.etablissement_id
        JOIN users u ON u.id = s.super_admin_id
        ORDER BY s.id DESC
        LIMIT ?
    ");
    $stmt->bindValue(1, $limit, PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetchAll();
}

/**
 * Retourne l'utilisateur ADMIN d'un établissement (pour l'impersonation).
 */
function support_target_admin(int $etabId): ?array
{
    $pdo = db();
    $stmt = $pdo->prepare("SELECT * FROM users WHERE etablissement_id = ? AND role = 'ADM' LIMIT 1");
    $stmt->execute([$etabId]);
    $u = $stmt->fetch();
    return $u ?: null;
}

// ============================================================
// CÔTÉ PLATEFORME 2 — DÉMARRAGE ET MASQUAGE EN MODE SUPPORT
// ============================================================

/**
 * À appeler dans p2/public/index.php quand on reçoit ?r=support&token=...
 * Démarre une session P2 en tant qu'ADM de l'école ciblée, avec le drapeau mode_support = 1.
 */
function support_start_impersonation(string $token): bool
{
    $sess = support_validate_token($token);
    if (!$sess) {
        return false;
    }

    $etabId = (int)$sess['etablissement_id'];
    $admin = support_target_admin($etabId);
    if (!$admin) {
        return false;
    }

    // Démarrer la session P2 (même nom que Auth2 pour être reconnu partout)
    if (session_status() !== PHP_SESSION_ACTIVE) {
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

    session_regenerate_id(true);
    $_SESSION['p2_user_id'] = (int)$admin['id'];
    $_SESSION['p2_etablissement_id'] = $etabId;
    $_SESSION['p2_role'] = 'ADM';
    $_SESSION['p2_identifiant'] = $admin['identifiant'];
    $_SESSION['p2_mode_support'] = true;
    $_SESSION['p2_support_token'] = $token;

    // Marquer le mode support dans la table users
    $pdo = db();
    $pdo->prepare("UPDATE users SET mode_support = 1 WHERE id = ?")->execute([$admin['id']]);

    return true;
}

/**
 * Indique si l'on est actuellement en session de support (masquage des données).
 */
function support_is_active(): bool
{
    return !empty($_SESSION['p2_mode_support']);
}

/**
 * Termine la session de support (déconnexion).
 */
function support_end_impersonation(): void
{
    if (!empty($_SESSION['p2_support_token'])) {
        support_revoke_session($_SESSION['p2_support_token']);
    }
    if (!empty($_SESSION['p2_user_id'])) {
        $pdo = db();
        $pdo->prepare("UPDATE users SET mode_support = 0 WHERE id = ?")->execute([$_SESSION['p2_user_id']]);
    }
    unset(
        $_SESSION['p2_user_id'],
        $_SESSION['p2_etablissement_id'],
        $_SESSION['p2_role'],
        $_SESSION['p2_identifiant'],
        $_SESSION['p2_mode_support'],
        $_SESSION['p2_support_token']
    );
}