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

    // Réglages globaux
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS settings (
            cle TEXT PRIMARY KEY,
            valeur TEXT
        );
    ");

    $stmt = $pdo->prepare("INSERT OR IGNORE INTO settings (cle, valeur) VALUES ('message_suspension_global', ?)");
    $stmt->execute(["Votre établissement est temporairement suspendu. Veuillez contacter l'administration."]);

    // ============================================================
    // TABLES PLATEFORME 2
    // ============================================================

    $cols = $pdo->query("PRAGMA table_info(classes)")->fetchAll();
    $hasFrais = false;
    foreach ($cols as $c) {
        if ($c['name'] === 'frais_mensuel') { $hasFrais = true; break; }
    }
    if (!$hasFrais) {
        $pdo->exec("ALTER TABLE classes ADD COLUMN frais_mensuel INTEGER NOT NULL DEFAULT 0");
    }

    $colsEl = $pdo->query("PRAGMA table_info(eleves)")->fetchAll();
    $existingCols = array_column($colsEl, 'name');
    $addEleveCols = [
        'date_naissance' => 'TEXT',
        'sexe' => 'TEXT',
        'classe_id' => 'INTEGER',
        'identifiant_eleve' => 'TEXT',
        'pin_eleve' => 'TEXT',
        'identifiant_parent' => 'TEXT',
        'pin_parent' => 'TEXT',
        'adresse' => 'TEXT',
        'contact_proche' => 'TEXT',
    ];
    foreach ($addEleveCols as $col => $type) {
        if (!in_array($col, $existingCols)) {
            $pdo->exec("ALTER TABLE eleves ADD COLUMN $col $type");
        }
    }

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

    // ============================================================
    // AJUSTEMENTS PLATEFORME 3
    // ============================================================

    // Contacts de l'établissement (carnet de contacts)
    $colsEtab3 = $pdo->query("PRAGMA table_info(etablissements)")->fetchAll();
    $etabCols3 = array_column($colsEtab3, 'name');
    if (!in_array('cachet_url', $etabCols3)) {
        $pdo->exec("ALTER TABLE etablissements ADD COLUMN cachet_url TEXT");
    }
    if (!in_array('email_contact', $etabCols3)) {
        $pdo->exec("ALTER TABLE etablissements ADD COLUMN email_contact TEXT");
    }
    if (!in_array('adresse_contact', $etabCols3)) {
        $pdo->exec("ALTER TABLE etablissements ADD COLUMN adresse_contact TEXT");
    }

    // Mode support (masquage des données confidentielles)
    $colsUsers3 = $pdo->query("PRAGMA table_info(users)")->fetchAll();
    $userCols3 = array_column($colsUsers3, 'name');
    if (!in_array('mode_support', $userCols3)) {
        $pdo->exec("ALTER TABLE users ADD COLUMN mode_support INTEGER NOT NULL DEFAULT 0");
    }

    // ============================================================
    // TABLES POUR LES AMÉLIORATIONS DES PLATEFORMES 1 ET 2
    // ============================================================

    // Publication d'informations filtrées (destinataires + classes)
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS publications (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            etablissement_id INTEGER NOT NULL,
            auteur_id INTEGER,
            titre TEXT NOT NULL,
            contenu TEXT NOT NULL,
            destinataires TEXT NOT NULL DEFAULT 'TOUS',
            classes_ids TEXT,
            cible_parent_only INTEGER NOT NULL DEFAULT 0,
            piece_jointe_url TEXT,
            publie_le TEXT NOT NULL,
            FOREIGN KEY (etablissement_id) REFERENCES etablissements(id)
        );
    ");

    // Justification des absences (soumise par élève/parent, validée par le prof)
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS justifications_absences (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            etablissement_id INTEGER NOT NULL,
            absence_id INTEGER NOT NULL,
            soumise_par TEXT NOT NULL,
            motif TEXT NOT NULL,
            statut TEXT NOT NULL DEFAULT 'EN_ATTENTE',
            traitee_par INTEGER,
            traitee_le TEXT,
            created_at TEXT NOT NULL,
            FOREIGN KEY (etablissement_id) REFERENCES etablissements(id),
            FOREIGN KEY (absence_id) REFERENCES absences(id)
        );
    ");

    // Cours annulés par les profs
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS cours_annules (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            etablissement_id INTEGER NOT NULL,
            emploi_du_temps_id INTEGER,
            prof_identifiant TEXT NOT NULL,
            date_cours TEXT NOT NULL,
            motif TEXT NOT NULL,
            created_at TEXT NOT NULL,
            FOREIGN KEY (etablissement_id) REFERENCES etablissements(id)
        );
    ");

    // Documents déposés (certificats admin, sujets profs)
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS documents (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            etablissement_id INTEGER NOT NULL,
            titre TEXT NOT NULL,
            fichier_url TEXT NOT NULL,
            type_document TEXT NOT NULL DEFAULT 'SCOLAIRE',
            visible_pour TEXT NOT NULL DEFAULT 'TOUS',
            classe_id INTEGER,
            eleve_id INTEGER,
            depose_par INTEGER,
            created_at TEXT NOT NULL,
            FOREIGN KEY (etablissement_id) REFERENCES etablissements(id)
        );
    ");

    // Périodes / semestres pour les bulletins
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS periodes (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            etablissement_id INTEGER NOT NULL,
            nom TEXT NOT NULL,
            annee_scolaire TEXT NOT NULL,
            active INTEGER NOT NULL DEFAULT 0,
            FOREIGN KEY (etablissement_id) REFERENCES etablissements(id)
        );
    ");

    // Notes avec période et publication (ajout de colonnes à notes)
    $colsNotes = $pdo->query("PRAGMA table_info(notes)")->fetchAll();
    $noteCols = array_column($colsNotes, 'name');
    if (!in_array('periode_id', $noteCols)) {
        $pdo->exec("ALTER TABLE notes ADD COLUMN periode_id INTEGER");
    }
    if (!in_array('publie', $noteCols)) {
        $pdo->exec("ALTER TABLE notes ADD COLUMN publie INTEGER NOT NULL DEFAULT 0");
    }
    if (!in_array('publie_par', $noteCols)) {
        $pdo->exec("ALTER TABLE notes ADD COLUMN publie_par INTEGER");
    }
    if (!in_array('date_publication', $noteCols)) {
        $pdo->exec("ALTER TABLE notes ADD COLUMN date_publication TEXT");
    }
    if (!in_array('appreciation', $noteCols)) {
        $pdo->exec("ALTER TABLE notes ADD COLUMN appreciation TEXT");
    }

    // Notifications internes (badge "2" sur le menu)
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS notifications (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            etablissement_id INTEGER NOT NULL,
            destinataire_type TEXT NOT NULL,
            destinataire_id INTEGER,
            message TEXT NOT NULL,
            lien TEXT,
            lu INTEGER NOT NULL DEFAULT 0,
            created_at TEXT NOT NULL
        );
    ");
}