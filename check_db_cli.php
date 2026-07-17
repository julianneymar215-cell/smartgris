<?php declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/database.php';

$pdo = getPDO();

echo "=== Analyse de la base de données " . DB_NAME . " ===\n\n";

$requiredTables = [
    'super_admin',
    'societes',
    'admins',
    'utilisateurs',
    'employes',
    'pointages',
    'categories_produits',
    'produits',
    'mouvements_stock'
];

// Get existing tables
$stmt = $pdo->query("SHOW TABLES");
$existingTables = $stmt->fetchAll(PDO::FETCH_COLUMN);

echo "1. Tables existantes:\n";
foreach ($existingTables as $table) {
    echo "  [OK] $table\n";
}

echo "\n2. Tables manquantes:\n";
$missingTables = array_diff($requiredTables, $existingTables);
if (empty($missingTables)) {
    echo "  [OK] Toutes les tables requises existent !\n";
} else {
    foreach ($missingTables as $table) {
        echo "  [KO] $table\n";
    }
}

// Check each table's columns
$requiredColumns = [
    'employes' => ['numero_badge', 'salaire_horaire'],
    'pointages' => ['tache', 'serie', 'bloc', 'heures_normales', 'heures_supplementaires', 'salaire_journalier'],
    'produits' => ['categorie_id'],
    'mouvements_stock' => ['numero_bon', 'matricule_transport']
];

echo "\n3. Vérification des colonnes:\n";
$missingColumns = [];
foreach ($requiredColumns as $table => $columns) {
    echo "\n  Table: $table\n";
    if (!in_array($table, $existingTables)) {
        echo "    [KO] Table n'existe pas\n";
        continue;
    }
    $stmt = $pdo->query("SHOW COLUMNS FROM `$table`");
    $existingCols = $stmt->fetchAll(PDO::FETCH_COLUMN);
    foreach ($columns as $col) {
        if (in_array($col, $existingCols)) {
            echo "    [OK] $col\n";
        } else {
            echo "    [KO] $col\n";
            $missingColumns[$table][] = $col;
        }
    }
}

// Generate SQL migration
echo "\n\n=== Génération de la migration SQL ===\n\n";
$migrationsSql = [];

if (in_array('categories_produits', $missingTables)) {
    echo "-- Création de la table categories_produits\n";
    $migrationsSql[] = <<<SQL
CREATE TABLE IF NOT EXISTS `categories_produits` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `societe_id` INT UNSIGNED NOT NULL,
    `nom` VARCHAR(100) NOT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_categories_societe` FOREIGN KEY (`societe_id`) REFERENCES `societes` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SQL;
}

if (in_array('produits', $existingTables) && isset($missingColumns['produits']) && in_array('categorie_id', $missingColumns['produits'])) {
    echo "-- Ajout de categorie_id à produits\n";
    $migrationsSql[] = <<<SQL
ALTER TABLE `produits`
ADD COLUMN IF NOT EXISTS `categorie_id` INT UNSIGNED NULL AFTER `societe_id`,
ADD CONSTRAINT IF NOT EXISTS `fk_produits_categorie` FOREIGN KEY (`categorie_id`) REFERENCES `categories_produits` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;
SQL;
}

if (in_array('employes', $existingTables)) {
    if (isset($missingColumns['employes']) && in_array('numero_badge', $missingColumns['employes'])) {
        echo "-- Ajout de numero_badge à employes\n";
        $migrationsSql[] = <<<SQL
ALTER TABLE `employes`
ADD COLUMN IF NOT EXISTS `numero_badge` VARCHAR(30) NULL AFTER `matricule`,
ADD UNIQUE KEY IF NOT EXISTS `uk_employes_badge_societe` (`societe_id`, `numero_badge`);
SQL;
    }
    if (isset($missingColumns['employes']) && in_array('salaire_horaire', $missingColumns['employes'])) {
        echo "-- Ajout de salaire_horaire à employes\n";
        $migrationsSql[] = <<<SQL
ALTER TABLE `employes`
ADD COLUMN IF NOT EXISTS `salaire_horaire` DECIMAL(12,2) NULL AFTER `salaire`;
SQL;
    }
}

if (in_array('pointages', $existingTables)) {
    if (isset($missingColumns['pointages'])) {
        foreach (['tache', 'serie', 'bloc'] as $col) {
            if (in_array($col, $missingColumns['pointages'])) {
                echo "-- Ajout de $col à pointages\n";
                $type = match($col) {
                    'tache' => 'VARCHAR(150) NULL',
                    'serie' => 'VARCHAR(100) NULL',
                    'bloc' => 'VARCHAR(100) NULL',
                    default => 'VARCHAR(255) NULL'
                };
                $after = match($col) {
                    'tache' => 'heures_travaillees',
                    'serie' => 'tache',
                    'bloc' => 'serie',
                    default => 'id'
                };
                $migrationsSql[] = "ALTER TABLE `pointages` ADD COLUMN IF NOT EXISTS `$col` $type AFTER `$after`;";
            }
        }
        foreach (['heures_normales', 'heures_supplementaires', 'salaire_journalier'] as $col) {
            if (in_array($col, $missingColumns['pointages'])) {
                echo "-- Ajout de $col à pointages\n";
                $type = match($col) {
                    'heures_normales', 'heures_supplementaires' => 'DECIMAL(5,2) NOT NULL DEFAULT 0.00',
                    'salaire_journalier' => 'DECIMAL(12,2) NOT NULL DEFAULT 0.00',
                    default => 'DECIMAL(10,2) NOT NULL DEFAULT 0.00'
                };
                $after = match($col) {
                    'heures_normales' => 'heures_travaillees',
                    'heures_supplementaires' => 'heures_normales',
                    'salaire_journalier' => 'heures_supplementaires',
                    default => 'id'
                };
                $migrationsSql[] = "ALTER TABLE `pointages` ADD COLUMN IF NOT EXISTS `$col` $type AFTER `$after`;";
            }
        }
    }
}

if (in_array('mouvements_stock', $existingTables)) {
    foreach (['numero_bon', 'matricule_transport'] as $col) {
        if (isset($missingColumns['mouvements_stock']) && in_array($col, $missingColumns['mouvements_stock'])) {
            echo "-- Ajout de $col à mouvements_stock\n";
            $type = match($col) {
                'numero_bon' => 'VARCHAR(50) NULL',
                'matricule_transport' => 'VARCHAR(30) NULL',
                default => 'VARCHAR(255) NULL'
            };
            $after = match($col) {
                'numero_bon' => 'date_mouvement',
                'matricule_transport' => 'numero_bon',
                default => 'id'
            };
            $migrationsSql[] = "ALTER TABLE `mouvements_stock` ADD COLUMN IF NOT EXISTS `$col` $type AFTER `$after`;";
        }
    }
}

echo "\nSQL de migration généré:\n";
echo "----------------------------------------\n";
echo implode("\n\n", $migrationsSql) . "\n";
echo "----------------------------------------\n";

// Save SQL to file
file_put_contents(__DIR__ . '/sql/migration_auto.sql', implode("\n\n", $migrationsSql));
echo "\nSQL enregistré dans sql/migration_auto.sql\n";

// Now apply the migration
echo "\n=== Application de la migration ===\n";
try {
    $pdo->beginTransaction();
    foreach ($migrationsSql as $sql) {
        echo "Exécution:\n$sql\n";
        $pdo->exec($sql);
        echo "OK\n\n";
    }
    
    // Now insert default categories if needed
    if (in_array('categories_produits', $missingTables) || in_array('categories_produits', $existingTables)) {
        $stmt = $pdo->query("SELECT COUNT(*) FROM societes");
        $societeCount = (int)$stmt->fetchColumn();
        if ($societeCount > 0) {
            $stmt = $pdo->query("SELECT id FROM societes");
            $societes = $stmt->fetchAll(PDO::FETCH_COLUMN);
            
            $defaultCategories = ['Gazoil', 'Essence', 'Engrais', 'Matériel', 'Produits Phyto'];
            
            foreach ($societes as $sid) {
                foreach ($defaultCategories as $catName) {
                    $stmt = $pdo->prepare("SELECT id FROM categories_produits WHERE societe_id = ? AND nom = ? LIMIT 1");
                    $stmt->execute([$sid, $catName]);
                    if (!$stmt->fetch()) {
                        $stmt = $pdo->prepare("INSERT INTO categories_produits (societe_id, nom) VALUES (?, ?)");
                        $stmt->execute([$sid, $catName]);
                        echo "Catégorie '$catName' ajoutée pour la société ID $sid\n";
                    }
                }
            }
        }
    }
    
    $pdo->commit();
    echo "\n✅ Migration terminée avec succès !\n";
} catch (Throwable $e) {
    $pdo->rollBack();
    echo "\n❌ Erreur pendant la migration: " . $e->getMessage() . "\n";
    echo $e->getTraceAsString() . "\n";
    exit(1);
}
?>