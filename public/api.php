<?php
// public/api.php
// Endpoints JSON pour la liaison avec Plateforme 1 et Plateforme 2

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

require_once __DIR__ . '/../app/Database.php';
require_once __DIR__ . '/../app/Support.php';

$action = $_GET['action'] ?? '';

try {
    $pdo = db();

    // 1) Vérification du statut d'un établissement (interrupteur général + identité visuelle)
    // Exemple: /api.php?action=check&code=IPT
    if ($action === 'check') {
        $code = strtoupper(trim($_GET['code'] ?? ''));
        if (!preg_match('/^[A-Z]{3}$/', $code)) {
            http_response_code(400);
            echo json_encode(['error' => 'Code établissement invalide']);
            exit;
        }

        $stmt = $pdo->prepare("SELECT * FROM etablissements WHERE code_court = ? LIMIT 1");
        $stmt->execute([$code]);
        $etab = $stmt->fetch();

        if (!$etab) {
            http_response_code(404);
            echo json_encode(['error' => 'Établissement introuvable']);
            exit;
        }

        $isExpired = strtotime($etab['date_expiration'] . ' 23:59:59') < time();
        $isActive = ($etab['statut'] === 'ACTIF' && !$isExpired);

        $msgGlobal = $pdo->query("SELECT valeur FROM settings WHERE cle = 'message_suspension_global'")->fetchColumn();
        $message = $etab['message_suspension'] ?: ($msgGlobal ?: "Votre établissement est temporairement suspendu.");

        echo json_encode([
            'id' => (int)$etab['id'],
            'nom' => $etab['nom'],
            'code_court' => $etab['code_court'],
            'logo_url' => $etab['logo_url'],
            'statut' => $isActive ? 'ACTIF' : 'SUSPENDU',
            'date_expiration' => $etab['date_expiration'],
            'message_suspension' => $isActive ? null : $message,
        ]);
        exit;
    }

    // 2) Validation d'un token de support (impersonation)
    // Exemple: /api.php?action=support_validate&token=...
    if ($action === 'support_validate') {
        $token = trim($_GET['token'] ?? '');
        if ($token === '') {
            http_response_code(400);
            echo json_encode(['valid' => false, 'error' => 'Token manquant']);
            exit;
        }

        $session = support_validate_token($token);
        if (!$session) {
            http_response_code(403);
            echo json_encode(['valid' => false, 'error' => 'Token invalide ou expiré']);
            exit;
        }

        $admin = support_target_admin((int)$session['etablissement_id']);

        echo json_encode([
            'valid' => true,
            'etablissement_id' => (int)$session['etablissement_id'],
            'admin_identifiant' => $admin['identifiant'] ?? null,
            'expires_at' => $session['expires_at'],
        ]);
        exit;
    }

    // 3) Bannière d'annonce globale active (pour affichage sur P2)
    // Exemple: /api.php?action=announcement
    if ($action === 'announcement') {
        $row = $pdo->query("SELECT message, active FROM announcements ORDER BY id DESC LIMIT 1")->fetch();
        echo json_encode([
            'active' => $row ? (bool)$row['active'] : false,
            'message' => $row && $row['active'] ? $row['message'] : null,
        ]);
        exit;
    }

    http_response_code(400);
    echo json_encode(['error' => 'Action inconnue']);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Erreur serveur']);
}