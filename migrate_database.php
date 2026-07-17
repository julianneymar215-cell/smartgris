<?php declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/database.php';

echo "<h1>Database Migration & Check</h1>";

try {
    $pdo = getPDO();
    
    // Step 1: List of required tables
    $requiredTables = [
        'super_admin',
        'societes',
        'admins',
        'admin_action_logs',
        'utilisateurs',
        'employes',
        'contrats_employes',
        'pointages',
        'categories_produits',
        'produits',
        'mouvements_stock',
        'stationnaire_irrigations',
        'stationnaire_melanges',
        'taches'
    ];
    
    // Get existing tables
    $stmt = $pdo->query("SHOW TABLES");
    $existingTables = $stmt->fetchAll(PDO::FETCH_COLUMN);
    
    echo "<h2>Table Check:</h2>";
    foreach ($requiredTables as $table) {
        if (in_array($table, $existingTables)) {
            echo "<p style='color: green;'>✅ Table $table exists!</p>";
        } else {
            echo "<p style='color: orange;'>⚠️ Table $table is missing, creating it...</p>";
            createTable($pdo, $table);
        }
    }
    
    // Step 2: Check each table's required columns
    echo "<h2>Column Check:</h2>";
    
    // Check employes
    checkTableColumns($pdo, 'employes', [
        'numero_badge' => "VARCHAR(30) NULL",
        'salaire_horaire' => "DECIMAL(12,2) NULL",
        'cnss' => "VARCHAR(50) NULL",
        'situation_familiale' => "VARCHAR(50) NULL",
        'nombre_enfants' => "INT DEFAULT 0",
        'mode_paiement' => "VARCHAR(50) NULL",
        'niveau_scolaire' => "VARCHAR(100) NULL",
        'date_sortie' => "DATE NULL"
    ]);

    checkTableColumns($pdo, 'contrats_employes', [
        'pdf_path' => "VARCHAR(255) NULL"
    ]);

    checkTableColumns($pdo, 'admin_action_logs', [
        'user_id' => "INT UNSIGNED NULL",
        'user_nom' => "VARCHAR(100) NULL",
        'user_role' => "VARCHAR(50) NULL"
    ]);

    checkTableColumns($pdo, 'stationnaire_irrigations', [
        'serre' => "VARCHAR(120) NULL",
        'secteur' => "VARCHAR(120) NULL",
        'irrigation_numero' => "VARCHAR(50) NULL",
        'ec' => "DECIMAL(8,2) NOT NULL DEFAULT 0.00",
        'ph' => "DECIMAL(8,2) NOT NULL DEFAULT 0.00",
        'apport' => "DECIMAL(12,2) NOT NULL DEFAULT 0.00",
        'drainage' => "DECIMAL(12,2) NOT NULL DEFAULT 0.00"
    ]);

    checkTableColumns($pdo, 'stationnaire_melanges', [
        'bag_a' => "DECIMAL(12,2) NOT NULL DEFAULT 0.00",
        'bag_b' => "DECIMAL(12,2) NOT NULL DEFAULT 0.00",
        'bag_acide' => "DECIMAL(12,2) NOT NULL DEFAULT 0.00",
        'irrigation' => "DECIMAL(12,2) NOT NULL DEFAULT 0.00",
        'puits' => "DECIMAL(12,2) NOT NULL DEFAULT 0.00",
        'desalement' => "DECIMAL(12,2) NOT NULL DEFAULT 0.00"
    ]);
    
    // Check pointages
    checkTableColumns($pdo, 'pointages', [
        'tache' => "VARCHAR(150) NULL",
        'serie' => "VARCHAR(100) NULL",
        'bloc' => "VARCHAR(100) NULL",
        'heures_normales' => "DECIMAL(5,2) NOT NULL DEFAULT 0.00",
        'heures_supplementaires' => "DECIMAL(5,2) NOT NULL DEFAULT 0.00",
        'salaire_journalier' => "DECIMAL(12,2) NOT NULL DEFAULT 0.00"
    ]);
    
    // Check produits
    checkTableColumns($pdo, 'produits', [
        'categorie_id' => "INT UNSIGNED NULL",
        'diametre' => "VARCHAR(50) NULL"
    ]);
    
    // Check mouvements_stock
    checkTableColumns($pdo, 'mouvements_stock', [
        'numero_bon' => "VARCHAR(50) NULL",
        'matricule_transport' => "VARCHAR(30) NULL",
        'utilisateur_id' => "INT UNSIGNED NULL",
        'observation' => "TEXT NULL",
        'destination' => "VARCHAR(255) NULL"
    ]);
    
    // Step 3: Check foreign keys and constraints
    echo "<h2>Constraints & Indexes Check:</h2>";
    
    // Check unique key on employes (societe_id, numero_badge)
    checkUniqueKey($pdo, 'employes', 'uk_employes_badge_societe', ['societe_id', 'numero_badge']);
    
    // Check foreign key on produits (categorie_id)
    checkForeignKey($pdo, 'produits', 'fk_produits_categorie', 'categorie_id', 'categories_produits', 'id');
    
    // Step 4: Populate default data (categories, taches)
    echo "<h2>Default Data:</h2>";
    
    // Insert default product categories
    insertDefaultProductCategories($pdo);
    
    // Insert default tasks
    insertDefaultTasks($pdo);
    
    echo "<hr><h1 style='color: green;'>✅ Migration Complete!</h1>";
    
} catch (Throwable $e) {
    echo "<h1 style='color: red;'>❌ Error!</h1>";
    echo "<p>" . nl2br(htmlspecialchars($e->getMessage())) . "</p>";
    echo "<pre>" . htmlspecialchars($e->getTraceAsString()) . "</pre>";
}


function createTable(PDO $pdo, string $table) {
    $sql = '';
    switch ($table) {
        case 'super_admin':
            $sql = "CREATE TABLE `super_admin` (
                `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                `nom` VARCHAR(100) NOT NULL,
                `login` VARCHAR(50) NOT NULL UNIQUE,
                `password` VARCHAR(255) NOT NULL,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
            break;
            
        case 'societes':
            $sql = "CREATE TABLE `societes` (
                `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                `nom` VARCHAR(150) NOT NULL,
                `adresse` TEXT,
                `telephone` VARCHAR(30),
                `email` VARCHAR(100),
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
            break;
            
        case 'admins':
            $sql = "CREATE TABLE `admins` (
                `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                `societe_id` INT UNSIGNED NOT NULL,
                `nom` VARCHAR(100) NOT NULL,
                `login` VARCHAR(50) NOT NULL UNIQUE,
                `password` VARCHAR(255) NOT NULL,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                CONSTRAINT `fk_admins_societe` FOREIGN KEY (`societe_id`) REFERENCES `societes` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
            break;

        case 'admin_action_logs':
            $sql = "CREATE TABLE `admin_action_logs` (
                `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                `societe_id` INT UNSIGNED NOT NULL,
                `user_id` INT UNSIGNED NULL,
                `user_nom` VARCHAR(100) NULL,
                `user_role` VARCHAR(50) NULL,
                `admin_id` INT UNSIGNED NULL,
                `admin_nom` VARCHAR(100) NULL,
                `module` VARCHAR(100) NOT NULL,
                `action_type` VARCHAR(100) NOT NULL,
                `details` TEXT NULL,
                `ip_address` VARCHAR(45) NULL,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                CONSTRAINT `fk_admin_action_logs_societe` FOREIGN KEY (`societe_id`) REFERENCES `societes` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
            break;
            
        case 'utilisateurs':
            $sql = "CREATE TABLE `utilisateurs` (
                `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                `societe_id` INT UNSIGNED NOT NULL,
                `nom` VARCHAR(100) NOT NULL,
                `login` VARCHAR(50) NOT NULL UNIQUE,
                `password` VARCHAR(255) NOT NULL,
                `role` ENUM('rh', 'pointeur', 'magasinier', 'stationnaire') NOT NULL,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                CONSTRAINT `fk_utilisateurs_societe` FOREIGN KEY (`societe_id`) REFERENCES `societes` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
            break;
            
        case 'employes':
            $sql = "CREATE TABLE `employes` (
                `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                `societe_id` INT UNSIGNED NOT NULL,
                `matricule` VARCHAR(30) NOT NULL UNIQUE,
                `numero_badge` VARCHAR(30) NULL,
                `nom` VARCHAR(100) NOT NULL,
                `prenom` VARCHAR(100) NOT NULL,
                `cin` VARCHAR(20) NOT NULL,
                `cnss` VARCHAR(50) NULL,
                `telephone` VARCHAR(30),
                `adresse` TEXT,
                `date_naissance` DATE,
                `date_embauche` DATE,
                `salaire` DECIMAL(12,2) DEFAULT 0.00,
                `salaire_horaire` DECIMAL(12,2) NULL,
                `poste` VARCHAR(100),
                `photo` VARCHAR(255) DEFAULT NULL,
                `situation_familiale` VARCHAR(50) NULL,
                `nombre_enfants` INT DEFAULT 0,
                `mode_paiement` VARCHAR(50) NULL,
                `niveau_scolaire` VARCHAR(100) NULL,
                `date_sortie` DATE NULL,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                CONSTRAINT `fk_employes_societe` FOREIGN KEY (`societe_id`) REFERENCES `societes` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
                UNIQUE KEY `uk_employes_badge_societe` (`societe_id`, `numero_badge`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
            break;

        case 'contrats_employes':
            $sql = "CREATE TABLE `contrats_employes` (
                `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                `societe_id` INT UNSIGNED NOT NULL,
                `employe_id` INT UNSIGNED NOT NULL,
                `reference_contrat` VARCHAR(50) NOT NULL,
                `type_contrat` ENUM('CDI', 'CDD', 'Stage', 'Saisonnier') NOT NULL DEFAULT 'CDI',
                `date_debut` DATE NOT NULL,
                `date_fin` DATE NULL,
                `poste` VARCHAR(150) NULL,
                `salaire_base` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                `salaire_horaire` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                `statut` ENUM('actif', 'archive') NOT NULL DEFAULT 'actif',
                `clauses` TEXT NULL,
                `pdf_path` VARCHAR(255) NULL,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                CONSTRAINT `fk_contrats_societe` FOREIGN KEY (`societe_id`) REFERENCES `societes` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
                CONSTRAINT `fk_contrats_employe` FOREIGN KEY (`employe_id`) REFERENCES `employes` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
                UNIQUE KEY `uk_contrats_reference_societe` (`societe_id`, `reference_contrat`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
            break;
            
        case 'pointages':
            $sql = "CREATE TABLE `pointages` (
                `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                `societe_id` INT UNSIGNED NOT NULL,
                `employe_id` INT UNSIGNED NOT NULL,
                `date_pointage` DATE NOT NULL,
                `heure_entree` TIME NOT NULL,
                `heure_sortie` TIME DEFAULT NULL,
                `heures_travaillees` DECIMAL(5,2) DEFAULT 0.00,
                `tache` VARCHAR(150) NULL,
                `serie` VARCHAR(100) NULL,
                `bloc` VARCHAR(100) NULL,
                `heures_normales` DECIMAL(5,2) NOT NULL DEFAULT 0.00,
                `heures_supplementaires` DECIMAL(5,2) NOT NULL DEFAULT 0.00,
                `salaire_journalier` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                CONSTRAINT `fk_pointages_societe` FOREIGN KEY (`societe_id`) REFERENCES `societes` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
                CONSTRAINT `fk_pointages_employe` FOREIGN KEY (`employe_id`) REFERENCES `employes` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
                UNIQUE KEY `uk_pointage_jour` (`employe_id`, `date_pointage`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
            break;
            
        case 'categories_produits':
            $sql = "CREATE TABLE `categories_produits` (
                `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                `societe_id` INT UNSIGNED NOT NULL,
                `nom` VARCHAR(100) NOT NULL,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                CONSTRAINT `fk_categories_societe` FOREIGN KEY (`societe_id`) REFERENCES `societes` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
            break;
            
        case 'produits':
            $sql = "CREATE TABLE `produits` (
                `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                `societe_id` INT UNSIGNED NOT NULL,
                `categorie_id` INT UNSIGNED NULL,
                `nom` VARCHAR(150) NOT NULL,
                `diametre` VARCHAR(50) NULL,
                `quantite` INT NOT NULL DEFAULT 0,
                `prix_achat` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                `prix_vente` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                CONSTRAINT `fk_produits_societe` FOREIGN KEY (`societe_id`) REFERENCES `societes` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
                CONSTRAINT `fk_produits_categorie` FOREIGN KEY (`categorie_id`) REFERENCES `categories_produits` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
            break;
            
        case 'mouvements_stock':
            $sql = "CREATE TABLE `mouvements_stock` (
                `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                `societe_id` INT UNSIGNED NOT NULL,
                `produit_id` INT UNSIGNED NOT NULL,
                `type` ENUM('entree', 'sortie') NOT NULL,
                `quantite` INT NOT NULL,
                `date_mouvement` DATE NOT NULL,
                `numero_bon` VARCHAR(50) NULL,
                `matricule_transport` VARCHAR(30) NULL,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                CONSTRAINT `fk_mouvements_societe` FOREIGN KEY (`societe_id`) REFERENCES `societes` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
                CONSTRAINT `fk_mouvements_produit` FOREIGN KEY (`produit_id`) REFERENCES `produits` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
            break;

        case 'stationnaire_irrigations':
            $sql = "CREATE TABLE `stationnaire_irrigations` (
                `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                `societe_id` INT UNSIGNED NOT NULL,
                `date_irrigation` DATE NOT NULL,
                `serre` VARCHAR(120) NOT NULL,
                `secteur` VARCHAR(120) NOT NULL,
                `irrigation_numero` VARCHAR(50) NOT NULL,
                `duree_minutes` INT UNSIGNED NOT NULL DEFAULT 0,
                `ec` DECIMAL(8,2) NOT NULL DEFAULT 0.00,
                `ph` DECIMAL(8,2) NOT NULL DEFAULT 0.00,
                `apport` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                `drainage` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                `responsable` VARCHAR(120) NULL,
                `observation` TEXT NULL,
                `created_by_user_id` INT UNSIGNED NULL,
                `created_by_nom` VARCHAR(100) NULL,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                CONSTRAINT `fk_stationnaire_irrigations_societe` FOREIGN KEY (`societe_id`) REFERENCES `societes` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
                CONSTRAINT `fk_stationnaire_irrigations_user` FOREIGN KEY (`created_by_user_id`) REFERENCES `utilisateurs` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
            break;

        case 'stationnaire_melanges':
            $sql = "CREATE TABLE `stationnaire_melanges` (
                `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                `societe_id` INT UNSIGNED NOT NULL,
                `date_melange` DATE NOT NULL,
                `bag_a` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                `bag_b` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                `bag_acide` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                `irrigation` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                `puits` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                `desalement` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                `responsable` VARCHAR(120) NULL,
                `observation` TEXT NULL,
                `created_by_user_id` INT UNSIGNED NULL,
                `created_by_nom` VARCHAR(100) NULL,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                CONSTRAINT `fk_stationnaire_melanges_societe` FOREIGN KEY (`societe_id`) REFERENCES `societes` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
                CONSTRAINT `fk_stationnaire_melanges_user` FOREIGN KEY (`created_by_user_id`) REFERENCES `utilisateurs` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
            break;
            
        case 'taches':
            $sql = "CREATE TABLE `taches` (
                `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                `societe_id` INT UNSIGNED NOT NULL,
                `code` VARCHAR(50) NOT NULL,
                `nom` VARCHAR(255) NOT NULL,
                `categorie` VARCHAR(100) NOT NULL,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                CONSTRAINT `fk_taches_societe` FOREIGN KEY (`societe_id`) REFERENCES `societes` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
            break;
    }
    
    if ($sql) {
        $pdo->exec($sql);
        echo "<p style='color: green;'>✅ Table $table created successfully!</p>";
    }
}


function checkTableColumns(PDO $pdo, string $table, array $requiredColumns) {
    // Get existing columns
    $stmt = $pdo->query("SHOW COLUMNS FROM `$table`");
    $existingColumns = $stmt->fetchAll(PDO::FETCH_COLUMN);
    
    foreach ($requiredColumns as $column => $definition) {
        if (!in_array($column, $existingColumns)) {
            echo "<p style='color: orange;'>⚠️ Adding column $column to $table...</p>";
            $sql = "ALTER TABLE `$table` ADD COLUMN `$column` $definition";
            $pdo->exec($sql);
            echo "<p style='color: green;'>✅ Column $column added!</p>";
        } else {
            echo "<p style='color: green;'>✅ Column $column exists in $table!</p>";
        }
    }
}


function checkUniqueKey(PDO $pdo, string $table, string $keyName, array $columns) {
    $stmt = $pdo->query("SHOW INDEX FROM `$table` WHERE Key_name = '$keyName'");
    if (!$stmt->fetch()) {
        echo "<p style='color: orange;'>⚠️ Adding unique key $keyName to $table...</p>";
        $columnList = implode(', ', array_map(fn($c) => "`$c`", $columns));
        $sql = "ALTER TABLE `$table` ADD UNIQUE KEY `$keyName` ($columnList)";
        $pdo->exec($sql);
        echo "<p style='color: green;'>✅ Unique key $keyName added!</p>";
    } else {
        echo "<p style='color: green;'>✅ Unique key $keyName exists!</p>";
    }
}


function checkForeignKey(PDO $pdo, string $table, string $fkName, string $localColumn, string $foreignTable, string $foreignColumn) {
    $stmt = $pdo->query("SELECT CONSTRAINT_NAME FROM information_schema.TABLE_CONSTRAINTS
        WHERE CONSTRAINT_TYPE = 'FOREIGN KEY'
        AND TABLE_SCHEMA = DATABASE()
        AND TABLE_NAME = '$table'
        AND CONSTRAINT_NAME = '$fkName'");
    
    if (!$stmt->fetch()) {
        echo "<p style='color: orange;'>⚠️ Adding foreign key $fkName to $table...</p>";
        $sql = "ALTER TABLE `$table` ADD CONSTRAINT `$fkName`
            FOREIGN KEY (`$localColumn`) REFERENCES `$foreignTable` (`$foreignColumn`)
            ON DELETE SET NULL ON UPDATE CASCADE";
        $pdo->exec($sql);
        echo "<p style='color: green;'>✅ Foreign key $fkName added!</p>";
    } else {
        echo "<p style='color: green;'>✅ Foreign key $fkName exists!</p>";
    }
}


function insertDefaultProductCategories(PDO $pdo) {
    $stmt = $pdo->query("SELECT id FROM societes");
    $societes = $stmt->fetchAll(PDO::FETCH_COLUMN);
    
    $defaultCategories = ['Gazoil', 'Essence', 'Engrais', 'Matériel', 'Produits Phyto'];
    
    foreach ($societes as $sid) {
        foreach ($defaultCategories as $cat) {
            $check = $pdo->prepare("SELECT id FROM categories_produits WHERE societe_id = ? AND nom = ? LIMIT 1");
            $check->execute([$sid, $cat]);
            if (!$check->fetch()) {
                $insert = $pdo->prepare("INSERT INTO categories_produits (societe_id, nom) VALUES (?, ?)");
                $insert->execute([$sid, $cat]);
                echo "<p style='color: green;'>✅ Added category '$cat' for société ID $sid!</p>";
            }
        }
    }
}


function insertDefaultTasks(PDO $pdo) {
    $stmt = $pdo->query("SELECT id FROM societes");
    $societes = $stmt->fetchAll(PDO::FETCH_COLUMN);
    
    $defaultTasks = [
        // A1 - Entretien Ferme
        ['code' => 'A1-01', 'nom' => 'Chef d\'equipe Entretien Ferme', 'categorie' => 'A1 - Entretien Ferme'],
        ['code' => 'A1-02', 'nom' => 'Installation/désinstallation de la clôture/Brise vent', 'categorie' => 'A1 - Entretien Ferme'],
        ['code' => 'A1-03', 'nom' => 'Entretien Serres', 'categorie' => 'A1 - Entretien Ferme'],
        ['code' => 'A1-04', 'nom' => 'Entretien des Tunnels', 'categorie' => 'A1 - Entretien Ferme'],
        ['code' => 'A1-05', 'nom' => 'Installation Tunnel', 'categorie' => 'A1 - Entretien Ferme'],
        ['code' => 'A1-06', 'nom' => 'Installation système de palissage', 'categorie' => 'A1 - Entretien Ferme'],
        ['code' => 'A1-07', 'nom' => 'Débâchage', 'categorie' => 'A1 - Entretien Ferme'],
        ['code' => 'A1-08', 'nom' => 'Bâchage', 'categorie' => 'A1 - Entretien Ferme'],
        ['code' => 'A1-09', 'nom' => 'Installation réseau d\'irrigation, brumisation et traitement phyto', 'categorie' => 'A1 - Entretien Ferme'],
        ['code' => 'A1-10', 'nom' => 'Entretien réseau d\'irrigation, brumisation et traitement phyto', 'categorie' => 'A1 - Entretien Ferme'],
        ['code' => 'A1-11', 'nom' => 'Construction, Entretien Batiment', 'categorie' => 'A1 - Entretien Ferme'],
        ['code' => 'A1-12', 'nom' => 'Entretien des équipements', 'categorie' => 'A1 - Entretien Ferme'],
        ['code' => 'A1-13', 'nom' => 'Entretien, Vidange, Graissage des équipements', 'categorie' => 'A1 - Entretien Ferme'],
        ['code' => 'A1-14', 'nom' => 'Arrosage et entretien des pistes', 'categorie' => 'A1 - Entretien Ferme'],
        ['code' => 'A1-15', 'nom' => 'Creusement/entretien drains', 'categorie' => 'A1 - Entretien Ferme'],
        ['code' => 'A1-16', 'nom' => 'Chargement, déchargement intrants', 'categorie' => 'A1 - Entretien Ferme'],
        ['code' => 'A1-17', 'nom' => 'Désherbage de la ferme', 'categorie' => 'A1 - Entretien Ferme'],
        ['code' => 'A1-18', 'nom' => 'Compensation', 'categorie' => 'A1 - Entretien Ferme'],
        ['code' => 'A1-19', 'nom' => 'Gardiennage', 'categorie' => 'A1 - Entretien Ferme'],
        ['code' => 'A1-20', 'nom' => 'Nettoyage-Hygiène', 'categorie' => 'A1 - Entretien Ferme'],

        // A2 - Préparation du sol
        ['code' => 'A2-21', 'nom' => 'Chef d\'equipe Préparation du sol', 'categorie' => 'A2 - Préparation du sol'],
        ['code' => 'A2-22', 'nom' => 'Travaux du sol', 'categorie' => 'A2 - Préparation du sol'],
        ['code' => 'A2-23', 'nom' => 'Nettoyage du sol', 'categorie' => 'A2 - Préparation du sol'],
        ['code' => 'A2-24', 'nom' => 'Epandage compost-engrais', 'categorie' => 'A2 - Préparation du sol'],
        ['code' => 'A2-25', 'nom' => 'Mouillage avant billonnage', 'categorie' => 'A2 - Préparation du sol'],
        ['code' => 'A2-26', 'nom' => 'Billonnage', 'categorie' => 'A2 - Préparation du sol'],
        ['code' => 'A2-27', 'nom' => 'Paillage', 'categorie' => 'A2 - Préparation du sol'],
        ['code' => 'A2-28', 'nom' => 'Grattage-Nivellement', 'categorie' => 'A2 - Préparation du sol'],
        ['code' => 'A2-29', 'nom' => 'Confection des allées', 'categorie' => 'A2 - Préparation du sol'],
        ['code' => 'A2-30', 'nom' => 'Mouillage pré-désinfection', 'categorie' => 'A2 - Préparation du sol'],
        ['code' => 'A2-31', 'nom' => 'Désinfection du sol', 'categorie' => 'A2 - Préparation du sol'],
        ['code' => 'A2-32', 'nom' => 'Désherbage avant plantation', 'categorie' => 'A2 - Préparation du sol'],
        ['code' => 'A2-33', 'nom' => 'Installation Système d\'irrigation', 'categorie' => 'A2 - Préparation du sol'],
        ['code' => 'A2-34', 'nom' => 'Irrigation avant plantation', 'categorie' => 'A2 - Préparation du sol'],
        ['code' => 'A2-35', 'nom' => 'Traçage-Piquetage', 'categorie' => 'A2 - Préparation du sol'],
        ['code' => 'A2-36', 'nom' => 'Prime de rendement', 'categorie' => 'A2 - Préparation du sol'],
        ['code' => 'A2-37', 'nom' => 'Transport du personnel', 'categorie' => 'A2 - Préparation du sol'],
        ['code' => 'A2-38', 'nom' => 'Creusement de tranchée', 'categorie' => 'A2 - Préparation du sol'],

        // A3 - Entretien Culture
        ['code' => 'A3-39', 'nom' => 'Chef d\'equipe Entretien Culture', 'categorie' => 'A3 - Entretien Culture'],
        ['code' => 'A3-40', 'nom' => 'Installation pots et substrat', 'categorie' => 'A3 - Entretien Culture'],
        ['code' => 'A3-41', 'nom' => 'Trempage des plants', 'categorie' => 'A3 - Entretien Culture'],
        ['code' => 'A3-42', 'nom' => 'Plantation, Déplacement des pots', 'categorie' => 'A3 - Entretien Culture'],
        ['code' => 'A3-43', 'nom' => 'Irrigation et Brumisation', 'categorie' => 'A3 - Entretien Culture'],
        ['code' => 'A3-44', 'nom' => 'Selection des plants-cannes', 'categorie' => 'A3 - Entretien Culture'],
        ['code' => 'A3-45', 'nom' => 'Ebourgeonnage, Elimination rejet et stolons', 'categorie' => 'A3 - Entretien Culture'],
        ['code' => 'A3-46', 'nom' => 'Palissage', 'categorie' => 'A3 - Entretien Culture'],
        ['code' => 'A3-47', 'nom' => 'Traitement phytosanitaire', 'categorie' => 'A3 - Entretien Culture'],
        ['code' => 'A3-48', 'nom' => 'Application des engrais', 'categorie' => 'A3 - Entretien Culture'],
        ['code' => 'A3-49', 'nom' => 'Surveillance et contrôle des maladies et ravageurs', 'categorie' => 'A3 - Entretien Culture'],
        ['code' => 'A3-50', 'nom' => 'Lâcher des prédateurs', 'categorie' => 'A3 - Entretien Culture'],
        ['code' => 'A3-51', 'nom' => 'Installation des abeilles', 'categorie' => 'A3 - Entretien Culture'],
        ['code' => 'A3-52', 'nom' => 'Désherbage', 'categorie' => 'A3 - Entretien Culture'],
        ['code' => 'A3-53', 'nom' => 'Taille - Mowdown - Cut Back - Pincement', 'categorie' => 'A3 - Entretien Culture'],
        ['code' => 'A3-54', 'nom' => 'Elimination de Fleure', 'categorie' => 'A3 - Entretien Culture'],
        ['code' => 'A3-55', 'nom' => 'Effeuillage', 'categorie' => 'A3 - Entretien Culture'],
        ['code' => 'A3-56', 'nom' => 'Gestion du climat', 'categorie' => 'A3 - Entretien Culture'],
        ['code' => 'A3-57', 'nom' => 'Entretien des billons de culture', 'categorie' => 'A3 - Entretien Culture'],
        ['code' => 'A3-58', 'nom' => 'Conducteur Tracteur et triporteur', 'categorie' => 'A3 - Entretien Culture'],
        ['code' => 'A3-59', 'nom' => 'Pré-palot coupe', 'categorie' => 'A3 - Entretien Culture'],
        ['code' => 'A3-60', 'nom' => 'Mettre les plants en palots', 'categorie' => 'A3 - Entretien Culture'],
        ['code' => 'A3-61', 'nom' => 'Contrôle frigo', 'categorie' => 'A3 - Entretien Culture'],
        ['code' => 'A3-62', 'nom' => 'Nettoyage des écarts de cueillette', 'categorie' => 'A3 - Entretien Culture'],
        ['code' => 'A3-63', 'nom' => 'Chef d\'equipe Post-récolte', 'categorie' => 'A3 - Entretien Culture'],
        ['code' => 'A3-64', 'nom' => 'Ramassage du goutte à goutte et paillage', 'categorie' => 'A3 - Entretien Culture'],
        ['code' => 'A3-65', 'nom' => 'Ramassage des vannes et porte rampe', 'categorie' => 'A3 - Entretien Culture'],
        ['code' => 'A3-66', 'nom' => 'Ramassage canne, poteau, ficelle, arceaux', 'categorie' => 'A3 - Entretien Culture'],
        ['code' => 'A3-67', 'nom' => 'Broyage de la culture', 'categorie' => 'A3 - Entretien Culture'],
        ['code' => 'A3-68', 'nom' => 'Arrachage de la culture', 'categorie' => 'A3 - Entretien Culture'],

        // A4 - Cueillette
        ['code' => 'A4-69', 'nom' => 'Chef d\'equipe Cueillette', 'categorie' => 'A4 - Cueillette'],
        ['code' => 'A4-70', 'nom' => 'Pointeur FDC-Cueillette', 'categorie' => 'A4 - Cueillette'],
        ['code' => 'A4-71', 'nom' => 'Controleur qualité', 'categorie' => 'A4 - Cueillette'],
        ['code' => 'A4-72', 'nom' => 'Cueilleur(se) Export', 'categorie' => 'A4 - Cueillette'],
        ['code' => 'A4-73', 'nom' => 'Cueilleur(se) ML / SURGELE', 'categorie' => 'A4 - Cueillette'],
        ['code' => 'A4-74', 'nom' => 'Equipe de table', 'categorie' => 'A4 - Cueillette'],
        ['code' => 'A4-75', 'nom' => 'Transport du fruit', 'categorie' => 'A4 - Cueillette'],
        ['code' => 'A4-76', 'nom' => 'Transport du Personnel récolte', 'categorie' => 'A4 - Cueillette'],
        ['code' => 'A4-77', 'nom' => 'Supervisor', 'categorie' => 'A4 - Cueillette'],
        ['code' => 'A4-78', 'nom' => 'Stationaire', 'categorie' => 'A4 - Cueillette'],
        ['code' => 'A4-79', 'nom' => 'Aide stationaire', 'categorie' => 'A4 - Cueillette'],
        ['code' => 'A4-80', 'nom' => 'Irrigeur', 'categorie' => 'A4 - Cueillette'],
    ];
    
    foreach ($societes as $sid) {
        // First, delete existing tasks for this company to replace with new ones
        $delete = $pdo->prepare("DELETE FROM taches WHERE societe_id = ?");
        $delete->execute([$sid]);
        
        foreach ($defaultTasks as $task) {
            $insert = $pdo->prepare("INSERT INTO taches (societe_id, code, nom, categorie) VALUES (?, ?, ?, ?)");
            $insert->execute([$sid, $task['code'], $task['nom'], $task['categorie']]);
            echo "<p style='color: green;'>✅ Added task '{$task['code']} - {$task['nom']}' for société ID $sid!</p>";
        }
    }
}
?>
