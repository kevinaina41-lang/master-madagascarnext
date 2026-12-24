<?php
// p2/public/index.php
declare(strict_types=1);

require_once __DIR__ . '/../../app/Support.php';
require_once __DIR__ . '/../app/Auth2.php';

auth2_start_session();

$route = $_GET['r'] ?? 'dashboard';

// ============================================================
// ROUTE SUPPORT (depuis la Plateforme 3)
// ============================================================
if ($route === 'support') {
    $token = $_GET['token'] ?? '';
    if ($token !== '' && support_start_impersonation($token)) {
        header('Location: index.php?r=dashboard');
        exit;
    }
    // Token invalide ou expiré
    $_SESSION['p2_login_error'] = "Lien de support invalide ou expiré.";
    header('Location: index.php?r=login');
    exit;
}

// ============================================================
// ROUTES
// ============================================================
switch ($route) {
    case 'login':
        require __DIR__ . '/../views/login.php';
        break;

    case 'logout':
        // Si on était en mode support, on révoque le token et on nettoie
        if (function_exists('support_is_active') && support_is_active()) {
            support_end_impersonation();
        }
        auth2_logout();
        header('Location: index.php?r=login');
        exit;

    case 'dashboard':
        require __DIR__ . '/../views/dashboard.php';
        break;

    case 'eleves':
        require __DIR__ . '/../views/eleves.php';
        break;

    case 'import_eleves':
        require __DIR__ . '/../views/import_eleves.php';
        break;

    case 'ecolages':
        require __DIR__ . '/../views/ecolages.php';
        break;

    case 'notes':
        require __DIR__ . '/../views/notes.php';
        break;

    case 'bulletin':
        require __DIR__ . '/../views/bulletin.php';
        break;

    case 'surveillance':
        require __DIR__ . '/../views/surveillance.php';
        break;

    case 'justifications':
        require __DIR__ . '/../views/justifications.php';
        break;

    case 'publications':
        require __DIR__ . '/../views/publications.php';
        break;

    case 'parametres':
        require __DIR__ . '/../views/parametres.php';
        break;

    default:
        if (auth2_current_user()) {
            header('Location: index.php?r=dashboard');
        } else {
            header('Location: index.php?r=login');
        }
        exit;
}