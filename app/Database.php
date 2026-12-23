<?php
// app/Database.php
// Connexion SQLite + création automatique des tables (noyau partagé des 3 plateformes)

declare(strict_types=1);

function db(): PDO
{
    static $pdo = null;
    if ($pdo !== null) {
        return $pdo;
    }

    $dir = dirname(__DIR__) . '/storage';
    if (!is_dir($dir)) {
        mkdir($dir, 0775, true);
    }
    $file = $dir . '/database.sqlite';

    $pdo = new PDO('sqlite:' . $file, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    $pdo->exec('PRAGMA foreign_keys = ON;');
    db_init_schema($pdo);

    return $pdo;
}

function db_init_schema(PDO $pdo): void
{
    // Table centrale : établissements (noyau de liaison des 3 plateformes)
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS etablissements (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            nom TEXT NOT NULL,
            code_court TEXT NOT NULL UNIQUE,
            logo_url TEXT,
            statut TEXT NOT NULL DEFAULT 'ACTIF',
            date_expiration TEXT NOT NULL,
            message_suspension TEXT,
            ville TEXT,
            quartier TEXT,
            telephone TEXT,
            created_at TEXT NOT NULL,
            updated_at TEXT NOT NULL
        );
    ");

    // Utilisateurs (SUPER_ADMIN + comptes écoles)
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS users (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            etablissement_id INTEGER,
            identifiant TEXT NOT NULL UNIQUE,
            nom TEXT NOT NULL,
            password_hash TEXT NOT NULL,
            role TEXT NOT NULL,
            two_factor_active INTEGER NOT NULL DEFAULT 0,
            totp_secret TEXT,
            recovery_codes TEXT,
            actif INTEGER NOT NULL DEFAULT 1,
            created_at TEXT NOT NULL,
            updated_at TEXT NOT NULL,
            FOREIGN KEY (etablissement_id) REFERENCES etablissements(id)
        );
    ");

    // Anti-brute force
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS login_attempts (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            identifiant TEXT NOT NULL,
            ip_address TEXT,
            attempted_at TEXT NOT NULL,
            success INTEGER NOT NULL DEFAULT 0
        );
    ");

    // Journal financier
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS transactions (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            etablissement_id INTEGER NOT NULL,
            type TEXT NOT NULL,
            montant INTEGER NOT NULL,
            date_paiement TEXT NOT NULL,
            reference TEXT,
            created_at TEXT NOT NULL,
            FOREIGN KEY (etablissement_id) REFERENCES etablissements(id)
        );
    ");

    // Mode support (impersonation journalisée)
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS support_sessions (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            super_admin_id INTEGER NOT NULL,
            etablissement_id INTEGER NOT NULL,
            token TEXT NOT NULL UNIQUE,
            expires_at TEXT NOT NULL,
            revoked_at TEXT,
            created_at TEXT NOT NULL,
            FOREIGN KEY (super_admin_id) REFERENCES users(id),
            FOREIGN KEY (etablissement_id) REFERENCES etablissements(id)
        );
    ");

    // Bannière d'annonce globale
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS announcements (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            message TEXT NOT NULL,
            active INTEGER NOT NULL DEFAULT 0,
            created_at TEXT NOT NULL,
            updated_at TEXT NOT NULL
        );
    ");

    // Tables satellites minimales (pour les tests de liaison P1/P2)
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS eleves (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            etablissement_id INTEGER NOT NULL,
            nom TEXT NOT NULL,
            prenom TEXT,
            created_at TEXT NOT NULL,
            FOREIGN KEY (etablissement_id) REFERENCES etablissements(id)
        );
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS classes (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            etablissement_id INTEGER NOT NULL,
            nom TEXT NOT NULL,
            FOREIGN KEY (etablissement_id) REFERENCES etablissements(id)
        );
    ");

    // Réglages globaux (message de suspension par défaut, etc.)
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS settings (
            cle TEXT PRIMARY KEY,
            valeur TEXT
        );
    ");

    // Valeur par défaut du message de suspension
    $stmt = $pdo->prepare("INSERT OR IGNORE INTO settings (cle, valeur) VALUES ('message_suspension_global', ?)");
    $stmt->execute(["Votre établissement est temporairement suspendu. Veuillez contacter l'administration."]);
}