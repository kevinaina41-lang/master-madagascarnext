<?php
// p1/public/index.php
// Routeur de la Plateforme 1 (Portail Public)

declare(strict_types=1);

require_once __DIR__ . '/../../app/Support.php';
require_once __DIR__ . '/../app/Auth1.php';

auth1_start_session();

$route = $_GET['r'] ?? 'login';

// Redirection si on est déjà connecté et qu'on va sur login
if ($route === 'login' && auth1_current()) {
    header('Location: index.php?r=accueil');
    exit;
}

switch ($route) {
    case 'login':
        require __DIR__ . '/../views/login.php';
        break;

    case 'logout':
        auth1_logout();
        header('Location: index.php?r=login');
        exit;

    case 'accueil':
        require __DIR__ . '/../views/accueil.php';
        break;

    case 'cours':
        require __DIR__ . '/../views/cours.php';
        break;

    case 'resultats':
        require __DIR__ . '/../views/resultats.php';
        break;

    case 'vie_scolaire':
        require __DIR__ . '/../views/vie_scolaire.php';
        break;

    case 'informations':
        require __DIR__ . '/../views/informations.php';
        break;

    case 'profil':
        require __DIR__ . '/../views/profil.php';
        break;

    case 'documents':
        require __DIR__ . '/../views/documents.php';
        break;

    default:
        if (auth1_current()) {
            header('Location: index.php?r=accueil');
        } else {
            header('Location: index.php?r=login');
        }
        exit;
}