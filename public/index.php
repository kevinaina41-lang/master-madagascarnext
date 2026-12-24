<?php
// public/index.php
// Point d'entrée unique de la Plateforme 3 (Master)

declare(strict_types=1);

// Chargement du .env
$envFile = __DIR__ . '/../.env';
if (is_file($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        if (str_starts_with(trim($line), '#')) continue;
        $parts = explode('=', $line, 2);
        if (count($parts) === 2) {
            putenv(trim($parts[0]) . '=' . trim($parts[1]));
        }
    }
}

require_once __DIR__ . '/../app/Database.php';
require_once __DIR__ . '/../app/Auth.php';
require_once __DIR__ . '/../app/Etablissement.php';

// ============================================================
// SERVIR LES FICHIERS STATIQUES (images uploadées)
// ============================================================
$uri = urldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));

// Si on demande un fichier dans /public/uploads/... on le sert directement
if (str_starts_with($uri, '/public/uploads/')) {
    $filePath = __DIR__ . '/..' . $uri;
    if (is_file($filePath)) {
        $mime = mime_content_type($filePath);
        header('Content-Type: ' . $mime);
        readfile($filePath);
        exit;
    }
}

auth_start_session();
auth_seed_super_admin(); // crée le SUPER_ADMIN au premier lancement si absent

$route = $_GET['r'] ?? 'login';

// ============================================================
// ROUTES API (pour P1 et P2)
// ============================================================
if ($route === 'api_etab') {
    header('Content-Type: application/json; charset=utf-8');
    $code = strtoupper(trim($_GET['code'] ?? ''));
    if (!preg_match('/^[A-Z]{3}$/', $code)) {
        http_response_code(400);
        echo json_encode(['error' => 'Code établissement invalide']);
        exit;
    }
    $etab = etab_find_by_code($code);
    if (!$etab) {
        http_response_code(404);
        echo json_encode(['error' => 'Établissement introuvable']);
        exit;
    }
    $isExpired = strtotime($etab['date_expiration'] . ' 23:59:59') < time();
    $isActive = ($etab['statut'] === 'ACTIF' && !$isExpired);
    $pdo = db();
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

// ============================================================
// ROUTES PAGES
// ============================================================
switch ($route) {
    case 'login':
        require __DIR__ . '/../views/login.php';
        break;

    case 'logout':
        auth_logout();
        header('Location: /?r=login');
        exit;

    case 'dashboard':
        require __DIR__ . '/../views/dashboard.php';
        break;

    case 'add_school':
        require __DIR__ . '/../views/add_school.php';
        break;

    case 'settings':
        require __DIR__ . '/../views/settings.php';
        break;

    default:
        http_response_code(404);
        echo '<!DOCTYPE html><html lang="fr"><head><meta charset="UTF-8"><title>Introuvable</title><link rel="stylesheet" href="/style.css"></head><body class="app-body"><div class="container"><div class="card"><h1>Page introuvable</h1><p class="muted">La page demandée n\'existe pas.</p><a class="btn btn-primary" href="/?r=dashboard">Retour au tableau de bord</a></div></div></body></html>';
        exit;
}

// ============================================================
// FONCTION UTILITAIRE : recherche d'un établissement par code
// ============================================================
function etab_find_by_code(string $code): ?array
{
    $pdo = db();
    $stmt = $pdo->prepare("SELECT * FROM etablissements WHERE code_court = ? LIMIT 1");
    $stmt->execute([strtoupper($code)]);
    $e = $stmt->fetch();
    return $e ?: null;
}