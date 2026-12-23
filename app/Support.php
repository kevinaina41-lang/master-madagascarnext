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

    // Lien vers l'espace admin de la Plateforme 2 (à adapter selon l'URL réelle de P2)
    $p2Url = getenv('P2_URL') ?: 'https://admin.madagascarnext.mg';
    $redirectUrl = rtrim($p2Url, '/') . '/support-login?token=' . urlencode($token);

    return [
        'token' => $token,
        'expires_at' => $expiresAt,
        'redirect_url' => $redirectUrl,
    ];
}

/**
 * Vérifie un token de support (utilisé côté Plateforme 2 plus tard).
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