<?php
// router.php — Permet de servir P3 et P2 sur le même port et de trouver les CSS

$uri = urldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));

// Racine → Plateforme 3
if ($uri === '/' || $uri === '/index.php') {
    require __DIR__ . '/public/index.php';
    return true;
}

// Si on demande /style.css (P3), on le sert depuis /public/style.css
if ($uri === '/style.css') {
    header('Content-Type: text/css');
    readfile(__DIR__ . '/public/style.css');
    return true;
}

// Fichiers réels (images, etc.)
if ($uri !== '/' && file_exists(__DIR__ . $uri)) {
    return false;
}

return false;