<?php declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/database.php';

$pdo = getPDO();

echo "<h1>Analyse de la base de données " . DB_NAME . "</h1>";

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

echo "<h2>1. Tables existantes</h2>";
echo "<ul>";
foreach ($existingTables as $table) {
    echo "<li style='color: green;'>✅ " . htmlspecialchars($table) . "</li>";
}
echo "</ul>";

echo "<h2>2. Tables manquantes</h2>";
$missingTables = array_diff($requiredTables, $existingTables);
if (empty($missingTables)) {
    echo "<p style='color: green;'>✅ Toutes les tables requises existent !</p>";
} else {
    echo "<ul>";
    foreach ($missingTables as $table) {
        echo "<li style='color: red;'>❌ " . htmlspecialchars($table) . "</li>";
    }
    echo "</ul>";
}

// Check each table's columns
$requiredColumns = [
    'employes' => ['numero_badge', 'salaire_horaire'],
    'pointages' => ['tache', 'serie', 'bloc', 'heures_normales', 'heures_supplementaires', 'salaire_journalier'],
    'produits' => ['categorie_id'],
    'mouvements_stock' => ['numero_bon', 'matricule_transport']
];

echo "<h2>3. Vérification des colonnes</h2>";
foreach ($requiredColumns as $table => $columns) {
    echo "<h3>Table: " . htmlspecialchars($table) . "</h3>";
    if (!in_array($table, $existingTables)) {
        echo "<p style='color: red;'>❌ Table n'existe pas</p>";
        continue;
    }
    $stmt = $pdo->query("SHOW COLUMNS FROM `$table`");
    $existingColumns = $stmt->fetchAll(PDO::FETCH_COLUMN);
    echo "<ul>";
    foreach ($columns as $col) {
        if (in_array($col, $existingColumns)) {
            echo "<li style='color: green;'>✅ " . htmlspecialchars($col) . "</li>";
        } else {
            echo "<li style='color: red;'>❌ " . htmlspecialchars($col) . "</li>";
        }
    }
    echo "</ul>";
}
?>