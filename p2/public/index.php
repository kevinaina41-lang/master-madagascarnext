<?php
// p2/public/index.php
declare(strict_types=1);

require_once __DIR__ . '/../app/Auth2.php';

auth2_start_session();

$route = $_GET['r'] ?? 'dashboard';

switch ($route) {
    case 'login':
        require __DIR__ . '/../views/login.php';
        break;

    case 'logout':
        auth2_logout();
        header('Location: index.php?r=login');
        exit;

    case 'dashboard':
        require __DIR__ . '/../views/dashboard.php';
        break;

    case 'eleves':
        require __DIR__ . '/../views/eleves.php';
        break;

    case 'ecolages':
        require __DIR__ . '/../views/ecolages.php';
        break;

    case 'notes':
        require __DIR__ . '/../views/notes.php';
        break;

    case 'surveillance':
        require __DIR__ . '/../views/surveillance.php';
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