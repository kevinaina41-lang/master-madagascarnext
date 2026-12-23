<?php
// public/index.php
// Point d'entrée unique de la Plateforme 3 (Master)

declare(strict_types=1);

require_once __DIR__ . '/../app/Database.php';
require_once __DIR__ . '/../app/Auth.php';

auth_start_session();
auth_seed_super_admin(); // crée le SUPER_ADMIN au premier lancement si absent

$route = $_GET['r'] ?? 'login';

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
        header('Location: /?r=login');
        exit;
}