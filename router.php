<?php
// router.php — Permet de servir P3, P2 et P1 sur le même port
$uri = urldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));

// Si le fichier existe réellement (CSS, images, etc.), on le sert directement
if ($uri !== '/' && file_exists(__DIR__ . $uri)) {
    return false;
}

// Racine → Plateforme 3
if ($uri === '/' || $uri === '/index.php') {
    require __DIR__ . '/public/index.php';
    return true;
}

// Style de la P3
if ($uri === '/style.css') {
    header('Content-Type: text/css');
    readfile(__DIR__ . '/public/style.css');
    return true;
}

return false;