<?php declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/database.php';

$pageTitle = 'Migration Base de Données';
include __DIR__ . '/includes/header.php';

echo "<div class='container mt-5'>";
echo "<h1>Migration de la base de données</h1>";

try {
    $pdo = getPDO();
    $migrations = [];
    $messages = [];

    echo "<div class='alert alert-info'>Vérification de la base de données...</div>";

    // 1. Vérifier/créer categories_produits
    $stmt = $pdo->query("SHOW TABLES LIKE 'categories_produits'");
    if (!$stmt->fetch()) {
        $migrations[] = "Création de la table categories_produits";
        $sql = <<<SQL
CREATE TABLE `categories_produits` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `societe_id` INT UNSIGNED NOT NULL,
    `nom` VARCHAR(100) NOT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_categories_societe` FOREIGN KEY (`societe_id`) REFERENCES `societes` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL;
        $pdo->exec($sql);
        $messages[] = "✅ Table categories_produits créée";
    } else {
        $messages[] = "✅ Table categories_produits existe déjà";
    }

    // 2. Vérifier/créer categorie_id dans produits
    $stmt = $pdo->query("SHOW COLUMNS FROM produits LIKE 'categorie_id'");
    if (!$stmt->fetch()) {
        $migrations[] = "Ajout de categorie_id à produits";
        $pdo->exec("ALTER TABLE `produits` ADD COLUMN `categorie_id` INT UNSIGNED NULL AFTER `societe_id`");
        $pdo->exec("ALTER TABLE `produits` ADD CONSTRAINT `fk_produits_categorie` FOREIGN KEY (`categorie_id`) REFERENCES `categories_produits` (`id`) ON DELETE SET NULL ON UPDATE CASCADE");
        $messages[] = "✅ Colonne categorie_id ajoutée à produits";
    } else {
        $messages[] = "✅ Colonne categorie_id existe déjà dans produits";
    }

    // 3. Vérifier/créer numero_badge et salaire_horaire dans employes
    $stmt = $pdo->query("SHOW COLUMNS FROM employes LIKE 'numero_badge'");
    if (!$stmt->fetch()) {
        $migrations[] = "Ajout de numero_badge à employes";
        $pdo->exec("ALTER TABLE `employes` ADD COLUMN `numero_badge` VARCHAR(30) NULL AFTER `matricule`");
        $pdo->exec("ALTER TABLE `employes` ADD UNIQUE KEY `uk_employes_badge_societe` (`societe_id`, `numero_badge`)");
        $messages[] = "✅ Colonne numero_badge ajoutée à employes";
    } else {
        $messages[] = "✅ Colonne numero_badge existe déjà dans employes";
    }

    $stmt = $pdo->query("SHOW COLUMNS FROM employes LIKE 'salaire_horaire'");
    if (!$stmt->fetch()) {
        $migrations[] = "Ajout de salaire_horaire à employes";
        $pdo->exec("ALTER TABLE `employes` ADD COLUMN `salaire_horaire` DECIMAL(12,2) NULL AFTER `salaire`");
        $messages[] = "✅ Colonne salaire_horaire ajoutée à employes";
    } else {
        $messages[] = "✅ Colonne salaire_horaire existe déjà dans employes";
    }

    // 4. Vérifier/créer tache, serie, bloc, heures_normales, heures_supplementaires, salaire_journalier dans pointages
    $columns = ['tache', 'serie', 'bloc', 'heures_normales', 'heures_supplementaires', 'salaire_journalier'];
    foreach ($columns as $col) {
        $stmt = $pdo->query("SHOW COLUMNS FROM pointages LIKE '$col'");
        if (!$stmt->fetch()) {
            $migrations[] = "Ajout de $col à pointages";
            $type = match($col) {
                'tache' => 'VARCHAR(150) NULL AFTER `heures_travaillees`',
                'serie' => 'VARCHAR(100) NULL AFTER `tache`',
                'bloc' => 'VARCHAR(100) NULL AFTER `serie`',
                'heures_normales' => 'DECIMAL(5,2) NOT NULL DEFAULT 0.00 AFTER `heures_travaillees`',
                'heures_supplementaires' => 'DECIMAL(5,2) NOT NULL DEFAULT 0.00 AFTER `heures_normales`',
                'salaire_journalier' => 'DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER `heures_supplementaires`',
                default => 'VARCHAR(255) NULL'
            };
            $pdo->exec("ALTER TABLE `pointages` ADD COLUMN `$col` $type");
            $messages[] = "✅ Colonne $col ajoutée à pointages";
        } else {
            $messages[] = "✅ Colonne $col existe déjà dans pointages";
        }
    }

    // 5. Vérifier/créer numero_bon et matricule_transport dans mouvements_stock
    foreach (['numero_bon', 'matricule_transport'] as $col) {
        $stmt = $pdo->query("SHOW COLUMNS FROM mouvements_stock LIKE '$col'");
        if (!$stmt->fetch()) {
            $migrations[] = "Ajout de $col à mouvements_stock";
            $type = match($col) {
                'numero_bon' => 'VARCHAR(50) NULL AFTER `date_mouvement`',
                'matricule_transport' => 'VARCHAR(30) NULL AFTER `numero_bon`',
                default => 'VARCHAR(255) NULL'
			};
            $pdo->exec("ALTER TABLE `mouvements_stock` ADD COLUMN `$col` $type");
            $messages[] = "✅ Colonne $col ajoutée à mouvements_stock";
        } else {
            $messages[] = "✅ Colonne $col existe déjà dans mouvements_stock";
        }
    }

    // 6. Vérifier/créer statut dans societes
    $stmt = $pdo->query("SHOW COLUMNS FROM societes LIKE 'statut'");
    if (!$stmt->fetch()) {
        $migrations[] = "Ajout du statut à la table societes";
        $pdo->exec("ALTER TABLE `societes` ADD COLUMN `statut` ENUM('actif', 'bloque') DEFAULT 'actif' AFTER `email`");
        $messages[] = "✅ Colonne statut ajoutée à la table societes";
    } else {
        $messages[] = "✅ Colonne statut existe déjà dans la table societes";
    }

    // Ajouter les catégories par défaut
    $stmt = $pdo->query("SELECT id FROM societes");
    $societes = $stmt->fetchAll(PDO::FETCH_COLUMN);
    $defaultCats = ['Gazoil', 'Essence', 'Engrais', 'Matériel', 'Produits Phyto'];
    
    foreach ($societes as $sid) {
        foreach ($defaultCats as $catName) {
            $stmt = $pdo->prepare("SELECT id FROM categories_produits WHERE societe_id = ? AND nom = ? LIMIT 1");
            $stmt->execute([$sid, $catName]);
            if (!$stmt->fetch()) {
                $stmt = $pdo->prepare("INSERT INTO categories_produits (societe_id, nom) VALUES (?, ?)");
                $stmt->execute([$sid, $catName]);
                $messages[] = "✅ Catégorie '$catName' ajoutée pour la société ID $sid";
            }
        }
    }

    echo "<div class='card shadow-sm mt-4'>";
    echo "<div class='card-header bg-success text-white'>Migration terminée avec succès !</div>";
    echo "<div class='card-body'>";
    echo "<ul class='list-group'>";
    foreach ($messages as $msg) {
        echo "<li class='list-group-item'>$msg</li>";
    }
    echo "</ul>";
    echo "</div>";
    echo "</div>";

    echo "<a href='index.php' class='btn btn-primary mt-4'>Retour à l'accueil</a>";

} catch (Throwable $e) {
    echo "<div class='alert alert-danger mt-4'>";
    echo "<h4>Erreur !</h4>";
    echo "<p>" . nl2br(htmlspecialchars($e->getMessage())) . "</p>";
    echo "<pre>" . htmlspecialchars($e->getTraceAsString()) . "</pre>";
    echo "</div>";
}

echo "</div>";

include __DIR__ . '/includes/footer.php';
?>