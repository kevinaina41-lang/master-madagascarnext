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

    // ============================================================
    // TABLES PLATEFORME 2 (Espace Administration École)
    // ============================================================

    // Enrichissement de la table classes (frais mensuel)
    $cols = $pdo->query("PRAGMA table_info(classes)")->fetchAll();
    $hasFrais = false;
    foreach ($cols as $c) {
        if ($c['name'] === 'frais_mensuel') { $hasFrais = true; break; }
    }
    if (!$hasFrais) {
        $pdo->exec("ALTER TABLE classes ADD COLUMN frais_mensuel INTEGER NOT NULL DEFAULT 0");
    }

    // Enrichissement de la table eleves
    $colsEl = $pdo->query("PRAGMA table_info(eleves)")->fetchAll();
    $existingCols = array_column($colsEl, 'name');
    if (!in_array('date_naissance', $existingCols)) {
        $pdo->exec("ALTER TABLE eleves ADD COLUMN date_naissance TEXT");
    }
    if (!in_array('sexe', $existingCols)) {
        $pdo->exec("ALTER TABLE eleves ADD COLUMN sexe TEXT");
    }
    if (!in_array('classe_id', $existingCols)) {
        $pdo->exec("ALTER TABLE eleves ADD COLUMN classe_id INTEGER");
    }
    if (!in_array('identifiant_eleve', $existingCols)) {
        $pdo->exec("ALTER TABLE eleves ADD COLUMN identifiant_eleve TEXT");
    }
    if (!in_array('pin_eleve', $existingCols)) {
        $pdo->exec("ALTER TABLE eleves ADD COLUMN pin_eleve TEXT");
    }
    if (!in_array('identifiant_parent', $existingCols)) {
        $pdo->exec("ALTER TABLE eleves ADD COLUMN identifiant_parent TEXT");
    }
    if (!in_array('pin_parent', $existingCols)) {
        $pdo->exec("ALTER TABLE eleves ADD COLUMN pin_parent TEXT");
    }
    if (!in_array('adresse', $existingCols)) {
        $pdo->exec("ALTER TABLE eleves ADD COLUMN adresse TEXT");
    }
    if (!in_array('contact_proche', $existingCols)) {
        $pdo->exec("ALTER TABLE eleves ADD COLUMN contact_proche TEXT");
    }

    // Matières
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS matieres (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            etablissement_id INTEGER NOT NULL,
            classe_id INTEGER,
            nom TEXT NOT NULL,
            coefficient INTEGER NOT NULL DEFAULT 1,
            FOREIGN KEY (etablissement_id) REFERENCES etablissements(id),
            FOREIGN KEY (classe_id) REFERENCES classes(id)
        );
    ");

    // Écolages (paiements mensuels)
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS ecolages (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            etablissement_id INTEGER NOT NULL,
            eleve_id INTEGER NOT NULL,
            mois TEXT NOT NULL,
            annee_scolaire TEXT NOT NULL,
            montant INTEGER NOT NULL,
            mode_paiement TEXT NOT NULL,
            numero_recu TEXT NOT NULL,
            date_paiement TEXT NOT NULL,
            encaisse_par INTEGER NOT NULL,
            FOREIGN KEY (etablissement_id) REFERENCES etablissements(id),
            FOREIGN KEY (eleve_id) REFERENCES eleves(id),
            FOREIGN KEY (encaisse_par) REFERENCES users(id)
        );
    ");

    // Notes
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS notes (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            etablissement_id INTEGER NOT NULL,
            eleve_id INTEGER NOT NULL,
            matiere_id INTEGER NOT NULL,
            note REAL NOT NULL,
            type_eval TEXT NOT NULL,
            saisie_par INTEGER,
            date_saisie TEXT NOT NULL,
            FOREIGN KEY (etablissement_id) REFERENCES etablissements(id),
            FOREIGN KEY (eleve_id) REFERENCES eleves(id),
            FOREIGN KEY (matiere_id) REFERENCES matieres(id)
        );
    ");

    // Absences et retards élèves
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS absences (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            etablissement_id INTEGER NOT NULL,
            eleve_id INTEGER NOT NULL,
            type TEXT NOT NULL,
            date_absence TEXT NOT NULL,
            motif TEXT,
            enregistre_par INTEGER,
            FOREIGN KEY (etablissement_id) REFERENCES etablissements(id),
            FOREIGN KEY (eleve_id) REFERENCES eleves(id)
        );
    ");

    // Pointage des enseignants
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS pointage_profs (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            etablissement_id INTEGER NOT NULL,
            prof_identifiant TEXT NOT NULL,
            date_pointage TEXT NOT NULL,
            heure_arrivee TEXT,
            cours_assure TEXT,
            statut TEXT NOT NULL DEFAULT 'PRESENT',
            enregistre_par INTEGER,
            FOREIGN KEY (etablissement_id) REFERENCES etablissements(id)
        );
    ");

    // Emploi du temps
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS emploi_du_temps (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            etablissement_id INTEGER NOT NULL,
            classe_id INTEGER NOT NULL,
            jour TEXT NOT NULL,
            creneau TEXT NOT NULL,
            matiere TEXT NOT NULL,
            professeur TEXT,
            salle TEXT,
            FOREIGN KEY (etablissement_id) REFERENCES etablissements(id),
            FOREIGN KEY (classe_id) REFERENCES classes(id)
        );
    ");

    // Journal d'audit (anti-fraude)
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS audit_logs (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            etablissement_id INTEGER,
            user_id INTEGER,
            action TEXT NOT NULL,
            details TEXT,
            created_at TEXT NOT NULL
        );
    ");

    // Cachet numérique de l'école
    $colsEtab = $pdo->query("PRAGMA table_info(etablissements)")->fetchAll();
    $existingEtabCols = array_column($colsEtab, 'name');
    if (!in_array('cachet_url', $existingEtabCols)) {
        $pdo->exec("ALTER TABLE etablissements ADD COLUMN cachet_url TEXT");
    }
}